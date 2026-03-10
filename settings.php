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
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $username = $_POST['username'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $email = $_POST['email'] ?? '';
    
    $errors = [];
    
    // Validate username
    if (strlen($username) < 3) {
        $errors[] = "Username must be at least 3 characters";
    }
    
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = "Username can only contain letters, numbers, and underscores";
    }
    
    // Validate phone
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (substr($phone, 0, 1) == '0') {
        $phone = '254' . substr($phone, 1);
    }
    
    if (strlen($phone) != 12 || substr($phone, 0, 3) != '254') {
        $errors[] = "Invalid phone number format";
    }
    
    // Validate email if provided
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    // Check if username already exists (excluding current user)
    if ($username != $user['username']) {
        $checkStmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $checkStmt->bind_param("si", $username, $user['id']);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        if ($checkResult->num_rows > 0) {
            $errors[] = "Username already taken";
        }
    }
    
    // Check if phone already exists (excluding current user)
    if ($phone != $user['phone']) {
        $checkStmt = $conn->prepare("SELECT id FROM users WHERE phone = ? AND id != ?");
        $checkStmt->bind_param("si", $phone, $user['id']);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        if ($checkResult->num_rows > 0) {
            $errors[] = "Phone number already registered";
        }
    }
    
    if (empty($errors)) {
        $updateStmt = $conn->prepare("UPDATE users SET username = ?, phone = ?, email = ? WHERE id = ?");
        $updateStmt->bind_param("sssi", $username, $phone, $email, $user['id']);
        if ($updateStmt->execute()) {
            $_SESSION['username'] = $username;
            $success = "Profile updated successfully!";
            $user['username'] = $username;
            $user['phone'] = $phone;
            $user['email'] = $email;
        } else {
            $errors[] = "Failed to update profile";
        }
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    
    // Verify current password
    $checkStmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $checkStmt->bind_param("i", $user['id']);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    $userData = $checkResult->fetch_assoc();
    
    if (!password_verify($current_password, $userData['password'])) {
        $errors[] = "Current password is incorrect";
    }
    
    if (strlen($new_password) < 6) {
        $errors[] = "New password must be at least 6 characters";
    }
    
    if ($new_password != $confirm_password) {
        $errors[] = "New passwords do not match";
    }
    
    if (empty($errors)) {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $updateStmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $updateStmt->bind_param("si", $hashed, $user['id']);
        if ($updateStmt->execute()) {
            $success = "Password changed successfully!";
        } else {
            $errors[] = "Failed to change password";
        }
    }
}

// Handle notification preferences
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_notifications'])) {
    $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
    $sms_notifications = isset($_POST['sms_notifications']) ? 1 : 0;
    $promo_notifications = isset($_POST['promo_notifications']) ? 1 : 0;
    
    // Check if settings table exists, if not create it
    $tableCheck = $conn->query("SHOW TABLES LIKE 'user_settings'");
    if ($tableCheck->num_rows == 0) {
        $conn->query("CREATE TABLE user_settings (
            user_id INT PRIMARY KEY,
            email_notifications BOOLEAN DEFAULT 1,
            sms_notifications BOOLEAN DEFAULT 1,
            promo_notifications BOOLEAN DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )");
    }
    
    // Insert or update settings
    $settingsStmt = $conn->prepare("INSERT INTO user_settings (user_id, email_notifications, sms_notifications, promo_notifications) 
        VALUES (?, ?, ?, ?) 
        ON DUPLICATE KEY UPDATE 
        email_notifications = VALUES(email_notifications),
        sms_notifications = VALUES(sms_notifications),
        promo_notifications = VALUES(promo_notifications)");
    $settingsStmt->bind_param("iiii", $user['id'], $email_notifications, $sms_notifications, $promo_notifications);
    $settingsStmt->execute();
    
    $success = "Notification settings saved!";
}

// Get user settings
$settings = [
    'email_notifications' => 1,
    'sms_notifications' => 1,
    'promo_notifications' => 1
];

