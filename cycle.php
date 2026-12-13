<?php
require_once __DIR__ . '/notify.php';

const CYCLE_JOURS  = 4;
const CYCLE_DEPART = '2026-12-10';

function cycleBornes(int $num): array {
    $d = strtotime(CYCLE_DEPART . ' 00:00:00') + ($num - 1) * CYCLE_JOURS * 86400;
    return ['num' => $num, 'debut' => date('Y-m-d 00:00:00', $d), 'fin' => date('Y-m-d 00:00:00', $d + CYCLE_JOURS * 86400)];
}
function cycleCourant(): array {
    $n = (int)floor((strtotime('today') - strtotime(CYCLE_DEPART)) / 86400 / CYCLE_JOURS);
    return cycleBornes(max(1, $n + 1));
}
function classementCycle(PDO $pdo, array $b): array {
    $s = $pdo->prepare("SELECT p.id, p.name, p.level, COALESCE(SUM(e.points),0) AS pts
                        FROM players p
                        LEFT JOIN events e ON e.player_id=p.id AND e.created_at>=? AND e.created_at<?
                        GROUP BY p.id ORDER BY pts DESC, p.level DESC, p.id ASC");
    $s->execute([$b['debut'], $b['fin']]);
    return $s->fetchAll();
}
function classementGuildes(PDO $pdo, array $b, int $limit = 20): array {
    $s = $pdo->prepare("SELECT g.id, g.name, g.emblem, g.motto, COUNT(m.player_id) AS membres, COALESCE(SUM(pp.pts),0) AS pts
        FROM guilds g
        LEFT JOIN guild_members m ON m.guild_id=g.id
        LEFT JOIN (SELECT player_id, SUM(points) AS pts FROM events WHERE created_at>=? AND created_at<? GROUP BY player_id) pp ON pp.player_id=m.player_id
        GROUP BY g.id ORDER BY pts DESC, membres DESC LIMIT " . (int)$limit);
    $s->execute([$b['debut'], $b['fin']]);
    return $s->fetchAll();
}
// Publie le classement du cycle terminé (une seule fois) et prévient chaque joueur dans le site
function publierClassement(PDO $pdo): bool {
    $prev = cycleCourant()['num'] - 1;
    if ($prev < 1) return false;
    $ex = $pdo->prepare("SELECT COUNT(*) FROM classements WHERE cycle=?");
    $ex->execute([$prev]);
    if ($ex->fetchColumn() > 0) return false;

    $liste = classementCycle($pdo, cycleBornes($prev));
    if (!$liste) return false;
    $ins = $pdo->prepare("INSERT IGNORE INTO classements(cycle,rang,player_id,name,pts) VALUES(?,?,?,?,?)");
    foreach (array_slice($liste, 0, 10) as $i => $j) {
        $ins->execute([$prev, $i + 1, $j['id'], $j['name'], $j['pts']]);
        if ($i === 0 && !$ins->rowCount()) return false;          // déjà publié par une autre requête
    }
    $total = count($liste);
    foreach ($liste as $i => $j) {
        notifier($pdo, (int)$j['id'], "🏆 Classement du cycle $prev publié : tu es " . ($i + 1) . " / $total. Vainqueur : {$liste[0]['name']}.");
    }
    return true;
}