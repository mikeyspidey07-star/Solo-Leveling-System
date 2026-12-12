<?php
require 'config.php';
require 'telegram.php';
header('Content-Type: application/json');
needLogin();

$bot = tg('getMe');
if (empty($bot['ok'])) {
    http_response_code(500);
    echo json_encode(['error' => 'Bot Telegram inaccessible : ' . ($bot['description'] ?? 'vérifie TG_TOKEN dans secrets.php')]);
    exit;
}

$code = bin2hex(random_bytes(5));
$pdo->prepare("UPDATE players SET link_code=? WHERE id=?")->execute([$code, $_SESSION['pid']]);

echo json_encode(['link' => 'https://t.me/' . $bot['result']['username'] . '?start=' . $code]);