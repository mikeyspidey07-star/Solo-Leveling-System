<?php
date_default_timezone_set('Africa/Dakar');
session_start();
$pdo = new PDO("mysql:host=localhost;dbname=solo_leveling;charset=utf8mb4", "root", "",
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET time_zone = '+00:00'");   // même heure que PHP (Africa/Dakar = GMT)

function needLogin() {
  if (empty($_SESSION['pid'])) { http_response_code(401); echo json_encode(['error'=>'auth']); exit; }
}
function rank($lvl) {
  return $lvl>=50?'[S]':($lvl>=35?'[A]':($lvl>=20?'[B]':($lvl>=10?'[C]':($lvl>=5?'[D]':'[E]'))));
}

// Programme : lun, mer, jeu, sam = entraînement | mar, ven, dim = repos (donjons ouverts)
const JOURS_ENTRAINEMENT = [1, 3, 4, 6];
function estJourEntrainement(?int $w = null): bool { return in_array($w ?? (int)date('w'), JOURS_ENTRAINEMENT, true); }
function estJourRepos(): bool { return !estJourEntrainement(); }