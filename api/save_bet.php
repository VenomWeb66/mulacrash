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
        
        // Check balance based on bet type
        if ($betType === 'real') {
            if ($amount > $user['balance']) {
                echo json_encode(['success' => false, 'message' => 'Insufficient real balance']);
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
            // Deduct from appropriate balance
            if ($betType === 'real') {
                $newBalance = $user['balance'] - $amount;
                $updateStmt = $conn->prepare("UPDATE users SET balance = ? WHERE id = ?");
                $updateStmt->bind_param("di", $newBalance, $user['id']);
                $updateStmt->execute();
                
                // Update total bets
                $totalStmt = $conn->prepare("UPDATE users SET total_bets = total_bets + ? WHERE id = ?");
                $totalStmt->bind_param("di", $amount, $user['id']);
                $totalStmt->execute();
            } else {
                $newDemoBalance = $user['demo_balance'] - $amount;
                $updateStmt = $conn->prepare("UPDATE users SET demo_balance = ? WHERE id = ?");
                $updateStmt->bind_param("di", $newDemoBalance, $user['id']);
                $updateStmt->execute();
            }
            
            // Insert bet record
            $insertStmt = $conn->prepare("
                INSERT INTO bets (user_id, round_id, bet_amount, auto_cashout, status, bet_type) 
                VALUES (?, ?, ?, ?, 'active', ?)
            ");
            $insertStmt->bind_param("isddss", $user['id'], $roundId, $amount, $autoCashout, $betType);
            $insertStmt->execute();
            
            $betId = $conn->insert_id;
            
            // Insert transaction record
            $transStmt = $conn->prepare("
                INSERT INTO transactions (user_id, type, amount, status, reference) 
                VALUES (?, 'bet', ?, 'completed', ?)
            ");
            $reference = 'BET_' . $betId;
            $transStmt->bind_param("ids", $user['id'], $amount, $reference);
            $transStmt->execute();
            
            $conn->commit();
            
            // Get updated user data
            $userStmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ?");
            $userStmt->bind_param("i", $user['id']);
            $userStmt->execute();
            $updatedUser = $userStmt->get_result()->fetch_assoc();
            
            echo json_encode([
                'success' => true,
                'message' => 'Bet placed successfully',
                'bet_id' => $betId,
                'bet' => [
                    'id' => $betId,
                    'amount' => $amount,
                    'type' => $betType,
                    'auto_cashout' => $autoCashout
                ],
                'balances' => [
                    'real' => floatval($updatedUser['balance']),
                    'demo' => floatval($updatedUser['demo_balance'])
                ]
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Failed to place bet: ' . $e->getMessage()]);
        }
        break;
        
    case 'cashout':
        $betId = intval($input['bet_id'] ?? 0);
        $multiplier = floatval($input['multiplier'] ?? 0);
        $winAmount = floatval($input['win_amount'] ?? 0);
        
        if (!$betId || $multiplier <= 0 || $winAmount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid cashout data']);
            exit();
        }
        
        // Get the bet
        $betStmt = $conn->prepare("
            SELECT b.*, u.balance, u.demo_balance 
            FROM bets b 
            JOIN users u ON b.user_id = u.id 
            WHERE b.id = ? AND b.user_id = ? AND b.status = 'active'
        ");
        $betStmt->bind_param("ii", $betId, $user['id']);
        $betStmt->execute();
        $betResult = $betStmt->get_result();
        $bet = $betResult->fetch_assoc();
        
        if (!$bet) {
            echo json_encode(['success' => false, 'message' => 'Bet not found or already cashed out']);
            exit();
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Update bet record
            $updateStmt = $conn->prepare("
                UPDATE bets 
                SET status = 'won', cashout_multiplier = ?, win_amount = ? 
                WHERE id = ?
            ");
            $updateStmt->bind_param("ddi", $multiplier, $winAmount, $betId);
            $updateStmt->execute();
            
            // Add winnings to appropriate balance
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
            
            // Insert transaction record
            $transStmt = $conn->prepare("
                INSERT INTO transactions (user_id, type, amount, status, reference) 
                VALUES (?, 'win', ?, 'completed', ?)
            ");
            $reference = 'WIN_' . $betId;
            $transStmt->bind_param("ids", $user['id'], $winAmount, $reference);
            $transStmt->execute();
            
            $conn->commit();
            
            // Get updated user data
            $userStmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ?");
            $userStmt->bind_param("i", $user['id']);
            $userStmt->execute();
            $updatedUser = $userStmt->get_result()->fetch_assoc();
            
            echo json_encode([
                'success' => true,
                'message' => 'Cashed out successfully',
                'win_amount' => $winAmount,
                'multiplier' => $multiplier,
                'balances' => [
                    'real' => floatval($updatedUser['balance']),
                    'demo' => floatval($updatedUser['demo_balance'])
                ]
            ]);
            
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Failed to cashout: ' . $e->getMessage()]);
        }
        break;
        
    case 'get_bets':
        $stmt = $conn->prepare("
            SELECT * FROM bets 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT 50
        ");
        $stmt->bind_param("i", $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $bets = $result->fetch_all(MYSQLI_ASSOC);
        
        echo json_encode([
            'success' => true,
            'bets' => $bets
        ]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>