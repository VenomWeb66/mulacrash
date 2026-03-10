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

// Mark notification as read
if (isset($_GET['mark_read'])) {
    $notification_id = intval($_GET['mark_read']);
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $notification_id, $user['id']);
    $stmt->execute();
    header("Location: notifications.php");
    exit();
}

// Mark all as read
if (isset($_GET['mark_all_read'])) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    header("Location: notifications.php");
    exit();
}

// Delete notification
if (isset($_GET['delete'])) {
    $notification_id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $notification_id, $user['id']);
    $stmt->execute();
    header("Location: notifications.php");
    exit();
}

// Get user's notifications
$stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$notifications = $result->fetch_all(MYSQLI_ASSOC);

// Count unread notifications
$stmt = $conn->prepare("SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$unread_count = $result->fetch_assoc()['unread'];

// Get referral notifications
$stmt = $conn->prepare("SELECT r.*, u.username as referred_username 
    FROM referrals r 
    JOIN users u ON r.referred_id = u.id 
    WHERE r.referrer_id = ? 
    ORDER BY r.created_at DESC LIMIT 10");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$referrals = $result->fetch_all(MYSQLI_ASSOC);

// Get transaction notifications
$stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$transactions = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Notifications - MulaCrush</title>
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

        .header-actions {
            display: flex;
            gap: 10px;
        }

        .header-btn {
            background: #1a1e24;
            color: #8e9aaf;
            border: 1px solid #2a2f3a;
            padding: 8px 15px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
        }

        .header-btn:hover {
            background: #ffd700;
            color: #000;
        }

        .back-btn {
            color: #8e9aaf;
            text-decoration: none;
            font-size: 13px;
            margin-bottom: 15px;
            display: inline-block;
        }

        .back-btn:hover {
            color: #ffd700;
        }

        /* Unread Badge */
        .unread-badge {
            background: #ffd700;
            color: #000;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            margin-left: 10px;
        }

        /* Notification Tabs */
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            background: #1a1e24;
            padding: 5px;
            border-radius: 40px;
        }

        .tab {
            flex: 1;
            padding: 12px;
            text-align: center;
            border-radius: 40px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
            color: #8e9aaf;
        }

        .tab.active {
            background: #ffd700;
            color: #000;
        }

        /* Notification Sections */
        .notification-section {
            display: none;
        }

        .notification-section.active {
            display: block;
        }

        /* Notification Items */
        .notification-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 500px;
            overflow-y: auto;
            padding-right: 5px;
        }

        .notification-list::-webkit-scrollbar {
            width: 4px;
        }

        .notification-list::-webkit-scrollbar-track {
            background: #1a1e24;
            border-radius: 10px;
        }

        .notification-list::-webkit-scrollbar-thumb {
            background: #ffd700;
            border-radius: 10px;
        }

        .notification-item {
            background: #1a1e24;
            border-radius: 30px;
            padding: 15px;
            display: flex;
            gap: 15px;
            align-items: center;
            border: 1px solid rgba(255,215,0,0.1);
            transition: all 0.2s;
            position: relative;
        }

        .notification-item.unread {
            background: #2a2f3a;
            border-left: 4px solid #ffd700;
        }

        .notification-icon {
            width: 45px;
            height: 45px;
            background: #2a2f3a;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .notification-content {
            flex: 1;
        }

        .notification-title {
            font-weight: 600;
            margin-bottom: 5px;
            color: #ffd700;
        }

        .notification-message {
            font-size: 13px;
            color: #8e9aaf;
            margin-bottom: 5px;
        }

        .notification-time {
            font-size: 10px;
            color: #5a6a7a;
        }

        .notification-actions {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }

        .notification-btn {
            background: #2a2f3a;
            border: none;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
        }

        .notification-btn:hover {
            background: #ffd700;
            color: #000;
        }

        .notification-btn.delete:hover {
            background: #ff4444;
            color: white;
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
        <!-- Back Button -->
        <a href="menu.php" class="back-btn">← Back to Menu</a>

        <!-- Header -->
        <div class="header">
            <h1>Notifications 
                <?php if ($unread_count > 0): ?>
                <span class="unread-badge"><?php echo $unread_count; ?> new</span>
                <?php endif; ?>
            </h1>
            <div class="header-actions">
                <?php if ($unread_count > 0): ?>
                <a href="?mark_all_read=1" class="header-btn">Mark all read</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <div class="tab active" onclick="showTab('all')">All</div>
            <div class="tab" onclick="showTab('referrals')">Referrals</div>
            <div class="tab" onclick="showTab('transactions')">Transactions</div>
            <div class="tab" onclick="showTab('system')">System</div>
        </div>

        <!-- All Notifications -->
        <div id="tab-all" class="notification-section active">
            <?php if (empty($notifications) && empty($referrals) && empty($transactions)): ?>
                <div class="empty-state">
                    <div class="empty-icon">🔔</div>
                    <div class="empty-title">No notifications yet</div>
                    <div class="empty-text">When you get notifications, they'll appear here</div>
                </div>
            <?php else: ?>
                <div class="notification-list">
                    <?php foreach ($notifications as $notif): ?>
                    <div class="notification-item <?php echo $notif['is_read'] ? '' : 'unread'; ?>">
                        <div class="notification-icon">
                            <?php
                            switch($notif['type']) {
                                case 'referral':
                                    echo '👥';
                                    break;
                                case 'deposit':
                                    echo '💰';
                                    break;
                                case 'withdrawal':
                                    echo '💸';
                                    break;
                                case 'win':
                                    echo '🎲';
                                    break;
                                case 'bonus':
                                    echo '🎁';
                                    break;
                                default:
                                    echo '🔔';
                            }
                            ?>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title"><?php echo htmlspecialchars($notif['title']); ?></div>
                            <div class="notification-message"><?php echo htmlspecialchars($notif['message']); ?></div>
                            <div class="notification-time"><?php echo date('d M Y, H:i', strtotime($notif['created_at'])); ?></div>
                            <div class="notification-actions">
                                <?php if (!$notif['is_read']): ?>
                                <a href="?mark_read=<?php echo $notif['id']; ?>" class="notification-btn">Mark read</a>
                                <?php endif; ?>
                                <a href="?delete=<?php echo $notif['id']; ?>" class="notification-btn delete" onclick="return confirm('Delete this notification?')">Delete</a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <!-- Show referral events as notifications -->
                    <?php foreach ($referrals as $ref): ?>
                    <div class="notification-item">
                        <div class="notification-icon">👥</div>
                        <div class="notification-content">
                            <div class="notification-title">Referral Update</div>
                            <div class="notification-message">
                                <?php if ($ref['status'] == 'pending'): ?>
                                    @<?php echo htmlspecialchars($ref['referred_username']); ?> joined using your link. They need to deposit KES 149+ for you to earn KES 300!
                                <?php elseif ($ref['status'] == 'qualified'): ?>
                                    ✅ @<?php echo htmlspecialchars($ref['referred_username']); ?> has qualified! Reward pending...
                                <?php elseif ($ref['status'] == 'paid'): ?>
                                    🎉 You earned KES 300 from @<?php echo htmlspecialchars($ref['referred_username']); ?>'s deposit!
                                <?php endif; ?>
                            </div>
                            <div class="notification-time"><?php echo date('d M Y', strtotime($ref['created_at'])); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <!-- Show transaction notifications -->
                    <?php foreach ($transactions as $trans): ?>
                    <div class="notification-item">
                        <div class="notification-icon">
                            <?php
                            switch($trans['type']) {
                                case 'deposit':
                                    echo '💰';
                                    break;
                                case 'withdrawal':
                                    echo '💸';
                                    break;
                                case 'win':
                                    echo '🎲';
                                    break;
                                default:
                                    echo '💳';
                            }
                            ?>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title">
                                <?php echo ucfirst($trans['type']); ?> 
                                <?php echo $trans['status'] == 'completed' ? '✅' : '⏳'; ?>
                            </div>
                            <div class="notification-message">
                                <?php if ($trans['type'] == 'deposit'): ?>
                                    Deposited KES <?php echo number_format($trans['amount'], 2); ?>
                                <?php elseif ($trans['type'] == 'withdrawal'): ?>
                                    Withdrew KES <?php echo number_format($trans['amount'], 2); ?>
                                <?php elseif ($trans['type'] == 'win'): ?>
                                    Won KES <?php echo number_format($trans['amount'], 2); ?>
                                <?php elseif ($trans['type'] == 'referral_bonus'): ?>
                                    Received KES <?php echo number_format($trans['amount'], 2); ?> referral bonus
                                <?php endif; ?>
                            </div>
                            <div class="notification-time"><?php echo date('d M Y, H:i', strtotime($trans['created_at'])); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Referrals Tab -->
        <div id="tab-referrals" class="notification-section">
            <?php if (empty($referrals)): ?>
                <div class="empty-state">
                    <div class="empty-icon">👥</div>
                    <div class="empty-title">No referrals yet</div>
                    <div class="empty-text">Share your referral link to earn KES 300 per friend!</div>
                    <a href="referrals.php" style="display: inline-block; margin-top: 20px; padding: 12px 30px; background: #ffd700; color: #000; border-radius: 40px; text-decoration: none; font-weight: 700;">View Referral Link</a>
                </div>
            <?php else: ?>
                <div class="notification-list">
                    <?php foreach ($referrals as $ref): ?>
                    <div class="notification-item">
                        <div class="notification-icon">👥</div>
                        <div class="notification-content">
                            <div class="notification-title">@<?php echo htmlspecialchars($ref['referred_username']); ?></div>
                            <div class="notification-message">
                                Status: 
                                <span style="color: <?php 
                                    echo $ref['status'] == 'paid' ? '#44ff44' : 
                                        ($ref['status'] == 'qualified' ? '#ffd700' : '#ffaa00'); 
                                ?>">
                                    <?php echo ucfirst($ref['status']); ?>
                                </span>
                                <?php if ($ref['status'] == 'paid'): ?>
                                    - Earned KES 300
                                <?php endif; ?>
                            </div>
                            <div class="notification-time">Joined: <?php echo date('d M Y', strtotime($ref['created_at'])); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Transactions Tab -->
        <div id="tab-transactions" class="notification-section">
            <?php if (empty($transactions)): ?>
                <div class="empty-state">
                    <div class="empty-icon">💳</div>
                    <div class="empty-title">No transactions yet</div>
                    <div class="empty-text">Your transaction history will appear here</div>
                </div>
            <?php else: ?>
                <div class="notification-list">
                    <?php foreach ($transactions as $trans): ?>
                    <div class="notification-item">
                        <div class="notification-icon">
                            <?php
                            switch($trans['type']) {
                                case 'deposit':
                                    echo '💰';
                                    break;
                                case 'withdrawal':
                                    echo '💸';
                                    break;
                                case 'win':
                                    echo '🎲';
                                    break;
                                default:
                                    echo '💳';
                            }
                            ?>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title">
                                <?php echo ucfirst($trans['type']); ?>
                                <span style="color: <?php echo $trans['status'] == 'completed' ? '#44ff44' : '#ffaa00'; ?>; font-size: 11px; margin-left: 5px;">
                                    <?php echo strtoupper($trans['status']); ?>
                                </span>
                            </div>
                            <div class="notification-message" style="font-size: 16px; font-weight: 700; color: #ffd700;">
                                <?php echo $trans['type'] == 'withdrawal' ? '-' : '+'; ?> KES <?php echo number_format($trans['amount'], 2); ?>
                            </div>
                            <div class="notification-time"><?php echo date('d M Y, H:i', strtotime($trans['created_at'])); ?></div>
                            <?php if ($trans['reference']): ?>
                            <div class="notification-time">Ref: <?php echo $trans['reference']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- System Tab -->
        <div id="tab-system" class="notification-section">
            <div class="notification-list">
                <div class="notification-item">
                    <div class="notification-icon">🎮</div>
                    <div class="notification-content">
                        <div class="notification-title">Welcome to MulaCrush!</div>
                        <div class="notification-message">Thanks for joining. Start playing and multiply your money!</div>
                        <div class="notification-time">Just now</div>
                    </div>
                </div>
                <div class="notification-item">
                    <div class="notification-icon">💰</div>
                    <div class="notification-content">
                        <div class="notification-title">Referral Program</div>
                        <div class="notification-message">Invite friends and earn KES 300 per referral when they deposit KES 149+</div>
                        <div class="notification-time">Active</div>
                    </div>
                </div>
                <div class="notification-item">
                    <div class="notification-icon">🎁</div>
                    <div class="notification-content">
                        <div class="notification-title">Welcome Bonus</div>
                        <div class="notification-message">You received KES 500 demo balance to start playing!</div>
                        <div class="notification-time">Welcome</div>
                    </div>
                </div>
            </div>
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
        function showTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.notification-section').forEach(section => {
                section.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById('tab-' + tabName).classList.add('active');
            
            // Update tab buttons
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            event.target.classList.add('active');
        }

        // Auto-refresh notifications every 30 seconds
        setInterval(() => {
            location.reload();
        }, 30000);
    </script>
</body>
</html>