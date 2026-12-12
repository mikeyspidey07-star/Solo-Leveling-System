<?php
require 'config.php';
require 'bot_lib.php';

$h = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!hash_equals(WEBHOOK_SECRET, $h)) { http_response_code(403); exit; }

$u = json_decode(file_get_contents('php://input'), true);
if (is_array($u)) traiterUpdate($pdo, $u);
echo 'ok';
