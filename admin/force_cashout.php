<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$bet_id = $input['bet_id'] ?? 0;

// Get bet details
$stmt = $pdo->prepare("SELECT b.*, u.id as user_id, u.balance FROM bets b JOIN users u ON b.user_id = u.id WHERE b.id = ? AND b.status = 'active'");
$stmt->execute([$bet_id]);
$bet = $stmt->fetch();

if (!$bet) {
    echo json_encode(['success' => false, 'message' => 'Bet not found']);
    exit();
}

// Calculate win amount (using current game multiplier - would need to get from game state)
// For demo, using 2.0x
$multiplier = 2.0;
$win_amount = $bet['bet_amount'] * $multiplier;

// Update bet
$stmt = $pdo->prepare("UPDATE bets SET status = 'cashed_out', cashout_multiplier = ?, win_amount = ? WHERE id = ?");
$stmt->execute([$multiplier, $win_amount, $bet_id]);

// Update user balance
$stmt = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
$stmt->execute([$win_amount, $bet['user_id']]);

// Create transaction
$stmt = $pdo->prepare("INSERT INTO transactions (user_id, type, amount, status) VALUES (?, 'win', ?, 'completed')");
$stmt->execute([$bet['user_id'], $win_amount]);

echo json_encode(['success' => true]);
?>