<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ordres du Monarque - Sano</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            background-color: #050b14;
            color: #e2e8f0;
            font-family: 'Courier New', Courier, monospace;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .system-container {
            width: 100%;
            max-width: 500px;
            background: rgba(10, 15, 30, 0.95);
            border: 2px solid #a855f7;
            box-shadow: 0 0 30px rgba(168, 85, 247, 0.5);
            border-radius: 12px;
            padding: 25px;
            text-align: center;
        }
        .system-alert {
            color: #c084fc;
            font-weight: bold;
            letter-spacing: 2px;
            font-size: 0.85rem;
            margin-bottom: 8px;
        }
        .system-header h1 {
            font-size: 1.5rem;
            color: #ffffff;
            text-shadow: 0 0 10px #a855f7;
            margin-bottom: 20px;
        }
        .quote-box {
            background: rgba(124, 58, 237, 0.15);
            border-left: 4px solid #a855f7;
            padding: 20px;
            margin-bottom: 25px;
            border-radius: 6px;
            font-style: italic;
            min-height: 100px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            color: #e9d5ff;
        }
        .button-group {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .sys-btn {
            background: linear-gradient(135deg, #7c3aed, #a855f7);
            color: white;
            border: none;
            padding: 12px 20px;
            font-size: 1rem;
            font-weight: bold;
            font-family: inherit;
            border-radius: 6px;
            cursor: pointer;
            width: 100%;
            box-shadow: 0 0 15px rgba(168, 85, 247, 0.4);
            transition: 0.3s;
        }
        .sys-btn:hover {
            background: linear-gradient(135deg, #8b5cf6, #c084fc);
            box-shadow: 0 0 25px rgba(192, 132, 252, 0.8);
        }
        .sys-btn.secondary {
            background: linear-gradient(135deg, #374151, #4b5563);
            box-shadow: 0 0 10px rgba(75, 85, 99, 0.4);
        }
        .sys-btn.secondary:hover {
            background: linear-gradient(135deg, #4b5563, #6b7280);
            box-shadow: 0 0 20px rgba(156, 163, 175, 0.8);
        }
    </style>
</head>
<body>

    <div class="system-container">
        <div class="system-header">
            <p class="system-alert">[COMMANDE VOCALE DU SYSTÈME]</p>
            <h1>Ordres du Monarque</h1>
        </div>

        <div class="quote-box">
            <p id="quote-display">"Appuyez sur le bouton ci-dessous pour recevoir l'ordre du Système, Sano."</p>
        </div>

        <div class="button-group">
            <button class="sys-btn" onclick="generateMotivation()">Générer un nouvel Ordre</button>
            <button class="sys-btn secondary" onclick="goHome()"><- Retour à l'Accueil</button>
        </div>
    </div>

    <script>
        const systemQuotes = [
            "\"Levez-vous.\"",
            "\"Si vous ne vous décidez pas à devenir plus fort, vous finirez par piétiner éternellement les mêmes obstacles.\"",
            "\"La faiblesse est un péché. Le Système a choisi les forts.\"",
            "\"Même au bord de la mort, un Monarque ne recule jamais.\"",
            "\"Chaque répétition, chaque quête, vous rapproche un peu plus du trône, Sano.\"",
            "\"Arise... Relève-toi et accomplis ta quête quotidienne !\""
        ];

        function generateMotivation() {
            const quoteDisplay = document.getElementById("quote-display");
            const randomIndex = Math.floor(Math.random() * systemQuotes.length);
            
            quoteDisplay.style.opacity = 0;
            setTimeout(() => {
                quoteDisplay.textContent = systemQuotes[randomIndex];
                quoteDisplay.style.opacity = 1;
                quoteDisplay.style.transition = "opacity 0.4s ease-in-out";
            }, 150);
        }

        function goHome() {
            window.location.href = "index.html";
        }
    </script>
</body>
</html>
