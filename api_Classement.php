<?php
require 'config.php';
require 'cycle.php';
header('Content-Type: application/json; charset=utf-8');
needLogin();
$me = (int)$_SESSION['pid'];

publierClassement($pdo);
$c = cycleCourant();
$live = classementCycle($pdo, $c);
$rang = 0; $mesPts = 0;
foreach ($live as $i => $j) if ((int)$j['id'] === $me) { $rang = $i + 1; $mesPts = (int)$j['pts']; }

$derniere = $pdo->query("SELECT MAX(cycle) FROM classements")->fetchColumn();
$prec = [];
if ($derniere) {
    $s = $pdo->prepare("SELECT rang, name, pts FROM classements WHERE cycle=? ORDER BY rang");
    $s->execute([$derniere]);
    $prec = $s->fetchAll();
}
$gen = $pdo->query("SELECT name, level FROM players ORDER BY level DESC, xp DESC, id ASC LIMIT 10")->fetchAll();

echo json_encode([
    'cycle'   => ['num' => $c['num'], 'fin_ts' => strtotime($c['fin']), 'now' => time()],
    'live'    => array_map(fn($j) => ['name' => $j['name'], 'level' => (int)$j['level'], 'pts' => (int)$j['pts'], 'moi' => (int)$j['id'] === $me],
                           array_slice($live, 0, 20)),
    'moi'     => ['rang' => $rang, 'total' => count($live), 'pts' => $mesPts],
    'prec'    => ['cycle' => $derniere ? (int)$derniere : null, 'liste' => $prec],
    'general' => $gen,
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);