<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!Auth::isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$user = Auth::currentUser();

echo json_encode([
    'success' => true,
    'real_balance' => floatval($user['balance']),
    'demo_balance' => floatval($user['demo_balance'] ?? 500)
]);
?>