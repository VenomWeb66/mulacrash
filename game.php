<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get current user if logged in
$isLoggedIn = Auth::isLoggedIn();
$isAdmin = Auth::isAdmin();
$currentUser = $isLoggedIn ? Auth::currentUser() : null;

// Safely get balance values with defaults -直接从数据库读取
$balance = 0;
$demoBalance = 500;

if ($currentUser) {
    // IMPORTANT: These values come from database, not session
    $balance = isset($currentUser['balance']) ? floatval($currentUser['balance']) : 0;
    $demoBalance = isset($currentUser['demo_balance']) ? floatval($currentUser['demo_balance']) : 500;
}

// ============================================
// Get game settings from DATABASE
// ============================================
$settings = [
    'multiplier_type' => 'random',
    'fixed_crash_point' => 2.0,
    'house_edge' => 5,
    'game_paused' => 0,
    'risk_profile' => 'normal',
    'min_deposit' => 149,
    'max_withdrawal' => 50000,
    'withdrawal_fee' => 0
];

try {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    $result = $conn->query("SELECT * FROM settings WHERE id = 1");
    if ($result && $result->num_rows > 0) {
        $db_settings = $result->fetch_assoc();
        $settings['multiplier_type'] = $db_settings['multiplier_type'] ?? 'random';
        $settings['fixed_crash_point'] = floatval($db_settings['fixed_crash_point'] ?? 2.0);
        $settings['house_edge'] = floatval($db_settings['house_edge'] ?? 5);
        $settings['game_paused'] = intval($db_settings['game_paused'] ?? 0);
        $settings['risk_profile'] = $db_settings['risk_profile'] ?? 'normal';
        $settings['min_deposit'] = floatval($db_settings['min_deposit'] ?? 149);
        $settings['max_withdrawal'] = floatval($db_settings['max_withdrawal'] ?? 50000);
        $settings['withdrawal_fee'] = floatval($db_settings['withdrawal_fee'] ?? 0);
    }
} catch (Exception $e) {
    error_log("Settings error: " . $e->getMessage());
}

$forcedMultiplier = 0;
if ($isAdmin && isset($_SESSION['forced_multiplier']) && $_SESSION['forced_multiplier'] > 0) {
    $forcedMultiplier = floatval($_SESSION['forced_multiplier']);
}

$multiplierType = $settings['multiplier_type'];
$fixedCrashPoint = $settings['fixed_crash_point'];
$houseEdge = $settings['house_edge'];
$gamePaused = $settings['game_paused'];
$riskProfile = $settings['risk_profile'];
$minDeposit = $settings['min_deposit'];

// Get round history
$history = [];
try {
    $result = $conn->query("SELECT crash_point FROM round_history ORDER BY id DESC LIMIT 5");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $history[] = floatval($row['crash_point']);
        }
    }
} catch (Exception $e) {
    error_log("History error: " . $e->getMessage());
}

while (count($history) < 5) {
    $history[] = 1.00 + (mt_rand(0, 900) / 100);
}

// Check for any pending deposits from session - SHARED with wallet.php
$pendingDeposit = isset($_SESSION['pending_deposit']) ? $_SESSION['pending_deposit'] : null;
$pendingDepositTime = isset($_SESSION['pending_deposit_time']) ? $_SESSION['pending_deposit_time'] : 0;
$currentTime = time();
$depositExpired = ($pendingDeposit && ($currentTime - $pendingDepositTime) > 60); // 60 seconds timeout

// Clear expired pending deposit
if ($pendingDeposit && $depositExpired) {
    unset($_SESSION['pending_deposit']);
    unset($_SESSION['pending_deposit_time']);
    $pendingDeposit = null;
}

