<?php
require 'config.php';
if (empty($_SESSION['pid'])) { header('Location: index.php'); exit; }

$s = $pdo->prepare("SELECT name FROM players WHERE id = ?");
$s->execute([$_SESSION['pid']]);
$joueur = $s->fetch();
if (!$joueur) { session_destroy(); header('Location: index.php'); exit; }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Système du Monarque</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background-color: #050b14; color: #e2e8f0; font-family: 'Courier New', Courier, monospace; display: flex; justify-content: center; align-items: center; min-height: 100vh; padding: 20px; }
        .system-container { width: 100%; max-width: 850px; background: rgba(10, 15, 30, 0.95); border: 2px solid #3b82f6; box-shadow: 0 0 30px rgba(59, 130, 246, 0.6); border-radius: 12px; padding: 30px; text-align: center; }
        .system-alert { color: #60a5fa; font-weight: bold; letter-spacing: 2px; font-size: 0.85rem; margin-bottom: 5px; }
        .system-day { color: #f59e0b; font-size: 0.85rem; margin-bottom: 10px; font-weight: bold; letter-spacing: 1px; }
        h1 { font-size: 1.6rem; color: #ffffff; text-shadow: 0 0 10px #3b82f6; margin-bottom: 20px; }
        #player-name { color: #60a5fa; }
        .image-container { width: 100%; height: 350px; border: 1px solid #1e40af; border-radius: 8px; overflow: hidden; margin-bottom: 20px; background-color: #020617; box-shadow: inset 0 0 15px rgba(0, 0, 0, 0.9); }
        .jinwoo-img { width: 100%; height: 100%; object-fit: contain; }
        .button-group { display: flex; flex-direction: column; gap: 12px; }
        .sys-btn { background: linear-gradient(135deg, #1e40af, #3b82f6); color: white; border: none; padding: 12px 20px; font-size: 1rem; font-weight: bold; font-family: inherit; border-radius: 6px; cursor: pointer; width: 100%; box-shadow: 0 0 15px rgba(59, 130, 246, 0.5); transition: 0.3s; }
        .sys-btn:hover { background: linear-gradient(135deg, #2563eb, #60a5fa); box-shadow: 0 0 25px rgba(96, 165, 250, 0.9); }
        .motivation-btn { background: linear-gradient(135deg, #7c3aed, #a855f7) !important; box-shadow: 0 0 15px rgba(168, 85, 247, 0.5) !important; }
        .motivation-btn:hover { background: linear-gradient(135deg, #8b5cf6, #c084fc) !important; box-shadow: 0 0 25px rgba(192, 132, 252, 0.9) !important; }
        .logout-btn { background: linear-gradient(135deg, #b91c1c, #ef4444) !important; box-shadow: none !important; }
        .badge { background: #facc15; color: #000; border-radius: 10px; padding: 1px 8px; font-size: 0.8rem; margin-left: 6px; }
    </style>
    <link rel="stylesheet" href="theme.css">
</head>
<body>
    <div class="system-container">
        <div class="system-header">
            <p class="system-alert">[ALERTE DU SYSTÈME]</p>
            <p id="current-date-display" class="system-day">[ DATE : CHARGEMENT... ]</p>
            <h1>Bienvenue, Monarque <span id="player-name"><?= htmlspecialchars($joueur['name']) ?></span></h1>
        </div>

        <div class="image-container">
            <img src="jinwoo.jpg" alt="Sung Jin Woo Monarque" class="jinwoo-img">
        </div>

        <div class="button-group">
            <button class="sys-btn" onclick="window.location.href='menu.html'">[ INITIALISER LA CONNEXION (MENU) ]</button>
            <button class="sys-btn" onclick="window.location.href='notifications.html'">[ NOTIFICATIONS ]<span id="badge" class="badge" style="display:none"></span></button>
            <button class="sys-btn motivation-btn" onclick="window.location.href='motivation.php'">[ ORDRES DU MONARQUE (MOTIVATION) ]</button>
            <button class="sys-btn logout-btn" onclick="window.location.href='logout.php'">[ SE DÉCONNECTER ]</button>
        </div>
    </div>

    <script>
        const options = { weekday: 'long', day: 'numeric', month: 'long' };
        const aujourdHui = new Date().toLocaleDateString('fr-FR', options).toUpperCase();
        document.getElementById("current-date-display").textContent = `[ DATE : ${aujourdHui} ]`;

        fetch('api_Notifications.php').then(r => r.json()).then(d => {
            if (d && d.badge > 0) { const b = document.getElementById('badge'); b.textContent = d.badge; b.style.display = 'inline'; }
        }).catch(() => {});
    </script><script src="titres.js"></script>
</body>
</html>