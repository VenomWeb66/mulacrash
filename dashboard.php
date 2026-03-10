<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

if (!isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$user = getUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - MulaCrash</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #ffd700;
            --primary-dark: #ffb800;
            --bg-dark: #0a0c0f;
            --bg-card: #1a1e24;
            --text-light: #ffffff;
            --text-gray: #8e9aaf;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--bg-dark);
            color: var(--text-light);
            min-height: 100vh;
            padding-bottom: 80px;
        }

        .referral-banner {
            background: linear-gradient(45deg, var(--primary), var(--primary-dark));
            color: var(--bg-dark);
            padding: 12px;
            text-align: center;
            font-weight: 600;
            font-size: 16px;
        }

        .dashboard-container {
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .site-title {
            font-size: 24px;
            font-weight: 700;
            color: var(--primary);
            text-transform: uppercase;
        }

        .user-info {
            text-align: right;
        }

        .username {
            display: block;
            font-weight: 600;
        }

        .phone {
            font-size: 12px;
            color: var(--text-gray);
        }

        .balance-card {
            background: linear-gradient(45deg, #2a2f3a, #1a1e24);
            border-radius: 16px;
            padding: 30px;
            margin-bottom: 30px;
            text-align: center;
        }

        .balance-label {
            color: var(--text-gray);
            font-size: 14px;
            margin-bottom: 10px;
        }

        .balance-amount {
            font-size: 48px;
            font-weight: 700;
            color: var(--primary);
        }

        .dashboard-section {
            background: var(--bg-card);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .dashboard-section h2 {
            color: var(--text-gray);
            font-size: 14px;
            margin-bottom: 15px;
        }

        .menu-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: #2a2f3a;
            border-radius: 10px;
            margin-bottom: 10px;
            text-decoration: none;
            color: white;
            transition: all 0.3s;
        }

        .menu-item:hover {
            transform: translateX(5px);
            background: #3a404b;
        }

        .menu-item-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .menu-icon {
            font-size: 20px;
        }

        .menu-arrow {
            color: var(--text-gray);
            font-size: 14px;
        }

        .menu-item-right {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .badge-earn {
            background: var(--primary);
            color: var(--bg-dark);
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-new {
            background: #44ff44;
            color: var(--bg-dark);
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }

        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: var(--bg-card);
            display: flex;
            justify-content: space-around;
            padding: 12px 0;
            border-top: 1px solid #2a2f3a;
        }

        .nav-item {
            color: var(--text-gray);
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            font-size: 12px;
            transition: all 0.3s;
        }

        .nav-item.active {
            color: var(--primary);
        }

        .nav-item .icon {
            font-size: 24px;
        }

        .logout-btn {
            background: #2a2f3a;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            margin-top: 20px;
            width: 100%;
        }

        .logout-btn:hover {
            background: #ff4444;
        }
    </style>
</head>
<body>
    <!-- Referral Banner -->
    <div class="referral-banner">
        <span>💰 Earn KES 300.00 per referral</span>
    </div>

    <div class="dashboard-container">
        <!-- Header -->
        <div class="dashboard-header">
            <h1 class="site-title">MULA CRASH</h1>
            <div class="user-info">
                <span class="username">@<?php echo htmlspecialchars($user['username']); ?></span>
                <span class="phone"><?php echo htmlspecialchars($user['phone']); ?></span>
            </div>
        </div>

        <!-- Balance Card -->
        <div class="balance-card">
            <div class="balance-label">BALANCE</div>
            <div class="balance-amount">KES <?php echo number_format($user['balance'], 2); ?></div>
        </div>

        <!-- Account Section -->
        <div class="dashboard-section">
            <h2>ACCOUNT</h2>
            
            <a href="profile.php" class="menu-item">
                <div class="menu-item-left">
                    <span class="menu-icon">👤</span>
                    <span>My Profile</span>
                </div>
                <span class="menu-arrow">▶</span>
            </a>
            
            <a href="notifications.php" class="menu-item">
                <div class="menu-item-left">
                    <span class="menu-icon">🔔</span>
                    <span>Notifications</span>
                </div>
                <span class="menu-arrow">▶</span>
            </a>
        </div>

        <!-- Rewards Section -->
        <div class="dashboard-section">
            <h2>REWARDS</h2>
            
            <a href="referrals.php" class="menu-item">
                <div class="menu-item-left">
                    <span class="menu-icon">👥</span>
                    <span>Refer Friends</span>
                </div>
                <div class="menu-item-right">
                    <span class="badge-earn">Earn 10%</span>
                    <span class="menu-arrow">▶</span>
                </div>
            </a>
            
            <a href="promotions.php" class="menu-item">
                <div class="menu-item-left">
                    <span class="menu-icon">🎁</span>
                    <span>Promotions</span>
                </div>
                <div class="menu-item-right">
                    <span class="badge-new">NEW</span>
                    <span class="menu-arrow">▶</span>
                </div>
            </a>
        </div>

        <?php if ($user['is_admin']): ?>
        <!-- Admin Section -->
        <div class="dashboard-section">
            <h2>ADMIN</h2>
            
            <a href="admin/index.php" class="menu-item">
                <div class="menu-item-left">
                    <span class="menu-icon">⚙️</span>
                    <span>Admin Dashboard</span>
                </div>
                <span class="menu-arrow">▶</span>
            </a>
        </div>
        <?php endif; ?>

        <!-- Logout -->
        <form method="POST" action="logout.php">
            <button type="submit" class="logout-btn">Logout</button>
        </form>
    </div>

    <!-- Bottom Navigation -->
    <nav class="bottom-nav">
        <a href="index.php" class="nav-item">
            <span class="icon">🎮</span>
            <span>Game</span>
        </a>
        <a href="bets.php" class="nav-item">
            <span class="icon">📊</span>
            <span>Bets</span>
        </a>
        <a href="wallet.php" class="nav-item active">
            <span class="icon">👛</span>
            <span>Wallet</span>
        </a>
        <a href="menu.php" class="nav-item">
            <span class="icon">☰</span>
            <span>Menu</span>
        </a>
    </nav>
</body>
</html>