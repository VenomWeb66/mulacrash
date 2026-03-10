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

// Get all bets for this user
$stmt = $conn->prepare("
    SELECT b.*, DATE_FORMAT(b.created_at, '%Y-%m-%d %H:%i:%s') as formatted_date 
    FROM bets b 
    WHERE b.user_id = ? 
    ORDER BY b.created_at DESC
");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$bets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get stats
$statsStmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_bets,
        SUM(CASE WHEN status = 'won' THEN 1 ELSE 0 END) as won_bets,
        SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END) as lost_bets,
        SUM(bet_amount) as total_bet_amount,
        SUM(win_amount) as total_won_amount
    FROM bets WHERE user_id = ?
");
$statsStmt->bind_param("i", $user['id']);
$statsStmt->execute();
$stats = $statsStmt->get_result()->fetch_assoc();

$profit_loss = ($stats['total_won_amount'] ?? 0) - ($stats['total_bet_amount'] ?? 0);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Bets - MulaCrush</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: #0a0c0f;
            color: white;
            padding: 20px;
            margin: 0;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
        }
        h1 {
            color: #ffd700;
            text-align: center;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin: 30px 0;
        }
        .stat-card {
            background: #1a1e24;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            border: 1px solid #ffd700;
        }
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #ffd700;
        }
        .stat-label {
            font-size: 12px;
            color: #8e9aaf;
            margin-top: 5px;
        }
        .profit {
            color: #44ff44;
        }
        .loss {
            color: #ff4444;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: #1a1e24;
            border-radius: 15px;
            overflow: hidden;
        }
        th {
            background: #ffd700;
            color: #000;
            padding: 12px;
            font-size: 14px;
        }
        td {
            padding: 12px;
            text-align: center;
            border-bottom: 1px solid #2a2f3a;
        }
        tr:hover {
            background: #2a2f3a;
        }
        .status-won {
            color: #44ff44;
            font-weight: bold;
        }
        .status-lost {
            color: #ff4444;
            font-weight: bold;
        }
        .status-active {
            color: #ffd700;
            font-weight: bold;
        }
        .back-btn {
            display: inline-block;
            margin-top: 20px;
            padding: 10px 20px;
            background: #ffd700;
            color: #000;
            text-decoration: none;
            border-radius: 30px;
            font-weight: bold;
        }
        .empty {
            text-align: center;
            padding: 50px;
            background: #1a1e24;
            border-radius: 15px;
            margin-top: 20px;
        }
        .empty h2 {
            color: #ffd700;
            margin-bottom: 10px;
        }
        .empty p {
            color: #8e9aaf;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🎮 MULA CRUSH - BET TEST</h1>
        
        <div class="stats">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total_bets'] ?? 0; ?></div>
                <div class="stat-label">Total Bets</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['won_bets'] ?? 0; ?></div>
                <div class="stat-label">Won</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['lost_bets'] ?? 0; ?></div>
                <div class="stat-label">Lost</div>
            </div>
            <div class="stat-card">
                <div class="stat-value <?php echo $profit_loss >= 0 ? 'profit' : 'loss'; ?>">
                    KES <?php echo number_format(abs($profit_loss), 2); ?>
                </div>
                <div class="stat-label"><?php echo $profit_loss >= 0 ? 'Profit' : 'Loss'; ?></div>
            </div>
        </div>
        
        <?php if (empty($bets)): ?>
            <div class="empty">
                <h2>No Bets Found</h2>
                <p>Go to the game and place some bets to see them here</p>
                <a href="game.php" class="back-btn">PLAY NOW</a>
            </div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Type</th>
                        <th>Amount</th>
                        <th>Multiplier</th>
                        <th>Win Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bets as $bet): ?>
                    <tr>
                        <td>#<?php echo $bet['id']; ?></td>
                        <td><?php echo strtoupper($bet['bet_type']); ?></td>
                        <td>KES <?php echo number_format($bet['bet_amount'], 2); ?></td>
                        <td><?php echo $bet['cashout_multiplier'] ? number_format($bet['cashout_multiplier'], 2) . 'x' : '-'; ?></td>
                        <td><?php echo $bet['win_amount'] ? 'KES ' . number_format($bet['win_amount'], 2) : '-'; ?></td>
                        <td class="status-<?php echo $bet['status']; ?>">
                            <?php echo strtoupper($bet['status']); ?>
                        </td>
                        <td><?php echo $bet['formatted_date']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
        <div style="text-align: center; margin-top: 30px;">
            <a href="game.php" class="back-btn">← Back to Game</a>
            <a href="test_place_bet.php" class="back-btn" style="background: #00c853; margin-left: 10px;">Test Place Bet</a>
        </div>
    </div>
</body>
</html>