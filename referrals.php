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

// Get minimum deposit from admin settings
$settings_result = $conn->query("SELECT min_deposit FROM settings WHERE id = 1");
$settings = $settings_result->fetch_assoc();
$min_deposit = $settings['min_deposit'] ?? 149;

// Generate referral link
$site_url = SITE_URL;
$referral_link = $site_url . "/register.php?ref=" . $user['referral_code'];

// Get referral statistics
$stmt = $conn->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'qualified' THEN 1 ELSE 0 END) as qualified,
    SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid,
    COALESCE(SUM(CASE WHEN status = 'paid' THEN reward_amount ELSE 0 END), 0) as total_earned
    FROM referrals WHERE referrer_id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$stats = $result->fetch_assoc();

// Get all referrals
$stmt = $conn->prepare("SELECT r.*, u.username, u.created_at as joined_date,
    (SELECT SUM(amount) FROM transactions WHERE user_id = r.referred_id AND type = 'deposit' AND status = 'completed') as deposit_total
    FROM referrals r 
    JOIN users u ON r.referred_id = u.id 
    WHERE r.referrer_id = ? 
    ORDER BY r.created_at DESC");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$referrals = $result->fetch_all(MYSQLI_ASSOC);

// Handle copy referral link
$copied = isset($_GET['copied']) ? true : false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Referrals - MulaCrush</title>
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

        /* Referral Banner */
        .referral-banner {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            color: #000;
            padding: 20px;
            border-radius: 40px;
            text-align: center;
            margin-bottom: 20px;
        }

        .banner-title {
            font-size: 24px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .banner-subtitle {
            font-size: 14px;
            opacity: 0.8;
        }

        /* Stats Grid */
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

        .stat-value {
            font-size: 24px;
            font-weight: 800;
            color: #ffd700;
        }

        .stat-label {
            font-size: 12px;
            color: #8e9aaf;
            margin-top: 5px;
        }

        /* Referral Link Section */
        .link-section {
            background: #1a1e24;
            border-radius: 40px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .link-section h3 {
            color: #ffd700;
            margin-bottom: 15px;
            font-size: 16px;
        }

        .link-box {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .link-input {
            flex: 1;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 40px;
            padding: 15px;
            color: white;
            font-size: 12px;
            word-break: break-all;
        }

        .copy-btn {
            background: #ffd700;
            color: #000;
            border: none;
            padding: 0 25px;
            border-radius: 40px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }

        .copy-btn:hover {
            transform: scale(0.95);
        }

        .copy-btn.copied {
            background: #44ff44;
        }

        .referral-code {
            background: #2a2f3a;
            border-radius: 40px;
            padding: 15px;
            text-align: center;
            font-size: 20px;
            font-weight: 700;
            color: #ffd700;
            letter-spacing: 2px;
        }

        /* How It Works - Dynamic min deposit */
        .how-it-works {
            background: #1a1e24;
            border-radius: 40px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .how-it-works h3 {
            color: #ffd700;
            margin-bottom: 15px;
            font-size: 16px;
        }

        .step {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }

        .step-number {
            width: 30px;
            height: 30px;
            background: #ffd700;
            color: #000;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
        }

        .step-text {
            flex: 1;
            color: #8e9aaf;
            font-size: 14px;
        }

        .step-text strong {
            color: #ffd700;
        }

        .highlight-amount {
            color: #ffd700;
            font-weight: 700;
            font-size: 16px;
            background: rgba(255,215,0,0.1);
            padding: 2px 8px;
            border-radius: 20px;
            display: inline-block;
        }

        /* Referrals List */
        .referrals-list {
            background: #1a1e24;
            border-radius: 40px;
            padding: 20px;
        }

        .referrals-list h3 {
            color: #ffd700;
            margin-bottom: 15px;
            font-size: 16px;
        }

        .referral-item {
            background: #2a2f3a;
            border-radius: 30px;
            padding: 15px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .referral-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .referral-username {
            font-weight: 600;
            color: #ffd700;
        }

        .referral-date {
            font-size: 11px;
            color: #8e9aaf;
        }

        .referral-status {
            text-align: right;
        }

        .status-badge {
            padding: 5px 12px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 600;
        }

        .status-pending {
            background: rgba(255, 170, 0, 0.2);
            color: #ffaa00;
            border: 1px solid #ffaa00;
        }

        .status-qualified {
            background: rgba(68, 255, 68, 0.2);
            color: #44ff44;
            border: 1px solid #44ff44;
        }

        .status-paid {
            background: rgba(255, 215, 0, 0.2);
            color: #ffd700;
            border: 1px solid #ffd700;
        }

        .reward-amount {
            font-size: 14px;
            font-weight: 700;
            color: #44ff44;
            margin-top: 5px;
        }

        .empty-state {
            text-align: center;
            color: #8e9aaf;
            padding: 30px;
        }

        .notification {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: #1a1e24;
            border: 2px solid #44ff44;
            border-radius: 40px;
            padding: 12px 24px;
            color: white;
            z-index: 1000;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from { transform: translate(-50%, -100%); opacity: 0; }
            to { transform: translate(-50%, 0); opacity: 1; }
        }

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
    <?php if ($copied): ?>
    <div class="notification" id="notification">✅ Referral link copied!</div>
    <script>
        setTimeout(() => {
            document.getElementById('notification').remove();
        }, 2000);
    </script>
    <?php endif; ?>

    <div class="mobile-container">
        <!-- Header -->
        <div class="header">
            <h1>👥 REFERRALS</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <!-- Referral Banner -->
        <div class="referral-banner">
            <div class="banner-title">💰 KES 300 PER REFERRAL</div>
            <div class="banner-subtitle">When your friend deposits KES <?php echo number_format($min_deposit); ?>+</div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['total'] ?? 0; ?></div>
                <div class="stat-label">Total Referrals</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">KES <?php echo number_format($stats['total_earned'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Earned</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['pending'] ?? 0; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stats['paid'] ?? 0; ?></div>
                <div class="stat-label">Paid</div>
            </div>
        </div>

        <!-- Your Referral Link -->
        <div class="link-section">
            <h3>🔗 YOUR REFERRAL LINK</h3>
            <div class="link-box">
                <div class="link-input" id="referralLink"><?php echo $referral_link; ?></div>
                <button class="copy-btn" onclick="copyReferralLink()" id="copyBtn">COPY</button>
            </div>
            <div class="referral-code">CODE: <?php echo $user['referral_code']; ?></div>
        </div>

        <!-- How It Works - Dynamic min deposit -->
        <div class="how-it-works">
            <h3>📋 HOW IT WORKS</h3>
            <div class="step">
                <div class="step-number">1</div>
                <div class="step-text">Share your unique referral link with friends</div>
            </div>
            <div class="step">
                <div class="step-number">2</div>
                <div class="step-text">Friend signs up using your link or referral code</div>
            </div>
            <div class="step">
                <div class="step-number">3</div>
                <div class="step-text">Friend makes a <span class="highlight-amount">minimum deposit of KES <?php echo number_format($min_deposit); ?></span></div>
            </div>
            <div class="step">
                <div class="step-number">4</div>
                <div class="step-text">You instantly get <strong>KES 300 added to your account!</strong></div>
            </div>
        </div>

        <!-- Your Referrals -->
        <div class="referrals-list">
            <h3>👥 YOUR REFERRALS</h3>
            <?php if (empty($referrals)): ?>
                <div class="empty-state">
                    <p>You haven't referred anyone yet</p>
                    <p style="font-size: 12px; margin-top: 10px;">Share your link and start earning!</p>
                </div>
            <?php else: ?>
                <?php foreach ($referrals as $ref): ?>
                <div class="referral-item">
                    <div class="referral-info">
                        <span class="referral-username">@<?php echo htmlspecialchars($ref['username']); ?></span>
                        <span class="referral-date">Joined <?php echo date('d M Y', strtotime($ref['joined_date'])); ?></span>
                        <?php if ($ref['deposit_total'] > 0): ?>
                        <span style="font-size: 11px; color: #44ff44;">Deposit: KES <?php echo number_format($ref['deposit_total'], 2); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="referral-status">
                        <span class="status-badge status-<?php echo $ref['status']; ?>">
                            <?php echo ucfirst($ref['status']); ?>
                        </span>
                        <?php if ($ref['status'] == 'paid'): ?>
                        <div class="reward-amount">+KES <?php echo number_format($ref['reward_amount'], 2); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="footer">
            Minimum deposit required: KES <?php echo number_format($min_deposit); ?>
        </div>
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

    <script>
        function copyReferralLink() {
            let link = document.getElementById('referralLink').textContent;
            let btn = document.getElementById('copyBtn');
            
            navigator.clipboard.writeText(link).then(() => {
                btn.textContent = 'COPIED!';
                btn.classList.add('copied');
                
                setTimeout(() => {
                    btn.textContent = 'COPY';
                    btn.classList.remove('copied');
                }, 2000);
                
                // Show notification
                window.location.href = '?copied=1';
            });
        }
    </script>
</body>
</html>