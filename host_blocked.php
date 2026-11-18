<?php
/* 访问控制拦截提示页（不加载 Init，避免再次触发拦截） */
if (!headers_sent()) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
}
$host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '';
$host = htmlspecialchars($host, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>请求被拦截</title>
<style>
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
        font-family:system-ui,-apple-system,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;
        background:radial-gradient(1200px 600px at 50% 0%,#1f2a44 0%,#0f1728 60%,#0b1220 100%);color:#e6ecf7}
    .card{width:100%;max-width:560px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);
        border-radius:18px;padding:40px 36px;text-align:center;box-shadow:0 30px 80px rgba(0,0,0,.45);
        backdrop-filter:blur(10px)}
    .icon{width:64px;height:64px;margin:0 auto 18px;border-radius:50%;display:flex;align-items:center;justify-content:center;
        background:rgba(255,99,99,.14);border:1px solid rgba(255,99,99,.35);font-size:30px}
    h1{margin:0 0 10px;font-size:24px;letter-spacing:.5px;font-weight:600}
    .desc{margin:0 auto;max-width:440px;color:#a9b6cc;line-height:1.9;font-size:14px}
    .host{display:inline-block;margin-top:18px;padding:8px 14px;border-radius:10px;background:rgba(0,0,0,.28);
        border:1px solid rgba(255,255,255,.1);font-family:Consolas,Menlo,monospace;font-size:13px;color:#dbe6ff;word-break:break-all}
    .note{margin-top:24px;padding-top:18px;border-top:1px solid rgba(255,255,255,.08);color:#8c9ab3;font-size:12.5px;line-height:1.8}
</style>
</head>
<body>
    <div class="card">
        <div class="icon">⛔</div>
        <h1>后台访问被拦截</h1>
        <p class="desc">当前访问的网址无权访问后台管理系统。<br>如需管理后台，请联系管理员把该域名加入后台访问白名单。</p>
        <?php if ($host !== ''): ?>
        <div class="host">当前域名：<?php echo $host; ?></div>
        <?php endif; ?>
        <div class="note">错误代码 403 · Access Denied<br>此访问已被记录到系统日志</div>
    </div>
</body>
</html>
