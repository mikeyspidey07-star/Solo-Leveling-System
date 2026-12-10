<?php
require 'config.php';
header('Content-Type: application/json');
needLogin();

$code = bin2hex(random_bytes(5));
$pdo->prepare("UPDATE players SET link_code=? WHERE id=?")->execute([$code, $_SESSION['pid']]);

echo json_encode(['link' => "https://t.me/Sanoooooooooooobot?start=$code"]);