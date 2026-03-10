<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in using Auth class
$isLoggedIn = Auth::isLoggedIn();
$user = $isLoggedIn ? Auth::currentUser() : null;

// Get game statistics
$db = Database::getInstance();
$conn = $db->getConnection();

// Get total users count
$usersResult = $conn->query("SELECT COUNT(*) as total FROM users");
$totalUsers = $usersResult->fetch_assoc()['total'];

// Get total bets count
$betsResult = $conn->query("SELECT COUNT(*) as total FROM bets");
$totalBets = $betsResult->fetch_assoc()['total'];

// Get total winnings paid out
$winningsResult = $conn->query("SELECT SUM(win_amount) as total FROM bets WHERE status IN ('won', 'cashed_out')");
$totalWinnings = $winningsResult->fetch_assoc()['total'] ?? 0;

// Get highest multiplier ever
$highestResult = $conn->query("SELECT MAX(cashout_multiplier) as highest FROM bets WHERE status IN ('won', 'cashed_out')");
$highestMultiplier = $highestResult->fetch_assoc()['highest'] ?? 52.44;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>About Us - MulaCrush</title>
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

        /* Logo Section */
        .logo-section {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo {
            font-size: 42px;
            font-weight: 800;
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
        }

        .tagline {
            color: #8e9aaf;
            font-size: 14px;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .stat-value {
            font-size: 28px;
            font-weight: 800;
            color: #ffd700;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 12px;
            color: #8e9aaf;
        }

        /* About Content */
        .about-section {
            background: #1a1e24;
            border-radius: 30px;
            padding: 25px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .section-title {
            color: #ffd700;
            font-size: 20px;
            margin-bottom: 15px;
        }

        .section-text {
            color: #8e9aaf;
            font-size: 14px;
            line-height: 1.7;
            margin-bottom: 15px;
        }

        /* Features */
        .features-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin: 20px 0;
        }

        .feature-item {
            text-align: center;
        }

        .feature-icon {
            font-size: 30px;
            margin-bottom: 10px;
        }

        .feature-title {
            color: #ffd700;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .feature-desc {
            color: #8e9aaf;
            font-size: 11px;
        }

        /* Team Section */
        .team-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 20px;
        }

        .team-member {
            text-align: center;
        }

        .member-avatar {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            border-radius: 50%;
            margin: 0 auto 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: #000;
            font-weight: 700;
        }

        .member-name {
            color: white;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 3px;
        }

        .member-role {
            color: #8e9aaf;
            font-size: 10px;
        }

        /* Timeline */
        .timeline {
            margin: 20px 0;
        }

        .timeline-item {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }

        .timeline-year {
            min-width: 60px;
            color: #ffd700;
            font-weight: 700;
            font-size: 16px;
        }

        .timeline-content {
            flex: 1;
        }

        .timeline-title {
            color: white;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .timeline-desc {
            color: #8e9aaf;
            font-size: 12px;
            line-height: 1.5;
        }

        /* Contact Info */
        .contact-info {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .contact-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #2a2f3a;
        }

        .contact-item:last-child {
            border-bottom: none;
        }

        .contact-icon {
            width: 40px;
            height: 40px;
            background: #2a2f3a;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        .contact-text {
            flex: 1;
        }

        .contact-label {
            color: #8e9aaf;
            font-size: 11px;
        }

        .contact-value {
            color: white;
            font-weight: 500;
            font-size: 14px;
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

        /* Social Links */
        .social-links {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin: 20px 0;
        }

        .social-link {
            width: 45px;
            height: 45px;
            background: #1a1e24;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: #ffd700;
            font-size: 20px;
            transition: all 0.2s;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .social-link:hover {
            background: #ffd700;
            color: #000;
            transform: scale(1.1);
        }
    </style>
</head>
<body>
    <div class="mobile-container">
        <!-- Header -->
        <div class="header">
            <h1>ℹ️ ABOUT US</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <!-- Logo Section -->
        <div class="logo-section">
            <div class="logo">MULA<span style="color: white;">CRUSH</span></div>
            <div class="tagline">Crash the game, multiply your money!</div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format($totalUsers); ?>+</div>
                <div class="stat-label">Happy Players</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format($totalBets); ?>K+</div>
                <div class="stat-label">Bets Placed</div>
            </div>
            <div class="stat-card">
                <div class="stat-value">KES <?php echo number_format($totalWinnings / 1000000, 1); ?>M+</div>
                <div class="stat-label">Winnings Paid</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format($highestMultiplier, 2); ?>x</div>
                <div class="stat-label">Highest Multiplier</div>
            </div>
        </div>

        <!-- Our Story -->
        <div class="about-section">
            <h2 class="section-title">📖 OUR STORY</h2>
            <p class="section-text">
                MulaCrush was born in 2024 with a simple mission: to create the most thrilling and transparent crash game experience in Kenya. What started as a passion project by a small team of developers has grown into a community of thousands of players who enjoy the adrenaline rush of watching the multiplier soar.
            </p>
            <p class="section-text">
                We believe in fair play, instant payouts, and putting our players first. Every round is provably fair, and we're committed to providing the best gaming experience on mobile devices.
            </p>
        </div>

        <!-- Features -->
        <div class="about-section">
            <h2 class="section-title">✨ WHY CHOOSE US</h2>
            <div class="features-grid">
                <div class="feature-item">
                    <div class="feature-icon">⚡</div>
                    <div class="feature-title">Instant Payouts</div>
                    <div class="feature-desc">Withdrawals in minutes</div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">🎮</div>
                    <div class="feature-title">Demo Mode</div>
                    <div class="feature-desc">Practice with KES 500</div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">🔒</div>
                    <div class="feature-title">Secure</div>
                    <div class="feature-desc">Your funds are safe</div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">📱</div>
                    <div class="feature-title">Mobile First</div>
                    <div class="feature-desc">Optimized for phones</div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">👥</div>
                    <div class="feature-title">Referral Program</div>
                    <div class="feature-desc">Earn KES 300 per friend</div>
                </div>
                <div class="feature-item">
                    <div class="feature-icon">🎁</div>
                    <div class="feature-title">Bonuses</div>
                    <div class="feature-desc">Daily promotions</div>
                </div>
            </div>
        </div>

        <!-- Our Journey -->
        <div class="about-section">
            <h2 class="section-title">🚀 OUR JOURNEY</h2>
            <div class="timeline">
                <div class="timeline-item">
                    <div class="timeline-year">2024</div>
                    <div class="timeline-content">
                        <div class="timeline-title">MulaCrush Launches</div>
                        <div class="timeline-desc">Started with a vision to revolutionize crash gaming in Kenya</div>
                    </div>
                </div>
                <div class="timeline-item">
                    <div class="timeline-year">2024</div>
                    <div class="timeline-content">
                        <div class="timeline-title">10,000 Players</div>
                        <div class="timeline-desc">Reached our first major milestone</div>
                    </div>
                </div>
                <div class="timeline-item">
                    <div class="timeline-year">2025</div>
                    <div class="timeline-content">
                        <div class="timeline-title">KES 10M+ Paid Out</div>
                        <div class="timeline-desc">Celebrated paying out over 10 million to our players</div>
                    </div>
                </div>
                <div class="timeline-item">
                    <div class="timeline-year">2025</div>
                    <div class="timeline-content">
                        <div class="timeline-title">Mobile App Launch</div>
                        <div class="timeline-desc">Native mobile apps for iOS and Android</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Our Team -->
        <div class="about-section">
            <h2 class="section-title">👥 OUR TEAM</h2>
            <div class="team-grid">
                <div class="team-member">
                    <div class="member-avatar">👨‍💻</div>
                    <div class="member-name">James</div>
                    <div class="member-role">Founder</div>
                </div>
                <div class="team-member">
                    <div class="member-avatar">👩‍💻</div>
                    <div class="member-name">Sarah</div>
                    <div class="member-role">Lead Dev</div>
                </div>
                <div class="team-member">
                    <div class="member-avatar">👨‍🎨</div>
                    <div class="member-name">Mike</div>
                    <div class="member-role">Designer</div>
                </div>
                <div class="team-member">
                    <div class="member-avatar">👩‍💼</div>
                    <div class="member-name">Lucy</div>
                    <div class="member-role">Support</div>
                </div>
                <div class="team-member">
                    <div class="member-avatar">👨‍🔧</div>
                    <div class="member-name">David</div>
                    <div class="member-role">Security</div>
                </div>
                <div class="team-member">
                    <div class="member-avatar">👩‍📊</div>
                    <div class="member-name">Anna</div>
                    <div class="member-role">Marketing</div>
                </div>
            </div>
        </div>

        <!-- Contact Information -->
        <div class="contact-info">
            <div class="contact-item">
                <div class="contact-icon">📍</div>
                <div class="contact-text">
                    <div class="contact-label">Address</div>
                    <div class="contact-value">Nairobi, Kenya</div>
                </div>
            </div>
            <div class="contact-item">
                <div class="contact-icon">📧</div>
                <div class="contact-text">
                    <div class="contact-label">Email</div>
                    <div class="contact-value">info@mulacrush.co.ke</div>
                </div>
            </div>
            <div class="contact-item">
                <div class="contact-icon">📞</div>
                <div class="contact-text">
                    <div class="contact-label">Phone</div>
                    <div class="contact-value">+254 700 000 000</div>
                </div>
            </div>
            <div class="contact-item">
                <div class="contact-icon">⏰</div>
                <div class="contact-text">
                    <div class="contact-label">Support Hours</div>
                    <div class="contact-value">24/7 Live Support</div>
                </div>
            </div>
        </div>

        <!-- Social Links -->
        <div class="social-links">
            <a href="#" class="social-link">📘</a>
            <a href="#" class="social-link">🐦</a>
            <a href="#" class="social-link">📷</a>
            <a href="#" class="social-link">💬</a>
            <a href="#" class="social-link">▶️</a>
        </div>

        <!-- Footer -->
        <div class="footer">
            © <?php echo date('Y'); ?> MulaCrush. All rights reserved.<br>
            Version 1.0.0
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
</body>
</html>