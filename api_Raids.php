<?php
require 'combat_lib.php';
header('Content-Type: application/json; charset=utf-8');
set_exception_handler(function ($e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
});
needLogin();

$id = (int)$_SESSION['pid'];
$S = $pdo->prepare(SQL_J); $S->execute([$id]); $p = $S->fetch();
$t = palierDe((int)$p['level']);
$cb = chargerCb($pdo, $id);
$inv = inventaire($pdo, $id);
$maxRaid = max(array_column(RAIDS_PERSO, 0));
$ferme = "Raids fermés : aujourd'hui est un jour d'entraînement. Ils s'ouvrent mardi, vendredi et dimanche.";

function maGuilde(PDO $pdo, int $id): ?array {
    $s = $pdo->prepare("SELECT g.id, g.name, g.emblem, m.role FROM guild_members m JOIN guilds g ON g.id=m.guild_id WHERE m.player_id=?");
    $s->execute([$id]);
    return $s->fetch() ?: null;
}
function raidActif(PDO $pdo, int $gid): ?array {
    $s = $pdo->prepare("SELECT * FROM guild_raids WHERE guild_id=? AND status='actif' ORDER BY id DESC LIMIT 1");
    $s->execute([$gid]);
    return $s->fetch() ?: null;
}
function fiche(string $rid): array {
    $it = ITEMS['raid_' . $rid];
    return ['nom'=>$it['nom'], 'ic'=>$it['ic'], 'desc'=>$it['desc'], 'r'=>$it['r']];
}

// ---------------- Lecture ----------------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    expirerGRaids($pdo);
    $sel = !empty($_GET['palier']) ? max(1, min($t, $maxRaid, (int)$_GET['palier'])) : min($t, $maxRaid);
    $d = $pdo->prepare("SELECT raid_id, wins FROM raid_done WHERE player_id=?"); $d->execute([$id]);
    $faits = $d->fetchAll(PDO::FETCH_KEY_PAIR);

    $raids = [];
    foreach (RAIDS_PERSO as $rid => [$pt, $type, $nom, $mod]) {
        if ($pt !== $sel) continue;
        $raids[] = ['id'=>$rid, 'nom'=>$nom, 'typeNom'=>TYPES_RAID[$type], 'etages'=>nbEtages($rid), 'note'=>NOTES_MOD[$mod],
                    'wins'=>(int)($faits[$rid] ?? 0), 'item'=>fiche($rid) + ['poss'=>isset($inv['raid_' . $rid])]];
    }
    $forge = [];
    foreach (ITEMS as $iid => $it) {
        if (empty($it['raid']) || isset($inv[$iid])) continue;
        $pt = RAIDS_PERSO[$it['raid']][0] ?? RAIDS_GUILDE[$it['raid']][0];
        if ($pt > $t) continue;
        $forge[] = ['id'=>$it['raid'], 'nom'=>$it['nom'], 'ic'=>$it['ic'], 'r'=>$it['r'], 'desc'=>$it['desc'], 'cout'=>$it['r'] === 'legend' ? 100 : 40];
    }

    $g = maGuilde($pdo, $id);
    $gui = ['niveau_ok'=>(int)$p['level'] >= 10, 'guilde'=>$g ? ['name'=>$g['name'], 'emblem'=>$g['emblem'], 'role'=>$g['role']] : null, 'raid'=>null, 'dispo'=>[]];
    if ($g) {
        $gr = raidActif($pdo, (int)$g['id']);
        if ($gr) {
            $def = RAIDS_GUILDE[$gr['raid_id']];
            $m = $pdo->prepare("SELECT p.id, p.name, r.role, r.dmg, r.ko_date FROM guild_raid_members r JOIN players p ON p.id=r.player_id WHERE r.graid_id=? ORDER BY r.dmg DESC");
            $m->execute([$gr['id']]);
            $mem = $m->fetchAll(); $moi = null; $today = date('Y-m-d');
            foreach ($mem as $x) if ((int)$x['id'] === $id) $moi = $x;

            // salle d'attente : rôles pris, membres absents
            $tous = $pdo->prepare("SELECT p.id, p.name FROM guild_members gm JOIN players p ON p.id=gm.player_id WHERE gm.guild_id=? ORDER BY p.name");
            $tous->execute([$g['id']]);
            $dedans = array_map(fn($x) => (int)$x['id'], $mem);
            $absents = array_values(array_map(fn($x) => $x['name'], array_filter($tous->fetchAll(), fn($x) => !in_array((int)$x['id'], $dedans, true))));
            $roles = ['tank' => [], 'assaillant' => [], 'eclaireur' => []];
            foreach ($mem as $x) $roles[$x['role']][] = $x['name'];
            $appelOk = in_array($g['role'], ['chef', 'bras'], true) && count($absents) > 0
                       && (!$gr['dernier_appel'] || strtotime($gr['dernier_appel']) < time() - 6 * 3600);

            $gui['raid'] = ['nom'=>$def[1], 'boss'=>$def[2], 'palier'=>$def[0], 'hp'=>(int)$gr['boss_hp'], 'max'=>(int)$gr['boss_max'],
                'reste'=>strtotime($gr['ends_at']) - time(), 'note'=>NOTES_MOD['cyclique'], 'item'=>fiche($gr['raid_id']),
                'membres'=>array_map(fn($x) => ['name'=>$x['name'], 'role'=>$x['role'], 'dmg'=>(int)$x['dmg'], 'ko'=>$x['ko_date'] === $today], $mem),
                'roles'=>$roles, 'absents'=>$absents, 'peut_appeler'=>$appelOk,
                'moi'=>$moi ? ['role'=>$moi['role'], 'ko'=>$moi['ko_date'] === $today, 'dmg'=>(int)$moi['dmg']] : null, 'peut'=>$t >= $def[0]];
        } elseif (in_array($g['role'], ['chef', 'bras'], true)) {
            foreach (RAIDS_GUILDE as $rid => $def) if ($def[0] <= $t) $gui['dispo'][] = ['id'=>$rid, 'nom'=>$def[1], 'palier'=>$def[0], 'item'=>fiche($rid)];
        }
    }
    rep(['cles'=>(int)$p['dungeon_keys'], 'eclats'=>(int)$pdo->query("SELECT eclats FROM players WHERE id=$id")->fetchColumn(),
         'palier'=>$t, 'palier_max_raid'=>min($t, $maxRaid), 'sel'=>$sel, 'combat'=>(bool)$cb, 'ferme'=>!estJourRepos(),
         'raids'=>$raids, 'forge'=>$forge, 'gui'=>$gui]);
}

