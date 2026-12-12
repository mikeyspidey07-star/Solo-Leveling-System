<?php
require 'config.php';
require 'cycle.php';
require 'defis_lib.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

const G_NIVEAU = 10, G_PRIX = 500, G_MAX = 15, G_COOLDOWN_H = 48;
const EMBLEMES = ['⚔️', '🐺', '🐉', '🦅', '💀', '🔥', '⚡', '🌑', '👑', '🛡️'];

function rep(array $a, int $c = 200) { http_response_code($c); echo json_encode($a, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE); exit; }
function non(string $m) { rep(['ok' => false, 'msg' => $m]); }

function maGuilde(PDO $pdo, int $me): ?array {
    $s = $pdo->prepare("SELECT g.id, g.name, g.emblem, g.motto, g.leader_id, m.role, m.titre_cd
                        FROM guild_members m JOIN guilds g ON g.id=m.guild_id WHERE m.player_id=?");
    $s->execute([$me]);
    return $s->fetch() ?: null;
}
function nbMembres(PDO $pdo, int $g): int {
    $s = $pdo->prepare("SELECT COUNT(*) FROM guild_members WHERE guild_id=?");
    $s->execute([$g]);
    return (int)$s->fetchColumn();
}
function chefSuivant(PDO $pdo, int $g, int $ancien): ?int {
    $s = $pdo->prepare("SELECT player_id FROM guild_members WHERE guild_id=? AND player_id<>? ORDER BY FIELD(role,'bras','membre'), joined_at LIMIT 1");
    $s->execute([$g, $ancien]);
    $x = $s->fetchColumn();
    return $x === false ? null : (int)$x;
}
function annulerTitres(PDO $pdo, int $g, int $pid): void {
    $pdo->prepare("UPDATE guild_titles SET resolved=1 WHERE guild_id=? AND resolved=0 AND (leader_id=? OR challenger_id=?)")->execute([$g, $pid, $pid]);
}
function resoudreTitres(PDO $pdo): void {
    evaluerDefisEnRetard($pdo);
    $rows = $pdo->query("SELECT t.id, t.guild_id, t.challenger_id, t.leader_id, c.status, c.winner_id
                         FROM guild_titles t JOIN challenges c ON c.id=t.challenge_id
                         WHERE t.resolved=0 AND c.status IN ('finished','declined','expired')")->fetchAll();
    foreach ($rows as $r) {
        $u = $pdo->prepare("UPDATE guild_titles SET resolved=1 WHERE id=? AND resolved=0");
        $u->execute([$r['id']]);
        if (!$u->rowCount() || $r['status'] !== 'finished') continue;
        $g = (int)$r['guild_id']; $c = (int)$r['challenger_id']; $l = (int)$r['leader_id'];
        if ((int)$r['winner_id'] === $c) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM guild_members WHERE guild_id=? AND player_id=? AND role=?");
            $q->execute([$g, $l, 'chef']);       $chefOk = (bool)$q->fetchColumn();
            $q->execute([$g, $c, 'membre']);     $c1 = (bool)$q->fetchColumn();
            $q->execute([$g, $c, 'bras']);       $c2 = (bool)$q->fetchColumn();
            if ($chefOk && ($c1 || $c2)) {
                $pdo->prepare("UPDATE guild_members SET role='bras' WHERE player_id=?")->execute([$l]);
                $pdo->prepare("UPDATE guild_members SET role='chef', titre_cd=NULL WHERE player_id=?")->execute([$c]);
                $pdo->prepare("UPDATE guilds SET leader_id=? WHERE id=?")->execute([$c, $g]);
                notifier($pdo, $c, "👑 [SYSTÈME] Tu as vaincu le chef : tu deviens le nouveau chef de ta guilde !");
                notifier($pdo, $l, "💀 [SYSTÈME] Tu as perdu ton titre de chef de guilde.");
            }
        } else {
            $pdo->prepare("UPDATE guild_members SET titre_cd=DATE_ADD(NOW(), INTERVAL " . G_COOLDOWN_H . " HOUR) WHERE player_id=?")->execute([$c]);
            notifier($pdo, $l, "🛡️ [SYSTÈME] Tu as défendu ton titre de chef de guilde !");
            notifier($pdo, $c, "❌ [SYSTÈME] Défi du titre perdu. Nouvel essai possible dans " . G_COOLDOWN_H . " h.");
        }
    }
}

$me = (int)$_SESSION['pid'];
$P = $pdo->prepare("SELECT name, level, gold FROM players WHERE id=?");
$P->execute([$me]);
$joueur = $P->fetch();

// ---------------- Lecture ----------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    resoudreTitres($pdo);
    $g = maGuilde($pdo, $me);
    $c = cycleCourant();
    $liste = array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'emblem' => $x['emblem'], 'motto' => $x['motto'],
                                  'membres' => (int)$x['membres'], 'pts' => (int)$x['pts']], classementGuildes($pdo, $c, 20));
    $out = ['me' => $me, 'niveau' => (int)$joueur['level'], 'gold' => (int)$joueur['gold'], 'min' => G_NIVEAU, 'prix' => G_PRIX,
            'max' => G_MAX, 'emblemes' => EMBLEMES, 'cycle' => ['num' => $c['num']], 'liste' => $liste, 'guilde' => null];
    if ($g) {
        $m = $pdo->prepare("SELECT p.id, p.name, p.level, m.role,
                                   COALESCE((SELECT SUM(e.points) FROM events e WHERE e.player_id=p.id AND e.created_at>=? AND e.created_at<?),0) AS pts
                            FROM guild_members m JOIN players p ON p.id=m.player_id WHERE m.guild_id=?
                            ORDER BY FIELD(m.role,'chef','bras','membre'), pts DESC");
        $m->execute([$c['debut'], $c['fin'], $g['id']]);
        $membres = array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'level' => (int)$x['level'], 'role' => $x['role'], 'pts' => (int)$x['pts']], $m->fetchAll());
        $t = $pdo->prepare("SELECT p.name AS challenger, c.status, c.exercise, c.target
                            FROM guild_titles t JOIN challenges c ON c.id=t.challenge_id JOIN players p ON p.id=t.challenger_id
                            WHERE t.guild_id=? AND t.resolved=0 LIMIT 1");
        $t->execute([$g['id']]);
        $out['guilde'] = ['id' => (int)$g['id'], 'name' => $g['name'], 'emblem' => $g['emblem'], 'motto' => $g['motto'], 'role' => $g['role'],
                          'pts' => array_sum(array_column($membres, 'pts')), 'membres' => $membres, 'titre' => $t->fetch() ?: null,
                          'cd' => ($g['titre_cd'] && strtotime($g['titre_cd']) > time()) ? $g['titre_cd'] : null];
    }
    rep($out);
}

