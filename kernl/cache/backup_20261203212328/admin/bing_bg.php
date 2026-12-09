<?php
/* 登录页 Bing 图接口：只读本地缓存，不做任何网络请求，避免占满 PHP 进程导致登录页变慢 */
define('ROOT_PATH', dirname(__DIR__) . '/');
require_once ROOT_PATH . 'kernl/BingWallpaper.class.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$info = BingWallpaper::fastInfo();
if (empty($info['url'])) {
    echo json_encode(array('ok' => false, 'url' => ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
echo json_encode(array(
    'ok' => true,
    'url' => $info['url'],
    'fallback' => $info['fallback'],
    'title' => $info['title'],
    'copyright' => $info['copyright'],
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
