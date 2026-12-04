<?php
/* 轻量 SVG 验证码：不依赖 GD，登录页可直接内联，避免额外请求等待 */
function qm_captcha_svg()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('SMSESSID');
        @session_start();
    }
    $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $code = '';
    for ($i = 0; $i < 4; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    $_SESSION['VaildCode'] = $code;
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $w = 64; $h = 26;
    $p = array();
    $p[] = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
    $p[] = '<rect width="100%" height="100%" fill="#f4f7fb"/>';
    for ($i = 0; $i < 4; $i++) {
        $c = array('#b9c8dc', '#c9d6e6', '#aebfd4');
        $p[] = '<line x1="' . random_int(0, $w) . '" y1="' . random_int(0, $h) . '" x2="' . random_int(0, $w) . '" y2="' . random_int(0, $h) . '" stroke="' . $c[$i % 3] . '" stroke-width="1"/>';
    }
    for ($i = 0; $i < 4; $i++) {
        $ch = $code[$i];
        $x = 7 + $i * 14 + random_int(-1, 1);
        $y = 19 + random_int(-2, 1);
        $rot = random_int(-14, 14);
        $color = array('#1c3f6e', '#24507f', '#17365f', '#2b5a86');
        $p[] = '<text x="' . $x . '" y="' . $y . '" font-family="Arial,Helvetica,sans-serif" font-size="18" font-weight="700" fill="' . $color[$i % 4] . '" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')">' . $ch . '</text>';
    }
    $p[] = '</svg>';
    return implode('', $p);
}
