<?php
session_start();
include "../config/database.php";

if(!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

function isAdmin() {
    return $_SESSION['roles'] === 'admin';
}
?>