$settingsStmt = $conn->prepare("SELECT email_notifications, sms_notifications, promo_notifications FROM user_settings WHERE user_id = ?");
$settingsStmt->bind_param("i", $user['id']);
$settingsStmt->execute();
$settingsResult = $settingsStmt->get_result();
if ($settingsResult->num_rows > 0) {
    $settings = $settingsResult->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Settings - MulaCrush</title>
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

        /* Settings Sections */
        .settings-section {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.1);
        }

        .section-title {
            color: #ffd700;
            font-size: 18px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title span {
            font-size: 24px;
        }

        /* Form Groups */
        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            color: #8e9aaf;
            margin-bottom: 5px;
            font-size: 13px;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            font-size: 14px;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #ffd700;
        }

        .form-group input[type="checkbox"] {
            width: auto;
            margin-right: 10px;
        }

        .form-group.checkbox {
            display: flex;
            align-items: center;
        }

        .form-group.checkbox label {
            margin-bottom: 0;
            cursor: pointer;
        }

        /* Info Text */
        .info-text {
            color: #8e9aaf;
            font-size: 12px;
            margin-top: 5px;
        }

        /* Buttons */
        .save-btn {
            width: 100%;
            background: #ffd700;
            color: #000;
            border: none;
            padding: 15px;
            border-radius: 40px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.2s;
            margin-top: 10px;
        }

        .save-btn:hover {
            transform: scale(0.98);
        }

        /* Success/Error Messages */
        .success-message {
            background: rgba(68, 255, 68, 0.2);
            border: 1px solid #44ff44;
            color: #44ff44;
            padding: 15px;
            border-radius: 30px;
            margin-bottom: 20px;
            text-align: center;
        }

        .error-message {
            background: rgba(255, 68, 68, 0.2);
            border: 1px solid #ff4444;
            color: #ff4444;
            padding: 15px;
            border-radius: 30px;
            margin-bottom: 20px;
            text-align: center;
        }

        .error-list {
            color: #ff4444;
            padding-left: 20px;
            margin-bottom: 15px;
        }

        /* Toggle Switch */
        .toggle-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #2a2f3a;
        }

        .toggle-item:last-child {
            border-bottom: none;
        }

        .toggle-label {
            color: white;
            font-weight: 500;
            font-size: 14px;
        }

        .toggle-desc {
            color: #8e9aaf;
            font-size: 11px;
            margin-top: 2px;
        }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #2a2f3a;
            transition: .3s;
            border-radius: 24px;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 20px;
            width: 20px;
            left: 2px;
            bottom: 2px;
            background-color: #8e9aaf;
            transition: .3s;
            border-radius: 50%;
        }

        input:checked + .toggle-slider {
            background-color: #ffd700;
        }

        input:checked + .toggle-slider:before {
            transform: translateX(26px);
            background-color: #000;
        }

        /* Danger Zone */
        .danger-zone {
            background: rgba(255, 68, 68, 0.1);
            border: 1px solid #ff4444;
            border-radius: 30px;
            padding: 20px;
        }

        .danger-title {
            color: #ff4444;
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .danger-btn {
            background: #ff4444;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 30px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            width: 100%;
            transition: all 0.2s;
        }

        .danger-btn:hover {
            background: #ff6666;
            transform: scale(0.98);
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
    </style>
</head>
<body>
    <div class="mobile-container">
        <!-- Header -->
        <div class="header">
            <h1>⚙️ SETTINGS</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($success)): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (!empty($errors)): ?>
        <div class="error-message">
            ❌ Please fix the following errors:
            <ul class="error-list">
                <?php foreach ($errors as $error): ?>
                <li><?php echo $error; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <!-- Profile Settings -->
        <div class="settings-section">
            <h2 class="section-title"><span>👤</span> PROFILE SETTINGS</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" value="<?php echo htmlspecialchars($user['username']); ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                </div>
                
                <div class="form-group">
                    <label>Email (Optional)</label>
                    <input type="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                    <div class="info-text">We'll never share your email with anyone else.</div>
                </div>
                
                <button type="submit" name="update_profile" class="save-btn">UPDATE PROFILE</button>
            </form>
        </div>

        <!-- Change Password -->
        <div class="settings-section">
            <h2 class="section-title"><span>🔒</span> CHANGE PASSWORD</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" required>
                </div>
                
                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="new_password" required>
                    <div class="info-text">Minimum 6 characters</div>
                </div>
                
                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" required>
                </div>
                
                <button type="submit" name="change_password" class="save-btn">CHANGE PASSWORD</button>
            </form>
        </div>

        <!-- Notification Settings -->
        <div class="settings-section">
            <h2 class="section-title"><span>🔔</span> NOTIFICATIONS</h2>
            <form method="POST">
                <div class="toggle-item">
                    <div>
                        <div class="toggle-label">Email Notifications</div>
                        <div class="toggle-desc">Receive updates via email</div>
                    </div>
                    <label class="toggle-switch">
                        <input type="checkbox" name="email_notifications" <?php echo $settings['email_notifications'] ? 'checked' : ''; ?>>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="toggle-item">
                    <div>
                        <div class="toggle-label">SMS Notifications</div>
                        <div class="toggle-desc">Receive updates via SMS</div>
                    </div>
                    <label class="toggle-switch">
                        <input type="checkbox" name="sms_notifications" <?php echo $settings['sms_notifications'] ? 'checked' : ''; ?>>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="toggle-item">
                    <div>
                        <div class="toggle-label">Promotional Offers</div>
                        <div class="toggle-desc">Receive bonus offers and promotions</div>
                    </div>
                    <label class="toggle-switch">
                        <input type="checkbox" name="promo_notifications" <?php echo $settings['promo_notifications'] ? 'checked' : ''; ?>>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <button type="submit" name="save_notifications" class="save-btn">SAVE PREFERENCES</button>
            </form>
        </div>

        <!-- Account Information -->
        <div class="settings-section">
            <h2 class="section-title"><span>📊</span> ACCOUNT INFO</h2>
            <div class="form-group">
                <label>Account Type</label>
                <input type="text" value="<?php echo ucfirst($user['account_type'] ?? 'demo'); ?>" readonly disabled>
            </div>
            
            <div class="form-group">
                <label>Referral Code</label>
                <input type="text" value="<?php echo $user['referral_code']; ?>" readonly disabled>
            </div>
            
            <div class="form-group">
                <label>Member Since</label>
                <input type="text" value="<?php echo date('d M Y', strtotime($user['created_at'])); ?>" readonly disabled>
            </div>
            
            <div class="form-group">
                <label>Last Login</label>
                <input type="text" value="<?php echo isset($user['last_login']) ? date('d M Y H:i', strtotime($user['last_login'])) : 'First login'; ?>" readonly disabled>
            </div>
        </div>

        <!-- Danger Zone -->
        <div class="danger-zone">
            <h2 class="danger-title">⚠️ DANGER ZONE</h2>
            <p style="color: #8e9aaf; font-size: 13px; margin-bottom: 15px;">Once you delete your account, there is no going back. Please be certain.</p>
            <button class="danger-btn" onclick="confirmDelete()">DELETE ACCOUNT</button>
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
        function confirmDelete() {
            if (confirm('⚠️ WARNING: Are you sure you want to delete your account? This action cannot be undone!')) {
                if (confirm('This will permanently delete all your data, including balance and bet history. Continue?')) {
                    // Here you would typically send a request to delete the account
                    alert('Account deletion request submitted. You will receive a confirmation email.');
                }
            }
        }

        // Password strength indicator (optional)
        document.querySelector('input[name="new_password"]')?.addEventListener('input', function(e) {
            const password = e.target.value;
            const strength = document.createElement('div');
            strength.className = 'info-text';
            
            if (password.length < 6) {
                strength.style.color = '#ff4444';
                strength.textContent = 'Password too short';
            } else if (password.length < 8) {
                strength.style.color = '#ffaa00';
                strength.textContent = 'Medium strength';
            } else {
                strength.style.color = '#44ff44';
                strength.textContent = 'Strong password';
            }
            
            const existing = e.target.parentElement.querySelector('.password-strength');
            if (existing) existing.remove();
            
            strength.classList.add('password-strength');
            e.target.parentElement.appendChild(strength);
        });
    </script>
</body>
</html>