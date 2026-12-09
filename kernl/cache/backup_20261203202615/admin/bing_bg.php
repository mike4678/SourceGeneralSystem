<?php
/* 登录页 Bing 每日图异步接口：不阻塞首屏，前端拿到地址后再换背景 */
define('ROOT_PATH', dirname(__DIR__) . '/');
require_once ROOT_PATH . 'kernl/BingWallpaper.class.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$bg = BingWallpaper::get(array('mkt' => 'zh-CN'));
$url = isset($bg['url']) ? (string)$bg['url'] : '';
if ($url === '') {
    echo json_encode(array('ok' => false, 'url' => ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
echo json_encode(array(
    'ok' => true,
    'url' => $url,
    'title' => isset($bg['title']) ? (string)$bg['title'] : '',
    'copyright' => isset($bg['copyright']) ? (string)$bg['copyright'] : '',
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
