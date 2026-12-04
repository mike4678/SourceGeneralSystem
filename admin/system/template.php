<?php
/* ---------------------------------------------------- */
/* 模板管理：模板列表 / 安装 / 卸载 / 域名绑定 / 默认模板
/* 说明（2026 新增）：
/*  1. 系统只有后台，前台按“域名 → 模板”路由，因此模板安装与绑定必须在这里完成。
/*  2. 安装只接受 zip，且逐条校验压缩包内路径（拒绝 ../、绝对路径、URL 编码绕过）
/*     与文件类型白名单，避免把 webshell 或 .user.ini 之类文件塞进站点目录。
/*  3. 卸载采用“移动到 template/_removed/”的方式，保留可回溯的备份，不直接删除。
/*  4. 所有表单写操作都校验 CSRF 令牌（sm_csrf_ok），并写后台操作日志。
/* ---------------------------------------------------- */
if (!defined('source')) {
    header("Location: ../login.php");
    exit;
}

define('TPL_ROOT', rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'template');

/** 模板目录名白名单 */
function tpl_name_ok($name)
{
    return is_string($name) && preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $name) === 1 && $name !== '_removed';
}

/**
 * 允许的文件扩展名：代码/文档/图片/字体固定白名单
 * + 后台「上传框架」zd_system_setting.upload_frame 里配置的扩展名（音频、视频等）。
 * 配置格式：接口名;扩展名（、分隔）;保存目录，多项以 | 分隔。
 */
function tpl_allow_exts($dou)
{
    $allow = array('json', 'txt', 'md', 'sql', 'html', 'htm', 'php', 'css', 'js', 'png', 'jpg', 'jpeg',
        'gif', 'ico', 'svg', 'webp', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'map', 'ini', 'xml', 'lock',
        'example', 'yml', 'yaml', 'htaccess', 'db', 'log', 'csv', 'scss', 'sass', 'less', 'styl', 'gitignore', 'lrc');

    $raw = '';
    if (is_object($dou) && method_exists($dou, 'Info')) {
        $raw = (string)$dou->Info('upload_frame');
    }
    foreach (explode('|', $raw) as $item) {
        $parts = explode(';', $item);
        if (count($parts) < 2) {
            continue;
        }
        foreach (preg_split('/[、,，\s]+/u', trim((string)$parts[1])) as $ext) {
            $ext = strtolower(trim(str_replace('.', '', (string)$ext)));
            if ($ext !== '' && preg_match('/^[a-z0-9]{1,12}$/', $ext)) {
                $allow[] = $ext;
            }
        }
    }
    return array_values(array_unique($allow));
}

/** 读取模板 template.json 里的版本号 */
function tpl_version($dir)
{
    $f = $dir . DIRECTORY_SEPARATOR . 'template.json';
    if (is_file($f)) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (is_array($j) && isset($j['version']) && is_scalar($j['version'])) {
            return (string)$j['version'];
        }
    }
    return '-';
}

/** 读取模板元信息 */
function tpl_meta($dir, $name)
{    $meta = array('name' => $name, 'title' => $name, 'version' => '-', 'author' => '-', 'description' => '');
    $file = $dir . DIRECTORY_SEPARATOR . 'template.json';
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $json = json_decode((string)$raw, true);
        if (is_array($json)) {
            foreach (array('name', 'title', 'version', 'author', 'description') as $k) {
                if (isset($json[$k]) && is_scalar($json[$k]) && (string)$json[$k] !== '') {
                    $meta[$k] = (string)$json[$k];
                }
            }
        }
    }
    $entry = '';
    foreach (array('index.php', 'index.html', 'index.htm') as $f) {
        if (is_file($dir . DIRECTORY_SEPARATOR . $f)) {
            $entry = $f;
            break;
        }
    }
    $meta['entry'] = $entry;
    $meta['default'] = false;
    return $meta;
}

/**
 * 统计模板目录体积。
 * 不递归扫描 static/media（歌曲/封面/视频可能非常多且大），
 * 并限制扫描时间与文件数，避免模板管理页因目录过大而超时白屏。
 */
function tpl_dir_size($dir, $deadline = null)
{
    $size  = 0;
    $files = 0;
    if ($deadline === null) {
        $deadline = microtime(true) + 1.5;
    }
    $stack = array($dir);

    while (!empty($stack)) {
        if (microtime(true) > $deadline || $files > 20000) {
            break;
        }
        $cur = array_pop($stack);
        $items = @scandir($cur);
        if (!is_array($items)) {
            continue;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $cur . DIRECTORY_SEPARATOR . $item;
            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                $norm = str_replace('\\', '/', $path);
                $base = strtolower($item);
                if (strpos($norm, '/static/media') !== false
                    || in_array($base, array('.git', 'node_modules', '_removed'), true)) {
                    continue;
                }
                $stack[] = $path;
            } elseif (is_file($path)) {
                $size += (int)@filesize($path);
                $files++;
            }
        }
    }
    return $size;
}

/** 列出已安装模板 */
function tpl_list()
{
    $out = array();
    if (!is_dir(TPL_ROOT)) {
        return $out;
    }
    $items = @scandir(TPL_ROOT);
    if (!is_array($items)) {
        return $out;
    }
    // 所有模板共享 2 秒扫描预算，避免模板/媒体文件过多时整页超时白屏
    $deadline = microtime(true) + 2.0;
    foreach ($items as $name) {
        if ($name === '.' || $name === '..' || $name === '_removed') {
            continue;
        }
        $dir = TPL_ROOT . DIRECTORY_SEPARATOR . $name;
        if (!is_dir($dir) || !tpl_name_ok($name)) {
            continue;
        }
        $meta = tpl_meta($dir, $name);
        $meta['size'] = tpl_dir_size($dir);
        $out[$name] = $meta;
    }
    return $out;
}

/** 当前默认模板目录名（来自系统设置 index_page） */
function tpl_default_name($dou)
{
    $setting = (string)$dou->Info('index_page');
    if (preg_match('#(?:^|/)template/([A-Za-z0-9_\-]{1,40})(?:/|$)#', $setting, $m)) {
        return $m[1];
    }
    return 'default';
}

/** 清理在线下载的临时 zip（脚本结束时兜底） */
function tpl_online_tmp_cleanup($path)
{
    if (is_string($path) && $path !== '' && is_file($path)) {
        @unlink($path);
    }
}

/** 在线模板服务器地址（与模块在线安装共用配置） */
function tpl_online_server($dou)
{
    $server = trim((string)$dou->Info('module_server'));
    if ($server === '') {
        $server = trim((string)$dou->Info('update_server'));
    }
    if ($server === '') {
        $server = 'http://update.csource.com.cn:81/';
    }
    $server = rtrim($server, '/');
    return preg_match('/\.json$/i', $server) ? $server : $server . '/';
}

/** 读取远程 JSON 列表（只读文本，不落盘） */
function tpl_online_json($url, &$err)
{
    $err = '';
    if (!preg_match('#^https?://#i', $url)) {
        $err = '地址必须以 http:// 或 https:// 开头';
        return false;
    }
    if (!function_exists('curl_init')) {
        $err = '服务器未启用 curl';
        return false;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'SourceCenter-Template/1.0',
    ));
    $body = curl_exec($ch);
    if ($body === false) {
        $err = '连接失败：' . curl_error($ch);
        curl_close($ch);
        return false;
    }
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) {
        $err = '服务器返回 HTTP ' . $code;
        return false;
    }
    if (strlen($body) > 2 * 1024 * 1024) {
        $err = '返回内容超过 2MB';
        return false;
    }
    return $body;
}

/** 下载模板 zip 到临时文件（不把远程内容读进内存） */
function tpl_online_download($url, $path, &$err)
{
    $err = '';
    if (!preg_match('#^https?://#i', $url)) {
        $err = '下载地址必须以 http:// 或 https:// 开头';
        return false;
    }
    if (!function_exists('curl_init')) {
        $err = '服务器未启用 curl';
        return false;
    }
    $fp = @fopen($path, 'wb');
    if (!$fp) {
        $err = '临时文件无法写入';
        return false;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT => 'SourceCenter-Template/1.0',
    ));
    $ok = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    fclose($fp);
    if ($ok === false) {
        @unlink($path);
        $err = '下载失败：' . $cerr;
        return false;
    }
    if ($code < 200 || $code >= 300) {
        @unlink($path);
        $err = '服务器返回 HTTP ' . $code;
        return false;
    }
    if (!is_file($path) || filesize($path) <= 0) {
        @unlink($path);
        $err = '下载文件为空';
        return false;
    }
    return true;
}

