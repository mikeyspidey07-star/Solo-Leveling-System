<?php
require 'combat_lib.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

function tirerPortes(int $lvl, int $pal): array {
    $B = tousBosses(); $t = palierDe($lvl);
    $ids = fn(int $q) => array_keys(array_filter($B, fn($b) => $b['palier'] === $q));
    if ($pal < $t) { $l = $ids($pal); shuffle($l); return array_slice($l, 0, 3); }
    $c = $ids($t); shuffle($c);
    $p = array_slice($c, 0, $t < 13 ? 2 : 3);
    if ($t < 13) { $h = $ids($t + 1); shuffle($h); $p[] = $h[0]; }
    shuffle($p);
    return $p;
}

$id = (int)$_SESSION['pid'];
$S = $pdo->prepare(SQL_J); $S->execute([$id]); $p = $S->fetch();
$inv = inventaire($pdo, $id); $bon = bonus(equipes($pdo, $id));
$B = tousBosses();
$cb = chargerCb($pdo, $id);
$ferme = "Portes fermées : aujourd'hui est un jour d'entraînement. Elles s'ouvrent mardi, vendredi et dimanche.";

// ---- Extraction d'ombre : possible tous les jours ----
if (($_GET['v'] ?? '') === 'offre') rep(['offre' => offreEnCours($pdo, $id)]);
if (($_POST['action'] ?? '') === 'extraire') rep(repondreOffre($pdo, $id, ($_POST['oui'] ?? '0') === '1'));

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['v'] ?? '') === 'combat') {
        if (!estJourRepos()) rep(['error' => $ferme], 403);
        if (!$cb) rep(['error' => 'Aucun combat en cours.'], 404);
        if ($cb['type'] === 'graid' && !syncGraid($pdo, $cb)) { effacerCb($pdo, $id); rep(['error' => 'Ce raid est terminé.'], 404); }
        rep(payload($pdo, $p, $cb, $bon, $inv));
    }
    $t = palierDe((int)$p['level']);
    $pal = !empty($_GET['palier']) ? max(1, min($t, (int)$_GET['palier'])) : $t;
    $base = ['cles'=>(int)$p['dungeon_keys'], 'niveau'=>(int)$p['level'], 'palier'=>$t, 'palier_sel'=>$pal, 'rang'=>PALIERS[$t][2], 'combat'=>(bool)$cb];
    if (!estJourRepos()) rep(['ferme'=>true] + $base);
    $sp = $_SESSION['portes'] ?? null;
    if (!is_array($sp) || !isset($sp['ids']) || ($sp['p'] ?? 0) !== $pal || array_diff($sp['ids'], array_keys($B)))
        $_SESSION['portes'] = ['p' => $pal, 'ids' => tirerPortes((int)$p['level'], $pal)];
    $portes = [];
    foreach ($_SESSION['portes']['ids'] as $i) $portes[] = ['id'=>$i, 'rang'=>$B[$i]['rang'], 'nom'=>$B[$i]['nom'], 'palier'=>$B[$i]['palier'],
                                                          'niveauRequis'=>$B[$i]['niveauRequis'], 'diff'=>$B[$i]['diff']];
    rep(['portes'=>$portes] + $base);
}

if (!estJourRepos()) rep(['error' => $ferme], 403);

