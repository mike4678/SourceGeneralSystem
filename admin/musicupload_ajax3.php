<?php
/**
 * qqmusic 歌曲上传独立 AJAX 入口（放在 admin 根目录，避开 admin/system 的直访限制）
 *
 * 后台页面 admin/index.php 会先输出整段 HTML 头部，AJAX 请求如果打到
 * index.php?/music/musicupload，响应体就会是「HTML + JSON」，前端 JSON.parse 必然失败。
 * 这里单独作为入口：只初始化内核、校验后台登录和 CSRF，再复用
 * system/musicupload3.php 里的分片/合并/入库逻辑，响应体只有 JSON。
 */

define('source', 1);

require __DIR__ . '/../kernl/Init.php';

if (!is_object($dou) || $dou->AccountState() === 'Access denied') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'error' => '登录已失效，请刷新后台页面后重试。'), JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_GET['ajax']) || $_GET['ajax'] === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('ok' => false, 'error' => '缺少 ajax 参数。'), JSON_UNESCAPED_UNICODE);
    exit;
}

require __DIR__ . '/system/musicupload3.php';
