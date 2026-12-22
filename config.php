<?php
date_default_timezone_set('Africa/Dakar');
require_once file_exists(__DIR__ . '/db.php') ? __DIR__ . '/db.php' : __DIR__ . '/../db.php';

ini_set('display_errors', DEBUG ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

$pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET time_zone = '+00:00'");

// Protection : une requête POST doit venir de notre propre site
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $src = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
    if ($src !== '' && parse_url($src, PHP_URL_HOST) !== strtok($_SERVER['HTTP_HOST'] ?? '', ':')) { http_response_code(403); exit('Requête refusée.'); }
}

function needLogin() {
    if (empty($_SESSION['pid'])) { http_response_code(401); echo json_encode(['error' => 'auth']); exit; }
}
function rank($lvl) {
    return $lvl >= 50 ? '[S]' : ($lvl >= 35 ? '[A]' : ($lvl >= 20 ? '[B]' : ($lvl >= 10 ? '[C]' : ($lvl >= 5 ? '[D]' : '[E]'))));
}

// Programme : lun, mer, jeu, sam = entraînement | mar, ven, dim = repos (donjons ouverts)
const JOURS_ENTRAINEMENT = [1, 3, 4, 6];
function estJourEntrainement(?int $w = null): bool { return in_array($w ?? (int)date('w'), JOURS_ENTRAINEMENT, true); }
function estJourRepos(): bool { return !estJourEntrainement(); }