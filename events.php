<?php
const POINTS = ['quete' => 100, 'quete_bonus' => 200, 'duel_gagne' => 60, 'duel_perdu' => 20, 'duel_nul' => 40,
                'boss' => 80, 'raid_perso' => 150, 'raid_guilde' => 250, 'arene_1' => 80, 'arene' => 30, 'prime' => 120];

function ajouterEvenement(PDO $pdo, int $playerId, string $type): void {
    if (!isset(POINTS[$type])) return;
    $pdo->prepare("INSERT INTO events(player_id, type, points) VALUES(?,?,?)")
        ->execute([$playerId, $type, POINTS[$type]]);
}