// ---------------- Actions ----------------
$g = maGuilde($pdo, $me);
$a = $_POST['action'] ?? '';

switch ($a) {
    case 'create':
        if ($g) non('Tu es déjà dans une guilde.');
        if ($joueur['level'] < G_NIVEAU) non('Il faut le rang C (niveau ' . G_NIVEAU . ').');
        $nom = trim($_POST['nom'] ?? '');
        if (!preg_match('/^[\p{L}\p{N} _-]{3,20}$/u', $nom)) non('Nom invalide : 3 à 20 lettres, chiffres, espaces, - ou _.');
        $emb = in_array($_POST['emblem'] ?? '', EMBLEMES, true) ? $_POST['emblem'] : '⚔️';
        $dev = mb_substr(trim($_POST['motto'] ?? ''), 0, 60);
        $u = $pdo->prepare("UPDATE players SET gold=gold-? WHERE id=? AND gold>=?");
        $u->execute([G_PRIX, $me, G_PRIX]);
        if (!$u->rowCount()) non('Il faut ' . G_PRIX . ' Or pour fonder une guilde.');
        try {
            $pdo->prepare("INSERT INTO guilds(name,emblem,motto,leader_id) VALUES(?,?,?,?)")->execute([$nom, $emb, $dev, $me]);
        } catch (PDOException $e) {
            $pdo->prepare("UPDATE players SET gold=gold+? WHERE id=?")->execute([G_PRIX, $me]);
            non('Ce nom de guilde existe déjà (Or remboursé).');
        }
        $pdo->prepare("INSERT INTO guild_members(player_id,guild_id,role) VALUES(?,?, 'chef')")->execute([$me, (int)$pdo->lastInsertId()]);
        rep(['ok' => true, 'msg' => "Guilde « $nom » fondée !"]);

    case 'join':
        if ($g) non('Tu es déjà dans une guilde.');
        if ($joueur['level'] < G_NIVEAU) non('Il faut le rang C (niveau ' . G_NIVEAU . ').');
        $gid = (int)($_POST['id'] ?? 0);
        $x = $pdo->prepare("SELECT name FROM guilds WHERE id=?");
        $x->execute([$gid]);
        $nom = $x->fetchColumn();
        if (!$nom) non('Guilde introuvable.');
        if (nbMembres($pdo, $gid) >= G_MAX) non('Cette guilde est pleine.');
        $pdo->prepare("INSERT INTO guild_members(player_id,guild_id,role) VALUES(?,?, 'membre')")->execute([$me, $gid]);
        rep(['ok' => true, 'msg' => "Tu as rejoint « $nom »."]);

    case 'leave':
        if (!$g) non("Tu n'as pas de guilde.");
        $gid = (int)$g['id'];
        annulerTitres($pdo, $gid, $me);
        if ($g['role'] === 'chef') {
            $nx = chefSuivant($pdo, $gid, $me);
            if ($nx === null) {
                $pdo->prepare("DELETE FROM guild_members WHERE guild_id=?")->execute([$gid]);
                $pdo->prepare("DELETE FROM guilds WHERE id=?")->execute([$gid]);
                rep(['ok' => true, 'msg' => 'Guilde dissoute.']);
            }
            $pdo->prepare("UPDATE guild_members SET role='chef' WHERE player_id=?")->execute([$nx]);
            $pdo->prepare("UPDATE guilds SET leader_id=? WHERE id=?")->execute([$nx, $gid]);
            notifier($pdo, $nx, "👑 [SYSTÈME] Le chef a quitté la guilde : tu deviens le nouveau chef !");
        }
        $pdo->prepare("DELETE FROM guild_members WHERE player_id=?")->execute([$me]);
        rep(['ok' => true, 'msg' => 'Tu as quitté la guilde.']);

    case 'promote': case 'demote': case 'kick':
        if (!$g || $g['role'] !== 'chef') non('Réservé au chef de guilde.');
        $t = (int)($_POST['id'] ?? 0);
        if ($t === $me) non('Action impossible sur toi-même.');
        $r = $pdo->prepare("SELECT role FROM guild_members WHERE player_id=? AND guild_id=?");
        $r->execute([$t, $g['id']]);
        if (!$r->fetchColumn()) non("Ce chasseur n'est pas dans ta guilde.");
        if ($a === 'promote')     $pdo->prepare("UPDATE guild_members SET role='bras' WHERE player_id=? AND role='membre'")->execute([$t]);
        elseif ($a === 'demote')  $pdo->prepare("UPDATE guild_members SET role='membre' WHERE player_id=? AND role='bras'")->execute([$t]);
        else { annulerTitres($pdo, (int)$g['id'], $t); $pdo->prepare("DELETE FROM guild_members WHERE player_id=?")->execute([$t]); }
        rep(['ok' => true, 'msg' => 'Fait.']);

    case 'challenge':
        if (!$g || $g['role'] === 'chef') non('Réservé aux membres de la guilde (pas au chef).');
        if ($g['titre_cd'] && strtotime($g['titre_cd']) > time()) non('Tu pourras retenter le ' . date('d/m à H:i', strtotime($g['titre_cd'])) . '.');
        $q = $pdo->prepare("SELECT COUNT(*) FROM guild_titles WHERE guild_id=? AND resolved=0");
        $q->execute([$g['id']]);
        if ($q->fetchColumn() > 0) non('Un défi du titre est déjà en cours dans ta guilde.');
        $n = $pdo->prepare("SELECT name FROM players WHERE id=?");
        $n->execute([$g['leader_id']]);
        $r = envoyerDefi($pdo, $me, (string)$n->fetchColumn(), $_POST['exercise'] ?? '', (int)($_POST['target'] ?? 0));
        if (!$r['ok']) rep($r);
        $cid = (int)$pdo->query("SELECT MAX(id) FROM challenges WHERE challenger_id=$me AND opponent_id=" . (int)$g['leader_id'])->fetchColumn();
        $pdo->prepare("INSERT INTO guild_titles(guild_id,challenge_id,challenger_id,leader_id) VALUES(?,?,?,?)")
            ->execute([$g['id'], $cid, $me, $g['leader_id']]);
        rep(['ok' => true, 'msg' => "Défi du titre envoyé. Le chef a 48 h pour répondre. En cas d'égalité, il garde le titre."]);

    default:
        rep(['ok' => false, 'msg' => 'Action inconnue.'], 400);
}