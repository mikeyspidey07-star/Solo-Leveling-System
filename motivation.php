<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ordres du Monarque</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { background-color: #050b14; color: #e2e8f0; font-family: 'Courier New', Courier, monospace; display: flex; justify-content: center; align-items: center; min-height: 100vh; padding: 20px; }
        .system-container { width: 100%; max-width: 500px; background: rgba(10, 15, 30, 0.95); border: 2px solid #a855f7; box-shadow: 0 0 30px rgba(168, 85, 247, 0.5); border-radius: 12px; padding: 25px; text-align: center; }
        .system-alert { color: #c084fc; font-weight: bold; letter-spacing: 2px; font-size: 0.85rem; margin-bottom: 8px; }
        h1 { font-size: 1.5rem; color: #ffffff; text-shadow: 0 0 10px #a855f7; margin-bottom: 20px; }
        .quote-box { background: rgba(124, 58, 237, 0.15); border-left: 4px solid #a855f7; padding: 20px; margin-bottom: 25px; border-radius: 6px; font-style: italic; min-height: 110px; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; color: #e9d5ff; }
        .button-group { display: flex; flex-direction: column; gap: 12px; }
        .sys-btn { background: linear-gradient(135deg, #7c3aed, #a855f7); color: white; border: none; padding: 12px 20px; font-size: 1rem; font-weight: bold; font-family: inherit; border-radius: 6px; cursor: pointer; width: 100%; box-shadow: 0 0 15px rgba(168, 85, 247, 0.4); transition: 0.3s; }
        .sys-btn:hover { background: linear-gradient(135deg, #8b5cf6, #c084fc); box-shadow: 0 0 25px rgba(192, 132, 252, 0.8); }
        .sys-btn.secondary { background: linear-gradient(135deg, #374151, #4b5563); box-shadow: 0 0 10px rgba(75, 85, 99, 0.4); }
        .sys-btn.secondary:hover { background: linear-gradient(135deg, #4b5563, #6b7280); }
    </style>
    <link rel="stylesheet" href="theme.css">
</head>
<body>
    <div class="system-container">
        <p class="system-alert">[COMMANDE VOCALE DU SYSTÈME]</p>
        <h1>Ordres du Monarque</h1>

        <div class="quote-box">
            <p id="quote-display">Appuie sur le bouton ci-dessous pour recevoir l'ordre du Système.</p>
        </div>

        <div class="button-group">
            <button class="sys-btn" onclick="generateMotivation()">Générer un nouvel Ordre</button>
            <button class="sys-btn secondary" onclick="window.location.href='acceuil.php'"><- Retour à l'Accueil</button>
        </div>
    </div>

    <script>
        const systemQuotes = [
            // Tes citations d'origine
            "Levez-vous.",
            "Si vous ne vous décidez pas à devenir plus fort, vous finirez par piétiner éternellement les mêmes obstacles.",
            "La faiblesse est un péché. Le Système a choisi les forts.",
            "Même au bord de la mort, un Monarque ne recule jamais.",
            "Chaque répétition, chaque quête, vous rapproche un peu plus du trône.",
            "Arise... Relève-toi et accomplis ta quête quotidienne !",
            "Les faibles se plaignent. Les Monarques s'entraînent. Choisis ton camp.",
            "Tu appelles ça de la fatigue ? Moi, j'appelle ça un échauffement.",
            "Je ne rivalise pas avec les autres. Je leur fais regretter de m'avoir sous-estimé.",
            "Ils dorment pendant que je deviens un monstre.",
            "Le Système n'a pas choisi un faible. Il a choisi le meilleur. Comporte-toi en conséquence.",
            "Ta seule limite, c'est ce que tu as refusé de dépasser hier.",
            "Je n'ai pas besoin de motivation. J'ai de l'orgueil, et il est bien plus fiable.",
            "Chaque pompe que tu sautes, quelqu'un de moins bon que toi la fait à ta place.",
            "Les autres s'arrêtent à la douleur. Moi, c'est là que je commence.",
            "Un Monarque ne négocie pas avec sa paresse. Il l'écrase.",
            "Regarde-toi dans le miroir : voilà le seul adversaire qui mérite d'être battu, et tu vas le battre tous les jours.",
            "Le rang E n'est qu'un point de départ pour quelqu'un de mon calibre.",
            "Ils rient de moi aujourd'hui. Demain, ils me supplieront de les entraîner.",
            "Je ne suis pas en retard. Je prépare une arrivée que personne n'oubliera.",
            "Si l'effort te fait peur, ne t'étonne pas de rester ordinaire.",
            "Les excuses sont le sport préféré des perdants. Moi, je pratique le vrai.",
            "Ce soir, je serai plus fort que tu ne le seras demain. Et je recommencerai.",
            "Même le Système doit s'incliner devant une volonté qui refuse de plier.",
            "Le talent, c'est pour ceux qui n'osent pas s'entraîner. Moi, j'ai les deux.",
            "Lève-toi. Le trône ne viendra pas s'asseoir tout seul sur toi."
        ];

        let lastIndex = -1;

        function generateMotivation() {
            const quoteDisplay = document.getElementById("quote-display");
            let i;
            do { i = Math.floor(Math.random() * systemQuotes.length); } while (i === lastIndex);
            lastIndex = i;

            quoteDisplay.style.opacity = 0;
            setTimeout(() => {
                quoteDisplay.textContent = "« " + systemQuotes[i] + " »";
                quoteDisplay.style.opacity = 1;
                quoteDisplay.style.transition = "opacity 0.4s ease-in-out";
            }, 150);
        }
    </script>
</body>
</html>