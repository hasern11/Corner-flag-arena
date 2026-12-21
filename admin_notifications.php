<?php
require_once 'config/security.php';
session_start();
send_security_headers();
header('Content-Type: application/json');

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

require_once 'config/db.php';

try {
    $countStmt = $pdo->query("SELECT COUNT(*) FROM admin_notifications WHERE is_read = 0");
    $unreadCount = (int) $countStmt->fetchColumn();

    $listStmt = $pdo->query(
        "SELECT id, booking_id, title, message, is_read, created_at
         FROM admin_notifications
         ORDER BY created_at DESC, id DESC
         LIMIT 8"
    );
    $notifications = $listStmt->fetchAll();

    echo json_encode([
        'unread_count'  => $unreadCount,
        'notifications' => $notifications,
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'unread_count'  => 0,
        'notifications' => [],
    ]);
}
