<?php
require 'config.php';
require 'items.php';
header('Content-Type: application/json; charset=utf-8');
needLogin();

$id = (int)$_SESSION['pid']; $j = date('Y-m-d');
$stock = stockDuJour(); $mar = fenetre('m', 60); $fl = fenetre('f', 30);
$ids = array_keys($stock);
$flashId = $ids[1 + (crc32('fi' . $j) & 0x7fffffff) % (count($ids) - 1)];
$prix  = fn(string $i): int => ($fl['actif'] && $i === $flashId) ? (int)round(ITEMS[$i]['prix'] * .7) : ITEMS[$i]['prix'];
$equip = fn(string $i): bool => isset(ITEMS[$i]['slot']);

$etat = function (?bool $ok, string $msg = '', ?array $coffre = null) use ($pdo, $id, $j, $stock, $mar, $fl, $flashId, $prix, $equip) {
    $s = $pdo->prepare("SELECT gold, dungeon_keys FROM players WHERE id=?"); $s->execute([$id]); $p = $s->fetch();
    $a = $pdo->prepare("SELECT item, qty FROM achats_jour WHERE player_id=? AND jour=?"); $a->execute([$id, $j]);
    $ach = $a->fetchAll(PDO::FETCH_KEY_PAIR);
    $inv = inventaire($pdo, $id);
    $b = bonus(equipes($pdo, $id));
    $fiche = fn(string $i, int $max) => ['id'=>$i, 'nom'=>ITEMS[$i]['nom'], 'ic'=>ITEMS[$i]['ic'], 'r'=>ITEMS[$i]['r'],
        'desc'=>ITEMS[$i]['desc'] . (isset(ITEMS[$i]['slot']) ? ' · ' . SLOTS[ITEMS[$i]['slot']] : ''),
        'prix'=>ITEMS[$i]['prix'], 'final'=>$prix($i), 'reste'=>max(0, $max - (int)($ach[$i] ?? 0)),
        'poss'=>$equip($i) && isset($inv[$i]), 'flash'=>$fl['actif'] && $i === $flashId];
    $items = []; foreach ($stock as $i => $max) $items[] = $fiche($i, $max);
    $possede = []; foreach ($inv as $i => $q) if (isset(ITEMS[$i])) $possede[] = ['ic'=>ITEMS[$i]['ic'], 'nom'=>ITEMS[$i]['nom'], 'qty'=>(int)$q];
    echo json_encode(['ok'=>$ok, 'msg'=>$msg, 'coffre'=>$coffre, 'gold'=>(int)$p['gold'], 'keys'=>(int)$p['dungeon_keys'],
        'items'=>$items, 'now'=>time(),
        'marchand'=>['actif'=>$mar['actif'], 'debut'=>$mar['debut'], 'fin'=>$mar['fin'], 'item'=>$fiche('relique', 1)],
        'flash'=>['nom'=>ITEMS[$flashId]['nom'], 'actif'=>$fl['actif'], 'debut'=>$fl['debut'], 'fin'=>$fl['fin']],
        'possede'=>$possede, 'red'=>['pompes'=>$b['pompes'], 'gainage'=>$b['gainage'], 'squats'=>$b['squats']]],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    if ($a === 'acheter') {
        $it = $_POST['id'] ?? '';
        if (!isset(ITEMS[$it])) $etat(false, 'Objet inconnu.');
        $max = $stock[$it] ?? ((!empty(ITEMS[$it]['marchand']) && $mar['actif']) ? 1 : 0);
        if ($max < 1) $etat(false, "Cet objet n'est pas en vente.");
        $q = $pdo->prepare("SELECT qty FROM achats_jour WHERE player_id=? AND item=? AND jour=?"); $q->execute([$id, $it, $j]);
        if ((int)$q->fetchColumn() >= $max) $etat(false, "Rupture de stock pour aujourd’hui.");
        if ($equip($it) && isset(inventaire($pdo, $id)[$it])) $etat(false, 'Tu possèdes déjà cet objet.');
        $p = $prix($it);
        $u = $pdo->prepare("UPDATE players SET gold=gold-? WHERE id=? AND gold>=?"); $u->execute([$p, $id, $p]);
        if (!$u->rowCount()) $etat(false, 'Fonds insuffisants.');
        gain($pdo, $id, $it);
        $pdo->prepare("INSERT INTO achats_jour(player_id,item,jour,qty) VALUES(?,?,?,1) ON DUPLICATE KEY UPDATE qty=qty+1")->execute([$id, $it, $j]);
        $etat(true, 'Achat réussi : ' . ITEMS[$it]['nom'] . ' ' . ITEMS[$it]['ic'] . ($equip($it) ? ' (voir Équipement)' : ''));
    }
    if ($a === 'coffre') {
        $u = $pdo->prepare("UPDATE players SET gold=gold-80 WHERE id=? AND gold>=80"); $u->execute([$id]);
        if (!$u->rowCount()) $etat(false, 'Il faut 80 Or pour ouvrir un coffre.');
        $x = random_int(1, 100); $r = $x <= 55 ? 'common' : ($x <= 85 ? 'rare' : ($x <= 97 ? 'epic' : 'legend'));
        $pool = array_keys(array_filter(ITEMS, fn($d) => $d['r'] === $r && empty($d['marchand'])));
        $it = $pool[random_int(0, count($pool) - 1)];
        if ($equip($it) && isset(inventaire($pdo, $id)[$it])) {
            $rb = (int)(ITEMS[$it]['prix'] * .4);
            $pdo->prepare("UPDATE players SET gold=gold+? WHERE id=?")->execute([$rb, $id]);
            $msg = "Doublon : " . ITEMS[$it]['nom'] . " remboursé en $rb Or.";
        } else { gain($pdo, $id, $it); $msg = 'Coffre : ' . ITEMS[$it]['nom'] . ' !'; }
        $etat(true, $msg, ['ic'=>ITEMS[$it]['ic'], 'nom'=>ITEMS[$it]['nom'], 'r'=>$r]);
    }
}
$etat(null);