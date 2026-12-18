<?php
require 'config.php';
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
function nonLus(PDO $pdo, int $me, ?array $guilde): array {
    $s = $pdo->prepare("SELECT p.name, COUNT(*) AS n FROM messages m JOIN players p ON p.id=m.from_id
                        WHERE m.kind='prive' AND m.to_id=? AND m.lu=0 GROUP BY p.id, p.name");
    $s->execute([$me]);
    $par = [];
    foreach ($s->fetchAll() as $r) $par[$r['name']] = (int)$r['n'];
    $ng = 0;
    if ($guilde) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE kind='guilde' AND guild_id=? AND from_id<>?
                            AND id > COALESCE((SELECT last_id FROM guild_reads WHERE player_id=?),0)");
        $q->execute([$guilde['id'], $me, $me]);
        $ng = (int)$q->fetchColumn();
    }
    return ['prive' => array_sum($par), 'guilde' => $ng, 'par' => $par];
}

if (($_GET['resume'] ?? '') === '1') rep(['non_lus' => nonLus($pdo, $me, $guilde)]);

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
        $d = (int)$dest['id'];
        if ($d === $me) rep(['ok' => false, 'msg' => 'Tu ne peux pas t’écrire à toi-même.']);
        $pdo->prepare("INSERT INTO messages(kind,from_id,to_id,texte) VALUES('prive',?,?,?)")->execute([$me, $d, $texte]);
        $pdo->prepare("DELETE FROM messages WHERE kind='prive' AND ((from_id=? AND to_id=?) OR (from_id=? AND to_id=?))
                       AND id < (SELECT m FROM (SELECT MIN(id) AS m FROM (SELECT id FROM messages WHERE kind='prive'
                       AND ((from_id=? AND to_id=?) OR (from_id=? AND to_id=?)) ORDER BY id DESC LIMIT 200) x) y)")
            ->execute([$me, $d, $d, $me, $me, $d, $d, $me]);
    }
    rep(['ok' => true]);
}

// ---------------- Lecture ----------------
$mode = $_GET['mode'] ?? 'liste';

if ($mode === 'liste') {
    $nl = nonLus($pdo, $me, $guilde);
    $c = $pdo->prepare("SELECT p.name, m.texte, m.created_at, (m.from_id=?) AS moi,
            (SELECT COUNT(*) FROM messages x WHERE x.kind='prive' AND x.to_id=? AND x.from_id=p.id AND x.lu=0) AS non_lus
        FROM messages m
        JOIN (SELECT IF(from_id=?, to_id, from_id) AS autre, MAX(id) AS dernier
              FROM messages WHERE kind='prive' AND (from_id=? OR to_id=?) GROUP BY autre) t ON t.dernier = m.id
        JOIN players p ON p.id = t.autre
        ORDER BY m.id DESC LIMIT 30");
    $c->execute([$me, $me, $me, $me, $me]);
    $convs = array_map(fn($r) => ['name' => $r['name'], 'texte' => $r['texte'], 'created_at' => $r['created_at'],
                                  'moi' => (bool)$r['moi'], 'non_lus' => (int)$r['non_lus']], $c->fetchAll());
    $gl = null;
    if ($guilde) {
        $d = $pdo->prepare("SELECT p.name, m.texte, m.created_at FROM messages m JOIN players p ON p.id=m.from_id
                            WHERE m.kind='guilde' AND m.guild_id=? ORDER BY m.id DESC LIMIT 1");
        $d->execute([$guilde['id']]);
        $gl = ['nom' => $guilde['emblem'] . ' ' . $guilde['name'], 'dernier' => $d->fetch() ?: null, 'non_lus' => $nl['guilde']];
    }
    $out = ['guilde' => $gl, 'convs' => $convs, 'non_lus' => $nl];
    if (($_GET['all'] ?? '') === '1') {
        $h = $pdo->prepare("SELECT name FROM players WHERE id<>? ORDER BY name LIMIT 500");
        $h->execute([$me]);
        $out['chasseurs'] = array_column($h->fetchAll(), 'name');
    }
    rep($out);
}

if ($mode === 'guilde') {
    if (!$guilde) rep(['guilde' => null, 'messages' => [], 'non_lus' => nonLus($pdo, $me, null)]);
    $s = $pdo->prepare("SELECT p.name, m.texte, m.created_at, (m.from_id=?) AS moi
                        FROM messages m JOIN players p ON p.id=m.from_id
                        WHERE m.kind='guilde' AND m.guild_id=? ORDER BY m.id DESC LIMIT 50");
    $s->execute([$me, $guilde['id']]);
    $msgs = array_reverse($s->fetchAll());
    $last = $pdo->prepare("SELECT COALESCE(MAX(id),0) FROM messages WHERE kind='guilde' AND guild_id=?");
    $last->execute([$guilde['id']]);
    $pdo->prepare("INSERT INTO guild_reads(player_id,last_id) VALUES(?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id))")
        ->execute([$me, (int)$last->fetchColumn()]);          // marqué comme lu
    rep(['guilde' => $guilde['emblem'] . ' ' . $guilde['name'], 'messages' => $msgs, 'non_lus' => nonLus($pdo, $me, $guilde)]);
}

// privé
$dest = joueurParNom($pdo, trim($_GET['avec'] ?? ''));
$messages = [];
if ($dest) {
    $pdo->prepare("UPDATE messages SET lu=1 WHERE kind='prive' AND to_id=? AND from_id=? AND lu=0")->execute([$me, $dest['id']]);   // marqué comme lu
    $s = $pdo->prepare("SELECT p.name, m.texte, m.created_at, (m.from_id=?) AS moi
                        FROM messages m JOIN players p ON p.id=m.from_id
                        WHERE m.kind='prive' AND ((m.from_id=? AND m.to_id=?) OR (m.from_id=? AND m.to_id=?))
                        ORDER BY m.id DESC LIMIT 50");
    $s->execute([$me, $me, $dest['id'], $dest['id'], $me]);
    $messages = array_reverse($s->fetchAll());
}
rep(['avec' => $dest['name'] ?? null, 'messages' => $messages, 'non_lus' => nonLus($pdo, $me, $guilde)]);