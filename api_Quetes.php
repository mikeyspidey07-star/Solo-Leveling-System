<?php
require 'config.php';
require_once 'events.php';
header('Content-Type: application/json');
needLogin();

function rep(array $a, int $c = 200) { http_response_code($c); echo json_encode($a); exit; }

function recompenser(PDO $pdo, array $p, bool $bonus, bool $penalty = false) {
    $xp = $bonus ? 180 : 90; $st = $bonus ? 4 : 2; $gold = $bonus ? 50 : 20; $cles = $bonus ? 2 : 1;
    $p['xp'] += $xp; $lv = 0;
    while ($p['xp'] >= $p['max_xp']) { $p['xp'] -= $p['max_xp']; $p['level']++; $p['max_xp'] += 50; $lv++; }
    $today = date('Y-m-d');
    $u = $pdo->prepare("UPDATE players SET xp=?, level=?, max_xp=?, gold=gold+?, dungeon_keys=dungeon_keys+?,
                        str=str+?, endurance=endurance+?, agility=agility+?,
                        last_quest=?, quest_start=NULL, bonus_offer=0, bonus_at=NULL
                        WHERE id=? AND (last_quest IS NULL OR last_quest<>?)");
    $u->execute([$p['xp'], $p['level'], $p['max_xp'], $gold, $cles, $st, $st, $st, $today, $p['id'], $today]);
    if (!$u->rowCount()) rep(['error' => "Déjà validée aujourd'hui"], 409);
    ajouterEvenement($pdo, (int)$p['id'], $bonus ? 'quete_bonus' : 'quete');
    rep(['ok' => true, 'xp' => $xp, 'gold' => $gold, 'keys' => $cles, 'stat' => $st, 'levelUps' => $lv, 'penalty' => $penalty]);
}

if (!estJourEntrainement())
    rep(['error' => "Jour de repos : la quête est fermée, les portes de donjon sont ouvertes."], 403);

$id = (int)$_SESSION['pid'];
$mode = $_POST['mode'] ?? '';
$s = $pdo->prepare("SELECT * FROM players WHERE id=?");
$s->execute([$id]);
$p = $s->fetch();

if ($p['last_quest'] === date('Y-m-d')) rep(['error' => "Déjà validée aujourd'hui"], 409);

$t0 = strtotime($p['created_at']);
$month = max(1, (date('Y') - date('Y', $t0)) * 12 + date('n') - date('n', $t0) + 1);
$minSec = 2 * (2 + $month) * 60;   // durée des 2 séries de gainage

switch ($mode) {
    case 'start':
        $pdo->prepare("UPDATE players SET quest_start=?, bonus_offer=0, bonus_at=NULL WHERE id=?")->execute([time(), $id]);
        rep(['ok' => true]);

    case 'normal':
        if (!$p['quest_start'] || time() - $p['quest_start'] < $minSec)
            rep(['error' => 'Quête trop rapide : termine toutes les séries.'], 403);
        if ($p['bonus_offer'] || random_int(1, 100) <= 40) {
            $pdo->prepare("UPDATE players SET bonus_offer=1 WHERE id=?")->execute([$id]);
            rep(['bonus_offer' => true]);
        }
        recompenser($pdo, $p, false);

    case 'accept':
        if (!$p['bonus_offer']) rep(['error' => 'Aucune quête bonus proposée.'], 403);
        $pdo->prepare("UPDATE players SET bonus_at=? WHERE id=?")->execute([time(), $id]);
        rep(['ok' => true]);

    case 'refuse':
        if (!$p['bonus_offer']) rep(['error' => 'Aucune quête bonus proposée.'], 403);
        $pdo->prepare("UPDATE players SET str=GREATEST(5,str-2), endurance=GREATEST(5,endurance-2) WHERE id=?")->execute([$id]);
        recompenser($pdo, $p, false, true);

    case 'bonus':
        if (!$p['bonus_offer'] || !$p['bonus_at'] || time() - $p['bonus_at'] < 20)
            rep(['error' => 'Quête bonus non effectuée.'], 403);
        recompenser($pdo, $p, true);

    default:
        rep(['error' => 'Mode inconnu.'], 400);
}