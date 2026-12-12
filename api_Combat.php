<?php
require 'config.php';
require 'bosses.php';
require 'items.php';
require_once 'events.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

const REPS_MAX_JOUR = 80;                                   // plafond de fatigue par jour
const BASE   = ['attaque'=>['pompes',4], 'esquive'=>['gainage',10], 'soin'=>['squats',5]];
const MIN_MS = ['pompes'=>800, 'squats'=>900];              // temps minimal humain par rep
const SQL_J  = "SELECT name,level,xp,max_xp,str,endurance,agility,dungeon_keys,created_at,reps_jour,reps_date FROM players WHERE id=?";

function rep(array $a, int $c = 200) { http_response_code($c); echo json_encode($a, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE); exit; }
function ms(): int { return (int)round(microtime(true) * 1000); }
function pvMax(array $p): int { return (int)$p['endurance'] * 5 + (int)$p['level'] * 10; }
function mois(array $p): int { $t = strtotime($p['created_at']); return max(1, ((int)date('Y') - (int)date('Y', $t)) * 12 + (int)date('n') - (int)date('n', $t) + 1); }
function repsJour(array $p): int { return $p['reps_date'] === date('Y-m-d') ? (int)$p['reps_jour'] : 0; }
function coup(array $b, int $ph): int { return max(1, (int)round($b['force'] * 1.2 * ($ph === 2 ? 1.5 : 1) * random_int(85, 115) / 100)); }

