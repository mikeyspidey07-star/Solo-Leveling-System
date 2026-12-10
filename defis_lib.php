<?php
require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/events.php';

const DUEL_LIMITE_MS      = 180000;   // 3 minutes pour finir
const DUEL_GRACE_MS       = 10000;    // tolérance réseau
const DUEL_MIN_MS_PAR_REP = ['pompes' => 800, 'squats' => 900];   // temps minimal humainement possible
const DUEL_OBJECTIFS      = ['pompes' => [10, 15, 20, 30, 40, 50], 'squats' => [15, 20, 30, 40, 50, 60]];
const DUEL_OR             = ['gagne' => 30, 'perdu' => 10, 'nul' => 15];

function maintenantMs(): int { return (int)round(microtime(true) * 1000); }

function nomJoueur(PDO $pdo, int $id): string {
    $s = $pdo->prepare("SELECT name FROM players WHERE id=?");
    $s->execute([$id]);
    return (string)$s->fetchColumn();
}

function fmtTemps(int $ms): string {
    return $ms < 0 ? 'échec' : number_format($ms / 1000, 1, ',', '') . ' s';
}

function envoyerDefi(PDO $pdo, int $me, string $nomAdv, string $exo, int $objectif): array {
    if (!isset(DUEL_OBJECTIFS[$exo]) || !in_array($objectif, DUEL_OBJECTIFS[$exo], true))
        return ['ok' => false, 'msg' => 'Exercice ou objectif invalide.'];

    $s = $pdo->prepare("SELECT id, name FROM players WHERE name=?");
    $s->execute([$nomAdv]);
    $adv = $s->fetch();
    if (!$adv) return ['ok' => false, 'msg' => 'Chasseur introuvable.'];
    if ((int)$adv['id'] === $me) return ['ok' => false, 'msg' => 'Tu ne peux pas te défier toi-même.'];

    $s = $pdo->prepare("SELECT COUNT(*) FROM challenges WHERE challenger_id=? AND status IN ('pending','accepted') AND expires_at > NOW()");
    $s->execute([$me]);
    if ($s->fetchColumn() >= 5) return ['ok' => false, 'msg' => 'Maximum 5 défis actifs en même temps.'];

    $pdo->prepare("INSERT INTO challenges(challenger_id, opponent_id, exercise, target, expires_at)
                   VALUES(?,?,?,?, DATE_ADD(NOW(), INTERVAL 48 HOUR))")->execute([$me, $adv['id'], $exo, $objectif]);
    $id = $pdo->lastInsertId();

    notifier($pdo, (int)$adv['id'],
        "⚔️ " . nomJoueur($pdo, $me) . " te défie : $objectif $exo le plus vite possible !\nTu as 48 h pour répondre.",
        [[['text' => '✅ Accepter', 'callback_data' => "acc:$id"], ['text' => '❌ Refuser', 'callback_data' => "ref:$id"]]]);

    return ['ok' => true, 'msg' => 'Défi envoyé à ' . $adv['name'] . '.'];
}

function repondreDefi(PDO $pdo, int $me, int $id, bool $accepte): array {
    $s = $pdo->prepare("SELECT * FROM challenges WHERE id=? AND opponent_id=? AND status='pending' AND expires_at > NOW()");
    $s->execute([$id, $me]);
    $d = $s->fetch();
    if (!$d) return ['ok' => false, 'msg' => 'Défi introuvable ou expiré.'];

    $pdo->prepare("UPDATE challenges SET status=? WHERE id=?")->execute([$accepte ? 'accepted' : 'declined', $id]);
    $nom = nomJoueur($pdo, $me);
    notifier($pdo, (int)$d['challenger_id'], $accepte
        ? "✅ $nom a accepté ton défi ({$d['target']} {$d['exercise']}) ! Lance ta série sur le site."
        : "❌ $nom a refusé ton défi.");

    return ['ok' => true, 'msg' => $accepte ? 'Défi accepté. Va faire ta série sur le site !' : 'Défi refusé.'];
}

// Le serveur note l'heure de départ : c'est lui qui mesure le chrono
function demarrerDuel(PDO $pdo, int $me, int $id): array {
    evaluerDefisEnRetard($pdo);
    $pdo->beginTransaction();
    $s = $pdo->prepare("SELECT * FROM challenges WHERE id=? AND status='accepted' AND expires_at > NOW()
                        AND (challenger_id=? OR opponent_id=?) FOR UPDATE");
    $s->execute([$id, $me, $me]);
    $d = $s->fetch();
    if (!$d) { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Défi introuvable, expiré ou pas encore accepté.']; }

    $suf = (int)$d['challenger_id'] === $me ? 'challenger' : 'opponent';
    if ($d["started_$suf"] !== null) { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Tu as déjà lancé ce duel : pas de seconde chance.']; }

    $pdo->prepare("UPDATE challenges SET started_$suf=? WHERE id=?")->execute([maintenantMs(), $id]);
    $pdo->commit();
    return ['ok' => true, 'msg' => 'Duel lancé !', 'target' => (int)$d['target'], 'exercise' => $d['exercise']];
}

function terminerDuel(PDO $pdo, int $me, int $id, int $reps): array {
    $maintenant = maintenantMs();
    $pdo->beginTransaction();
    $s = $pdo->prepare("SELECT * FROM challenges WHERE id=? AND status='accepted' AND expires_at > NOW()
                        AND (challenger_id=? OR opponent_id=?) FOR UPDATE");
    $s->execute([$id, $me, $me]);
    $d = $s->fetch();
    if (!$d) { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Défi introuvable ou expiré.']; }

    $suf = (int)$d['challenger_id'] === $me ? 'challenger' : 'opponent';
    if ($d["started_$suf"] === null) { $pdo->rollBack(); return ['ok' => false, 'msg' => "Tu n'as pas lancé ce duel."]; }
    if ($d["time_$suf"] !== null)    { $pdo->rollBack(); return ['ok' => false, 'msg' => 'Tu as déjà terminé ce duel.']; }

    $ecoule = $maintenant - (int)$d["started_$suf"];
    $min    = DUEL_MIN_MS_PAR_REP[$d['exercise']] * (int)$d['target'];
    $valide = $reps >= (int)$d['target'] && $ecoule >= $min && $ecoule <= DUEL_LIMITE_MS + DUEL_GRACE_MS;
    $temps  = $valide ? $ecoule : -1;

    $pdo->prepare("UPDATE challenges SET time_$suf=? WHERE id=?")->execute([$temps, $id]);
    $pdo->commit();

    $res = conclureDefi($pdo, $id);
    $debut = $temps === -1 ? "Duel raté (objectif non atteint, temps dépassé ou invalide). " : "Temps : " . fmtTemps($temps) . ". ";
    if ($res) {
        $verdict = $res['gagnant'] === null ? 'Égalité ! +' . DUEL_OR['nul'] . ' Or'
                 : ($res['gagnant'] === $me ? 'Victoire ! +' . DUEL_OR['gagne'] . ' Or' : 'Défaite... +' . DUEL_OR['perdu'] . ' Or');
        return ['ok' => true, 'msg' => $debut . $verdict];
    }
    return ['ok' => true, 'msg' => $debut . "Résultat dès que l'adversaire aura joué."];
}

// Désigne le vainqueur dès que les deux temps sont connus (ou à l'expiration)
function conclureDefi(PDO $pdo, int $id, bool $expire = false): ?array {
    $pdo->beginTransaction();
    $s = $pdo->prepare("SELECT * FROM challenges WHERE id=? AND status='accepted' FOR UPDATE");
    $s->execute([$id]);
    $d = $s->fetch();
    if (!$d) { $pdo->rollBack(); return null; }

    $tc = $d['time_challenger'] === null ? null : (int)$d['time_challenger'];
    $to = $d['time_opponent']   === null ? null : (int)$d['time_opponent'];

    if ($expire) {                                  // délai dépassé : les absents sont éliminés
        if ($tc === null && $to === null) {
            $pdo->prepare("UPDATE challenges SET status='expired' WHERE id=?")->execute([$id]);
            $pdo->commit();
            return null;
        }
        $tc ??= -1;
        $to ??= -1;
    }
    if ($tc === null || $to === null) { $pdo->rollBack(); return null; }

    $c = (int)$d['challenger_id'];
    $o = (int)$d['opponent_id'];
    if ($tc === -1 && $to === -1) $gagnant = null;
    elseif ($tc === -1)           $gagnant = $o;
    elseif ($to === -1)           $gagnant = $c;
    else                          $gagnant = $tc < $to ? $c : ($to < $tc ? $o : null);

    $pdo->prepare("UPDATE challenges SET status='finished', winner_id=?, time_challenger=?, time_opponent=? WHERE id=?")
        ->execute([$gagnant, $tc, $to, $id]);

    foreach ([$c, $o] as $pid) {
        $issue = $gagnant === null ? 'nul' : ($pid === $gagnant ? 'gagne' : 'perdu');
        $pdo->prepare("UPDATE players SET gold = gold + ? WHERE id=?")->execute([DUEL_OR[$issue], $pid]);
        ajouterEvenement($pdo, $pid, 'duel_' . $issue);
    }
    $pdo->commit();

    $nomC = nomJoueur($pdo, $c);
    $nomO = nomJoueur($pdo, $o);
    $texte = "🏁 Duel terminé ({$d['target']} {$d['exercise']})\n$nomC : " . fmtTemps($tc) . "\n$nomO : " . fmtTemps($to) . "\n"
           . ($gagnant === null ? "🤝 Égalité !" : "🏆 Vainqueur : " . ($gagnant === $c ? $nomC : $nomO));
    notifier($pdo, $c, $texte);
    notifier($pdo, $o, $texte);

    return ['gagnant' => $gagnant, 'tc' => $tc, 'to' => $to];
}

// Nettoyage : abandons, forfaits, défis expirés
function evaluerDefisEnRetard(PDO $pdo): void {
    $limite = maintenantMs() - (DUEL_LIMITE_MS + DUEL_GRACE_MS);
    foreach (['challenger', 'opponent'] as $suf) {
        $pdo->prepare("UPDATE challenges SET time_$suf=-1
                       WHERE status='accepted' AND time_$suf IS NULL AND started_$suf IS NOT NULL AND started_$suf < ?")
            ->execute([$limite]);
    }
    $ids = $pdo->query("SELECT id FROM challenges WHERE status='accepted' AND time_challenger IS NOT NULL AND time_opponent IS NOT NULL")
               ->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) conclureDefi($pdo, (int)$id);

    $ids = $pdo->query("SELECT id FROM challenges WHERE status='accepted' AND expires_at <= NOW()")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) conclureDefi($pdo, (int)$id, true);

    $pdo->exec("UPDATE challenges SET status='expired' WHERE status='pending' AND expires_at <= NOW()");
}