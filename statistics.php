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

// Get overall statistics
$statsStmt = $conn->prepare("SELECT 
    COUNT(*) as total_bets,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN 1 ELSE 0 END) as won_bets,
    SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END) as lost_bets,
    SUM(bet_amount) as total_bet_amount,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN win_amount ELSE 0 END) as total_won_amount,
    MAX(CASE WHEN status = 'won' OR status = 'cashed_out' THEN cashout_multiplier ELSE 0 END) as highest_multiplier,
    MAX(win_amount) as biggest_win,
    MIN(CASE WHEN status = 'won' OR status = 'cashed_out' THEN cashout_multiplier ELSE NULL END) as smallest_win,
    AVG(CASE WHEN status = 'won' OR status = 'cashed_out' THEN cashout_multiplier ELSE NULL END) as avg_win_multiplier
    FROM bets WHERE user_id = ?");
$statsStmt->bind_param("i", $user['id']);
$statsStmt->execute();
$statsResult = $statsStmt->get_result();
$stats = $statsResult->fetch_assoc();

// Calculate profit/loss
$profit_loss = ($stats['total_won_amount'] ?? 0) - ($stats['total_bet_amount'] ?? 0);
$win_rate = ($stats['total_bets'] > 0) ? round(($stats['won_bets'] / $stats['total_bets']) * 100, 2) : 0;
$roi = ($stats['total_bet_amount'] > 0) ? round(($profit_loss / $stats['total_bet_amount']) * 100, 2) : 0;

// Get monthly statistics for chart
$monthlyStmt = $conn->prepare("SELECT 
    DATE_FORMAT(created_at, '%Y-%m') as month,
    COUNT(*) as bet_count,
    SUM(bet_amount) as total_bet,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN win_amount ELSE 0 END) as total_win,
    (SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN win_amount ELSE 0 END) - SUM(bet_amount)) as profit
    FROM bets 
    WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month DESC");
$monthlyStmt->bind_param("i", $user['id']);
$monthlyStmt->execute();
$monthlyResult = $monthlyStmt->get_result();
$monthlyData = $monthlyResult->fetch_all(MYSQLI_ASSOC);

