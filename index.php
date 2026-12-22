<?php
require 'config.php';
$msg = '';
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['joueur'] ?? '');
    $pass = $_POST['password'] ?? '';
    $n50 = mb_substr($name, 0, 50);
    if (random_int(1, 20) === 1) $pdo->exec("DELETE FROM login_attempts WHERE ts < DATE_SUB(NOW(), INTERVAL 1 DAY)");

    $essais = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ts > DATE_SUB(NOW(), INTERVAL 15 MINUTE) AND (ip=? OR name=?)");
    $essais->execute([$ip, $n50]);
    $trop = (int)$essais->fetchColumn() >= 8;

    if ($name === '' || $pass === '') {
        $msg = "Données incomplètes. Le Système ne peut pas vous identifier.";
    } elseif ($trop) {
        $msg = "Trop d'essais échoués. Réessaie dans 15 minutes.";
    } elseif (isset($_POST['register'])) {
        $ins = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE name='#inscription' AND ip=? AND ts > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
        $ins->execute([$ip]);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 30) $msg = "Le nom du Chasseur doit faire 3 à 30 caractères.";
        elseif (strlen($pass) < 6) $msg = "Le code d'accès doit faire au moins 6 caractères.";
        elseif ((int)$ins->fetchColumn() >= 5) $msg = "Trop d'inscriptions depuis ce réseau. Réessaie plus tard.";
        else {
            try {
                $pdo->prepare("INSERT INTO players(name, password_hash) VALUES(?, ?)")
                    ->execute([$name, password_hash($pass, PASSWORD_DEFAULT)]);
                $pdo->prepare("INSERT INTO login_attempts(ip, name) VALUES(?, '#inscription')")->execute([$ip]);
                session_regenerate_id(true);
                $_SESSION['pid'] = (int)$pdo->lastInsertId();
                header('Location: acceuil.php');
                exit;
            } catch (PDOException $e) {
                $msg = ($e->getCode() == 23000)
                    ? "Ce nom de Chasseur est déjà enregistré dans le Système."
                    : "Erreur d'inscription. Réessaie.";
            }
        }
    } else {
        $s = $pdo->prepare("SELECT * FROM players WHERE name = ?");
        $s->execute([$name]);
        $u = $s->fetch();
        if ($u && password_verify($pass, $u['password_hash'])) {
            $pdo->prepare("DELETE FROM login_attempts WHERE name=?")->execute([$n50]);
            session_regenerate_id(true);
            $_SESSION['pid'] = (int)$u['id'];
            header('Location: acceuil.php');
            exit;
        }
        $pdo->prepare("INSERT INTO login_attempts(ip, name) VALUES(?,?)")->execute([$ip, $n50]);
        $msg = "Identification échouée. Chasseur inconnu ou code erroné.";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Système - Éveil du Monarque</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
            font-family: 'Courier New', Courier, monospace;
            color: #e2e8f0;
            background:
                radial-gradient(ellipse at 20% 20%, rgba(59, 130, 246, 0.18), transparent 50%),
                radial-gradient(ellipse at 80% 80%, rgba(124, 58, 237, 0.18), transparent 50%),
                #050b14;
            overflow: hidden;
        }

        body::before {
            content: "";
            position: fixed;
            inset: 0;
            background: repeating-linear-gradient(
                0deg, rgba(96, 165, 250, 0.04) 0, rgba(96, 165, 250, 0.04) 1px, transparent 1px, transparent 4px);
            pointer-events: none;
        }

        .system-window {
            position: relative;
            width: 100%;
            max-width: 460px;
            background: rgba(8, 14, 30, 0.92);
            border: 2px solid #3b82f6;
            border-radius: 6px;
            padding: 34px 28px 28px;
            box-shadow: 0 0 25px rgba(59, 130, 246, 0.6), inset 0 0 30px rgba(59, 130, 246, 0.12);
            animation: pulse 3s ease-in-out infinite;
        }

        .system-window::before, .system-window::after {
            content: "";
            position: absolute;
            width: 22px;
            height: 22px;
            border: 3px solid #93c5fd;
        }
        .system-window::before { top: -6px; left: -6px; border-right: none; border-bottom: none; }
        .system-window::after  { bottom: -6px; right: -6px; border-left: none; border-top: none; }

        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 20px rgba(59, 130, 246, 0.5), inset 0 0 30px rgba(59, 130, 246, 0.1); }
            50%      { box-shadow: 0 0 40px rgba(96, 165, 250, 0.9), inset 0 0 40px rgba(59, 130, 246, 0.2); }
        }

        .notif {
            display: inline-block;
            border: 1px solid #60a5fa;
            color: #93c5fd;
            font-size: 0.75rem;
            letter-spacing: 3px;
            padding: 4px 14px;
            margin-bottom: 14px;
        }

        h1 {
            text-align: center;
            font-size: 1.7rem;
            letter-spacing: 3px;
            color: #ffffff;
            text-shadow: 0 0 12px #3b82f6, 0 0 28px #3b82f6;
            margin-bottom: 6px;
        }

        .sub {
            text-align: center;
            color: #a78bfa;
            font-size: 0.8rem;
            font-style: italic;
            margin-bottom: 24px;
        }

        .top { text-align: center; }

        label {
            display: block;
            color: #60a5fa;
            font-size: 0.8rem;
            font-weight: bold;
            letter-spacing: 1px;
            margin-bottom: 6px;
        }

        input[type="text"], input[type="password"] {
            width: 100%;
            background: rgba(2, 6, 23, 0.9);
            color: #e2e8f0;
            border: 1px solid #1e40af;
            border-left: 4px solid #3b82f6;
            border-radius: 3px;
            padding: 12px;
            font-family: inherit;
            font-size: 1rem;
            margin-bottom: 18px;
            outline: none;
            transition: 0.3s;
        }
        input:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 14px rgba(96, 165, 250, 0.7);
        }

        .error {
            background: rgba(239, 68, 68, 0.12);
            border: 1px solid #ef4444;
            color: #f87171;
            padding: 10px;
            font-size: 0.82rem;
            margin-bottom: 18px;
            text-align: center;
        }
        .error::before { content: "[ERREUR] "; font-weight: bold; }

        .btn {
            width: 100%;
            border: none;
            padding: 13px;
            margin-top: 8px;
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: bold;
            letter-spacing: 2px;
            color: #fff;
            cursor: pointer;
            border-radius: 3px;
            transition: 0.3s;
        }
        .btn-login {
            background: linear-gradient(135deg, #1e40af, #3b82f6);
            box-shadow: 0 0 15px rgba(59, 130, 246, 0.5);
        }
        .btn-login:hover {
            background: linear-gradient(135deg, #2563eb, #60a5fa);
            box-shadow: 0 0 28px rgba(96, 165, 250, 0.95);
        }
        .btn-register {
            background: linear-gradient(135deg, #5b21b6, #a855f7);
            box-shadow: 0 0 15px rgba(168, 85, 247, 0.5);
        }
        .btn-register:hover {
            background: linear-gradient(135deg, #7c3aed, #c084fc);
            box-shadow: 0 0 28px rgba(192, 132, 252, 0.95);
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            font-size: 0.72rem;
            color: #64748b;
            letter-spacing: 1px;
        }
    </style>
</head>
<body>
    <div class="system-window">
        <div class="top"><span class="notif">[ NOTIFICATION ]</span></div>
        <h1>LE SYSTÈME</h1>
        <p class="sub">« Vous avez été choisi pour devenir plus fort. »</p>

        <?php if ($msg): ?>
            <div class="error"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <label for="joueur">&gt; NOM DU CHASSEUR</label>
            <input type="text" id="joueur" name="joueur" required autofocus>

            <label for="password">&gt; CODE D'ACCÈS</label>
            <input type="password" id="password" name="password" required>

            <button type="submit" name="login" class="btn btn-login">[ ENTRER DANS LE SYSTÈME ]</button>
            <button type="submit" name="register" class="btn btn-register">[ S'ÉVEILLER : NOUVEAU CHASSEUR ]</button>
        </form>

        <p class="footer">RANG E &nbsp;•&nbsp; NIVEAU 1 &nbsp;•&nbsp; LEVEL UP</p>
    </div>
</body>
</html>