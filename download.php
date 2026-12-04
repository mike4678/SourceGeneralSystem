<?php
/* 发布包下载入口：/download.php?type=system|template&code=...&version=...
   本文件由更新中心模板安装到站点根目录。 */
$_SERVER['UC_BASE_DIR'] = rtrim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/');
$_GET['download'] = 1;
require __DIR__ . '/template/updatecenter/index.php';
