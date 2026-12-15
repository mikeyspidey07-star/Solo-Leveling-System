<?php
require 'combat_lib.php';
require_once 'programme.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

function cloturer(PDO $pdo, int $id, int $xp, int $gold, int $cles, string $evt, array $extra = []): void {
    $today = date('Y-m-d');
    $u = $pdo->prepare("UPDATE players SET last_quest=?, quest_start=NULL, dungeon_keys=dungeon_keys+?, str=str+1, endurance=endurance+1, agility=agility+1
                        WHERE id=? AND (last_quest IS NULL OR last_quest<>?)");
    $u->execute([$today, $cles, $id, $today]);
    if (!$u->rowCount()) rep(['error' => "Déjà validée aujourd'hui"], 409);
    $r = appliquerXp($pdo, $id, $xp, $gold);
    ajouterEvenement($pdo, $id, $evt);
    rep(['ok' => true, 'xp' => $xp, 'gold' => $gold, 'keys' => $cles, 'stat' => 1, 'levelUps' => $r['levelUps'], 'bloque' => $r['bloque']] + $extra);
}

$id = (int)$_SESSION['pid'];
$mode = $_POST['mode'] ?? '';
$s = $pdo->prepare("SELECT * FROM players WHERE id=?"); $s->execute([$id]); $p = $s->fetch();

if (!estJourEntrainement()) rep(['error' => "Jour de repos : la quête est fermée, les portes de donjon sont ouvertes."], 403);
if ($p['last_quest'] === date('Y-m-d')) rep(['error' => "Déjà validée aujourd'hui"], 409);

$plan = planDuJour($p, recordsDe($pdo, $id));
$today = date('Y-m-d');

switch ($mode) {
    case 'start':
        $pdo->prepare("UPDATE players SET quest_start=? WHERE id=?")->execute([time(), $id]);
        rep(['ok' => true]);

    case 'normal':
        if ($plan['type'] !== 'seance') rep(['error' => "Aujourd'hui, c'est une épreuve des records : valide tes résultats."], 403);
        if (!$p['quest_start'] || time() - (int)$p['quest_start'] < $plan['minSec']) rep(['error' => 'Quête trop rapide : termine toutes les séries.'], 403);
        cloturer($pdo, $id, 90, 20, 1, 'quete');

    case 'test':
        if (!in_array($plan['type'], ['eval', 'test'], true)) rep(['error' => "Ce n'est pas un jour d'épreuve."], 403);
        if (!$p['quest_start']) rep(['error' => 'Épreuve non démarrée.'], 403);
        $res = ['pompes' => max(0, (int)($_POST['pompes'] ?? 0)), 'gainage' => max(0, (int)($_POST['gainage'] ?? 0)), 'squats' => max(0, (int)($_POST['squats'] ?? 0))];
        $o = $pdo->prepare("SELECT exo, best FROM records WHERE player_id=?"); $o->execute([$id]); $old = $o->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($res as $e => $v) {
            $max = isset($old[$e]) ? min(REC_MAX[$e], (int)round($old[$e] * 1.6) + 5) : REC_MAX[$e];
            if ($v > $max) rep(['error' => "Résultat invalide pour $e."], 400);
        }
        $minSec = (int)round(($res['pompes'] * .8 + $res['squats'] * .9 + $res['gainage']) * .7);
        if (time() - (int)$p['quest_start'] < $minSec) rep(['error' => 'Épreuve trop rapide : résultats refusés.'], 403);

        foreach ($res as $e => $v) {
            if ($v <= 0) continue;
            $new = isset($old[$e]) ? max($v, (int)round($old[$e] * .9)) : $v;       // un mauvais jour ne fait pas trop reculer
            $pdo->prepare("REPLACE INTO records(player_id, exo, best, updated) VALUES(?,?,?,?)")->execute([$id, $e, $new, $today]);
        }
        $pdo->prepare("UPDATE players SET prog_test=?, prog_nb=prog_nb+1 WHERE id=?")->execute([$today, $id]);

        $rec = recordsDe($pdo, $id); $rang = (int)$p['rang_valide']; $promu = [];
        while ($rang < 5 && $rec['pompes'] >= TEST_RANG[$rang + 1][0] && $rec['gainage'] >= TEST_RANG[$rang + 1][1] && $rec['squats'] >= TEST_RANG[$rang + 1][2]) {
            $rang++; $promu[] = NOMS_RANG[$rang];
        }
        if ($promu) {
            $pdo->prepare("UPDATE players SET rang_valide=? WHERE id=?")->execute([$rang, $id]);
            notifLien($pdo, $id, "🏅 Rang [" . NOMS_RANG[$rang] . "] validé par l'épreuve des records ! Ton niveau n'est plus bloqué.", 'programme.html');
        }
        cloturer($pdo, $id, 150, 40, 2, 'quete_bonus', ['records' => $rec, 'promu' => $promu]);

    default:
        rep(['error' => 'Mode inconnu.'], 400);
}