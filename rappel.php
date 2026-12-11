<?php
require 'telegram.php';
date_default_timezone_set('Africa/Dakar');
$pdo = new PDO("mysql:host=localhost;dbname=solo_leveling;charset=utf8mb4", "root", "",
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$entrainement = in_array((int)date('w'), [1, 3, 4, 6], true);   // lun, mer, jeu, sam

if (!$entrainement) {
    $rows = $pdo->query("SELECT name, telegram_chat_id, dungeon_keys FROM players WHERE telegram_chat_id IS NOT NULL")->fetchAll();
    foreach ($rows as $p) {
        tg('sendMessage', [
            'chat_id' => $p['telegram_chat_id'],
            'text'    => "🚪 [SYSTÈME] {$p['name']}, jour de repos : les portes de donjon sont ouvertes.\n🔑 Clés disponibles : {$p['dungeon_keys']}",
        ]);
    }
    exit(count($rows) . " message(s) de repos envoyé(s).\n");
}

$phrases = [
    "Levez-vous. Ta quête quotidienne t'attend.",
    "Les faibles se plaignent. Les Monarques s'entraînent.",
    "Ils dorment pendant que tu deviens un monstre. Ne les imite pas.",
    "Le Système n'a pas choisi un faible. Prouve-le aujourd'hui.",
    "Chaque pompe que tu sautes, quelqu'un d'autre la fait à ta place.",
];

$s = $pdo->prepare("SELECT name, telegram_chat_id FROM players
                    WHERE telegram_chat_id IS NOT NULL
                    AND (last_quest IS NULL OR last_quest < ?)");
$s->execute([date('Y-m-d')]);
$rows = $s->fetchAll();

foreach ($rows as $p) {
    tg('sendMessage', [
        'chat_id' => $p['telegram_chat_id'],
        'text'    => "⚠️ [SYSTÈME] {$p['name']}, quête non validée aujourd'hui.\n\n« " . $phrases[array_rand($phrases)] . " »",
    ]);
}
echo count($rows) . " rappel(s) envoyé(s).\n";