<?php
require_once __DIR__ . '/telegram.php';

function notifier(PDO $pdo, int $playerId, string $texte, array $boutons = []): void {
    $s = $pdo->prepare("SELECT telegram_chat_id FROM players WHERE id=?");
    $s->execute([$playerId]);
    $chat = $s->fetchColumn();
    if (!$chat) return;
    $p = ['chat_id' => $chat, 'text' => $texte];
    if ($boutons) $p['reply_markup'] = json_encode(['inline_keyboard' => $boutons]);
    tg('sendMessage', $p);
}