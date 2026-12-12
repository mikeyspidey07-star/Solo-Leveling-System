<?php
date_default_timezone_set('Africa/Dakar');
require 'cycle.php';
$pdo = new PDO("mysql:host=localhost;dbname=solo_leveling;charset=utf8mb4", "root", "",
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET time_zone = '+00:00'");
echo publierClassement($pdo) ?? "Rien à publier aujourd'hui.\n";