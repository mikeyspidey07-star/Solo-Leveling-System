<?php
require 'config.php';
require_once 'defis_lib.php';
require_once 'events.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();
$me = (int)$_SESSION['pid'];

const AR_DUREE_REPS = 60;                                   // secondes, mode « maximum de reps »
const AR_OBJECTIFS = ['pompes' => [10, 15, 20, 30, 40, 50], 'squats' => [15, 20, 30, 40, 50, 60]];
const AR_DELAIS = [6, 12, 24, 48];
const AR_OR = [1 => 60, 2 => 35, 3 => 20, 4 => 10];
const AR_MAX_JOUR = 3;                                      // arènes récompensées par jour et par joueur

function sortie(array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function notifAr(PDO $pdo, int $pid, string $t): void {
    $pdo->prepare("INSERT INTO notifications(player_id, texte, lien) VALUES(?,?, 'arenes.html')")->execute([$pid, mb_substr($t, 0, 500)]);
}
function refus(string $m): array { return ['ok' => false, 'msg' => $m]; }

function creerArene(PDO $pdo, int $me, string $exo, string $mode, int $target, int $nb, array $noms, int $delai): array {
    if (!isset(AR_OBJECTIFS[$exo])) return refus('Exercice invalide.');
    if (!in_array($mode, ['temps', 'reps'], true)) return refus('Mode invalide.');
    if (!in_array($nb, [3, 4], true)) return refus('Une arène réunit 3 ou 4 joueurs.');
    if (!in_array($delai, AR_DELAIS, true)) return refus('Délai invalide.');
    if ($mode === 'temps' && !in_array($target, AR_OBJECTIFS[$exo], true)) return refus('Objectif invalide.');
    if ($mode === 'reps') $target = AR_DUREE_REPS;
    $noms = array_values(array_unique(array_filter(array_map('trim', $noms), 'strlen')));
    if (count($noms) !== $nb - 1) return refus('Invite exactement ' . ($nb - 1) . ' chasseurs différents.');
    $ids = [];
    foreach ($noms as $n) {
        $s = $pdo->prepare("SELECT id FROM players WHERE name=?"); $s->execute([$n]);
        $i = $s->fetchColumn();
        if (!$i) return refus("Chasseur introuvable : $n");
        if ((int)$i === $me) return refus('Tu fais déjà partie de l’arène.');
        $ids[] = (int)$i;
    }
    $c = $pdo->prepare("SELECT COUNT(*) FROM arenas WHERE creator_id=? AND status='ouverte'"); $c->execute([$me]);
    if ($c->fetchColumn() >= 3) return refus('Maximum 3 arènes ouvertes en même temps.');

    $pdo->prepare("INSERT INTO arenas(creator_id, exercise, mode, target, max_players, deadline) VALUES(?,?,?,?,?, DATE_ADD(NOW(), INTERVAL ? HOUR))")
        ->execute([$me, $exo, $mode, $target, $nb, $delai]);
    $aid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare("INSERT INTO arena_players(arena_id, player_id, etat) VALUES(?,?,?)");
    $ins->execute([$aid, $me, 'accepte']);
    $nom = nomJoueur($pdo, $me);
    $desc = $mode === 'temps' ? "$target $exo le plus vite possible" : "le maximum de $exo en " . AR_DUREE_REPS . ' s';
    foreach ($ids as $i) {
        $ins->execute([$aid, $i, 'invite']);
        notifAr($pdo, $i, "🏟️ $nom t'invite dans une arène à $nb : $desc. Tu as $delai h pour répondre et jouer.");
    }
    return ['ok' => true, 'msg' => 'Arène créée, invitations envoyées.'];
}

function repondreArene(PDO $pdo, int $me, int $id, bool $oui): array {
    $s = $pdo->prepare("SELECT a.* FROM arenas a JOIN arena_players ap ON ap.arena_id=a.id AND ap.player_id=?
                        WHERE a.id=? AND a.status='ouverte' AND a.deadline > NOW() AND ap.etat='invite'");
    $s->execute([$me, $id]);
    $a = $s->fetch();
    if (!$a) return refus('Invitation introuvable ou expirée.');
    $pdo->prepare("UPDATE arena_players SET etat=? WHERE arena_id=? AND player_id=?")->execute([$oui ? 'accepte' : 'refuse', $id, $me]);
    notifAr($pdo, (int)$a['creator_id'], ($oui ? '✅ ' : '❌ ') . nomJoueur($pdo, $me) . ($oui ? ' rejoint ton arène.' : ' refuse ton arène.'));
    conclureArene($pdo, $id, false);
    return ['ok' => true, 'msg' => $oui ? 'Tu es dans l’arène : joue avant l’heure limite !' : 'Invitation refusée.'];
}

// Le serveur note l'heure de départ : c'est lui qui mesure le chrono
function demarrerArene(PDO $pdo, int $me, int $id): array {
    $pdo->beginTransaction();
    $s = $pdo->prepare("SELECT a.exercise, a.mode, a.target, ap.started_ms FROM arenas a
                        JOIN arena_players ap ON ap.arena_id=a.id AND ap.player_id=?
                        WHERE a.id=? AND a.status='ouverte' AND a.deadline > NOW() AND ap.etat='accepte' FOR UPDATE");
    $s->execute([$me, $id]);
    $a = $s->fetch();
    if (!$a) { $pdo->rollBack(); return refus('Arène introuvable, terminée ou invitation non acceptée.'); }
    if ($a['started_ms'] !== null) { $pdo->rollBack(); return refus('Tu as déjà lancé ta tentative : pas de seconde chance.'); }
    $pdo->prepare("UPDATE arena_players SET started_ms=? WHERE arena_id=? AND player_id=?")->execute([maintenantMs(), $id, $me]);
    $pdo->commit();
    return ['ok' => true, 'msg' => 'C’est parti !', 'exercise' => $a['exercise'], 'mode' => $a['mode'], 'target' => (int)$a['target'], 'duree' => AR_DUREE_REPS];
}

function terminerArene(PDO $pdo, int $me, int $id, int $reps): array {
    $now = maintenantMs();
    $pdo->beginTransaction();
    $s = $pdo->prepare("SELECT a.exercise, a.mode, a.target, ap.started_ms, ap.resultat FROM arenas a
                        JOIN arena_players ap ON ap.arena_id=a.id AND ap.player_id=?
                        WHERE a.id=? AND a.status='ouverte' AND ap.etat='accepte' FOR UPDATE");
    $s->execute([$me, $id]);
    $a = $s->fetch();
    if (!$a || $a['started_ms'] === null) { $pdo->rollBack(); return refus("Tu n'as pas lancé cette arène."); }
    if ($a['resultat'] !== null) { $pdo->rollBack(); return refus('Tu as déjà terminé cette arène.'); }

    $ecoule = $now - (int)$a['started_ms'];
    $min = DUEL_MIN_MS_PAR_REP[$a['exercise']];
    if ($a['mode'] === 'temps') {
        $valide = $reps >= (int)$a['target'] && $ecoule >= $min * (int)$a['target'] && $ecoule <= DUEL_LIMITE_MS + DUEL_GRACE_MS;
        $res = $valide ? $ecoule : -1;
    } else {
        $valide = $reps > 0 && $reps <= intdiv($ecoule, $min) && $ecoule <= AR_DUREE_REPS * 1000 + 12000;
        $res = $valide ? min($reps, 200) : 0;
    }
    $pdo->prepare("UPDATE arena_players SET resultat=? WHERE arena_id=? AND player_id=?")->execute([$res, $id, $me]);
    $pdo->commit();
    conclureArene($pdo, $id, false);

    $txt = $a['mode'] === 'temps' ? ($valide ? 'Temps : ' . fmtTemps($res) . '.' : 'Tentative ratée (objectif non atteint, temps dépassé ou invalide).')
                                  : ($valide ? "$res répétitions validées." : 'Tentative invalide.');
    return ['ok' => true, 'msg' => $txt . ' Les résultats s’affichent quand l’arène est terminée.'];
}

// Termine l'arène quand tout le monde a joué (ou à l'heure limite), classe les joueurs et distribue les récompenses
function conclureArene(PDO $pdo, int $id, bool $force): void {
    $pdo->beginTransaction();
    $s = $pdo->prepare("SELECT * FROM arenas WHERE id=? AND status='ouverte' FOR UPDATE");
    $s->execute([$id]);
    $a = $s->fetch();
    if (!$a) { $pdo->rollBack(); return; }
    $p = $pdo->prepare("SELECT * FROM arena_players WHERE arena_id=? FOR UPDATE");
    $p->execute([$id]);
    $ps = $p->fetchAll();
    $invites = array_filter($ps, fn($x) => $x['etat'] === 'invite');
    $joueurs = array_values(array_filter($ps, fn($x) => $x['etat'] === 'accepte'));
    $attente = array_filter($joueurs, fn($x) => $x['resultat'] === null);
    if (!$force && ($invites || $attente)) { $pdo->rollBack(); return; }

    foreach ($joueurs as $k => $j) if ($j['resultat'] === null) $joueurs[$k]['resultat'] = $a['mode'] === 'temps' ? -1 : 0;   // forfaits
    $valides = array_values(array_filter($joueurs, fn($x) => (int)$x['resultat'] > 0));
    $pdo->prepare("UPDATE arena_players SET etat='refuse' WHERE arena_id=? AND etat='invite'")->execute([$id]);

    if (count($valides) < 2) {
        $pdo->prepare("UPDATE arenas SET status='annulee' WHERE id=?")->execute([$id]);
        $pdo->commit();
        foreach ($joueurs as $x) notifAr($pdo, (int)$x['player_id'], "🏟️ L'arène a été annulée : moins de 2 résultats valides.");
        return;
    }
    $asc = $a['mode'] === 'temps';
    usort($valides, fn($x, $y) => $asc ? (int)$x['resultat'] <=> (int)$y['resultat'] : (int)$y['resultat'] <=> (int)$x['resultat']);
    $rangs = []; $r = 0;
    foreach ($valides as $i => $v) {
        if ($i === 0 || (int)$v['resultat'] !== (int)$valides[$i - 1]['resultat']) $r = $i + 1;
        $rangs[(int)$v['player_id']] = $r;
    }
    $today = date('Y-m-d');
    $lim = $pdo->prepare("SELECT COUNT(*) FROM arena_players WHERE player_id=? AND recomp_date=? AND recompense>0");
    $gains = [];
    foreach ($joueurs as $j) {
        $pid = (int)$j['player_id']; $rg = $rangs[$pid] ?? null; $or = 0;
        if ($rg !== null) {
            $lim->execute([$pid, $today]);
            if ($lim->fetchColumn() < AR_MAX_JOUR) $or = AR_OR[min(4, $rg)];
        }
        $pdo->prepare("UPDATE arena_players SET resultat=?, rang=?, recompense=?, recomp_date=? WHERE arena_id=? AND player_id=?")
            ->execute([(int)$j['resultat'], $rg, $or, $or > 0 ? $today : null, $id, $pid]);
        $gains[$pid] = $or;
    }
    $pdo->prepare("UPDATE arenas SET status='terminee' WHERE id=?")->execute([$id]);
    $pdo->commit();

    // récompenses et notifications (hors transaction)
    $lignes = [];
    foreach ($valides as $v) {
        $pid = (int)$v['player_id'];
        $lignes[] = $rangs[$pid] . '. ' . nomJoueur($pdo, $pid) . ' : ' . ($asc ? fmtTemps((int)$v['resultat']) : $v['resultat'] . ' reps');
    }
    foreach ($joueurs as $j) {
        $pid = (int)$j['player_id']; $or = $gains[$pid] ?? 0; $rg = $rangs[$pid] ?? null;
        if ($or > 0) $pdo->prepare("UPDATE players SET gold=gold+? WHERE id=?")->execute([$or, $pid]);
        if ($rg !== null) ajouterEvenement($pdo, $pid, $rg === 1 ? 'arene_1' : 'arene');
        $perso = $rg === null ? "Tu n'as pas de résultat valide."
               : "Ta place : {$rg}e" . ($or > 0 ? " (+$or Or)" : ' (limite de ' . AR_MAX_JOUR . ' arènes récompensées par jour atteinte)');
        notifAr($pdo, $pid, "🏟️ Arène terminée !\n" . implode("\n", $lignes) . "\n" . $perso);
    }
}
function evaluerArenes(PDO $pdo): void {
    $ids = $pdo->query("SELECT id FROM arenas WHERE status='ouverte' AND deadline < DATE_SUB(NOW(), INTERVAL 5 MINUTE)")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) conclureArene($pdo, (int)$id, true);
}
function annulerArene(PDO $pdo, int $me, int $id): array {
    $s = $pdo->prepare("SELECT id FROM arenas WHERE id=? AND creator_id=? AND status='ouverte'"); $s->execute([$id, $me]);
    if (!$s->fetch()) return refus('Arène introuvable.');
    $l = $pdo->prepare("SELECT COUNT(*) FROM arena_players WHERE arena_id=? AND started_ms IS NOT NULL"); $l->execute([$id]);
    if ($l->fetchColumn() > 0) return refus('Impossible : quelqu’un a déjà lancé sa tentative.');
    $pdo->prepare("UPDATE arenas SET status='annulee' WHERE id=?")->execute([$id]);
    $q = $pdo->prepare("SELECT player_id FROM arena_players WHERE arena_id=? AND player_id<>?"); $q->execute([$id, $me]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $pid) notifAr($pdo, (int)$pid, "🏟️ " . nomJoueur($pdo, $me) . " a annulé l'arène.");
    return ['ok' => true, 'msg' => 'Arène annulée.'];
}

// ---------------- Lecture ----------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    evaluerArenes($pdo);
    $s = $pdo->prepare("SELECT a.id, a.exercise, a.mode, a.target, a.max_players, a.status, a.creator_id, c.name AS createur,
                               TIMESTAMPDIFF(SECOND, NOW(), a.deadline) AS reste
                        FROM arenas a JOIN arena_players m ON m.arena_id=a.id AND m.player_id=?
                        JOIN players c ON c.id=a.creator_id ORDER BY a.id DESC LIMIT 20");
    $s->execute([$me]);
    $actives = []; $histo = [];
    $pp = $pdo->prepare("SELECT ap.player_id, p.name, ap.etat, ap.started_ms IS NOT NULL AS lance, ap.resultat IS NOT NULL AS joue,
                                ap.resultat, ap.rang, ap.recompense
                         FROM arena_players ap JOIN players p ON p.id=ap.player_id WHERE ap.arena_id=?
                         ORDER BY (ap.rang IS NULL), ap.rang, p.name");
    foreach ($s->fetchAll() as $a) {
        $ouverte = $a['status'] === 'ouverte';
        if (!$ouverte && count($histo) >= 2) continue;                       // seulement les 2 dernières arènes terminées
        $pp->execute([$a['id']]);
        $parts = []; $moi = null;
        foreach ($pp->fetchAll() as $x) {
            $row = ['name' => $x['name'], 'etat' => $x['etat'], 'lance' => (bool)$x['lance'], 'joue' => (bool)$x['joue']];
            if (!$ouverte && $x['resultat'] !== null) {
                $v = (int)$x['resultat'];
                $row += ['rang' => $x['rang'] === null ? null : (int)$x['rang'], 'recompense' => (int)$x['recompense'],
                         'txt' => $a['mode'] === 'temps' ? ($v > 0 ? fmtTemps($v) : 'échec') : ($v > 0 ? "$v reps" : 'aucune')];
            }
            if ((int)$x['player_id'] === $me) $moi = $row;
            $parts[] = $row;
        }
        $item = ['id' => (int)$a['id'], 'exercise' => $a['exercise'], 'mode' => $a['mode'], 'target' => (int)$a['target'], 'max' => (int)$a['max_players'],
                 'status' => $a['status'], 'createur' => $a['createur'], 'moi_createur' => (int)$a['creator_id'] === $me,
                 'reste' => max(0, (int)$a['reste']), 'parts' => $parts, 'moi' => $moi];
        if ($ouverte) $actives[] = $item; else $histo[] = $item;
    }
    $out = ['actives' => $actives, 'histo' => $histo];
    if (($_GET['all'] ?? '') === '1') {
        $h = $pdo->prepare("SELECT name FROM players WHERE id<>? ORDER BY name LIMIT 500");
        $h->execute([$me]);
        $out['chasseurs'] = array_column($h->fetchAll(), 'name');
    }
    sortie($out);
}

// ---------------- Actions ----------------
switch ($_POST['action'] ?? '') {
    case 'creer':
        $noms = $_POST['noms'] ?? [];
        $res = creerArene($pdo, $me, $_POST['exercise'] ?? '', $_POST['mode'] ?? '', (int)($_POST['target'] ?? 0), (int)($_POST['nb'] ?? 0),
                          is_array($noms) ? $noms : [], (int)($_POST['delai'] ?? 0));
        break;
    case 'repondre': $res = repondreArene($pdo, $me, (int)($_POST['id'] ?? 0), ($_POST['accept'] ?? '0') === '1'); break;
    case 'start':    $res = demarrerArene($pdo, $me, (int)($_POST['id'] ?? 0)); break;
    case 'finish':   $res = terminerArene($pdo, $me, (int)($_POST['id'] ?? 0), (int)($_POST['reps'] ?? 0)); break;
    case 'annuler':  $res = annulerArene($pdo, $me, (int)($_POST['id'] ?? 0)); break;
    default:         http_response_code(400); $res = refus('Action inconnue.');
}
sortie($res);