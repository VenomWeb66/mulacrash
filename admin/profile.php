<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and is admin using Auth class
if (!Auth::isLoggedIn()) {
    header("Location: ../login.php");
    exit();
}

if (!Auth::isAdmin()) {
    header("Location: ../index.php");
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

// Handle profile update
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_phone'])) {
        $new_phone = trim($_POST['phone']);
        
        // Validate phone
        if (empty($new_phone)) {
            $error = "Phone number is required";
        } else {
            // Format phone
            $new_phone = preg_replace('/[^0-9]/', '', $new_phone);
            if (substr($new_phone, 0, 1) == '0') {
                $new_phone = '254' . substr($new_phone, 1);
            } elseif (substr($new_phone, 0, 4) == '2547' && strlen($new_phone) == 12) {
                // Valid format
            } else {
                $error = "Invalid phone number format. Use 07XXXXXXXX or 2547XXXXXXXX";
            }
            
            if (empty($error)) {
                // Check if phone already exists for another user
                $stmt = $conn->prepare("SELECT id FROM users WHERE phone = ? AND id != ?");
                $stmt->bind_param("si", $new_phone, $user['id']);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $error = "Phone number already in use by another user";
                } else {
                    // Update phone
                    $stmt = $conn->prepare("UPDATE users SET phone = ? WHERE id = ?");
                    $stmt->bind_param("si", $new_phone, $user['id']);
                    
                    if ($stmt->execute()) {
                        $success = "Phone number updated successfully!";
                        // Refresh user data
                        $user = Auth::currentUser();
                    } else {
                        $error = "Failed to update phone number";
                    }
                }
            }
        }
    } elseif (isset($_POST['update_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = "All password fields are required";
        } elseif (strlen($new_password) < 6) {
            $error = "New password must be at least 6 characters";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match";
        } else {
            // Verify current password
            if (password_verify($current_password, $user['password'])) {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param("si", $hashed, $user['id']);
                
                if ($stmt->execute()) {
                    $success = "Password changed successfully!";
                    
                    // Log the password change
                    error_log("Admin {$user['username']} changed their password");
                } else {
                    $error = "Failed to change password";
                }
            } else {
                $error = "Current password is incorrect";
            }
        }
    } elseif (isset($_POST['update_username'])) {
        $new_username = trim($_POST['username']);
        
        if (empty($new_username)) {
            $error = "Username is required";
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $new_username)) {
            $error = "Username can only contain letters, numbers, and underscores";
        } else {
            // Check if username already exists
            $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
            $stmt->bind_param("si", $new_username, $user['id']);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $error = "Username already taken";
            } else {
                $stmt = $conn->prepare("UPDATE users SET username = ? WHERE id = ?");
                $stmt->bind_param("si", $new_username, $user['id']);
                
                if ($stmt->execute()) {
                    $success = "Username updated successfully!";
                    // Update session
                    $_SESSION['username'] = $new_username;
                    // Refresh user data
                    $user = Auth::currentUser();
                } else {
                    $error = "Failed to update username";
                }
            }
        }
    }
}

