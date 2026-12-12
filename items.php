<?php
const ITEMS = [
 'potion'   => ['nom'=>'Potion de soin','ic'=>'🧪','r'=>'common','prix'=>40,'desc'=>'Soigne 40 % de tes PV sans faire de reps (consommable)','conso'=>true],
 'cle'      => ['nom'=>'Clé de Donjon','ic'=>'🔑','r'=>'common','prix'=>50,'desc'=>'Ouvre une porte','cle'=>1],
 'cles3'    => ['nom'=>'Trousseau (3 clés)','ic'=>'🗝️','r'=>'rare','prix'=>130,'desc'=>'3 clés de donjon','cle'=>3],
 'gants'    => ['nom'=>'Gants de Cuir','ic'=>'🧤','r'=>'rare','prix'=>130,'desc'=>'−15 % de pompes','red'=>['pompes'=>.15]],
 'epee'     => ['nom'=>'Épée du Chasseur','ic'=>'🗡️','r'=>'rare','prix'=>120,'desc'=>'−20 % de pompes','red'=>['pompes'=>.20]],
 'armure'   => ['nom'=>'Armure d’Ombre','ic'=>'🛡️','r'=>'rare','prix'=>120,'desc'=>'−30 % de temps de gainage','red'=>['gainage'=>.30]],
 'bottes'   => ['nom'=>'Bottes du Vent','ic'=>'👢','r'=>'epic','prix'=>220,'desc'=>'−30 % de squats','red'=>['squats'=>.30]],
 'amulette' => ['nom'=>'Amulette 2e chance','ic'=>'📿','r'=>'epic','prix'=>260,'desc'=>'Te relève une fois par combat à 30 % PV','second'=>true],
 'dague'    => ['nom'=>'Dague de Kasaka','ic'=>'🔪','r'=>'legend','prix'=>500,'desc'=>'−50 % de pompes (le maximum)','red'=>['pompes'=>.50]],
 'ceinture' => ['nom'=>'Ceinture du Monarque','ic'=>'🥋','r'=>'legend','prix'=>600,'desc'=>'−20 % de reps partout','red'=>['pompes'=>.20,'gainage'=>.20,'squats'=>.20]],
 'relique'  => ['nom'=>'Relique du Monarque','ic'=>'👑','r'=>'legend','prix'=>900,'desc'=>'−30 % de reps partout (marchand uniquement)','red'=>['pompes'=>.30,'gainage'=>.30,'squats'=>.30],'marchand'=>true],
];
const PLANCHER = .5;   // une réduction totale ne dépasse jamais 50 %

function inventaire(PDO $pdo, int $pid): array {
    $s = $pdo->prepare("SELECT item, qty FROM inventory WHERE player_id=? AND qty>0");
    $s->execute([$pid]);
    return $s->fetchAll(PDO::FETCH_KEY_PAIR);
}
function reductions(array $inv): array {
    $r = ['pompes'=>0, 'gainage'=>0, 'squats'=>0];
    foreach ($inv as $id => $q) foreach ((ITEMS[$id]['red'] ?? []) as $e => $v) $r[$e] += $v;
    foreach ($r as $e => $v) $r[$e] = min(PLANCHER, $v);
    return $r;
}
function donner(PDO $pdo, int $pid, string $id, int $n = 1): void {
    $pdo->prepare("INSERT INTO inventory(player_id,item,qty) VALUES(?,?,?) ON DUPLICATE KEY UPDATE qty=qty+?")
        ->execute([$pid, $id, $n, $n]);
}
function gain(PDO $pdo, int $pid, string $it): void {
    if (isset(ITEMS[$it]['cle'])) $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys+? WHERE id=?")->execute([ITEMS[$it]['cle'], $pid]);
    else donner($pdo, $pid, $it);
}
// Stock du jour : identique pour tous les joueurs, change chaque jour
function stockDuJour(): array {
    $j = date('Y-m-d');
    $pool = ['gants','epee','armure','bottes','amulette','dague','ceinture'];
    usort($pool, fn($a, $b) => crc32($a.$j) <=> crc32($b.$j));
    $q = ['common'=>5, 'rare'=>2, 'epic'=>1, 'legend'=>1];
    $out = [];
    foreach (array_merge(['cle','potion','cles3'], array_slice($pool, 0, 4)) as $id)
        $out[$id] = $id === 'cle' ? 10 : $q[ITEMS[$id]['r']];
    return $out;
}
// Fenêtre horaire aléatoire du jour (marchand mystérieux, offre éclair)
function fenetre(string $cle, int $dureeMin): array {
    $debut = strtotime('today') + ((crc32($cle.date('Y-m-d')) & 0x7fffffff) % 1380) * 60;
    $fin = $debut + $dureeMin * 60; $n = time();
    return ['actif' => $n >= $debut && $n < $fin, 'debut' => $debut, 'fin' => $fin, 'now' => $n];
}