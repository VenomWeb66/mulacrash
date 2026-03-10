<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in using Auth class
if (!Auth::isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

// Get filter from query string
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Build query based on filter
$query = "SELECT b.*, 
    DATE_FORMAT(b.created_at, '%d %b %Y %H:%i') as formatted_date 
    FROM bets b 
    WHERE b.user_id = ?";
$countQuery = "SELECT COUNT(*) as total FROM bets WHERE user_id = ?";

if ($filter == 'won') {
    $query .= " AND (b.status = 'won' OR b.status = 'cashed_out')";
    $countQuery .= " AND (status = 'won' OR status = 'cashed_out')";
} elseif ($filter == 'lost') {
    $query .= " AND b.status = 'lost'";
    $countQuery .= " AND status = 'lost'";
}

$query .= " ORDER BY b.created_at DESC LIMIT ? OFFSET ?";

// Get total count for pagination
$countStmt = $conn->prepare($countQuery);
$countStmt->bind_param("i", $user['id']);
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalRows = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalRows / $limit);

// Get bets for current page
$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $user['id'], $limit, $offset);
$stmt->execute();
$result = $stmt->get_result();
$bets = $result->fetch_all(MYSQLI_ASSOC);

// Get bet statistics
$statsStmt = $conn->prepare("SELECT 
    COUNT(*) as total_bets,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN 1 ELSE 0 END) as won_bets,
    SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END) as lost_bets,
    SUM(bet_amount) as total_bet_amount,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN win_amount ELSE 0 END) as total_won_amount,
    MAX(CASE WHEN status = 'won' OR status = 'cashed_out' THEN cashout_multiplier ELSE 0 END) as highest_multiplier,
    MAX(win_amount) as biggest_win
    FROM bets WHERE user_id = ?");
$statsStmt->bind_param("i", $user['id']);
$statsStmt->execute();
$statsResult = $statsStmt->get_result();
$stats = $statsResult->fetch_assoc();

