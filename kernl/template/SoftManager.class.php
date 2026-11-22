<?php
/* ---------------------------------------------------- */
/* 程序名称: 前台模板扩展类 - 软件管家（softmanager）
/* 位置约定: kernl/template/<Name>.class.php
/* 说明:
/*   1. 模板不独立连库，全部走内核统一连接 $db（Db 类）与系统函数 $dou（System 模块）。
/*   2. 数据表（由模板 install.sql 在统一库 newsource 中创建）:
/*        zd_software  软件信息
/*        zd_softmanager_type      软件分类
/*        zd_imgdata   Logo / 运行截图二进制
/*   3. 所有查询参数化，输出统一走 h() 转义。
/* ---------------------------------------------------- */

class SoftManager
{
    /** @var Db */
    private $db;
    /** @var System */
    private $sys;
    private $settingCache = array();

    public function __construct($db = null, $sys = null)
    {
        $this->db  = ($db instanceof Db) ? $db : (isset($GLOBALS['db']) ? $GLOBALS['db'] : null);
        $this->sys = ($sys && is_object($sys)) ? $sys : (isset($GLOBALS['dou']) ? $GLOBALS['dou'] : null);
        if (!$this->db) {
            throw new RuntimeException('内核数据库连接不可用');
        }
    }

    /* ---------------- 基础 ---------------- */

