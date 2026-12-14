<?php
require_once __DIR__ . '/raids.php';

const SLOTS = ['arme'=>'Arme', 'armure'=>'Armure', 'bottes'=>'Bottes', 'accessoire'=>'Accessoire', 'relique'=>'Relique'];
const ITEMS_BASE = [
 'potion'   => ['nom'=>'Potion de soin','ic'=>'🧪','r'=>'common','prix'=>40,'desc'=>'Soigne 40 % de tes PV sans faire de reps'],
 'cle'      => ['nom'=>'Clé de Donjon','ic'=>'🔑','r'=>'common','prix'=>50,'desc'=>'Ouvre une porte','cle'=>1],
 'cles3'    => ['nom'=>'Trousseau (3 clés)','ic'=>'🗝️','r'=>'rare','prix'=>130,'desc'=>'3 clés de donjon','cle'=>3],
 'epee'     => ['nom'=>'Épée du Chasseur','ic'=>'🗡️','r'=>'rare','prix'=>120,'slot'=>'arme','desc'=>'−20 % de pompes','red'=>['pompes'=>.20]],
 'dague'    => ['nom'=>'Dague de Kasaka','ic'=>'🔪','r'=>'legend','prix'=>500,'slot'=>'arme','desc'=>'−50 % de pompes (le maximum)','red'=>['pompes'=>.50]],
 'armure'   => ['nom'=>'Armure d’Ombre','ic'=>'🛡️','r'=>'rare','prix'=>120,'slot'=>'armure','desc'=>'−30 % de temps de gainage','red'=>['gainage'=>.30]],
 'cotte'    => ['nom'=>'Cotte du Sentinelle','ic'=>'🥼','r'=>'epic','prix'=>300,'slot'=>'armure','desc'=>'−15 % de dégâts reçus','res'=>.15],
 'bottes'   => ['nom'=>'Bottes du Vent','ic'=>'👢','r'=>'epic','prix'=>220,'slot'=>'bottes','desc'=>'−30 % de squats','red'=>['squats'=>.30]],
 'gants'    => ['nom'=>'Gants de Cuir','ic'=>'🧤','r'=>'rare','prix'=>130,'slot'=>'accessoire','desc'=>'−15 % de pompes','red'=>['pompes'=>.15]],
 'amulette' => ['nom'=>'Amulette 2e chance','ic'=>'📿','r'=>'epic','prix'=>260,'slot'=>'accessoire','desc'=>'Te relève une fois par combat à 30 % PV','second'=>true],
 'ceinture' => ['nom'=>'Ceinture du Monarque','ic'=>'🥋','r'=>'legend','prix'=>600,'slot'=>'accessoire','desc'=>'−20 % de reps partout','red'=>['pompes'=>.20,'gainage'=>.20,'squats'=>.20]],
 'talisman' => ['nom'=>'Talisman du Savoir','ic'=>'🔮','r'=>'rare','prix'=>150,'slot'=>'accessoire','desc'=>'+10 % d’XP','xp'=>.10],
 'bourse'   => ['nom'=>'Bourse sans fond','ic'=>'💰','r'=>'rare','prix'=>150,'slot'=>'accessoire','desc'=>'+15 % d’Or','or'=>.15],
 'relique'  => ['nom'=>'Relique du Monarque','ic'=>'👑','r'=>'legend','prix'=>900,'slot'=>'relique','desc'=>'−30 % de reps partout (marchand uniquement)','red'=>['pompes'=>.30,'gainage'=>.30,'squats'=>.30],'marchand'=>true],
];
define('ITEMS', ITEMS_BASE + itemsRaid());
const PLANCHER = .5;   // réduction de reps : maximum 50 % au total