// Calculate profit/loss
$profit_loss = ($stats['total_won_amount'] ?? 0) - ($stats['total_bet_amount'] ?? 0);
$win_rate = ($stats['total_bets'] > 0) ? round(($stats['won_bets'] / $stats['total_bets']) * 100, 2) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Bet History - MulaCrush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: #0a0c0f;
            color: white;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 10px;
            padding-bottom: 70px;
        }

        .mobile-container {
            max-width: 400px;
            width: 100%;
            background: #0a0c0f;
            border-radius: 30px;
            padding: 15px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .header h1 {
            color: #ffd700;
            font-size: 24px;
        }

        .back-btn {
            color: #8e9aaf;
            text-decoration: none;
            font-size: 13px;
        }

        .back-btn:hover {
            color: #ffd700;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px 15px;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .stat-card.large {
            grid-column: span 2;
            display: flex;
            justify-content: space-around;
            padding: 15px;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 800;
            color: #ffd700;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 11px;
            color: #8e9aaf;
            text-transform: uppercase;
        }

        .stat-positive {
            color: #44ff44;
        }

        .stat-negative {
            color: #ff4444;
        }

        /* Filters */
        .filters {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
            background: #1a1e24;
            padding: 10px;
            border-radius: 40px;
        }

        .filter-btn {
            flex: 1;
            padding: 10px;
            background: transparent;
            border: none;
            color: #8e9aaf;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            border-radius: 30px;
            transition: all 0.2s;
            text-decoration: none;
            text-align: center;
        }

        .filter-btn.active {
            background: #ffd700;
            color: #000;
        }

        /* Bet Items */
        .bets-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 20px;
            max-height: 450px;
            overflow-y: auto;
            padding-right: 5px;
        }

        .bets-list::-webkit-scrollbar {
            width: 4px;
        }

        .bets-list::-webkit-scrollbar-track {
            background: #1a1e24;
            border-radius: 10px;
        }

        .bets-list::-webkit-scrollbar-thumb {
            background: #ffd700;
            border-radius: 10px;
        }

        .bet-item {
            background: #1a1e24;
            border-radius: 30px;
            padding: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid rgba(255,215,0,0.1);
            transition: all 0.2s;
        }

        .bet-item.won {
            border-left: 4px solid #44ff44;
        }

        .bet-item.lost {
            border-left: 4px solid #ff4444;
        }

        .bet-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .bet-amount {
            font-size: 16px;
            font-weight: 700;
            color: #ffd700;
        }

        .bet-multiplier {
            font-size: 13px;
            color: #8e9aaf;
        }

        .bet-multiplier span {
            color: #44ff44;
            font-weight: 600;
        }

        .bet-date {
            font-size: 10px;
            color: #5a6a7a;
        }

        .bet-result {
            text-align: right;
        }

        .win-amount {
            font-size: 18px;
            font-weight: 800;
            color: #44ff44;
        }

        .loss-amount {
            font-size: 14px;
            color: #ff4444;
            font-weight: 600;
        }

        .bet-status {
            font-size: 11px;
            padding: 4px 12px;
            border-radius: 20px;
            display: inline-block;
            margin-top: 5px;
        }

        .status-won {
            background: rgba(68, 255, 68, 0.2);
            color: #44ff44;
            border: 1px solid #44ff44;
        }

        .status-lost {
            background: rgba(255, 68, 68, 0.2);
            color: #ff4444;
            border: 1px solid #ff4444;
        }

        .status-cashed_out {
            background: rgba(255, 215, 0, 0.2);
            color: #ffd700;
            border: 1px solid #ffd700;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 20px;
        }

        .page-btn {
            background: #1a1e24;
            color: white;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.2s;
        }

        .page-btn:hover {
            background: #ffd700;
            color: #000;
        }

        .page-btn.disabled {
            opacity: 0.5;
            pointer-events: none;
        }

        .page-info {
            color: #8e9aaf;
            font-size: 13px;
            padding: 8px 0;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            background: #1a1e24;
            border-radius: 40px;
        }

        .empty-icon {
            font-size: 50px;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .empty-title {
            color: #ffd700;
            font-size: 18px;
            margin-bottom: 10px;
        }

        .empty-text {
            color: #8e9aaf;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .play-btn {
            background: #ffd700;
            color: #000;
            text-decoration: none;
            padding: 12px 30px;
            border-radius: 40px;
            font-weight: 700;
            display: inline-block;
        }

        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #1a1e24;
            display: flex;
            justify-content: space-around;
            padding: 8px 0 12px;
            border-top: 1px solid #2a2f3a;
            max-width: 400px;
            margin: 0 auto;
            border-radius: 40px 40px 0 0;
        }

        .nav-item {
            color: #8e9aaf;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
            font-size: 11px;
        }

        .nav-item.active {
            color: #ffd700;
        }

        .nav-icon {
            font-size: 20px;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            color: #4a4a5a;
            font-size: 11px;
        }
    </style>
