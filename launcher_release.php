<?php
declare(strict_types=1);

// Read-only publication endpoint. Signed state and private key are outside the web root.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$channel = (string)($_GET['channel'] ?? '');
if (!in_array($channel, ['release', 'profile'], true)) {
    http_response_code(400);
    echo '{"error":"invalid channel"}';
    exit;
}
$manifestPath = '/var/lib/gamelose-launcher/releases/' . $channel . '.json';
if (!is_file($manifestPath) || !is_readable($manifestPath)) {
    http_response_code(404);
    echo '{"error":"release not published"}';
    exit;
}
$contents = file_get_contents($manifestPath);
if ($contents === false || strlen($contents) > 131072 || json_decode($contents, true) === null) {
    http_response_code(503);
    echo '{"error":"release manifest unavailable"}';
    exit;
}
echo $contents;
