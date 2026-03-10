<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!Auth::isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$amount = floatval($input['amount'] ?? 0);
$type = $input['type'] ?? 'demo';
$autoCashout = $input['auto_cashout'] ?? null;

if ($amount < MIN_BET) {
    echo json_encode(['success' => false, 'message' => 'Minimum bet is KES ' . MIN_BET]);
    exit();
}

$user = Auth::currentUser();

// Check balance
if ($type === 'demo' && $user['demo_balance'] < $amount) {
    echo json_encode(['success' => false, 'message' => 'Insufficient demo balance']);
    exit();
} elseif ($type === 'real' && $user['balance'] < $amount) {
    echo json_encode(['success' => false, 'message' => 'Insufficient real balance']);
    exit();
}

// Deduct from appropriate balance
$db = Database::getInstance();
$conn = $db->getConnection();

if ($type === 'demo') {
    $newBalance = $user['demo_balance'] - $amount;
    $query = "UPDATE users SET demo_balance = ? WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("di", $newBalance, $user['id']);
    $stmt->execute();
} else {
    $newBalance = $user['balance'] - $amount;
    $query = "UPDATE users SET balance = ? WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("di", $newBalance, $user['id']);
    $stmt->execute();
}

// Save pending bet in session
$_SESSION['pending_bet'] = [
    'amount' => $amount,
    'type' => $type,
    'auto_cashout' => $autoCashout,
    'timestamp' => time()
];

echo json_encode([
    'success' => true,
    'message' => 'Bet saved for next round',
    'new_balance' => $newBalance
]);
?>