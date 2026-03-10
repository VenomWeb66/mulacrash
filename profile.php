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

// Handle profile update
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_profile'])) {
        $username = trim($_POST['username']);
        $phone = trim($_POST['phone']);
        
        // Validate
        if (empty($username) || empty($phone)) {
            $error = "All fields are required";
        } else {
            // Format phone
            $phone = preg_replace('/[^0-9]/', '', $phone);
            if (substr($phone, 0, 1) == '0') {
                $phone = '254' . substr($phone, 1);
            } elseif (substr($phone, 0, 4) == '2547' && strlen($phone) == 12) {
                // Valid format
            } else {
                $error = "Invalid phone number format. Use 07XXXXXXXX or 2547XXXXXXXX";
            }
            
            if (empty($error)) {
                // Check if username/phone already exists for other users
                $stmt = $conn->prepare("SELECT id FROM users WHERE (username = ? OR phone = ?) AND id != ?");
                $stmt->bind_param("ssi", $username, $phone, $user['id']);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $error = "Username or phone already taken by another user";
                } else {
                    // Update profile
                    $stmt = $conn->prepare("UPDATE users SET username = ?, phone = ? WHERE id = ?");
                    $stmt->bind_param("ssi", $username, $phone, $user['id']);
                    
                    if ($stmt->execute()) {
                        $success = "Profile updated successfully!";
                        // Refresh user data
                        $user = Auth::currentUser();
                    } else {
                        $error = "Failed to update profile";
                    }
                }
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $current = $_POST['current_password'];
        $new = $_POST['new_password'];
        $confirm = $_POST['confirm_password'];
        
        if (empty($current) || empty($new) || empty($confirm)) {
            $error = "All password fields are required";
        } elseif (strlen($new) < 6) {
            $error = "New password must be at least 6 characters";
        } elseif ($new !== $confirm) {
            $error = "New passwords do not match";
        } else {
            // Verify current password
            if (password_verify($current, $user['password'])) {
                $hashed = password_hash($new, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param("si", $hashed, $user['id']);
                
                if ($stmt->execute()) {
                    $success = "Password changed successfully!";
                } else {
                    $error = "Failed to change password";
                }
            } else {
                $error = "Current password is incorrect";
            }
        }
    }
}

