<?php
/* 默认模板（未绑定域名的回落页面）
/* 说明：原 template/default/index.html 里内嵌 PHP 标签，作为 .html 静态文件
/* 被 include 时不会执行，页面上会直接显示 <?php ... ?> 源码。
/* 这里用 index.php 作为入口（入口优先级 index.php > index.html）。 */
$name   = isset($name) ? (string)$name : 'Source';
$corp   = isset($corp) ? (string)$corp : $name;
$bottom = isset($bottom) ? (string)$bottom : '';
$host   = isset($host) ? (string)$host : '';
$notice = isset($notice) ? (string)$notice : '';
$title  = isset($title) ? (string)$title : $name;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> - 默认站点</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="template/default/css/error.css" rel="stylesheet">
</head>
<body>
<div class="w3layouts-bg">
    <h1 class="header-w3ls"><?php echo htmlspecialchars($corp, ENT_QUOTES, 'UTF-8'); ?></h1>
    <div class="agileits-content">
        <h2>站点</h2>
    </div>
    <div class="w3layouts-right">
        <div class="w3ls-text">
            <h3>Opps!</h3>
            <h4><?php echo htmlspecialchars($host, ENT_QUOTES, 'UTF-8'); ?></h4>
            <p>该域名尚未绑定模板，当前显示默认站点页面。</p>
            <?php if ($notice !== ''): ?>
                <p><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <p class="copyright"><?php echo $bottom !== '' ? htmlspecialchars($bottom, ENT_QUOTES, 'UTF-8') : 'Copyright &copy; ' . date('Y') . ' ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>
</div>
</body>
</html>