// Get admin activity log
$stmt = $conn->prepare("SELECT action, details, ip_address, created_at FROM admin_logs WHERE admin_id = ? ORDER BY created_at DESC LIMIT 20");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$admin_logs = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile - MulaCrush</title>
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
            padding: 20px;
        }

        .admin-container {
            max-width: 800px;
            margin: 0 auto;
        }

        /* Header */
        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: #1a1e24;
            border-radius: 30px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .admin-header h1 {
            color: #ffd700;
            font-size: 28px;
        }

        .admin-header h1 span {
            color: white;
            font-size: 14px;
            margin-left: 10px;
        }

        .admin-user {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .admin-badge {
            background: #ffd700;
            color: #000;
            padding: 8px 20px;
            border-radius: 40px;
            font-weight: 700;
        }

        .logout-btn {
            background: #2a2f3a;
            color: white;
            text-decoration: none;
            padding: 8px 20px;
            border-radius: 40px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .logout-btn:hover {
            background: #ff4444;
        }

        .back-btn {
            background: #2a2f3a;
            color: white;
            text-decoration: none;
            padding: 8px 20px;
            border-radius: 40px;
            font-weight: 600;
            margin-right: 10px;
        }

        .back-btn:hover {
            background: #ffd700;
            color: #000;
        }

        /* Success/Error Messages */
        .success-message {
            background: rgba(68, 255, 68, 0.2);
            border: 1px solid #44ff44;
            color: #44ff44;
            padding: 15px 20px;
            border-radius: 30px;
            margin-bottom: 20px;
            animation: slideIn 0.3s ease;
        }

        .error-message {
            background: rgba(255, 68, 68, 0.2);
            border: 1px solid #ff4444;
            color: #ff4444;
            padding: 15px 20px;
            border-radius: 30px;
            margin-bottom: 20px;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Profile Card */
        .profile-card {
            background: #1a1e24;
            border-radius: 30px;
            padding: 30px;
            margin-bottom: 30px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #2a2f3a;
        }

        .profile-avatar {
            width: 80px;
            height: 80px;
            background: #ffd700;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            font-weight: 800;
            color: #000;
        }

        .profile-title h2 {
            color: #ffd700;
            font-size: 24px;
            margin-bottom: 5px;
        }

        .profile-title p {
            color: #8e9aaf;
            font-size: 14px;
        }

        .admin-role {
            display: inline-block;
            background: rgba(255,215,0,0.2);
            border: 1px solid #ffd700;
            color: #ffd700;
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 12px;
            margin-top: 5px;
        }

        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .info-item {
            background: #2a2f3a;
            border-radius: 20px;
            padding: 15px;
        }

        .info-label {
            color: #8e9aaf;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .info-value {
            color: #ffd700;
            font-size: 18px;
            font-weight: 600;
        }

        /* Form Sections */
        .form-section {
            background: #2a2f3a;
            border-radius: 30px;
            padding: 25px;
            margin-bottom: 20px;
        }

        .form-section h3 {
            color: #ffd700;
            font-size: 18px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-section h3::before {
            content: '•';
            color: #ffd700;
            font-size: 24px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #8e9aaf;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 15px;
            background: #1a1e24;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            font-size: 16px;
            transition: all 0.3s;
        }

        .form-group input:focus {
            outline: none;
            border-color: #ffd700;
            box-shadow: 0 0 15px rgba(255,215,0,0.2);
        }

        .form-group input[readonly] {
            background: #0f0f1f;
            color: #8e9aaf;
            cursor: not-allowed;
        }

        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s;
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
            border: 1px solid #3a404b;
        }

        .btn-secondary:hover {
            background: #3a404b;
        }

        .btn-danger {
            background: #ff4444;
            color: white;
        }

        .btn-danger:hover {
            background: #ff6666;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255,68,68,0.3);
        }

        .button-group {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }

        /* Activity Log with Toggle */
        .activity-log {
            background: #1a1e24;
            border-radius: 30px;
            padding: 0;
            overflow: hidden;
            border: 1px solid rgba(255,215,0,0.2);
            margin-top: 30px;
        }

        .activity-header {
            background: #1a1e24;
            padding: 18px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
            transition: all 0.3s;
            border-bottom: 2px solid transparent;
        }

        .activity-header:hover {
            background: #2a2f3a;
        }

        .activity-header.active {
            border-bottom-color: #ffd700;
            background: linear-gradient(135deg, #1a1e24, #2a1a2a);
        }

        .activity-header h3 {
            color: #ffd700;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0;
        }

        /* Attractive Switch Toggle */
        .toggle-switch-btn {
            position: relative;
            width: 60px;
            height: 30px;
            background: #2a2f3a;
            border-radius: 40px;
            border: 2px solid #3a404b;
            transition: all 0.3s;
            box-shadow: inset 0 2px 5px rgba(0,0,0,0.5);
            cursor: pointer;
        }

        .toggle-switch-btn.active {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            border-color: #ffd700;
            box-shadow: 0 0 15px rgba(255,215,0,0.5);
        }

        .toggle-switch-btn::before {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            width: 22px;
            height: 22px;
            background: white;
            border-radius: 50%;
            transition: transform 0.3s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            box-shadow: 0 2px 5px rgba(0,0,0,0.3);
        }

        .toggle-switch-btn.active::before {
            transform: translateX(30px);
            background: #000;
        }

        .toggle-switch-btn span {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            font-size: 10px;
            font-weight: 700;
            color: white;
            text-shadow: 0 1px 2px rgba(0,0,0,0.3);
            pointer-events: none;
        }

        .toggle-switch-btn .off-text {
            right: 8px;
            opacity: 0.7;
        }

        .toggle-switch-btn.active .off-text {
            opacity: 0;
        }

        .toggle-switch-btn .on-text {
            left: 8px;
            opacity: 0;
        }

        .toggle-switch-btn.active .on-text {
            opacity: 1;
        }

        .activity-content {
            padding: 0 25px;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.5s ease-out, padding 0.3s;
        }

        .activity-content.active {
            padding: 25px;
            max-height: 1000px;
            border-top: 1px solid rgba(255,215,0,0.1);
        }

        .log-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #2a2f3a;
            transition: all 0.3s;
        }

        .log-item:hover {
            background: #2a2f3a;
            padding-left: 10px;
            padding-right: 10px;
            border-radius: 10px;
        }

        .log-item:last-child {
            border-bottom: none;
        }

        .log-action {
            font-weight: 600;
            color: #ffd700;
        }

        .log-details {
            color: #8e9aaf;
            font-size: 13px;
        }

        .log-time {
            color: #5a6a7a;
            font-size: 11px;
        }

        .log-ip {
            color: #44ff44;
            font-size: 11px;
            font-family: monospace;
        }

        .empty-log {
            text-align: center;
            color: #8e9aaf;
            padding: 30px;
        }

        /* Password Strength */
        .password-strength {
            margin-top: 8px;
            height: 5px;
            background: #1a1e24;
            border-radius: 5px;
            overflow: hidden;
        }

        .strength-bar {
            height: 100%;
            width: 0;
            transition: all 0.3s;
        }

        .strength-bar.weak {
            width: 33%;
            background: #ff4444;
        }

        .strength-bar.medium {
            width: 66%;
            background: #ffaa00;
        }

        .strength-bar.strong {
            width: 100%;
            background: #44ff44;
        }

        .strength-text {
            font-size: 11px;
            margin-top: 5px;
            color: #8e9aaf;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Header -->
        <div class="admin-header">
            <h1>ADMIN <span>PROFILE</span></h1>
            <div class="admin-user">
                <a href="index.php" class="back-btn">← BACK TO DASHBOARD</a>
                <span class="admin-badge">ADMIN</span>
                <span><?php echo htmlspecialchars($user['username']); ?></span>
                <a href="../logout.php" class="logout-btn">LOGOUT</a>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($success): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="error-message">❌ <?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Profile Card -->
        <div class="profile-card">
            <div class="profile-header">
                <div class="profile-avatar">
                    <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                </div>
                <div class="profile-title">
                    <h2><?php echo htmlspecialchars($user['username']); ?></h2>
                    <p>Administrator</p>
                    <span class="admin-role">🔑 SUPER ADMIN</span>
                </div>
            </div>

            <!-- Info Grid -->
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Admin ID</div>
                    <div class="info-value">#<?php echo $user['id']; ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Account Type</div>
                    <div class="info-value"><?php echo strtoupper($user['account_type'] ?? 'ADMIN'); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Member Since</div>
                    <div class="info-value"><?php echo date('d M Y', strtotime($user['created_at'])); ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Last Login</div>
                    <div class="info-value"><?php echo isset($user['last_login']) ? date('d M Y H:i', strtotime($user['last_login'])) : 'First time'; ?></div>
                </div>
            </div>

            <!-- Update Username Form -->
            <div class="form-section">
                <h3>✏️ UPDATE USERNAME</h3>
                <form method="POST">
                    <div class="form-group">
                        <label>Current Username</label>
                        <input type="text" value="<?php echo htmlspecialchars($user['username']); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label>New Username</label>
                        <input type="text" name="username" placeholder="Enter new username" required>
                        <small style="color: #8e9aaf; font-size: 11px; margin-top: 5px; display: block;">Letters, numbers, and underscores only</small>
                    </div>
                    <div class="button-group">
                        <button type="submit" name="update_username" class="btn btn-primary">UPDATE USERNAME</button>
                    </div>
                </form>
            </div>

            <!-- Update Phone Form -->
            <div class="form-section">
                <h3>📱 UPDATE PHONE NUMBER</h3>
                <form method="POST">
                    <div class="form-group">
                        <label>Current Phone</label>
                        <input type="tel" value="<?php echo htmlspecialchars($user['phone']); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label>New Phone Number</label>
                        <input type="tel" name="phone" placeholder="e.g., 0712345678" required>
                        <small style="color: #8e9aaf; font-size: 11px; margin-top: 5px; display: block;">Format: 0712345678 or 254712345678</small>
                    </div>
                    <div class="button-group">
                        <button type="submit" name="update_phone" class="btn btn-primary">UPDATE PHONE</button>
                    </div>
                </form>
            </div>

            <!-- Change Password Form -->
            <div class="form-section">
                <h3>🔐 CHANGE PASSWORD</h3>
                <form method="POST" oninput="checkPasswordStrength()">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" placeholder="Enter current password" required>
                    </div>
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" name="new_password" id="new_password" placeholder="Enter new password" required minlength="6">
                        <div class="password-strength">
                            <div class="strength-bar" id="strengthBar"></div>
                        </div>
                        <div class="strength-text" id="strengthText">Enter a password</div>
                    </div>
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" id="confirm_password" placeholder="Confirm new password" required>
                        <small style="color: #8e9aaf; font-size: 11px; margin-top: 5px; display: block;">Minimum 6 characters</small>
                    </div>
                    <div class="button-group">
                        <button type="submit" name="update_password" class="btn btn-primary">CHANGE PASSWORD</button>
                    </div>
                </form>
            </div>

            <!-- Danger Zone -->
            <div class="form-section" style="border: 1px solid rgba(255,68,68,0.3);">
                <h3 style="color: #ff4444;">⚠️ DANGER ZONE</h3>
                <p style="color: #8e9aaf; font-size: 13px; margin-bottom: 20px;">
                    These actions are irreversible. Please be careful.
                </p>
                <div style="display: flex; gap: 10px;">
                    <button class="btn btn-danger" onclick="confirmReset()">RESET ADMIN SETTINGS</button>
                    <button class="btn btn-secondary" onclick="exportLogs()">EXPORT ACTIVITY LOGS</button>
                </div>
            </div>
        </div>

        <!-- Activity Log with Persistent Toggle -->
        <div class="activity-log" id="activityLog">
            <div class="activity-header" id="activityHeader" onclick="toggleActivity()">
                <h3>📋 ADMIN ACTIVITY LOG</h3>
                <div class="toggle-switch-btn" id="activityToggle">
                    <span class="on-text">ON</span>
                    <span class="off-text">OFF</span>
                </div>
            </div>
            <div class="activity-content" id="activityContent">
                <?php if (empty($admin_logs)): ?>
                    <div class="empty-log">No recent activity logged</div>
                <?php else: ?>
                    <?php foreach ($admin_logs as $log): ?>
                    <div class="log-item">
                        <div>
                            <div class="log-action"><?php echo htmlspecialchars($log['action']); ?></div>
                            <div class="log-details"><?php echo htmlspecialchars($log['details'] ?? ''); ?></div>
                        </div>
                        <div style="text-align: right;">
                            <div class="log-time"><?php echo date('d M H:i', strtotime($log['created_at'])); ?></div>
                            <div class="log-ip"><?php echo $log['ip_address']; ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // ============================================
        // PERSISTENT TOGGLE STATE USING LOCALSTORAGE
        // ============================================
        
        // Initialize toggle based on saved state
        document.addEventListener('DOMContentLoaded', function() {
            const activityHeader = document.getElementById('activityHeader');
            const activityContent = document.getElementById('activityContent');
            const activityToggle = document.getElementById('activityToggle');
            
            // Load saved state from localStorage
            const savedState = localStorage.getItem('admin_activity_toggle');
            
            // Apply saved state
            if (savedState === 'open') {
                activityHeader.classList.add('active');
                activityContent.classList.add('active');
                activityToggle.classList.add('active');
            } else {
                activityHeader.classList.remove('active');
                activityContent.classList.remove('active');
                activityToggle.classList.remove('active');
            }
        });

        // Toggle activity section with persistent state
        function toggleActivity() {
            const header = document.getElementById('activityHeader');
            const content = document.getElementById('activityContent');
            const toggle = document.getElementById('activityToggle');
            
            // Toggle classes
            header.classList.toggle('active');
            content.classList.toggle('active');
            toggle.classList.toggle('active');
            
            // Save state to localStorage
            const isOpen = content.classList.contains('active');
            localStorage.setItem('admin_activity_toggle', isOpen ? 'open' : 'closed');
        }

        // Password strength checker
        function checkPasswordStrength() {
            const password = document.getElementById('new_password').value;
            const strengthBar = document.getElementById('strengthBar');
            const strengthText = document.getElementById('strengthText');
            
            // Remove all classes
            strengthBar.className = 'strength-bar';
            
            if (password.length === 0) {
                strengthBar.style.width = '0';
                strengthText.textContent = 'Enter a password';
                return;
            }
            
            // Check strength
            let strength = 0;
            
            // Length check
            if (password.length >= 8) strength += 1;
            if (password.length >= 12) strength += 1;
            
            // Character variety
            if (/[a-z]/.test(password)) strength += 0.5;
            if (/[A-Z]/.test(password)) strength += 0.5;
            if (/[0-9]/.test(password)) strength += 0.5;
            if (/[^a-zA-Z0-9]/.test(password)) strength += 0.5;
            
            if (strength < 2) {
                strengthBar.classList.add('weak');
                strengthText.textContent = 'Weak password';
            } else if (strength < 3.5) {
                strengthBar.classList.add('medium');
                strengthText.textContent = 'Medium password';
            } else {
                strengthBar.classList.add('strong');
                strengthText.textContent = 'Strong password';
            }
        }

        // Confirm reset function
        function confirmReset() {
            if (confirm('⚠️ WARNING: This will reset all admin settings to default. Are you sure?')) {
                if (confirm('Type "RESET" to confirm this irreversible action:')) {
                    // Redirect to reset endpoint
                    window.location.href = 'reset_settings.php';
                }
            }
        }

        // Export logs function
        function exportLogs() {
            // Create a simple text export of logs
            let logs = '';
            document.querySelectorAll('.log-item').forEach(item => {
                const action = item.querySelector('.log-action').textContent;
                const details = item.querySelector('.log-details').textContent;
                const time = item.querySelector('.log-time').textContent;
                const ip = item.querySelector('.log-ip').textContent;
                logs += `[${time}] ${action} - ${details} (IP: ${ip})\n`;
            });
            
            const blob = new Blob([logs], { type: 'text/plain' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'admin_logs_' + new Date().toISOString().slice(0,10) + '.txt';
            a.click();
            URL.revokeObjectURL(url);
        }

        // Auto-hide success/error messages after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.success-message, .error-message').forEach(msg => {
                msg.style.transition = 'opacity 0.5s';
                msg.style.opacity = '0';
                setTimeout(() => msg.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>