function inventaire(PDO $pdo, int $pid): array {
    $s = $pdo->prepare("SELECT item, qty FROM inventory WHERE player_id=? AND qty>0");
    $s->execute([$pid]);
    return $s->fetchAll(PDO::FETCH_KEY_PAIR);
}
function donner(PDO $pdo, int $pid, string $id, int $n = 1): void {
    $pdo->prepare("INSERT INTO inventory(player_id,item,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=qty+?")->execute([$pid, $id, $n, $n]);
}
function gain(PDO $pdo, int $pid, string $it): void {
    if (isset(ITEMS[$it]['cle'])) $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys+? WHERE id=?")->execute([ITEMS[$it]['cle'], $pid]);
    else donner($pdo, $pid, $it);
}
function equipes(PDO $pdo, int $pid): array {
    $inv = inventaire($pdo, $pid);
    $s = $pdo->prepare("SELECT slot, item FROM equipped WHERE player_id=?");
    $s->execute([$pid]);
    $db = $s->fetchAll(PDO::FETCH_KEY_PAIR);
    $eq = [];
    foreach (SLOTS as $sl => $_) {
        if (array_key_exists($sl, $db)) {
            if ($db[$sl] !== '' && isset($inv[$db[$sl]]) && isset(ITEMS[$db[$sl]])) $eq[$sl] = $db[$sl];
            continue;
        }
        $best = null;
        foreach ($inv as $it => $q) {
            if (!isset(ITEMS[$it]) || (ITEMS[$it]['slot'] ?? '') !== $sl) continue;
            if (!$best || ITEMS[$it]['prix'] > ITEMS[$best]['prix']) $best = $it;
        }
        if ($best) {
            $eq[$sl] = $best;
            $pdo->prepare("REPLACE INTO equipped(player_id,slot,item) VALUES(?,?,?)")->execute([$pid, $sl, $best]);
        }
    }
    // ombre active (effet ciblé)
    $a = $pdo->prepare("SELECT s.boss_id, s.grade FROM players p JOIN shadows s ON s.player_id=p.id AND s.boss_id=p.ombre_active WHERE p.id=?");
    $a->execute([$pid]);
    if ($o = $a->fetch()) $eq['ombre'] = 'ombre:' . $o['boss_id'] . ':' . (int)$o['grade'];
    return $eq;
}
function bonus(array $eq): array {
    $r = ['pompes'=>0, 'gainage'=>0, 'squats'=>0, 'xp'=>0, 'or'=>0, 'res'=>0, 'dmg'=>0, 'second'=>false];
    foreach ($eq as $id) {
        if (strpos($id, 'ombre:') === 0) {
            [, $sid, $g] = explode(':', $id, 3); $g = (int)$g;
            $t = ['attaque', 'garde', 'mixte'][(crc32($sid) & 0x7fffffff) % 3];
            if ($t === 'attaque')   $r['dmg'] += .06 + .03 * $g;
            elseif ($t === 'garde') $r['res'] += .04 + .02 * $g;
            else { $r['xp'] += .03 + .015 * $g; $r['or'] += .03 + .015 * $g; }
            continue;
        }
        $d = ITEMS[$id];
        foreach (($d['red'] ?? []) as $e => $v) $r[$e] += $v;
        foreach (['xp', 'or', 'res'] as $k) $r[$k] += $d[$k] ?? 0;
        if (!empty($d['second'])) $r['second'] = true;
    }
    foreach (['pompes', 'gainage', 'squats'] as $e) $r[$e] = min(PLANCHER, $r[$e]);
    $r['xp'] = min(.20, $r['xp']); $r['or'] = min(.25, $r['or']); $r['res'] = min(.30, $r['res']); $r['dmg'] = min(.30, $r['dmg']);
    return $r;
}

function stockDuJour(): array {
    $j = date('Y-m-d');
    $pool = ['gants','epee','armure','bottes','amulette','dague','ceinture','cotte','talisman','bourse'];
    usort($pool, fn($a, $b) => crc32($a . $j) <=> crc32($b . $j));
    $q = ['common'=>5, 'rare'=>2, 'epic'=>1, 'legend'=>1];
    $out = [];
    foreach (array_merge(['cle', 'potion', 'cles3'], array_slice($pool, 0, 5)) as $id)
        $out[$id] = $id === 'cle' ? 10 : $q[ITEMS[$id]['r']];
    return $out;
}
function fenetre(string $cle, int $dureeMin): array {
    $debut = strtotime('today') + ((crc32($cle . date('Y-m-d')) & 0x7fffffff) % 1380) * 60;
    $fin = $debut + $dureeMin * 60; $n = time();
    return ['actif' => $n >= $debut && $n < $fin, 'debut' => $debut, 'fin' => $fin, 'now' => $n];
}