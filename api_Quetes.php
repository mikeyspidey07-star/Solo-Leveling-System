<?php
require 'config.php';
require_once 'events.php';
header('Content-Type: application/json');
needLogin();

$id = $_SESSION['pid'];
$mode = $_POST['mode'] ?? 'normal';
$s = $pdo->prepare("SELECT * FROM players WHERE id=?");
$s->execute([$id]);
$p = $s->fetch();

if ($mode === 'refuse') {
  $pdo->prepare("UPDATE players SET str=GREATEST(5,str-2), endurance=GREATEST(5,endurance-2) WHERE id=?")->execute([$id]);
  echo json_encode(['ok' => true]);
  exit;
}
if ($p['last_quest'] === date('Y-m-d')) {
  http_response_code(409);
  echo json_encode(['error' => 'Déjà validée aujourd\'hui']);
  exit;
}

$bonus = $mode === 'bonus';
$xp = $bonus ? 180 : 90;
$st = $bonus ? 4 : 2;
$gold = $bonus ? 50 : 20;
$p['xp'] += $xp;
$lvlUps = 0;
while ($p['xp'] >= $p['max_xp']) {
  $p['xp'] -= $p['max_xp'];
  $p['level']++;
  $p['max_xp'] += 50;
  $lvlUps++;
}

$pdo->prepare("UPDATE players SET xp=?, level=?, max_xp=?, gold=gold+?, str=str+?, endurance=endurance+?, agility=agility+?, last_quest=CURDATE() WHERE id=?")
    ->execute([$p['xp'], $p['level'], $p['max_xp'], $gold, $st, $st, $st, $id]);

ajouterEvenement($pdo, $id, $bonus ? 'quete_bonus' : 'quete');

echo json_encode(['ok' => true, 'xp' => $xp, 'gold' => $gold, 'stat' => $st, 'levelUps' => $lvlUps]);