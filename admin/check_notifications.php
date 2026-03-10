<?php
// Fix the paths
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once 'notifications_helper.php';

header('Content-Type: application/json');

if (!Auth::isLoggedIn() || !Auth::isAdmin()) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$unread = AdminNotifications::getUnreadCount();
echo json_encode(['unread' => $unread]);