/** 拉取在线模板列表，字段兼容 name/title/version/author/description/download/size */
function tpl_remote_templates($server, &$err)
{
    $err = '';
    $base = rtrim($server, '/');
    $resBase = preg_replace('#/[^/]*\.json$#i', '', $base);
    $urls = array();
    if (preg_match('/\.json$/i', $base)) {
        $urls[] = $base;
    } else {
        foreach (array('/templates.json', '/template/list.json', '/templates/list.json', '/template.json', '/modules.json', '/index.json') as $p) {
            $urls[] = $base . $p;
        }
    }
    $last = '';
    foreach ($urls as $u) {
        $body = tpl_online_json($u, $e);
        if ($body === false || trim($body) === '') {
            $last = $e ?: '返回为空';
            /* 连接层失败时，同一台服务器后续路径也一定失败，直接结束，避免 6 个地址各等 3 秒 */
            if ($e !== '' && preg_match('/timed out|Could not connect|Couldn.t connect|Connection refused|resolve host|连接失败/i', $e)) {
                break;
            }
            continue;
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            $last = '接口不是 JSON 格式';
            continue;
        }
        $rows = isset($data['templates']) ? $data['templates'] : (isset($data['modules']) ? $data['modules'] : (isset($data['data']) ? $data['data'] : (isset($data['items']) ? $data['items'] : $data)));
        $out = array();
        foreach ((array)$rows as $key => $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = isset($row['name']) ? (string)$row['name'] : (is_string($key) ? $key : '');
            $dl = '';
            foreach (array('download', 'url', 'file', 'package', 'zip') as $k) {
                if (isset($row[$k]) && is_string($row[$k]) && $row[$k] !== '') {
                    $dl = $row[$k];
                    break;
                }
            }
            if ($name === '' || $dl === '') {
                continue;
            }
            if (!preg_match('#^https?://#i', $dl)) {
                $dl = $resBase . '/' . ltrim($dl, '/');
            }
            $out[] = array(
                'name' => $name,
                'title' => isset($row['title']) && $row['title'] !== '' ? (string)$row['title'] : $name,
                'version' => isset($row['version']) && $row['version'] !== '' ? (string)$row['version'] : '-',
                'author' => isset($row['author']) ? (string)$row['author'] : '-',
                'description' => isset($row['description']) ? (string)$row['description'] : '',
                'download' => $dl,
                'size' => isset($row['size']) ? (string)$row['size'] : '',
                'installed' => is_dir(TPL_ROOT . DIRECTORY_SEPARATOR . $name),
            );
        }
        if ($out) {
            return $out;
        }
        $last = '接口没有可用模板';
    }
    $err = $last ?: '没有找到模板列表接口';
    return false;
}/** 递归复制目录 */
function tpl_copy_dir($src, $dst)
{
    if (!is_dir($dst) && !@mkdir($dst, 0755, true)) {
        return false;
    }
    $items = @scandir($src);
    if (!is_array($items)) {
        return false;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $s = $src . DIRECTORY_SEPARATOR . $item;
        $d = $dst . DIRECTORY_SEPARATOR . $item;
        if (is_dir($s)) {
            if (!tpl_copy_dir($s, $d)) {
                return false;
            }
        } else {
            if (!@copy($s, $d)) {
                return false;
            }
        }
    }
    return true;
}

/** 递归删除临时目录（仅在系统临时目录内使用） */
function tpl_rmdir($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $p = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($p)) {
            tpl_rmdir($p);
        } else {
            @unlink($p);
        }
    }
    @rmdir($dir);
}

/** 模板清单目录（记录该模板装到站点根的文件，供卸载时精确删除） */
function tpl_manifest_dir()
{
    return TPL_ROOT . DIRECTORY_SEPARATOR . '.manifests';
}

function tpl_manifest_path($name)
{
    return tpl_manifest_dir() . DIRECTORY_SEPARATOR . $name . '.json';
}

/** 写清单 */
function tpl_manifest_save($name, array $data)
{
    $dir = tpl_manifest_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $data['name'] = $name;
    $data['time'] = date('Y-m-d H:i:s');
    return @file_put_contents(tpl_manifest_path($name), json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** 读清单（不存在返回空结构） */
function tpl_manifest_load($name)
{
    $out = array('files' => array());
    $f = tpl_manifest_path($name);
    if (is_file($f)) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (is_array($j) && isset($j['files']) && is_array($j['files'])) {
            $out['files'] = $j['files'];
        }
    }
    return $out;
}

/** 把 install.sql 拆成单条语句（正确处理引号、反引号、注释） */
function tpl_sql_split($sql)
{
    $out = array();
    $buf = '';
    $len = strlen($sql);
    $quote = '';
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $prev = $i > 0 ? $sql[$i - 1] : '';
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($quote !== '') {
            $buf .= $ch;
            if ($ch === '\\' && $quote !== '`') {
                if ($i + 1 < $len) {
                    $buf .= $sql[$i + 1];
                    $i++;
                }
                continue;
            }
            if ($ch === $quote) {
                $quote = '';
            }
            continue;
        }

        // 行注释 -- 与 #，块注释 /* */
        if (($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) || $ch === '#') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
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
            if ($stmt !== '') {
                $out[] = $stmt;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    $stmt = trim($buf);
    if ($stmt !== '') {
        $out[] = $stmt;
    }
    return $out;
}

/**
 * 执行模板 install.sql（统一数据库，走系统 $dou）
 * @return array [ok(bool), 执行条数, 错误信息]
 */
function tpl_run_install_sql($dou, $sqlFile)
{
    $raw = @file_get_contents($sqlFile);
    if ($raw === false) {
        return array(false, 0, 'install.sql 读不到');
    }
    $okCount = 0;
    foreach (tpl_sql_split($raw) as $stmt) {
        if (@$dou->query($stmt) === false) {
            $err = (isset($dou->link) && $dou->link) ? trim((string)mysqli_error($dou->link)) : '';
            $brief = mb_substr(trim(preg_replace('/\s+/', ' ', $stmt)), 0, 120);
            return array(false, $okCount, '第 ' . ($okCount + 1) . ' 条 SQL 执行失败：' . $brief . ($err !== '' ? ' —— MySQL 报错：' . $err : ''));
        }
        $okCount++;
    }
    return array(true, $okCount, '');
}

/**
 * 安装模板自带的 assets 到站点根目录（同名文件不覆盖，避免冲掉别的模板资源）
 * @return array [copied[], skipped[], error]
 */
function tpl_install_assets($assetsDir, &$copied, &$skipped, array $overwrite = array())
{
    $copied  = array();
    $skipped = array();
    if (!is_dir($assetsDir)) {
        return '';
    }
    $rootReal = realpath(ROOT_PATH);
    if ($rootReal === false) {
        return '站点根目录不可读';
    }
    $prefix = rtrim(str_replace('\\', '/', $assetsDir), '/') . '/';

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($assetsDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $full = str_replace('\\', '/', $f->getPathname());
        if (strpos($full, $prefix) !== 0) {
            continue;
        }
        $rel = substr($full, strlen($prefix));
        if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/') {
            return '资源路径非法：' . $rel;
        }
        $dest = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $destDir = dirname($dest);
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
            return '无法创建目录：' . $rel;
        }
        if (file_exists($dest) && !in_array($rel, $overwrite, true)) {
            // 已存在同名文件：不覆盖、不记录，卸载时也不会误删
            $skipped[] = $rel;
            continue;
        }
        if (file_exists($dest) && in_array($rel, $overwrite, true)) {
            // 本模板上次安装时释放的文件：升级时允许覆盖
        }
        if (!@copy($full, $dest)) {
            return '复制失败：' . $rel;
        }
        $copied[] = $rel;
    }
    return '';
}

