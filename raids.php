<?php
require_once __DIR__ . '/paliers.php';
require_once __DIR__ . '/bosses.php';

const TYPES_RAID = ['chaine' => 'Enchaînement', 'meca' => 'Boss à mécanique', 'survie' => 'Survie'];
const NOTES_MOD = [
    ''         => 'Étages enchaînés : tes PV ne se régénèrent pas entre les étages.',
    'cyclique' => 'Coup mortel tous les 3 tours : invoque une ombre-bouclier ou soigne-toi avant !',
    'regen'    => 'Le boss se régénère de 5 % par tour : attaque vite !',
    'bouclier' => 'Bouclier aux tours impairs : tes attaques font 60 % de dégâts en moins.',
    'poison'   => 'Poison : −3 % de PV par tour, et le temps est limité.',
];

// id => [palier, type, nom, mécanique, icône, nom de l'objet signature]
const RAIDS_PERSO = [
 'p1a' => [1,'chaine','Cave aux Rats','','🐀','Croc du Rat Roi'],
 'p1b' => [1,'meca','Le Roi Slime','regen','🟢','Noyau du Roi Slime'],
 'p1c' => [1,'survie','Nuit des Loups','poison','🐺','Pelage du Loup Alpha'],
 'p2a' => [2,'chaine','La Mine Abandonnée','','⛏️','Pioche Maudite'],
 'p2b' => [2,'meca','La Goule des Marais','cyclique','🧟','Cœur de la Goule'],
 'p2c' => [2,'survie','Siège du Fortin Gobelin','poison','🏚️','Étendard Gobelin'],
 'p3a' => [3,'chaine','Crypte des Squelettes','','💀','Épée de la Crypte'],
 'p3b' => [3,'meca','Le Cirque de l’Ogre','bouclier','🎪','Masse de l’Ogre'],
 'p3c' => [3,'survie','Forêt Hantée','poison','🌲','Lanterne Spectrale'],
 'p4a' => [4,'chaine','Labyrinthe du Minotaure','','🐂','Hache du Minotaure'],
 'p4b' => [4,'meca','Le Basilic de Pierre','cyclique','🐍','Œil du Basilic'],
 'p4c' => [4,'survie','Assaut des Harpies','poison','🦅','Plume de Harpie Reine'],
 'p5a' => [5,'chaine','Forteresse Gobelin','','🏰','Sceptre du Roi Gobelin'],
 'p5b' => [5,'meca','L’Hydre du Lac Noir','regen','🐉','Écaille d’Hydre'],
 'p5c' => [5,'survie','Catacombes Sanglantes','poison','🩸','Fiole de Sang Ancien'],
 'p6a' => [6,'chaine','Mines de Cristal','','💎','Pic de Cristal'],
 'p6b' => [6,'meca','Le Cyclope Aveugle','bouclier','👁️','Œil du Cyclope'],
 'p6c' => [6,'survie','Tempête Élémentaire','poison','🌪️','Cœur de Tempête'],
 'p7a' => [7,'chaine','Tour du Nécromancien','','🗼','Bâton du Nécromancien'],
 'p7b' => [7,'meca','La Manticore Dorée','cyclique','🦁','Dard de la Manticore'],
 'p7c' => [7,'survie','Marée des Morts','poison','🌊','Trident de la Marée'],
 'p8a' => [8,'chaine','Temple de Cartenard','','🏛️','Sceau de Cartenard'],
 'p8b' => [8,'meca','Le Chevalier Maudit','cyclique','⚔️','Lame du Chevalier Maudit'],
 'p8c' => [8,'survie','Fosse aux Démons','poison','🔥','Cendres du Démon'],
 'p9a' => [9,'chaine','Citadelle des Géants','','🗿','Gantelet du Géant'],
 'p9b' => [9,'meca','Le Kraken des Abysses','regen','🐙','Tentacule du Kraken'],
 'p9c' => [9,'survie','Nuit des Vampires','poison','🦇','Croc du Vampire'],
 'p10a' => [10,'chaine','Volcan du Phénix Noir','','🌋','Plume du Phénix Noir'],
 'p10b' => [10,'meca','Le Roi Liche','bouclier','👑','Phylactère du Roi Liche'],
 'p10c' => [10,'survie','Siège du Titan de Glace','poison','❄️','Éclat du Titan de Glace'],
 'p11a' => [11,'chaine','Gouffre du Cerbère','','⛓️','Collier du Cerbère'],
 'p11b' => [11,'meca','Le Mage Noir','cyclique','📕','Grimoire du Mage Noir'],
 'p11c' => [11,'survie','Orage du Dragon de Foudre','poison','⚡','Foudre en Bouteille'],
 'p12a' => [12,'chaine','Palais de l’Abîme','','🌑','Sceau de l’Abîme'],
 'p12b' => [12,'meca','Le Léviathan','regen','🌊','Écaille du Léviathan'],
 'p12c' => [12,'survie','Guerre des Orcs','poison','🚩','Étendard de Guerre Orc'],
 'p13a' => [13,'chaine','Trône d’Igris','','🗡️','Épée d’Igris'],
 'p13b' => [13,'meca','Beru, Roi des Fourmis','bouclier','🦷','Mandibule de Beru'],
 'p13c' => [13,'survie','Le Dragon Ancien','poison','🐲','Cœur du Dragon Ancien'],
];
// id => [palier, nom du raid, nom du boss, mécanique, icône, objet, emplacement, effets]
const RAIDS_GUILDE = [
 'g5'  => [5,'Trône du Roi Troll','Le Roi Troll','cyclique','👑','Couronne du Roi Troll','relique',['red'=>['pompes'=>.15,'gainage'=>.15,'squats'=>.15]]],
 'g6'  => [6,'La Reine Arachnide','La Reine Arachnide','cyclique','🕷️','Dard de la Reine','accessoire',['xp'=>.12,'or'=>.10]],
 'g7'  => [7,'Le Galion Fantôme','Capitaine du Galion Fantôme','cyclique','🧭','Boussole du Galion','accessoire',['res'=>.12,'xp'=>.08]],
 'g8'  => [8,'Le Dragon des Marais','Dragon des Marais','cyclique','🐲','Écaille des Marais','armure',['res'=>.15,'red'=>['gainage'=>.20]]],
 'g9'  => [9,'Le Behemoth','Le Behemoth','cyclique','🦣','Corne du Behemoth','arme',['red'=>['pompes'=>.35]]],
 'g10' => [10,'Le Faucheur d’Âmes','Le Faucheur d’Âmes','cyclique','☠️','Faux du Faucheur','accessoire',['xp'=>.15,'or'=>.12]],
 'g11' => [11,'L’Archidémon','L’Archidémon','cyclique','😈','Couronne de l’Archidémon','relique',['red'=>['pompes'=>.20,'gainage'=>.20,'squats'=>.20],'res'=>.08]],
 'g12' => [12,'L’Hydre Primordiale','L’Hydre Primordiale','cyclique','🐍','Souffle de l’Hydre Primordiale','bottes',['red'=>['squats'=>.40],'res'=>.10]],
 'g13' => [13,'Le Monarque des Ombres','Le Monarque des Ombres','cyclique','🌌','Diadème du Monarque','relique',['red'=>['pompes'=>.25,'gainage'=>.25,'squats'=>.25],'xp'=>.10,'or'=>.10]],
];

