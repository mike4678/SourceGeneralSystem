<?php
/* 验证码输出：使用轻量 SVG，不依赖 GD/字体文件 */
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../kernl/CaptchaSvg.php';
echo qm_captcha_svg();
exit;
