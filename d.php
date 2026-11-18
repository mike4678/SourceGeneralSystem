<?php
/* 根目录下载入口：/d.php?pid=<软件ID>
 * 本体（软管模板）d.php 仍在 /template/softmanager/d.php，这里只做入口转发，
 * 这样前台展示的下载地址就是站内短路径 /d.php?pid=55，而不是带 /template/... 的长路径。
 * 模板安装时由 assets/d.php 释放到站点根；模板换名时自动在 template/ 下寻找带 d.php 的目录。 */

$root = __DIR__;
$candidates = array($root . '/template/softmanager/d.php');

$tplRoot = $root . '/template';
if (is_dir($tplRoot) && ($dh = @opendir($tplRoot))) {
    while (($d = readdir($dh)) !== false) {
        if ($d === '.' || $d === '..' || $d[0] === '_') {
            continue;
        }
        $f = $tplRoot . '/' . $d . '/d.php';
        if (is_file($f)) {
            $candidates[] = $f;
        }
    }
    closedir($dh);
}

$target = '';
foreach ($candidates as $f) {
    if (is_file($f)) {
        $target = $f;
        break;
    }
}

if ($target === '') {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>下载提示</title></head>'
        . '<body style="font-family:system-ui;padding:40px;color:#333">'
        . '<h3>下载入口未就绪：未找到软件管家模板的 d.php，请先在后台安装/启用 softmanager 模板。</h3>'
        . '<p><a href="javascript:history.back()">返回</a></p></body></html>';
    exit;
}

require $target;
