<?php
require 'config.php';
require 'defis_lib.php';
header('Content-Type: application/json');
needLogin();
$me = (int)$_SESSION['pid'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    evaluerDefisEnRetard($pdo);
    $s = $pdo->prepare("SELECT c.id, c.exercise, c.target, c.status, c.expires_at, c.winner_id, c.challenger_id, c.opponent_id,
                               c.started_challenger IS NOT NULL AS lance_challenger,
                               c.started_opponent IS NOT NULL AS lance_opponent,
                               c.time_challenger, c.time_opponent, a.name AS challenger, b.name AS opponent
                        FROM challenges c
                        JOIN players a ON a.id = c.challenger_id
                        JOIN players b ON b.id = c.opponent_id
                        WHERE c.challenger_id=? OR c.opponent_id=?
                        ORDER BY c.id DESC LIMIT 30");
    $s->execute([$me, $me]);

    $actifs = []; $histo = [];
    foreach ($s->fetchAll() as $r) {
        if (in_array($r['status'], ['pending', 'accepted'], true)) {
            // temps cachés tant que le duel n'est pas terminé
            $r['joue_challenger'] = $r['time_challenger'] !== null;
            $r['joue_opponent']   = $r['time_opponent'] !== null;
            unset($r['time_challenger'], $r['time_opponent']);
            $actifs[] = $r;
        } elseif (count($histo) < 2) {
            $histo[] = $r;
        }
    }
    echo json_encode(['me' => $me, 'actifs' => $actifs, 'historique' => $histo]);
    exit;
}

switch ($_POST['action'] ?? '') {
    case 'send':    $res = envoyerDefi($pdo, $me, trim($_POST['opponent'] ?? ''), $_POST['exercise'] ?? '', (int)($_POST['target'] ?? 0)); break;
    case 'respond': $res = repondreDefi($pdo, $me, (int)($_POST['id'] ?? 0), ($_POST['accept'] ?? '0') === '1'); break;
    case 'start':   $res = demarrerDuel($pdo, $me, (int)($_POST['id'] ?? 0)); break;
    case 'finish':  $res = terminerDuel($pdo, $me, (int)($_POST['id'] ?? 0), (int)($_POST['reps'] ?? 0)); break;
    default:        http_response_code(400); $res = ['ok' => false, 'msg' => 'Action inconnue.'];
}
echo json_encode($res);