function bossScale(array $b, float $fh, float $ff): array {
    $b['pv'] = max(30, (int)round($b['pv'] * $fh));
    $b['force'] = max(3, (int)round($b['force'] * $ff));
    return $b;
}
function bossesPalier(int $t, string $graine): array {
    $l = array_values(array_filter(tousBosses(), fn($b) => $b['palier'] === $t));
    usort($l, fn($a, $b) => crc32($graine . $a['id']) <=> crc32($graine . $b['id']));
    return $l;
}
function nbEtages(string $rid): int {
    [$t, $type] = RAIDS_PERSO[$rid];
    return $type === 'meca' ? 1 : ($type === 'survie' ? ($t <= 2 ? 4 : 5) : ($t <= 2 ? 3 : ($t <= 5 ? 4 : 5)));
}
function stagesRaid(string $rid): array {
    [$t, $type, $nom] = RAIDS_PERSO[$rid];
    $l = bossesPalier($t, $rid);
    $n = nbEtages($rid);
    $out = [];
    for ($i = 0; $i < $n - 1; $i++) $out[] = bossScale($l[$i], $type === 'survie' ? .55 : .9, $type === 'survie' ? .85 : 1.0);
    $f = bossScale($l[$n - 1] ?? $l[0], $type === 'meca' ? 2.2 : ($type === 'survie' ? 1.0 : 1.6), $type === 'meca' ? 1.25 : 1.2);
    $f['nom'] = $type === 'meca' ? $nom : 'Gardien : ' . $nom;
    $f['id'] = 'raid_' . $rid;
    $out[] = $f;
    return $out;
}
function bossGuilde(string $rid): array {
    [$t, , $bnom] = RAIDS_GUILDE[$rid];
    $b = bossScale(bossesPalier($t, $rid)[0], 1.0, 1.3);
    $b['nom'] = $bnom; $b['id'] = 'raid_' . $rid;
    return $b;
}
function pvGuilde(string $rid, int $n): int {
    return (int)round(bossesPalier(RAIDS_GUILDE[$rid][0], $rid)[0]['pv'] * (6 + 2 * ($n - 1)));
}