// Get favorite bet amounts
$favStmt = $conn->prepare("SELECT 
    bet_amount,
    COUNT(*) as frequency
    FROM bets 
    WHERE user_id = ?
    GROUP BY bet_amount
    ORDER BY frequency DESC
    LIMIT 5");
$favStmt->bind_param("i", $user['id']);
$favStmt->execute();
$favResult = $favStmt->get_result();
$favoriteAmounts = $favResult->fetch_all(MYSQLI_ASSOC);

// Get best days
$bestDaysStmt = $conn->prepare("SELECT 
    DATE(created_at) as bet_date,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN win_amount ELSE 0 END) - SUM(bet_amount) as daily_profit,
    COUNT(*) as bets_count
    FROM bets 
    WHERE user_id = ?
    GROUP BY DATE(created_at)
    HAVING daily_profit > 0
    ORDER BY daily_profit DESC
    LIMIT 5");
$bestDaysStmt->bind_param("i", $user['id']);
$bestDaysStmt->execute();
$bestDaysResult = $bestDaysStmt->get_result();
$bestDays = $bestDaysResult->fetch_all(MYSQLI_ASSOC);

// Get worst days
$worstDaysStmt = $conn->prepare("SELECT 
    DATE(created_at) as bet_date,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN win_amount ELSE 0 END) - SUM(bet_amount) as daily_profit,
    COUNT(*) as bets_count
    FROM bets 
    WHERE user_id = ?
    GROUP BY DATE(created_at)
    HAVING daily_profit < 0
    ORDER BY daily_profit ASC
    LIMIT 5");
$worstDaysStmt->bind_param("i", $user['id']);
$worstDaysStmt->execute();
$worstDaysResult = $worstDaysStmt->get_result();
$worstDays = $worstDaysResult->fetch_all(MYSQLI_ASSOC);

// Get multiplier distribution
$multiplierStmt = $conn->prepare("SELECT 
    CASE 
        WHEN cashout_multiplier < 2 THEN '1-2x'
        WHEN cashout_multiplier < 5 THEN '2-5x'
        WHEN cashout_multiplier < 10 THEN '5-10x'
        WHEN cashout_multiplier < 20 THEN '10-20x'
        ELSE '20x+'
    END as multiplier_range,
    COUNT(*) as count
    FROM bets 
    WHERE user_id = ? AND status IN ('won', 'cashed_out')
    GROUP BY multiplier_range
    ORDER BY multiplier_range");
$multiplierStmt->bind_param("i", $user['id']);
$multiplierStmt->execute();
$multiplierResult = $multiplierStmt->get_result();
$multiplierData = $multiplierResult->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>My Statistics - MulaCrush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        /* Section Title */
        .section-title {
            color: #ffd700;
            font-size: 18px;
            margin: 20px 0 15px;
        }

        /* Chart Container */
        .chart-container {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.1);
        }

        /* Achievement Cards */
        .achievement-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }

        .achievement-card {
            background: #1a1e24;
            border-radius: 30px;
            padding: 15px;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .achievement-icon {
            font-size: 30px;
            margin-bottom: 10px;
        }

        .achievement-value {
            font-size: 20px;
            font-weight: 700;
            color: #ffd700;
        }

        .achievement-label {
            font-size: 11px;
            color: #8e9aaf;
        }

        /* Tables */
        .data-table {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .table-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #2a2f3a;
        }

        .table-row:last-child {
            border-bottom: none;
        }

        .table-label {
            color: #8e9aaf;
            font-size: 14px;
        }

        .table-value {
            color: #ffd700;
            font-weight: 600;
            font-size: 14px;
        }

        .table-positive {
            color: #44ff44;
        }

        .table-negative {
            color: #ff4444;
        }

        .table-date {
            color: #8e9aaf;
            font-size: 12px;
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
    </style>
</head>
<body>
    <div class="mobile-container">
        <!-- Header -->
        <div class="header">
            <h1>📈 MY STATISTICS</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <?php if (($stats['total_bets'] ?? 0) == 0): ?>
            <!-- Empty State -->
            <div class="empty-state">
                <div class="empty-icon">📊</div>
                <div class="empty-title">No Statistics Yet</div>
                <div class="empty-text">Start playing to see your detailed statistics</div>
                <a href="index.php" class="play-btn">PLAY NOW</a>
            </div>
        <?php else: ?>
            <!-- Key Stats Cards -->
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
                    <div class="stat-label">Net Profit/Loss</div>
                </div>
                <div>
                    <div class="stat-value <?php echo $roi >= 0 ? 'stat-positive' : 'stat-negative'; ?>">
                        <?php echo $roi; ?>%
                    </div>
                    <div class="stat-label">ROI</div>
                </div>
                <div>
                    <div class="stat-value"><?php echo $stats['won_bets'] ?? 0; ?> / <?php echo $stats['lost_bets'] ?? 0; ?></div>
                    <div class="stat-label">Won/Lost</div>
                </div>
            </div>

            <!-- Achievement Cards -->
            <h2 class="section-title">🏆 ACHIEVEMENTS</h2>
            <div class="achievement-grid">
                <div class="achievement-card">
                    <div class="achievement-icon">💰</div>
                    <div class="achievement-value">KES <?php echo number_format($stats['biggest_win'] ?? 0, 2); ?></div>
                    <div class="achievement-label">Biggest Win</div>
                </div>
                <div class="achievement-card">
                    <div class="achievement-icon">⚡</div>
                    <div class="achievement-value"><?php echo number_format($stats['highest_multiplier'] ?? 0, 2); ?>x</div>
                    <div class="achievement-label">Highest Multiplier</div>
                </div>
                <div class="achievement-card">
                    <div class="achievement-icon">📊</div>
                    <div class="achievement-value"><?php echo number_format($stats['avg_win_multiplier'] ?? 0, 2); ?>x</div>
                    <div class="achievement-label">Avg Win Multiplier</div>
                </div>
                <div class="achievement-card">
                    <div class="achievement-icon">🎯</div>
                    <div class="achievement-value"><?php echo number_format($stats['smallest_win'] ?? 0, 2); ?>x</div>
                    <div class="achievement-label">Smallest Win</div>
                </div>
            </div>

            <!-- Monthly Performance Chart -->
            <?php if (!empty($monthlyData)): ?>
            <h2 class="section-title">📅 MONTHLY PERFORMANCE</h2>
            <div class="chart-container">
                <canvas id="monthlyChart" style="width:100%; height:200px;"></canvas>
            </div>
            <?php endif; ?>

            <!-- Favorite Bet Amounts -->
            <?php if (!empty($favoriteAmounts)): ?>
            <h2 class="section-title">⭐ FAVORITE BET AMOUNTS</h2>
            <div class="data-table">
                <?php foreach ($favoriteAmounts as $fav): ?>
                <div class="table-row">
                    <span class="table-label">KES <?php echo number_format($fav['bet_amount'], 2); ?></span>
                    <span class="table-value"><?php echo $fav['frequency']; ?> times</span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Best Days -->
            <?php if (!empty($bestDays)): ?>
            <h2 class="section-title">🌟 BEST PERFORMANCE DAYS</h2>
            <div class="data-table">
                <?php foreach ($bestDays as $day): ?>
                <div class="table-row">
                    <div>
                        <div class="table-label"><?php echo date('d M Y', strtotime($day['bet_date'])); ?></div>
                        <div class="table-date"><?php echo $day['bets_count']; ?> bets</div>
                    </div>
                    <span class="table-value table-positive">+KES <?php echo number_format($day['daily_profit'], 2); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Worst Days -->
            <?php if (!empty($worstDays)): ?>
            <h2 class="section-title">⚠️ TOUGHEST DAYS</h2>
            <div class="data-table">
                <?php foreach ($worstDays as $day): ?>
                <div class="table-row">
                    <div>
                        <div class="table-label"><?php echo date('d M Y', strtotime($day['bet_date'])); ?></div>
                        <div class="table-date"><?php echo $day['bets_count']; ?> bets</div>
                    </div>
                    <span class="table-value table-negative">-KES <?php echo number_format(abs($day['daily_profit']), 2); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Multiplier Distribution -->
            <?php if (!empty($multiplierData)): ?>
            <h2 class="section-title">📊 WINNING MULTIPLIERS</h2>
            <div class="chart-container">
                <canvas id="multiplierChart" style="width:100%; height:200px;"></canvas>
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
        <a href="bets.php" class="nav-item">
            <span class="nav-icon">📊</span>
            <span>Bets</span>
        </a>
        <a href="wallet.php" class="nav-item">
            <span class="nav-icon">👛</span>
            <span>Wallet</span>
        </a>
        <a href="menu.php" class="nav-item active">
            <span class="nav-icon">☰</span>
            <span>Menu</span>
        </a>
    </nav>

    <?php if (!empty($monthlyData) || !empty($multiplierData)): ?>
    <script>
        <?php if (!empty($monthlyData)): ?>
        // Monthly Performance Chart
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        new Chart(monthlyCtx, {
            type: 'line',
            data: {
                labels: [<?php foreach (array_reverse($monthlyData) as $m): ?> '<?php echo date('M Y', strtotime($m['month'].'-01')); ?>', <?php endforeach; ?>],
                datasets: [{
                    label: 'Profit/Loss (KES)',
                    data: [<?php foreach (array_reverse($monthlyData) as $m): ?> <?php echo $m['profit']; ?>, <?php endforeach; ?>],
                    borderColor: '#ffd700',
                    backgroundColor: 'rgba(255, 215, 0, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        grid: {
                            color: 'rgba(255,255,255,0.1)'
                        },
                        ticks: {
                            color: '#8e9aaf'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: '#8e9aaf'
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        <?php if (!empty($multiplierData)): ?>
        // Multiplier Distribution Chart
        const multiplierCtx = document.getElementById('multiplierChart').getContext('2d');
        new Chart(multiplierCtx, {
            type: 'doughnut',
            data: {
                labels: [<?php foreach ($multiplierData as $m): ?> '<?php echo $m['multiplier_range']; ?>', <?php endforeach; ?>],
                datasets: [{
                    data: [<?php foreach ($multiplierData as $m): ?> <?php echo $m['count']; ?>, <?php endforeach; ?>],
                    backgroundColor: [
                        '#ffd700',
                        '#44ff44',
                        '#ffaa00',
                        '#ff4444',
                        '#aa88ff'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#8e9aaf',
                            font: {
                                size: 10
                            }
                        }
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
    <?php endif; ?>
</body>
</html>