// Get user statistics
$stmt = $conn->prepare("SELECT 
    COUNT(*) as total_bets,
    SUM(CASE WHEN status = 'won' OR status = 'cashed_out' THEN 1 ELSE 0 END) as won_bets,
    COALESCE(SUM(bet_amount), 0) as total_wagered,
    COALESCE(SUM(win_amount), 0) as total_won
    FROM bets WHERE user_id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$bet_stats = $result->fetch_assoc();

// Get referral count
$stmt = $conn->prepare("SELECT COUNT(*) as referral_count FROM referrals WHERE referrer_id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$referral_count = $result->fetch_assoc()['referral_count'];

// Get account age
$created = new DateTime($user['created_at']);
$now = new DateTime();
$account_age = $created->diff($now);
$account_age_str = $account_age->y > 0 ? $account_age->y . ' year' . ($account_age->y > 1 ? 's' : '') : 
                   ($account_age->m > 0 ? $account_age->m . ' month' . ($account_age->m > 1 ? 's' : '') : 
                   $account_age->d . ' day' . ($account_age->d > 1 ? 's' : ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>My Profile - MulaCrush</title>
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

        /* Profile Header */
        .profile-header {
            background: linear-gradient(135deg, #1a1e24, #252b38);
            border-radius: 40px;
            padding: 30px 20px;
            margin-bottom: 20px;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .profile-avatar {
            width: 100px;
            height: 100px;
            background: #ffd700;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            font-weight: 800;
            color: #000;
            margin: 0 auto 15px;
            border: 4px solid rgba(255,215,0,0.3);
        }

        .profile-name {
            font-size: 24px;
            font-weight: 700;
            color: #ffd700;
            margin-bottom: 5px;
        }

        .profile-username {
            color: #8e9aaf;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .profile-badge {
            display: inline-block;
            background: rgba(255,215,0,0.2);
            border: 1px solid #ffd700;
            color: #ffd700;
            padding: 5px 20px;
            border-radius: 40px;
            font-size: 12px;
            font-weight: 600;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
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
            font-size: 20px;
            font-weight: 800;
            color: #ffd700;
        }

        .stat-label {
            font-size: 10px;
            color: #8e9aaf;
            margin-top: 5px;
            text-transform: uppercase;
        }

        /* Info Cards */
        .info-card {
            background: #1a1e24;
            border-radius: 40px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .info-title {
            color: #ffd700;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .info-title::before {
            content: '•';
            color: #ffd700;
            font-size: 24px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #2a2f3a;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            color: #8e9aaf;
            font-size: 14px;
        }

        .info-value {
            color: white;
            font-weight: 600;
            font-size: 16px;
        }

        .info-value.highlight {
            color: #ffd700;
        }

        /* Form Styles */
        .form-container {
            background: #1a1e24;
            border-radius: 40px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .form-title {
            color: #ffd700;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            color: #8e9aaf;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .form-group input {
            width: 100%;
            padding: 15px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 40px;
            color: white;
            font-size: 16px;
            transition: all 0.3s;
        }

        .form-group input:focus {
            outline: none;
            border-color: #ffd700;
        }

        .form-group input[readonly] {
            background: #1a1e24;
            color: #8e9aaf;
            cursor: not-allowed;
        }

        .btn {
            width: 100%;
            padding: 16px;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }

        .btn-primary {
            background: #ffd700;
            color: #000;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255,215,0,0.3);
        }

        .btn-secondary {
            background: #2a2f3a;
            color: white;
        }

        .btn-secondary:hover {
            background: #ff4444;
        }

        .success-message {
            background: rgba(68, 255, 68, 0.2);
            border: 1px solid #44ff44;
            color: #44ff44;
            padding: 12px 20px;
            border-radius: 40px;
            margin-bottom: 20px;
            text-align: center;
        }

        .error-message {
            background: rgba(255, 68, 68, 0.2);
            border: 1px solid #ff4444;
            color: #ff4444;
            padding: 12px 20px;
            border-radius: 40px;
            margin-bottom: 20px;
            text-align: center;
        }

        /* Tabs */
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

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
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

        /* Verification Badge */
        .verified-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: rgba(68, 255, 68, 0.2);
            color: #44ff44;
            padding: 5px 12px;
            border-radius: 40px;
            font-size: 11px;
            margin-left: 10px;
        }
    </style>
</head>
<body>
    <div class="mobile-container">
        <!-- Header -->
        <div class="header">
            <h1>👤 MY PROFILE</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($success): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="error-message">❌ <?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Profile Header -->
        <div class="profile-header">
            <div class="profile-avatar">
                <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
            </div>
            <div class="profile-name"><?php echo htmlspecialchars($user['username']); ?></div>
            <div class="profile-username">@<?php echo htmlspecialchars($user['username']); ?></div>
            <span class="profile-badge"><?php echo strtoupper($user['account_type'] ?? 'demo'); ?> ACCOUNT</span>
            <?php if ($user['phone_verified'] ?? false): ?>
            <span class="verified-badge">✅ Verified</span>
            <?php endif; ?>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?php echo number_format($bet_stats['total_bets'] ?? 0); ?></div>
                <div class="stat-label">Total Bets</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $bet_stats['won_bets'] ?? 0; ?></div>
                <div class="stat-label">Wins</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $referral_count; ?></div>
                <div class="stat-label">Referrals</div>
            </div>
        </div>

        <!-- Account Info Card -->
        <div class="info-card">
            <div class="info-title">📋 ACCOUNT INFORMATION</div>
            <div class="info-row">
                <span class="info-label">Member Since</span>
                <span class="info-value"><?php echo date('d M Y', strtotime($user['created_at'])); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Account Age</span>
                <span class="info-value"><?php echo $account_age_str; ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Referral Code</span>
                <span class="info-value highlight"><?php echo $user['referral_code'] ?? 'N/A'; ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Last Login</span>
                <span class="info-value"><?php echo isset($user['last_login']) ? date('d M Y H:i', strtotime($user['last_login'])) : 'First time'; ?></span>
            </div>
        </div>

        <!-- Statistics Card -->
        <div class="info-card">
            <div class="info-title">📊 GAME STATISTICS</div>
            <div class="info-row">
                <span class="info-label">Total Wagered</span>
                <span class="info-value">KES <?php echo number_format($bet_stats['total_wagered'] ?? 0, 2); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Total Won</span>
                <span class="info-value highlight">KES <?php echo number_format($bet_stats['total_won'] ?? 0, 2); ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Net Profit/Loss</span>
                <?php $net = ($bet_stats['total_won'] ?? 0) - ($bet_stats['total_wagered'] ?? 0); ?>
                <span class="info-value" style="color: <?php echo $net >= 0 ? '#44ff44' : '#ff4444'; ?>">
                    <?php echo $net >= 0 ? '+' : '-'; ?> KES <?php echo number_format(abs($net), 2); ?>
                </span>
            </div>
            <div class="info-row">
                <span class="info-label">Win Rate</span>
                <span class="info-value highlight">
                    <?php 
                    $win_rate = ($bet_stats['total_bets'] > 0) ? round(($bet_stats['won_bets'] / $bet_stats['total_bets']) * 100, 2) : 0;
                    echo $win_rate; ?>%
                </span>
            </div>
        </div>

        <!-- Tabs for Edit Profile / Change Password -->
        <div class="tabs">
            <div class="tab active" onclick="showTab('edit-profile')">Edit Profile</div>
            <div class="tab" onclick="showTab('change-password')">Change Password</div>
        </div>

        <!-- Edit Profile Tab -->
        <div id="edit-profile" class="tab-content active">
            <div class="form-container">
                <div class="form-title">✏️ EDIT PROFILE</div>
                <form method="POST">
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" name="username" value="<?php echo htmlspecialchars($user['username']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                        <small style="color: #8e9aaf; font-size: 10px; margin-top: 5px; display: block;">Format: 0712345678 or 254712345678</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Email (Optional)</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" placeholder="Enter your email">
                    </div>
                    
                    <button type="submit" name="update_profile" class="btn btn-primary">UPDATE PROFILE</button>
                </form>
            </div>
        </div>

        <!-- Change Password Tab -->
        <div id="change-password" class="tab-content">
            <div class="form-container">
                <div class="form-title">🔐 CHANGE PASSWORD</div>
                <form method="POST">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" required>
                    </div>
                    
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" name="new_password" required minlength="6">
                        <small style="color: #8e9aaf; font-size: 10px; margin-top: 5px; display: block;">Minimum 6 characters</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" required>
                    </div>
                    
                    <button type="submit" name="change_password" class="btn btn-primary">CHANGE PASSWORD</button>
                </form>
            </div>
        </div>

        <!-- Danger Zone -->
        <div class="form-container" style="border: 1px solid rgba(255,68,68,0.3);">
            <div class="form-title" style="color: #ff4444;">⚠️ DANGER ZONE</div>
            <p style="color: #8e9aaf; font-size: 13px; margin-bottom: 15px;">
                Once you delete your account, there is no going back. Please be certain.
            </p>
            <button class="btn btn-secondary" onclick="confirmDelete()">DELETE ACCOUNT</button>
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
        function showTab(tabId) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabId).classList.add('active');
            
            // Update tab buttons
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            event.target.classList.add('active');
        }

        function confirmDelete() {
            if (confirm('⚠️ WARNING: This will permanently delete your account and all data. This action cannot be undone. Are you sure?')) {
                if (confirm('This is your final warning. Type "DELETE" to confirm.')) {
                    // Redirect to delete account endpoint
                    window.location.href = 'delete_account.php';
                }
            }
        }
    </script>
</body>
</html>