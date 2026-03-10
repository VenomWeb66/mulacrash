<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

// Start session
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
        $betType = $input['bet_type'] ?? 'demo';
        $roundId = $input['round_id'] ?? 'round_' . time();
        
        // Validate bet amount
        if ($amount < 10) {
            echo json_encode(['success' => false, 'message' => 'Minimum bet is KES 10']);
            exit();
        }
        
        // Check balance
        if ($betType === 'real') {
            if ($amount > $user['balance']) {
                echo json_encode(['success' => false, 'message' => 'Insufficient balance']);
                exit();
            }
        } else {
            if ($amount > $user['demo_balance']) {
                echo json_encode(['success' => false, 'message' => 'Insufficient demo balance']);
                exit();
            }
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Deduct balance
            if ($betType === 'real') {
                $newBalance = $user['balance'] - $amount;
                $updateStmt = $conn->prepare("UPDATE users SET balance = ? WHERE id = ?");
                $updateStmt->bind_param("di", $newBalance, $user['id']);
                $updateStmt->execute();
            } else {
                $newDemoBalance = $user['demo_balance'] - $amount;
                $updateStmt = $conn->prepare("UPDATE users SET demo_balance = ? WHERE id = ?");
                $updateStmt->bind_param("di", $newDemoBalance, $user['id']);
                $updateStmt->execute();
            }
            
            // Insert bet
            $insertStmt = $conn->prepare("
                INSERT INTO bets (user_id, round_id, bet_amount, auto_cashout, status, bet_type) 
                VALUES (?, ?, ?, ?, 'active', ?)
            ");
            $insertStmt->bind_param("isddss", $user['id'], $roundId, $amount, $autoCashout, $betType);
            $insertStmt->execute();
            $betId = $conn->insert_id;
            
            // Insert transaction
            $transStmt = $conn->prepare("
                INSERT INTO transactions (user_id, type, amount, status, reference) 
                VALUES (?, 'bet', ?, 'completed', ?)
            ");
            $reference = 'BET_' . $betId;
            $transStmt->bind_param("ids", $user['id'], $amount, $reference);
            $transStmt->execute();
            
            $conn->commit();
            
            // Get updated balances
            $balanceStmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ?");
            $balanceStmt->bind_param("i", $user['id']);
            $balanceStmt->execute();
            $balances = $balanceStmt->get_result()->fetch_assoc();
            
            echo json_encode([
                'success' => true,
                'message' => 'Bet placed successfully',
                'bet_id' => $betId,
                'balances' => [
                    'real' => floatval($balances['balance']),
                    'demo' => floatval($balances['demo_balance'])
                ]
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        break;
        
    case 'cashout':
        $betId = intval($input['bet_id'] ?? 0);
        $multiplier = floatval($input['multiplier'] ?? 0);
        $winAmount = floatval($input['win_amount'] ?? 0);
        
        if (!$betId) {
            echo json_encode(['success' => false, 'message' => 'Invalid bet ID']);
            exit();
        }
        
        // Get bet
        $betStmt = $conn->prepare("
            SELECT b.*, u.balance, u.demo_balance 
            FROM bets b 
            JOIN users u ON b.user_id = u.id 
            WHERE b.id = ? AND b.user_id = ? AND b.status = 'active'
        ");
        $betStmt->bind_param("ii", $betId, $user['id']);
        $betStmt->execute();
        $bet = $betStmt->get_result()->fetch_assoc();
        
        if (!$bet) {
            echo json_encode(['success' => false, 'message' => 'Bet not found']);
            exit();
        }
        
        $conn->begin_transaction();
        
        try {
            // Update bet
            $updateStmt = $conn->prepare("
                UPDATE bets SET status = 'won', cashout_multiplier = ?, win_amount = ? 
                WHERE id = ?
            ");
            $updateStmt->bind_param("ddi", $multiplier, $winAmount, $betId);
            $updateStmt->execute();
            
            // Add winnings
            if ($bet['bet_type'] === 'real') {
                $newBalance = $bet['balance'] + $winAmount;
                $balanceStmt = $conn->prepare("UPDATE users SET balance = ?, total_won = total_won + ? WHERE id = ?");
                $balanceStmt->bind_param("ddi", $newBalance, $winAmount, $user['id']);
                $balanceStmt->execute();
            } else {
                $newDemoBalance = $bet['demo_balance'] + $winAmount;
                $balanceStmt = $conn->prepare("UPDATE users SET demo_balance = ?, total_won = total_won + ? WHERE id = ?");
                $balanceStmt->bind_param("ddi", $newDemoBalance, $winAmount, $user['id']);
                $balanceStmt->execute();
            }
            
            // Insert transaction
            $transStmt = $conn->prepare("
                INSERT INTO transactions (user_id, type, amount, status, reference) 
                VALUES (?, 'win', ?, 'completed', ?)
            ");
            $reference = 'WIN_' . $betId;
            $transStmt->bind_param("ids", $user['id'], $winAmount, $reference);
            $transStmt->execute();
            
            $conn->commit();
            
            // Get updated balances
            $balanceStmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ?");
            $balanceStmt->bind_param("i", $user['id']);
            $balanceStmt->execute();
            $balances = $balanceStmt->get_result()->fetch_assoc();
            
            echo json_encode([
                'success' => true,
                'message' => 'Cashed out successfully',
                'win_amount' => $winAmount,
                'balances' => [
                    'real' => floatval($balances['balance']),
                    'demo' => floatval($balances['demo_balance'])
                ]
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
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
            UPDATE bets SET status = 'lost' 
            WHERE round_id = ? AND status = 'active'
        ");
        $updateStmt->bind_param("s", $roundId);
        $updateStmt->execute();
        
        // Save to round history
        $historyStmt = $conn->prepare("
            INSERT INTO round_history (round_id, crash_point) 
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE crash_point = ?
        ");
        $historyStmt->bind_param("sdd", $roundId, $crashPoint, $crashPoint);
        $historyStmt->execute();
        
        echo json_encode(['success' => true]);
        break;
        
    case 'get_history':
        $result = $conn->query("SELECT crash_point FROM round_history ORDER BY id DESC LIMIT 5");
        $history = [];
        while ($row = $result->fetch_assoc()) {
            $history[] = floatval($row['crash_point']);
        }
        echo json_encode(['success' => true, 'history' => $history]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>