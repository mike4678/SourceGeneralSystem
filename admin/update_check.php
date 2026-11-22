<?php
/* 版本更新 · 检查接口（仅后台登录用户可访问，返回 JSON） */
if (!ob_get_level()) {
    ob_start();
}
require __DIR__ . '/../kernl/Init.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
}

if (!isset($dou) || $dou->AccountState() === 'Access denied') {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => '未登录或登录已过期'));
    exit;
}
if (strtoupper($_SERVER['REQUEST_METHOD']) !== 'GET') {
    http_response_code(405);
    echo json_encode(array('ok' => false, 'error' => '请求方式不正确'));
    exit;
}

require_once ROOT_PATH . 'kernl/Updater.class.php';
$force = isset($_GET['force']) && $_GET['force'] === '1';
$data  = Updater::check($db, $force);
echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