    /** 预处理查询（types 为空时直接 query） */
    private function q($sql, $types = '', array $params = array())
    {
        if ($types === '' || empty($params)) {
            return $this->db->query($sql);
        }
        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            return false;
        }
        $refs = array($types);
        foreach ($params as $k => $v) {
            $refs[] = &$params[$k];
        }
        if (!@call_user_func_array(array($stmt, 'bind_param'), $refs)) {
            return false;
        }
        if (!@$stmt->execute()) {
            return false;
        }
        return @$stmt->get_result();
    }

    /** 取系统设置（走 System::Info()，这是系统默认函数） */
    public function setting($key, $default = '')
    {
        $key = (string)$key;
        if (array_key_exists($key, $this->settingCache)) {
            return $this->settingCache[$key];
        }
        $val = '';
        if ($this->sys) {
            $val = (string)$this->sys->Info($key);
        }
        if ($val === '') {
            $val = $default;
        }
        $this->settingCache[$key] = $val;
        return $val;
    }

    /** 整数化 */
    public function toInt($v, $default = 0)
    {
        $v = filter_var($v, FILTER_VALIDATE_INT);
        return ($v === false) ? $default : $v;
    }

    /** 分页大小（模板专属设置优先，其次系统全局 pagedisplay） */
    public function pageSize()
    {
        $n = (int)$this->setting('softmanager_pagesize', '0');
        if ($n < 1 || $n > 200) {
            $n = (int)$this->setting('pagedisplay', '20');
        }
        if ($n < 1 || $n > 200) {
            $n = 20;
        }
        return $n;
    }

    /* ---------------- 分类与列表 ---------------- */

    /** 全部分类（按 uid 顺序） */
    public function categories()
    {
        $out = array();
        $res = $this->q('SELECT `type` FROM `zd_softmanager_type` ORDER BY `uid` ASC');
        if ($res) {
            while ($row = $this->db->fetch_assoc($res)) {
                $t = trim((string)$row['type']);
                if ($t !== '') {
                    $out[] = $t;
                }
            }
        }
        return $out;
    }

    /** 组装 WHERE（全部参数化） */
    private function buildWhere($client, $category, $keyword, &$types, &$params)
    {
        $where = array();
        $types = '';
        $params = array();

        $client = ($client === 'android') ? 'android' : 'pc';
        $where[] = '`softwaretype` = ?';
        $types  .= 's';
        $params[] = $client;

        $category = trim((string)$category);
        if ($category !== '') {
            $where[] = '`type` = ?';
            $types  .= 's';
            $params[] = $category;
        }

        $keyword = trim((string)$keyword);
        if ($keyword !== '') {
            $where[] = '`softname` LIKE ?';
            $types  .= 's';
            $params[] = '%' . $keyword . '%';
        }

        return empty($where) ? '' : (' WHERE ' . implode(' AND ', $where));
    }

    /** 统计条数 */
    public function countSoftware($client, $category = '', $keyword = '')
    {
        $types = '';
        $params = array();
        $whereSql = $this->buildWhere($client, $category, $keyword, $types, $params);
        $res = $this->q('SELECT COUNT(*) AS c FROM `zd_software`' . $whereSql, $types, $params);
        if (!$res) {
            return 0;
        }
        $row = $this->db->fetch_assoc($res);
        return $row ? (int)$row['c'] : 0;
    }

    /** 列表 */
    public function listSoftware($client, $category, $keyword, $offset, $limit)
    {
        $types = '';
        $params = array();
        $whereSql = $this->buildWhere($client, $category, $keyword, $types, $params);
        $offset = max(0, (int)$offset);
        $limit  = max(1, (int)$limit);
        $params[] = $offset;
        $params[] = $limit;
        $types   .= 'ii';

        $out = array();
        $res = $this->q(
            'SELECT * FROM `zd_software`' . $whereSql . ' ORDER BY `id` DESC LIMIT ?, ?',
            $types,
            $params
        );
        if ($res) {
            while ($row = $this->db->fetch_assoc($res)) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /** 单条软件 */
    public function getSoftware($id)
    {
        $id = $this->toInt($id, 0);
        if ($id <= 0) {
            return null;
        }
        $res = $this->q('SELECT * FROM `zd_software` WHERE `id` = ? LIMIT 1', 'i', array($id));
        if (!$res) {
            return null;
        }
        $row = $this->db->fetch_assoc($res);
        return $row ? $row : null;
    }

    /* ---------------- 图片 ---------------- */

    /** 取图片二进制：type 0=Logo 1=运行截图 */
    public function imageBlob($sid, $code, $type = 0)
    {
        $sid  = $this->toInt($sid, 0);
        $type = $this->toInt($type, 0);
        $code = (string)$code;
        if ($sid <= 0 || !preg_match('/^[A-Za-z0-9]{1,40}$/', $code)) {
            return null;
        }
        $res = $this->q(
            'SELECT `data` FROM `zd_imgdata` WHERE `softwareid` = ? AND `querycode` = ? AND `type` = ? ORDER BY `id` ASC LIMIT 1',
            'isi',
            array($sid, $code, $type)
        );
        if (!$res) {
            return null;
        }
        $row = $this->db->fetch_assoc($res);
        if (!$row || !isset($row['data']) || $row['data'] === '' || $row['data'] === null) {
            return null;
        }
        return $row['data'];
    }

    /** 历史脏值过滤（NULL/0/空串视为无图） */
    public function picValue($v)
    {
        $v = trim((string)$v);
        if ($v === '' || $v === 'NULL' || $v === 'null' || $v === '0') {
            return '';
        }
        return $v;
    }

    /** 只认 http/https */
    public function isRemote($v)
    {
        return (bool)preg_match('#^https?://[^\s"\'<>]+$#i', (string)$v);
    }

    /** 本地图片相对路径白名单 */
    public function isSafeFile($v)
    {
        $v = (string)$v;
        if ($v === '' || strpos($v, '..') !== false || strpos($v, "\0") !== false) {
            return false;
        }
        return (bool)preg_match('#^[A-Za-z0-9_\-./]+\.(png|jpe?g|gif|bmp|ico|webp)$#i', $v);
    }

    /** Logo 地址 */
    public function logoUrl($row, $base = '')
    {
        $code = $this->picValue(isset($row['logodata']) ? $row['logodata'] : '');
        if ($code === '') {
            return '';
        }
        $type = isset($row['logotype']) ? $this->toInt($row['logotype'], 0) : 0;
        $id   = isset($row['id']) ? $this->toInt($row['id'], 0) : 0;

        if ($type === 1) {
            return $this->isRemote($code) ? $code : '';
        }
        if (strpos($code, '.') !== false) {
            return $this->isSafeFile($code) ? $base . '/' . ltrim($code, '/') : '';
        }
        if (preg_match('/^[A-Za-z0-9]{1,40}$/', $code)) {
            return $base . '/template/softmanager/pic.php?sid=' . $id . '&code=' . rawurlencode($code) . '&t=0';
        }
        return '';
    }

    /** 运行截图列表 */
    public function shots($row, $base = '')
    {
        $out = array();
        $raw = $this->picValue(isset($row['runpic']) ? $row['runpic'] : '');
        if ($raw === '') {
            return $out;
        }
        $type = isset($row['runpictype']) ? $this->toInt($row['runpictype'], 0) : 0;
        $id   = isset($row['id']) ? $this->toInt($row['id'], 0) : 0;

        foreach (explode(',', $raw) as $x) {
            $x = $this->picValue($x);
            if ($x === '') {
                continue;
            }
            if ($type === 1) {
                if ($this->isRemote($x)) {
                    $out[] = $x;
                }
            } elseif (strpos($x, '.') !== false) {
                if ($this->isSafeFile($x)) {
                    $out[] = $base . '/' . ltrim($x, '/');
                }
            } elseif (preg_match('/^[A-Za-z0-9]{1,40}$/', $x)) {
                $out[] = $base . '/template/softmanager/pic.php?sid=' . $id . '&code=' . rawurlencode($x) . '&t=1';
            }
        }
        return $out;
    }

    /* ---------------- 下载 ---------------- */

    /** 下载计数 +1 */
    public function addDownloadCount($id)
    {
        $id = $this->toInt($id, 0);
        if ($id <= 0) {
            return false;
        }
        return $this->q('UPDATE `zd_software` SET `downloadcount` = `downloadcount` + 1 WHERE `id` = ?', 'i', array($id));
    }

    /**
     * 软件源目录（安装包 .zip 存放位置）
     * 优先取后台“软件管家设置”里的 softmanager_sourcedir；
     * 未设置时回落系统常量 LocalSource（原配置文件里的默认值，站点根 /software）
     * @return string 统一成 / 分隔、无尾斜杠的路径
     */
    public function sourceDir()
    {
        $val = '';
        // 1) 后台“软件管家设置 → 基础设置 → 软件源目录”（存 zd_system_setting）
        $val = trim((string)$this->setting('softmanager_sourcedir', ''));
        // 2) 系统常量 LocalSource（原配置文件默认值，站点根 /software）
        if ($val === '') {
            $val = defined('LocalSource') ? LocalSource : (ROOT_PATH . 'software');
        }
        $val = str_replace('\\', '/', $val);
        $isAbsolute = (bool)preg_match('#^[A-Za-z]:/#', $val) || substr($val, 0, 1) === '/';
        if (!$isAbsolute) {
            $val = rtrim(str_replace('\\', '/', ROOT_PATH), '/') . '/' . ltrim($val, '/');
        }
        return rtrim($val, '/');
    }

    /**
     * 解析本地安装包路径（安全）：<软件源目录>/<remark>.zip
     * @return array [ok, 绝对路径|错误码, 提示]
     */
    public function localPackage($row)
    {
        $baseName = basename(str_replace('\\', '/', (string)(isset($row['remark']) ? $row['remark'] : '')));
        if ($baseName === '' || $baseName === '.' || $baseName === '..'
            || strpos($baseName, '..') !== false
            || !preg_match('/^[\p{Han}A-Za-z0-9_\-\. ]{1,120}$/u', $baseName)) {
            return array(false, 400, '下载文件名非法，已拦截。');
        }

        $sourceDir = $this->sourceDir();
        $realDir   = realpath($sourceDir);
        if ($realDir === false) {
            return array(false, 404, '软件源目录不存在：' . $sourceDir);
        }
        $file      = $sourceDir . '/' . $baseName . '.zip';
        if (!is_file($file)) {
            return array(false, 404, '安装包尚未就绪：' . $baseName . '.zip 不在软件源目录中，请联系管理员。');
        }
        $realFile = realpath($file);
        if ($realFile === false || strpos(str_replace('\\', '/', $realFile), str_replace('\\', '/', $realDir) . '/') !== 0) {
            return array(false, 403, '下载路径越界，已拦截。');
        }
        return array(true, $realFile, $baseName);
    }

    /** 时间字段兼容时间戳与字符串 */
    public function timeText($v)
    {
        if (is_numeric($v) && (int)$v > 0) {
            return date('Y-m-d H:i:s', (int)$v);
        }
        if (is_string($v) && $v !== '') {
            $ts = strtotime($v);
            return $ts ? date('Y-m-d H:i:s', $ts) : $v;
        }
        return '';
    }

    /** 站内基础路径 */
    public function base()
    {
        $script = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '/index.php';
        // 模板内的 pic.php / d.php 也要能算站点根
        if (preg_match('#/template/[A-Za-z0-9_\-]+/[^/]*$#', str_replace('\\', '/', $script))) {
            $script = preg_replace('#/template/[A-Za-z0-9_\-]+/.*$#', '/index.php', str_replace('\\', '/', $script));
        }
        $dir = str_replace('\\', '/', dirname($script));
        return ($dir === '/' || $dir === '.' || $dir === '') ? '' : rtrim($dir, '/');
    }

    /** 拼接模板页链接 */
    public function link($base, array $params = array())
    {
        $keep = array();
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $keep[$k] = $v;
        }
        $qs = http_build_query($keep);
        return $base . '/index.php' . ($qs === '' ? '' : '?' . $qs);
    }

    /** 详情结构（供 data 属性输出，输出端统一 h() 转义） */
    public function detail($row, $base = '')
    {
        $id    = isset($row['id']) ? $this->toInt($row['id'], 0) : 0;
        $intro = str_replace('@#cr#@', "\n", (string)(isset($row['introduce']) ? $row['introduce'] : ''));
        return array(
            'name'  => (string)(isset($row['softname']) ? $row['softname'] : ''),
            'ver'   => (string)(isset($row['version']) ? $row['version'] : ''),
            'size'  => (string)(isset($row['size']) ? $row['size'] : ''),
            'time'  => $this->timeText(isset($row['updatetime']) ? $row['updatetime'] : ''),
            'syn'   => (string)(isset($row['synopsis']) ? $row['synopsis'] : ''),
            'intro' => $intro,
            'logo'  => $this->logoUrl($row, $base),
            'shots' => $this->shots($row, $base),
            'down'  => $base . '/template/softmanager/d.php?pid=' . $id,
        );
    }
}
