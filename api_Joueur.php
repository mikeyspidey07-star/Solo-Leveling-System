<?php
require 'config.php'; header('Content-Type: application/json'); needLogin();
$s = $pdo->prepare("SELECT name,level,xp,max_xp,str,endurance,agility,gold,dungeon_keys,created_at FROM players WHERE id=?");
$s->execute([$_SESSION['pid']]);
$p = $s->fetch();
$p['rank'] = rank($p['level']);
$p['jour'] = (int)date('w');
$p['repos'] = estJourRepos();
echo json_encode($p);