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

// Get active promotions
$result = $conn->query("SELECT * FROM promo_codes WHERE is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE()) ORDER BY created_at DESC");
$active_promos = $result->fetch_all(MYSQLI_ASSOC);

// Get user's used promos
$stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id = ? AND promo_code_id IS NOT NULL ORDER BY created_at DESC");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
$used_promos = $result->fetch_all(MYSQLI_ASSOC);

// Handle promo code redemption
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['redeem_promo'])) {
    $promo_code = strtoupper(trim($_POST['promo_code']));
    
    // Check if promo exists and is active
    $stmt = $conn->prepare("SELECT * FROM promo_codes WHERE code = ? AND is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE()) AND (max_uses > times_used OR max_uses = 0)");
    $stmt->bind_param("s", $promo_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $promo = $result->fetch_assoc();
    
    if ($promo) {
        // Check if user already used this promo
        $checkStmt = $conn->prepare("SELECT id FROM transactions WHERE user_id = ? AND promo_code_id = ?");
        $checkStmt->bind_param("ii", $user['id'], $promo['id']);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult->num_rows == 0) {
            // Apply promo bonus
            $bonus_amount = $promo['bonus_percentage'];
            
            // Store in session for deposit
            $_SESSION['active_promo'] = [
                'id' => $promo['id'],
                'code' => $promo['code'],
                'bonus' => $bonus_amount,
                'min_deposit' => $promo['min_deposit']
            ];
            
            $success = "Promo code applied! Get $bonus_amount% bonus on your next deposit!";
        } else {
            $error = "You have already used this promo code";
        }
    } else {
        $error = "Invalid or expired promo code";
    }
}

