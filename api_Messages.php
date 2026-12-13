<?php
require 'config.php';
require 'notify.php';
header('Content-Type: application/json; charset=utf-8');
needLogin();
$me = (int)$_SESSION['pid'];

function rep(array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$g = $pdo->prepare("SELECT g.id, g.name, g.emblem FROM guild_members m JOIN guilds g ON g.id=m.guild_id WHERE m.player_id=?");
$g->execute([$me]);
$guilde = $g->fetch() ?: null;

function joueurParNom(PDO $pdo, string $nom): ?array {
    $s = $pdo->prepare("SELECT id, name FROM players WHERE name=?");
    $s->execute([$nom]);
    return $s->fetch() ?: null;
}

// ---------------- Envoi ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $texte = trim($_POST['texte'] ?? '');
    $len = mb_strlen($texte);
    if ($len < 1 || $len > 300) rep(['ok' => false, 'msg' => 'Message : 1 à 300 caractères.']);
    $q = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE from_id=? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)");
    $q->execute([$me]);
    if ($q->fetchColumn() >= 15) rep(['ok' => false, 'msg' => 'Doucement : 15 messages par minute maximum.']);

    if (($_POST['mode'] ?? '') === 'guilde') {
        if (!$guilde) rep(['ok' => false, 'msg' => "Tu n'as pas de guilde."]);
        $pdo->prepare("INSERT INTO messages(kind,guild_id,from_id,texte) VALUES('guilde',?,?,?)")->execute([$guilde['id'], $me, $texte]);
        $pdo->prepare("DELETE FROM messages WHERE kind='guilde' AND guild_id=? AND id < (SELECT m FROM (SELECT MIN(id) AS m FROM (SELECT id FROM messages WHERE kind='guilde' AND guild_id=? ORDER BY id DESC LIMIT 200) x) y)")
            ->execute([$guilde['id'], $guilde['id']]);
    } else {
        $dest = joueurParNom($pdo, trim($_POST['avec'] ?? ''));
        if (!$dest) rep(['ok' => false, 'msg' => 'Chasseur introuvable.']);
        if ((int)$dest['id'] === $me) rep(['ok' => false, 'msg' => 'Tu ne peux pas t’écrire à toi-même.']);
        $pdo->prepare("INSERT INTO messages(kind,from_id,to_id,texte) VALUES('prive',?,?,?)")->execute([$me, $dest['id'], $texte]);
        $n = $pdo->prepare("SELECT name FROM players WHERE id=?"); $n->execute([$me]);
        $note = '✉️ Nouveau message de ' . $n->fetchColumn();
        $d = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE player_id=? AND lu=0 AND texte=?");
        $d->execute([$dest['id'], $note]);
        if (!$d->fetchColumn()) notifier($pdo, (int)$dest['id'], $note);
    }
    rep(['ok' => true]);
}

// ---------------- Lecture ----------------
$mode = $_GET['mode'] ?? 'guilde';
if ($mode === 'guilde') {
    if (!$guilde) rep(['guilde' => null, 'messages' => []]);
    $s = $pdo->prepare("SELECT p.name, m.texte, m.created_at, (m.from_id=?) AS moi
                        FROM messages m JOIN players p ON p.id=m.from_id
                        WHERE m.kind='guilde' AND m.guild_id=? ORDER BY m.id DESC LIMIT 50");
    $s->execute([$me, $guilde['id']]);
    rep(['guilde' => $guilde['emblem'] . ' ' . $guilde['name'], 'messages' => array_reverse($s->fetchAll())]);
}

$c = $pdo->prepare("SELECT p.name, MAX(m.id) AS dernier FROM messages m
                    JOIN players p ON p.id = IF(m.from_id=?, m.to_id, m.from_id)
                    WHERE m.kind='prive' AND (m.from_id=? OR m.to_id=?) GROUP BY p.id, p.name ORDER BY dernier DESC LIMIT 10");
$c->execute([$me, $me, $me]);
$out = ['convs' => array_column($c->fetchAll(), 'name'), 'avec' => null, 'messages' => []];

$dest = joueurParNom($pdo, trim($_GET['avec'] ?? ''));
if ($dest) {
    $s = $pdo->prepare("SELECT p.name, m.texte, m.created_at, (m.from_id=?) AS moi
                        FROM messages m JOIN players p ON p.id=m.from_id
                        WHERE m.kind='prive' AND ((m.from_id=? AND m.to_id=?) OR (m.from_id=? AND m.to_id=?))
                        ORDER BY m.id DESC LIMIT 50");
    $s->execute([$me, $me, $dest['id'], $dest['id'], $me]);
    $out['avec'] = $dest['name'];
    $out['messages'] = array_reverse($s->fetchAll());
}
rep($out);