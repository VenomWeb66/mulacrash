<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!Auth::isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

$input = json_decode(file_get_contents('php://input'), true);
$real_balance = floatval($input['real_balance'] ?? 0);
$demo_balance = floatval($input['demo_balance'] ?? 0);

// Validate that balances are not negative
if ($real_balance < 0 || $demo_balance < 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid balance values']);
    exit();
}

// Get current balances from database
$stmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$current = $result->fetch_assoc();

// Log the balance update for debugging
$log_stmt = $conn->prepare("INSERT INTO transaction_log (user_id, action, demo_before, demo_after, real_before, real_after) VALUES (?, 'balance_update', ?, ?, ?, ?)");
$log_stmt->bind_param("idddd", $user['id'], $current['demo_balance'], $demo_balance, $current['balance'], $real_balance);
$log_stmt->execute();

// Update both balances in database
$stmt = $conn->prepare("UPDATE users SET balance = ?, demo_balance = ? WHERE id = ?");
$stmt->bind_param("ddi", $real_balance, $demo_balance, $user['id']);

if ($stmt->execute()) {
    echo json_encode([
        'success' => true,
        'message' => 'Balances updated successfully',
        'balances' => [
            'real' => $real_balance,
            'demo' => $demo_balance
        ]
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update balances: ' . $conn->error]);
}
?>