<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

if (!Auth::isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 10);
    $betType = $_POST['bet_type'] ?? 'demo';
    $roundId = 'test_' . time();
    
    // Check balance
    if ($betType === 'real') {
        if ($amount > $user['balance']) {
            $error = 'Insufficient real balance';
        }
    } else {
        if ($amount > $user['demo_balance']) {
            $error = 'Insufficient demo balance';
        }
    }
    
    if (!$error) {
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
                INSERT INTO bets (user_id, round_id, bet_amount, status, bet_type) 
                VALUES (?, ?, ?, 'active', ?)
            ");
            $insertStmt->bind_param("isds", $user['id'], $roundId, $amount, $betType);
            $insertStmt->execute();
            $betId = $conn->insert_id;
            
            $conn->commit();
            $message = "Bet placed successfully! Bet ID: $betId";
            
            // Refresh user data
            $userStmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
            $userStmt->bind_param("i", $user['id']);
            $userStmt->execute();
            $user = $userStmt->get_result()->fetch_assoc();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Place Bet</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: #0a0c0f;
            color: white;
            padding: 20px;
        }
        .container {
            max-width: 400px;
            margin: 0 auto;
            background: #1a1e24;
            border-radius: 20px;
            padding: 30px;
            border: 1px solid #ffd700;
        }
        h1 {
            color: #ffd700;
            text-align: center;
            margin-bottom: 30px;
        }
        .balance {
            background: #0f0f1f;
            border-radius: 15px;
            padding: 15px;
            margin-bottom: 20px;
            text-align: center;
        }
        .balance-item {
            display: flex;
            justify-content: space-between;
            margin: 10px 0;
            font-size: 16px;
        }
        .real { color: #00c853; }
        .demo { color: #ffd700; }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            color: #8e9aaf;
        }
        input, select {
            width: 100%;
            padding: 12px;
            background: #0f0f1f;
            border: 1px solid #2a2f3a;
            border-radius: 10px;
            color: white;
            font-size: 16px;
        }
        button {
            width: 100%;
            padding: 15px;
            background: #ffd700;
            color: #000;
            border: none;
            border-radius: 10px;
            font-weight: bold;
            font-size: 16px;
            cursor: pointer;
            margin-top: 10px;
        }
        .message {
            background: #1a4a1a;
            border: 1px solid #44ff44;
            color: #44ff44;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }
        .error {
            background: #4a1a1a;
            border: 1px solid #ff4444;
            color: #ff4444;
            padding: 12px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }
        .back-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #ffd700;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>💰 TEST PLACE BET</h1>
        
        <?php if ($message): ?>
            <div class="message">✅ <?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="error">❌ <?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="balance">
            <div class="balance-item">
                <span>💰 Real Balance:</span>
                <span class="real">KES <?php echo number_format($user['balance'], 2); ?></span>
            </div>
            <div class="balance-item">
                <span>🎮 Demo Balance:</span>
                <span class="demo">KES <?php echo number_format($user['demo_balance'], 2); ?></span>
            </div>
        </div>
        
        <form method="POST">
            <div class="form-group">
                <label>Bet Amount (KES)</label>
                <input type="number" name="amount" value="10" min="10" step="10" required>
            </div>
            
            <div class="form-group">
                <label>Bet Type</label>
                <select name="bet_type">
                    <option value="demo">🎮 Demo Balance</option>
                    <option value="real">💰 Real Balance</option>
                </select>
            </div>
            
            <button type="submit">PLACE TEST BET</button>
        </form>
        
        <a href="test_bets.php" class="back-link">← View All Bets</a>
        <a href="game.php" class="back-link" style="margin-top: 10px;">← Back to Game</a>
    </div>
</body>
</html>