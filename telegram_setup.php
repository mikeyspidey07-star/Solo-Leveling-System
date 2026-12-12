<?php
require 'telegram.php';
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals(CRON_KEY, $_GET['key'] ?? '')) { http_response_code(403); exit('Clé invalide'); }

$url = 'https://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/telegram_webhook.php';
echo "Webhook : $url\n\n";
print_r(tg('setWebhook', [
    'url' => $url,
    'secret_token' => WEBHOOK_SECRET,
    'drop_pending_updates' => 'true',
    'allowed_updates' => json_encode(['message', 'callback_query']),
]));
print_r(tg('getWebhookInfo'));