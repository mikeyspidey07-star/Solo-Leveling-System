<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/paliers.php';

const TEST_RANG = [1 => [10, 45, 15], 2 => [20, 75, 30], 3 => [30, 105, 40], 4 => [40, 140, 50], 5 => [50, 180, 60]];  // [pompes, gainage s, squats]
const CAP_CIBLE = ['pompes' => 40, 'squats' => 50, 'gainage' => 150];     // plafond d'une série d'entraînement
const REC_MAX   = ['pompes' => 100, 'squats' => 150, 'gainage' => 180];   // plafond d'un record
const REC_MIN   = ['pompes' => 5, 'squats' => 8, 'gainage' => 20];        // valeur de départ
const NOMS_PHASE = ['Fondations', 'Volume', 'Force', 'Densité', 'Pic & bilan'];

function phaseDe(int $b): int { return $b < 2 ? 0 : ($b < 5 ? 1 : ($b < 8 ? 2 : ($b < 11 ? 3 : 4))); }

// [nom du jour, [[exercice, libellé, facteur de charge, écart de séries, tempo lent]]]
function jourPlan(int $dow, int $phase): array {
    $jeudi = $phase === 2 ? ['pompes', 'Pompes lentes (3 s à la descente)', .6, 0, true] : ['pompes', 'Pompes diamant', .75, 0, false];
    $plan = [
        1 => ['Poussée',         [['pompes', 'Pompes', 1.0, 0, false], ['gainage', 'Gainage', 1.0, 0, false], ['squats', 'Squats', .8, -2, false]]],
        3 => ['Jambes',          [['squats', 'Squats', 1.0, 0, false], ['gainage', 'Gainage', .9, -1, false], ['pompes', 'Pompes', .8, -2, false]]],
        4 => ['Poussée variée',  [$jeudi, ['gainage', 'Gainage', 1.0, 0, false], ['squats', 'Squats', .8, -2, false]]],
        6 => ['Circuit complet', [['pompes', 'Pompes larges', .9, -1, false], ['gainage', 'Gainage', .9, -1, false], ['squats', 'Squats', .9, -1, false]]],
    ];
    return $plan[$dow] ?? ['Repos', []];
}
function recordsDe(PDO $pdo, int $pid): array {
    $s = $pdo->prepare("SELECT exo, best FROM records WHERE player_id=?"); $s->execute([$pid]);
    $r = $s->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (REC_MIN as $e => $m) $r[$e] = max($m, (int)($r[$e] ?? 0));
    return $r;
}
// Position dans le programme : un test tous les 28 jours, les blocs se calent sur la date du dernier test
function etatProgramme(array $p): array {
    $nb = (int)$p['prog_nb']; $t = $p['prog_test'];
    $jours = $t ? (int)floor((strtotime(date('Y-m-d')) - strtotime($t)) / 86400) : 0;
    return ['nb' => $nb, 'due' => !$t || $jours >= 28, 'jours' => $jours, 'k' => $t ? min(3, intdiv($jours, 7)) : 0,
            'b' => max(0, $nb - 1), 'avant_test' => $t ? max(0, 28 - $jours) : 0];
}
function planDuJour(array $p, array $rec): array {
    $e = etatProgramme($p);
    $base = ['bloc' => $e['b'] + 1, 'semaine' => $e['k'] + 1, 'phase' => NOMS_PHASE[phaseDe($e['b'])], 'series' => [], 'minSec' => 0,
             'prochain_test' => $p['prog_test'] ? date('Y-m-d', strtotime($p['prog_test'] . ' +28 days')) : null];
    if (!estJourEntrainement()) return ['type' => 'repos', 'jour' => 'Repos'] + $base;
    if ($p['last_quest'] === date('Y-m-d')) return ['type' => 'fait', 'jour' => 'Séance terminée'] + $base;

    if ($e['due']) {
        $type = $e['nb'] === 0 ? 'eval' : 'test';
        $mk = fn($x, $l) => ['exo' => $x, 'label' => $l, 'cible' => 0, 'max' => true, 'tempo' => false];
        return ['type' => $type, 'jour' => $type === 'eval' ? 'Évaluation de départ' : 'Épreuve des records',
                'series' => [$mk('pompes', 'Test : maximum de pompes strictes'), $mk('gainage', 'Test : gainage le plus long'), $mk('squats', 'Test : maximum de squats')]] + $base;
    }
    $b = $e['b']; $k = $e['k'];
    [$nom, $ex] = jourPlan((int)date('w'), phaseDe($b));
    $S = $b < 2 ? 3 : 4;
    if ($k === 3) $S = max(2, $S - 1);
    $pct = $k === 3 ? .45 : min(.72, .60 + .015 * $b) + [0, .07, .14][$k];
    $series = []; $min = 0.0;
    foreach ($ex as [$exo, $label, $f, $delta, $lent]) {
        $C = min(CAP_CIBLE[$exo], $rec[$exo]);
        $cible = $exo === 'gainage' ? max(10, (int)(round($C * $pct * $f / 5) * 5)) : max($exo === 'pompes' ? 3 : 5, (int)round($C * $pct * $f));
        $n = max(2, $S + $delta);
        if ($rec[$exo] >= CAP_CIBLE[$exo]) $n = min(5, $n + 1);          // plafond atteint : on ajoute une série
        for ($i = 1; $i <= $n; $i++) {
            $series[] = ['exo' => $exo, 'label' => "$label : série $i/$n", 'cible' => $cible, 'max' => false, 'tempo' => $lent];
            $min += $exo === 'gainage' ? $cible : $cible * ($lent ? 2.5 : ($exo === 'pompes' ? .8 : .9));
        }
    }
    return ['type' => 'seance', 'jour' => $nom, 'series' => $series, 'minSec' => (int)round($min * .7), 'pct' => (int)round($pct * 100)] + $base;
}
function planAnnee(): array {
    $desc = ['Technique et régularité : 3 séries, charge modérée.', 'Plus de séries (4) : tu construis la masse.',
             'Pompes lentes et charge plus haute : tu consolides la force.', 'Volume élevé : tu cherches le détail musculaire.',
             'Dernier effort de l’année, puis grand bilan.'];
    $out = [];
    for ($b = 0; $b < 13; $b++) {
        $ph = phaseDe($b); $base = min(.72, .60 + .015 * $b);
        $out[] = ['bloc' => $b + 1, 'semaines' => [4 * $b + 1, 4 * $b + 4], 'phase' => NOMS_PHASE[$ph], 'series' => $b < 2 ? 3 : 4,
                  'charges' => [(int)round($base * 100), (int)round(($base + .07) * 100), (int)round(($base + .14) * 100), 45], 'note' => $desc[$ph]];
    }
    return $out;
}