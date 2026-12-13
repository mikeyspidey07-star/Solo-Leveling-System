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

$rappels = []; $urgent = 0;

// messages privés non lus
$m = $pdo->prepare("SELECT p.name, COUNT(*) AS n FROM messages m JOIN players p ON p.id=m.from_id
                    WHERE m.kind='prive' AND m.to_id=? AND m.lu=0 GROUP BY p.id, p.name ORDER BY MAX(m.id) DESC");
$m->execute([$id]);
$msgs = $m->fetchAll();
if ($msgs) {
    $nb = array_sum(array_column($msgs, 'n'));
    $rappels[] = ['texte' => "✉️ $nb message(s) non lu(s) de " . implode(', ', array_column($msgs, 'name')) . '.',
                  'lien'  => 'messages.html?avec=' . rawurlencode($msgs[0]['name'])];
    $urgent += count($msgs);
}
// chat de guilde non lu
$q = $pdo->prepare("SELECT COUNT(*) FROM messages m JOIN guild_members gm ON gm.guild_id=m.guild_id AND gm.player_id=?
                    WHERE m.kind='guilde' AND m.from_id<>? AND m.id > COALESCE((SELECT last_id FROM guild_reads WHERE player_id=?),0)");
$q->execute([$id, $id, $id]);
if ((int)$q->fetchColumn() > 0) { $rappels[] = ['texte' => "🏰 Nouveaux messages dans le chat de ta guilde.", 'lien' => 'messages.html']; $urgent++; }

// rappels du jour
$p = $pdo->prepare("SELECT last_quest, dungeon_keys FROM players WHERE id=?");
$p->execute([$id]);
$j = $p->fetch();
if (estJourEntrainement()) {
    if ($j['last_quest'] !== date('Y-m-d')) { $rappels[] = ['texte' => "⚠️ Ta quête du jour n'est pas validée.", 'lien' => 'quests.html']; $urgent++; }
} else {
    $rappels[] = ['texte' => "🚪 Jour de repos : les portes sont ouvertes. 🔑 {$j['dungeon_keys']} clé(s).", 'lien' => 'portes.html'];
}

echo json_encode(['non_lues' => $nonLues, 'badge' => $nonLues + $urgent, 'rappels' => $rappels, 'liste' => $liste],
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);