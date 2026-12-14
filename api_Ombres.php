<?php
require 'combat_lib.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

const GRADES = ['Normal', 'Élite', 'Chevalier', 'Général', 'Maréchal'];
$id = (int)$_SESSION['pid'];

function coutEvo(array $b, string $sid, int $g): array {
    return ['or' => (50 + 25 * (int)$b['palier']) * ($g + 1), 'eclats' => 4 * ($g + 1) + (strpos($sid, 'raid_') === 0 ? 6 : 0)];
}
function texteEffet(string $t, int $g): string {
    if ($t === 'attaque') return '+' . round((.06 + .03 * $g) * 100) . ' % de dégâts';
    if ($t === 'garde')   return '−' . round((.04 + .02 * $g) * 100) . ' % de dégâts reçus';
    return '+' . round((.03 + .015 * $g) * 100, 1) . ' % d’XP et d’Or';
}
function gradeDe(PDO $pdo, int $id, string $sid): ?int {
    $s = $pdo->prepare("SELECT grade FROM shadows WHERE player_id=? AND boss_id=?"); $s->execute([$id, $sid]);
    $g = $s->fetchColumn();
    return $g === false ? null : (int)$g;
}

// ---------------- Actions ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? ''; $sid = (string)($_POST['id'] ?? '');
    if ($a === 'off') {
        $pdo->prepare("UPDATE players SET ombre_active=NULL WHERE id=?")->execute([$id]);
        rep(['ok' => true, 'msg' => 'Aucune ombre active.']);
    }
    $g = gradeDe($pdo, $id, $sid); $b = bossParId($sid);
    if ($g === null || !$b) non("Tu ne possèdes pas cette ombre.");

    if ($a === 'active') {
        $pdo->prepare("UPDATE players SET ombre_active=? WHERE id=?")->execute([$sid, $id]);
        rep(['ok' => true, 'msg' => "👤 {$b['nom']} est ton ombre active."]);
    }
    if ($a === 'evoluer') {
        if ($g >= 4) non('Cette ombre est déjà au grade maximum.');
        $c = coutEvo($b, $sid, $g);
        $u = $pdo->prepare("UPDATE players SET gold=gold-?, eclats=eclats-? WHERE id=? AND gold>=? AND eclats>=?");
        $u->execute([$c['or'], $c['eclats'], $id, $c['or'], $c['eclats']]);
        if (!$u->rowCount()) non("Il te faut {$c['or']} Or et {$c['eclats']} Éclats.");
        $v = $pdo->prepare("UPDATE shadows SET grade=grade+1 WHERE player_id=? AND boss_id=? AND grade=?");
        $v->execute([$id, $sid, $g]);
        if (!$v->rowCount()) {
            $pdo->prepare("UPDATE players SET gold=gold+?, eclats=eclats+? WHERE id=?")->execute([$c['or'], $c['eclats'], $id]);
            non('Évolution impossible.');
        }
        rep(['ok' => true, 'msg' => "⬆️ {$b['nom']} devient " . GRADES[$g + 1] . ' !']);
    }
    non('Action inconnue.');
}

// ---------------- Lecture ----------------
$s = $pdo->prepare("SELECT boss_id, grade FROM shadows WHERE player_id=?"); $s->execute([$id]);
$pl = $pdo->prepare("SELECT ombre_active, gold, eclats FROM players WHERE id=?"); $pl->execute([$id]); $pl = $pl->fetch();
$liste = []; $poids = 0.0;
foreach ($s->fetchAll() as $row) {
    $sid = $row['boss_id']; $b = bossParId($sid);
    if (!$b) continue;
    $g = (int)$row['grade']; $o = ombreDe($sid, $b, $g); $poids += 1 + .5 * $g;
    $liste[] = ['id'=>$sid, 'nom'=>$b['nom'], 'palier'=>(int)$b['palier'], 'type'=>$o['type'], 'grade'=>$g, 'gradeNom'=>GRADES[$g],
                'atk'=>$o['atk'], 'def'=>(int)round($o['def'] * 100), 'series'=>serieOmbre($sid, $b), 'raid'=>strpos($sid, 'raid_') === 0,
                'effet'=>texteEffet($o['type'], $g), 'active'=>$pl['ombre_active'] === $sid, 'cout'=>$g >= 4 ? null : coutEvo($b, $sid, $g)];
}
usort($liste, fn($a, $b) => $b['active'] <=> $a['active'] ?: $b['palier'] <=> $a['palier'] ?: strcmp($a['nom'], $b['nom']));
rep(['gold'=>(int)$pl['gold'], 'eclats'=>(int)$pl['eclats'], 'total'=>count($liste), 'passif'=>min(10, (int)round($poids)) * 3, 'ombres'=>$liste]);