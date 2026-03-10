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

// Get unread notification count
$stmt = $conn->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$unread_count = $result->fetch_assoc()['unread'];

// Get user stats
$stmt = $conn->prepare("SELECT 
    COUNT(*) as total_referrals,
    COALESCE(SUM(CASE WHEN status = 'paid' THEN reward_amount ELSE 0 END), 0) as total_earnings,
    COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) as pending_referrals
    FROM referrals WHERE referrer_id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$referral_stats = $result->fetch_assoc();

// Get pending withdrawal count
$stmt = $conn->prepare("SELECT COUNT(*) as pending_withdrawals FROM withdrawals WHERE user_id = ? AND status = 'pending'");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$pending_withdrawals = $result->fetch_assoc()['pending_withdrawals'];

// Get recent activity
$stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$last_transaction = $result->fetch_assoc();

// Get account age
$account_created = new DateTime($user['created_at']);
$now = new DateTime();
$account_age = $account_created->diff($now)->days;

// Check for active promotions
$promoResult = $conn->query("SELECT COUNT(*) as active FROM promo_codes WHERE is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE())");
$promoRow = $promoResult->fetch_assoc();
$active_promos_count = $promoRow['active'];

// Check if user has active promo in session
$has_active_promo = isset($_SESSION['active_promo']) ? true : false;