function besoin(string $a, array $p, array $red, array $b): array {
    [$exo, $base] = BASE[$a];
    $brut = $base * (1 + (mois($p) - 1) * .2) * (1 + .05 * ($b['niveauRequis'] - 1));
    $r = $red[$exo] ?? 0;
    return ['exo'=>$exo, 'n'=>(int)max($exo === 'gainage' ? 3 : 1, round($brut * (1 - $r))), 'base'=>(int)round($brut), 'red'=>(int)round($r * 100)];
}
function payload(array $p, array $cb, array $inv): array {
    $b = BOSSES[$cb['boss']]; $red = reductions($inv); $bs = [];
    foreach (BASE as $a => $_) $bs[$a] = besoin($a, $p, $red, $b);
    return ['joueur'=>['name'=>$p['name'], 'level'=>(int)$p['level'], 'str'=>(int)$p['str'], 'endurance'=>(int)$p['endurance'], 'agility'=>(int)$p['agility']],
            'boss'=>['nom'=>$b['nom'], 'rang'=>$b['rang'], 'image'=>$b['image']],
            'etat'=>['php'=>$cb['php'], 'pmax'=>$cb['pmax'], 'bhp'=>max(0, $cb['bhp']), 'bmax'=>$cb['bmax'], 'phase'=>$cb['phase'], 'next'=>$cb['next']],
            'besoins'=>$bs, 'potions'=>(int)($inv['potion'] ?? 0), 'reps'=>['jour'=>repsJour($p), 'max'=>REPS_MAX_JOUR]];
}
function resoudre(array &$cb, array $p, string $act, float $ratio, int $ombres, bool $amulette, array &$log): array {
    $b = BOSSES[$cb['boss']]; $r = ['dB'=>0, 'dP'=>0, 'heal'=>0, 'crit'=>false, 'furie'=>false, 'fin'=>null]; $esq = 0.0;
    if ($act === 'attaque' && $ratio > 0) {
        $d = (($p['str'] + $p['agility']) * 1.2 + $p['level'] * 3) * (1 + .03 * min(10, $ombres)) * $ratio;
        $r['crit'] = random_int(1, 100) <= 10 + $p['agility'] * 0.3; if ($r['crit']) $d *= 1.8;
        $r['dB'] = (int)max(1, round($d)); $cb['bhp'] -= $r['dB'];
        $log[] = ($r['crit'] ? '💥 CRITIQUE ! ' : '💪 ') . "Tu infliges {$r['dB']} dégâts.";
    } elseif (($act === 'soin' && $ratio > 0) || $act === 'potion') {
        $h = (int)round($cb['pmax'] * ($act === 'potion' ? .4 : .3) * $ratio);
        $r['heal'] = min($h, $cb['pmax'] - $cb['php']); $cb['php'] += $r['heal'];
        $log[] = "💚 Tu récupères {$r['heal']} PV.";
    } elseif ($act === 'esquive' && $ratio > 0) {
        $esq = $ratio; $log[] = '🧘 Tu te mets en garde (esquive à ' . round($ratio * 100) . ' %).';
    }
    if ($cb['bhp'] <= 0) { $r['fin'] = 'win'; return $r; }
    if ($cb['phase'] === 1 && $cb['bhp'] <= $cb['bmax'] / 2) {
        $cb['phase'] = 2; $cb['next'] = coup($b, 2); $r['furie'] = true; $log[] = '🔥 PHASE 2 : ' . $b['nom'] . ' entre en fureur !';
    }
    $cp = max(1, $cb['next'] - intdiv((int)$p['endurance'], 4));
    $r['dP'] = (int)round($cp * (1 - $esq));
    $log[] = $r['dP'] <= 0 ? '✨ Esquive parfaite : aucun dégât !' : "💢 {$b['nom']} te frappe : -{$r['dP']} PV.";
    $cb['php'] -= $r['dP'];
    if ($cb['php'] <= 0) {
        if ($amulette && !$cb['second']) { $cb['second'] = true; $cb['php'] = (int)round($cb['pmax'] * .3); $log[] = '📿 L’Amulette te relève à 30 % PV !'; }
        else $r['fin'] = 'lose';
    }
    $cb['tour']++; $cb['next'] = coup($b, $cb['phase']);
    return $r;
}
function victoire(PDO $pdo, int $id, array $p, array $b, int $i): array {
    $xp = 60 + 10 * $b['niveauRequis']; $gold = 15 + 5 * $b['niveauRequis'];
    $x = (int)$p['xp'] + $xp; $lv = (int)$p['level']; $mx = (int)$p['max_xp']; $up = 0;
    while ($x >= $mx) { $x -= $mx; $lv++; $mx += 50; $up++; }
    $pdo->prepare("UPDATE players SET xp=?, level=?, max_xp=?, gold=gold+?, str=str+1, endurance=endurance+1, agility=agility+1 WHERE id=?")
        ->execute([$x, $lv, $mx, $gold, $id]);
    $n = $pdo->prepare("INSERT IGNORE INTO shadows(player_id,boss) VALUES(?,?)"); $n->execute([$id, $i]);
    ajouterEvenement($pdo, $id, 'boss');
    return ['win'=>true, 'xp'=>$xp, 'gold'=>$gold, 'levelUps'=>$up, 'ombre'=>$n->rowCount() > 0, 'nom'=>$b['nom']];

}
function defaite(PDO $pdo, int $id): array {
    $pdo->prepare("UPDATE players SET str=GREATEST(5,str-2), endurance=GREATEST(5,endurance-2) WHERE id=?")->execute([$id]);
    return ['win'=>false];
}
function reponse(PDO $pdo, int $id, array $cb, array $log, array $res, float $ratio): void {
    $s = $pdo->prepare(SQL_J); $s->execute([$id]); $p = $s->fetch();
    $inv = inventaire($pdo, $id); $fin = null;
    if ($res['fin']) $fin = $res['fin'] === 'win' ? victoire($pdo, $id, $p, BOSSES[$cb['boss']], $cb['boss']) : defaite($pdo, $id);
    $out = ['ok'=>true, 'ratio'=>$ratio, 'log'=>$log, 'res'=>$res, 'fin'=>$fin] + payload($p, $cb, $inv);
    if ($fin) unset($_SESSION['cb']); else $_SESSION['cb'] = $cb;
    rep($out);
}

$id = (int)$_SESSION['pid'];
$S = $pdo->prepare(SQL_J); $S->execute([$id]); $p = $S->fetch();
$inv = inventaire($pdo, $id);
$cb = $_SESSION['cb'] ?? null;
$ferme = "Portes fermées : aujourd'hui est un jour d'entraînement. Elles s'ouvrent mardi, vendredi et dimanche.";

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['v'] ?? '') === 'combat') {
        if (!estJourRepos()) rep(['error' => $ferme], 403);
        if (!$cb) rep(['error' => 'Aucun combat en cours.'], 404);
        rep(payload($p, $cb, $inv));
    }
    if (!estJourRepos()) rep(['ferme'=>true, 'cles'=>(int)$p['dungeon_keys'], 'niveau'=>(int)$p['level'], 'combat'=>(bool)$cb]);
    if (empty($_SESSION['portes'])) { $k = array_rand(BOSSES, 3); shuffle($k); $_SESSION['portes'] = $k; }
    $portes = [];
    foreach ($_SESSION['portes'] as $i) $portes[] = ['idx'=>$i, 'rang'=>BOSSES[$i]['rang'], 'nom'=>BOSSES[$i]['nom'],
                                                   'niveauRequis'=>BOSSES[$i]['niveauRequis'], 'diff'=>BOSSES[$i]['diff']];
    rep(['cles'=>(int)$p['dungeon_keys'], 'niveau'=>(int)$p['level'], 'portes'=>$portes, 'combat'=>(bool)$cb]);
}