// Objets signature (générés à partir des raids)
function itemsRaid(): array {
    $out = [];
    foreach (RAIDS_PERSO as $rid => [$t, $type, $nom, $mod, $ic, $inom]) {
        $d = ['nom' => $inom, 'ic' => $ic, 'r' => 'epic', 'prix' => 150 + 50 * $t, 'marchand' => true, 'raid' => $rid];
        $p = min(.35, .10 + .03 * $t);
        if ($type === 'chaine')   $d += ['slot' => 'arme', 'red' => ['pompes' => $p], 'desc' => '−' . round($p * 100) . ' % de pompes'];
        elseif ($type === 'meca') { $x = min(.25, .06 + .025 * $t); $d += ['slot' => 'accessoire', 'res' => $x, 'desc' => '−' . round($x * 100) . ' % de dégâts reçus']; }
        else                      $d += ['slot' => 'armure', 'red' => ['gainage' => $p], 'desc' => '−' . round($p * 100) . ' % de temps de gainage'];
        $d['desc'] .= ' · butin du raid « ' . $nom . ' »';
        $out['raid_' . $rid] = $d;
    }
    foreach (RAIDS_GUILDE as $rid => [$t, $nom, , , $ic, $inom, $slot, $eff]) {
        $parts = [];
        if (!empty($eff['red'])) $parts[] = '−' . round(reset($eff['red']) * 100) . ' % de reps';
        if (isset($eff['xp'])) $parts[] = '+' . round($eff['xp'] * 100) . ' % d’XP';
        if (isset($eff['or'])) $parts[] = '+' . round($eff['or'] * 100) . ' % d’Or';
        if (isset($eff['res'])) $parts[] = '−' . round($eff['res'] * 100) . ' % de dégâts reçus';
        $out['raid_' . $rid] = ['nom' => $inom, 'ic' => $ic, 'r' => 'legend', 'prix' => 600 + 100 * $t, 'marchand' => true, 'raid' => $rid,
            'slot' => $slot, 'desc' => implode(' · ', $parts) . ' · butin du raid de guilde « ' . $nom . ' »'] + $eff;
    }
    return $out;
}