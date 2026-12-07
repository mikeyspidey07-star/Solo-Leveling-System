<?php
require 'config.php';
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $name = trim($_POST['joueur']); $pass = $_POST['password'];
  if (isset($_POST['register'])) {
    try {
      $pdo->prepare("INSERT INTO players(name,password_hash) VALUES(?,?)")
          ->execute([$name, password_hash($pass, PASSWORD_DEFAULT)]);
      $_SESSION['pid'] = $pdo->lastInsertId();
      header('Location: acceuil.php'); exit;
    } catch (PDOException $e) { $msg = "Nom déjà pris par un autre joueur."; }
  } else {
    $s = $pdo->prepare("SELECT * FROM players WHERE name=?"); $s->execute([$name]);
    $u = $s->fetch();
    if ($u && password_verify($pass, $u['password_hash'])) {
      $_SESSION['pid'] = $u['id']; header('Location: acceuil.php'); exit;
    }
    $msg = "Identifiants incorrects.";
  }
}
?>
<form method="post">
  <p><?= $msg ?></p>
  <input name="joueur" placeholder="Joueur" required><br>
  <input name="password" type="password" placeholder="Mot de passe" required><br>
  <button name="login">Connexion</button><br>
  <button name="register">Inscription</button>
</form>