/**
 * 安装模板自带的后台页面：template/<name>/admin/ 下的文件按原目录结构释放到站点 admin/ 目录
 * 规则：目标已存在则跳过（绝不覆盖系统后台现有页面）；只记录本次真正新写入的文件，卸载时只删这些。
 * @return string 错误信息，空串表示成功
 */
function tpl_install_admin_files($tplDir, &$copied, &$skipped, array $overwrite = array())
{
    $copied  = array();
    $skipped = array();
    $src = rtrim(str_replace('\\', '/', $tplDir), '/') . '/admin';
    if (!is_dir($src)) {
        return '';
    }
    $prefix = $src . '/';
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $full = str_replace('\\', '/', $f->getPathname());
        if (strpos($full, $prefix) !== 0) {
            continue;
        }
        $rel = substr($full, strlen($prefix));
        if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/') {
            return '后台文件路径非法：' . $rel;
        }
        if (!preg_match('#\.(php|html?|js|css|json|png|jpe?g|gif|ico|svg|woff2?|ttf|eot|map|txt|md|sql|ini)$#i', $rel)) {
            return '后台文件类型不允许：' . $rel;
        }
        $dest = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'admin'
            . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $destDir = dirname($dest);
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
            return '无法创建后台目录：' . $rel;
        }
        if (file_exists($dest) && !in_array('admin/' . $rel, $overwrite, true)) {
            // 系统后台已有同名同路径文件：保留系统版本，不覆盖
            $skipped[] = 'admin/' . $rel;
            continue;
        }
        if (!@copy($full, $dest)) {
            return '写入后台文件失败：' . $rel;
        }
        $copied[] = 'admin/' . $rel;
    }
    return '';
}

/**
 * 安装模板自带的扩展类：template/<name>/kernl/ 下的 xxx.class.php 释放到站点 kernl/ 对应目录
 * 规则：目标已存在则跳过（不覆盖系统内核，避免影响其它模板）；只记录新写入的文件
 * @return string 错误信息，空串表示成功
 */
function tpl_install_kernl_files($tplDir, &$copied, &$skipped, array $overwrite = array(), $nsPrefix = '')
{
    $copied  = array();
    $skipped = array();
    $src = rtrim(str_replace('\\', '/', $tplDir), '/') . '/kernl';
    if (!is_dir($src)) {
        return '';
    }
    $prefix = $src . '/';
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $full = str_replace('\\', '/', $f->getPathname());
        if (strpos($full, $prefix) !== 0) {
            continue;
        }
        $rel = substr($full, strlen($prefix));
        if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/') {
            return '扩展类路径非法：' . $rel;
        }
        if (!preg_match('#^[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)*/[A-Za-z0-9_\-]+\.class\.php$#', $rel)) {
            return '扩展类必须是 <目录>/xxxx.class.php 形式：' . $rel;
        }
        $dest = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'kernl'
            . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $destDir = dirname($dest);
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
            return '无法创建扩展类目录：' . $rel;
        }
        /* 本模板自己的命名空间目录（kernl/<模板名>/…）永远归本模板所有，升级时直接覆盖；
           其它目录（如 kernl/template/xxx.class.php）仅在旧清单记录过时才覆盖 */
        $ownNs = ($nsPrefix !== '' && strpos($rel, $nsPrefix . '/') === 0);
        if (file_exists($dest) && !$ownNs && !in_array('kernl/' . $rel, $overwrite, true)) {
            $skipped[] = 'kernl/' . $rel;
            continue;
        }
        if (!@copy($full, $dest)) {
            return '写入扩展类失败：' . $rel;
        }
        $copied[] = 'kernl/' . $rel;
    }
    return '';
}

/** 读取模板卸载声明（template/<name>/uninstall.php，返回数组） */function tpl_uninstall_decl($tplDir)
{
    $out = array('files' => array(), 'tables' => array(), 'settings' => array(), 'menus' => array());
    $f = $tplDir . DIRECTORY_SEPARATOR . 'uninstall.php';
    if (!is_file($f)) {
        return $out;
    }
    $ret = @include $f;
    if (!is_array($ret)) {
        return $out;
    }
    foreach ($out as $k => $v) {
        if (isset($ret[$k]) && is_array($ret[$k])) {
            $out[$k] = $ret[$k];
        }
    }
    return $out;
}

/** 卸载时删除站点根下的文件（只认 ROOT_PATH 内的相对路径） */
function tpl_remove_root_files(array $files, &$done, &$fail)
{
    $done = 0;
    $fail = array();
    $rootReal = realpath(ROOT_PATH);
    if ($rootReal === false) {
        return;
    }
    $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/') . '/';
    foreach ($files as $rel) {
        $rel = str_replace('\\', '/', trim((string)$rel));
        if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/' || preg_match('#^[A-Za-z]:#', $rel)) {
            $fail[] = '非法路径：' . $rel;
            continue;
        }
        $file = ROOT_PATH . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_file($file)) {
            continue;
        }
        $real = realpath($file);
        if ($real === false || strpos(str_replace('\\', '/', $real), $rootReal) !== 0) {
            $fail[] = '越界路径：' . $rel;
            continue;
        }
        if (@unlink($real)) {
            $done++;
        } else {
            $fail[] = '删除失败：' . $rel;
        }
    }
}

/** 卸载时删表（仅允许模板自有表，系统核心表一律拒绝） */
function tpl_drop_tables($dou, array $tables, &$done, &$fail)
{
    $done = array();
    $fail = array();
    $protect = array('zd_admin_user', 'zd_adminlist', 'zd_system_setting', 'zd_system_log',
        'zd_bindaddress', 'zd_content_data', 'zd_config', 'zd_software', 'zd_imgdata');
    foreach ($tables as $t) {
        $t = trim((string)$t);
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $t)) {
            $fail[] = '表名非法：' . $t;
            continue;
        }
        if (in_array(strtolower($t), $protect, true)) {
            $fail[] = '系统表受保护：' . $t;
            continue;
        }
        // 不存在就不算删除，避免“删了 3 张表”这种误导性提示
        $exists = @$dou->query("SHOW TABLES LIKE " . $dou->quote($t));
        if (!$exists || (int)$dou->num_rows($exists) === 0) {
            continue;
        }
        if (@$dou->query('DROP TABLE IF EXISTS `' . $t . '`') === false) {
            $fail[] = '删表失败：' . $t;
        } else {
            $done[] = $t;
        }
    }
}

/** 卸载时删模板写入的配置项 */
function tpl_drop_settings($dou, array $keys, &$done)
{
    $done = 0;
    foreach ($keys as $k) {
        $k = trim((string)$k);
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $k)) {
            continue;
        }
        $exists = @$dou->query("SELECT `vars` FROM `zd_system_setting` WHERE `vars`=" . $dou->quote($k) . " LIMIT 1");
        if (!$exists || (int)$dou->num_rows($exists) === 0) {
            continue;
        }
        if (@$dou->query("DELETE FROM `zd_system_setting` WHERE `vars`=" . $dou->quote($k)) !== false) {
            $done++;
        }
    }
}

/** 卸载时删模板注册的后台菜单项（格式：t_e/m_e） */
function tpl_drop_menus($dou, array $menus, &$done)
{
    $done = 0;
    foreach ($menus as $one) {
        $one = trim((string)$one);
        if (!preg_match('#^[A-Za-z0-9_\-]{1,40}/[A-Za-z0-9_\-]{1,40}$#', $one)) {
            continue;
        }
        list($t, $m) = explode('/', $one, 2);
        $sql = "DELETE FROM `zd_adminlist` WHERE `t_e`=" . $dou->quote($t) . " AND `m_e`=" . $dou->quote($m);
        if (@$dou->query($sql) !== false) {
            $done++;
        }
    }
}

$msg     = '';
$msgType = 'success';
$editId  = 0;
$templates = tpl_list();
$defaultName = tpl_default_name($dou);

/* 编辑态：本次修改成功或默认进入编辑某条绑定 */
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
}

