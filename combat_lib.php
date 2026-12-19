<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/bosses.php';
require_once __DIR__ . '/items.php';
require_once __DIR__ . '/raids.php';
require_once __DIR__ . '/events.php';
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/primes.php';

const REPS_MAX_JOUR = 80;
const BASE_PORTE = ['attaque'=>['pompes',4], 'esquive'=>['gainage',10], 'soin'=>['squats',5]];
const BASE_RAID  = ['attaque'=>['pompes',4], 'soin'=>['gainage',10], 'invocation'=>['squats',5]];
const MIN_MS = ['pompes'=>800, 'squats'=>900];
const SQL_J  = "SELECT name,level,xp,max_xp,str,endurance,agility,dungeon_keys,created_at,reps_jour,reps_date FROM players WHERE id=?";

function actionsPour(string $type): array { return $type === 'porte' ? BASE_PORTE : BASE_RAID; }
function rep(array $a, int $c = 200) { http_response_code($c); echo json_encode($a, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE); exit; }
function non(string $m) { rep(['ok' => false, 'msg' => $m]); }
function ms(): int { return (int)round(microtime(true) * 1000); }
function pvMax(array $p): int { return (int)$p['endurance'] * 5 + (int)$p['level'] * 10; }
function mois(array $p): int { $t = strtotime($p['created_at']); return max(1, ((int)date('Y') - (int)date('Y', $t)) * 12 + (int)date('n') - (int)date('n', $t) + 1); }
function repsJour(array $p): int { return $p['reps_date'] === date('Y-m-d') ? (int)$p['reps_jour'] : 0; }
function coup(array $b, int $ph): int { return max(1, (int)round($b['force'] * 1.2 * ($ph >= 2 ? 1.5 : 1) * random_int(85, 115) / 100)); }

function chargerCb(PDO $pdo, int $id): ?array {
    $s = $pdo->prepare("SELECT data FROM combat_state WHERE player_id=?"); $s->execute([$id]);
    $d = $s->fetchColumn();
    return $d ? json_decode($d, true) : null;
}
function sauverCb(PDO $pdo, int $id, array $cb): void {
    $pdo->prepare("REPLACE INTO combat_state(player_id,data) VALUES(?,?)")->execute([$id, json_encode($cb, JSON_UNESCAPED_UNICODE)]);
}
function effacerCb(PDO $pdo, int $id): void { $pdo->prepare("DELETE FROM combat_state WHERE player_id=?")->execute([$id]); }
function notifLien(PDO $pdo, int $pid, string $texte, string $lien): void {
    $pdo->prepare("INSERT INTO notifications(player_id, texte, lien) VALUES(?,?,?)")->execute([$pid, mb_substr($texte, 0, 500), $lien]);
}

function nouveauCombat(array $p, array $b, string $type, string $mod = '', array $extra = []): array {
    $pm = pvMax($p);
    return $extra + ['type'=>$type, 'b'=>$b, 'php'=>$pm, 'pmax'=>$pm, 'bhp'=>$b['pv'], 'bmax'=>$b['pv'], 'phase'=>1, 'tour'=>1,
    'second'=>false, 'next'=>coup($b, 1), 'pending'=>null, 'mod'=>$mod];
}

