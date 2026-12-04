<?php
/* ----------------------------------------------------
 * 网址导航模板 · 后台公共逻辑
 * 由 navinfo.php / navcategory.php / navlink.php include。
 * 只操作本模板自有表 zd_nav_category、zd_nav_link
 * 与 zd_system_setting 中的 nav_* 配置项。
 * ---------------------------------------------------- */
if (!defined('source')) {
    header("Location: ../login.php");
    exit;
}

$navClassFile = ROOT_PATH . 'kernl/navcenter/NavCenter.class.php';
if (!is_file($navClassFile)) {
    $navClassFile = __DIR__ . '/../../kernl/navcenter/NavCenter.class.php';
}
require_once $navClassFile;

if (!isset($nav) || !($nav instanceof NavCenter)) {
    $nav = new NavCenter($db, $dou);
}

if (!function_exists('nav_set_setting')) {
    /** 写入一条系统设置（不存在则新增） */
    function nav_set_setting($dou, $vars, $value)
    {
        $exists = $dou->fetch_array($dou->query(
            "SELECT `vars` FROM `zd_system_setting` WHERE `vars` = " . $dou->quote($vars) . " LIMIT 1"
        ));
        if (!$exists) {
            return $dou->query("INSERT INTO `zd_system_setting` (`vars`, `value`, `备注`) VALUES ("
                . $dou->quote($vars) . "," . $dou->quote($value) . "," . $dou->quote('网址导航设置') . ")");
        }
        return $dou->query("UPDATE `zd_system_setting` SET `value` = " . $dou->quote($value)
            . " WHERE `vars` = " . $dou->quote($vars));
    }
}

if (!function_exists('nav_val')) {
    /** 读取设置值 */
    function nav_val($dou, $vars, $default = '')
    {
        $v = $dou->Info($vars);
        if ($v === null || $v === false || $v === '') {
            return $default;
        }
        return (string)$v;
    }
}

if (!function_exists('nav_rows')) {
    /** 查询多行 */
    function nav_rows($dou, $sql)
    {
        $rows = array();
        $res = $dou->query($sql);
        if (!$res) {
            return $rows;
        }
        while ($row = $dou->fetch_array($res)) {
            $rows[] = $row;
        }
        return $rows;
    }
}

if (!function_exists('nav_one')) {
    /** 查询单行 */
    function nav_one($dou, $sql)
    {
        $res = $dou->query($sql);
        if (!$res) {
            return null;
        }
        $row = $dou->fetch_array($res);
        return $row ? $row : null;
    }
}

if (!function_exists('nav_txt')) {
    /** 截断文本 */
    function nav_txt($value, $len = 255)
    {
        $value = trim((string)$value);
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $len, 'UTF-8');
        }
        return substr($value, 0, $len);
    }
}

if (!function_exists('nav_url_ok')) {
    /** 允许 http/https、站内路径、锚点、mailto；{tpl} 变量保留 */
    function nav_url_ok($url)
    {
        $raw = trim(str_replace(array("\r", "\n", "\t"), '', (string)$url));
        if ($raw === '') {
            return '';
        }
        $test = $raw;
        if (strpos($test, '{tpl}') === 0) {
            $test = substr($test, 5); // 去掉 {tpl} 后再校验剩余部分
            if ($test === '') {
                $test = '/';
            }
        }
        if (preg_match('#^https?://#i', $test) || preg_match('#^mailto:#i', $test)) {
            return $raw;
        }
        if ($test[0] === '/' || $test[0] === '#') {
            return $raw;
        }
        if (preg_match('#^[a-z0-9\-\._/]+\.(html?|php)(\?.*)?$#i', $test)) {
            return $raw;
        }
        return '';
    }
}
