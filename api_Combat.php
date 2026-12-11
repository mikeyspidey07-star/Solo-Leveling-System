<?php
require 'config.php';
require 'bosses.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

function rep(array $a, int $c = 200) {
    http_response_code($c);
    echo json_encode($a, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}
function pv(array $p): int { return (int)$p['endurance'] * 5 + (int)$p['level'] * 10; }

$id = (int)$_SESSION['pid'];
$s = $pdo->prepare("SELECT name, level, str, endurance, agility, dungeon_keys FROM players WHERE id=?");
$s->execute([$id]);
$p = $s->fetch();

$msgFerme = "Portes fermées : aujourd'hui est un jour d'entraînement. Elles s'ouvrent mardi, vendredi et dimanche.";

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['v'] ?? '') === 'combat') {
        if (!estJourRepos()) rep(['error' => $msgFerme], 403);
        $i = $_SESSION['boss'] ?? null;
        if ($i === null) rep(['error' => 'Aucun boss actif.'], 404);
        rep(['joueur' => $p + ['pv' => pv($p)], 'boss' => BOSSES[$i]]);
    }
    if (!estJourRepos()) rep(['ferme' => true, 'cles' => (int)$p['dungeon_keys'], 'niveau' => (int)$p['level']]);
    if (empty($_SESSION['portes'])) {
        $k = array_rand(BOSSES, 3);
        shuffle($k);
        $_SESSION['portes'] = $k;
    }
    $portes = [];
    foreach ($_SESSION['portes'] as $i) {
        $portes[] = ['idx' => $i, 'rang' => BOSSES[$i]['rang'], 'nom' => BOSSES[$i]['nom'],
                     'niveauRequis' => BOSSES[$i]['niveauRequis'], 'diff' => BOSSES[$i]['diff']];
    }
    rep(['cles' => (int)$p['dungeon_keys'], 'niveau' => (int)$p['level'], 'portes' => $portes]);
}

if (!estJourRepos()) rep(['error' => $msgFerme], 403);

switch ($_POST['action'] ?? '') {
    case 'reroll':
        unset($_SESSION['portes']);
        rep(['ok' => true]);

    case 'enter':
        $i = (int)($_POST['idx'] ?? -1);
        if (!in_array($i, $_SESSION['portes'] ?? [], true)) rep(['error' => 'Porte invalide.'], 400);
        $u = $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys-1 WHERE id=? AND dungeon_keys>0");
        $u->execute([$id]);
        if (!$u->rowCount()) rep(['error' => 'Plus de clés : fais ta quête ou va à la boutique.'], 403);
        $_SESSION['boss'] = $i;
        unset($_SESSION['portes']);
        rep(['ok' => true]);

    case 'fight':
        $i = $_SESSION['boss'] ?? null;
        if ($i === null) rep(['error' => 'Aucun boss actif.'], 404);
        unset($_SESSION['boss']);
        $b = BOSSES[$i];
        $win = $p['str'] + $p['endurance'] + $p['agility'] + pv($p) / 10 >= $b['force'] + $b['agilite'] + $b['pv'] / 10;
        if ($win) {
            $pdo->prepare("UPDATE players SET level=level+1, str=str+5, endurance=endurance+4, agility=agility+3, xp=xp+50 WHERE id=?")->execute([$id]);
        } else {
            $pdo->prepare("UPDATE players SET level=GREATEST(1,level-1), str=GREATEST(5,str-4), endurance=GREATEST(5,endurance-3), agility=GREATEST(3,agility-2) WHERE id=?")->execute([$id]);
        }
        $s->execute([$id]);
        $p = $s->fetch();
        rep(['win' => $win, 'boss' => $b['nom'], 'joueur' => $p + ['pv' => pv($p)]]);

    default:
        rep(['error' => 'Action inconnue.'], 400);
}