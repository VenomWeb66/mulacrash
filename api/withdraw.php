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
$amount = $input['amount'] ?? 0;
$adminFee = $input['admin_fee'] ?? 500;
$userReceives = $input['user_receives'] ?? 0;

if ($amount > $user['balance']) {
    echo json_encode(['success' => false, 'message' => 'Insufficient balance']);
    exit();
}

// Deduct from user
$newBalance = $user['balance'] - $amount;
$stmt = $pdo->prepare("UPDATE users SET balance = ? WHERE id = ?");
$stmt->execute([$newBalance, $user['id']]);

// Add to admin account (assuming admin ID is 1)
$stmt = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = 1");
$stmt->execute([$adminFee]);

// Create withdrawal record
$stmt = $pdo->prepare("INSERT INTO withdrawals (user_id, amount, admin_fee, user_receives, status) VALUES (?, ?, ?, ?, 'pending')");
$stmt->execute([$user['id'], $amount, $adminFee, $userReceives]);

echo json_encode(['success' => true, 'new_balance' => $newBalance]);
?>