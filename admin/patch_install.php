<?php
/* 访问控制 / 版本更新 · 一次性安装脚本
 * 复制文件后，用管理员账号登录后台，访问 /admin/patch_install.php 一次即可登记菜单。
 * 登记完成后可删除本文件。
 */
require __DIR__ . '/../kernl/Init.php';

if (!isset($dou) || $dou->AccountState() === 'Access denied') {
    header('Location: login.php');
    exit;
}

$items = array(
    array('system', 'access', '系统', '访问控制', 'index.php?/system/access', 'system/access.php', 6),
    array('system', 'update', '系统', '版本更新', 'index.php?/system/update', 'system/update.php', 5),
);
$added = 0;
foreach ($items as $it) {
    list($t, $m, $table, $menu, $url, $page, $count) = $it;
    $exists = $dou->fetch_array($dou->query(
        "SELECT `m_e` FROM `zd_adminlist` WHERE `t_e`=" . $dou->quote($t)
        . " AND `m_e`=" . $dou->quote($m) . " LIMIT 1"
    ));
    if (!$exists) {
        $dou->query("INSERT INTO `zd_adminlist` (`t_e`,`m_e`,`table`,`menu`,`url`,`page`,`count`) VALUES ("
            . $dou->quote($t) . "," . $dou->quote($m) . "," . $dou->quote($table) . ","
            . $dou->quote($menu) . "," . $dou->quote($url) . "," . $dou->quote($page) . ","
            . (int)$count . ")");
        $added++;
    }
}

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}
?><!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="utf-8"><title>安装完成</title>
<style>body{font:15px/1.9 -apple-system,"Microsoft YaHei",sans-serif;background:#f5f7fb;color:#333;padding:40px}
.box{max-width:620px;margin:0 auto;background:#fff;border-radius:12px;padding:28px 32px;box-shadow:0 8px 30px rgba(0,0,0,.08)}
h1{font-size:20px;margin:0 0 12px;color:#1b2a4a} code{background:#f0f3f8;padding:2px 6px;border-radius:4px}
a{color:#0b57d0}</style></head>
<body>
<div class="box">
    <h1>安装完成</h1>
    <p>已登记菜单：<?php echo (int)$added; ?> 项（已存在的不重复添加）。</p>
    <p>现在左侧「系统」下应出现 <b>访问控制</b> 与 <b>版本更新</b>。</p>
    <p><a href="index.php?/system/access">进入访问控制</a>　|　<a href="index.php?/system/update">进入版本更新</a></p>
    <p style="color:#888;font-size:13px;margin-top:18px">登记完成后建议删除本文件：<code>admin/patch_install.php</code></p>
</div>
</body>
</html>
