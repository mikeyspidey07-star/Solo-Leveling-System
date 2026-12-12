<?php
require 'config.php';
require 'items.php';
header('Content-Type: application/json; charset=utf-8');
needLogin();
$id = (int)$_SESSION['pid'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    if ($a === 'equip') {
        $it = $_POST['id'] ?? '';
        if (!isset(ITEMS[$it]['slot']) || !isset(inventaire($pdo, $id)[$it])) $msg = 'Objet indisponible.';
        else {
            $pdo->prepare("REPLACE INTO equipped(player_id,slot,item) VALUES(?,?,?)")->execute([$id, ITEMS[$it]['slot'], $it]);
            $msg = 'Équipé : ' . ITEMS[$it]['nom'];
        }
    } elseif ($a === 'unequip') {
        $sl = $_POST['slot'] ?? '';
        if (isset(SLOTS[$sl])) {
            $pdo->prepare("REPLACE INTO equipped(player_id,slot,item) VALUES(?,?, '')")->execute([$id, $sl]);
            $msg = 'Emplacement vidé.';
        }
    }
}
$inv = inventaire($pdo, $id);
$eq = equipes($pdo, $id);
$b = bonus($eq);
$fiche = fn(string $i) => ['id'=>$i, 'nom'=>ITEMS[$i]['nom'], 'ic'=>ITEMS[$i]['ic'], 'r'=>ITEMS[$i]['r'], 'desc'=>ITEMS[$i]['desc'], 'slot'=>ITEMS[$i]['slot'] ?? ''];
$slots = [];
foreach (SLOTS as $sl => $nom) $slots[] = ['slot'=>$sl, 'nom'=>$nom, 'item'=>isset($eq[$sl]) ? $fiche($eq[$sl]) : null];
$poss = [];
foreach ($inv as $it => $q) if (isset(ITEMS[$it]['slot'])) $poss[] = $fiche($it) + ['equipe' => (($eq[ITEMS[$it]['slot']] ?? null) === $it)];
$s = $pdo->prepare("SELECT dungeon_keys FROM players WHERE id=?"); $s->execute([$id]);

echo json_encode(['msg'=>$msg, 'slots'=>$slots, 'possedes'=>$poss, 'potions'=>(int)($inv['potion'] ?? 0), 'cles'=>(int)$s->fetchColumn(),
    'bonus'=>['pompes'=>$b['pompes'], 'gainage'=>$b['gainage'], 'squats'=>$b['squats'], 'xp'=>$b['xp'], 'or'=>$b['or'], 'res'=>$b['res'], 'second'=>$b['second']]],
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);