// Get active bonus from session
$active_promo = $_SESSION['active_promo'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Promotions - MulaCrush</title>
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

        .back-btn {
            color: #8e9aaf;
            text-decoration: none;
            font-size: 13px;
        }

        .back-btn:hover {
            color: #ffd700;
        }

        /* Active Bonus Banner */
        .active-bonus {
            background: linear-gradient(135deg, #44ff44, #00cc44);
            color: #000;
            padding: 20px;
            border-radius: 40px;
            margin-bottom: 20px;
            text-align: center;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.02); }
            100% { transform: scale(1); }
        }

        .active-bonus .title {
            font-size: 18px;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .active-bonus .code {
            font-size: 24px;
            font-weight: 800;
            background: rgba(0,0,0,0.2);
            padding: 5px 15px;
            border-radius: 40px;
            display: inline-block;
            margin: 10px 0;
        }

        .active-bonus .bonus {
            font-size: 32px;
            font-weight: 800;
        }

        .active-bonus .min-deposit {
            font-size: 12px;
            opacity: 0.8;
        }

        /* Redeem Section */
        .redeem-section {
            background: #1a1e24;
            border-radius: 40px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .redeem-section h3 {
            color: #ffd700;
            margin-bottom: 15px;
            font-size: 16px;
        }

        .redeem-form {
            display: flex;
            gap: 10px;
        }

        .redeem-input {
            flex: 1;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 40px;
            padding: 15px;
            color: white;
            font-size: 16px;
            text-transform: uppercase;
        }

        .redeem-input:focus {
            outline: none;
            border-color: #ffd700;
        }

        .redeem-btn {
            background: #ffd700;
            color: #000;
            border: none;
            padding: 0 25px;
            border-radius: 40px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }

        .redeem-btn:hover {
            transform: scale(0.95);
        }

        /* Message */
        .success-message {
            background: rgba(68, 255, 68, 0.2);
            border: 1px solid #44ff44;
            color: #44ff44;
            padding: 15px;
            border-radius: 40px;
            margin-bottom: 20px;
            text-align: center;
        }

        .error-message {
            background: rgba(255, 68, 68, 0.2);
            border: 1px solid #ff4444;
            color: #ff4444;
            padding: 15px;
            border-radius: 40px;
            margin-bottom: 20px;
            text-align: center;
        }

        /* Promo Cards */
        .promo-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 15px;
            margin-bottom: 20px;
        }

        .promo-card {
            background: linear-gradient(135deg, #1a1e24, #252b38);
            border-radius: 40px;
            padding: 20px;
            border: 2px solid transparent;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
        }

        .promo-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, rgba(255,215,0,0.1) 0%, transparent 70%);
            border-radius: 50%;
        }

        .promo-card.highlight {
            border-color: #ffd700;
            box-shadow: 0 0 30px rgba(255,215,0,0.3);
        }

        .promo-tag {
            position: absolute;
            top: 20px;
            right: 20px;
            background: #ffd700;
            color: #000;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 700;
            z-index: 1;
        }

        .promo-code {
            font-size: 28px;
            font-weight: 800;
            color: #ffd700;
            margin-bottom: 10px;
            letter-spacing: 2px;
        }

        .promo-bonus {
            font-size: 48px;
            font-weight: 800;
            color: #44ff44;
            margin-bottom: 10px;
        }

        .promo-desc {
            color: #8e9aaf;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .promo-details {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
            font-size: 12px;
        }

        .promo-detail {
            display: flex;
            flex-direction: column;
        }

        .detail-label {
            color: #8e9aaf;
        }

        .detail-value {
            color: #ffd700;
            font-weight: 600;
        }

        .promo-uses {
            font-size: 11px;
            color: #8e9aaf;
        }

        .apply-btn {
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

        .apply-btn:hover {
            transform: scale(0.98);
        }

        .apply-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Used Promos */
        .used-promos {
            background: #1a1e24;
            border-radius: 40px;
            padding: 20px;
            margin-top: 20px;
        }

        .used-promos h3 {
            color: #ffd700;
            margin-bottom: 15px;
            font-size: 16px;
        }

        .used-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #2a2f3a;
        }

        .used-item:last-child {
            border-bottom: none;
        }

        .used-code {
            font-weight: 700;
            color: #ffd700;
        }

        .used-date {
            font-size: 11px;
            color: #8e9aaf;
        }

        .used-amount {
            color: #44ff44;
            font-size: 14px;
            font-weight: 600;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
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
        <!-- Header -->
        <div class="header">
            <h1>🎁 PROMOTIONS</h1>
            <a href="menu.php" class="back-btn">← Back</a>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($success)): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
        <div class="error-message">❌ <?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Active Bonus Banner -->
        <?php if ($active_promo): ?>
        <div class="active-bonus">
            <div class="title">🎯 ACTIVE BONUS</div>
            <div class="code"><?php echo $active_promo['code']; ?></div>
            <div class="bonus">+<?php echo $active_promo['bonus']; ?>%</div>
            <div class="min-deposit">Min. Deposit: KES <?php echo number_format($active_promo['min_deposit'], 2); ?></div>
            <a href="wallet.php" class="apply-btn" style="background: #000; color: #ffd700; margin-top: 15px;">DEPOSIT NOW</a>
        </div>
        <?php endif; ?>

        <!-- Redeem Promo Code -->
        <div class="redeem-section">
            <h3>🔑 HAVE A PROMO CODE?</h3>
            <form method="POST" class="redeem-form">
                <input type="text" name="promo_code" class="redeem-input" placeholder="ENTER CODE" maxlength="20" required>
                <button type="submit" name="redeem_promo" class="redeem-btn">REDEEM</button>
            </form>
        </div>

        <!-- Active Promotions -->
        <h3 style="color: #ffd700; margin-bottom: 15px;">🔥 ACTIVE PROMOTIONS</h3>
        
        <?php if (empty($active_promos)): ?>
        <div class="empty-state">
            <div class="empty-icon">🎁</div>
            <div class="empty-title">No Active Promotions</div>
            <div class="empty-text">Check back later for new offers!</div>
        </div>
        <?php else: ?>
        <div class="promo-grid">
            <?php foreach ($active_promos as $promo): ?>
            <div class="promo-card <?php echo ($active_promo && $active_promo['id'] == $promo['id']) ? 'highlight' : ''; ?>">
                <span class="promo-tag">
                    <?php echo $promo['max_uses'] ? $promo['times_used'] . '/' . $promo['max_uses'] . ' used' : 'Unlimited'; ?>
                </span>
                <div class="promo-code"><?php echo $promo['code']; ?></div>
                <div class="promo-bonus">+<?php echo $promo['bonus_percentage']; ?>%</div>
                <div class="promo-desc">Bonus on your next deposit</div>
                <div class="promo-details">
                    <div class="promo-detail">
                        <span class="detail-label">Min Deposit</span>
                        <span class="detail-value">KES <?php echo number_format($promo['min_deposit'], 2); ?></span>
                    </div>
                    <div class="promo-detail">
                        <span class="detail-label">Expires</span>
                        <span class="detail-value"><?php echo $promo['expiry_date'] ? date('d M Y', strtotime($promo['expiry_date'])) : 'Never'; ?></span>
                    </div>
                </div>
                
                <?php if ($active_promo && $active_promo['id'] == $promo['id']): ?>
                <button class="apply-btn" disabled>✓ ACTIVE</button>
                <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="promo_code" value="<?php echo $promo['code']; ?>">
                    <button type="submit" name="redeem_promo" class="apply-btn">APPLY CODE</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Recently Used Promos -->
        <?php if (!empty($used_promos)): ?>
        <div class="used-promos">
            <h3>📋 RECENTLY USED</h3>
            <?php foreach (array_slice($used_promos, 0, 5) as $used): ?>
            <?php
            // Get promo details
            $stmt = $conn->prepare("SELECT * FROM promo_codes WHERE id = ?");
            $stmt->bind_param("i", $used['promo_code_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            $promo_details = $result->fetch_assoc();
            ?>
            <div class="used-item">
                <div>
                    <span class="used-code"><?php echo $promo_details ? $promo_details['code'] : 'PROMO'; ?></span>
                    <div class="used-date"><?php echo date('d M Y', strtotime($used['created_at'])); ?></div>
                </div>
                <span class="used-amount">+<?php echo $promo_details ? $promo_details['bonus_percentage'] : 0; ?>% bonus</span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Info Section -->
        <div style="background: #1a1e24; border-radius: 40px; padding: 15px; margin-top: 20px; font-size: 12px; color: #8e9aaf;">
            <p>💡 <strong>How it works:</strong></p>
            <p>1. Enter a valid promo code above</p>
            <p>2. The bonus will be applied to your next deposit</p>
            <p>3. Make a deposit meeting the minimum requirement</p>
            <p>4. Bonus is automatically added to your balance</p>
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