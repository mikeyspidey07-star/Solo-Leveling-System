<?php
date_default_timezone_set('Africa/Dakar');
require 'telegram.php';
require 'bot_lib.php';

$pdo = new PDO("mysql:host=localhost;dbname=solo_leveling;charset=utf8mb4", "root", "",
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET time_zone = '+00:00'");

$bot = tg('getMe');
if (empty($bot['ok'])) exit("TOKEN INVALIDE : " . ($bot['description'] ?? json_encode($bot)) . "\n");
echo "Bot en écoute : @{$bot['result']['username']}\n";
tg('deleteWebhook');       // l'écoute exige qu'aucun webhook ne soit actif

$offset = 0;
while (true) {
    $r = tg('getUpdates', ['offset' => $offset, 'timeout' => 25]);
    if (empty($r['ok'])) {
        echo "[ERREUR Telegram] " . ($r['description'] ?? json_encode($r)) . "\n";
        sleep(5);
        continue;
    }
    foreach ($r['result'] as $u) {
        $offset = $u['update_id'] + 1;
        echo date('H:i:s') . ' message de ' . ($u['message']['chat']['id'] ?? $u['callback_query']['from']['id'] ?? '?')
           . ' : ' . ($u['message']['text'] ?? $u['callback_query']['data'] ?? '') . "\n";
        try { traiterUpdate($pdo, $u); }
        catch (Throwable $e) { echo "[ERREUR] " . $e->getMessage() . "\n"; }
    }
}