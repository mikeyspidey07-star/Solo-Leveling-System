<?php
require 'config.php';
require 'cycle.php';
header('Content-Type: application/json; charset=utf-8');
needLogin();
$id = (int)$_SESSION['pid'];

publierClassement($pdo);   // publie le classement du cycle terminé à la première visite

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'lire')
        $pdo->prepare("UPDATE notifications SET lu=1 WHERE player_id=?")->execute([$id]);
    echo json_encode(['ok' => true]);
    exit;
}

$s = $pdo->prepare("SELECT id, texte, lien, lu, created_at FROM notifications WHERE player_id=? ORDER BY id DESC LIMIT 20");
$s->execute([$id]);
$liste = $s->fetchAll();
$nonLues = 0;
foreach ($liste as $n) if (!$n['lu']) $nonLues++;

// Rappels du jour (remplacent les messages automatiques du bot)
$p = $pdo->prepare("SELECT last_quest, dungeon_keys FROM players WHERE id=?");
$p->execute([$id]);
$j = $p->fetch();
$rappels = []; $urgent = 0;
if (estJourEntrainement()) {
    if ($j['last_quest'] !== date('Y-m-d')) { $rappels[] = ['texte' => "⚠️ Ta quête du jour n'est pas validée.", 'lien' => 'quests.html']; $urgent = 1; }
} else {
    $rappels[] = ['texte' => "🚪 Jour de repos : les portes sont ouvertes. 🔑 {$j['dungeon_keys']} clé(s).", 'lien' => 'portes.html'];
}

echo json_encode(['non_lues' => $nonLues, 'badge' => $nonLues + $urgent, 'rappels' => $rappels, 'liste' => $liste],
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);