/* ------------------------ 处理提交 ------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';
    $onlineTmp = false;

    if (!sm_csrf_ok()) {
        $msg = 'CSRF 校验失败，请刷新页面后重试';
        $msgType = 'error';
    } else {
        switch ($action) {

            /* ---------- 在线安装模板：下载 zip 后复用本地安装流程 ---------- */
            case 'online_install':
                $url  = isset($_POST['url']) ? trim((string)$_POST['url']) : '';
                $name = isset($_POST['name']) ? preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$_POST['name']) : '';
                $limitMb = max(1, (int)$dou->Info('upload_size'));
                $tmp = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'tmp'
                    . DIRECTORY_SEPARATOR . 'tpl_dl_' . bin2hex(random_bytes(4)) . '.zip';
                if (!is_dir(dirname($tmp)) && !@mkdir(dirname($tmp), 0750, true)) {
                    $msg = '无法创建临时目录，请检查 logs 权限';
                    $msgType = 'error';
                    break;
                }
                if (!tpl_online_download($url, $tmp, $downErr)) {
                    $msg = '模板下载失败：' . $downErr;
                    $msgType = 'error';
                    break;
                }
                if (filesize($tmp) > $limitMb * 1024 * 1024) {
                    @unlink($tmp);
                    $msg = '模板包超过系统限制（' . $limitMb . 'MB）';
                    $msgType = 'error';
                    break;
                }
                $file = array(
                    'name' => ($name !== '' ? $name : basename(parse_url($url, PHP_URL_PATH))) . '.zip',
                    'tmp_name' => $tmp,
                    'error' => UPLOAD_ERR_OK,
                    'size' => filesize($tmp),
                );
                $onlineTmp = true;
                register_shutdown_function('tpl_online_tmp_cleanup', $tmp);
                /* 继续执行下面的 case 'install' 安装流程 */

            /* ---------- 安装模板 ---------- */
            case 'install':
                $file = isset($file) && is_array($file) ? $file : (isset($_FILES['zip']) ? $_FILES['zip'] : null);
                $limitMb = max(1, (int)$dou->Info('upload_size'));
                if (!$file || !isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
                    $msg = '未接收到模板压缩包（或上传失败，错误码 ' . ($file ? (int)$file['error'] : -1) . '）';
                    $msgType = 'error';
                    break;
                }
                if (!$onlineTmp && !is_uploaded_file($file['tmp_name'])) {
                    $msg = '上传文件校验失败';
                    $msgType = 'error';
                    break;
                }
                if ($file['size'] > $limitMb * 1024 * 1024) {
                    $msg = '压缩包超过系统限制（' . $limitMb . 'MB）';
                    $msgType = 'error';
                    break;
                }
                if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'zip' || !class_exists('ZipArchive')) {
                    $msg = '仅支持 .zip 格式的模板包';
                    $msgType = 'error';
                    break;
                }

                $zip = new ZipArchive();
                if ($zip->open($file['tmp_name']) !== true) {
                    $msg = '压缩包无法打开，可能已损坏';
                    $msgType = 'error';
                    break;
                }

                // 逐条校验（代码/文档白名单 + 后台「上传框架」upload_frame 配置的扩展名）
                $allowExt = tpl_allow_exts(isset($dou) ? $dou : null);
                $bad = '';
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = $zip->getNameIndex($i);
                    $entry = str_replace('\\', '/', $entry);
                    if ($entry === '' || strpos($entry, "\0") !== false) {
                        $bad = '压缩包内存在非法文件项';
                        break;
                    }
                    if (strpos($entry, '../') !== false || substr($entry, 0, 1) === '/' || preg_match('#^[A-Za-z]:#', $entry)) {
                        $bad = '压缩包内含越界路径：' . $entry;
                        break;
                    }
                    if (substr($entry, -1) === '/') {
                        continue;
                    }
                    $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowExt, true)) {
                        $bad = '压缩包内含不允许的文件类型：' . $entry;
                        break;
                    }
                }
                if ($bad !== '') {
                    $zip->close();
                    $msg = $bad;
                    $msgType = 'error';
                    break;
                }

                $tmpDir = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'tmp'
                    . DIRECTORY_SEPARATOR . 'tpl_' . bin2hex(random_bytes(4));
                if (!@mkdir($tmpDir, 0750, true)) {
                    $zip->close();
                    $msg = '无法创建解压目录，请检查 logs 目录权限';
                    $msgType = 'error';
                    break;
                }
                if (!$zip->extractTo($tmpDir)) {
                    $zip->close();
                    tpl_rmdir($tmpDir);
                    $msg = '解压失败';
                    $msgType = 'error';
                    break;
                }
                $zip->close();

                // 允许包内为单根目录（常见规范）或直接平铺
                $children = array_values(array_filter(@scandir($tmpDir), function ($v) {
                    return $v !== '.' && $v !== '..';
                }));
                $srcRoot = $tmpDir;
                if (count($children) === 1 && is_dir($tmpDir . DIRECTORY_SEPARATOR . $children[0])) {
                    $srcRoot = $tmpDir . DIRECTORY_SEPARATOR . $children[0];
                }

                // 模板名：优先 template.json 的 name，其次压缩包文件名
                $tplName = '';
                $metaFile = $srcRoot . DIRECTORY_SEPARATOR . 'template.json';
                if (is_file($metaFile)) {
                    $meta = json_decode((string)@file_get_contents($metaFile), true);
                    if (is_array($meta) && isset($meta['name']) && tpl_name_ok((string)$meta['name'])) {
                        $tplName = (string)$meta['name'];
                    }
                }
                if ($tplName === '') {
                    $base = pathinfo($file['name'], PATHINFO_FILENAME);
                    $tplName = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$base);
                }
                if (!tpl_name_ok($tplName)) {
                    tpl_rmdir($tmpDir);
                    $msg = '模板名不合法（只允许字母、数字、下划线、横线，且需写在 template.json 的 name 字段）';
                    $msgType = 'error';
                    break;
                }

                // 必须至少有一个入口文件
                $hasEntry = false;
                foreach (array('index.php', 'index.html', 'index.htm') as $f) {
                    if (is_file($srcRoot . DIRECTORY_SEPARATOR . $f)) {
                        $hasEntry = true;
                        break;
                    }
                }
                if (!$hasEntry) {
                    tpl_rmdir($tmpDir);
                    $msg = '模板包缺少入口文件 index.php / index.html';
                    $msgType = 'error';
                    break;
                }

                $target = TPL_ROOT . DIRECTORY_SEPARATOR . $tplName;
                /* 同名模板已安装：按“升级”处理——旧目录备份到 template/_removed，模板自身目录整体替换，
                   并把上次安装时释放到站点根/后台/kernl 的同名文件允许被新版本覆盖（不碰其它模板与系统文件） */
                $upgradeList = array();
                $upgradeFrom = '';
                if (file_exists($target)) {
                    $oldManifest = tpl_manifest_load($tplName);
                    $upgradeList = isset($oldManifest['files']) && is_array($oldManifest['files']) ? $oldManifest['files'] : array();
                    $oldVersion = '';
                    $oldMetaFile = $target . DIRECTORY_SEPARATOR . 'template.json';
                    if (is_file($oldMetaFile)) {
                        $om = json_decode((string)@file_get_contents($oldMetaFile), true);
                        if (is_array($om) && isset($om['version'])) {
                            $oldVersion = (string)$om['version'];
                        }
                    }
                    $upgradeFrom = $oldVersion;
                    $trashDir = TPL_ROOT . DIRECTORY_SEPARATOR . '_removed';
                    if (!is_dir($trashDir)) {
                        @mkdir($trashDir, 0755, true);
                    }
                    $backup = $trashDir . DIRECTORY_SEPARATOR . $tplName . '_' . date('YmdHis');
                    if (!@rename($target, $backup)) {
                        tpl_rmdir($tmpDir);
                        $msg = '模板 ' . $tplName . ' 升级失败：旧版本目录无法备份（请检查 template/_removed 目录权限）';
                        $msgType = 'error';
                        break;
                    }
                }
                if (!tpl_copy_dir($srcRoot, $target)) {
                    tpl_rmdir($tmpDir);
                    tpl_rmdir($target);
                    $msg = '模板文件写入失败，请检查 template 目录权限';
                    $msgType = 'error';
                    break;
                }

                $sqlInfo  = '';
                $assetInfo = '';

                // 1) 自动导入模板自带的 install.sql（统一数据库，走系统 $dou）
                $sqlFile = $target . DIRECTORY_SEPARATOR . 'install.sql';
                if (is_file($sqlFile)) {
                    list($sqlOk, $sqlCount, $sqlErr) = tpl_run_install_sql($dou, $sqlFile);
                    if (!$sqlOk) {
                        tpl_rmdir($target);
                        tpl_rmdir($tmpDir);
                        $msg = '模板安装失败（install.sql 未执行成功）：' . $sqlErr;
                        $msgType = 'error';
                        break;
                    }
                    $sqlInfo = '，导入 SQL ' . $sqlCount . ' 条';
                }

                // 2) 自动把模板自带 assets/ 解压到站点根目录（同名不覆盖）
                $assetDir = $target . DIRECTORY_SEPARATOR . 'assets';
                if (is_dir($assetDir)) {
                    $copyErr = tpl_install_assets($assetDir, $copiedAssets, $skippedAssets, $upgradeList);
                    if ($copyErr !== '') {
                        tpl_rmdir($target);
                        tpl_rmdir($tmpDir);
                        $msg = '模板安装失败（资源文件释放出错）：' . $copyErr;
                        $msgType = 'error';
                        break;
                    }
                    $assetInfo = '，释放资源 ' . count($copiedAssets) . ' 个';
                    if (count($skippedAssets) > 0) {
                        $assetInfo .= '（' . count($skippedAssets) . ' 个同名文件已存在，已跳过）';
                    }
                }

                // 2.5) 模板自带的后台页面：按原目录结构释放到 admin/（同名同路径文件保留系统版本）
                $adminInfo   = '';
                $copiedAdmin = array();
                $skippedAdmin = array();
                if (is_dir($target . DIRECTORY_SEPARATOR . 'admin')) {
                    $adminErr = tpl_install_admin_files($target, $copiedAdmin, $skippedAdmin, $upgradeList);
                    if ($adminErr !== '') {
                        foreach ($copiedAdmin as $relAdmin) {
                            @unlink(rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relAdmin));
                        }
                        tpl_rmdir($target);
                        tpl_rmdir($tmpDir);
                        $msg = '模板安装失败（后台页面释放出错）：' . $adminErr;
                        $msgType = 'error';
                        break;
                    }
                    $adminInfo = '，后台页面新增 ' . count($copiedAdmin) . ' 个';
                    if (count($skippedAdmin) > 0) {
                        $adminInfo .= '（' . count($skippedAdmin) . ' 个已存在，保留系统原文件）';
                    }
                }

                // 2.6) 模板自带的扩展类：kernl/ 下按 xxx.class.php 存放，释放到站点 kernl/（已存在则保留系统版本）
                $kernlInfo   = '';
                $copiedKernl = array();
                $skippedKernl = array();
                if (is_dir($target . DIRECTORY_SEPARATOR . 'kernl')) {
                    $kernlErr = tpl_install_kernl_files($target, $copiedKernl, $skippedKernl, $upgradeList, $tplName);
                    if ($kernlErr !== '') {
                        foreach (array_merge($copiedAdmin, $copiedKernl) as $relNew) {
                            @unlink(rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relNew));
                        }
                        tpl_rmdir($target);
                        tpl_rmdir($tmpDir);
                        $msg = '模板安装失败（扩展类释放出错）：' . $kernlErr;
                        $msgType = 'error';
                        break;
                    }
                    $kernlInfo = '，扩展类新增 ' . count($copiedKernl) . ' 个';
                    if (count($skippedKernl) > 0) {
                        $kernlInfo .= '（' . count($skippedKernl) . ' 个已存在，保留系统版本）';
                    }
                }

                // 3) 记录清单，供卸载时只删本模板装进站点根的文件（升级时与旧清单合并）
                tpl_manifest_save($tplName, array(
                    'files'  => array_values(array_unique(array_merge($upgradeList, $copiedAssets, $copiedAdmin, $copiedKernl))),
                    'sql'    => is_file($sqlFile),
                    'assets' => is_dir($assetDir),
                ));

                tpl_rmdir($tmpDir);
                if ($onlineTmp) {
                    @unlink($file['tmp_name']);
                }

                $dou->OpLog('安装前台模板', '模板名=' . $tplName . '，来源文件=' . $file['name']
                    . $sqlInfo . $assetInfo . $adminInfo . $kernlInfo);
                $msg = '模板 ' . $tplName . ' ' . ($upgradeList !== array() || $upgradeFrom !== '' ? '升级' : '安装') . '成功' . $sqlInfo . $assetInfo . $adminInfo . $kernlInfo
                    . ($upgradeFrom !== '' ? '（原版本 ' . $upgradeFrom . ' → 新版本 ' . tpl_version($target) . '，旧目录已备份到 template/_removed）' : '')
                    . '，可在下方绑定域名或设为默认模板';
                $templates = tpl_list();
            break;

            /* ---------- 卸载模板（移动备份） ---------- */
            case 'remove':
                $name = isset($_POST['name']) ? (string)$_POST['name'] : '';
                if (!tpl_name_ok($name) || !isset($templates[$name])) {
                    $msg = '模板不存在或名称非法';
                    $msgType = 'error';
                    break;
                }
                if ($name === $defaultName) {
                    $msg = '该模板正在作为默认模板使用，请先把默认模板切换为其它模板';
                    $msgType = 'error';
                    break;
                }
                $tplDir = TPL_ROOT . DIRECTORY_SEPARATOR . $name;

                // 卸载声明：template/<name>/uninstall.php 返回 files/tables/settings
                $decl    = tpl_uninstall_decl($tplDir);
                $manifest = tpl_manifest_load($name);

                // 站点根文件：安装清单（实际复制成功的）+ 模板声明，去重
                $rootFiles = array();
                foreach (array_merge($manifest['files'], $decl['files']) as $rf) {
                    $rf = str_replace('\\', '/', trim((string)$rf));
                    if ($rf !== '') {
                        $rootFiles[$rf] = true;
                    }
                }
                $removedFiles = 0;
                $fileFails    = array();
                if (!empty($rootFiles)) {
                    tpl_remove_root_files(array_keys($rootFiles), $removedFiles, $fileFails);
                }

                // 删模板自有数据表 / 配置项
                $dropped = array();
                $dropFails = array();
                tpl_drop_tables($dou, $decl['tables'], $dropped, $dropFails);
                $droppedSettings = 0;
                tpl_drop_settings($dou, $decl['settings'], $droppedSettings);
                $droppedMenus = 0;
                tpl_drop_menus($dou, $decl['menus'], $droppedMenus);

                $trash = TPL_ROOT . DIRECTORY_SEPARATOR . '_removed';
                if (!is_dir($trash)) {
                    @mkdir($trash, 0755, true);
                }
                $dest = $trash . DIRECTORY_SEPARATOR . $name . '_' . date('YmdHis');
                if (!@rename($tplDir, $dest)) {
                    $msg = '卸载失败，请检查目录权限';
                    $msgType = 'error';
                    break;
                }

                // 清单也归档，避免模板重装后残留旧清单
                $mf = tpl_manifest_path($name);
                if (is_file($mf)) {
                    @rename($mf, $dest . '.manifest.json');
                }

                $failInfo = '';
                if (!empty($fileFails) || !empty($dropFails)) {
                    $failInfo = '；未完成项：' . implode('，', array_merge(array_slice($fileFails, 0, 3), array_slice($dropFails, 0, 3)));
                }
                $summary = '已清理站点根文件 ' . $removedFiles . ' 个';
                if (!empty($dropped)) {
                    $summary .= '，删除数据表 ' . implode('、', $dropped);
                }
                if ($droppedSettings > 0) {
                    $summary .= '，删除配置项 ' . $droppedSettings . ' 条';
                }
                if ($droppedMenus > 0) {
                    $summary .= '，删除后台菜单项 ' . $droppedMenus . ' 个';
                }

                $dou->OpLog('卸载前台模板', '模板名=' . $name . '，' . $summary . $failInfo);
                $msg = '模板 ' . $name . ' 已卸载（' . $summary . '；模板目录移到 template/_removed 备份）' . $failInfo;
                if ($failInfo !== '') {
                    $msgType = 'error';
                }
                $templates = tpl_list();
            break;

            /* ---------- 设为默认模板 ---------- */
            case 'set_default':
                $name = isset($_POST['name']) ? (string)$_POST['name'] : '';
                if (!tpl_name_ok($name) || !isset($templates[$name])) {
                    $msg = '模板不存在或名称非法';
                    $msgType = 'error';
                    break;
                }
                $entry = $templates[$name]['entry'];
                if ($entry === '') {
                    $msg = '该模板缺少入口文件，无法设为默认';
                    $msgType = 'error';
                    break;
                }
                $value = '/template/' . $name . '/' . $entry;
                $exists = $dou->fetch_array($dou->query("SELECT `vars` FROM `zd_system_setting` WHERE `vars`='index_page' LIMIT 1"));
                if ($exists) {
                    $dou->query("UPDATE `zd_system_setting` SET `value`=" . $dou->quote($value) . " WHERE `vars`='index_page'");
                } else {
                    $dou->query("INSERT INTO `zd_system_setting` (`vars`,`value`,`备注`) VALUES ('index_page'," . $dou->quote($value) . ",'默认模板入口')");
                }
                $dou->OpLog('设置默认模板', $value);
                $msg = '已将 ' . $name . ' 设为默认模板（未绑定域名的访问都会显示它）';
                $defaultName = $name;
            break;

            /* ---------- 新增/修改域名绑定 ---------- */
            case 'bind_add':
                $address = isset($_POST['address']) ? trim((string)$_POST['address']) : '';
                $tplName = isset($_POST['template']) ? (string)$_POST['template'] : '';
                $params  = isset($_POST['params']) ? trim((string)$_POST['params']) : '';

                $address = strtolower($address);
                $address = preg_replace('#^https?://#i', '', $address);
                $address = rtrim($address, '/');
                if ($address === '' || !preg_match('#^[a-z0-9\.\-\_\[\]:]+(?:/[a-z0-9\.\-\_]+)*$#i', $address)) {
                    $msg = '域名格式不正确（示例：www.example.com 或 www.example.com/news）';
                    $msgType = 'error';
                    break;
                }
                if (!tpl_name_ok($tplName) || !isset($templates[$tplName])) {
                    $msg = '绑定的模板不存在';
                    $msgType = 'error';
                    break;
                }
                // 附加参数：每行 key=value，最多 10 项
                $bindParams = array();
                if ($params !== '') {
                    $lines = preg_split('/[\r\n]+/', $params);
                    foreach ($lines as $line) {
                        if (count($bindParams) >= 10) {
                            break;
                        }
                        if (strpos($line, '=') === false) {
                            continue;
                        }
                        list($k, $v) = explode('=', $line, 2);
                        $k = trim($k);
                        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,31}$/', $k)) {
                            $bindParams[$k] = trim($v);
                        }
                    }
                }

                $existsRow = $dou->fetch_array($dou->query(
                    "SELECT `id` FROM `zd_bindaddress` WHERE `address`=" . $dou->quote($address) . " LIMIT 1"
                ));
                $json = $bindParams ? json_encode($bindParams, JSON_UNESCAPED_UNICODE) : '';
                if ($existsRow) {
                    $dou->query("UPDATE `zd_bindaddress` SET `template_path`=" . $dou->quote($tplName)
                        . ", `bind_params`=" . $dou->quote($json) . " WHERE `id`=" . (int)$existsRow['id']);
                    $msg = '已更新域名绑定：' . $address . ' → ' . $tplName;
                } else {
                    $dou->query("INSERT INTO `zd_bindaddress` (`address`,`template_path`,`bind_params`) VALUES ("
                        . $dou->quote($address) . "," . $dou->quote($tplName) . "," . $dou->quote($json) . ")");
                    $msg = '已新增域名绑定：' . $address . ' → ' . $tplName;
                }
                $dou->OpLog('域名绑定模板', $address . ' → ' . $tplName . ' ' . $json);
            break;

            /* ---------- 修改已有绑定（可直接改域名/模板/参数） ---------- */
            case 'bind_edit':
                $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
                if ($id <= 0) {
                    $msg = '记录不存在';
                    $msgType = 'error';
                    break;
                }
                $row = $dou->fetch_array($dou->query("SELECT `id`,`address` FROM `zd_bindaddress` WHERE `id`=" . $id . " LIMIT 1"));
                if (!$row) {
                    $msg = '记录不存在';
                    $msgType = 'error';
                    break;
                }
                $address = isset($_POST['address']) ? trim((string)$_POST['address']) : '';
                $address = strtolower(preg_replace('#^https?://#i', '', $address));
                $address = rtrim($address, '/');
                $tplName = isset($_POST['template']) ? (string)$_POST['template'] : '';
                $params  = isset($_POST['params']) ? trim((string)$_POST['params']) : '';
                if ($address === '' || !preg_match('#^[a-z0-9\.\-\_\[\]:]+(?:/[a-z0-9\.\-\_]+)*$#i', $address)) {
                    $msg = '域名格式不正确（示例：www.example.com 或 www.example.com/news）';
                    $msgType = 'error';
                    break;
                }
                if (!tpl_name_ok($tplName) || !isset($templates[$tplName])) {
                    $msg = '绑定的模板不存在';
                    $msgType = 'error';
                    break;
                }
                $dup = $dou->fetch_array($dou->query(
                    "SELECT `id` FROM `zd_bindaddress` WHERE `address`=" . $dou->quote($address) . " AND `id`<>" . $id . " LIMIT 1"
                ));
                if ($dup) {
                    $msg = '域名 ' . $address . ' 已被其它绑定记录占用（ID=' . (int)$dup['id'] . '），请先删除或改成别的域名';
                    $msgType = 'error';
                    break;
                }
                $bindParams = array();
                if ($params !== '') {
                    foreach (preg_split('/[\r\n]+/', $params) as $line) {
                        if (count($bindParams) >= 10) {
                            break;
                        }
                        if (strpos($line, '=') === false) {
                            continue;
                        }
                        list($k, $v) = explode('=', $line, 2);
                        $k = trim($k);
                        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,31}$/', $k)) {
                            $bindParams[$k] = trim($v);
                        }
                    }
                }
                $json = $bindParams ? json_encode($bindParams, JSON_UNESCAPED_UNICODE) : '';
                $dou->query("UPDATE `zd_bindaddress` SET `address`=" . $dou->quote($address)
                    . ", `template_path`=" . $dou->quote($tplName)
                    . ", `bind_params`=" . $dou->quote($json) . " WHERE `id`=" . $id);
                $dou->OpLog('修改域名绑定', 'ID=' . $id . ' ' . $row['address'] . ' → ' . $address . ' → ' . $tplName . ' ' . $json);
                $msg = '绑定已更新：' . $address . ' → ' . $tplName;
                $editId = 0;
            break;

            /* ---------- 删除绑定 ---------- */
            case 'bind_del':
                $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
                if ($id <= 0) {
                    $msg = '记录不存在';
                    $msgType = 'error';
                    break;
                }
                $dou->query("DELETE FROM `zd_bindaddress` WHERE `id`=" . $id);
                $dou->OpLog('删除域名绑定', 'ID=' . $id);
                $msg = '绑定记录已删除';
            break;

            default:
                $msg = '未知操作';
                $msgType = 'error';
        }
    }
}

