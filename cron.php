<?php
require 'config.php';
require 'cycle.php';
header('Content-Type: text/plain; charset=utf-8');
if (!hash_equals(CRON_KEY, $_GET['key'] ?? '')) { http_response_code(403); exit('Clé invalide'); }

function rappels(PDO $pdo): string {
    if (!estJourEntrainement()) {
        $rows = $pdo->query("SELECT name, telegram_chat_id, dungeon_keys FROM players WHERE telegram_chat_id IS NOT NULL")->fetchAll();
        foreach ($rows as $p) {
            tg('sendMessage', ['chat_id' => $p['telegram_chat_id'],
                'text' => "🚪 [SYSTÈME] {$p['name']}, jour de repos : les portes de donjon sont ouvertes.\n🔑 Clés disponibles : {$p['dungeon_keys']}"]);
        }
        return count($rows) . " message(s) de repos.";
    }
    $phrases = [
        "Levez-vous. Ta quête quotidienne t'attend.",
        "Les faibles se plaignent. Les Monarques s'entraînent.",
        "Ils dorment pendant que tu deviens un monstre. Ne les imite pas.",
        "Le Système n'a pas choisi un faible. Prouve-le aujourd'hui.",
        "Chaque pompe que tu sautes, quelqu'un d'autre la fait à ta place.",
    ];
    $s = $pdo->prepare("SELECT name, telegram_chat_id FROM players WHERE telegram_chat_id IS NOT NULL AND (last_quest IS NULL OR last_quest < ?)");
    $s->execute([date('Y-m-d')]);
    $rows = $s->fetchAll();
    foreach ($rows as $p) {
        tg('sendMessage', ['chat_id' => $p['telegram_chat_id'],
            'text' => "⚠️ [SYSTÈME] {$p['name']}, quête non validée aujourd'hui.\n\n« " . $phrases[array_rand($phrases)] . " »"]);
    }
    return count($rows) . " rappel(s).";
}

echo rappels($pdo) . "\n";
echo publierClassement($pdo) !== null ? "Classement publié.\n" : "Pas de classement à publier.\n";