// ---------------- Actions ----------------
$a = $_POST['action'] ?? '';

if ($a === 'forge') {
    $rid = $_POST['id'] ?? ''; $it = 'raid_' . $rid;
    if (!isset(ITEMS[$it]['raid'])) non('Objet inconnu.');
    if ((RAIDS_PERSO[$rid][0] ?? RAIDS_GUILDE[$rid][0]) > $t) non('Palier trop élevé.');
    if (isset($inv[$it])) non('Tu possèdes déjà cet objet.');
    $cout = ITEMS[$it]['r'] === 'legend' ? 100 : 40;
    $u = $pdo->prepare("UPDATE players SET eclats=eclats-? WHERE id=? AND eclats>=?"); $u->execute([$cout, $id, $cout]);
    if (!$u->rowCount()) non("Il te faut $cout Éclats.");
    donner($pdo, $id, $it);
    rep(['ok' => true, 'msg' => 'Forgé : ' . ITEMS[$it]['nom'] . ' ' . ITEMS[$it]['ic']]);
}

if (!estJourRepos() && in_array($a, ['enter', 'g_start', 'g_join', 'g_fight'], true)) non($ferme);

switch ($a) {
    case 'enter':
        if ($cb) non('Tu as déjà un combat en cours : reprends-le d’abord.');
        $rid = $_POST['id'] ?? '';
        if (!isset(RAIDS_PERSO[$rid])) non('Raid inconnu.');
        if (RAIDS_PERSO[$rid][0] > $t) non("Ce raid est d'un palier trop élevé pour toi.");
        $u = $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys-2 WHERE id=? AND dungeon_keys>=2"); $u->execute([$id]);
        if (!$u->rowCount()) non('Il faut 2 clés pour un raid.');
        [, $type, $nom, $mod] = RAIDS_PERSO[$rid];
        $st = stagesRaid($rid);
        $extra = ['raid' => ['rid'=>$rid, 'nom'=>$nom, 'stage'=>0, 'stages'=>$st]];
        if ($type === 'survie') $extra['tourMax'] = 6 * count($st) + 6;
        sauverCb($pdo, $id, nouveauCombat($p, $st[0], 'raid', $mod, $extra));
        rep(['ok' => true]);

    case 'g_start':
        $g = maGuilde($pdo, $id);
        if (!$g || !in_array($g['role'], ['chef', 'bras'], true)) non('Réservé au chef et au bras droit.');
        $rid = $_POST['id'] ?? '';
        if (!isset(RAIDS_GUILDE[$rid]) || RAIDS_GUILDE[$rid][0] > $t) non('Raid indisponible pour ton palier.');
        if (raidActif($pdo, (int)$g['id'])) non('Un raid de guilde est déjà en cours.');
        $m = $pdo->prepare("SELECT player_id FROM guild_members WHERE guild_id=?"); $m->execute([$g['id']]);
        $ids = $m->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) < 2) non('Il faut au moins 2 membres dans la guilde.');
        $hp = pvGuilde($rid, count($ids));
        $pdo->prepare("INSERT INTO guild_raids(guild_id,raid_id,boss_hp,boss_max,membres_depart,started_by,ends_at) VALUES(?,?,?,?,?,?, DATE_ADD(NOW(), INTERVAL 5 DAY))")
            ->execute([$g['id'], $rid, $hp, $hp, count($ids), $id]);
        foreach ($ids as $pid)
            notifLien($pdo, (int)$pid, "🟣 Raid de guilde lancé : « " . RAIDS_GUILDE[$rid][1] . " ». Rejoins-le dans Portes & Raids (1 clé). Fin dans 5 jours.", 'portes.html');
        rep(['ok' => true, 'msg' => 'Raid de guilde lancé !']);

    case 'g_join':
        $g = maGuilde($pdo, $id);
        if (!$g) non("Tu n'as pas de guilde.");
        $gr = raidActif($pdo, (int)$g['id']);
        if (!$gr) non('Aucun raid actif.');
        if ($t < RAIDS_GUILDE[$gr['raid_id']][0]) non('Ton palier est trop bas pour ce raid.');
        $x = $pdo->prepare("SELECT COUNT(*) FROM guild_raid_members WHERE graid_id=? AND player_id=?"); $x->execute([$gr['id'], $id]);
        if ($x->fetchColumn()) non('Tu participes déjà.');

        // rôle automatique : un rôle encore libre, le plus adapté à tes stats
        $cnt = ['tank' => 0, 'assaillant' => 0, 'eclaireur' => 0];
        $rr = $pdo->prepare("SELECT role, COUNT(*) FROM guild_raid_members WHERE graid_id=? GROUP BY role"); $rr->execute([$gr['id']]);
        foreach ($rr->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) $cnt[$k] = (int)$v;
        $stat = ['tank' => (int)$p['endurance'], 'assaillant' => (int)$p['str'], 'eclaireur' => (int)$p['agility']];
        $min = min($cnt);
        $cand = array_keys(array_filter($cnt, fn($v) => $v === $min));
        usort($cand, fn($x1, $y1) => $stat[$y1] <=> $stat[$x1]);
        $role = $cand[0];
        if (isset($_POST['role'], $stat[$_POST['role']])) $role = $_POST['role'];

        $u = $pdo->prepare("UPDATE players SET dungeon_keys=dungeon_keys-1 WHERE id=? AND dungeon_keys>0"); $u->execute([$id]);
        if (!$u->rowCount()) non('Il faut 1 clé pour rejoindre.');
        $pdo->prepare("INSERT INTO guild_raid_members(graid_id,player_id,role) VALUES(?,?,?)")->execute([$gr['id'], $id, $role]);
        rep(['ok' => true, 'msg' => "Tu rejoins le raid en tant que $role."]);

    case 'g_role':
        $g = maGuilde($pdo, $id);
        $gr = $g ? raidActif($pdo, (int)$g['id']) : null;
        if (!$gr) non('Aucun raid actif.');
        $role = $_POST['role'] ?? '';
        if (!in_array($role, ['tank', 'assaillant', 'eclaireur'], true)) non('Rôle invalide.');
        $x = $pdo->prepare("SELECT role, dmg FROM guild_raid_members WHERE graid_id=? AND player_id=?"); $x->execute([$gr['id'], $id]);
        $row = $x->fetch();
        if (!$row) non("Rejoins d'abord le raid.");
        if ((int)$row['dmg'] > 0) non('Tu ne peux plus changer de rôle : tu as déjà combattu.');
        if ($row['role'] !== $role)
            $pdo->prepare("UPDATE guild_raid_members SET role=? WHERE graid_id=? AND player_id=?")->execute([$role, $gr['id'], $id]);
        rep(['ok' => true, 'msg' => "Rôle choisi : $role."]);

    case 'g_appel':
        $g = maGuilde($pdo, $id);
        if (!$g || !in_array($g['role'], ['chef', 'bras'], true)) non('Réservé au chef et au bras droit.');
        $gr = raidActif($pdo, (int)$g['id']);
        if (!$gr) non('Aucun raid actif.');
        if ($gr['dernier_appel'] && strtotime($gr['dernier_appel']) >= time() - 6 * 3600) non('Tu as déjà appelé la guilde il y a moins de 6 h.');
        $q = $pdo->prepare("SELECT gm.player_id FROM guild_members gm WHERE gm.guild_id=?
                            AND gm.player_id NOT IN (SELECT player_id FROM guild_raid_members WHERE graid_id=?)");
        $q->execute([$g['id'], $gr['id']]);
        $abs = $q->fetchAll(PDO::FETCH_COLUMN);
        if (!$abs) non('Tout le monde a déjà rejoint.');
        $reste = max(0, strtotime($gr['ends_at']) - time());
        $txt = "📣 {$p['name']} appelle la guilde : le raid « " . RAIDS_GUILDE[$gr['raid_id']][1] . " » t'attend (1 clé, il reste "
             . floor($reste / 86400) . " j " . floor(($reste % 86400) / 3600) . " h). Rejoins-le dans Portes & Raids.";
        foreach ($abs as $pid) notifLien($pdo, (int)$pid, $txt, 'portes.html');
        $pdo->prepare("UPDATE guild_raids SET dernier_appel=NOW() WHERE id=?")->execute([$gr['id']]);
        rep(['ok' => true, 'msg' => count($abs) . ' membre(s) appelé(s).']);

    case 'g_fight':
        if ($cb) non('Tu as déjà un combat en cours : reprends-le d’abord.');
        $g = maGuilde($pdo, $id);
        $gr = $g ? raidActif($pdo, (int)$g['id']) : null;
        if (!$gr) non('Aucun raid actif.');
        $x = $pdo->prepare("SELECT role, ko_date FROM guild_raid_members WHERE graid_id=? AND player_id=?"); $x->execute([$gr['id'], $id]);
        $me = $x->fetch();
        if (!$me) non("Rejoins d'abord le raid.");
        if ($me['ko_date'] === date('Y-m-d')) non('Tu es K.O. aujourd’hui : reviens un prochain jour de repos (sans nouvelle clé).');
        $c = nouveauCombat($p, bossGuilde($gr['raid_id']), 'graid', 'cyclique',
                           ['gid' => (int)$gr['id'], 'role' => $me['role'], 'gnom' => RAIDS_GUILDE[$gr['raid_id']][1]]);
        $c['bhp'] = (int)$gr['boss_hp']; $c['bmax'] = (int)$gr['boss_max']; $c['phase'] = $c['bhp'] <= $c['bmax'] / 2 ? 2 : 1;
        sauverCb($pdo, $id, $c);
        rep(['ok' => true]);

    default:
        non('Action inconnue.');
}