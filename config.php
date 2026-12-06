<?php
session_start();
$pdo = new PDO("mysql:host=localhost;dbname=solo_leveling;charset=utf8mb4", "root", "",
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

function needLogin() {
  if (empty($_SESSION['pid'])) { http_response_code(401); echo json_encode(['error'=>'auth']); exit; }
}
function rank($lvl) {
  return $lvl>=50?'[S]':($lvl>=35?'[A]':($lvl>=20?'[B]':($lvl>=10?'[C]':($lvl>=5?'[D]':'[E]'))));
}