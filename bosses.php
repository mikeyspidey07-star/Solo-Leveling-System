<?php
require_once __DIR__ . '/paliers.php';

const BOSS_PAR_PALIER = [
 1 => ['slime'=>'Slime Gluant','rat'=>'Rat des Égouts','chauve'=>'Chauve-souris des Caves','gobelin_eclaireur'=>'Gobelin Éclaireur','loup'=>'Loup Affamé','champignon'=>'Champignon Toxique','corbeau'=>'Corbeau Maudit','squelette_rouille'=>'Squelette Rouillé'],
 2 => ['kobold'=>'Kobold Mineur','sanglier'=>'Sanglier Enragé','goule'=>'Goule des Marais','araignee'=>"L'Araignée des Cavernes",'bandit'=>'Bandit des Ruines','statue'=>'Statue Animée','feufollet'=>'Feu Follet','zombie'=>'Zombie Putride'],
 3 => ['squelette'=>'Squelette Guerrier','orc'=>'Orc Maraudeur','harpie'=>'Harpie Hurlante','lezard'=>'Homme-Lézard','ogre'=>'Ogre des Collines','necro_novice'=>'Nécromant Novice','loupgarou'=>'Loup-Garou','chaman_gobelin'=>'Chaman Gobelin'],
 4 => ['minotaure'=>'Minotaure Égaré','basilic'=>'Basilic Pétrifiant','chevalier_dechu'=>'Chevalier Déchu','sorciere'=>'Sorcière des Brumes','golem_fer'=>'Golem de Fer','wyverne'=>'Wyverne Juvénile','gargouille'=>'Gargouille Ailée','champion_gobelin'=>'Champion Gobelin'],
 5 => ['repaire'=>'Repaire des Gobelins','golem'=>'Golem de Pierre','troll'=>'Troll des Cavernes','hydre'=>'Hydre à Trois Têtes','vampire'=>'Vampire Mineur','seigneur_orc'=>'Seigneur Orc','elem_feu'=>'Élémentaire de Feu','assassin'=>'Assassin des Ombres'],
 6 => ['elem_glace'=>'Élémentaire de Glace','cyclope'=>'Cyclope Borgne','liche_mineure'=>'Liche Mineure','golem_cristal'=>'Golem de Cristal','reine_arachnide'=>'Reine Arachnide','gardien_tombe'=>'Gardien de Tombe','serpent_geant'=>'Serpent Géant','spectre'=>'Spectre Hurlant'],
 7 => ['manticore'=>'Manticore','chevalier_spectral'=>'Chevalier Spectral','capitaine_morts'=>'Capitaine des Pirates Morts','geant_givre'=>'Géant de Givre','banshee'=>'Banshee','roi_minotaure'=>'Roi Minotaure','gorgone'=>'Gorgone','mage_sang'=>'Mage de Sang'],
 8 => ['cartenard'=>'Temple de Cartenard','chevalier_maudit'=>'Chevalier Maudit','demon_mineur'=>'Démon Mineur','archimage'=>'Archimage Corrompu','colosse_basalte'=>'Colosse de Basalte','dragon_marais'=>'Dragon des Marais','succube'=>'Succube Royale','golem_runes'=>'Golem de Runes'],
 9 => ['geant_tempete'=>'Géant des Tempêtes','seigneur_vampire'=>'Seigneur Vampire','titan_pierre'=>'Titan de Pierre','kraken'=>'Kraken des Abysses','behemoth'=>'Behemoth','chimere'=>'Chimère Ardente','assassin_royal'=>'Assassin Royal','ent_ancien'=>'Ent Ancien'],
10 => ['phenix_noir'=>'Phénix Noir','roi_liche'=>'Roi Liche','golem_obsidienne'=>"Golem d'Obsidienne",'faucheur'=>"Faucheur d'Âmes",'titan_glace'=>'Titan de Glace','seigneur_demon'=>'Seigneur Démon','hydre_abysses'=>'Hydre des Abysses','garde_maudit'=>'Garde Royal Maudit'],
11 => ['cerbere'=>'Le Cerbère des Profondeurs','mage_noir'=>'Mage Noir','archidemon'=>'Archidémon','dragon_foudre'=>'Dragon de Foudre','reine_succubes'=>'Reine des Succubes','chevalier_abime'=>"Chevalier de l'Abîme",'seigneur_guerre'=>'Seigneur de Guerre Orc','tisseur_ombres'=>"Tisseur d'Ombres"],
12 => ['leviathan'=>'Léviathan','hydre_primordiale'=>'Hydre Primordiale','titan_feu'=>'Titan de Feu','dragon_gel'=>'Dragon de Glace','archange_dechu'=>'Archange Déchu','roi_demons'=>'Roi des Démons','avatar_chaos'=>'Avatar du Chaos','colosse_astral'=>'Colosse Astral'],
13 => ['ours'=>'Tank Seigneur des Ours','dragon_ancien'=>'Dragon Ancien','beru'=>'Beru','igris'=>'Igris','monarque_dechu'=>'Monarque Déchu','dragon_cosmique'=>'Dragon Cosmique','empereur_ombres'=>"Empereur des Ombres",'seigneur_abysses'=>'Seigneur des Abysses'],
];
const ARCHETYPES = [[1, 1], [1.25, .9], [.8, 1.35], [1.1, .8], [1, 1.1], [1.2, 1], [.9, 1.2], [1.15, 1.15]];   // [force, pv]
const DIFF_PALIER = ['Très facile','Facile','Facile','Moyenne','Moyenne','Pénible','Pénible','Difficile','Difficile','Très difficile','Dangereuse','Mortelle','Cauchemar'];

function construireBosses(): array {
    $out = [];
    foreach (BOSS_PAR_PALIER as $t => $liste) {
        [$a, $b, $rang] = PALIERS[$t];
        $lv = $t === 13 ? 52 : ($a + $b) / 2;
        $s = 10 + 2.4 * $lv;                       // stats attendues d'un joueur à ce palier
        $pvJ = 5 * $s + 10 * $lv;                  // ses PV
        $dmg = 2.4 * $s + 3 * $lv;                 // ses dégâts par attaque
        $ease = min(1, .45 + .14 * ($t - 1));      // paliers de départ adoucis
        $i = 0;
        foreach ($liste as $id => $nom) {
            [$fm, $pm] = ARCHETYPES[$i++ % 8];
            $out[$id] = ['id' => $id, 'nom' => $nom, 'rang' => $rang, 'palier' => $t, 'niveauRequis' => $a,
                'force'   => (int)max(3, round(.17 * $pvJ * $fm * $ease)),
                'agilite' => (int)round($s * .9 * $fm),
                'pv'      => (int)max(30, round($dmg * 4.5 * $pm * $ease)),
                'diff'    => DIFF_PALIER[$t - 1], 'image' => $id . '.jpg'];
        }
    }
    return $out;
}
function tousBosses(): array { static $b = null; return $b ??= construireBosses(); }