// Check for any pending bets from session
$pendingBet = isset($_SESSION['pending_bet']) ? $_SESSION['pending_bet'] : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Mula Crush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: linear-gradient(135deg, #0b0b1a 0%, #1a1a2e 100%);
            color: white;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 10px;
        }

        .phone-frame {
            max-width: 400px;
            width: 100%;
            background: #0f0f1f;
            border-radius: 30px;
            padding: 16px 12px 80px;
            border: 1px solid #2a2a3a;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.5);
            position: relative;
            min-height: 600px;
        }

        /* Fixed Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #1a1e24;
            display: flex;
            justify-content: space-around;
            padding: 12px 0 16px;
            border-top: 2px solid #ffd700;
            max-width: 400px;
            margin: 0 auto;
            border-radius: 30px 30px 0 0;
            backdrop-filter: blur(10px);
            z-index: 1000;
            box-shadow: 0 -5px 20px rgba(0,0,0,0.5);
        }

        .nav-item {
            color: #8e9aaf;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.2s;
            padding: 8px 16px;
            border-radius: 30px;
        }

        .nav-item.active {
            color: #ffd700;
            background: rgba(255, 215, 0, 0.1);
        }

        .nav-icon {
            font-size: 24px;
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .logo {
            font-size: 22px;
            font-weight: 800;
            background: linear-gradient(135deg, #fff, #c0c0ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .logo span {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* Combined Balance Display */
        .balance-row {
            display: flex;
            gap: 8px;
        }

        .balance-item {
            background: #1a1a2e;
            border-radius: 30px;
            padding: 6px 14px;
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            border: 1px solid #2a2a3a;
        }

        .balance-item.demo {
            border-color: #ffd700;
        }

        .balance-item.real {
            border-color: #00c853;
        }

        .balance-label {
            color: #8b8ba0;
        }

        .balance-value.demo {
            color: #ffd700;
            font-weight: 700;
        }

        .balance-value.real {
            color: #00c853;
            font-weight: 700;
        }

        /* ============================================
           PENDING DEPOSIT INDICATOR - Same as wallet.php
           ============================================ */
        .pending-deposit {
            background: linear-gradient(135deg, #1a3a3a, #2a4a4a);
            border: 2px solid #ffaa00;
            border-radius: 40px;
            padding: 12px 20px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: pulse 2s infinite;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .pending-deposit::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,170,0,0.1), transparent);
            animation: shine 3s infinite;
        }

        @keyframes shine {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }

        .pending-deposit.hidden {
            display: none;
        }

        .pending-deposit.fade-out {
            opacity: 0;
            transform: translateY(-10px);
        }

        .pending-deposit.success {
            background: linear-gradient(135deg, #1a4a1a, #2a5a2a);
            border-color: #44ff44;
        }

        .pending-deposit.error {
            background: linear-gradient(135deg, #4a1a1a, #5a2a2a);
            border-color: #ff4444;
        }

        .pending-deposit-icon {
            width: 40px;
            height: 40px;
            background: #ffaa00;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            color: #000;
            animation: spin 2s linear infinite;
        }

        .pending-deposit.success .pending-deposit-icon {
            background: #44ff44;
            animation: none;
        }

        .pending-deposit.error .pending-deposit-icon {
            background: #ff4444;
            animation: none;
        }

        .pending-deposit-content {
            flex: 1;
        }

        .pending-deposit-title {
            color: #ffaa00;
            font-weight: 700;
            font-size: 14px;
            margin-bottom: 2px;
        }

        .pending-deposit.success .pending-deposit-title {
            color: #44ff44;
        }

        .pending-deposit.error .pending-deposit-title {
            color: #ff4444;
        }

        .pending-deposit-amount {
            font-size: 18px;
            font-weight: 800;
            color: white;
        }

        .pending-deposit-timer {
            font-size: 11px;
            color: #8e9aaf;
            margin-top: 4px;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Admin Banner */
        .admin-banner {
            background: linear-gradient(135deg, #1a1a3a, #2a1a4a);
            border: 1px solid #ffd700;
            border-radius: 40px;
            padding: 10px 16px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
        }

        .admin-banner-left {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .admin-icon {
            font-size: 20px;
        }

        .admin-dashboard-btn {
            background: #ffd700;
            color: #0f0f1f;
            padding: 6px 16px;
            border-radius: 30px;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
        }

        /* Game Area */
        .game-area {
            background: #1a1a2e;
            border-radius: 25px;
            padding: 15px 12px;
            margin-bottom: 12px;
            border: 1px solid #2a2a3a;
            position: relative;
            overflow: hidden;
            height: 260px;
        }

        .dark-shining-bg {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: radial-gradient(ellipse at 30% 40%, #1a1a3a 0%, #0a0a1a 70%, #000 100%);
            z-index: 1;
        }

        .glowing-orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(40px);
            opacity: 0.5;
            z-index: 2;
            animation: orbPulse 4s infinite alternate;
        }

        .orb1 {
            width: 150px;
            height: 150px;
            background: rgba(255, 215, 0, 0.1);
            top: 20%;
            left: 10%;
        }

        .orb2 {
            width: 180px;
            height: 180px;
            background: rgba(100, 150, 255, 0.08);
            bottom: 10%;
            right: 5%;
        }

        .airplane-container {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 10;
            pointer-events: none;
        }

        .airplane {
            position: absolute;
            font-size: 48px;
            filter: drop-shadow(0 0 15px #ffd700);
            transform: rotate(10deg);
            transition: all 0.05s linear;
            z-index: 15;
            left: 5%;
            bottom: 10%;
            color: #ffd700;
            will-change: left, bottom;
        }

        .airplane.crashed {
            filter: drop-shadow(0 0 20px #ff4444);
            animation: shake 0.3s;
        }

        .trail {
            position: absolute;
            width: 90px;
            height: 20px;
            background: linear-gradient(90deg, rgba(255,215,0,0.5), transparent);
            border-radius: 50%;
            filter: blur(5px);
            z-index: 12;
            will-change: left, bottom;
        }

        /* Countdown Timer */
        .countdown-timer {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 100px;
            height: 100px;
            background: rgba(0, 0, 0, 0.9);
            border: 3px solid #ffd700;
            border-radius: 50%;
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 30;
            backdrop-filter: blur(5px);
            box-shadow: 0 0 40px rgba(255, 215, 0, 0.5);
            animation: countdownPulse 1s infinite;
        }

        @keyframes countdownPulse {
            0% { transform: translate(-50%, -50%) scale(1); border-color: #ffd700; }
            50% { transform: translate(-50%, -50%) scale(1.1); border-color: #ffaa00; }
            100% { transform: translate(-50%, -50%) scale(1); border-color: #ffd700; }
        }

        .countdown-number {
            font-size: 44px;
            font-weight: 800;
            color: #ffd700;
            text-shadow: 0 0 20px rgba(255,215,0,0.8);
            animation: numberPulse 1s infinite;
        }

        @keyframes numberPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.2); }
            100% { transform: scale(1); }
        }

        .countdown-label {
            position: absolute;
            bottom: -25px;
            font-size: 11px;
            color: white;
            text-transform: uppercase;
            letter-spacing: 1px;
            background: rgba(0,0,0,0.6);
            padding: 4px 12px;
            border-radius: 30px;
            border: 1px solid #ffd700;
        }

        .multiplier-container {
            text-align: center;
            position: relative;
            z-index: 20;
            background: rgba(0,0,0,0.4);
            border-radius: 40px;
            padding: 8px;
            backdrop-filter: blur(3px);
            border: 1px solid rgba(255,215,0,0.2);
        }

        .multiplier {
            font-size: 54px;
            font-weight: 800;
            color: #ffd700;
            text-shadow: 0 0 20px rgba(255,215,0,0.5);
            line-height: 1;
            font-family: 'Courier New', monospace;
        }

        /* History Grid */
        .history-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 6px;
            margin-bottom: 12px;
        }

        .history-item {
            background: #0f0f1f;
            padding: 6px 2px;
            border-radius: 12px;
            text-align: center;
            font-weight: 700;
            font-size: 12px;
            color: #ffd700;
            border: 1px solid #2a2a3a;
        }

        /* Controls */
        .controls {
            background: #1a1a2e;
            border-radius: 25px;
            padding: 16px;
            margin-bottom: 12px;
            border: 1px solid #2a2a3a;
        }

        .mode-switch {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .mode-btn {
            flex: 1;
            padding: 10px;
            background: #0f0f1f;
            border: 1px solid #2a2a3a;
            border-radius: 30px;
            color: #8b8ba0;
            font-weight: 700;
            font-size: 13px;
            cursor: pointer;
        }

        .mode-btn.active {
            background: #ffd700;
            color: #0f0f1f;
            border-color: #ffd700;
        }

        .bet-group {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .bet-input {
            flex: 1;
            background: #0f0f1f;
            border: 1px solid #2a2a3a;
            border-radius: 30px;
            text-align: center;
            font-size: 18px;
            font-weight: 700;
            color: #ffd700;
            outline: none;
            padding: 10px;
        }

        .quick-bets {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 6px;
            margin-bottom: 12px;
        }

        .quick-bet {
            padding: 8px;
            background: #0f0f1f;
            border: 1px solid #2a2a3a;
            border-radius: 30px;
            color: white;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .deposit-btn, .cashout-btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 30px;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .deposit-btn {
            background: #00c853;
            color: white;
        }

        .cashout-btn {
            background: #ffd700;
            color: #0f0f1f;
        }

        .cashout-btn:disabled {
            background: #4a4a5a;
            color: #8b8ba0;
            cursor: not-allowed;
        }

        .auto-cashout-section {
            margin-top: 12px;
            padding: 12px;
            background: #0f0f1f;
            border-radius: 20px;
            border: 1px solid #2a2a3a;
            display: none;
        }

        .auto-cashout-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .auto-cashout-label {
            color: #ffd700;
            font-size: 13px;
            font-weight: 600;
        }

        .auto-cashout-toggle {
            background: #2a2a3a;
            color: #8b8ba0;
            border: none;
            border-radius: 30px;
            padding: 6px 16px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .auto-cashout-toggle.active {
            background: #ffd700;
            color: #0f0f1f;
        }

        .auto-cashout-input-group {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .auto-cashout-input {
            flex: 1;
            background: #1a1a2e;
            border: 1px solid #2a2a3a;
            border-radius: 30px;
            padding: 8px;
            color: #ffd700;
            font-size: 14px;
            text-align: center;
        }

        .place-bet-btn {
            width: 100%;
            padding: 14px;
            background: #ffd700;
            border: none;
            border-radius: 40px;
            color: #0f0f1f;
            font-weight: 800;
            font-size: 16px;
            cursor: pointer;
        }

        .place-bet-btn:disabled {
            background: #4a4a5a;
            color: #8b8ba0;
            cursor: not-allowed;
        }

        /* Jackpot */
        .jackpot {
            background: linear-gradient(135deg, #2a1a3a, #4a2a4a);
            border-radius: 16px;
            padding: 10px 16px;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #ffd700;
            font-size: 13px;
        }

        .jackpot-value {
            color: #ffd700;
            font-weight: 800;
            font-size: 22px;
        }

        /* SINGLE BIG EXPLOSION EMOJI */
        .crash-message {
            position: absolute;
            top: 40%;
            left: 50%;
            transform: translateX(-50%);
            background: transparent;
            color: white;
            z-index: 25;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
        }

        .big-explosion {
            font-size: 120px;
            filter: drop-shadow(0 0 30px #ff4444) drop-shadow(0 0 60px #ff8800);
            animation: bigExplode 0.8s cubic-bezier(0.68, -0.55, 0.265, 1.55) forwards;
            transform-origin: center;
            position: relative;
            z-index: 26;
        }

        @keyframes bigExplode {
            0% { 
                transform: scale(0) rotate(0deg);
                opacity: 0;
                filter: drop-shadow(0 0 0 #ff4444);
            }
            30% { 
                transform: scale(1.5) rotate(15deg);
                opacity: 1;
                filter: drop-shadow(0 0 40px #ff4444) drop-shadow(0 0 80px #ff8800);
            }
            60% { 
                transform: scale(1.2) rotate(-10deg);
                opacity: 1;
                filter: drop-shadow(0 0 50px #ff4444) drop-shadow(0 0 100px #ff8800);
            }
            100% { 
                transform: scale(1) rotate(0deg);
                opacity: 1;
                filter: drop-shadow(0 0 30px #ff4444) drop-shadow(0 0 60px #ff8800);
            }
        }

        .crash-flash {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: radial-gradient(circle, rgba(255,68,68,0.3) 0%, transparent 70%);
            z-index: 24;
            animation: flashFade 0.8s ease-out forwards;
            pointer-events: none;
        }

        @keyframes flashFade {
            0% { opacity: 1; }
            100% { opacity: 0; }
        }

        /* Win Message */
        .win-message {
            position: absolute;
            top: 40%;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(68, 255, 68, 0.95);
            color: #000;
            padding: 10px 25px;
            border-radius: 50px;
            font-weight: 800;
            font-size: 24px;
            white-space: nowrap;
            animation: popIn 0.4s;
            z-index: 25;
            border: 2px solid #ffd700;
            box-shadow: 0 0 50px #44ff44;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .win-message::before {
            content: '💰';
            font-size: 28px;
        }

        @keyframes popIn {
            0% { transform: translateX(-50%) scale(0); opacity: 0; }
            80% { transform: translateX(-50%) scale(1.1); opacity: 1; }
            100% { transform: translateX(-50%) scale(1); opacity: 1; }
        }

        @keyframes diagonalCrash {
            0% { left: 5%; bottom: 10%; transform: rotate(10deg); opacity: 1; }
            20% { left: 30%; bottom: 30%; transform: rotate(45deg); opacity: 1; }
            40% { left: 50%; bottom: 50%; transform: rotate(90deg); opacity: 1; }
            60% { left: 60%; bottom: 40%; transform: rotate(180deg); opacity: 0.8; }
            80% { left: 70%; bottom: 30%; transform: rotate(270deg); opacity: 0.5; }
            100% { left: 75%; bottom: 25%; transform: rotate(360deg); opacity: 0; }
        }

        /* Bet Window Notification */
        .bet-window-notification {
            position: fixed;
            top: 80px;
            left: 50%;
            transform: translateX(-50%);
            background: linear-gradient(135deg, #1a3a1a, #2a4a2a);
            border: 2px solid #44ff44;
            border-radius: 50px;
            padding: 12px 25px;
            display: none;
            align-items: center;
            gap: 12px;
            z-index: 1000;
            box-shadow: 0 0 30px rgba(68,255,68,0.5);
            animation: slideDown 0.3s, fadeOut 0.3s 1.7s forwards;
            backdrop-filter: blur(5px);
            white-space: nowrap;
        }

        .bet-window-notification.closed {
            background: linear-gradient(135deg, #3a1a1a, #4a2a2a);
            border-color: #ff4444;
            box-shadow: 0 0 30px rgba(255,68,68,0.5);
        }

        @keyframes slideDown {
            from { transform: translate(-50%, -100%); opacity: 0; }
            to { transform: translate(-50%, 0); opacity: 1; }
        }

        @keyframes fadeOut {
            to { opacity: 0; }
        }

        .bet-window-icon {
            font-size: 20px;
        }

        .bet-window-text {
            font-size: 14px;
            font-weight: 600;
        }

        .bet-window-text.open {
            color: #44ff44;
        }

        .bet-window-text.closed {
            color: #ff4444;
        }

        .bet-window-multiplier {
            background: rgba(255,255,255,0.1);
            padding: 4px 15px;
            border-radius: 30px;
            font-size: 16px;
            font-weight: 700;
            color: #ffd700;
        }

        /* Pending Bet Indicator */
        .pending-bet-indicator {
            background: linear-gradient(135deg, #2a1a2a, #3a1a3a);
            border: 1px solid #ffaa00;
            border-radius: 40px;
            padding: 10px 16px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            animation: glowPulse 2s infinite;
            font-size: 12px;
        }

        .pending-bet-indicator.hidden {
            display: none;
        }

        .pending-bet-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .pending-bet-icon {
            width: 32px;
            height: 32px;
            background: #ffaa00;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            color: #000;
            animation: spin 2s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .pending-bet-amount {
            color: #ffaa00;
            font-weight: 700;
            font-size: 14px;
        }

        .cancel-pending-btn {
            background: #ff4444;
            color: white;
            border: none;
            padding: 6px 16px;
            border-radius: 30px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
        }

        /* Referral Banner */
        .referral-banner {
            background: linear-gradient(135deg, #1a1a3a, #2a1a4a);
            border: 1px solid #ffd700;
            border-radius: 40px;
            padding: 8px 16px;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
        }

        .join-btn {
            background: #ffd700;
            color: #0f0f1f;
            padding: 5px 16px;
            border-radius: 40px;
            font-weight: 600;
            font-size: 11px;
            text-decoration: none;
        }

        .footer {
            text-align: center;
            color: #4a4a5a;
            font-size: 10px;
            padding: 8px 0;
            margin-bottom: 10px;
        }

        /* Notification Center */
        .notification-center {
            position: fixed;
            top: 15px;
            left: 0;
            right: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            z-index: 9999;
            pointer-events: none;
            padding: 0 15px;
        }

        .notification-item {
            background: linear-gradient(135deg, #1e1e3f, #2a2a4a);
            border-left: 4px solid #ffd700;
            border-radius: 40px;
            padding: 12px 24px;
            box-shadow: 0 15px 30px rgba(0,0,0,0.5);
            max-width: 320px;
            transform: translateY(-20px);
            opacity: 0;
            transition: all 0.3s;
            backdrop-filter: blur(5px);
            font-size: 13px;
        }

        .notification-item.show {
            transform: translateY(0);
            opacity: 1;
        }

        .notification-item.success {
            border-left-color: #44ff44;
        }

        .notification-item.error {
            border-left-color: #ff4444;
        }

        .notification-content {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .notification-icon {
            font-size: 20px;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.8);
            align-items: center;
            justify-content: center;
            z-index: 10000;
        }
        .modal.show { display: flex; }
        .modal-content {
            background: #1a1a2e;
            border-radius: 40px;
            padding: 25px;
            width: 90%;
            max-width: 320px;
            border: 2px solid #ffd700;
        }
        .modal-content h2 {
            color: white;
            font-size: 20px;
            margin-bottom: 20px;
            text-align: center;
        }
        .modal-content input {
            width: 100%;
            padding: 12px;
            background: #0f0f1f;
            border: 1px solid #2a2a3a;
            border-radius: 30px;
            color: white;
            margin-bottom: 15px;
            text-align: center;
            font-size: 16px;
        }
        .modal-buttons {
            display: flex;
            gap: 10px;
        }
        .modal-btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            font-size: 13px;
        }
        .modal-btn.confirm { background: #00c853; color: white; }
        .modal-btn.cancel { background: #ff4444; color: white; }
    </style>
    <script src="assets/js/websocket-client.js"></script>
</head>
<body>
    <!-- Notification Center -->
    <div class="notification-center" id="notificationCenter"></div>

    <!-- Bet Window Notification -->
    <div class="bet-window-notification" id="betWindowNotification">
        <span class="bet-window-icon" id="betWindowIcon">✅</span>
        <span class="bet-window-text" id="betWindowNotificationText">BETTING OPEN</span>
        <span class="bet-window-multiplier" id="betWindowNotificationMultiplier">1.00x</span>
    </div>

    <div class="phone-frame">
        <!-- Header with Combined Balances -->
        <div class="header">
            <div class="logo">MULA<span>CRUSH</span></div>
            <div class="balance-row">
                <div class="balance-item demo">
                    <span class="balance-label">DEMO</span>
                    <span class="balance-value demo" id="demoBalanceDisplay"><?php echo number_format($demoBalance, 2); ?></span>
                </div>
                <div class="balance-item real">
                    <span class="balance-label">REAL</span>
                    <span class="balance-value real" id="realBalanceDisplay"><?php echo number_format($balance, 2); ?></span>
                </div>
            </div>
        </div>

        <!-- Pending Deposit Indicator - Same as wallet.php, appears without refresh -->
        <div class="pending-deposit <?php echo ($pendingDeposit && !$depositExpired) ? '' : 'hidden'; ?>" id="pendingDepositIndicator">
            <div class="pending-deposit-icon" id="pendingDepositIcon">⏳</div>
            <div class="pending-deposit-content">
                <div class="pending-deposit-title" id="pendingDepositTitle">Processing Deposit</div>
                <div class="pending-deposit-amount" id="pendingDepositAmount">KES <?php echo $pendingDeposit ? number_format($pendingDeposit['amount'], 2) : '0'; ?></div>
                <div class="pending-deposit-timer" id="pendingDepositTimer">Waiting for confirmation...</div>
            </div>
        </div>

        <!-- Admin Banner (only for admin) -->
        <?php if ($isAdmin): ?>
        <div class="admin-banner">
            <div class="admin-banner-left">
                <span class="admin-icon">👑</span>
                <span>Admin Mode</span>
            </div>
            <a href="admin/index.php" class="admin-dashboard-btn">Dashboard</a>
        </div>
        <?php endif; ?>

        <!-- Game Paused Banner -->
        <?php if ($gamePaused): ?>
        <div style="background: #ff4444; color: white; text-align: center; padding: 6px; border-radius: 30px; margin-bottom: 10px; font-size: 12px;">
            ⚠️ GAME PAUSED BY ADMIN
        </div>
        <?php endif; ?>

        <!-- Pending Bet Indicator -->
        <div class="pending-bet-indicator <?php echo $pendingBet ? '' : 'hidden'; ?>" id="pendingBetIndicator">
            <div class="pending-bet-info">
                <div class="pending-bet-icon">⏳</div>
                <div>
                    <strong>Bet Queued</strong><br>
                    <span class="pending-bet-amount" id="pendingBetAmount">KES <?php echo $pendingBet ? number_format($pendingBet['amount'], 2) : '0'; ?></span>
                </div>
            </div>
            <button class="cancel-pending-btn" onclick="cancelPendingBet()">CANCEL</button>
        </div>

        <!-- Referral Banner -->
        <div class="referral-banner">
            <span>💰 Earn KES 300 per referral</span>
            <a href="<?php echo $isLoggedIn ? 'referrals.php' : 'register.php'; ?>" class="join-btn">Join Now</a>
        </div>

        <!-- Game Area -->
        <div class="game-area">
            <div class="dark-shining-bg"></div>
            <div class="glowing-orb orb1"></div>
            <div class="glowing-orb orb2"></div>
            
            <div class="airplane-container">
                <div class="airplane" id="airplane">✈️</div>
                <div class="trail" id="trail"></div>
            </div>

            <div class="countdown-timer" id="countdownTimer">
                <div class="countdown-number" id="countdownNumber">10</div>
                <div class="countdown-label">NEXT</div>
            </div>

            <div class="multiplier-container">
                <div class="multiplier" id="multiplier">1.00x</div>
            </div>
        </div>

        <!-- Multiplier History -->
        <div class="history-grid" id="historyGrid">
            <?php foreach ($history as $value): ?>
            <div class="history-item"><?php echo number_format($value, 2); ?>x</div>
            <?php endforeach; ?>
        </div>

        <!-- Controls -->
        <div class="controls">
            <div class="mode-switch">
                <button class="mode-btn active" onclick="setMode('cash', this)">CASH</button>
                <button class="mode-btn" onclick="setMode('auto', this)">AUTO</button>
            </div>

            <div class="bet-group">
                <input type="number" class="bet-input" id="betAmount" value="10" min="10" step="10">
            </div>

            <div class="quick-bets">
                <button class="quick-bet" onclick="setBet(10)">10</button>
                <button class="quick-bet" onclick="setBet(20)">20</button>
                <button class="quick-bet" onclick="setBet(50)">50</button>
                <button class="quick-bet" onclick="setBet(100)">100</button>
            </div>

            <div class="action-buttons">
                <button class="deposit-btn" onclick="showDeposit()">💰 DEPOSIT</button>
                <button class="cashout-btn" id="cashoutBtn" onclick="cashout()" disabled>🛬 CASHOUT</button>
            </div>

            <div class="auto-cashout-section" id="autoCashoutSection">
                <div class="auto-cashout-header">
                    <span class="auto-cashout-label">⚡ Auto Cashout</span>
                    <button class="auto-cashout-toggle" id="autoCashoutToggle" onclick="toggleAutoCashout()">OFF</button>
                </div>
                <div class="auto-cashout-input-group">
                    <input type="number" id="autoCashoutValue" class="auto-cashout-input" value="2.00" min="1.01" step="0.01">
                </div>
            </div>

            <button class="place-bet-btn" id="placeBetBtn" onclick="placeBet()">PLACE BET</button>
        </div>

        <!-- Jackpot -->
        <div class="jackpot">
            <span>DAILY JACKPOT</span>
            <span class="jackpot-value">1500x</span>
        </div>

        <!-- Footer -->
        <div class="footer">
            mulacrush.co.ke © 2024
        </div>
    </div>

    <!-- Bottom Navigation -->
    <nav class="bottom-nav">
        <a href="game.php" class="nav-item active">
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
        <a href="menu.php" class="nav-item">
            <span class="nav-icon">☰</span>
            <span>Menu</span>
        </a>
    </nav>

    <!-- Deposit Modal -->
    <div class="modal" id="depositModal">
        <div class="modal-content">
            <h2>Deposit via M-Pesa</h2>
            <input type="number" id="depositAmount" placeholder="Min KES <?php echo $minDeposit; ?>" min="<?php echo $minDeposit; ?>">
            <input type="text" id="promoCode" placeholder="Promo Code (Optional)" style="margin-top: 10px;">
            <div class="modal-buttons">
                <button class="modal-btn confirm" onclick="processDeposit()">Deposit</button>
                <button class="modal-btn cancel" onclick="hideDeposit()">Cancel</button>
            </div>
        </div>
    </div>

    <script>
        // Game Variables
        let multiplier = 1.00;
        let gameActive = false;
        let roundCrashed = false;
        let hasBet = false;
        let currentBet = 0;
        let usingRealMoney = false;
        let autoCashoutEnabled = false;
        let autoCashoutMultiplier = 2.00;
        let pendingBet = <?php echo $pendingBet ? json_encode($pendingBet) : 'null'; ?>;
        let currentRoundNumber = 1;
        let history = <?php echo json_encode($history); ?>;
        let animationFrame;
        let lastMoveTime = 0;
        const MOVE_INTERVAL = 16;
        let crashTimer = null;
        let betWindowTimeout = null;
        
        // ============================================
        // PENDING DEPOSIT VARIABLES - Same as wallet.php
        // ============================================
        let pendingDeposit = <?php echo ($pendingDeposit && !$depositExpired) ? 'true' : 'false'; ?>;
        let pendingDepositAmount = <?php echo $pendingDeposit ? $pendingDeposit['amount'] : 0; ?>;
        let pendingDepositReference = '<?php echo $pendingDeposit ? $pendingDeposit['reference'] : ''; ?>';
        let pendingDepositTime = <?php echo $pendingDepositTime ?: 0; ?>;
        let currentTime = <?php echo $currentTime; ?>;
        let depositPollInterval = null;
        let depositTimerInterval = null;
        let depositTimeout = null;

        // Min deposit from admin settings
        const MIN_DEPOSIT = <?php echo $minDeposit; ?>;

        // DOM Elements
        const airplane = document.getElementById('airplane');
        const trail = document.getElementById('trail');
        const multiplierEl = document.getElementById('multiplier');
        const betInput = document.getElementById('betAmount');
        const placeBetBtn = document.getElementById('placeBetBtn');
        const cashoutBtn = document.getElementById('cashoutBtn');
        const countdownTimer = document.getElementById('countdownTimer');
        const countdownNumber = document.getElementById('countdownNumber');
        const autoCashoutSection = document.getElementById('autoCashoutSection');
        const autoCashoutInput = document.getElementById('autoCashoutValue');
        const autoCashoutToggle = document.getElementById('autoCashoutToggle');
        const pendingBetIndicator = document.getElementById('pendingBetIndicator');
        const pendingBetAmountSpan = document.getElementById('pendingBetAmount');
        const betWindowNotification = document.getElementById('betWindowNotification');
        const betWindowIcon = document.getElementById('betWindowIcon');
        const betWindowNotificationText = document.getElementById('betWindowNotificationText');
        const betWindowNotificationMultiplier = document.getElementById('betWindowNotificationMultiplier');
        const demoBalanceDisplay = document.getElementById('demoBalanceDisplay');
        const realBalanceDisplay = document.getElementById('realBalanceDisplay');
        const gameArea = document.querySelector('.game-area');
        
        // Pending Deposit DOM Elements
        const pendingDepositIndicator = document.getElementById('pendingDepositIndicator');
        const pendingDepositIcon = document.getElementById('pendingDepositIcon');
        const pendingDepositTitle = document.getElementById('pendingDepositTitle');
        const pendingDepositAmountSpan = document.getElementById('pendingDepositAmount');
        const pendingDepositTimerSpan = document.getElementById('pendingDepositTimer');
        const depositInput = document.getElementById('depositAmount');

        const isLoggedIn = <?php echo $isLoggedIn ? 'true' : 'false'; ?>;
        let userBalance = <?php echo $balance; ?>;
        let userDemoBalance = <?php echo $demoBalance; ?>;
        const BET_WINDOW_MAX = 1.30;

        // Set deposit min from settings
        if (depositInput) {
            depositInput.min = MIN_DEPOSIT;
            depositInput.placeholder = `Min KES ${MIN_DEPOSIT}`;
        }

        // Initialize pending bet display
        if (pendingBet) {
            showPendingBetIndicator();
            updatePlaceBetButton();
        }

        // ============================================
        // PENDING DEPOSIT HANDLING - Same as wallet.php
        // ============================================
        
        // Initialize pending deposit if exists
        if (pendingDeposit) {
            startDepositTimer();
            startDepositPolling(pendingDepositReference);
        }

        function startDepositTimer() {
            if (!pendingDeposit) return;
            
            let timeLeft = 60 - (currentTime - pendingDepositTime);
            
            function updateTimer() {
                if (timeLeft <= 0) {
                    if (pendingDepositTimerInterval) {
                        clearInterval(pendingDepositTimerInterval);
                        pendingDepositTimerInterval = null;
                    }
                    // Don't auto-hide, let the polling handle timeout
                } else {
                    pendingDepositTimerSpan.textContent = `Auto-cancels in ${timeLeft}s`;
                    timeLeft--;
                }
            }
            
            updateTimer();
            pendingDepositTimerInterval = setInterval(updateTimer, 1000);
        }

        function startDepositPolling(reference) {
            if (!reference) return;
            
            if (depositPollInterval) {
                clearInterval(depositPollInterval);
            }
            
            depositPollInterval = setInterval(() => {
                fetch('api/check_deposit_status.php?reference=' + encodeURIComponent(reference))
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'completed') {
                            // Deposit successful
                            stopDepositPolling();
                            if (depositTimerInterval) {
                                clearInterval(depositTimerInterval);
                                depositTimerInterval = null;
                            }
                            
                            // Update UI to show success
                            pendingDepositIndicator.classList.remove('hidden', 'fade-out');
                            pendingDepositIndicator.classList.add('success');
                            pendingDepositIcon.textContent = '✅';
                            pendingDepositIcon.style.animation = 'none';
                            pendingDepositTitle.textContent = 'DEPOSIT SUCCESSFUL';
                            pendingDepositTitle.style.color = '#44ff44';
                            
                            // Update balance
                            userBalance += data.amount;
                            if (data.bonus) {
                                userBalance += data.bonus;
                                showNotification(`🎁 Bonus: KES ${data.bonus.toFixed(2)} added!`, 'success');
                            }
                            updateBalanceDisplay();
                            updateBalancesOnServer();
                            
                            // Hide after 3 seconds
                            setTimeout(() => {
                                pendingDepositIndicator.classList.add('fade-out');
                                setTimeout(() => {
                                    pendingDepositIndicator.classList.add('hidden');
                                    pendingDepositIndicator.classList.remove('success', 'fade-out');
                                    pendingDepositIcon.textContent = '⏳';
                                    pendingDepositTitle.textContent = 'Processing Deposit';
                                    pendingDepositTitle.style.color = '';
                                    pendingDeposit = false;
                                }, 300);
                            }, 3000);
                            
                            // Clear from session via API
                            fetch('api/clear_pending_deposit.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' }
                            });
                            
                        } else if (data.status === 'failed') {
                            // Deposit failed
                            stopDepositPolling();
                            if (depositTimerInterval) {
                                clearInterval(depositTimerInterval);
                                depositTimerInterval = null;
                            }
                            
                            // Update UI to show failure
                            pendingDepositIndicator.classList.remove('hidden', 'fade-out');
                            pendingDepositIndicator.classList.add('error');
                            pendingDepositIcon.textContent = '❌';
                            pendingDepositIcon.style.animation = 'none';
                            pendingDepositTitle.textContent = 'DEPOSIT FAILED';
                            pendingDepositTitle.style.color = '#ff4444';
                            pendingDepositTimerSpan.textContent = data.message || 'Payment failed';
                            
                            // Hide after 3 seconds
                            setTimeout(() => {
                                pendingDepositIndicator.classList.add('fade-out');
                                setTimeout(() => {
                                    pendingDepositIndicator.classList.add('hidden');
                                    pendingDepositIndicator.classList.remove('error', 'fade-out');
                                    pendingDepositIcon.textContent = '⏳';
                                    pendingDepositTitle.textContent = 'Processing Deposit';
                                    pendingDepositTitle.style.color = '';
                                    pendingDeposit = false;
                                }, 300);
                            }, 3000);
                            
                            // Clear from session via API
                            fetch('api/clear_pending_deposit.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' }
                            });
                            
                        } else if (data.status === 'timeout') {
                            // Deposit timeout
                            stopDepositPolling();
                            if (depositTimerInterval) {
                                clearInterval(depositTimerInterval);
                                depositTimerInterval = null;
                            }
                            
                            pendingDeposit = false;
                            pendingDepositIndicator.classList.add('fade-out');
                            setTimeout(() => {
                                pendingDepositIndicator.classList.add('hidden');
                                pendingDepositIndicator.classList.remove('fade-out');
                            }, 300);
                            
                            // Clear from session
                            fetch('api/clear_pending_deposit.php', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' }
                            });
                        }
                    })
                    .catch(error => {
                        console.error('Poll error:', error);
                    });
            }, 2000);
            
            // Set timeout for overall 60 seconds
            depositTimeout = setTimeout(() => {
                stopDepositPolling();
                if (depositTimerInterval) {
                    clearInterval(depositTimerInterval);
                    depositTimerInterval = null;
                }
                
                if (pendingDeposit) {
                    pendingDeposit = false;
                    pendingDepositIndicator.classList.add('fade-out');
                    setTimeout(() => {
                        pendingDepositIndicator.classList.add('hidden');
                        pendingDepositIndicator.classList.remove('fade-out');
                    }, 300);
                    
                    // Clear from session
                    fetch('api/clear_pending_deposit.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' }
                    });
                }
            }, 60000 - ((currentTime - pendingDepositTime) * 1000));
        }

        function stopDepositPolling() {
            if (depositPollInterval) {
                clearInterval(depositPollInterval);
                depositPollInterval = null;
            }
            if (depositTimeout) {
                clearTimeout(depositTimeout);
                depositTimeout = null;
            }
        }

        // ============================================
        // DATABASE FUNCTIONS - Save balances to database
        // ============================================
        function updateBalancesOnServer() {
            return fetch('api/update_balances.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    real_balance: userBalance,
                    demo_balance: userDemoBalance
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    console.log('✅ Balances saved to database:', data.balances);
                    return true;
                } else {
                    console.error('❌ Failed to save balances:', data.message);
                    return false;
                }
            })
            .catch(error => {
                console.error('Error saving balances:', error);
                return false;
            });
        }

        function refreshBalancesFromServer() {
            fetch('api/get_balances.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        userBalance = data.real_balance;
                        userDemoBalance = data.demo_balance;
                        updateBalanceDisplay();
                        console.log('✅ Balances refreshed from server:', data);
                    }
                })
                .catch(error => console.error('Failed to refresh balances:', error));
        }

        // ============================================
        // CHECK AND CONVERT DEMO TO REAL
        // ============================================
        function checkAndConvertDemoToReal() {
            // Only check if demo balance is 5000 or more
            if (userDemoBalance >= 5000) {
                let demoAmount = userDemoBalance;
                
                // Calculate 10% for admin
                let adminFee = demoAmount * 0.1; // 10%
                let realAmount = demoAmount - adminFee; // 90%
                
                console.log(`🎯 DEMO TO REAL CONVERSION: Demo: ${demoAmount}, Admin: ${adminFee}, Real: ${realAmount}`);
                
                // Show processing notification
                showNotification('🔄 Converting demo to real...', 'info', 3000);
                
                // Call API to process conversion
                fetch('api/convert_demo_to_real.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        demo_amount: demoAmount,
                        admin_fee: adminFee,
                        real_amount: realAmount
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update local balances
                        userBalance = realAmount;
                        userDemoBalance = 0;
                        
                        updateBalanceDisplay();
                        showNotification(`🎉 Account Upgraded! KES ${realAmount.toFixed(2)} added to REAL balance (10% admin fee)`, 'success', 5000);
                        
                        // Update UI for real account
                        updatePlaceBetButton();
                        
                        // Force a server sync
                        updateBalancesOnServer();
                        
                        console.log(`✅ Conversion complete. New REAL balance: ${userBalance}`);
                    } else {
                        console.error('Conversion failed:', data.message);
                        showNotification('❌ Conversion failed: ' + data.message, 'error');
                        
                        // Refresh balances from server to ensure consistency
                        refreshBalancesFromServer();
                    }
                })
                .catch(error => {
                    console.error('Conversion error:', error);
                    showNotification('❌ Conversion error - will retry', 'error');
                    
                    // Try to refresh balances
                    refreshBalancesFromServer();
                });
            }
        }

        // WebSocket Handlers
        gameClient.on('connect', () => {
            console.log('Connected to game server');
            // Refresh balances when connected
            refreshBalancesFromServer();
        });

        gameClient.on('disconnect', () => {
            console.log('Disconnected from game server');
        });

        gameClient.on('gameState', (state) => {
            gameActive = state.status === 'flying';
            roundCrashed = state.status === 'crashed';
            multiplier = state.multiplier || 1.00;
            currentRoundNumber = state.roundNumber || 1;
            
            if (state.status === 'flying') {
                countdownTimer.style.display = 'none';
                removeMessages();
            } else if (state.status === 'crashed') {
                // Handled by roundEnd
            } else {
                if (state.timer) {
                    countdownNumber.textContent = state.timer;
                    countdownTimer.style.display = 'flex';
                }
            }
            
            updateMultiplierDisplay();
        });

        gameClient.on('timerUpdate', (timer, status) => {
            if (status === 'waiting') {
                countdownNumber.textContent = timer;
                countdownTimer.style.display = 'flex';
            }
        });

        gameClient.on('roundStart', (crashPoint, startMultiplier, roundNumber) => {
            console.log('Round started, pendingBet:', pendingBet);
            gameActive = true;
            roundCrashed = false;
            multiplier = startMultiplier || 1.00;
            currentRoundNumber = roundNumber || currentRoundNumber + 1;
            
            // IMPORTANT: Hide countdown and remove ALL messages including explosion
            countdownTimer.style.display = 'none';
            removeMessages();
            resetAirplane();
            updateMultiplierDisplay();
            updatePlaceBetButton();
            
            // Show betting open notification
            showBetWindowNotification('open', multiplier);
            
            // Place any pending bet immediately when round starts
            if (pendingBet) {
                console.log('Placing pending bet now:', pendingBet);
                setTimeout(() => {
                    placePendingBet();
                }, 100);
            }
        });

        gameClient.on('multiplierUpdate', (newMultiplier) => {
            multiplier = newMultiplier;
            updateMultiplierDisplay();
            
            // Show betting closed notification when crossing threshold
            if (gameActive && Math.abs(multiplier - BET_WINDOW_MAX) < 0.02) {
                showBetWindowNotification('closed', multiplier);
            }
            
            if (hasBet && autoCashoutEnabled && multiplier >= autoCashoutMultiplier) {
                cashout();
            }
        });

        gameClient.on('roundEnd', (crashPoint) => {
            gameActive = false;
            roundCrashed = true;
            
            // Clear hasBet on crash
            if (hasBet) {
                // Bet is lost, no refund
                hasBet = false;
                currentBet = 0;
            }
            
            showCrash(crashPoint);
            addToHistory(crashPoint);
            
            cashoutBtn.disabled = true;
            cashoutBtn.textContent = '🛬 CASHOUT';
            updatePlaceBetButton();
        });

        gameClient.on('newRoundCountdown', (timer) => {
            countdownNumber.textContent = timer;
            countdownTimer.style.display = 'flex';
        });

        gameClient.on('betConfirmed', (amount) => {
            hasBet = true;
            currentBet = amount;
            showNotification('✅ Bet placed!', 'success');
            
            placeBetBtn.textContent = 'CANCEL';
            placeBetBtn.style.background = '#ff4444';
            cashoutBtn.disabled = false;
        });

        gameClient.on('betError', (message) => {
            showNotification(message, 'error');
            // Refund the amount
            if (usingRealMoney) {
                userBalance += currentBet;
            } else {
                userDemoBalance += currentBet;
            }
            hasBet = false;
            currentBet = 0;
            updateBalanceDisplay();
            updatePlaceBetButton();
            cashoutBtn.disabled = true;
            updateBalancesOnServer();
        });

        gameClient.on('cashoutSuccess', (winAmount, cashoutMultiplier) => {
            // Add winnings to the appropriate balance
            if (usingRealMoney) {
                userBalance += winAmount;
                console.log(`💰 Added KES ${winAmount.toFixed(2)} to REAL balance. New balance: ${userBalance.toFixed(2)}`);
                showWinMessage(winAmount, cashoutMultiplier, false);
            } else {
                // Before adding to demo, store old value for logging
                let oldDemoBalance = userDemoBalance;
                userDemoBalance += winAmount;
                console.log(`💰 Added KES ${winAmount.toFixed(2)} to DEMO balance. Old: ${oldDemoBalance}, New: ${userDemoBalance}`);
                showWinMessage(winAmount, cashoutMultiplier, true);
            }
            
            // Clear bet state
            hasBet = false;
            currentBet = 0;
            
            // Update displays
            updateBalanceDisplay();
            cashoutBtn.disabled = true;
            cashoutBtn.textContent = '🛬 CASHOUT';
            updatePlaceBetButton();
            
            // Save to server FIRST
            updateBalancesOnServer().then(() => {
                // THEN check for demo to real conversion
                // This ensures server has the latest balances before checking
                checkAndConvertDemoToReal();
            });
        });

        gameClient.on('history', (historyData) => {
            if (historyData && historyData.length > 0) {
                history = historyData.map(h => h.crash_point);
                updateHistoryGrid();
            }
        });

        // Animation Loop
        function startAnimationLoop() {
            function animate(now) {
                moveAirplane(now);
                animationFrame = requestAnimationFrame(animate);
            }
            animationFrame = requestAnimationFrame(animate);
        }

        function moveAirplane(now) {
            if (!gameActive) return;
            if (now - lastMoveTime < MOVE_INTERVAL) return;
            lastMoveTime = now;
            
            let progress = Math.min((multiplier - 1) / 9 * 1.2, 1);
            let left = 5 + progress * 75;
            let bottom = 10 + progress * 70;
            
            airplane.style.left = left + '%';
            airplane.style.bottom = bottom + '%';
            
            if (trail) {
                trail.style.left = (left - 3) + '%';
                trail.style.bottom = (bottom - 2) + '%';
            }
        }

        // Deposit Functions
        function processDeposit() {
            const amount = document.getElementById('depositAmount').value;
            const promoCode = document.getElementById('promoCode').value;
            
            if (amount < MIN_DEPOSIT) {
                showNotification(`Min KES ${MIN_DEPOSIT}`, 'warning');
                return;
            }

            showNotification('⏳ Processing deposit...', 'info');

            fetch('api/process_deposit.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    amount: amount,
                    promo_code: promoCode,
                    phone: '<?php echo isset($currentUser['phone']) ? $currentUser['phone'] : ''; ?>'
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('✅ STK Push sent! Please check your phone and enter PIN', 'success');
                    hideDeposit();
                    
                    // Update pending deposit UI immediately
                    pendingDeposit = true;
                    pendingDepositAmount = parseFloat(amount);
                    pendingDepositReference = data.reference;
                    pendingDepositTime = Math.floor(Date.now() / 1000);
                    
                    pendingDepositIndicator.classList.remove('hidden', 'success', 'error', 'fade-out');
                    pendingDepositIcon.textContent = '⏳';
                    pendingDepositIcon.style.animation = 'spin 2s linear infinite';
                    pendingDepositTitle.textContent = 'Processing Deposit';
                    pendingDepositTitle.style.color = '';
                    pendingDepositAmountSpan.textContent = 'KES ' + parseFloat(amount).toFixed(2);
                    
                    // Start timer and polling
                    startDepositTimer();
                    startDepositPolling(data.reference);
                    
                } else {
                    showNotification('❌ ' + data.message, 'error');
                }
            })
            .catch(error => {
                showNotification('Network error', 'error');
                console.error('Deposit error:', error);
            });
        }

        // Show win message
        function showWinMessage(amount, multiplier, isDemo = false) {
            removeMessages();
            
            const winMsg = document.createElement('div');
            winMsg.className = 'win-message';
            winMsg.innerHTML = `WON KES ${amount.toFixed(2)}${isDemo ? ' (DEMO)' : ''}`;
            gameArea.appendChild(winMsg);
            
            setTimeout(() => {
                if (winMsg.parentNode) {
                    winMsg.remove();
                }
            }, 2000);
        }

        // SINGLE BIG EXPLOSION
        function showCrash(crashPoint) {
            removeMessages();
            
            const crashMsg = document.createElement('div');
            crashMsg.className = 'crash-message';
            
            const explosion = document.createElement('div');
            explosion.className = 'big-explosion';
            explosion.textContent = '💥';
            
            const flash = document.createElement('div');
            flash.className = 'crash-flash';
            
            crashMsg.appendChild(explosion);
            gameArea.appendChild(flash);
            gameArea.appendChild(crashMsg);
            
            airplane.classList.add('crashed');
            airplane.style.animation = 'diagonalCrash 1.5s forwards';
            airplane.textContent = '💥';
            
            if (trail) {
                trail.style.display = 'none';
            }
            
            if (crashTimer) {
                clearTimeout(crashTimer);
            }
        }

        // UI Functions
        function showNotification(message, type = 'info', duration = 2000) {
            const center = document.getElementById('notificationCenter');
            const notification = document.createElement('div');
            notification.className = 'notification-item ' + type;
            
            let icon = type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️';
            notification.innerHTML = `
                <div class="notification-content">
                    <span class="notification-icon">${icon}</span>
                    <span>${message}</span>
                </div>
            `;
            
            center.appendChild(notification);
            setTimeout(() => notification.classList.add('show'), 10);
            setTimeout(() => {
                notification.classList.remove('show');
                setTimeout(() => notification.remove(), 300);
            }, duration);
        }

        function showBetWindowNotification(status, currentMultiplier) {
            if (betWindowTimeout) {
                clearTimeout(betWindowTimeout);
            }
            
            betWindowNotificationMultiplier.textContent = currentMultiplier.toFixed(2) + 'x';
            
            if (status === 'open') {
                betWindowIcon.textContent = '✅';
                betWindowNotificationText.textContent = 'BETTING OPEN';
                betWindowNotificationText.className = 'bet-window-text open';
                betWindowNotification.className = 'bet-window-notification';
            } else {
                betWindowIcon.textContent = '❌';
                betWindowNotificationText.textContent = 'BETTING CLOSED';
                betWindowNotificationText.className = 'bet-window-text closed';
                betWindowNotification.className = 'bet-window-notification closed';
            }
            
            betWindowNotification.style.display = 'flex';
            betWindowNotification.style.animation = 'slideDown 0.3s, fadeOut 0.3s 1.7s forwards';
            
            betWindowTimeout = setTimeout(() => {
                betWindowNotification.style.display = 'none';
                betWindowNotification.style.animation = '';
                betWindowTimeout = null;
            }, 2000);
        }

        function hideBetWindowNotification() {
            if (betWindowTimeout) {
                clearTimeout(betWindowTimeout);
                betWindowTimeout = null;
            }
            betWindowNotification.style.display = 'none';
        }

        function updateMultiplierDisplay() {
            multiplierEl.textContent = multiplier.toFixed(2) + 'x';
        }

        function resetAirplane() {
            airplane.style.animation = 'none';
            airplane.style.left = '5%';
            airplane.style.bottom = '10%';
            airplane.style.transform = 'rotate(10deg)';
            airplane.classList.remove('crashed');
            airplane.textContent = '✈️';
            airplane.style.opacity = '1';
            
            if (trail) {
                trail.style.display = 'block';
                trail.style.left = '8%';
                trail.style.bottom = '12%';
            }
        }

        function removeMessages() {
            document.querySelectorAll('.crash-message, .flew-away-message, .win-message, .crash-flash').forEach(el => el.remove());
        }

        function addToHistory(value) {
            history.unshift(value);
            while (history.length > 5) history.pop();
            updateHistoryGrid();
        }

        function updateHistoryGrid() {
            const items = document.getElementById('historyGrid').children;
            for (let i = 0; i < items.length && i < history.length; i++) {
                items[i].textContent = history[i].toFixed(2) + 'x';
            }
        }

        function showPendingBetIndicator() {
            if (pendingBet) {
                pendingBetIndicator.classList.remove('hidden');
                pendingBetAmountSpan.textContent = 'KES ' + pendingBet.amount.toFixed(2);
            }
        }

        function hidePendingBetIndicator() {
            pendingBetIndicator.classList.add('hidden');
        }

        function updatePlaceBetButton() {
            if (!placeBetBtn) return;

            if (pendingBet) {
                placeBetBtn.textContent = '⏳ QUEUED';
                placeBetBtn.style.background = '#ffaa00';
                placeBetBtn.disabled = true;
            } else if (hasBet) {
                placeBetBtn.textContent = 'CANCEL';
                placeBetBtn.style.background = '#ff4444';
                placeBetBtn.disabled = false;
            } else if (userDemoBalance <= 0 && userBalance <= 0) {
                placeBetBtn.textContent = 'INSUFFICIENT';
                placeBetBtn.style.background = '#4a4a5a';
                placeBetBtn.disabled = true;
            } else {
                let type = 'DEMO';
                if (userBalance > 0) {
                    type = 'REAL';
                } else if (userDemoBalance > 0) {
                    type = 'DEMO';
                }
                
                if (gameActive && !roundCrashed) {
                    if (multiplier <= BET_WINDOW_MAX) {
                        placeBetBtn.textContent = `PLACE ${type}`;
                        placeBetBtn.style.background = '#ffd700';
                    } else {
                        placeBetBtn.textContent = 'QUEUE NEXT';
                        placeBetBtn.style.background = '#ffaa00';
                    }
                } else {
                    placeBetBtn.textContent = 'PLACE NEXT';
                    placeBetBtn.style.background = '#ffd700';
                }
                placeBetBtn.disabled = false;
            }
        }

        function updateBalanceDisplay() {
            demoBalanceDisplay.textContent = userDemoBalance.toFixed(2);
            realBalanceDisplay.textContent = userBalance.toFixed(2);
        }

        function toggleAutoCashout() {
            autoCashoutEnabled = !autoCashoutEnabled;
            if (autoCashoutEnabled) {
                autoCashoutMultiplier = parseFloat(autoCashoutInput.value);
                if (autoCashoutMultiplier < 1.01) autoCashoutMultiplier = 1.01;
                autoCashoutToggle.textContent = `ON @ ${autoCashoutMultiplier.toFixed(2)}x`;
                autoCashoutToggle.classList.add('active');
                autoCashoutInput.disabled = true;
            } else {
                autoCashoutToggle.textContent = 'OFF';
                autoCashoutToggle.classList.remove('active');
                autoCashoutInput.disabled = false;
            }
        }

        function setMode(mode, element) {
            document.querySelectorAll('.mode-btn').forEach(btn => btn.classList.remove('active'));
            element.classList.add('active');
            autoCashoutSection.style.display = mode === 'auto' ? 'block' : 'none';
        }

        function setBet(amount) {
            betInput.value = amount;
        }

        function cancelPendingBet() {
            if (pendingBet) {
                if (pendingBet.type === 'demo') {
                    userDemoBalance += pendingBet.amount;
                } else {
                    userBalance += pendingBet.amount;
                }
                updateBalanceDisplay();
                updateBalancesOnServer();
                
                fetch('api/clear_pending_bet.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' }
                })
                .then(() => {
                    pendingBet = null;
                    hidePendingBetIndicator();
                    updatePlaceBetButton();
                    showNotification('❌ Bet cancelled', 'warning');
                })
                .catch(() => {
                    pendingBet = null;
                    hidePendingBetIndicator();
                    updatePlaceBetButton();
                    showNotification('❌ Bet cancelled', 'warning');
                });
            }
        }

        function placePendingBet() {
            if (!pendingBet) {
                console.log('No pending bet to place');
                return;
            }
            
            if (!gameActive) {
                console.log('Game not active, will place later');
                return;
            }
            
            if (multiplier > BET_WINDOW_MAX) {
                console.log('Betting window closed, will wait for next round');
                return;
            }
            
            if (hasBet) {
                console.log('Already have active bet');
                return;
            }

            console.log('Placing pending bet:', pendingBet);
            const amount = pendingBet.amount;

            if (pendingBet.type === 'demo') {
                usingRealMoney = false;
            } else {
                usingRealMoney = true;
            }

            const success = gameClient.placeBet(
                <?php echo isset($currentUser['id']) ? $currentUser['id'] : 'null'; ?>,
                amount,
                pendingBet.auto_cashout
            );

            if (success) {
                currentBet = amount;
                pendingBet = null;
                hidePendingBetIndicator();
                updatePlaceBetButton();
                
                fetch('api/clear_pending_bet.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' }
                });
                
                console.log('Pending bet placed successfully');
            } else {
                showNotification('Failed to place pending bet - refunding', 'error');
                if (usingRealMoney) {
                    userBalance += amount;
                } else {
                    userDemoBalance += amount;
                }
                updateBalanceDisplay();
                updateBalancesOnServer();
                
                pendingBet = null;
                hidePendingBetIndicator();
                updatePlaceBetButton();
            }
        }

        function placeBet() {
            if (!isLoggedIn) {
                window.location.href = 'login.php';
                return;
            }

            if (pendingBet) {
                showNotification('Bet already queued', 'warning');
                return;
            }

            if (hasBet) {
                const refund = currentBet;
                if (usingRealMoney) {
                    userBalance += refund;
                } else {
                    userDemoBalance += refund;
                }
                hasBet = false;
                currentBet = 0;
                updateBalanceDisplay();
                updatePlaceBetButton();
                cashoutBtn.disabled = true;
                showNotification('❌ Bet cancelled', 'warning');
                updateBalancesOnServer();
                return;
            }

            const amount = parseFloat(betInput.value);

            if (amount < 10) {
                showNotification('Min bet KES 10', 'warning');
                return;
            }

            let betType = null;
            if (userBalance >= amount) {
                usingRealMoney = true;
                userBalance -= amount;
                betType = 'real';
            } else if (userDemoBalance >= amount) {
                usingRealMoney = false;
                userDemoBalance -= amount;
                betType = 'demo';
            } else {
                showNotification('Insufficient balance', 'error');
                showDeposit();
                return;
            }

            updateBalanceDisplay();
            updateBalancesOnServer();

            if (gameActive && !roundCrashed && multiplier <= BET_WINDOW_MAX) {
                const success = gameClient.placeBet(
                    <?php echo isset($currentUser['id']) ? $currentUser['id'] : 'null'; ?>,
                    amount,
                    autoCashoutEnabled ? autoCashoutMultiplier : null
                );

                if (success) {
                    currentBet = amount;
                } else {
                    if (usingRealMoney) {
                        userBalance += amount;
                    } else {
                        userDemoBalance += amount;
                    }
                    updateBalanceDisplay();
                    updateBalancesOnServer();
                    showNotification('Failed to connect to server', 'error');
                }
            } else {
                const betData = {
                    amount: amount,
                    type: betType,
                    auto_cashout: autoCashoutEnabled ? autoCashoutMultiplier : null
                };
                
                pendingBet = betData;
                showPendingBetIndicator();
                updatePlaceBetButton();
                showNotification('⏳ Bet queued for next round', 'warning');
                
                fetch('api/save_pending_bet.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(betData)
                })
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        if (usingRealMoney) {
                            userBalance += amount;
                        } else {
                            userDemoBalance += amount;
                        }
                        updateBalanceDisplay();
                        updateBalancesOnServer();
                        pendingBet = null;
                        hidePendingBetIndicator();
                        updatePlaceBetButton();
                        showNotification('Failed to queue bet', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error saving pending bet:', error);
                });
            }
        }

        function cashout() {
            if (!hasBet) return;

            const success = gameClient.cashout(multiplier);
            
            if (success) {
                cashoutBtn.disabled = true;
                cashoutBtn.textContent = '...';
            } else {
                showNotification('Failed to connect to server', 'error');
            }
        }

        function showDeposit() {
            if (!isLoggedIn) {
                window.location.href = 'login.php';
                return;
            }
            document.getElementById('depositModal').classList.add('show');
        }

        function hideDeposit() {
            document.getElementById('depositModal').classList.remove('show');
        }

        // Initialize
        window.addEventListener('load', () => {
            gameClient.connect();
            startAnimationLoop();
            updateHistoryGrid();
            
            // Refresh balances from server on load
            refreshBalancesFromServer();
        });

        window.addEventListener('beforeunload', () => {
            gameClient.disconnect();
            if (animationFrame) cancelAnimationFrame(animationFrame);
            if (crashTimer) clearTimeout(crashTimer);
            if (betWindowTimeout) clearTimeout(betWindowTimeout);
            if (depositPollInterval) clearInterval(depositPollInterval);
            if (depositTimerInterval) clearInterval(depositTimerInterval);
            if (depositTimeout) clearTimeout(depositTimeout);
        });
    </script>
</body>
</html>