// Get user balance
$balance = $user['balance'] ?? 0;
$demoBalance = $user['demo_balance'] ?? 500;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Menu - MulaCrush</title>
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

        /* Header */
        .menu-header {
            text-align: center;
            margin-bottom: 20px;
        }

        .menu-header h1 {
            color: #ffd700;
            font-size: 28px;
            margin-bottom: 5px;
        }

        .menu-header p {
            color: #8e9aaf;
            font-size: 14px;
        }

        /* User Info Card */
        .user-info-card {
            background: linear-gradient(135deg, #1a1e24, #252b38);
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.2);
            position: relative;
            overflow: hidden;
        }

        .user-info-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, rgba(255,215,0,0.1) 0%, transparent 70%);
            border-radius: 50%;
        }

        .user-info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .user-avatar {
            width: 50px;
            height: 50px;
            background: #ffd700;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            font-weight: 800;
            color: #000;
        }

        .user-details {
            flex: 1;
            margin-left: 15px;
        }

        .user-name {
            font-size: 18px;
            font-weight: 700;
            color: #ffd700;
        }

        .user-phone {
            font-size: 12px;
            color: #8e9aaf;
        }

        .user-badge {
            background: rgba(255,215,0,0.2);
            border: 1px solid #ffd700;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 600;
            color: #ffd700;
        }

        .user-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-top: 15px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-value {
            font-size: 20px;
            font-weight: 800;
            color: #ffd700;
        }

        .stat-label {
            font-size: 10px;
            color: #8e9aaf;
            text-transform: uppercase;
        }

        /* Quick Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: #1a1e24;
            border-radius: 30px;
            padding: 15px;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .stat-card .value {
            font-size: 24px;
            font-weight: 800;
            color: #ffd700;
        }

        .stat-card .label {
            font-size: 11px;
            color: #8e9aaf;
            margin-top: 5px;
        }

        /* Balance Cards */
        .balance-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }

        .balance-card {
            background: #1a1e24;
            border-radius: 30px;
            padding: 15px;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .balance-card .label {
            color: #8e9aaf;
            font-size: 11px;
            margin-bottom: 5px;
        }

        .balance-card .value {
            font-size: 20px;
            font-weight: 700;
        }

        .balance-card.demo .value {
            color: #ffd700;
        }

        .balance-card.real .value {
            color: #44ff44;
        }

        /* Menu Items */
        .menu-items {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 20px;
        }

        .menu-item {
            background: #1a1e24;
            padding: 18px 20px;
            border-radius: 40px;
            display: flex;
            align-items: center;
            gap: 15px;
            text-decoration: none;
            color: white;
            transition: all 0.2s;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .menu-item:hover {
            background: #2a2f3a;
            transform: translateX(5px);
            border-color: #ffd700;
        }

        .menu-icon {
            font-size: 24px;
            width: 30px;
            text-align: center;
        }

        .menu-text {
            flex: 1;
            font-weight: 600;
            font-size: 15px;
        }

        .menu-badge {
            background: #ffd700;
            color: #000;
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 700;
            margin-right: 10px;
        }

        .menu-badge.warning {
            background: #ff4444;
            color: white;
        }

        .menu-badge.success {
            background: #44ff44;
            color: #000;
        }

        .menu-arrow {
            color: #8e9aaf;
            font-size: 18px;
        }

        /* Logout Item */
        .logout-item {
            background: #2a2f3a;
            margin-top: 10px;
            color: #ff4444;
            border: 1px solid rgba(255,68,68,0.3);
        }

        .logout-item:hover {
            background: #ff4444;
            color: white;
        }

        /* Account Info */
        .account-info {
            background: #1a1e24;
            border-radius: 30px;
            padding: 15px;
            margin-top: 20px;
            font-size: 12px;
            color: #8e9aaf;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .account-info strong {
            color: #ffd700;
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
            backdrop-filter: blur(10px);
        }

        .nav-item {
            color: #8e9aaf;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
            font-size: 11px;
            transition: all 0.2s;
        }

        .nav-item.active {
            color: #ffd700;
        }

        .nav-icon {
            font-size: 20px;
        }

        /* Back Button */
        .back-btn {
            display: inline-block;
            margin-bottom: 15px;
            color: #8e9aaf;
            text-decoration: none;
            font-size: 13px;
        }

        .back-btn:hover {
            color: #ffd700;
        }

        /* Divider */
        .divider {
            height: 1px;
            background: #2a2f3a;
            margin: 15px 0;
        }
    </style>
</head>
<body>
    <div class="mobile-container">
        <!-- Header -->
        <div class="menu-header">
            <h1>MENU</h1>
            <p>Welcome back, @<?php echo htmlspecialchars($user['username']); ?></p>
        </div>

        <!-- User Info Card -->
        <div class="user-info-card">
            <div class="user-info-row">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                </div>
                <div class="user-details">
                    <div class="user-name">@<?php echo htmlspecialchars($user['username']); ?></div>
                    <div class="user-phone"><?php echo htmlspecialchars($user['phone']); ?></div>
                </div>
                <div class="user-badge">
                    <?php echo strtoupper($user['account_type'] ?? 'demo'); ?>
                </div>
            </div>
            <div class="user-stats">
                <div class="stat-item">
                    <div class="stat-value"><?php echo $account_age; ?>d</div>
                    <div class="stat-label">Member</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo $referral_stats['total_referrals'] ?? 0; ?></div>
                    <div class="stat-label">Referrals</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo $referral_stats['pending_referrals'] ?? 0; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
            </div>
        </div>

        <!-- Balance Cards -->
        <div class="balance-grid">
            <div class="balance-card demo">
                <div class="label">DEMO BALANCE</div>
                <div class="value">KES <?php echo number_format($demoBalance, 2); ?></div>
            </div>
            <div class="balance-card real">
                <div class="label">REAL BALANCE</div>
                <div class="value">KES <?php echo number_format($balance, 2); ?></div>
            </div>
        </div>

        <!-- Quick Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="value">KES <?php echo number_format($referral_stats['total_earnings'] ?? 0, 2); ?></div>
                <div class="label">Total Earned</div>
            </div>
            <div class="stat-card">
                <div class="value"><?php echo $referral_stats['pending_referrals'] ?? 0; ?></div>
                <div class="label">Pending Referrals</div>
            </div>
            <?php if ($last_transaction): ?>
            <div class="stat-card">
                <div class="value"><?php echo ucfirst(substr($last_transaction['type'], 0, 1)); ?></div>
                <div class="label">Last Activity</div>
            </div>
            <?php endif; ?>
            <?php if ($pending_withdrawals > 0): ?>
            <div class="stat-card">
                <div class="value" style="color: #ffaa00;"><?php echo $pending_withdrawals; ?></div>
                <div class="label">Pending WD</div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Menu Items -->
        <div class="menu-items">
            <!-- Profile -->
            <a href="profile.php" class="menu-item">
                <span class="menu-icon">👤</span>
                <span class="menu-text">My Profile</span>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Notifications with badge -->
            <a href="notifications.php" class="menu-item">
                <span class="menu-icon">🔔</span>
                <span class="menu-text">Notifications</span>
                <?php if ($unread_count > 0): ?>
                <span class="menu-badge"><?php echo $unread_count; ?> new</span>
                <?php endif; ?>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Referrals with earnings -->
            <a href="referrals.php" class="menu-item">
                <span class="menu-icon">👥</span>
                <span class="menu-text">Referrals</span>
                <?php if ($referral_stats['pending_referrals'] > 0): ?>
                <span class="menu-badge warning"><?php echo $referral_stats['pending_referrals']; ?> pending</span>
                <?php endif; ?>
                <?php if ($referral_stats['total_earnings'] > 0): ?>
                <span class="menu-badge success">KES <?php echo number_format($referral_stats['total_earnings'], 2); ?></span>
                <?php endif; ?>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Promotions with badge -->
            <a href="promotions.php" class="menu-item">
                <span class="menu-icon">🎁</span>
                <span class="menu-text">Promotions</span>
                <?php if ($has_active_promo): ?>
                <span class="menu-badge success">ACTIVE</span>
                <?php elseif ($active_promos_count > 0): ?>
                <span class="menu-badge"><?php echo $active_promos_count; ?> NEW</span>
                <?php endif; ?>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Bet History -->
            <a href="bets.php" class="menu-item">
                <span class="menu-icon">📊</span>
                <span class="menu-text">Bet History</span>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Statistics -->
            <a href="statistics.php" class="menu-item">
                <span class="menu-icon">📈</span>
                <span class="menu-text">My Statistics</span>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Wallet -->
            <a href="wallet.php" class="menu-item">
                <span class="menu-icon">👛</span>
                <span class="menu-text">Wallet</span>
                <?php if ($pending_withdrawals > 0): ?>
                <span class="menu-badge warning"><?php echo $pending_withdrawals; ?> pending</span>
                <?php endif; ?>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Settings -->
            <a href="settings.php" class="menu-item">
                <span class="menu-icon">⚙️</span>
                <span class="menu-text">Settings</span>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Help & Support -->
            <a href="help.php" class="menu-item">
                <span class="menu-icon">❓</span>
                <span class="menu-text">Help & Support</span>
                <span class="menu-arrow">→</span>
            </a>

            <!-- About -->
            <a href="about.php" class="menu-item">
                <span class="menu-icon">ℹ️</span>
                <span class="menu-text">About</span>
                <span class="menu-arrow">→</span>
            </a>

            <!-- Divider -->
            <div class="divider"></div>

            <!-- Logout -->
            <a href="logout.php" class="menu-item logout-item">
                <span class="menu-icon">🚪</span>
                <span class="menu-text">Logout</span>
                <span class="menu-arrow">→</span>
            </a>
        </div>

        <!-- Account Info -->
        <div class="account-info">
            <p><strong>Account Type:</strong> <?php echo ucfirst($user['account_type'] ?? 'demo'); ?></p>
            <p><strong>Referral Code:</strong> <?php echo $user['referral_code'] ?? 'N/A'; ?></p>
            <p><strong>Member since:</strong> <?php echo date('d M Y', strtotime($user['created_at'])); ?></p>
            <?php if (($user['account_type'] ?? 'demo') == 'demo'): ?>
            <p style="margin-top: 10px; color: #ffd700;">🎯 Goal: Reach KES 5000 to upgrade to REAL account</p>
            <?php endif; ?>
        </div>

        <!-- Back to Game Button -->
        <a href="index.php" class="back-btn" style="display: block; text-align: center; margin-top: 20px;">← Back to Game</a>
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
</body>
</html>