// ---------- Ombres ----------
function bossParId(string $id): ?array {
    $B = tousBosses();
    if (isset($B[$id])) return $B[$id];
    if (strpos($id, 'raid_') === 0) {
        $rid = substr($id, 5);
        if (isset(RAIDS_PERSO[$rid])) { $st = stagesRaid($rid); return end($st); }
        if (isset(RAIDS_GUILDE[$rid])) return bossGuilde($rid);
    }
    return null;
}
function typeOmbre(string $sid): string { return ['attaque', 'garde', 'mixte'][(crc32($sid) & 0x7fffffff) % 3]; }
function serieOmbre(string $sid, array $b): int { return 1 + intdiv(max(1, (int)$b['palier']) - 1, 3) + (strpos($sid, 'raid_') === 0 ? 1 : 0); }
function ombreDe(string $sid, array $b, ?int $grade = null): array {
    if ($grade === null) {
        global $pdo;
        $s = $pdo->prepare("SELECT grade FROM shadows WHERE player_id=? AND boss_id=?");
        $s->execute([(int)($_SESSION['pid'] ?? 0), $sid]);
        $g = $s->fetchColumn(); $grade = $g === false ? 0 : (int)$g;
    }
    $t = typeOmbre($sid);
    $base = $b['force'] * 1.1 + $b['agilite'] * 0.5;
    return ['id'=>$sid, 'nom'=>$b['nom'], 'type'=>$t, 'grade'=>$grade,
            'atk'=>(int)round($base * ['attaque'=>1.3, 'garde'=>.4, 'mixte'=>.8][$t] * (1 + .35 * $grade)),
            'def'=>min(.6, ['attaque'=>0, 'garde'=>.4, 'mixte'=>.2][$t] * (1 + .25 * $grade)), 'tours'=>3];
}
function besoin(string $a, array $p, array $b, array $bon, array $table, int $series = 1): array {
    [$exo, $base] = $table[$a];
    $brut = $base * $series * (1 + (mois($p) - 1) * .2) * min(1.6, 1 + .05 * ($b['palier'] - 1));
    $r = $bon[$exo] ?? 0;
    return ['exo'=>$exo, 'n'=>(int)max($exo === 'gainage' ? 3 : 1, round($brut * (1 - $r))), 'base'=>(int)round($brut), 'red'=>(int)round($r * 100), 'series'=>$series];
}
function ombresDispo(PDO $pdo, int $pid, array $p, array $cb, array $bon): array {
    $s = $pdo->prepare("SELECT boss_id, grade FROM shadows WHERE player_id=?"); $s->execute([$pid]);
    $out = []; $vu = $cb['ombres_utilisees'] ?? [];
    foreach ($s->fetchAll() as $row) {
        $sid = $row['boss_id'];
        $b = bossParId($sid);
        if (!$b) continue;
        $o = ombreDe($sid, $b, (int)$row['grade']); $ser = serieOmbre($sid, $b);
        $n = besoin('invocation', $p, $cb['b'], $bon, BASE_RAID, $ser);
        $out[] = ['id'=>$sid, 'nom'=>$b['nom'], 'type'=>$o['type'], 'atk'=>$o['atk'], 'def'=>(int)round($o['def'] * 100),
        'series'=>$ser, 'n'=>$n['n'], 'palier'=>(int)$b['palier'], 'utilisee'=>in_array($sid, $vu, true)];
    }
    usort($out, fn($a, $b) => $b['palier'] <=> $a['palier'] ?: strcmp($a['nom'], $b['nom']));
    return $out;
}
// Extraction optionnelle : la victoire propose l'ombre, le joueur décide
function proposerOmbre(PDO $pdo, int $pid, string $sid): bool {
    $s = $pdo->prepare("SELECT COUNT(*) FROM shadows WHERE player_id=? AND boss_id=?"); $s->execute([$pid, $sid]);
    if ($s->fetchColumn() > 0) return false;
    $pdo->prepare("REPLACE INTO shadow_offers(player_id,boss_id) VALUES(?,?)")->execute([$pid, $sid]);
    return true;
}
function offreEnCours(PDO $pdo, int $pid): ?array {
    $s = $pdo->prepare("SELECT boss_id FROM shadow_offers WHERE player_id=?"); $s->execute([$pid]);
    $id = $s->fetchColumn();
    if (!$id) return null;
    $b = bossParId($id);
    return $b ? ['id'=>$id, 'nom'=>$b['nom'], 'palier'=>(int)$b['palier']] : null;
}
function repondreOffre(PDO $pdo, int $pid, bool $oui): array {
    $o = offreEnCours($pdo, $pid);
    if (!$o) return ['ok'=>false, 'msg'=>'Aucune ombre à extraire.'];
    $pdo->prepare("DELETE FROM shadow_offers WHERE player_id=?")->execute([$pid]);
    if ($oui) {
        $pdo->prepare("INSERT IGNORE INTO shadows(player_id,boss_id) VALUES(?,?)")->execute([$pid, $o['id']]);
        $pdo->prepare("UPDATE players SET ombre_active=? WHERE id=? AND ombre_active IS NULL")->execute([$o['id'], $pid]);   // première ombre : active automatiquement
        return ['ok'=>true, 'msg'=>"👤 Ombre extraite : {$o['nom']}. Elle rejoint ton armée !"];
    }
    return ['ok'=>true, 'msg'=>"Tu laisses l'ombre de {$o['nom']} s'éteindre."];
}
function payload(PDO $pdo, array $p, array $cb, array $bon, array $inv): array {
    $b = $cb['b']; $table = actionsPour($cb['type']); $bs = [];
    foreach ($table as $a => $_) if ($a !== 'invocation') $bs[$a] = besoin($a, $p, $b, $bon, $table);
    $raid = $cb['type'] !== 'porte';
    $r = $cb['type'] === 'raid' ? $cb['raid'] : null;
    return ['joueur'=>['name'=>$p['name'], 'level'=>(int)$p['level'], 'str'=>(int)$p['str'], 'endurance'=>(int)$p['endurance'], 'agility'=>(int)$p['agility']],
            'boss'=>['nom'=>$b['nom'], 'rang'=>$b['rang'], 'image'=>$b['image']],
            'etat'=>['php'=>$cb['php'], 'pmax'=>$cb['pmax'], 'bhp'=>max(0, $cb['bhp']), 'bmax'=>$cb['bmax'], 'phase'=>$cb['phase'], 'next'=>$cb['next']],
            'besoins'=>$bs, 'potions'=>(int)($inv['potion'] ?? 0), 'reps'=>['jour'=>repsJour($p), 'max'=>REPS_MAX_JOUR],
            'type'=>$cb['type'], 'mode'=>$raid ? 'raid' : 'porte',
            'note'=>$raid ? (NOTES_MOD[$cb['mod'] ?? ''] ?? '') : '',
            'ombres'=>$raid ? ombresDispo($pdo, (int)$_SESSION['pid'], $p, $cb, $bon) : [],
            'actives'=>array_map(fn($o) => ['nom'=>$o['nom'], 'type'=>$o['type'], 'tours'=>$o['tours']], $cb['ombres'] ?? []),
            'etage'=>$r ? ['n'=>$r['stage'] + 1, 'total'=>count($r['stages']), 'raid'=>$r['nom']] : null,
            'groupe'=>$cb['type'] === 'graid' ? ['role'=>$cb['role'], 'raid'=>$cb['gnom']] : null]
            + resumeBonus($pdo, (int)$_SESSION['pid'], $bon)
            + ['urgence' => ['utilisee' => !empty($cb['urgence_used']),
            'ombres' => (int)$pdo->query("SELECT COUNT(*) FROM shadows WHERE player_id=" . (int)$_SESSION['pid'])->fetchColumn()]];

}
function appliquerXp(PDO $pdo, int $pid, int $xp, int $gold): array {
    $s = $pdo->prepare("SELECT xp, level, max_xp, rang_valide FROM players WHERE id=?"); $s->execute([$pid]); $p = $s->fetch();
    $cap = PLAFOND_NIVEAU[min(5, (int)$p['rang_valide'])];
    $x = (int)$p['xp'] + $xp; $lv = (int)$p['level']; $mx = (int)$p['max_xp']; $up = 0; $bloque = false;
    while ($x >= $mx) {
        if ($lv >= $cap) { $x = $mx; $bloque = true; break; }      // niveau bloqué : épreuve de rang requise
        $x -= $mx; $lv++; $mx += 50; $up++;
    }
    $pdo->prepare("UPDATE players SET xp=?, level=?, max_xp=?, gold=gold+? WHERE id=?")->execute([$x, $lv, $mx, $gold, $pid]);
    return ['levelUps' => $up, 'bloque' => $bloque];

}
function etageSuivant(array &$cb, array &$log): void {
    $cb['raid']['stage']++;
    $b = $cb['raid']['stages'][$cb['raid']['stage']];
    $cb['b'] = $b; $cb['bhp'] = $cb['bmax'] = $b['pv']; $cb['phase'] = 1; $cb['next'] = coup($b, 1);
    $log[] = '➡️ Étage ' . ($cb['raid']['stage'] + 1) . '/' . count($cb['raid']['stages']) . ' : ' . $b['nom'] . ' apparaît !';
}
function resoudre(array &$cb, array $p, string $act, float $ratio, int $ombres, array $bon, array &$log): array {
    $b = $cb['b']; $mod = $cb['mod'] ?? ''; $role = $cb['role'] ?? '';
    $r = ['dB'=>0, 'dO'=>0, 'dP'=>0, 'heal'=>0, 'crit'=>false, 'furie'=>false, 'fin'=>null]; $esq = 0.0; $dS = 0;

    if ($act === 'attaque' && $ratio > 0) {
        $d = (($p['str'] + $p['agility']) * 1.2 + $p['level'] * 3) * (1 + .03 * min(10, $ombres) + ($bon['dmg'] ?? 0)) * $ratio;
        if ($role === 'assaillant') $d *= 1.2;
        if (!empty($cb['groupe_bonus'])) $d *= 1.1;
        if ($mod === 'bouclier' && $cb['tour'] % 2 === 1) { $d *= .4; $log[] = '🛡️ Bouclier actif : tes dégâts sont réduits.'; }
        $r['crit'] = random_int(1, 100) <= 10 + $p['agility'] * 0.3 + ($role === 'eclaireur' ? 10 : 0);
        if ($r['crit']) $d *= 1.8;
        $r['dB'] = (int)max(1, round($d)); $cb['bhp'] -= $r['dB'];
        $log[] = ($r['crit'] ? '💥 CRITIQUE ! ' : '💪 ') . "Tu infliges {$r['dB']} dégâts.";
    } elseif (($act === 'soin' && $ratio > 0) || $act === 'potion') {
        $h = (int)round($cb['pmax'] * ($act === 'potion' ? .4 : .3) * $ratio);
        $r['heal'] = min($h, $cb['pmax'] - $cb['php']); $cb['php'] += $r['heal'];
        $log[] = "💚 Tu récupères {$r['heal']} PV.";
    } elseif ($act === 'esquive' && $ratio > 0) {
        $esq = $ratio; $log[] = '🧘 Tu te mets en garde (esquive à ' . round($ratio * 100) . ' %).';
    } elseif ($act === 'invocation') {
        $sid = $cb['summon'] ?? ''; unset($cb['summon']);
        $bb = $sid !== '' ? bossParId($sid) : null;
        if ($ratio >= .34 && $bb) {
            $o = ombreDe($sid, $bb); $o['tours'] = max(1, (int)round(3 * min(1, $ratio)));
            $act2 = $cb['ombres'] ?? [];
            if (count($act2) >= 2) { usort($act2, fn($x, $y) => $x['tours'] <=> $y['tours']); array_shift($act2); }
            $act2[] = $o; $cb['ombres'] = $act2; $cb['ombres_utilisees'][] = $sid;
            $log[] = "👤 Invocation réussie : {$o['nom']} te rejoint pour {$o['tours']} tour(s) !";
        } else $log[] = '👤 Invocation ratée : trop peu de squats.';
    } elseif ($act === 'urgence') {
        $du = (int)max(1, round((($p['str'] + $p['agility']) * 1.2 + $p['level'] * 3) * min(1.5, .5 + .05 * $ombres)));
        $cb['bhp'] -= $du; $cb['urgence_used'] = true; $esq = .4;
        $r['dB'] = $du; $r['dO'] = $du;
        $log[] = "⚡ ARISE ! Tes ombres surgissent en urgence : -$du PV au boss, et elles encaissent 40 % du prochain coup.";
    }
    if ($cb['bhp'] <= 0) { $r['fin'] = 'win'; return $r; }

    // Les ombres alliées frappent
    $defO = 0.0;
    foreach ($cb['ombres'] ?? [] as $o) {
        $defO += $o['def'];
        if ($o['atk'] > 0) { $cb['bhp'] -= $o['atk']; $r['dO'] += $o['atk']; $dS += $o['atk']; $log[] = "👤 {$o['nom']} frappe : -{$o['atk']} PV."; }
    }
    $r['dB'] += $dS;
    if ($cb['bhp'] <= 0) { $r['fin'] = 'win'; return $r; }

    if ($mod === 'regen') {
        $reg = (int)round($cb['bmax'] * .05); $cb['bhp'] = min($cb['bmax'], $cb['bhp'] + $reg); $log[] = "♻️ Le boss se régénère : +$reg PV.";
    }
    if ($cb['phase'] === 1 && $cb['bhp'] <= $cb['bmax'] / 2) {
        $cb['phase'] = 2; $cb['next'] = coup($b, 2); $r['furie'] = true; $log[] = '🔥 PHASE 2 : ' . $b['nom'] . ' entre en fureur !';
    }
    $cp = max(1, $cb['next'] - intdiv((int)$p['endurance'], 4));
    if ($mod === 'cyclique' && $cb['tour'] % 3 === 0) { $cp = (int)round($cp * 2.5); $log[] = '💥 COUP MORTEL !'; }
    $res = min(.5, $bon['res'] + ($role === 'tank' ? .2 : 0) + $defO);
    $r['dP'] = (int)round($cp * (1 - $esq) * (1 - $res));
    $log[] = $r['dP'] <= 0 ? '✨ Esquive parfaite : aucun dégât !' : "💢 {$b['nom']} te frappe : -{$r['dP']} PV.";
    $cb['php'] -= $r['dP'];
    if ($mod === 'poison') {
        $po = max(1, (int)round($cb['pmax'] * .03)); $cb['php'] -= $po; $r['dP'] += $po; $log[] = "☠️ Le poison te ronge : -$po PV.";
    }
    $cb['ombres'] = array_values(array_filter(array_map(function ($o) { $o['tours']--; return $o; }, $cb['ombres'] ?? []), fn($o) => $o['tours'] > 0));
    if ($cb['php'] <= 0) {
        if ($bon['second'] && !$cb['second']) { $cb['second'] = true; $cb['php'] = (int)round($cb['pmax'] * .3); $log[] = '📿 L’Amulette te relève à 30 % PV !'; }
        else $r['fin'] = 'lose';
    }
    $cb['tour']++; $cb['next'] = coup($b, $cb['phase']);
    if (!$r['fin'] && isset($cb['tourMax']) && $cb['tour'] > $cb['tourMax']) { $r['fin'] = 'lose'; $log[] = '⏳ Tu es épuisé : la survie échoue.'; }
    return $r;
}
function victoire(PDO $pdo, int $id, array $b, array $bon): array {
    $xp = (int)round((60 + 10 * $b['niveauRequis']) * (1 + $bon['xp']));
    $gold = (int)round((15 + 5 * $b['niveauRequis']) * (1 + $bon['or']));
    $up = appliquerXp($pdo, $id, $xp, $gold)['levelUps'];
    $pdo->prepare("UPDATE players SET str=str+1, endurance=endurance+1, agility=agility+1 WHERE id=?")->execute([$id]);
    $off = proposerOmbre($pdo, $id, $b['id']);
    ajouterEvenement($pdo, $id, 'boss');
    return ['win'=>true, 'xp'=>$xp, 'gold'=>$gold, 'levelUps'=>$up, 'offre'=>$off, 'nom'=>$b['nom']];
}
function raidFrais(PDO $pdo, int $pid, string $rid): bool {     // récompenses complètes : 1 fois par semaine et par raid
    $d = $pdo->prepare("SELECT last_win FROM raid_done WHERE player_id=? AND raid_id=?"); $d->execute([$pid, $rid]);
    $row = $d->fetch();
    return !$row || !$row['last_win'] || strtotime($row['last_win']) < strtotime('-6 days');
}
function victoireRaid(PDO $pdo, int $id, array $cb, array $bon): array {
    $rid = $cb['raid']['rid']; $def = RAIDS_PERSO[$rid]; $t = $def[0]; $niv = PALIERS[$t][0];
    $frais = raidFrais($pdo, $id, $rid); $k = $frais ? 1.0 : .25;
    $xp = (int)round((60 + 10 * $niv) * 2.5 * $k * (1 + $bon['xp']));
    $gold = (int)round((15 + 5 * $niv) * 3 * $k * (1 + $bon['or']));
    $up = appliquerXp($pdo, $id, $xp, $gold)['levelUps'];
    $pdo->prepare("UPDATE players SET str=str+2, endurance=endurance+2, agility=agility+2 WHERE id=?")->execute([$id]);
    $pdo->prepare("INSERT INTO raid_done(player_id,raid_id,wins,last_win) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE wins=wins+1, last_win=VALUES(last_win)")
        ->execute([$id, $rid, date('Y-m-d')]);
    $eclats = $frais ? 8 + 4 * $t : 0;
    if ($eclats) $pdo->prepare("UPDATE players SET eclats=eclats+? WHERE id=?")->execute([$eclats, $id]);
    $sig = 'raid_' . $rid; $obj = null;
    if (!isset(inventaire($pdo, $id)[$sig])) { donner($pdo, $id, $sig); $obj = ['nom'=>ITEMS[$sig]['nom'], 'ic'=>ITEMS[$sig]['ic'], 'r'=>ITEMS[$sig]['r']]; }
    $off = proposerOmbre($pdo, $id, $sig);
    ajouterEvenement($pdo, $id, 'raid_perso');
    return ['win'=>true, 'raid'=>true, 'xp'=>$xp, 'gold'=>$gold, 'levelUps'=>$up, 'offre'=>$off, 'nom'=>$def[2],
            'eclats'=>$eclats, 'objet'=>$obj, 'complet'=>$frais];
}
function defaite(PDO $pdo, int $id): array {
    $pdo->prepare("UPDATE players SET str=GREATEST(5,str-2), endurance=GREATEST(5,endurance-2) WHERE id=?")->execute([$id]);
    return ['win'=>false];
}

