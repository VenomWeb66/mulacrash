<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$user = getUser();
$input = json_decode(file_get_contents('php://input'), true);
$balance = $input['balance'] ?? 0;

// Upgrade demo to real
$stmt = $pdo->prepare("UPDATE users SET account_type = 'real', real_balance = balance WHERE id = ?");
$stmt->execute([$user['id']]);

echo json_encode(['success' => true]);
?>