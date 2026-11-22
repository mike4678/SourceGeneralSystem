<?php
/* ----------------------------------------------------
 * 版本更新（内核）
 *
 * 更新服务器默认 http://update.csource.com.cn:81/，可在后台修改。
 * 检查接口（依次尝试，返回第一个可解析的 JSON）：
 *   {server}/update.php?action=check&product=source&version=1.0.0
 *   {server}/api/check.php?action=check&product=source&version=1.0.0
 *   {server}/index.php?action=check&product=source&version=1.0.0
 *   {server}/version.json?version=1.0.0
 *
 * 返回 JSON 字段（兼容常见别名）：
 *   version/new_version/latest        新版本号
 *   package/download_url/url/file     zip 下载地址（可为相对路径）
 *   changelog/notes/description       更新说明（可含换行）
 *   sql                               可选，需要执行的 SQL 相对路径数组
 *   md5 / sha256                      可选，校验值
 *   size                              可选，字节数
 *   force/required                    可选，是否强制更新
 *
 * 更新包格式：
 *   zip 根目录即站点根目录，直接覆盖同名文件；覆盖前自动备份。
 *   SQL 只执行 update.sql、sql/*.sql 或 update.json 中 sql 列出的文件。
 *   install.sql 不会被自动执行（避免误清数据）。
 *   可选 update.json：
 *     {"version":"1.1.0","root":"package","sql":["sql/upgrade.sql"]}
 * ---------------------------------------------------- */
class Updater
{
    const DEFAULT_SERVER = 'http://update.csource.com.cn:81/';
    const PRODUCT        = 'source';
    const CHECK_TTL      = 300;       // 检查结果缓存 5 分钟
    protected static $httpFail = '';  // 最近一次 HTTP 请求的失败类型：connect / http

    /* ---------------- 设置 ---------------- */

    public static function setting($db, $key, $default = '')
    {
        $stmt = $db->prepare('SELECT `value` FROM `zd_system_setting` WHERE `vars` = ? LIMIT 1');
        if (!$stmt) {
            return $default;
        }
        $stmt->bind_param('s', $key);
        if (!$stmt->execute()) {
            return $default;
        }
        $res = $stmt->get_result();
        if (!$res || $res->num_rows === 0) {
            return $default;
        }
        $row = $res->fetch_assoc();
        return isset($row['value']) ? (string)$row['value'] : $default;
    }

    public static function putSetting($db, $key, $value)
    {
        $exists = self::setting($db, $key, null);
        if ($exists === null) {
            $stmt = $db->prepare('INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES (?,?,?)');
            if (!$stmt) {
                return false;
            }
            $note = '版本更新';
            $stmt->bind_param('sss', $key, $value, $note);
            return @$stmt->execute();
        }
        $stmt = $db->prepare('UPDATE `zd_system_setting` SET `value`=? WHERE `vars`=?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $value, $key);
        return @$stmt->execute();
    }

    public static function server($db)
    {
        $url = trim(self::setting($db, 'update_server', self::DEFAULT_SERVER));
        if ($url === '' || !preg_match('#^http(s)?://#i', $url)) {
            $url = self::DEFAULT_SERVER;
        }
        return rtrim($url, '/') . '/';
    }

    public static function currentVersion($db)
    {
        $v = trim(self::setting($db, 'version', '1.0.0'));
        return $v === '' ? '1.0.0' : $v;
    }

    /* ---------------- 检查更新 ---------------- */

    public static function check($db, $force = false)
    {
        $current = self::currentVersion($db);
        $cacheFile = self::cacheDir() . '/update_check.json';
        if (!$force && is_file($cacheFile)) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached['time']) && (time() - (int)$cached['time']) < self::CHECK_TTL
                && isset($cached['current']) && $cached['current'] === $current) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        $base = self::server($db);
        $query = http_build_query(array(
            'action'  => 'check',
            'product' => self::PRODUCT,
            'version' => $current,
            'host'    => isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '',
            't'       => time(),
        ));
        $endpoints = array(
            $base . 'update.php?' . $query,
            $base . 'api/check.php?' . $query,
            $base . 'index.php?' . $query,
            $base . 'version.json?' . $query,
        );

