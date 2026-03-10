<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!Auth::isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';

switch ($action) {
    case 'place_bet':
        $amount = floatval($input['amount'] ?? 0);
        $autoCashout = isset($input['auto_cashout']) ? floatval($input['auto_cashout']) : null;
        $roundId = $input['round_id'] ?? uniqid('round_');
        
        // Validate bet amount
        if ($amount < 10) {
            echo json_encode(['success' => false, 'message' => 'Minimum bet is KES 10']);
            exit();
        }
        
        if ($amount > 10000) {
            echo json_encode(['success' => false, 'message' => 'Maximum bet is KES 10,000']);
            exit();
        }
        
        // Check user balance
        if ($amount > $user['balance']) {
            echo json_encode(['success' => false, 'message' => 'Insufficient balance']);
            exit();
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Deduct from user balance
            $newBalance = $user['balance'] - $amount;
            $updateStmt = $conn->prepare("UPDATE users SET balance = ? WHERE id = ?");
            $updateStmt->bind_param("di", $newBalance, $user['id']);
            $updateStmt->execute();
            
            // Insert bet record
            $insertStmt = $conn->prepare("
                INSERT INTO bets (user_id, round_id, bet_amount, auto_cashout, status, created_at) 
                VALUES (?, ?, ?, ?, 'active', NOW())
            ");
            $status = 'active';
            $insertStmt->bind_param("isdd", $user['id'], $roundId, $amount, $autoCashout);
            $insertStmt->execute();
            
            $betId = $conn->insert_id;
            
            // Insert transaction record
            $transStmt = $conn->prepare("
                INSERT INTO transactions (user_id, type, amount, status, reference, created_at) 
                VALUES (?, 'bet', ?, 'completed', ?, NOW())
            ");
            $reference = 'BET_' . $betId;
            $transStmt->bind_param("ids", $user['id'], $amount, $reference);
            $transStmt->execute();
            
            $conn->commit();
            
            // Update user total bets
            $totalStmt = $conn->prepare("UPDATE users SET total_bets = total_bets + ? WHERE id = ?");
            $totalStmt->bind_param("di", $amount, $user['id']);
            $totalStmt->execute();
            
            echo json_encode([
                'success' => true,
                'message' => 'Bet placed successfully',
                'bet_id' => $betId,
                'new_balance' => $newBalance,
                'round_id' => $roundId
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Failed to place bet: ' . $e->getMessage()]);
        }
        break;
        
    case 'cashout':
        $multiplier = floatval($input['multiplier'] ?? 0);
        $winAmount = floatval($input['winAmount'] ?? 0);
        $betId = intval($input['bet_id'] ?? 0);
        
        if ($multiplier <= 0 || $winAmount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid cashout data']);
            exit();
        }
        
        // Get the active bet
        $betStmt = $conn->prepare("
            SELECT * FROM bets 
            WHERE user_id = ? AND status = 'active' 
            ORDER BY created_at DESC LIMIT 1
        ");
        $betStmt->bind_param("i", $user['id']);
        $betStmt->execute();
        $betResult = $betStmt->get_result();
        $bet = $betResult->fetch_assoc();
        
        if (!$bet) {
            echo json_encode(['success' => false, 'message' => 'No active bet found']);
            exit();
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Update bet record
            $updateStmt = $conn->prepare("
                UPDATE bets 
                SET status = 'won', 
                    cashout_multiplier = ?, 
                    win_amount = ? 
                WHERE id = ?
            ");
            $updateStmt->bind_param("ddi", $multiplier, $winAmount, $bet['id']);
            $updateStmt->execute();
            
            // Add winnings to user balance
            $newBalance = $user['balance'] + $winAmount;
            $balanceStmt = $conn->prepare("UPDATE users SET balance = ?, total_won = total_won + ? WHERE id = ?");
            $balanceStmt->bind_param("ddi", $newBalance, $winAmount, $user['id']);
            $balanceStmt->execute();
            
            // Insert transaction record
            $transStmt = $conn->prepare("
                INSERT INTO transactions (user_id, type, amount, status, reference, created_at) 
                VALUES (?, 'win', ?, 'completed', ?, NOW())
            ");
            $reference = 'WIN_' . $bet['id'];
            $transStmt->bind_param("ids", $user['id'], $winAmount, $reference);
            $transStmt->execute();
            
            $conn->commit();
            
            echo json_encode([
                'success' => true,
                'message' => 'Cashed out successfully',
                'win_amount' => $winAmount,
                'new_balance' => $newBalance,
                'multiplier' => $multiplier
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Failed to cashout: ' . $e->getMessage()]);
        }
        break;
        
    case 'round_ended':
        $roundId = $input['round_id'] ?? '';
        $crashPoint = floatval($input['crash_point'] ?? 0);
        
        if (!$roundId || $crashPoint <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid round data']);
            exit();
        }
        
        // Mark all active bets for this round as lost
        $updateStmt = $conn->prepare("
            UPDATE bets 
            SET status = 'lost' 
            WHERE round_id = ? AND status = 'active'
        ");
        $updateStmt->bind_param("s", $roundId);
        $updateStmt->execute();
        
        echo json_encode(['success' => true]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>