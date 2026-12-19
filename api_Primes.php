<?php
require 'combat_lib.php';
require_once 'primes.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

$id = (int)$_SESSION['pid'];
$S = $pdo->prepare(SQL_J); $S->execute([$id]); $p = $S->fetch();
$cy = cycleCourant(); $br = bracketDe((int)$p['level']); $boss = bossRecherche($cy['num'], $br);

$d = $pdo->prepare("SELECT COUNT(*) FROM bounty_done WHERE cycle=? AND player_id=?"); $d->execute([$cy['num'], $id]);
$deja = (bool)$d->fetchColumn();

// ---------------- Lancer le combat contre le Boss Recherché ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') !== 'prime') non('Action inconnue.');
    if (!estJourRepos()) non("Les portes sont fermées aujourd'hui (jour d'entraînement). Elles s'ouvrent mardi, vendredi et dimanche.");
    if (chargerCb($pdo, $id)) non('Tu as déjà un combat en cours : reprends-le d’abord.');
    if ($deja) non('Tu as déjà vaincu le Boss Recherché ce cycle.');
    $u = $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys-1 WHERE id=? AND dungeon_keys>0"); $u->execute([$id]);
    if (!$u->rowCount()) non('Il faut 1 clé pour affronter le Boss Recherché.');
    $c = nouveauCombat($p, $boss, 'porte');
    $c['prime'] = ['cycle' => $cy['num'], 'bracket' => $br];
    sauverCb($pdo, $id, $c);
    rep(['ok' => true]);
}

// ---------------- Lecture ----------------
$h = $pdo->prepare("SELECT f.cycle, f.kind, p.name AS chasseur, g.name AS guilde FROM bounty_first f
                    JOIN players p ON p.id=f.player_id LEFT JOIN guilds g ON g.id=f.guild_id
                    WHERE f.bracket=? AND f.cycle<=? ORDER BY f.cycle DESC LIMIT 14");
$h->execute([$br, $cy['num']]);
$premier = ['chasseur' => null, 'guilde' => null]; $histo = [];
foreach ($h->fetchAll() as $r) {
    $nom = $r['kind'] === 'chasseur' ? $r['chasseur'] : ($r['guilde'] ?? '—');
    if ((int)$r['cycle'] === $cy['num']) { $premier[$r['kind']] = $nom; continue; }
    $c = (int)$r['cycle'];
    $histo[$c] = $histo[$c] ?? ['cycle' => $c, 'boss' => bossRecherche($c, $br)['nom'], 'chasseur' => null, 'guilde' => null];
    $histo[$c][$r['kind']] = $nom;
}
rep(['cycle' => $cy['num'], 'fin_ts' => strtotime($cy['fin']), 'now' => time(), 'bracket' => $br,
     'boss' => ['nom' => $boss['nom'], 'rang' => $boss['rang'], 'palier' => $boss['palier'], 'image' => $boss['image'], 'pv' => $boss['pv'], 'force' => $boss['force']],
     'prime' => ['or' => PRIME_OR[$br], 'eclats' => PRIME_ECLATS[$br], 'guilde_or' => intdiv(PRIME_OR[$br], 2), 'guilde_eclats' => intdiv(PRIME_ECLATS[$br], 2)],
     'premier' => $premier, 'deja' => $deja, 'ferme' => !estJourRepos(), 'cles' => (int)$p['dungeon_keys'],
     'combat' => (bool)chargerCb($pdo, $id), 'histo' => array_slice(array_values($histo), 0, 5)]);