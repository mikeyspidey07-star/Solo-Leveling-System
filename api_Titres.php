<?php
require 'config.php';
require_once 'bosses.php';
require_once 'raids.php';
header('Content-Type: application/json; charset=utf-8');
needLogin();

function nomOmbre(string $sid): ?string {
    $B = tousBosses();
    if (isset($B[$sid])) return $B[$sid]['nom'];
    if (strpos($sid, 'raid_') === 0) {
        $rid = substr($sid, 5);
        if (isset(RAIDS_PERSO[$rid])) return RAIDS_PERSO[$rid][2];
        if (isset(RAIDS_GUILDE[$rid])) return RAIDS_GUILDE[$rid][2];
    }
    return null;
}
function effetOmbre(string $sid, int $g): string {
    $t = ['attaque', 'garde', 'mixte'][(crc32($sid) & 0x7fffffff) % 3];
    if ($t === 'attaque') return '+' . round((.06 + .03 * $g) * 100) . ' % de dégâts';
    if ($t === 'garde')   return '−' . round((.04 + .02 * $g) * 100) . ' % de dégâts reçus';
    return '+' . round((.03 + .015 * $g) * 100, 1) . ' % d’XP et d’Or';
}

$s = $pdo->query("SELECT p.name, p.ombre_active AS sid, s.grade FROM players p
                  JOIN shadows s ON s.player_id=p.id AND s.boss_id=p.ombre_active
                  WHERE p.ombre_active IS NOT NULL LIMIT 600");
$out = [];
foreach ($s->fetchAll() as $r) {
    $n = nomOmbre($r['sid']);
    if (!$n) continue;
    $g = (int)$r['grade'];
    $out[$r['name']] = ['o' => $n, 'g' => $g, 'e' => effetOmbre($r['sid'], $g)];
}
echo json_encode((object)$out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);