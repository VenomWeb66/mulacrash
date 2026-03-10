<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR phone = ?");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        
        // Check if user is admin and redirect accordingly
        if ($user['is_admin'] == 1) {
            header("Location: admin/index.php");
        } else {
            // Regular users go to index.php (game page)
            header("Location: index.php");
        }
        exit();
    } else {
        $error = "Invalid username or password";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - MulaCrush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #0a0c0f, #000);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-container {
            max-width: 400px;
            width: 100%;
        }

        .login-box {
            background: #1a1e24;
            border-radius: 40px;
            padding: 40px 30px;
            border: 2px solid #ffd700;
            box-shadow: 0 20px 40px rgba(255, 215, 0, 0.2);
        }

        .logo {
            font-size: 32px;
            font-weight: 800;
            color: #ffd700;
            text-align: center;
            margin-bottom: 10px;
            letter-spacing: 1px;
        }

        .logo span {
            color: white;
        }

        .tagline {
            color: #8e9aaf;
            font-size: 14px;
            text-align: center;
            margin-bottom: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #8e9aaf;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-group input {
            width: 100%;
            padding: 15px 20px;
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

        .login-btn {
            width: 100%;
            padding: 16px;
            background: #ffd700;
            color: #000;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(255, 215, 0, 0.3);
        }

        .error-message {
            background: rgba(255, 68, 68, 0.1);
            border: 1px solid #ff4444;
            color: #ff4444;
            padding: 12px 20px;
            border-radius: 40px;
            margin-bottom: 20px;
            text-align: center;
        }

        .links {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
        }

        .links a {
            color: #8e9aaf;
            text-decoration: none;
            font-size: 13px;
            transition: color 0.3s;
        }

        .links a:hover {
            color: #ffd700;
        }

        .back-home {
            text-align: center;
            margin-top: 20px;
        }

        .back-home a {
            color: #8e9aaf;
            text-decoration: none;
            font-size: 13px;
        }

        .back-home a:hover {
            color: #ffd700;
        }

        /* Forgot Password Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.95);
            justify-content: center;
            align-items: center;
            z-index: 10000;
            padding: 20px;
        }

        .modal-content {
            background: #1a1e24;
            border-radius: 40px;
            padding: 30px;
            width: 100%;
            max-width: 350px;
            border: 2px solid #ffd700;
        }

        .modal-content h2 {
            color: #ffd700;
            margin-bottom: 10px;
            text-align: center;
            font-size: 22px;
        }

        .modal-content p {
            color: #8e9aaf;
            font-size: 13px;
            text-align: center;
            margin-bottom: 20px;
        }

        .modal-input {
            width: 100%;
            padding: 15px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 40px;
            color: white;
            font-size: 16px;
            margin-bottom: 15px;
            text-align: center;
        }

        .modal-input:focus {
            outline: none;
            border-color: #ffd700;
        }

        .modal-buttons {
            display: flex;
            gap: 10px;
        }

        .modal-btn {
            flex: 1;
            padding: 14px;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .modal-btn.confirm {
            background: #ffd700;
            color: #000;
        }

        .modal-btn.cancel {
            background: #2a2f3a;
            color: white;
        }

        .modal-btn:active {
            transform: scale(0.95);
        }

        .modal-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .timer-text {
            color: #ffd700;
            font-size: 14px;
            text-align: center;
            margin-top: 10px;
        }

        .resend-link {
            color: #ffd700;
            text-decoration: none;
            font-size: 13px;
            cursor: pointer;
            text-align: center;
            display: block;
            margin-top: 10px;
        }

        .resend-link:hover {
            text-decoration: underline;
        }

        .resend-link:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .user-info-display {
            background: #2a2f3a;
            border-radius: 40px;
            padding: 15px;
            margin-bottom: 20px;
            text-align: center;
        }

        .user-info-display .username {
            color: #ffd700;
            font-size: 18px;
            font-weight: 700;
        }

        .user-info-display .phone {
            color: #8e9aaf;
            font-size: 14px;
            margin-top: 5px;
        }

        /* Notification */
        .notification-container {
            position: fixed;
            top: 20px;
            left: 0;
            right: 0;
            display: flex;
            justify-content: center;
            pointer-events: none;
            z-index: 9999;
        }

        .notification {
            background: #1a1e24;
            border: 2px solid #ffd700;
            border-radius: 40px;
            padding: 12px 24px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.5);
            max-width: 320px;
            width: auto;
            text-align: center;
            transform: translateY(-20px);
            opacity: 0;
            transition: transform 0.3s ease, opacity 0.3s ease;
            pointer-events: auto;
            backdrop-filter: blur(10px);
        }

        .notification.show {
            transform: translateY(0);
            opacity: 1;
        }

        .notification.success {
            border-color: #44ff44;
        }

        .notification.error {
            border-color: #ff4444;
        }

        .notification-content {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .notification-icon {
            font-size: 20px;
        }

        .notification-message {
            font-size: 14px;
            font-weight: 500;
            color: white;
        }
    </style>
</head>
<body>
    <!-- Notification Container -->
    <div class="notification-container" id="notificationContainer"></div>

    <div class="login-container">
        <div class="login-box">
            <div class="logo">MULA<span>CRUSH</span></div>
            <div class="tagline">Crash the game, multiply your money!</div>
            
            <?php if (isset($error)): ?>
                <div class="error-message">❌ <?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label>Username or Phone</label>
                    <input type="text" name="username" placeholder="Enter username or phone" required>
                </div>
                
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Enter password" required>
                </div>
                
                <button type="submit" class="login-btn">LOGIN →</button>
            </form>
            
            <div class="links">
                <a href="register.php">Create Account</a>
                <a href="#" onclick="showForgotPasswordModal()">Forgot Password?</a>
            </div>
            
            <div class="back-home">
                <a href="index.php">← Back to Game</a>
            </div>
        </div>
    </div>

    <!-- Forgot Password Modal - Step 1: Enter Username/Phone -->
    <div class="modal" id="forgotPasswordModal">
        <div class="modal-content">
            <h2>🔐 Reset Password</h2>
            <p>Enter your username or phone number to verify</p>
            <input type="text" id="resetIdentifier" class="modal-input" placeholder="Username or phone number">
            <div class="modal-buttons">
                <button class="modal-btn confirm" onclick="checkUser()" id="checkUserBtn">VERIFY ACCOUNT</button>
                <button class="modal-btn cancel" onclick="hideForgotPasswordModal()">CANCEL</button>
            </div>
        </div>
    </div>

    <!-- User Confirmation Modal - Step 2: Confirm User -->
    <div class="modal" id="userConfirmModal">
        <div class="modal-content">
            <h2>👤 Account Found</h2>
            <div class="user-info-display">
                <div class="username" id="foundUsername"></div>
                <div class="phone" id="foundPhone"></div>
            </div>
            <p>We'll send an OTP to this phone number to reset your password</p>
            <div class="modal-buttons">
                <button class="modal-btn confirm" onclick="sendOTP()" id="sendOTPBtn">SEND OTP</button>
                <button class="modal-btn cancel" onclick="hideUserConfirmModal()">CANCEL</button>
            </div>
        </div>
    </div>

    <!-- OTP Verification Modal - Step 3: Verify OTP -->
    <div class="modal" id="otpVerificationModal">
        <div class="modal-content">
            <h2>📱 Verify OTP</h2>
            <p>Enter the 6-digit code sent to <span id="otpPhoneDisplay"></span></p>
            <input type="text" id="otpCode" class="modal-input" placeholder="000000" maxlength="6">
            <div class="timer-text" id="otpTimer">Time remaining: 05:00</div>
            <div class="modal-buttons">
                <button class="modal-btn confirm" onclick="verifyOTP()" id="verifyOTPBtn">VERIFY</button>
                <button class="modal-btn cancel" onclick="hideOTPModal()">CANCEL</button>
            </div>
            <a class="resend-link" onclick="resendOTP()" id="resendOTPLink">Resend OTP</a>
        </div>
    </div>

    <!-- New Password Modal - Step 4: Set New Password -->
    <div class="modal" id="newPasswordModal">
        <div class="modal-content">
            <h2>🔑 New Password</h2>
            <p>Enter your new password</p>
            <input type="password" id="newPassword" class="modal-input" placeholder="New password" minlength="6">
            <input type="password" id="confirmPassword" class="modal-input" placeholder="Confirm password" minlength="6">
            <div class="modal-buttons">
                <button class="modal-btn confirm" onclick="resetPassword()" id="resetPasswordBtn">RESET PASSWORD</button>
                <button class="modal-btn cancel" onclick="hideAllModals()">CANCEL</button>
            </div>
        </div>
    </div>

    <script>
        // Notification function
        let notificationTimeout = null;
        
        function showNotification(message, type = 'info') {
            let container = document.getElementById('notificationContainer');
            
            // Clear previous notification
            container.innerHTML = '';
            
            // Create new notification
            let notification = document.createElement('div');
            notification.className = 'notification ' + type;
            
            let icon = 'ℹ️';
            if (type === 'success') icon = '✅';
            if (type === 'error') icon = '❌';
            if (type === 'warning') icon = '⚠️';
            
            notification.innerHTML = `
                <div class="notification-content">
                    <span class="notification-icon">${icon}</span>
                    <span class="notification-message">${message}</span>
                </div>
            `;
            
            container.appendChild(notification);
            
            // Trigger animation
            setTimeout(() => {
                notification.classList.add('show');
            }, 10);
            
            // Clear previous timeout
            if (notificationTimeout) {
                clearTimeout(notificationTimeout);
            }
            
            // Auto remove after 3 seconds
            notificationTimeout = setTimeout(() => {
                if (notification) {
                    notification.classList.remove('show');
                    setTimeout(() => {
                        if (notification.parentNode) {
                            notification.remove();
                        }
                    }, 300);
                }
            }, 3000);
        }

        // OTP State
        let currentUser = null;
        let currentPhone = '';
        let currentUsername = '';
        let currentOTP = '';
        let otpTimer = null;
        let timeLeft = 300; // 5 minutes in seconds

        // Modal functions
        function showForgotPasswordModal() {
            document.getElementById('forgotPasswordModal').style.display = 'flex';
            document.getElementById('resetIdentifier').value = '';
        }

        function hideForgotPasswordModal() {
            document.getElementById('forgotPasswordModal').style.display = 'none';
        }

        function showUserConfirmModal() {
            document.getElementById('userConfirmModal').style.display = 'flex';
        }

        function hideUserConfirmModal() {
            document.getElementById('userConfirmModal').style.display = 'none';
        }

        function showOTPModal() {
            document.getElementById('otpVerificationModal').style.display = 'flex';
            startOTPTimer();
        }

        function hideOTPModal() {
            document.getElementById('otpVerificationModal').style.display = 'none';
            if (otpTimer) clearInterval(otpTimer);
        }

        function showNewPasswordModal() {
            document.getElementById('newPasswordModal').style.display = 'flex';
        }

        function hideNewPasswordModal() {
            document.getElementById('newPasswordModal').style.display = 'none';
        }

        function hideAllModals() {
            hideForgotPasswordModal();
            hideUserConfirmModal();
            hideOTPModal();
            hideNewPasswordModal();
            if (otpTimer) clearInterval(otpTimer);
            currentUser = null;
        }

        // Format phone number
        function formatPhone(phone) {
            // Remove any non-numeric characters
            phone = phone.replace(/\D/g, '');
            
            // If starts with 0, replace with 254
            if (phone.startsWith('0')) {
                phone = '254' + phone.substring(1);
            }
            
            // If doesn't start with 254, add it
            if (!phone.startsWith('254')) {
                phone = '254' + phone;
            }
            
            return phone;
        }

        // Check if user exists in database
        function checkUser() {
            let identifier = document.getElementById('resetIdentifier').value.trim();
            
            if (!identifier) {
                showNotification('Please enter username or phone number', 'error');
                return;
            }
            
            // Disable button to prevent multiple clicks
            let checkBtn = document.getElementById('checkUserBtn');
            checkBtn.disabled = true;
            checkBtn.textContent = 'CHECKING...';
            
            // Call API to check user
            fetch('api/check_user.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    identifier: identifier
                })
            })
            .then(response => response.json())
            .then(data => {
                checkBtn.disabled = false;
                checkBtn.textContent = 'VERIFY ACCOUNT';
                
                if (data.success) {
                    // User found
                    currentUser = data.user;
                    currentUsername = data.user.username;
                    currentPhone = data.user.phone;
                    
                    // Display user info
                    document.getElementById('foundUsername').textContent = '@' + data.user.username;
                    document.getElementById('foundPhone').textContent = data.user.phone;
                    
                    // Hide forgot password modal and show confirmation
                    hideForgotPasswordModal();
                    showUserConfirmModal();
                } else {
                    // User not found
                    showNotification(data.message || 'Account not found', 'error');
                }
            })
            .catch(error => {
                checkBtn.disabled = false;
                checkBtn.textContent = 'VERIFY ACCOUNT';
                showNotification('Network error. Please try again.', 'error');
                console.error('Error:', error);
            });
        }

        // Send OTP
        function sendOTP() {
            if (!currentUser) {
                showNotification('User information missing', 'error');
                return;
            }
            
            let sendBtn = document.getElementById('sendOTPBtn');
            sendBtn.disabled = true;
            sendBtn.textContent = 'SENDING...';
            
            // Here you'll integrate with your OTP API
            fetch('api/send_otp.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    phone: currentPhone,
                    username: currentUsername,
                    action: 'send_otp'
                })
            })
            .then(response => response.json())
            .then(data => {
                sendBtn.disabled = false;
                sendBtn.textContent = 'SEND OTP';
                
                if (data.success) {
                    currentOTP = data.otp; // Store for verification
                    showNotification('OTP sent successfully!', 'success');
                    hideUserConfirmModal();
                    document.getElementById('otpPhoneDisplay').textContent = currentPhone;
                    showOTPModal();
                } else {
                    showNotification(data.message || 'Failed to send OTP', 'error');
                }
            })
            .catch(error => {
                sendBtn.disabled = false;
                sendBtn.textContent = 'SEND OTP';
                showNotification('Network error. Please try again.', 'error');
                console.error('Error:', error);
            });
        }

        // Verify OTP
        function verifyOTP() {
            let otp = document.getElementById('otpCode').value;
            
            if (otp.length !== 6) {
                showNotification('Please enter 6-digit OTP', 'error');
                return;
            }
            
            let verifyBtn = document.getElementById('verifyOTPBtn');
            verifyBtn.disabled = true;
            verifyBtn.textContent = 'VERIFYING...';
            
            // Verify OTP with your API
            fetch('api/verify_otp.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    phone: currentPhone,
                    otp: otp,
                    action: 'verify_otp'
                })
            })
            .then(response => response.json())
            .then(data => {
                verifyBtn.disabled = false;
                verifyBtn.textContent = 'VERIFY';
                
                if (data.success) {
                    showNotification('OTP verified!', 'success');
                    hideOTPModal();
                    showNewPasswordModal();
                } else {
                    showNotification('Invalid OTP', 'error');
                }
            })
            .catch(error => {
                verifyBtn.disabled = false;
                verifyBtn.textContent = 'VERIFY';
                showNotification('Verification failed', 'error');
                console.error('Error:', error);
            });
        }

        // Resend OTP
        function resendOTP() {
            let resendLink = document.getElementById('resendOTPLink');
            resendLink.style.pointerEvents = 'none';
            resendLink.style.opacity = '0.5';
            
            fetch('api/send_otp.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    phone: currentPhone,
                    username: currentUsername,
                    action: 'resend_otp'
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    currentOTP = data.otp;
                    showNotification('OTP resent!', 'success');
                    resetOTPTimer();
                } else {
                    showNotification('Failed to resend OTP', 'error');
                }
                
                resendLink.style.pointerEvents = 'auto';
                resendLink.style.opacity = '1';
            })
            .catch(error => {
                showNotification('Network error', 'error');
                resendLink.style.pointerEvents = 'auto';
                resendLink.style.opacity = '1';
                console.error('Error:', error);
            });
        }

        // Reset password
        function resetPassword() {
            let newPass = document.getElementById('newPassword').value;
            let confirmPass = document.getElementById('confirmPassword').value;
            
            if (newPass.length < 6) {
                showNotification('Password must be at least 6 characters', 'error');
                return;
            }
            
            if (newPass !== confirmPass) {
                showNotification('Passwords do not match', 'error');
                return;
            }
            
            let resetBtn = document.getElementById('resetPasswordBtn');
            resetBtn.disabled = true;
            resetBtn.textContent = 'UPDATING...';
            
            // Update password in database
            fetch('api/reset_password.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    phone: currentPhone,
                    password: newPass
                })
            })
            .then(response => response.json())
            .then(data => {
                resetBtn.disabled = false;
                resetBtn.textContent = 'RESET PASSWORD';
                
                if (data.success) {
                    showNotification('Password reset successfully! You can now login.', 'success');
                    hideAllModals();
                    
                    // Clear form
                    document.getElementById('newPassword').value = '';
                    document.getElementById('confirmPassword').value = '';
                    document.getElementById('otpCode').value = '';
                    currentUser = null;
                } else {
                    showNotification(data.message || 'Failed to reset password', 'error');
                }
            })
            .catch(error => {
                resetBtn.disabled = false;
                resetBtn.textContent = 'RESET PASSWORD';
                showNotification('Network error. Please try again.', 'error');
                console.error('Error:', error);
            });
        }

        // OTP Timer
        function startOTPTimer() {
            timeLeft = 300;
            updateTimerDisplay();
            
            if (otpTimer) clearInterval(otpTimer);
            
            otpTimer = setInterval(() => {
                timeLeft--;
                updateTimerDisplay();
                
                if (timeLeft <= 0) {
                    clearInterval(otpTimer);
                    document.getElementById('otpTimer').textContent = 'OTP expired';
                    document.getElementById('resendOTPLink').style.pointerEvents = 'auto';
                    document.getElementById('resendOTPLink').style.opacity = '1';
                }
            }, 1000);
        }

        function resetOTPTimer() {
            timeLeft = 300;
            updateTimerDisplay();
        }

        function updateTimerDisplay() {
            let minutes = Math.floor(timeLeft / 60);
            let seconds = timeLeft % 60;
            document.getElementById('otpTimer').textContent = 
                `Time remaining: ${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            let modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target == modal) {
                    modal.style.display = 'none';
                    if (otpTimer) clearInterval(otpTimer);
                    currentUser = null;
                }
            }
        }
    </script>
</body>
</html>