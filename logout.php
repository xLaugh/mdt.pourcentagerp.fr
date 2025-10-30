<?php
session_start();

if(isset($_SESSION["id"])){
    require_once "config/db.php";
    
    $log_sql = "INSERT INTO logs (agent_id, action, description, ip_address) VALUES (?, 'Déconnexion', 'Déconnexion du système MDT', ?)";
    if($log_stmt = $mysqli->prepare($log_sql)){
        $log_stmt->bind_param("is", $_SESSION["id"], $_SERVER['REMOTE_ADDR']);
        $log_stmt->execute();
        $log_stmt->close();
    }
    
    $mysqli->close();
}

$_SESSION = array();
session_destroy();
header("location: index.php");
exit;
?>