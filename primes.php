<?php
require_once __DIR__ . '/cycle.php';
require_once __DIR__ . '/raids.php';

const PRIME_OR     = ['E' => 120, 'D' => 200, 'C' => 320, 'B' => 500, 'A' => 800, 'S' => 1200];
const PRIME_ECLATS = ['E' => 10,  'D' => 15,  'C' => 25,  'B' => 40,  'A' => 60,  'S' => 90];

function bracketDe(int $lvl): string { return PALIERS[palierDe($lvl)][2]; }

// Le Boss Recherché d'un cycle et d'une tranche de rang (le même pour tout le monde)
function bossRecherche(int $cycle, string $bracket): array {
    $l = array_values(array_filter(tousBosses(), fn($b) => $b['rang'] === $bracket));
    usort($l, fn($a, $b) => (crc32($cycle . $bracket . $a['id']) & 0x7fffffff) <=> (crc32($cycle . $bracket . $b['id']) & 0x7fffffff));
    $b = bossScale($l[0], 1.3, 1.15);
    $b['nom'] .= ' (Recherché)';
    return $b;
}

// Appelé à la victoire : le serveur tranche qui est « premier » (INSERT unique)
function reclamerPrime(PDO $pdo, int $pid, array $pr): array {
    $cycle = (int)$pr['cycle']; $br = (string)$pr['bracket'];
    $or = PRIME_OR[$br]; $ec = PRIME_ECLATS[$br];
    $msgs = [];

    $c = $pdo->prepare("INSERT IGNORE INTO bounty_done(cycle, player_id) VALUES(?,?)");
    $c->execute([$cycle, $pid]);
    if ($c->rowCount()) {
        $pdo->prepare("UPDATE players SET eclats=eclats+5 WHERE id=?")->execute([$pid]);
        $msgs[] = '+5 Éclats (trophée du cycle)';
    }
    $g = $pdo->prepare("SELECT guild_id FROM guild_members WHERE player_id=?"); $g->execute([$pid]);
    $gid = $g->fetchColumn(); $gid = $gid === false ? null : (int)$gid;

    $f = $pdo->prepare("INSERT IGNORE INTO bounty_first(cycle, bracket, kind, player_id, guild_id) VALUES(?,?, 'chasseur', ?, ?)");
    $f->execute([$cycle, $br, $pid, $gid]);
    if ($f->rowCount()) {
        $pdo->prepare("UPDATE players SET gold=gold+?, eclats=eclats+? WHERE id=?")->execute([$or, $ec, $pid]);
        ajouterEvenement($pdo, $pid, 'prime');
        array_unshift($msgs, "🏆 PREMIER CHASSEUR ! +$or Or, +$ec Éclats");
    }
    if ($gid) {
        $f2 = $pdo->prepare("INSERT IGNORE INTO bounty_first(cycle, bracket, kind, player_id, guild_id) VALUES(?,?, 'guilde', ?, ?)");
        $f2->execute([$cycle, $br, $pid, $gid]);
        if ($f2->rowCount()) {
            $m = $pdo->prepare("SELECT player_id FROM guild_members WHERE guild_id=?"); $m->execute([$gid]);
            $go = intdiv($or, 2); $ge = intdiv($ec, 2);
            foreach ($m->fetchAll(PDO::FETCH_COLUMN) as $mid) {
                $pdo->prepare("UPDATE players SET gold=gold+?, eclats=eclats+? WHERE id=?")->execute([$go, $ge, $mid]);
                if ((int)$mid !== $pid) notifLien($pdo, (int)$mid, "🏰 Ta guilde a vaincu le Boss Recherché en premier ! +$go Or, +$ge Éclats pour chaque membre.", 'prime.html');
            }
            $msgs[] = "🏰 PREMIÈRE GUILDE ! +$go Or, +$ge Éclats pour chaque membre";
        }
    }
    if (!$f->rowCount() && count($msgs) <= 1) array_unshift($msgs, 'Boss Recherché vaincu, mais un autre chasseur a pris la prime avant toi');
    return ['msg' => implode(' · ', $msgs)];
}