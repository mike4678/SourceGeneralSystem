<?php
/* 更新检查入口：/update.php?action=check&product=source&version=...
   本文件由更新中心模板安装到站点根目录，不依赖伪静态。 */
$_SERVER['UC_BASE_DIR'] = rtrim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/');
if (!isset($_GET['action']) || $_GET['action'] === '') {
    $_GET['action'] = 'check';
}
require __DIR__ . '/template/updatecenter/index.php';
