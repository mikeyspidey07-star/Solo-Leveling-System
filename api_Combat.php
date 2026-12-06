<?php
require 'config.php'; header('Content-Type: application/json'); needLogin();
$id = $_SESSION['pid'];
if ($_POST['win'] === '1') {
  $pdo->prepare("UPDATE players SET level=level+1, str=str+5, endurance=endurance+4, agility=agility+3, xp=xp+50 WHERE id=?")->execute([$id]);
} else {
  $pdo->prepare("UPDATE players SET level=GREATEST(1,level-1), str=GREATEST(5,str-4), endurance=GREATEST(5,endurance-3), agility=GREATEST(3,agility-2) WHERE id=?")->execute([$id]);
}
echo json_encode(['ok'=>true]);