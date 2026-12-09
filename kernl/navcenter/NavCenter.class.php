<?php
/* ----------------------------------------------------
 * NavCenter · 网址导航模板公共类
 * 位置：kernl/navcenter/NavCenter.class.php（模板安装时释放到站点 kernl/）
 * 说明：本类只读写本模板自有表 zd_nav_category / zd_nav_link，
 *       以及系统设置表 zd_system_setting 中 nav_* 配置项。
 *       模板不单独连库，统一使用系统 $db / $dou。
 * ---------------------------------------------------- */
class NavCenter
{
    const TPL = 'wangzhidaohang';

    protected $db  = null;
    protected $dou = null;

    /** 进程/模板表存在性缓存 */
    private static $tableCache = array();

    public function __construct($db = null, $dou = null)
    {
        if ($db !== null) {
            $this->db = $db;
        } else {
            global $db;
            $this->db = $db;
        }
        if ($dou !== null) {
            $this->dou = $dou;
        } else {
            global $dou;
            $this->dou = $dou;
        }
    }

    /* ---------- 站点基础 ---------- */

    /** 站点根地址（协议 + 主机 + 安装目录），兼容放在二级目录的部署 */
    public function base()
    {
        $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'localhost';
        $proto = defined('PROTOCOL') ? PROTOCOL : 'http://';
        $path = '';
        if (!empty($_SERVER['SCRIPT_NAME'])) {
            $script = str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']);
            $dir = rtrim(str_replace('/admin', '', dirname($script)), '/');
            // 前台入口：/index.php、/SourceCenter/index.php，或伪静态的 /xxx
            if ($dir === '.' || $dir === '/' || $dir === '\\') {
                $dir = '';
            }
            $path = $dir;
        }
        return rtrim($proto . $host . $path, '/');
    }

    /** 模板目录地址 */
    public function tpl()
    {
        return $this->base() . '/template/' . self::TPL;
    }

    /** 模板内文件地址 */
    public function tplFile($file)
    {
        return $this->tpl() . '/' . ltrim((string)$file, '/');
    }

    /** 读取系统设置（zd_system_setting） */
    public function setting($vars, $default = '')
    {
        if ($this->dou && method_exists($this->dou, 'Info')) {
            $v = $this->dou->Info($vars);
            if ($v === null || $v === false || $v === '') {
                return $default;
            }
            return (string)$v;
        }
        return $default;
    }

    /* ---------- 数据表 ---------- */

    public function tableExists($table)
    {
        $table = (string)$table;
        if (isset(self::$tableCache[$table])) {
            return self::$tableCache[$table];
        }
        $ok = false;
        if ($this->db && method_exists($this->db, 'query')) {
            $res = @$this->db->query("SHOW TABLES LIKE " . $this->db->quote($table));
            if ($res) {
                $num = method_exists($this->db, 'num_rows') ? (int)$this->db->num_rows($res) : 0;
                $ok = $num > 0;
            }
        }
        self::$tableCache[$table] = $ok;
        return $ok;
    }