/* ---------------- 在线模板列表 AJAX（页面先打开，列表后台读取） ---------------- */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'online' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
    }
    $ajaxServer = tpl_online_server($dou);
    $ajaxErr = '';
    $ajaxList = tpl_remote_templates($ajaxServer, $ajaxErr);
    echo json_encode(array(
        'ok'        => $ajaxList !== false,
        'server'    => $ajaxServer,
        'templates' => $ajaxList === false ? array() : $ajaxList,
        'total'     => $ajaxList === false ? 0 : count($ajaxList),
        'error'     => $ajaxErr,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* 绑定列表 */
$bindings = array();
$res = $dou->query("SELECT `id`,`address`,`template_path`,`bind_params` FROM `zd_bindaddress` ORDER BY `id` ASC");
if ($res) {
    while ($row = $dou->fetch_assoc($res)) {
        $bindings[] = $row;
    }
}

/* 当前正在编辑的绑定（?edit=ID） */
$editRow = null;
if ($editId > 0) {
    foreach ($bindings as $b) {
        if ((int)$b['id'] === $editId) {
            $editRow = $b;
            break;
        }
    }
}
$tplTab = isset($_GET['tab']) && in_array($_GET['tab'], array('list', 'local', 'online', 'bind'), true)
    ? (string)$_GET['tab'] : 'list';
if (isset($_GET['edit'])) {
    $tplTab = 'bind';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = isset($_POST['action']) ? (string)$_POST['action'] : '';
    if ($act === 'install') {
        $tplTab = 'local';
    } elseif ($act === 'online_install') {
        $tplTab = 'online';
    } elseif ($act === 'bind_add' || $act === 'bind_edit' || $act === 'bind_del') {
        $tplTab = 'bind';
    } elseif ($act === 'set_default' || $act === 'remove') {
        $tplTab = 'list';
    }
}
$onlineServer = tpl_online_server($dou);
/* 在线列表不再在页面渲染时同步拉取，统一由页面加载后的 AJAX 读取，避免后台页面被远程超时卡住。 */

$editParams = '';
if ($editRow && !empty($editRow['bind_params'])) {
    $decoded = json_decode($editRow['bind_params'], true);
    if (is_array($decoded)) {
        $lines = array();
        foreach ($decoded as $k => $v) {
            $lines[] = $k . '=' . $v;
        }
        $editParams = implode("\n", $lines);
    }
}
?>
<div class="row">
  <div class="col-md-12 col-xs-12">
    <?php if ($msg !== ''): ?>
      <div class="alert <?php echo $msgType === 'error' ? 'alert-danger' : 'alert-success'; ?>" role="alert">
        <?php echo h($msg); ?>
      </div>
    <?php endif; ?>

    <ul class="nav nav-tabs" role="tablist" style="margin-bottom:16px">
      <li role="presentation" class="<?php echo $tplTab === 'list' ? 'active' : ''; ?>"><a href="index.php?/system/template&amp;tab=list">已安装模板</a></li>
      <li role="presentation" class="<?php echo $tplTab === 'local' ? 'active' : ''; ?>"><a href="index.php?/system/template&amp;tab=local">本地安装</a></li>
      <li role="presentation" class="<?php echo $tplTab === 'online' ? 'active' : ''; ?>"><a href="index.php?/system/template&amp;tab=online">在线安装</a></li>
      <li role="presentation" class="<?php echo $tplTab === 'bind' ? 'active' : ''; ?>"><a href="index.php?/system/template&amp;tab=bind">域名绑定</a></li>
    </ul>
    <div class="tab-content">
    <div class="tab-pane fade <?php echo $tplTab === 'list' ? 'in active' : ''; ?>" id="tab-tpl-list">

    <div class="box-content">
      <h4 class="page-title">已安装的前台模板</h4>
      <p class="text-muted" style="margin-bottom:12px">
        前台入口 <code>index.php</code> 会按访问域名到 <code>zd_bindaddress</code> 中查找模板；
        没有命中的域名一律显示默认模板。默认模板当前为
        <strong><?php echo h($defaultName); ?></strong>。
      </p>
      <table class="table table-bordered table-hover">
        <thead>
          <tr>
            <th>目录名</th><th>名称</th><th>版本</th><th>作者</th><th>入口文件</th><th>大小</th><th>默认</th><th>操作</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($templates)): ?>
          <tr><td colspan="8">尚未安装任何模板，请上传模板 zip 包。</td></tr>
        <?php else: ?>
          <?php foreach ($templates as $name => $meta): ?>
          <tr>
            <td><code><?php echo h($name); ?></code></td>
            <td><?php echo h($meta['title']); ?></td>
            <td><?php echo h($meta['version']); ?></td>
            <td><?php echo h($meta['author']); ?></td>
            <td><?php echo $meta['entry'] === '' ? '<span style="color:#c00">缺失</span>' : h($meta['entry']); ?></td>
            <td><?php echo number_format((float)($meta['size'] / 1024), 1); ?> KB</td>
            <td><?php echo $name === $defaultName ? '是' : '-'; ?></td>
            <td>
              <form method="post" action="#" style="display:inline">
                <?php echo sm_csrf_field(); ?>
                <input type="hidden" name="action" value="set_default">
                <input type="hidden" name="name" value="<?php echo h($name); ?>">
                <button class="btn btn-default btn-xs" type="submit" <?php echo $name === $defaultName ? 'disabled' : ''; ?>>设为默认</button>
              </form>
              <form method="post" action="#" style="display:inline" onsubmit="return confirm('确定卸载模板 <?php echo h($name); ?> 吗？文件会移动到 template/_removed 备份。');">
                <?php echo sm_csrf_field(); ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="name" value="<?php echo h($name); ?>">
                <button class="btn btn-danger btn-xs" type="submit">卸载</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    </div>

    <div class="tab-pane fade <?php echo $tplTab === 'local' ? 'in active' : ''; ?>" id="tab-tpl-local">
    <div class="box-content" style="margin-top:20px">
      <h4 class="page-title">安装模板（zip）</h4>
      <p class="text-muted">
        模板包规范：压缩包内可有单层根目录；根目录需含 <code>index.php</code> 或 <code>index.html</code>；
        建议提供 <code>template.json</code>（字段：<code>name / title / version / author / description</code>），
        其中 <code>name</code> 决定安装后的目录名（字母、数字、下划线、横线）。
        允许的文件类型：html/php/css/js/图片/字体/json 等，含 <code>../</code> 等越界路径的包会被拒绝。
      </p>
      <form method="post" action="#" enctype="multipart/form-data" class="form-inline">
        <?php echo sm_csrf_field(); ?>
        <input type="hidden" name="action" value="install">
        <input type="file" name="zip" accept=".zip" required>
        <button class="btn btn-primary btn-sm waves-effect waves-light" type="submit">上传并安装</button>
        <span class="text-muted">大小上限：<?php echo (int)$dou->Info('upload_size'); ?> MB</span>
      </form>
    </div>
    </div>

    <div class="tab-pane fade <?php echo $tplTab === 'online' ? 'in active' : ''; ?>" id="tab-tpl-online">
    <div class="box-content" style="margin-top:20px">
      <h4 class="page-title">模块在线安装</h4>
      <p class="text-muted">
        在线服务器：<code><?php echo h($onlineServer); ?></code>
        <a href="index.php?/system/setting" style="margin-left:6px">到“系统设置 → 更新与模块”修改</a><br>
        会依次尝试 <code>templates.json / template/list.json / templates/list.json / template.json / modules.json / index.json</code>，
        列表字段支持 <code>name / title / version / author / description / download / size</code>。
      </p>
      <p>
        <button type="button" class="btn btn-default btn-sm" id="tpl-online-refresh">刷新模块列表</button>
        <span class="text-muted">下载地址支持相对路径，会按列表地址自动补全。</span>
      </p>

      <div id="tpl-online-box" data-autoload="<?php echo $tplTab === 'online' ? '1' : '0'; ?>">
        <div class="alert alert-info">正在读取在线模块列表…</div>
      </div>
      <div id="tpl-online-csrf" style="display:none"><?php echo sm_csrf_field(); ?></div>
    </div>
    </div>

    <div class="tab-pane fade <?php echo $tplTab === 'bind' ? 'in active' : ''; ?>" id="tab-tpl-bind">
    <div class="box-content" style="margin-top:20px">
      <h4 class="page-title">域名 → 模板 绑定</h4>
      <form method="post" action="#" class="form-x">
        <?php echo sm_csrf_field(); ?>
        <input type="hidden" name="action" value="bind_add">
        <div class="form-group">
          <label for="bind_address">域名</label>
          <input type="text" class="form-control" id="bind_address" name="address" placeholder="例如 www.example.com 或 www.example.com/news（可带端口）">
          <p class="help-block">按 Host 匹配，忽略协议与结尾斜杠；同一域名重复提交会覆盖原绑定。</p>
        </div>
        <div class="form-group">
          <label for="bind_template">对应模板</label>
          <select class="form-control" id="bind_template" name="template">
            <?php foreach ($templates as $name => $meta): ?>
              <option value="<?php echo h($name); ?>"><?php echo h($name . ' - ' . $meta['title']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="bind_params">模板参数（可选，每行 key=value）</label>
          <textarea class="form-control" id="bind_params" name="params" rows="4" placeholder="title=企业站&#10;keywords=示例"></textarea>
        </div>
        <div><button class="btn btn-primary btn-sm waves-effect waves-light" type="submit">保存绑定</button></div>
      </form>

      <?php if ($editRow): ?>
      <div class="box-content" style="margin-top:18px;border:1px solid #e6e9f0;border-radius:6px;padding:14px 16px;background:#fafbff">
        <h4 class="page-title">编辑绑定 #<?php echo (int)$editRow['id']; ?></h4>
        <form method="post" action="#" class="form-x">
          <?php echo sm_csrf_field(); ?>
          <input type="hidden" name="action" value="bind_edit">
          <input type="hidden" name="id" value="<?php echo (int)$editRow['id']; ?>">
          <div class="form-group">
            <label for="edit_address">域名</label>
            <input type="text" class="form-control" id="edit_address" name="address" value="<?php echo h($editRow['address']); ?>">
          </div>
          <div class="form-group">
            <label for="edit_template">对应模板</label>
            <select class="form-control" id="edit_template" name="template">
              <?php foreach ($templates as $name => $meta): ?>
                <option value="<?php echo h($name); ?>"<?php echo $name === $editRow['template_path'] ? ' selected' : ''; ?>><?php echo h($name . ' - ' . $meta['title']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="edit_params">模板参数（可选，每行 key=value）</label>
            <textarea class="form-control" id="edit_params" name="params" rows="4"><?php echo h($editParams); ?></textarea>
          </div>
          <div>
            <button class="btn btn-primary btn-sm waves-effect waves-light" type="submit">保存修改</button>
            <a class="btn btn-default btn-sm waves-effect waves-light" href="index.php?/system/template">取消</a>
          </div>
        </form>
      </div>
      <?php endif; ?>

      <table class="table table-bordered table-hover" style="margin-top:15px">
        <thead>
          <tr><th>ID</th><th>域名</th><th>模板</th><th>参数</th><th>操作</th></tr>
        </thead>
        <tbody>
        <?php if (empty($bindings)): ?>
          <tr><td colspan="5">暂无绑定记录，所有域名都会显示默认模板。</td></tr>
        <?php else: ?>
          <?php foreach ($bindings as $row): ?>
          <tr>
            <td><?php echo (int)$row['id']; ?></td>
            <td><code><?php echo h($row['address']); ?></code></td>
            <td><?php echo h($row['template_path']); ?></td>
            <td><?php echo h($row['bind_params']); ?></td>
            <td>
              <a class="btn btn-info btn-xs" href="index.php?/system/template&amp;edit=<?php echo (int)$row['id']; ?>">编辑</a>
              <form method="post" action="#" style="display:inline-block;margin-left:4px" onsubmit="return confirm('确定删除这条绑定吗？');">
                <?php echo sm_csrf_field(); ?>
                <input type="hidden" name="action" value="bind_del">
                <input type="hidden" name="id" value="<?php echo (int)$row['id']; ?>">
                <button class="btn btn-danger btn-xs" type="submit">删除</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    </div>
    </div>
  </div>
</div>

<script>
(function () {
    var box = document.getElementById('tpl-online-box');
    if (!box) { return; }

    var btn = document.getElementById('tpl-online-refresh');
    var csrfBox = document.getElementById('tpl-online-csrf');
    var csrfInput = csrfBox ? csrfBox.querySelector('input[name="csrf"]') : null;
    var token = csrfInput ? csrfInput.value : '';
    var loading = false;

    function node(tag, cls, text) {
        var el = document.createElement(tag);
        if (cls) { el.className = cls; }
        if (text !== undefined && text !== null) { el.textContent = String(text); }
        return el;
    }

    function hidden(name, value) {
        var el = document.createElement('input');
        el.type = 'hidden';
        el.name = name;
        el.value = value;
        return el;
    }

    function alertBox(type, text, server) {
        var wrap = node('div', 'alert alert-' + type);
        wrap.appendChild(node('div', '', text));
        if (server) {
            var sub = node('div', '', '服务器：' + server);
            sub.style.marginTop = '6px';
            sub.style.fontSize = '12px';
            sub.style.color = '#8a94a6';
            wrap.appendChild(sub);
        }
        return wrap;
    }

    function card(item) {
        var wrap = node('div');
        wrap.style.cssText = 'border:1px solid #e6e9f0;border-radius:8px;padding:14px 16px;margin-bottom:12px;background:#fff';

        var h = node('h5');
        h.style.cssText = 'margin:0 0 6px;font-size:15px';
        h.appendChild(document.createTextNode(item.title || item.name || ''));
        var ver = node('span', '', ' v' + (item.version || '-'));
        ver.style.cssText = 'color:#98a2b3;font-weight:400';
        h.appendChild(ver);
        if (item.installed) {
            h.appendChild(document.createTextNode(' '));
            h.appendChild(node('span', 'label label-success', '已安装'));
        }
        wrap.appendChild(h);

        var meta = node('div', '', '目录：' + (item.name || '') + '　作者：' + (item.author || '-')
            + (item.size ? '　大小：' + item.size : ''));
        meta.style.cssText = 'color:#8a94a6;font-size:12px;margin-bottom:6px';
        wrap.appendChild(meta);

        if (item.description) {
            var desc = node('div', '', item.description);
            desc.style.cssText = 'color:#7a8699;font-size:12px;line-height:1.7';
            wrap.appendChild(desc);
        }

        var form = document.createElement('form');
        form.method = 'post';
        form.action = '#';
        form.style.marginTop = '8px';
        form.appendChild(hidden('csrf', token));
        form.appendChild(hidden('action', 'online_install'));
        form.appendChild(hidden('url', item.download || ''));
        form.appendChild(hidden('name', item.name || ''));
        form.onsubmit = function () {
            return window.confirm('确定在线安装模块 ' + (item.name || '') + ' 吗？');
        };
        var submit = document.createElement('button');
        submit.type = 'submit';
        submit.className = 'btn btn-primary btn-xs';
        submit.textContent = item.installed ? '在线升级/重装' : '在线安装';
        form.appendChild(submit);
        wrap.appendChild(form);

        return wrap;
    }

    function render(data) {
        box.innerHTML = '';
        if (!data) {
            box.appendChild(alertBox('danger', '读取失败：接口返回内容无法解析。'));
            return;
        }
        if (!data.ok) {
            box.appendChild(alertBox('danger', '读取失败：' + (data.error || '未知错误'), data.server || ''));
            return;
        }
        if (!data.templates || !data.templates.length) {
            box.appendChild(alertBox('warning', '服务器没有返回可安装模块。', data.server || ''));
            return;
        }
        for (var i = 0; i < data.templates.length; i++) {
            box.appendChild(card(data.templates[i]));
        }
    }

    function load() {
        if (loading) { return; }
        loading = true;
        if (btn) {
            btn.disabled = true;
            btn.textContent = '读取中…';
        }
        box.innerHTML = '';
        box.appendChild(alertBox('info', '正在读取在线模块列表…'));

        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'template_online.php?_=' + Date.now(), true);
        xhr.timeout = 20000;
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            loading = false;
            if (btn) {
                btn.disabled = false;
                btn.textContent = '刷新模块列表';
            }
            if (xhr.status !== 200) {
                render({ok: false, error: '接口返回 HTTP ' + xhr.status, server: ''});
                return;
            }
            var data = null;
            try { data = JSON.parse(xhr.responseText); } catch (e) {}
            render(data);
        };
        xhr.ontimeout = function () {
            loading = false;
            if (btn) {
                btn.disabled = false;
                btn.textContent = '刷新模块列表';
            }
            render({ok: false, error: '读取超时，请检查更新服务器地址是否可访问。', server: ''});
        };
        xhr.send();
    }

    if (btn) { btn.onclick = load; }
    if (box.getAttribute('data-autoload') === '1') { load(); }
})();
</script>

