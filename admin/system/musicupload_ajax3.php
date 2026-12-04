<?php
/* ----------------------------------------------------
 * 音乐站 · 上传 AJAX 独立入口
 * 目的：不走 admin/index.php 的页面框架，避免框架先输出 HTML 头部，
 *       导致前端拿到 “HTTP 200 + 非 JSON” 的响应。
 * 仍然复用后台会话校验和 musicupload3.php 内的分片/合并逻辑。
 * ---------------------------------------------------- */
require __DIR__ . '/../../kernl/Init.php';

if (!isset($dou) || !is_object($dou) || $dou->AccountState() === 'Access denied') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'error' => '登录已失效，请刷新后台页面后重试。'), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_GET['ajax']) || (string)$_GET['ajax'] === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'error' => '缺少 ajax 参数。'), JSON_UNESCAPED_UNICODE);
    exit;
}

require __DIR__ . '/musicupload3.php';
