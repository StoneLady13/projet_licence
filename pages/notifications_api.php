<?php
require_once "config/database.php";
require_once "includes/notifications.php";

header('Content-Type: application/json; charset=utf-8');

$nc = new NotificationCenter($pdo);
$action = $_GET['action'] ?? 'list';

if ($action === 'list') {
    echo json_encode(['success' => true, 'data' => $nc->all()]);
    exit;
}

if ($action === 'count') {
    echo json_encode(['success' => true, 'count' => $nc->unreadCount()]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Action inconnue']);
