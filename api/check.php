<?php
/* 更新检查兼容入口：/api/check.php?version=...
   本文件由更新中心模板安装到站点根目录。 */
$_SERVER['UC_BASE_DIR'] = rtrim(str_replace('\\', '/', dirname(dirname((string)$_SERVER['SCRIPT_NAME']))), '/');
$_GET['action'] = 'check';
require dirname(__DIR__) . '/template/updatecenter/index.php';
