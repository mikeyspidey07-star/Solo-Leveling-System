<?php
require 'config.php';
header('Content-Type: application/json');
needLogin();
const CLE_PRIX = 50;
$id = (int)$_SESSION['pid'];
$ok = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cle') {
    $u = $pdo->prepare("UPDATE players SET gold=gold-?, dungeon_keys=dungeon_keys+1 WHERE id=? AND gold>=?");
    $u->execute([CLE_PRIX, $id, CLE_PRIX]);
    $ok = $u->rowCount() > 0;
}
$s = $pdo->prepare("SELECT gold, dungeon_keys AS `keys` FROM players WHERE id=?");
$s->execute([$id]);
echo json_encode(['ok' => $ok] + $s->fetch());