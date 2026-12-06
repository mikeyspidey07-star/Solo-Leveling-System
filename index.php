<?php
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $joueur = $_POST['joueur'];
    $Status = $_POST['Status'];
//Connect to the database
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "mydatabase";
}
?>
<form action="acceuil.php" method="post">
    <label for="joueur">joueur:</label>
    <input type="text" id="joueur" name="joueur"><br><br>
    <label for="Status">Status:</label>
    <input type="text" id="Status" name="Status"><br><br>
    <input type="submit" value="Inscription">
</form>

