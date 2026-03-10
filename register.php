<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
// Include notification triggers
require_once 'admin/notification_triggers.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $referral_code = $_POST['referral'] ?? '';
    
    // Validate
    $errors = [];
    
    if (strlen($username) < 3) {
        $errors[] = "Username must be at least 3 characters";
    }
    
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = "Username can only contain letters, numbers, and underscores";
    }
    
    // Format phone
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (substr($phone, 0, 1) == '0') {
        $phone = '254' . substr($phone, 1);
    } elseif (substr($phone, 0, 4) == '2547' && strlen($phone) == 12) {
        // Valid format
    } else {
        $errors[] = "Invalid phone number format. Use 07XXXXXXXX or 2547XXXXXXXX";
    }
    
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters";
    }
    
    if ($password != $confirm) {
        $errors[] = "Passwords do not match";
    }
    
    // Check if user exists
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR phone = ?");
    $stmt->bind_param("ss", $username, $phone);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $errors[] = "Username or phone already exists";
    }
    
    // Check if referral code exists
    $referrer_id = null;
    $referrer_username = null;
    if (!empty($referral_code)) {
        $stmt = $conn->prepare("SELECT id, username FROM users WHERE referral_code = ?");
        $stmt->bind_param("s", $referral_code);
        $stmt->execute();
        $result = $stmt->get_result();
        $referrer = $result->fetch_assoc();
        if ($referrer) {
            $referrer_id = $referrer['id'];
            $referrer_username = $referrer['username'];
        } else {
            $errors[] = "Invalid referral code";
        }
    }
    
    if (empty($errors)) {
        // Hash password
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        
        // Generate unique referral code for new user
        $new_ref_code = strtoupper(substr(md5(uniqid()), 0, 8));
        
        // IMPORTANT: Set correct initial balances
        // real_balance = 0, demo_balance = 500, account_type = 'demo'
        $real_balance = 0.00;
        $demo_balance = 500.00;
        $account_type = 'demo';
        
        // Insert user with correct default values
        $stmt = $conn->prepare("INSERT INTO users (username, phone, password, referral_code, referred_by, account_type, balance, demo_balance, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssssisdd", $username, $phone, $hashed, $new_ref_code, $referrer_id, $account_type, $real_balance, $demo_balance);
        
        if ($stmt->execute()) {
            $user_id = $conn->insert_id;
            
            // Send notification for new user registration
            NotificationTriggers::userRegistered($user_id, $username, $phone);
            
            // If referred by someone, create referral record and send notification
            if ($referrer_id) {
                $stmt = $conn->prepare("INSERT INTO referrals (referrer_id, referred_id, referral_code, status) VALUES (?, ?, ?, 'pending')");
                $stmt->bind_param("iis", $referrer_id, $user_id, $referral_code);
                $stmt->execute();
                
                // Send notification for new referral
                NotificationTriggers::referralCreated($referrer_id, $user_id, $username, $referrer_username);
            }
            
            // Log the user in
            $_SESSION['user_id'] = $user_id;
            
            // Redirect to game
            header("Location: index.php");
            exit();
        } else {
            $errors[] = "Registration failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - MulaCrush</title>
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

        .register-container {
            max-width: 450px;
            width: 100%;
        }

        .register-box {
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

        .form-group small {
            display: block;
            margin-top: 5px;
            color: #8e9aaf;
            font-size: 11px;
        }

        .form-group.checkbox {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-group.checkbox input {
            width: auto;
        }

        .btn-register {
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

        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(255, 215, 0, 0.3);
        }

        .error-list {
            background: rgba(255, 68, 68, 0.1);
            border: 1px solid #ff4444;
            border-radius: 40px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .error-list ul {
            color: #ff4444;
            margin-left: 20px;
        }

        .auth-link {
            text-align: center;
            margin-top: 20px;
            color: #8e9aaf;
        }

        .auth-link a {
            color: #ffd700;
            text-decoration: none;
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

        .info-box {
            background: rgba(255, 215, 0, 0.1);
            border: 1px solid #ffd700;
            border-radius: 40px;
            padding: 15px;
            margin-bottom: 20px;
            text-align: center;
            font-size: 14px;
        }

        .info-box strong {
            color: #ffd700;
            font-size: 16px;
        }

        .info-box p {
            color: #8e9aaf;
            margin-top: 5px;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-box">
            <div class="logo">MULA<span>CRUSH</span></div>
            <div class="tagline">Crash the game, multiply your money!</div>
            
            <!-- Info Box -->
            <div class="info-box">
                <strong>🎮 Welcome Bonus!</strong>
                <p>You'll receive KES 500 DEMO balance to start playing. Real balance starts at 0 until you deposit.</p>
            </div>
            
            <!-- Referral Info -->
            <?php if (isset($_GET['ref'])): ?>
            <div class="info-box" style="border-color: #44ff44;">
                <strong>🎉 YOU WERE REFERRED!</strong>
                <p>You'll get KES 500 demo balance, and your referrer gets KES 300 when you deposit KES 149+</p>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="error-list">
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo $error; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Choose a username" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                    <small>Letters, numbers, and underscores only</small>
                </div>
                
                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="tel" name="phone" placeholder="e.g. 0712345678" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" required>
                    <small>Enter your Kenyan mobile number</small>
                </div>
                
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" required>
                    <small>Minimum 6 characters</small>
                </div>
                
                <div class="form-group">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password" required>
                </div>
                
                <div class="form-group">
                    <label>Referral Code (Optional)</label>
                    <input type="text" name="referral" placeholder="Enter referral code" value="<?php echo htmlspecialchars($_GET['ref'] ?? ($_POST['referral'] ?? '')); ?>">
                    <small>Enter a referral code to get your referrer rewarded</small>
                </div>
                
                <div class="form-group checkbox">
                    <input type="checkbox" name="terms" id="terms" required>
                    <label for="terms">I agree to the Terms of Use</label>
                </div>
                
                <button type="submit" class="btn-register">CREATE ACCOUNT →</button>
            </form>
            
            <p class="auth-link">Already have an account? <a href="login.php">Login</a></p>
            
            <div class="back-home">
                <a href="index.php">← Back to Game</a>
            </div>
        </div>
    </div>
</body>
</html>