// ---------- Raids de guilde ----------
function syncGraid(PDO $pdo, array &$cb): bool {
    $s = $pdo->prepare("SELECT status, boss_hp, boss_max FROM guild_raids WHERE id=?"); $s->execute([(int)$cb['gid']]);
    $g = $s->fetch();
    if (!$g || $g['status'] !== 'actif') return false;
    $cb['bhp'] = (int)$g['boss_hp']; $cb['bmax'] = (int)$g['boss_max'];
    $cb['phase'] = $cb['bhp'] <= $cb['bmax'] / 2 ? 2 : 1;
    return true;
}
function distribuerGRaid(PDO $pdo, int $gid): void {
    $s = $pdo->prepare("SELECT * FROM guild_raids WHERE id=?"); $s->execute([$gid]); $g = $s->fetch();
    $def = RAIDS_GUILDE[$g['raid_id']]; $t = $def[0]; $niv = PALIERS[$t][0]; $sig = 'raid_' . $g['raid_id'];
    $m = $pdo->prepare("SELECT player_id, dmg FROM guild_raid_members WHERE graid_id=? ORDER BY dmg DESC"); $m->execute([$gid]);
    $mem = $m->fetchAll();
    $part = $g['boss_max'] / max(1, count($mem));
    foreach ($mem as $i => $r) {
        $pid = (int)$r['player_id'];
        if ((int)$r['dmg'] <= 0) continue;
        $frais = raidFrais($pdo, $pid, $g['raid_id']); $k = $frais ? 1.0 : .25;
        $xp = (int)round((60 + 10 * $niv) * 3 * $k); $gold = (int)round((15 + 5 * $niv) * 4 * $k);
        appliquerXp($pdo, $pid, $xp, $gold);
        $pdo->prepare("UPDATE players SET str=str+2, endurance=endurance+2, agility=agility+2 WHERE id=?")->execute([$pid]);
        $pdo->prepare("INSERT INTO raid_done(player_id,raid_id,wins,last_win) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE wins=wins+1, last_win=VALUES(last_win)")
            ->execute([$pid, $g['raid_id'], date('Y-m-d')]);
        $eclats = ($frais ? 14 + 6 * $t : 0) + ($i === 0 ? 30 : 0);
        if ($eclats) $pdo->prepare("UPDATE players SET eclats=eclats+? WHERE id=?")->execute([$eclats, $pid]);
        $texte = "🟣 Raid de guilde « {$def[1]} » vaincu ! +$xp XP, +$gold Or" . ($eclats ? ", +$eclats Éclats" : '') . ($i === 0 ? ' (MVP !)' : '');
        if ($r['dmg'] >= $part * .5 && !isset(inventaire($pdo, $pid)[$sig])) { donner($pdo, $pid, $sig); $texte .= ' · objet : ' . ITEMS[$sig]['nom']; }
        if (proposerOmbre($pdo, $pid, $sig)) $texte .= ' · une ombre peut être extraite (ouvre Combat).';
        ajouterEvenement($pdo, $pid, 'raid_guilde');
        notifLien($pdo, $pid, $texte, 'combat.html');
    }
}
function expirerGRaids(PDO $pdo): void {
    foreach ($pdo->query("SELECT id, raid_id FROM guild_raids WHERE status='actif' AND ends_at < NOW()")->fetchAll() as $g) {
        $u = $pdo->prepare("UPDATE guild_raids SET status='echec' WHERE id=? AND status='actif'"); $u->execute([$g['id']]);
        if (!$u->rowCount()) continue;
        $m = $pdo->prepare("SELECT player_id FROM guild_raid_members WHERE graid_id=?"); $m->execute([$g['id']]);
        foreach ($m->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            $pdo->prepare("UPDATE players SET eclats=eclats+5 WHERE id=?")->execute([$pid]);
            notifLien($pdo, (int)$pid, "⌛ Le raid de guilde « " . RAIDS_GUILDE[$g['raid_id']][1] . " » a échoué : le boss a survécu. +5 Éclats de consolation.", 'portes.html');
        }
    }
}
function tourGraid(PDO $pdo, int $id, array $p, array &$cb, string $act, float $ratio, int $om, array $bon, array &$log): array {
    $gid = (int)$cb['gid'];
    if (!syncGraid($pdo, $cb)) { $log[] = '⌛ Ce raid est terminé.'; return ['dB'=>0, 'dO'=>0, 'dP'=>0, 'heal'=>0, 'crit'=>false, 'furie'=>false, 'fin'=>'abandon']; }
    $c = $pdo->prepare("SELECT COUNT(DISTINCT role) FROM guild_raid_members WHERE graid_id=?"); $c->execute([$gid]);
    $cb['groupe_bonus'] = (int)$c->fetchColumn() >= 3;
    $res = resoudre($cb, $p, $act, $ratio, $om, $bon, $log);
    if ($res['dB'] > 0) {
        $pdo->prepare("UPDATE guild_raids SET boss_hp=GREATEST(0, boss_hp-?) WHERE id=? AND status='actif'")->execute([$res['dB'], $gid]);
        $pdo->prepare("UPDATE guild_raid_members SET dmg=dmg+? WHERE graid_id=? AND player_id=?")->execute([$res['dB'], $gid, $id]);
        $h = $pdo->prepare("SELECT boss_hp FROM guild_raids WHERE id=?"); $h->execute([$gid]);
        $cb['bhp'] = (int)$h->fetchColumn();
        if ($cb['bhp'] <= 0) {
            $u = $pdo->prepare("UPDATE guild_raids SET status='vaincu' WHERE id=? AND status='actif' AND boss_hp<=0"); $u->execute([$gid]);
            if ($u->rowCount()) distribuerGRaid($pdo, $gid);
            $res['fin'] = 'win';
        }
    }
    if ($res['fin'] === 'lose') {
        $res['fin'] = 'ko';
        $pdo->prepare("UPDATE guild_raid_members SET ko_date=? WHERE graid_id=? AND player_id=?")->execute([date('Y-m-d'), $gid, $id]);
    }
    return $res;
}

