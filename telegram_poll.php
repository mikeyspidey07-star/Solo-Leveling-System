<?php
require 'telegram.php';
$pdo = new PDO("mysql:host=localhost;dbname=solo_leveling;charset=utf8mb4", "root", "",
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$offset = 0;
echo "Bot en écoute...\n";

while (true) {
    $r = tg('getUpdates', ['offset' => $offset, 'timeout' => 25]);
    foreach ($r['result'] ?? [] as $u) {
        $offset = $u['update_id'] + 1;
        $msg = $u['message'] ?? null;
        if (!$msg) continue;

        $chat = $msg['chat']['id'];
        $text = trim($msg['text'] ?? '');

        if (preg_match('/^\/start\s+(\w+)$/', $text, $m)) {
            $s = $pdo->prepare("UPDATE players SET telegram_chat_id=?, link_code=NULL WHERE link_code=?");
            $s->execute([$chat, $m[1]]);
            tg('sendMessage', ['chat_id' => $chat,
                'text' => $s->rowCount() ? "✅ Compte lié. Le Système te surveille, Chasseur." : "❌ Code invalide ou expiré."]);

        } elseif ($text === '/stats') {
            $s = $pdo->prepare("SELECT * FROM players WHERE telegram_chat_id=?");
            $s->execute([$chat]);
            $p = $s->fetch();
            tg('sendMessage', ['chat_id' => $chat, 'text' => $p
                ? "👑 {$p['name']} - Niv. {$p['level']}\nSTR {$p['str']} | END {$p['endurance']} | AGI {$p['agility']}\nXP {$p['xp']}/{$p['max_xp']}"
                : "Compte non lié. Utilise le bouton « Lier mon Telegram » sur le site."]);

        } else {
            tg('sendMessage', ['chat_id' => $chat, 'text' => "Commandes : /stats"]);
        }
    }
}