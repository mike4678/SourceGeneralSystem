<?php
/* 模板在线列表独立 JSON 入口
 * 不走 admin/index.php 的页头渲染，避免 HTML 混进 JSON。
 */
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
    header('X-Content-Type-Options: nosniff');
}

if (!isset($dou) || $dou->AccountState() === 'Access denied') {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'server' => '', 'templates' => array(), 'total' => 0, 'error' => '未登录或登录已过期'));
    exit;
}
if (strtoupper($_SERVER['REQUEST_METHOD']) !== 'GET') {
    http_response_code(405);
    echo json_encode(array('ok' => false, 'server' => '', 'templates' => array(), 'total' => 0, 'error' => '请求方式不正确'));
    exit;
}

$_GET['ajax'] = 'online';
require __DIR__ . '/system/template.php';
