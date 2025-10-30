<?php
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'mdt');
define('DB_PASSWORD', '7Suuc04_8');
define('DB_NAME', 'mdt');

$mysqli = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

if($mysqli === false){
    die("ERREUR : Impossible de se connecter à la base de données. " . $mysqli->connect_error);
}
?> 