    /** 取数组（兼容 mysqlnd 缺失的环境） */
    protected function fetchAll($sql)
    {
        $rows = array();
        if (!$this->db) {
            return $rows;
        }
        $res = @$this->db->query($sql);
        if (!$res) {
            return $rows;
        }
        while ($row = $this->db->fetch_array($res)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /** 分类列表 */
    public function categories($visibleOnly = true)
    {
        if (!$this->tableExists('zd_nav_category')) {
            return array();
        }
        $where = $visibleOnly ? " WHERE `visible` = 1" : "";
        return $this->fetchAll("SELECT * FROM `zd_nav_category`" . $where . " ORDER BY `sort` ASC, `id` ASC");
    }

    /** 全部网址（按分类分组），返回 [catId => rows] */
    public function linksGrouped($visibleOnly = true)
    {
        if (!$this->tableExists('zd_nav_link')) {
            return array();
        }
        $where = $visibleOnly ? " WHERE `visible` = 1" : "";
        $rows = $this->fetchAll("SELECT * FROM `zd_nav_link`" . $where . " ORDER BY `sort` ASC, `id` ASC");
        $out = array();
        foreach ($rows as $row) {
            $cid = isset($row['cat_id']) ? (int)$row['cat_id'] : 0;
            if (!isset($out[$cid])) {
                $out[$cid] = array();
            }
            $out[$cid][] = $row;
        }
        return $out;
    }

    /** 导航树：分类 + 其下网址（供前台直接渲染） */
    public function tree($visibleOnly = true)
    {
        $cats  = $this->categories($visibleOnly);
        $links = $this->linksGrouped($visibleOnly);
        $out   = array();
        foreach ($cats as $cat) {
            $cid = (int)$cat['id'];
            $items = isset($links[$cid]) ? $links[$cid] : array();
            if (empty($items)) {
                continue;
            }
            $cat['links'] = $items;
            $out[] = $cat;
        }
        return $out;
    }

    /** 统计信息 */
    public function counts()
    {
        $counts = array('category' => 0, 'link' => 0);
        if ($this->tableExists('zd_nav_category')) {
            $rows = $this->fetchAll("SELECT COUNT(*) AS n FROM `zd_nav_category` WHERE `visible` = 1");
            $counts['category'] = isset($rows[0]['n']) ? (int)$rows[0]['n'] : 0;
        }
        if ($this->tableExists('zd_nav_link')) {
            $rows = $this->fetchAll("SELECT COUNT(*) AS n FROM `zd_nav_link` WHERE `visible` = 1");
            $counts['link'] = isset($rows[0]['n']) ? (int)$rows[0]['n'] : 0;
        }
        return $counts;
    }

    /* ---------- 配置解析 ---------- */

    /** 多行 “名称|地址” 配置解析（只接受 http/https/相对/锚点） */
    public function parsePairs($raw, $defaultLabel = '')
    {
        $out = array();
        $lines = preg_split('/\r\n|\r|\n/', (string)$raw);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (strpos($line, '|') !== false) {
                list($label, $url) = explode('|', $line, 2);
                $label = trim($label);
                $url   = trim($url);
            } else {
                $label = '';
                $url   = $line;
            }
            // 允许在配置里写 {tpl}/about.php 这类模板内地址
            $url = str_replace('{tpl}', $this->tpl(), $url);
            $url = $this->safeUrl($url);
            if ($url === '') {
                continue;
            }
            if ($label === '') {
                $label = $defaultLabel !== '' ? $defaultLabel : $url;
            }
            $out[] = array('label' => $label, 'url' => $url);
        }
        return $out;
    }

    /** 链接地址白名单：http/https、站内绝对路径、锚点、mailto */
    public function safeUrl($url)
    {
        $url = trim(str_replace(array("\r", "\n", "\t"), '', (string)$url));
        if ($url === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $url) || preg_match('#^mailto:#i', $url)) {
            return $url;
        }
        if ($url[0] === '/' || $url[0] === '#') {
            return $url;
        }
        if (preg_match('#^[a-z0-9\-\._/]+\.(html?|php)(\?.*)?$#i', $url)) {
            return $url;
        }
        return '';
    }

    /** 图标地址：绝对 URL / 站点路径原样，其余按模板目录补全 */
    public function icon($path)
    {
        $path = trim((string)$path);
        if ($path === '') {
            return '';
        }
        if (preg_match('#^(https?:)?//#i', $path) || $path[0] === '/') {
            return $path;
        }
        return $this->tplFile($path);
    }

    /** 搜索引擎：名称|URL模板（用 {q} 表示关键词），未配置时给默认四家 */
    public function engines()
    {
        $raw = $this->setting('nav_search_engines', '');
        $list = array();
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '|') === false) {
                continue;
            }
            list($name, $url) = explode('|', $line, 2);
            $name = trim($name);
            $url  = trim($url);
            if ($name === '' || !preg_match('#^https?://#i', $url)) {
                continue;
            }
            if (strpos($url, '{q}') === false) {
                $url .= (strpos($url, '?') === false ? '?' : '&') . 'wd={q}';
            }
            $list[] = array('name' => $name, 'url' => $url);
        }
        if (empty($list)) {
            $list = array(
                array('name' => '百度',   'url' => 'https://www.baidu.com/s?wd={q}'),
                array('name' => '必应',   'url' => 'https://cn.bing.com/search?q={q}'),
                array('name' => '谷歌',   'url' => 'https://www.google.com/search?q={q}'),
                array('name' => '搜狗',   'url' => 'https://www.sogou.com/web?query={q}'),
            );
        }
        return $list;
    }

    /** 默认搜索引擎名称（找不到时用第一个） */
    public function defaultEngine($engines)
    {
        $want = trim($this->setting('nav_search_default', ''));
        foreach ($engines as $i => $e) {
            if ($want !== '' && $e['name'] === $want) {
                return $i;
            }
        }
        return 0;
    }

    /** 热搜词：每行 “词” 或 “词|链接” */
    public function hotWords()
    {
        $raw = $this->setting('nav_hot_words', '');
        $out = array();
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (strpos($line, '|') !== false) {
                list($word, $url) = explode('|', $line, 2);
                $word = trim($word);
                $url  = $this->safeUrl(trim($url));
            } else {
                $word = $line;
                $url  = '';
            }
            if ($word === '') {
                continue;
            }
            $out[] = array('word' => $word, 'url' => $url);
        }
        return $out;
    }
}