switch ($_POST['action'] ?? '') {
    case 'reroll':
        unset($_SESSION['portes']);
        rep(['ok' => true]);

    case 'enter':
        if ($cb) rep(['ok' => true, 'reprise' => true]);
        $i = (string)($_POST['id'] ?? '');
        if (!in_array($i, $_SESSION['portes']['ids'] ?? [], true)) rep(['error' => 'Porte invalide.'], 400);
        $u = $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys-1 WHERE id=? AND dungeon_keys>0");
        $u->execute([$id]);
        if (!$u->rowCount()) rep(['error' => 'Plus de clés : fais ta quête ou va à la boutique.'], 403);
        sauverCb($pdo, $id, nouveauCombat($p, $B[$i], 'porte'));
        unset($_SESSION['portes']);
        rep(['ok' => true]);

    case 'choose':
        if (!$cb) rep(['error' => 'Aucun combat en cours.'], 404);
        if ($cb['type'] === 'graid' && !syncGraid($pdo, $cb)) { effacerCb($pdo, $id); rep(['error' => 'Ce raid est terminé.'], 404); }
        $a = $_POST['act'] ?? '';
        $table = actionsPour($cb['type']);
        if (!isset($table[$a])) rep(['error' => 'Action inconnue.'], 400);
        if (repsJour($p) >= REPS_MAX_JOUR)
            rep(['error' => "Fatigue : plafond de " . REPS_MAX_JOUR . " reps atteint aujourd'hui. Ton combat est sauvegardé, reprends-le un prochain jour de repos."], 403);
        $sid = ''; $ser = 1;
        if ($a === 'invocation') {
            $sid = (string)($_POST['ombre'] ?? '');
            $o = $pdo->prepare("SELECT COUNT(*) FROM shadows WHERE player_id=? AND boss_id=?"); $o->execute([$id, $sid]);
            $bb = bossParId($sid);
            if (!$bb || !$o->fetchColumn()) rep(['error' => "Tu ne possèdes pas cette ombre."], 400);
            if (in_array($sid, $cb['ombres_utilisees'] ?? [], true)) rep(['error' => 'Cette ombre a déjà été invoquée dans ce raid.'], 400);
            $ser = serieOmbre($sid, $bb);
        }
        $n = besoin($a, $p, $cb['b'], $bon, $table, $ser);
        $cb['pending'] = ['act'=>$a, 'exo'=>$n['exo'], 'n'=>$n['n'], 't'=>ms(), 'ombre'=>$sid];
        sauverCb($pdo, $id, $cb);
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
        if ($pd['act'] === 'invocation') $cb['summon'] = $pd['ombre'];
        $om = (int)round((float)$pdo->query("SELECT COALESCE(SUM(1 + grade * 0.5), 0) FROM shadows WHERE player_id=$id")->fetchColumn());
        $res = $cb['type'] === 'graid' ? tourGraid($pdo, $id, $p, $cb, $pd['act'], $ratio, $om, $bon, $log)
        : resoudre($cb, $p, $pd['act'], $ratio, $om, $bon, $log);
        reponse($pdo, $id, $cb, $log, $res, $ratio);

    case 'potion':
        if (!$cb) rep(['error' => 'Aucun combat en cours.'], 404);
        $u = $pdo->prepare("UPDATE inventory SET qty=qty-1 WHERE player_id=? AND item='potion' AND qty>0"); $u->execute([$id]);
        if (!$u->rowCount()) rep(['error' => 'Plus de potion : achètes-en à la boutique.'], 403);
        $log = ['🧪 Tu bois une potion.'];
        $res = $cb['type'] === 'graid' ? tourGraid($pdo, $id, $p, $cb, 'potion', 1.0, 0, $bon, $log)
        : resoudre($cb, $p, 'potion', 1.0, 0, $bon, $log);
        reponse($pdo, $id, $cb, $log, $res, 1.0);
    case 'urgence':
        if (!$cb) rep(['error' => 'Aucun combat en cours.'], 404);
        if ($cb['type'] === 'graid' && !syncGraid($pdo, $cb)) { effacerCb($pdo, $id); rep(['error' => 'Ce raid est terminé.'], 404); }
        if (!empty($cb['urgence_used'])) rep(['error' => 'Invocation d’urgence déjà utilisée dans ce combat.'], 400);
        if ($cb['php'] >= $cb['pmax'] * .25) rep(['error' => 'Disponible uniquement sous 25 % de tes PV.'], 400);
        $om = (int)round((float)$pdo->query("SELECT COALESCE(SUM(1 + grade * 0.5), 0) FROM shadows WHERE player_id=$id")->fetchColumn());
        if ($om < 1) rep(['error' => 'Tu n’as aucune ombre : extrais celle d’un boss vaincu.'], 400);
        $cb['pending'] = null; $log = [];
        $res = $cb['type'] === 'graid' ? tourGraid($pdo, $id, $p, $cb, 'urgence', 1.0, $om, $bon, $log)
        : resoudre($cb, $p, 'urgence', 1.0, $om, $bon, $log);
        reponse($pdo, $id, $cb, $log, $res, 1.0);
    case 'fuite':
        effacerCb($pdo, $id);
        rep(['ok' => true]);

    default:
        rep(['error' => 'Action inconnue.'], 400);
}