        $lastErr = '';
        foreach ($endpoints as $url) {
            $raw = self::http($url, 3);
            if ($raw === '') {
                $lastErr = self::$httpFail === 'connect' ? '无法连接更新服务器' : '更新服务器返回异常（HTTP 错误或空响应）';
                /* 连接层失败说明同一台服务器后续地址也不会通，不再逐个等超时 */
                if (self::$httpFail === 'connect') {
                    break;
                }
                continue;
            }
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                $lastErr = '更新接口返回的不是 JSON';
                continue;
            }
            if (isset($data['data']) && is_array($data['data'])) {
                $data = $data['data'];
            }
            $newVersion = self::first($data, array('version', 'new_version', 'latest_version', 'latest'));
            if ($newVersion === '') {
                $lastErr = '更新接口缺少 version 字段';
                continue;
            }
            $newVersion = preg_replace('/[^0-9A-Za-z._\-]/', '', (string)$newVersion);
            $package = self::first($data, array('package', 'package_url', 'download_url', 'download', 'url', 'file'));
            $package = self::absoluteUrl($package, $base);
            $notes   = self::first($data, array('changelog', 'release_notes', 'notes', 'description', 'content', 'log'));
            $has     = version_compare($newVersion, $current, '>');

            $result = array(
                'ok'           => true,
                'has_update'   => $has,
                'current'      => $current,
                'version'      => $newVersion,
                'latest'       => $newVersion,
                'package'      => $package,
                'notes'        => (string)$notes,
                'sql'          => isset($data['sql']) ? $data['sql'] : null,
                'md5'          => strtolower(trim((string)self::first($data, array('md5')))) ,
                'sha256'       => strtolower(trim((string)self::first($data, array('sha256', 'hash')))),
                'size'         => (int)self::first($data, array('size', 'filesize')),
                'force'        => !empty($data['force']) || !empty($data['required']),
                'release_date' => (string)self::first($data, array('release_date', 'date', 'published_at')),
                'server'       => $base,
                'checked_at'   => date('Y-m-d H:i:s'),
                'time'         => time(),
                'cached'       => false,
            );
            @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE));
            return $result;
        }

        return array(
            'ok'         => false,
            'has_update' => false,
            'current'    => $current,
            'server'     => $base,
            'error'      => $lastErr !== '' ? $lastErr : '检查更新失败',
            'checked_at' => date('Y-m-d H:i:s'),
            'time'       => time(),
        );
    }

    /* ---------------- 下载并安装 ---------------- */

    /**
     * @param array|null $info check() 的结果；为空时自动重新检查
     * @param string     $expectVersion 前端要求安装的版本（防串包）
     * @return array
     */
    public static function install($db, $info = null, $expectVersion = '')
    {
        @set_time_limit(300);
        if (!class_exists('ZipArchive')) {
            return self::fail('PHP 未启用 zip 扩展（php_zip），无法解压更新包。');
        }
        if ($info === null || empty($info['has_update'])) {
            $info = self::check($db, true);
        }
        if (empty($info['ok'])) {
            return self::fail(isset($info['error']) ? $info['error'] : '检查更新失败');
        }
        if (empty($info['has_update'])) {
            return self::fail('当前已是最新版本（' . self::currentVersion($db) . '）。');
        }
        if ($expectVersion !== '' && (string)$info['version'] !== $expectVersion) {
            return self::fail('更新信息已变化，请刷新页面后重新检查。');
        }
        $package = isset($info['package']) ? trim((string)$info['package']) : '';
        if ($package === '' || !preg_match('#^http(s)?://#i', $package)) {
            return self::fail('更新接口没有返回有效的更新包地址。');
        }

        $work = self::cacheDir() . '/run_' . date('YmdHis') . '_' . substr(md5(uniqid('', true)), 0, 6);
        if (!is_dir($work) && !@mkdir($work, 0755, true)) {
            return self::fail('无法创建更新临时目录，请检查 kernl/cache 写权限。');
        }
        $lock = self::cacheDir() . '/update.lock';
        $fp = @fopen($lock, 'c');
        if (!$fp || !@flock($fp, LOCK_EX | LOCK_NB)) {
            if ($fp) { fclose($fp); }
            self::rmdir($work);
            return self::fail('已有更新任务正在执行，请稍后再试。');
        }

        $zipFile = $work . '/package.zip';
        $download = self::download($package, $zipFile);
        if (!$download['ok']) {
            @flock($fp, LOCK_UN); fclose($fp);
            self::rmdir($work);
            return self::fail($download['error']);
        }

        clearstatcache(true, $zipFile);
        $size = (int)@filesize($zipFile);
        if (!empty($info['size']) && $size > 0 && $size !== (int)$info['size']) {
            @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
            return self::fail('更新包大小校验失败（期望 ' . (int)$info['size'] . ' 字节，实际 ' . $size . ' 字节）。');
        }
        if (!empty($info['md5'])) {
            if (!hash_equals(strtolower($info['md5']), strtolower((string)md5_file($zipFile)))) {
                @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
                return self::fail('更新包 MD5 校验失败，已中止安装。');
            }
        }
        if (!empty($info['sha256'])) {
            if (!hash_equals(strtolower($info['sha256']), strtolower((string)hash_file('sha256', $zipFile)))) {
                @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
                return self::fail('更新包 SHA256 校验失败，已中止安装。');
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
            return self::fail('更新包无法打开（zip 损坏或格式不正确）。');
        }

        $manifest = array();
        $manifestRaw = $zip->getFromName('update.json');
        if ($manifestRaw !== false) {
            $j = json_decode((string)$manifestRaw, true);
            if (is_array($j)) {
                $manifest = $j;
            }
        }
        $root = isset($manifest['root']) ? trim(str_replace('\\', '/', (string)$manifest['root']), '/') : '';

        $entries = array();
        $totalBytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!$stat || empty($stat['name'])) {
                continue;
            }
            $name = self::cleanRel($stat['name']);
            if ($name === null) {
                $zip->close(); @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
                return self::fail('更新包包含非法路径（如 ../ 或绝对路径），已中止安装。');
            }
            if ($name === '') {
                continue;
            }
            if (substr($name, -1) === '/') {
                continue;
            }
            $totalBytes += (int)$stat['size'];
            if ($totalBytes > 300 * 1024 * 1024) {
                $zip->close(); @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
                return self::fail('更新包解压后超过 300MB，已中止安装。');
            }
            $entries[] = $name;
        }
        if (count($entries) === 0) {
            $zip->close(); @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
            return self::fail('更新包是空的。');
        }

        $extractDir = $work . '/extract';
        if (!@mkdir($extractDir, 0755, true) || !$zip->extractTo($extractDir)) {
            $zip->close(); @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
            return self::fail('解压失败，请检查临时目录权限。');
        }
        $zip->close();

        /* 需要执行的 SQL：manifest.sql > sql/*.sql / update.sql；不自动执行 install.sql */
        $sqlFiles = array();
        if (isset($manifest['sql']) && is_array($manifest['sql'])) {
            foreach ($manifest['sql'] as $s) {
                $s = self::cleanRel((string)$s);
                if ($s !== null && $s !== '' && strtolower(substr($s, -4)) === '.sql') {
                    $sqlFiles[] = $s;
                }
            }
        }
        foreach ($entries as $name) {
            $rel = self::stripRoot($name, $root);
            if ($rel === null) { continue; }
            $low = strtolower($rel);
            if ($low === 'update.sql' || preg_match('#^sql/[^/]+\.sql$#i', $rel)) {
                $sqlFiles[] = $rel;
            }
        }
        $sqlFiles = array_values(array_unique($sqlFiles));
        /* 保持 manifest 中声明的顺序，其余按扫描顺序执行 */

        $sqlCount = 0;
        foreach ($sqlFiles as $rel) {
            $file = $extractDir . '/' . ($root !== '' ? $root . '/' : '') . $rel;
            if (!is_file($file)) {
                continue;
            }
            list($ok, $count, $err) = self::runSqlFile($db, $file);
            if (!$ok) {
                @flock($fp, LOCK_UN); fclose($fp); self::rmdir($work);
                return self::fail('SQL 执行失败（' . $rel . '）：' . $err);
            }
            $sqlCount += $count;
        }

        /* 备份目录 */
        $backup = self::cacheDir() . '/backup_' . date('YmdHis');
        if (!is_dir($backup)) {
            @mkdir($backup, 0755, true);
        }

        $copied = 0;
        $backed = 0;
        $skipped = array();
        $rootReal = realpath(ROOT_PATH);
        foreach ($entries as $name) {
            $rel = self::stripRoot($name, $root);
            if ($rel === null || $rel === '') {
                continue;
            }
            $low = strtolower($rel);
            if ($low === 'update.json' || substr($low, -4) === '.sql') {
                continue;
            }
            if (self::protectedRel($rel)) {
                $skipped[] = $rel;
                continue;
            }
            $src = $extractDir . '/' . ($root !== '' ? $root . '/' : '') . $rel;
            if (is_link($src) || !is_file($src)) {
                continue;
            }
            $target = rtrim(ROOT_PATH, '/\\') . '/' . $rel;
            $dir = dirname($target);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                $skipped[] = $rel . '（目录无法创建）';
                continue;
            }
            $dirReal = realpath($dir);
            if ($rootReal === false || $dirReal === false || strpos($dirReal, $rootReal) !== 0) {
                $skipped[] = $rel . '（越界路径）';
                continue;
            }
            if (is_file($target)) {
                $bak = $backup . '/' . $rel;
                if (!is_dir(dirname($bak))) {
                    @mkdir(dirname($bak), 0755, true);
                }
                if (@copy($target, $bak)) {
                    $backed++;
                }
            }
            if (@copy($src, $target)) {
                $copied++;
            } else {
                $skipped[] = $rel . '（写入失败）';
            }
        }

        $newVersion = preg_replace('/[^0-9A-Za-z._\-]/', '', (string)$info['version']);
        if ($newVersion !== '') {
            self::putSetting($db, 'version', $newVersion);
        }
        self::putSetting($db, 'update_last_time', date('Y-m-d H:i:s'));
        @unlink(self::cacheDir() . '/update_check.json');

        @flock($fp, LOCK_UN);
        fclose($fp);
        self::rmdir($work);

        return array(
            'ok'         => true,
            'version'    => $newVersion !== '' ? $newVersion : (string)$info['version'],
            'files'      => $copied,
            'backup'     => $backed,
            'backup_dir' => $backup,
            'sql'        => $sqlCount,
            'skipped'    => $skipped,
            'notes'      => isset($info['notes']) ? (string)$info['notes'] : '',
        );
    }

    /* ---------------- 内部：下载/HTTP/SQL/路径 ---------------- */

    protected static function download($url, $target)
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return array('ok' => false, 'error' => '临时目录创建失败');
        }
        if (function_exists('curl_init')) {
            $fp = @fopen($target, 'wb');
            if (!$fp) {
                return array('ok' => false, 'error' => '更新包无法写入临时目录');
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_FILE           => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => 120,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT      => 'SourceCenter-Updater/' . self::PRODUCT,
            ));
            $ok   = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            fclose($fp);
            if ($ok && $code >= 200 && $code < 300 && filesize($target) > 0) {
                return array('ok' => true);
            }
            @unlink($target);
            return array('ok' => false, 'error' => '更新包下载失败（HTTP ' . $code . '）');
        }

        $ctx = stream_context_create(array('http' => array('timeout' => 120)));
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false || $raw === '') {
            return array('ok' => false, 'error' => '更新包下载失败');
        }
        if (!@file_put_contents($target, $raw)) {
            return array('ok' => false, 'error' => '更新包写入失败');
        }
        return array('ok' => true);
    }

    protected static function http($url, $timeout = 6)
    {
        self::$httpFail = '';
        $ua = 'SourceCenter-Updater/' . self::PRODUCT;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 4,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(2, max(1, (int)$timeout)),
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_USERAGENT      => $ua,
            ));
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($raw !== false && $code >= 200 && $code < 400) {
                return (string)$raw;
            }
            self::$httpFail = $code === 0 ? 'connect' : 'http';
            return '';
        }
        $ctx = stream_context_create(array('http' => array('timeout' => $timeout, 'user_agent' => $ua)));
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            self::$httpFail = 'connect';
            return '';
        }
        return (string)$raw;
    }

    /** 拆分 SQL（处理引号/反引号/注释），与模板安装器同一套规则 */
    protected static function sqlSplit($sql)
    {
        $out = array();
        $buf = '';
        $len = strlen($sql);
        $quote = '';
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';
            if ($quote !== '') {
                $buf .= $ch;
                if ($ch === '\\' && $quote !== '`') {
                    if ($i + 1 < $len) { $buf .= $sql[$i + 1]; $i++; }
                    continue;
                }
                if ($ch === $quote) { $quote = ''; }
                continue;
            }
            if (($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) || $ch === '#') {
                while ($i < $len && $sql[$i] !== "\n") { $i++; }
                $buf .= "\n";
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = ($end === false) ? $len : $end + 1;
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $quote = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === ';') {
                $stmt = trim($buf);
                if ($stmt !== '') { $out[] = $stmt; }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $stmt = trim($buf);
        if ($stmt !== '') { $out[] = $stmt; }
        return $out;
    }

    protected static function runSqlFile($db, $file)
    {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return array(false, 0, 'SQL 文件读不到');
        }
        // 允许 UTF-8 BOM
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
            $raw = substr($raw, 3);
        }
        $count = 0;
        foreach (self::sqlSplit($raw) as $stmt) {
            if (@$db->query($stmt) === false) {
                $err = isset($db->error_msg) ? (string)$db->error_msg : '';
                $brief = function_exists('mb_substr')
                    ? mb_substr(preg_replace('/\s+/', ' ', $stmt), 0, 120, 'UTF-8')
                    : substr(preg_replace('/\s+/', ' ', $stmt), 0, 120);
                return array(false, $count, '第 ' . ($count + 1) . ' 条失败：' . $brief . ($err !== '' ? ' —— ' . $err : ''));
            }
            $count++;
        }
        return array(true, $count, '');
    }

    /** 规范化包内相对路径；非法返回 null */
    protected static function cleanRel($name)
    {
        $name = str_replace('\\', '/', (string)$name);
        $name = preg_replace('#^\./+#', '', $name);
        $name = ltrim($name, '/');
        if ($name === '' || strpos($name, "\0") !== false) {
            return '';
        }
        if (preg_match('#^[A-Za-z]:#', $name) || preg_match('#(^|/)\.\.(/|$)#', $name)) {
            return null;
        }
        if (preg_match('#(^|/)(\.user\.ini|\.htaccess|\.htpasswd)$#i', $name)) {
            return null;
        }
        return $name;
    }

    protected static function stripRoot($name, $root)
    {
        if ($root === '') {
            return $name;
        }
        $prefix = $root . '/';
        if (strpos($name, $prefix) !== 0) {
            return null;
        }
        return substr($name, strlen($prefix));
    }

    protected static function protectedRel($rel)
    {
        $rel = strtolower(str_replace('\\', '/', $rel));
        $protected = array(
            'kernl/config.class.php',
            'kernl/config/config.class.php',
        );
        if (in_array($rel, $protected, true)) {
            return true;
        }
        foreach (array('kernl/cache/', 'admin/backup/', 'logs/', 'images/bing/', 'software/') as $prefix) {
            if (strpos($rel, $prefix) === 0) {
                return true;
            }
        }
        return false;
    }

    protected static function absoluteUrl($url, $base)
    {
        $url = trim((string)$url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^http(s)?://#i', $url)) {
            return $url;
        }
        if (strpos($url, '//') === 0) {
            return (stripos($base, 'https://') === 0 ? 'https:' : 'http:') . $url;
        }
        $p = @parse_url($base);
        $origin = ($p && isset($p['scheme'], $p['host']))
            ? $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '')
            : rtrim($base, '/');
        $basePath = ($p && isset($p['path'])) ? $p['path'] : '/';
        $basePath = rtrim(str_replace('\\', '/', $basePath), '/');
        return $origin . $basePath . '/' . ltrim($url, '/');
    }

    protected static function first($arr, $keys)
    {
        foreach ($keys as $k) {
            if (isset($arr[$k]) && is_scalar($arr[$k]) && (string)$arr[$k] !== '') {
                return $arr[$k];
            }
        }
        return '';
    }

    protected static function cacheDir()
    {
        $dir = ROOT_PATH . 'kernl/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return rtrim($dir, '/\\');
    }

    protected static function rmdir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') { continue; }
            $p = $dir . '/' . $item;
            if (is_dir($p)) { self::rmdir($p); } else { @unlink($p); }
        }
        @rmdir($dir);
    }

    protected static function fail($msg)
    {
        return array('ok' => false, 'error' => $msg);
    }
}