function reponse(PDO $pdo, int $id, array $cb, array $log, array $res, float $ratio): void {
    $s = $pdo->prepare(SQL_J); $s->execute([$id]); $p = $s->fetch();
    $inv = inventaire($pdo, $id); $bon = bonus(equipes($pdo, $id)); $fin = null;
    if ($res['fin'] === 'win') {
            if ($cb['type'] === 'porte') {
            $fin = victoire($pdo, $id, $cb['b'], $bon);
            if (!empty($cb['prime'])) $fin['prime'] = reclamerPrime($pdo, $id, $cb['prime']);
        }
        elseif ($cb['type'] === 'raid') {
            if ($cb['raid']['stage'] + 1 < count($cb['raid']['stages'])) { etageSuivant($cb, $log); $res['etage'] = true; }
            else $fin = victoireRaid($pdo, $id, $cb, $bon);
        } else $fin = ['win'=>true, 'graid'=>true, 'nom'=>$cb['gnom']];
    } elseif ($res['fin'] === 'lose') $fin = defaite($pdo, $id);
    elseif ($res['fin'] === 'ko') $fin = ['win'=>false, 'ko'=>true];
    elseif ($res['fin'] === 'abandon') $fin = ['win'=>false, 'abandon'=>true];

    $out = ['ok'=>true, 'ratio'=>$ratio, 'log'=>$log, 'res'=>$res, 'fin'=>$fin] + payload($pdo, $p, $cb, $bon, $inv);
    if ($fin) effacerCb($pdo, $id); else sauverCb($pdo, $id, $cb);
    rep($out);
}
function effetOmbreTexte(string $sid, int $g): string {
    $t = typeOmbre($sid);
    if ($t === 'attaque') return '+' . round((.06 + .03 * $g) * 100) . ' % de dégâts';
    if ($t === 'garde')   return '−' . round((.04 + .02 * $g) * 100) . ' % de dégâts reçus';
    return '+' . round((.03 + .015 * $g) * 100, 1) . ' % d’XP et d’Or';
}
function resumeBonus(PDO $pdo, int $pid, array $bon): array {
    $eq = equipes($pdo, $pid); $liste = [];
    foreach (SLOTS as $sl => $nom) if (isset($eq[$sl])) $liste[] = ITEMS[$eq[$sl]]['ic'] . ' ' . ITEMS[$eq[$sl]]['nom'];
    $om = null;
    if (isset($eq['ombre'])) {
        [, $sid, $g] = explode(':', $eq['ombre'], 3);
        $b = bossParId($sid);
        if ($b) $om = ['nom' => $b['nom'], 'grade' => (int)$g, 'effet' => effetOmbreTexte($sid, (int)$g)];
    }
    $pc = fn($x) => (int)round($x * 100);
    return ['equip' => $liste, 'ombre_active' => $om,
            'bonus' => ['pompes' => $pc($bon['pompes']), 'gainage' => $pc($bon['gainage']), 'squats' => $pc($bon['squats']), 'xp' => $pc($bon['xp']),
                        'or' => $pc($bon['or']), 'res' => $pc($bon['res']), 'dmg' => $pc($bon['dmg'] ?? 0), 'second' => $bon['second']]];
}