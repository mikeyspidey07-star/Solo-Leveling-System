<?php
require 'programme.php';
header('Content-Type: application/json; charset=utf-8');
needLogin();
$id = (int)$_SESSION['pid'];

$s = $pdo->prepare("SELECT * FROM players WHERE id=?"); $s->execute([$id]); $p = $s->fetch();
$raw = $pdo->prepare("SELECT exo, best FROM records WHERE player_id=?"); $raw->execute([$id]); $raw = $raw->fetchAll(PDO::FETCH_KEY_PAIR);
$plan = planDuJour($p, recordsDe($pdo, $id));
$e = etatProgramme($p);
$r = min(5, (int)$p['rang_valide']);
$suiv = isset(TEST_RANG[$r + 1]) ? ['nom' => NOMS_RANG[$r + 1], 'pompes' => TEST_RANG[$r + 1][0], 'gainage' => TEST_RANG[$r + 1][1], 'squats' => TEST_RANG[$r + 1][2]] : null;

echo json_encode([
    'niveau'      => (int)$p['level'],
    'rang_valide' => NOMS_RANG[$r],
    'plafond'     => PLAFOND_NIVEAU[$r],
    'prochain_rang' => $suiv,
    'records'     => ['pompes' => $raw['pompes'] ?? null, 'gainage' => $raw['gainage'] ?? null, 'squats' => $raw['squats'] ?? null],
    'etat'        => ['tests' => $e['nb'], 'bloc' => $plan['bloc'], 'semaine' => $plan['semaine'], 'phase' => $plan['phase'], 'avant_test' => $e['avant_test'], 'du' => $e['due']],
    'plan'        => $plan,
    'annee'       => planAnnee(),
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);