if (!estJourRepos()) rep(['error' => $ferme], 403);

switch ($_POST['action'] ?? '') {
    case 'reroll':
        unset($_SESSION['portes']);
        rep(['ok' => true]);

    case 'enter':
        if ($cb) rep(['ok' => true, 'reprise' => true]);
        $i = (int)($_POST['idx'] ?? -1);
        if (!in_array($i, $_SESSION['portes'] ?? [], true)) rep(['error' => 'Porte invalide.'], 400);
        $u = $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys-1 WHERE id=? AND dungeon_keys>0");
        $u->execute([$id]);
        if (!$u->rowCount()) rep(['error' => 'Plus de clés : fais ta quête ou va à la boutique.'], 403);
        $b = BOSSES[$i]; $pm = pvMax($p);
        $_SESSION['cb'] = ['boss'=>$i, 'php'=>$pm, 'pmax'=>$pm, 'bhp'=>$b['pv'], 'bmax'=>$b['pv'], 'phase'=>1, 'tour'=>1,
                           'second'=>false, 'next'=>coup($b, 1), 'pending'=>null];
        unset($_SESSION['portes']);
        rep(['ok' => true]);

    case 'choose':
        if (!$cb) rep(['error' => 'Aucun combat en cours.'], 404);
        $a = $_POST['act'] ?? '';
        if (!isset(BASE[$a])) rep(['error' => 'Action inconnue.'], 400);
        if (repsJour($p) >= REPS_MAX_JOUR)
            rep(['error' => "Fatigue : plafond de " . REPS_MAX_JOUR . " reps atteint aujourd'hui. Ton combat est sauvegardé, reprends-le un prochain jour de repos."], 403);
        $n = besoin($a, $p, reductions($inv), BOSSES[$cb['boss']]);
        $cb['pending'] = ['act'=>$a, 'exo'=>$n['exo'], 'n'=>$n['n'], 't'=>ms()];
        $_SESSION['cb'] = $cb;
        rep(['ok' => true, 'besoin' => $n]);

    case 'done':
        if (!$cb || empty($cb['pending'])) rep(['error' => 'Aucune série lancée.'], 400);
        $pd = $cb['pending']; $cb['pending'] = null; $log = [];
        $reps = min(max(0, (int)($_POST['reps'] ?? 0)), $pd['n']);
        $el = ms() - $pd['t'];
        $min = $pd['exo'] === 'gainage' ? max(0, $reps * 1000 - 2000) : $reps * MIN_MS[$pd['exo']];
        if ($reps < 1 || $el < $min || $el > 300000) { $ratio = 0.0; $log[] = '⚠️ Série invalide ou trop courte : aucun effet.'; }
        else {
            $ratio = $reps / $pd['n'];
            if ($ratio < 1) $log[] = "Série partielle : $reps / {$pd['n']} → effet à " . round($ratio * 100) . ' %.';
            $c = $pd['exo'] === 'gainage' ? (int)ceil($reps / 2) : $reps; $today = date('Y-m-d');
            $pdo->prepare("UPDATE players SET reps_jour=IF(reps_date=?,reps_jour,0)+?, reps_date=? WHERE id=?")->execute([$today, $c, $today, $id]);
        }
        $om = (int)$pdo->query("SELECT COUNT(*) FROM shadows WHERE player_id=$id")->fetchColumn();
        $res = resoudre($cb, $p, $pd['act'], $ratio, $om, isset($inv['amulette']), $log);
        reponse($pdo, $id, $cb, $log, $res, $ratio);

    case 'potion':
        if (!$cb) rep(['error' => 'Aucun combat en cours.'], 404);
        $u = $pdo->prepare("UPDATE inventory SET qty=qty-1 WHERE player_id=? AND item='potion' AND qty>0"); $u->execute([$id]);
        if (!$u->rowCount()) rep(['error' => 'Plus de potion : achètes-en à la boutique.'], 403);
        $log = ['🧪 Tu bois une potion.'];
        $res = resoudre($cb, $p, 'potion', 1.0, 0, isset($inv['amulette']), $log);
        reponse($pdo, $id, $cb, $log, $res, 1.0);

    case 'fuite':
        unset($_SESSION['cb']);
        rep(['ok' => true]);

    default:
        rep(['error' => 'Action inconnue.'], 400);
}