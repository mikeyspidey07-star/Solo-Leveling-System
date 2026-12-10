<?php
require 'telegram.php';
require 'defis_lib.php';

$pdo = new PDO("mysql:host=localhost;dbname=solo_leveling;charset=utf8mb4", "root", "",
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

function joueurParChat(PDO $pdo, $chat) {
    $s = $pdo->prepare("SELECT * FROM players WHERE telegram_chat_id=?");
    $s->execute([$chat]);
    return $s->fetch();
}

function envoyer($chat, $texte, $boutons = []) {
    $p = ['chat_id' => $chat, 'text' => $texte];
    if ($boutons) $p['reply_markup'] = json_encode(['inline_keyboard' => $boutons]);
    tg('sendMessage', $p);
}

$offset = 0;
echo "Bot en écoute...\n";

while (true) {
    $r = tg('getUpdates', ['offset' => $offset, 'timeout' => 25]);
    foreach ($r['result'] ?? [] as $u) {
        $offset = $u['update_id'] + 1;

        // Clic sur un bouton ✅ / ❌ sous un défi
        if (isset($u['callback_query'])) {
            $cb = $u['callback_query'];
            $chat = $cb['message']['chat']['id'];
            tg('answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            $p = joueurParChat($pdo, $chat);
            if ($p && preg_match('/^(acc|ref):(\d+)$/', $cb['data'] ?? '', $m)) {
                $res = repondreDefi($pdo, (int)$p['id'], (int)$m[2], $m[1] === 'acc');
                envoyer($chat, $res['msg']);
            }
            continue;
        }

        $msg = $u['message'] ?? null;
        if (!$msg) continue;

        $chat = $msg['chat']['id'];
        $text = trim($msg['text'] ?? '');
        $p = joueurParChat($pdo, $chat);

        if (preg_match('/^\/start\s+(\w+)$/', $text, $m)) {
            $s = $pdo->prepare("UPDATE players SET telegram_chat_id=?, link_code=NULL WHERE link_code=?");
            $s->execute([$chat, $m[1]]);
            envoyer($chat, $s->rowCount() ? "✅ Compte lié. Le Système te surveille, Chasseur." : "❌ Code invalide ou expiré.");

        } elseif (!$p) {
            envoyer($chat, "Compte non lié. Utilise le bouton « Lier mon Telegram » sur le site.");

        } elseif ($text === '/stats') {
            envoyer($chat, "👑 {$p['name']} - Niv. {$p['level']}\nSTR {$p['str']} | END {$p['endurance']} | AGI {$p['agility']}\nXP {$p['xp']}/{$p['max_xp']}");

        } elseif ($text === '/classement') {
            $top = $pdo->query("SELECT name, level FROM players ORDER BY level DESC, xp DESC, id ASC LIMIT 10")->fetchAll();
            $lignes = [];
            foreach ($top as $i => $j) $lignes[] = ($i + 1) . ". {$j['name']} - Niv. {$j['level']}";
            envoyer($chat, "🏆 Classement des Chasseurs\n\n" . implode("\n", $lignes));

        } elseif ($text === '/defis') {
            evaluerDefisEnRetard($pdo);
            $s = $pdo->prepare("SELECT c.id, c.exercise, c.target, a.name FROM challenges c JOIN players a ON a.id=c.challenger_id
                                WHERE c.opponent_id=? AND c.status='pending' AND c.expires_at > NOW()");
            $s->execute([$p['id']]);
            $liste = $s->fetchAll();
            if (!$liste) envoyer($chat, "Aucun défi en attente.");
            foreach ($liste as $d) {
                envoyer($chat, "⚔️ {$d['name']} te défie : {$d['target']} {$d['exercise']} au chrono",
                    [[['text' => '✅ Accepter', 'callback_data' => "acc:{$d['id']}"], ['text' => '❌ Refuser', 'callback_data' => "ref:{$d['id']}"]]]);
            }

        } else {
            envoyer($chat, "Commandes : /stats, /classement, /defis");
        }
    }
}