</head>
<body>
    <div class="mobile-container">
        <!-- Header -->
        <div class="header">
            <h1>📊 BET HISTORY</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <?php if (empty($bets) && $page == 1): ?>
            <!-- Empty State -->
            <div class="empty-state">
                <div class="empty-icon">🎲</div>
                <div class="empty-title">No Bets Yet</div>
                <div class="empty-text">Start playing and your bet history will appear here</div>
                <a href="index.php" class="play-btn">PLAY NOW</a>
            </div>
        <?php else: ?>
            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $stats['total_bets'] ?? 0; ?></div>
                    <div class="stat-label">Total Bets</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $win_rate; ?>%</div>
                    <div class="stat-label">Win Rate</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">KES <?php echo number_format($stats['total_bet_amount'] ?? 0, 2); ?></div>
                    <div class="stat-label">Total Wagered</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">KES <?php echo number_format($stats['total_won_amount'] ?? 0, 2); ?></div>
                    <div class="stat-label">Total Won</div>
                </div>
            </div>

            <!-- Profit/Loss Card -->
            <div class="stat-card large" style="margin-bottom: 20px;">
                <div>
                    <div class="stat-value <?php echo $profit_loss >= 0 ? 'stat-positive' : 'stat-negative'; ?>">
                        <?php echo $profit_loss >= 0 ? '+' : '-'; ?> KES <?php echo number_format(abs($profit_loss), 2); ?>
                    </div>
                    <div class="stat-label">Profit / Loss</div>
                </div>
                <div>
                    <div class="stat-value"><?php echo $stats['won_bets'] ?? 0; ?> / <?php echo $stats['lost_bets'] ?? 0; ?></div>
                    <div class="stat-label">Won/Lost</div>
                </div>
                <?php if ($stats['highest_multiplier'] > 0): ?>
                <div>
                    <div class="stat-value"><?php echo number_format($stats['highest_multiplier'], 2); ?>x</div>
                    <div class="stat-label">Best Multiplier</div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Filters -->
            <div class="filters">
                <a href="?filter=all" class="filter-btn <?php echo $filter == 'all' ? 'active' : ''; ?>">ALL</a>
                <a href="?filter=won" class="filter-btn <?php echo $filter == 'won' ? 'active' : ''; ?>">WON</a>
                <a href="?filter=lost" class="filter-btn <?php echo $filter == 'lost' ? 'active' : ''; ?>">LOST</a>
            </div>

            <!-- Bets List -->
            <div class="bets-list" id="betsList">
                <?php foreach ($bets as $bet): 
                    $isWon = ($bet['status'] == 'won' || $bet['status'] == 'cashed_out');
                ?>
                <div class="bet-item <?php echo $isWon ? 'won' : 'lost'; ?>">
                    <div class="bet-info">
                        <span class="bet-amount">KES <?php echo number_format($bet['bet_amount'], 2); ?></span>
                        <span class="bet-multiplier">
                            Multiplier: 
                            <?php if ($bet['cashout_multiplier']): ?>
                                <span><?php echo number_format($bet['cashout_multiplier'], 2); ?>x</span>
                            <?php else: ?>
                                <span style="color: #ff4444;">Crashed</span>
                            <?php endif; ?>
                        </span>
                        <span class="bet-date"><?php echo $bet['formatted_date']; ?></span>
                    </div>
                    <div class="bet-result">
                        <?php if ($isWon): ?>
                            <span class="win-amount">+KES <?php echo number_format($bet['win_amount'] ?? 0, 2); ?></span>
                            <span class="bet-status status-<?php echo $bet['status']; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $bet['status'])); ?>
                            </span>
                        <?php else: ?>
                            <span class="loss-amount">-KES <?php echo number_format($bet['bet_amount'], 2); ?></span>
                            <span class="bet-status status-lost">LOST</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <a href="?filter=<?php echo $filter; ?>&page=<?php echo max(1, $page-1); ?>" class="page-btn <?php echo $page <= 1 ? 'disabled' : ''; ?>">← Prev</a>
                <span class="page-info">Page <?php echo $page; ?> of <?php echo $totalPages; ?></span>
                <a href="?filter=<?php echo $filter; ?>&page=<?php echo min($totalPages, $page+1); ?>" class="page-btn <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">Next →</a>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Bottom Navigation -->
    <nav class="bottom-nav">
        <a href="index.php" class="nav-item">
            <span class="nav-icon">🎮</span>
            <span>Game</span>
        </a>
        <a href="bets.php" class="nav-item active">
            <span class="nav-icon">📊</span>
            <span>Bets</span>
        </a>
        <a href="wallet.php" class="nav-item">
            <span class="nav-icon">👛</span>
            <span>Wallet</span>
        </a>
        <a href="menu.php" class="nav-item">
            <span class="nav-icon">☰</span>
            <span>Menu</span>
        </a>
    </nav>
</body>
</html>