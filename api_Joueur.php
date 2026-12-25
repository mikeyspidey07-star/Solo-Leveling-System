<?php
require 'config.php'; header('Content-Type: application/json'); needLogin();
$s = $pdo->prepare("SELECT name,level,xp,max_xp,str,endurance,agility,gold,dungeon_keys,created_at,reps_jour,reps_date FROM players WHERE id=?");
$s->execute([$_SESSION['pid']]);
$p = $s->fetch();
$p['rank'] = rank($p['level']);
$p['jour'] = (int)date('w');
$p['repos'] = estJourRepos();
$reps = $p['reps_date'] === date('Y-m-d') ? (int)$p['reps_jour'] : 0;
$p['energie'] = max(0, 100 - (int)round($reps / 80 * 100));      // réserve de reps de combat du jour (80)
unset($p['reps_jour'], $p['reps_date']);
echo json_encode($p);