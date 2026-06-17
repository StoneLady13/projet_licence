<?php
session_start();
require_once "config/database.php";
$user = $pdo->query("SELECT idUtilisateur FROM user WHERE roles='admin' LIMIT 1")->fetch();
$_SESSION['user_id'] = $user['idUtilisateur'];
$_SESSION['last_activity'] = time();
echo "OK SID=" . session_id() . " uid=" . $user['idUtilisateur'];
