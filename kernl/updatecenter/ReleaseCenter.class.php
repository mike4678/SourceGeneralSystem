<?php
/* ----------------------------------------------------
 * ReleaseCenter —— 更新中心发布数据层
 *
 * 供两处共用：
 *   1. 后台“更新中心”发布页（admin/system/release.php）
 *   2. 前台 updatecenter 模板的展示页与 API
 *
 * 数据结构：
 *   zd_updatecenter_products  产品（系统 / 模板）
 *   zd_updatecenter_versions  每个产品下的发布版本与 zip 包
 * ---------------------------------------------------- */
class ReleaseCenter
{
    const SYSTEM_CODE = 'source';

    /** 首次访问时自动建表，避免必须手工执行 SQL */
    public static function ensureSchema($db)
    {
        $db->query("CREATE TABLE IF NOT EXISTS `zd_updatecenter_products` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `type` VARCHAR(16) NOT NULL DEFAULT 'template',
            `code` VARCHAR(64) NOT NULL,
            `name` VARCHAR(120) NOT NULL,
            `description` TEXT,
            `author` VARCHAR(120) NOT NULL DEFAULT '',
            `template_dir` VARCHAR(64) NOT NULL DEFAULT '',
            `status` TINYINT NOT NULL DEFAULT 1,
            `created_at` DATETIME NULL,
            `updated_at` DATETIME NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_type_code` (`type`,`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $db->query("CREATE TABLE IF NOT EXISTS `zd_updatecenter_versions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `product_id` INT UNSIGNED NOT NULL,
            `version` VARCHAR(64) NOT NULL,
            `notes` TEXT,
            `is_force` TINYINT NOT NULL DEFAULT 0,
            `package` VARCHAR(255) NOT NULL DEFAULT '',
            `package_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
            `package_md5` CHAR(32) NOT NULL DEFAULT '',
            `package_sha256` CHAR(64) NOT NULL DEFAULT '',
            `status` VARCHAR(16) NOT NULL DEFAULT 'draft',
            `downloads` INT UNSIGNED NOT NULL DEFAULT 0,
            `release_date` DATETIME NULL,
            `created_at` DATETIME NULL,
            `updated_at` DATETIME NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_product_version` (`product_id`,`version`),
            KEY `idx_product_status` (`product_id`,`status`,`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        /* 发布包目录禁止直接访问，只允许通过 download.php 读取 */
        $storage = self::storageRoot();
        if (!is_dir($storage)) {
            @mkdir($storage, 0755, true);
        }
        $htaccess = $storage . DIRECTORY_SEPARATOR . '.htaccess';
        if (is_dir($storage) && !is_file($htaccess)) {
            @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
        }
    }

    public static function safeCode($value)
    {
        $value = strtolower(trim((string)$value));
        $value = preg_replace('/[^a-z0-9_\-]/', '', $value);
        return substr($value, 0, 64);
    }

    public static function safeVersion($value)
    {
        $value = trim((string)$value);
        $value = preg_replace('/[^0-9A-Za-z._\-]/', '', $value);
        return substr($value, 0, 64);
    }

    public static function storageRoot()
    {
        return rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'releases';
    }

    public static function packageRel($type, $code, $version)
    {
        $type = $type === 'system' ? 'system' : 'template';
        return 'data/releases/' . $type . '/' . self::safeCode($code) . '/' . self::safeVersion($version) . '.zip';
    }

    public static function packageAbs($rel)
    {
        $rel = str_replace(array('\\', '..'), array('/', ''), (string)$rel);
        return rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($rel, '/'));
    }

    public static function product($db, $type, $code)
    {
        $type = $db->escape_string((string)$type);
        $code = $db->escape_string(self::safeCode($code));
        $res = $db->query("SELECT * FROM `zd_updatecenter_products` WHERE `type`='{$type}' AND `code`='{$code}' LIMIT 1");
        return ($res && ($row = $db->fetch_assoc($res))) ? $row : null;
    }

    public static function products($db, $type = '')
    {
        $where = $type !== '' ? " WHERE `type`='" . $db->escape_string($type) . "'" : '';
        $res = $db->query("SELECT * FROM `zd_updatecenter_products`{$where} ORDER BY `id` ASC");
        $out = array();
        if ($res) {
            while ($row = $db->fetch_assoc($res)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    public static function latest($db, $productId, $publishedOnly = true)
    {
        $productId = (int)$productId;
        $statusSql = $publishedOnly ? " AND `status`='published'" : '';
        $res = $db->query("SELECT * FROM `zd_updatecenter_versions`
            WHERE `product_id`={$productId}{$statusSql}
            ORDER BY `id` DESC LIMIT 1");
        return ($res && ($row = $db->fetch_assoc($res))) ? $row : null;
    }

    public static function systemLatest($db, $code = self::SYSTEM_CODE)
    {
        $code = $db->escape_string(self::safeCode($code));
        $res = $db->query("SELECT v.*, p.`code`, p.`name` AS `product_name`, p.`description` AS `product_description`,
                p.`author` AS `product_author`
            FROM `zd_updatecenter_products` p
            INNER JOIN `zd_updatecenter_versions` v ON v.`product_id`=p.`id`
            WHERE p.`type`='system' AND p.`code`='{$code}' AND p.`status`=1 AND v.`status`='published'
            ORDER BY v.`id` DESC LIMIT 1");
        return ($res && ($row = $db->fetch_assoc($res))) ? $row : null;
    }

    public static function versions($db, $productId, $publishedOnly = true)
    {
        $productId = (int)$productId;
        $statusSql = $publishedOnly ? " AND `status`='published'" : '';
        $res = $db->query("SELECT * FROM `zd_updatecenter_versions`
            WHERE `product_id`={$productId}{$statusSql}
            ORDER BY `id` DESC");
        $out = array();
        if ($res) {
            while ($row = $db->fetch_assoc($res)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /** 模板在线列表：每个模板只返回最新已发布版本，字段兼容模板管理在线安装 */
    public static function templateCatalog($db, $downloadBase)
    {
        $out = array();
        foreach (self::products($db, 'template') as $p) {
            if ((int)$p['status'] !== 1) {
                continue;
            }
            $v = self::latest($db, (int)$p['id'], true);
            if (!$v) {
                continue;
            }
            $name = $p['template_dir'] !== '' ? $p['template_dir'] : $p['code'];
            $url  = $downloadBase . (strpos($downloadBase, '?') === false ? '?' : '&')
                . http_build_query(array(
                    'type'    => 'template',
                    'code'    => $p['code'],
                    'version' => $v['version'],
                ));
            $out[] = array(
                'name'        => $name,
                'title'       => $p['name'],
                'version'     => $v['version'],
                'author'      => $p['author'],
                'description' => $p['description'],
                'download'    => $url,
                'url'         => $url,
                'package'     => $url,
                'size'        => self::humanSize((int)$v['package_size']),
                'size_bytes'  => (int)$v['package_size'],
                'md5'         => $v['package_md5'],
                'sha256'      => $v['package_sha256'],
                'release_date'=> self::dateOnly($v['release_date']),
                'notes'       => (string)$v['notes'],
            );
        }
        return $out;
    }

    public static function humanSize($bytes)
    {
        $bytes = (int)$bytes;
        if ($bytes <= 0) {
            return '-';
        }
        $units = array('B', 'KB', 'MB', 'GB');
        $i = 0;
        $n = (float)$bytes;
        while ($n >= 1024 && $i < 3) {
            $n /= 1024;
            $i++;
        }
        return ($i === 0 ? (string)(int)$n : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.')) . ' ' . $units[$i];
    }

    public static function dateOnly($value)
    {
        $value = trim((string)$value);
        if ($value === '' || $value === '0000-00-00 00:00:00') {
            return '';
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d', $ts) : $value;
    }

    public static function datetime($value)
    {
        $ts = strtotime((string)$value);
        return $ts ? date('Y-m-d H:i', $ts) : '';
    }

    /**
     * 允许的包内扩展名：代码/文档固定白名单
     * + 后台「上传框架」zd_system_setting.upload_frame 配置的扩展名（音频、视频等）
     */
    public static function allowExts($db = null)
    {
        $allow = array('php', 'html', 'htm', 'css', 'js', 'json', 'sql', 'txt', 'md', 'png', 'jpg', 'jpeg',
            'gif', 'ico', 'svg', 'webp', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'map', 'ini', 'xml', 'lock',
            'example', 'yml', 'yaml', 'htaccess', 'db', 'log', 'csv', 'scss', 'sass', 'less', 'styl', 'gitignore', 'lrc');

        if (!$db && isset($GLOBALS['db'])) {
            $db = $GLOBALS['db'];
        }
        $raw = '';
        if ($db && method_exists($db, 'query') && method_exists($db, 'fetch_assoc')) {
            $res = @$db->query("SELECT `value` FROM `zd_system_setting` WHERE `vars` = 'upload_frame' LIMIT 1");
            if ($res && ($row = $db->fetch_assoc($res)) && isset($row['value'])) {
                $raw = (string)$row['value'];
            }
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

    /**
     * 轻量校验 zip：拒绝越界路径、绝对路径、空字节和危险扩展名
     * @return array [bool ok, string error]
     */
    public static function scanZip($file, $db = null)
    {
        if (!class_exists('ZipArchive')) {
            return array(false, '服务器未启用 ZipArchive 扩展');
        }
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            return array(false, '压缩包无法打开，可能已损坏');
        }
        $allow = self::allowExts($db);
        $bad = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if ($entry === '' || strpos($entry, "\0") !== false
                || strpos($entry, '../') !== false
                || substr($entry, 0, 1) === '/'
                || preg_match('#^[A-Za-z]:#', $entry)) {
                $bad = '压缩包内含非法路径：' . $entry;
                break;
            }
            if (substr($entry, -1) === '/') {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if ($ext !== '' && !in_array($ext, $allow, true)) {
                $bad = '压缩包内含不允许的文件类型：' . $entry;
                break;
            }
        }
        if ($bad === '') {
            // 系统更新包与模板包都建议带清单，但不是硬性要求
            if ($zip->locateName('update.json') === false && $zip->locateName('template.json') === false) {
                $bad = '';
            }
        }
        $zip->close();
        return array($bad === '', $bad);
    }

    public static function templateJson($file)
    {
        if (!class_exists('ZipArchive')) {
            return null;
        }
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            return null;
        }
        $raw = $zip->getFromName('template.json');
        if ($raw === false) {
            // 允许单层根目录
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                if (substr($name, -13) === 'template.json') {
                    $raw = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();
        if ($raw === false) {
            return null;
        }
        $data = json_decode((string)$raw, true);
        return is_array($data) ? $data : null;
    }

    public static function absoluteBase()
    {
        $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $dir = isset($_SERVER['UC_BASE_DIR'])
            ? (string)$_SERVER['UC_BASE_DIR']
            : (isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])) : '');
        if ($dir === '/' || $dir === '.') {
            $dir = '';
        }
        return $scheme . $host . rtrim($dir, '/');
    }

    /**
     * 生成站点根目录的静态接口文件：version.json、templates.json
     * 这样即使服务器没有把 /update.php 等路径重写到 index.php，
     * 后台 Updater 与模板在线安装仍可直接拿到 JSON。
     * 下载地址保持相对路径，由请求方按自己的服务器地址补全。
     * @return string 错误信息，空字符串表示成功
     */
    public static function syncPublicFiles($db)
    {
        $root = rtrim(ROOT_PATH, '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($root) || !is_writable($root)) {
            return '站点根目录不可写，无法生成 version.json / templates.json';
        }

        $latest = self::systemLatest($db, self::SYSTEM_CODE);
        if ($latest) {
            $package = 'download.php?' . http_build_query(array(
                'type'    => 'system',
                'code'    => $latest['code'],
                'version' => $latest['version'],
            ));
            $versionData = array(
                'ok'           => true,
                'version'      => $latest['version'],
                'new_version'  => $latest['version'],
                'latest'       => $latest['version'],
                'package'      => $package,
                'download_url' => $package,
                'notes'        => (string)$latest['notes'],
                'changelog'    => (string)$latest['notes'],
                'md5'          => (string)$latest['package_md5'],
                'sha256'       => (string)$latest['package_sha256'],
                'size'         => (int)$latest['package_size'],
                'force'        => !empty($latest['is_force']),
                'required'     => !empty($latest['is_force']),
                'release_date' => self::dateOnly($latest['release_date']),
            );
        } else {
            $versionData = array(
                'ok'          => true,
                'version'     => '0.0.0',
                'latest'      => '0.0.0',
                'package'     => '',
                'notes'       => '更新中心还没有发布系统版本',
                'force'       => false,
                'release_date'=> '',
            );
        }
        $templatesData = array(
            'ok'        => true,
            'templates' => self::templateCatalog($db, 'download.php'),
            'total'     => 0,
        );
        $templatesData['total'] = count($templatesData['templates']);

        $versionJson = json_encode($versionData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $templatesJson = json_encode($templatesData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($versionJson === false || $templatesJson === false) {
            return 'JSON 生成失败';
        }
        $ok1 = @file_put_contents($root . 'version.json', $versionJson);
        $ok2 = @file_put_contents($root . 'templates.json', $templatesJson);
        if ($ok1 === false || $ok2 === false) {
            return '写入 version.json / templates.json 失败，请检查站点根目录权限';
        }
        return '';
    }
}
