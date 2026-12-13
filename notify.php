<?php
// Notifications dans le site (remplace Telegram)
function lienPour(string $t): string {
    if (stripos($t, 'classement') !== false) return 'classement.html';
    if (stripos($t, 'guilde') !== false || stripos($t, 'titre') !== false || stripos($t, 'chef') !== false) return 'guilde.html';
    if (stripos($t, 'défi') !== false || stripos($t, 'duel') !== false) return 'defis.html';
    if (stripos($t, 'message') !== false) return 'messages.html';
    return '';
}

function notifier(PDO $pdo, int $playerId, string $texte, array $boutons = []): void {
    $pdo->prepare("INSERT INTO notifications(player_id, texte, lien) VALUES(?,?,?)")
        ->execute([$playerId, mb_substr($texte, 0, 500), lienPour($texte)]);
    // on ne garde que les 40 dernières
    $pdo->prepare("DELETE FROM notifications WHERE player_id=? AND id < (SELECT m FROM (SELECT MIN(id) AS m FROM (SELECT id FROM notifications WHERE player_id=? ORDER BY id DESC LIMIT 40) x) y)")
        ->execute([$playerId, $playerId]);
}