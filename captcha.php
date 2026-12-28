<?php
require_once __DIR__ . '/sys/security.php';

// 字符串池
$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$code = '';
for ($i = 0; $i < 4; $i++) {
    $code .= $chars[random_int(0, strlen($chars) - 1)];
}
$_SESSION['captcha_code'] = $code;
$_SESSION['captcha_time'] = time();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$width  = 120;
$height = 40;
$image = imagecreatetruecolor($width, $height);

// 浅色背景
$bgColor = imagecolorallocate($image, random_int(200,255), random_int(200,255), random_int(200,255));
imagefill($image, 0, 0, $bgColor);

// 噪点
for ($i = 0; $i < 200; $i++) {
    $noiseColor = imagecolorallocate($image, random_int(100,255), random_int(100,255), random_int(100,255));
    imagesetpixel($image, random_int(0,$width), random_int(0,$height), $noiseColor);
}

// 干扰线
for ($i = 0; $i < 5; $i++) {
    $lineColor = imagecolorallocate($image, random_int(0,150), random_int(0,150), random_int(0,150));
    imageline($image, random_int(0,$width), random_int(0,$height), random_int(0,$width), random_int(0,$height), $lineColor);
}

// 写入字符（内置字体5号）
$charWidth = $width / 4;
for ($i = 0; $i < 4; $i++) {
    $textColor = imagecolorallocate($image, random_int(0,100), random_int(0,100), random_int(0,100));
    $x = $i * $charWidth + random_int(5, 15);
    $y = random_int(5, 15);
    imagestring($image, 5, $x, $y, $code[$i], $textColor);
}

header('Content-Type: image/png');
imagepng($image);
imagedestroy($image);