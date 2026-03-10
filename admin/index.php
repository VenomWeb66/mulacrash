<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';
// Add notifications helper
require_once 'notifications_helper.php';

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

// Get unread notifications count for the bell
$unread_notifications = AdminNotifications::getUnreadCount();

// Handle game settings update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_settings'])) {
    $multiplier_type = $_POST['multiplier_type'] ?? 'random';
    $fixed_crash_point = floatval($_POST['fixed_crash_point'] ?? 2.0);
    $house_edge = floatval($_POST['house_edge'] ?? 5);
    $game_paused = isset($_POST['game_paused']) ? 1 : 0;
    $risk_profile = $_POST['risk_profile'] ?? 'normal';
    $min_deposit = floatval($_POST['min_deposit'] ?? 0);
    $max_withdrawal = floatval($_POST['max_withdrawal'] ?? 50000);
    $withdrawal_fee = floatval($_POST['withdrawal_fee'] ?? 0);
    
    // Save settings to database
    $stmt = $conn->prepare("UPDATE settings SET 
        multiplier_type = ?, 
        fixed_crash_point = ?, 
        house_edge = ?, 
        game_paused = ?, 
        risk_profile = ?,
        min_deposit = ?,
        max_withdrawal = ?,
        withdrawal_fee = ?
        WHERE id = 1");
    $stmt->bind_param("sdddsddd", $multiplier_type, $fixed_crash_point, $house_edge, $game_paused, $risk_profile, $min_deposit, $max_withdrawal, $withdrawal_fee);
    
    if ($stmt->execute()) {
        $success = "Game settings updated successfully!";
        
        // Log the action
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'update_settings', ?, ?)");
        $details = "Updated settings: type=$multiplier_type, edge=$house_edge, profile=$risk_profile";
        $log_stmt->bind_param("iss", $user['id'], $details, $ip);
        $log_stmt->execute();
    } else {
        $error = "Failed to update settings: " . $conn->error;
    }
}

// Handle forced multiplier (temporary override)
if (isset($_POST['set_forced_multiplier'])) {
    $forced = floatval($_POST['forced_multiplier'] ?? 0);
    if ($forced > 0) {
        $_SESSION['forced_multiplier'] = $forced;
        $success = "Forced multiplier set to {$forced}x for current session";
        
        // Log the action
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'forced_multiplier', ?, ?)");
        $details = "Set forced multiplier to {$forced}x";
        $log_stmt->bind_param("iss", $user['id'], $details, $ip);
        $log_stmt->execute();
    } else {
        unset($_SESSION['forced_multiplier']);
        $success = "Forced multiplier disabled";
    }
}

// Handle promo code creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_promo'])) {
    $code = strtoupper(trim($_POST['code'] ?? ''));
    $bonus_percentage = intval($_POST['bonus_percentage'] ?? 0);
    $min_deposit = floatval($_POST['min_deposit'] ?? 0);
    $max_uses = intval($_POST['max_uses'] ?? 1);
    $expiry_date = $_POST['expiry_date'] ?? null;
    
    // Set empty expiry to NULL
    if (empty($expiry_date)) {
        $expiry_date = null;
    }
    
    if (empty($code)) {
        $error = "Promo code is required";
    } elseif ($bonus_percentage <= 0 || $bonus_percentage > 1000) {
        $error = "Bonus percentage must be between 1 and 1000";
    } else {
        // Check if code exists
        $stmt = $conn->prepare("SELECT id FROM promo_codes WHERE code = ?");
        $stmt->bind_param("s", $code);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $error = "Promo code already exists";
        } else {
            $stmt = $conn->prepare("INSERT INTO promo_codes (code, bonus_percentage, min_deposit, expiry_date, max_uses, created_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sdisii", $code, $bonus_percentage, $min_deposit, $expiry_date, $max_uses, $user['id']);
            
            if ($stmt->execute()) {
                $success = "Promo code created successfully!";
                
                // Log the action
                $ip = $_SERVER['REMOTE_ADDR'];
                $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'create_promo', ?, ?)");
                $details = "Created promo code: $code with $bonus_percentage% bonus";
                $log_stmt->bind_param("iss", $user['id'], $details, $ip);
                $log_stmt->execute();
            } else {
                $error = "Failed to create promo code: " . $conn->error;
            }
        }
    }
}

// Handle promo code toggle
if (isset($_GET['toggle_promo'])) {
    $promo_id = intval($_GET['toggle_promo']);
    $stmt = $conn->prepare("UPDATE promo_codes SET is_active = NOT is_active WHERE id = ?");
    $stmt->bind_param("i", $promo_id);
    $stmt->execute();
    $success = "Promo code status updated";
    
    // Log the action
    $ip = $_SERVER['REMOTE_ADDR'];
    $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'toggle_promo', ?, ?)");
    $details = "Toggled promo code ID: $promo_id";
    $log_stmt->bind_param("iss", $user['id'], $details, $ip);
    $log_stmt->execute();
    
    header("Location: index.php#promo");
    exit();
}

// Handle promo code delete
if (isset($_GET['delete_promo'])) {
    $promo_id = intval($_GET['delete_promo']);
    $stmt = $conn->prepare("DELETE FROM promo_codes WHERE id = ?");
    $stmt->bind_param("i", $promo_id);
    $stmt->execute();
    $success = "Promo code deleted";
    
    // Log the action
    $ip = $_SERVER['REMOTE_ADDR'];
    $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'delete_promo', ?, ?)");
    $details = "Deleted promo code ID: $promo_id";
    $log_stmt->bind_param("iss", $user['id'], $details, $ip);
    $log_stmt->execute();
    
    header("Location: index.php#promo");
    exit();
}

// Handle withdrawal approval
if (isset($_GET['approve_withdrawal'])) {
    $withdrawal_id = intval($_GET['approve_withdrawal']);
    
    // Get withdrawal details
    $stmt = $conn->prepare("SELECT * FROM withdrawals WHERE id = ?");
    $stmt->bind_param("i", $withdrawal_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $withdrawal = $result->fetch_assoc();
    
    if ($withdrawal) {
        // Update withdrawal status
        $stmt = $conn->prepare("UPDATE withdrawals SET status = 'approved', processed_by = ?, processed_at = NOW() WHERE id = ?");
        $stmt->bind_param("ii", $user['id'], $withdrawal_id);
        $stmt->execute();
        
        // Update transaction status
        $stmt = $conn->prepare("UPDATE transactions SET status = 'completed', processed_by = ?, processed_at = NOW() WHERE reference = ?");
        $stmt->bind_param("is", $user['id'], $withdrawal['reference']);
        $stmt->execute();
        
        // Update user's total withdrawn
        $stmt = $conn->prepare("UPDATE users SET total_withdrawn = total_withdrawn + ? WHERE id = ?");
        $stmt->bind_param("di", $withdrawal['amount'], $withdrawal['user_id']);
        $stmt->execute();
        
        // Create notification for user
        $title = "Withdrawal Approved";
        $message = "Your withdrawal of KES " . number_format($withdrawal['amount'], 2) . " has been approved and will be sent to " . $withdrawal['phone'];
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, 'withdrawal', ?, ?)");
        $stmt->bind_param("iss", $withdrawal['user_id'], $title, $message);
        $stmt->execute();
        
        // Log the action
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'approve_withdrawal', ?, ?)");
        $details = "Approved withdrawal #$withdrawal_id for KES " . $withdrawal['amount'];
        $log_stmt->bind_param("iss", $user['id'], $details, $ip);
        $log_stmt->execute();
        
        $success = "Withdrawal #{$withdrawal_id} approved!";
    }
}

// Handle withdrawal rejection
if (isset($_GET['reject_withdrawal']) && isset($_GET['notes'])) {
    $withdrawal_id = intval($_GET['reject_withdrawal']);
    $notes = $_GET['notes'] ?? 'Rejected by admin';
    
    // Get withdrawal details
    $stmt = $conn->prepare("SELECT * FROM withdrawals WHERE id = ?");
    $stmt->bind_param("i", $withdrawal_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $withdrawal = $result->fetch_assoc();
    
    if ($withdrawal) {
        // Refund user
        $stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
        $stmt->bind_param("di", $withdrawal['amount'], $withdrawal['user_id']);
        $stmt->execute();
        
        // Update withdrawal status
        $stmt = $conn->prepare("UPDATE withdrawals SET status = 'rejected', admin_notes = ?, processed_by = ?, processed_at = NOW() WHERE id = ?");
        $stmt->bind_param("sii", $notes, $user['id'], $withdrawal_id);
        $stmt->execute();
        
        // Update transaction status
        $stmt = $conn->prepare("UPDATE transactions SET status = 'cancelled', processed_by = ?, processed_at = NOW() WHERE reference = ?");
        $stmt->bind_param("is", $user['id'], $withdrawal['reference']);
        $stmt->execute();
        
        // Create notification for user
        $title = "Withdrawal Rejected";
        $message = "Your withdrawal request of KES " . number_format($withdrawal['amount'], 2) . " has been rejected. Funds have been returned to your account.";
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, 'withdrawal', ?, ?)");
        $stmt->bind_param("iss", $withdrawal['user_id'], $title, $message);
        $stmt->execute();
        
        // Log the action
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'reject_withdrawal', ?, ?)");
        $details = "Rejected withdrawal #$withdrawal_id. Reason: $notes";
        $log_stmt->bind_param("iss", $user['id'], $details, $ip);
        $log_stmt->execute();
        
        $success = "Withdrawal #{$withdrawal_id} rejected and user refunded!";
    }
}

// Handle mark as sent
if (isset($_GET['mark_sent']) && isset($_GET['code'])) {
    $withdrawal_id = intval($_GET['mark_sent']);
    $mpesa_code = $_GET['code'];
    
    $stmt = $conn->prepare("UPDATE withdrawals SET status = 'completed', mpesa_code = ?, processed_by = ?, processed_at = NOW() WHERE id = ?");
    $stmt->bind_param("sii", $mpesa_code, $user['id'], $withdrawal_id);
    $stmt->execute();
    
    // Get withdrawal details for notification
    $stmt = $conn->prepare("SELECT * FROM withdrawals WHERE id = ?");
    $stmt->bind_param("i", $withdrawal_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $withdrawal = $result->fetch_assoc();
    
    if ($withdrawal) {
        // Create notification for user
        $title = "Withdrawal Sent";
        $message = "Your withdrawal of KES " . number_format($withdrawal['amount'], 2) . " has been sent to your M-Pesa account. Code: $mpesa_code";
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, 'withdrawal', ?, ?)");
        $stmt->bind_param("iss", $withdrawal['user_id'], $title, $message);
        $stmt->execute();
    }
    
    // Log the action
    $ip = $_SERVER['REMOTE_ADDR'];
    $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'mark_sent', ?, ?)");
    $details = "Marked withdrawal #$withdrawal_id as sent. M-Pesa code: $mpesa_code";
    $log_stmt->bind_param("iss", $user['id'], $details, $ip);
    $log_stmt->execute();
    
    $success = "Withdrawal #{$withdrawal_id} marked as sent!";
    header("Location: index.php#withdrawals");
    exit();
}

// Get current settings from database
$result = $conn->query("SELECT * FROM settings WHERE id = 1");
$settings = $result->fetch_assoc();

// If no settings in database, use defaults
if (!$settings) {
    $settings = [
        'multiplier_type' => 'random',
        'fixed_crash_point' => 2.0,
        'house_edge' => 5,
        'game_paused' => 0,
        'risk_profile' => 'normal',
        'min_deposit' => 0,
        'max_withdrawal' => 50000,
        'withdrawal_fee' => 0
    ];
}

// Get forced multiplier from session
$forcedMultiplier = isset($_SESSION['forced_multiplier']) ? floatval($_SESSION['forced_multiplier']) : 0;

// ============================================
// ACCURATE FINANCIAL STATISTICS
// ============================================

// Get REAL confirmed deposits only (exclude pending and demo)
$deposit_query = "SELECT 
    COUNT(*) as total_deposit_count,
    COALESCE(SUM(amount), 0) as total_deposit_amount
    FROM transactions 
    WHERE type = 'deposit' 
    AND status = 'completed'";
$deposit_result = $conn->query($deposit_query);
$deposit_stats = $deposit_result->fetch_assoc();

// Get total withdrawals (approved and completed only)
$withdrawal_query = "SELECT 
    COUNT(*) as total_withdrawal_count,
    COALESCE(SUM(amount), 0) as total_withdrawal_amount
    FROM withdrawals 
    WHERE status IN ('approved', 'completed')";
$withdrawal_result = $conn->query($withdrawal_query);
$withdrawal_stats = $withdrawal_result->fetch_assoc();

// Get today's real deposits
$today_deposit_query = "SELECT 
    COALESCE(SUM(amount), 0) as today_deposits
    FROM transactions 
    WHERE type = 'deposit' 
    AND status = 'completed'
    AND DATE(created_at) = CURDATE()";
$today_deposit_result = $conn->query($today_deposit_query);
$today_deposit = $today_deposit_result->fetch_assoc()['today_deposits'];

// Get today's withdrawals
$today_withdrawal_query = "SELECT 
    COALESCE(SUM(amount), 0) as today_withdrawals
    FROM withdrawals 
    WHERE status IN ('approved', 'completed')
    AND DATE(created_at) = CURDATE()";
$today_withdrawal_result = $conn->query($today_withdrawal_query);
$today_withdrawal = $today_withdrawal_result->fetch_assoc()['today_withdrawals'];

// Get pending deposits count
$pending_deposit_query = "SELECT 
    COUNT(*) as pending_deposits
    FROM transactions 
    WHERE type = 'deposit' 
    AND status = 'pending'";
$pending_deposit_result = $conn->query($pending_deposit_query);
$pending_deposits = $pending_deposit_result->fetch_assoc()['pending_deposits'];

// Get pending withdrawals
$pending_withdrawals_query = "SELECT w.*, u.username, u.phone 
    FROM withdrawals w 
    JOIN users u ON w.user_id = u.id 
    WHERE w.status = 'pending' 
    ORDER BY w.created_at DESC";
$pending_withdrawals = $conn->query($pending_withdrawals_query)->fetch_all(MYSQLI_ASSOC);

// Get processed withdrawals
$processed_by_exists = false;
$check_column = $conn->query("SHOW COLUMNS FROM withdrawals LIKE 'processed_by'");
if ($check_column && $check_column->num_rows > 0) {
    $processed_by_exists = true;
}

if ($processed_by_exists) {
    $processed_withdrawals_query = "SELECT w.*, u.username, u.phone,
        (SELECT username FROM users WHERE id = w.processed_by) as admin_name
        FROM withdrawals w 
        JOIN users u ON w.user_id = u.id 
        WHERE w.status IN ('approved', 'completed', 'rejected') 
        ORDER BY w.processed_at DESC LIMIT 50";
} else {
    $processed_withdrawals_query = "SELECT w.*, u.username, u.phone,
        NULL as admin_name
        FROM withdrawals w 
        JOIN users u ON w.user_id = u.id 
        WHERE w.status IN ('approved', 'completed', 'rejected') 
        ORDER BY w.processed_at DESC LIMIT 50";
}
$processed_withdrawals = $conn->query($processed_withdrawals_query)->fetch_all(MYSQLI_ASSOC);

// Get recent transactions
$transactions_query = "SELECT t.*, u.username 
    FROM transactions t 
    JOIN users u ON t.user_id = u.id 
    WHERE t.type IN ('deposit', 'withdrawal', 'bet', 'win', 'referral_bonus')
    ORDER BY t.created_at DESC LIMIT 100";
$transactions = $conn->query($transactions_query)->fetch_all(MYSQLI_ASSOC);

// Get active bets
$active_bets_query = "SELECT b.*, u.username FROM bets b JOIN users u ON b.user_id = u.id WHERE b.status = 'active' ORDER BY b.created_at DESC";
$active_bets = $conn->query($active_bets_query)->fetch_all(MYSQLI_ASSOC);

// Get profit/loss stats for today (real money only)
$profit_loss_query = "SELECT 
    COALESCE(SUM(CASE WHEN type = 'bet' THEN amount ELSE 0 END), 0) as total_bets,
    COALESCE(SUM(CASE WHEN type = 'win' THEN amount ELSE 0 END), 0) as total_wins
    FROM transactions 
    WHERE DATE(created_at) = CURDATE() 
    AND status = 'completed'";
$profit_loss_result = $conn->query($profit_loss_query);
$profit_loss_stats = $profit_loss_result->fetch_assoc();

$profit_loss = $profit_loss_stats['total_bets'] - $profit_loss_stats['total_wins'];

// Get user stats
$user_stats_query = "SELECT 
    COUNT(*) as total_users,
    COALESCE(SUM(balance), 0) as total_balance,
    COALESCE(SUM(CASE WHEN account_type = 'real' THEN balance ELSE 0 END), 0) as real_balance,
    COALESCE(SUM(CASE WHEN account_type = 'demo' THEN 1 ELSE 0 END), 0) as demo_users
    FROM users";
$user_stats = $conn->query($user_stats_query)->fetch_assoc();

// Get promo codes
$promo_query = "SELECT p.*, u.username as creator_name 
    FROM promo_codes p 
    LEFT JOIN users u ON p.created_by = u.id 
    ORDER BY p.created_at DESC";
$promo_codes = $conn->query($promo_query)->fetch_all(MYSQLI_ASSOC);

// Get recent admin logs
$recent_logs = [];
$table_check = $conn->query("SHOW TABLES LIKE 'admin_logs'");
if ($table_check && $table_check->num_rows > 0) {
    $log_stmt = $conn->prepare("SELECT * FROM admin_logs WHERE admin_id = ? ORDER BY created_at DESC LIMIT 10");
    $log_stmt->bind_param("i", $user['id']);
    $log_stmt->execute();
    $recent_logs = $log_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// ============================================
// RISK PROFILE CONFIGURATION
// ============================================
$riskProfiles = [
    'low' => [
        'name' => 'Low',
        'min' => 1.2,
        'max' => 3.0,
        'baseProbability' => 0.002,
        'description' => 'Crashes between 1.2x - 3.0x',
        'color' => '#44ff44'
    ],
    'normal' => [
        'name' => 'Normal',
        'min' => 1.5,
        'max' => 10.0,
        'baseProbability' => 0.003,
        'description' => 'Crashes between 1.5x - 10.0x',
        'color' => '#ffd700'
    ],
    'high' => [
        'name' => 'High',
        'min' => 2.0,
        'max' => 50.0,
        'baseProbability' => 0.005,
        'description' => 'Crashes between 2.0x - 50.0x',
        'color' => '#ffaa00'
    ],
    'extreme' => [
        'name' => 'Extreme',
        'min' => 3.0,
        'max' => 100.0,
        'baseProbability' => 0.008,
        'description' => 'Crashes between 3.0x - 100.0x',
        'color' => '#ff4444'
    ]
];

$currentRiskProfile = $riskProfiles[$settings['risk_profile']] ?? $riskProfiles['normal'];

// Calculate effective probability with house edge
$baseProbability = $currentRiskProfile['baseProbability'];
$effectiveProbability = $baseProbability * (1 + ($settings['house_edge'] / 100));
$expectedRounds = round(1 / $effectiveProbability);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - MulaCrush</title>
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
            max-width: 1400px;
            margin: 0 auto;
        }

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

        .admin-header-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        /* Notification Bell */
        .notification-bell {
            position: relative;
            cursor: pointer;
            padding: 8px 12px;
            background: #2a2f3a;
            border-radius: 40px;
            display: flex;
            align-items: center;
            transition: all 0.3s;
            text-decoration: none;
            color: white;
        }

        .notification-bell:hover {
            background: #3a404b;
            transform: scale(1.05);
        }

        .bell-icon {
            font-size: 20px;
            margin-right: 5px;
        }

        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #ff4444;
            color: white;
            font-size: 11px;
            font-weight: 700;
            min-width: 18px;
            height: 18px;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 5px;
            border: 2px solid #1a1e24;
            animation: pulse-badge 2s infinite;
        }

        @keyframes pulse-badge {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        .admin-user {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .profile-btn {
            background: #ffd700;
            color: #000;
            text-decoration: none;
            padding: 8px 20px;
            border-radius: 40px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }

        .profile-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255,215,0,0.3);
        }

        .admin-badge {
            background: #2a2f3a;
            color: #ffd700;
            padding: 8px 20px;
            border-radius: 40px;
            font-weight: 700;
            border: 1px solid #ffd700;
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

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            border: 1px solid rgba(255,215,0,0.2);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(255,215,0,0.2);
        }

        .stat-card h3 {
            color: #8e9aaf;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 800;
            color: #ffd700;
        }

        .stat-label {
            color: #44ff44;
            font-size: 12px;
            margin-top: 5px;
        }

        .stat-note {
            color: #ffaa00;
            font-size: 11px;
            margin-top: 5px;
        }

        /* Game Preview */
        .game-preview {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 30px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .preview-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .preview-header h2 {
            color: #ffd700;
            font-size: 20px;
        }

        .preview-badge {
            background: #2a2f3a;
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 14px;
        }

        .preview-badge.fixed {
            color: #44ff44;
            border: 1px solid #44ff44;
        }

        .preview-badge.random {
            color: #ffd700;
            border: 1px solid #ffd700;
        }

        /* Risk Profile Card with House Edge */
        .risk-profile-card {
            background: #2a2f3a;
            border-radius: 30px;
            padding: 20px;
            margin-top: 20px;
            border-left: 5px solid <?php echo $currentRiskProfile['color']; ?>;
            position: relative;
            overflow: hidden;
        }

        .risk-profile-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 150px;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,215,0,0.1));
            pointer-events: none;
        }

        .risk-profile-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .risk-profile-name {
            font-size: 18px;
            font-weight: 700;
            color: <?php echo $currentRiskProfile['color']; ?>;
        }

        .risk-profile-range {
            background: #1a1e24;
            padding: 5px 15px;
            border-radius: 30px;
            font-size: 14px;
        }

        .risk-profile-description {
            color: #8e9aaf;
            font-size: 14px;
            margin-bottom: 15px;
        }

        /* House Edge Effect Display */
        .edge-effect {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 15px;
            padding: 15px;
            background: #1a1e24;
            border-radius: 20px;
        }

        .edge-item {
            text-align: center;
        }

        .edge-label {
            color: #8e9aaf;
            font-size: 11px;
            margin-bottom: 5px;
        }

        .edge-value {
            font-size: 18px;
            font-weight: 700;
        }

        .edge-base {
            color: #ffd700;
        }

        .edge-effective {
            color: #ff4444;
            font-size: 20px;
        }

        .edge-progress {
            grid-column: span 2;
            height: 10px;
            background: #2a2f3a;
            border-radius: 10px;
            overflow: hidden;
            margin-top: 5px;
        }

        .edge-progress-fill {
            height: 100%;
            width: <?php echo min(100, ($effectiveProbability / 0.01) * 100); ?>%;
            background: linear-gradient(90deg, #ffd700, #ff4444);
            border-radius: 10px;
            transition: width 0.3s;
        }

        .risk-preview {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-top: 15px;
        }

        .risk-item {
            background: #1a1e24;
            border-radius: 20px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }

        .risk-item:hover {
            transform: translateY(-3px);
        }

        .risk-item.active {
            border-color: <?php echo $currentRiskProfile['color']; ?>;
            background: <?php echo $currentRiskProfile['color']; ?>10;
        }

        .risk-item.low .risk-color {
            color: #44ff44;
        }
        .risk-item.normal .risk-color {
            color: #ffd700;
        }
        .risk-item.high .risk-color {
            color: #ffaa00;
        }
        .risk-item.extreme .risk-color {
            color: #ff4444;
        }

        .risk-color {
            font-size: 24px;
            margin-bottom: 5px;
        }

        .risk-name {
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .risk-range {
            font-size: 11px;
            color: #8e9aaf;
        }

        .canvas-container {
            position: relative;
            width: 100%;
            max-width: 600px;
            margin: 0 auto;
            aspect-ratio: 4/3;
            background: linear-gradient(180deg, #1e2a3a, #0f1a24);
            border-radius: 20px;
            overflow: hidden;
        }

        #adminCanvas {
            width: 100%;
            height: 100%;
            display: block;
        }

        .preview-multiplier {
            position: absolute;
            top: 15px;
            right: 15px;
            background: rgba(0,0,0,0.7);
            padding: 8px 18px;
            border-radius: 30px;
            font-size: 20px;
            font-weight: 700;
            color: #44ff44;
            z-index: 10;
            backdrop-filter: blur(5px);
            border: 1px solid rgba(255,255,255,0.1);
        }

        .countdown-circle {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 80px;
            height: 80px;
            background: rgba(0,0,0,0.8);
            border: 3px solid #ffd700;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 20;
            backdrop-filter: blur(5px);
            box-shadow: 0 0 30px rgba(255, 215, 0, 0.3);
            animation: pulse-circle 1s infinite;
        }

        .countdown-number {
            font-size: 36px;
            font-weight: 800;
            color: #ffd700;
            text-shadow: 0 0 20px rgba(255, 215, 0, 0.5);
        }

        @keyframes pulse-circle {
            0% { transform: translate(-50%, -50%) scale(1); opacity: 1; }
            50% { transform: translate(-50%, -50%) scale(1.05); opacity: 0.9; }
            100% { transform: translate(-50%, -50%) scale(1); opacity: 1; }
        }

        .game-info {
            display: flex;
            justify-content: space-between;
            margin-top: 15px;
            padding: 15px;
            background: #2a2f3a;
            border-radius: 30px;
        }

        .game-info-item {
            text-align: center;
        }

        .game-info-label {
            color: #8e9aaf;
            font-size: 12px;
        }

        .game-info-value {
            color: #ffd700;
            font-size: 18px;
            font-weight: 700;
        }

        .forced-section {
            background: #2a2f3a;
            border-radius: 30px;
            padding: 15px;
            margin-top: 20px;
            border: 1px solid #ffaa00;
        }

        .forced-section h3 {
            color: #ffaa00;
            margin-bottom: 10px;
            font-size: 16px;
        }

        .forced-form {
            display: flex;
            gap: 10px;
        }

        .forced-input {
            flex: 1;
            padding: 12px;
            background: #1a1e24;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            font-size: 16px;
        }

        .forced-btn {
            background: #ffaa00;
            color: #000;
            border: none;
            padding: 12px 25px;
            border-radius: 30px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
        }

        .forced-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255,170,0,0.3);
        }

        .forced-btn.clear {
            background: #ff4444;
            color: white;
        }

        .forced-active {
            background: rgba(255, 170, 0, 0.2);
            border: 1px solid #ffaa00;
            color: #ffaa00;
            padding: 10px;
            border-radius: 30px;
            margin-top: 10px;
            text-align: center;
        }

        /* Settings Panel */
        .settings-panel {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .settings-panel h2 {
            color: #ffd700;
            margin-bottom: 20px;
        }

        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .setting-item {
            margin-bottom: 15px;
        }

        .setting-item label {
            display: block;
            color: #8e9aaf;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .setting-item input, .setting-item select {
            width: 100%;
            padding: 12px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            font-size: 16px;
            transition: all 0.3s;
        }

        .setting-item input:focus, .setting-item select:focus {
            outline: none;
            border-color: #ffd700;
            box-shadow: 0 0 15px rgba(255,215,0,0.2);
        }

        .setting-item small {
            display: block;
            color: #8e9aaf;
            font-size: 11px;
            margin-top: 5px;
        }

        .house-edge-preview {
            margin-top: 10px;
            padding: 10px;
            background: #1a1e24;
            border-radius: 20px;
            border-left: 3px solid #ffaa00;
        }

        .house-edge-preview .probability {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .house-edge-preview .probability-bar {
            height: 6px;
            background: #2a2f3a;
            border-radius: 6px;
            overflow: hidden;
        }

        .house-edge-preview .probability-fill {
            height: 100%;
            background: linear-gradient(90deg, #ffd700, #ff4444);
            border-radius: 6px;
            transition: width 0.3s;
        }

        .toggle-switch {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .toggle-switch input[type="checkbox"] {
            width: 50px;
            height: 25px;
            appearance: none;
            background: #2a2f3a;
            border-radius: 25px;
            position: relative;
            cursor: pointer;
            border: 2px solid #3a404b;
        }

        .toggle-switch input[type="checkbox"]:checked {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            border-color: #ffd700;
        }

        .toggle-switch input[type="checkbox"]::before {
            content: '';
            position: absolute;
            width: 19px;
            height: 19px;
            background: white;
            border-radius: 50%;
            top: 1px;
            left: 1px;
            transition: transform 0.3s cubic-bezier(0.68, -0.55, 0.265, 1.55);
        }

        .toggle-switch input[type="checkbox"]:checked::before {
            transform: translateX(25px);
            background: #000;
        }

        .save-btn {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            color: #000;
            border: none;
            padding: 15px 30px;
            border-radius: 40px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            margin-top: 20px;
            transition: all 0.3s;
            box-shadow: 0 5px 15px rgba(255,215,0,0.3);
        }

        .save-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(255,215,0,0.5);
        }

        /* Toggle Sections */
        .toggle-section {
            margin-bottom: 20px;
            border-radius: 30px;
            overflow: hidden;
            border: 1px solid rgba(255,215,0,0.2);
            background: #1a1e24;
        }

        .toggle-header {
            background: #1a1e24;
            padding: 18px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .toggle-header:hover {
            background: #2a2f3a;
        }

        .toggle-header h2 {
            color: #ffd700;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .badge {
            background: #ffd700;
            color: #000;
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 600;
        }

        .toggle-content {
            background: #1a1e24;
            padding: 0 25px;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.5s ease-out, padding 0.3s;
        }

        .toggle-content.active {
            padding: 25px;
            max-height: 2000px;
            border-top: 1px solid rgba(255,215,0,0.1);
        }

        /* Tables */
        .table-container {
            background: #1a1e24;
            border-radius: 30px;
            padding: 0;
            overflow: hidden;
            border: 1px solid rgba(255,215,0,0.1);
            margin-bottom: 20px;
        }

        .table-header {
            background: #2a2f3a;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid rgba(255,215,0,0.2);
        }

        .table-header h3 {
            color: #ffd700;
            font-size: 16px;
        }

        .table-wrapper {
            padding: 20px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            text-align: left;
            padding: 15px 10px;
            color: #8e9aaf;
            font-weight: 600;
            font-size: 13px;
            border-bottom: 1px solid #2a2f3a;
        }

        td {
            padding: 15px 10px;
            border-bottom: 1px solid #2a2f3a;
        }

        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }

        .status-pending {
            background: rgba(255, 170, 0, 0.2);
            color: #ffaa00;
            border: 1px solid #ffaa00;
        }

        .status-approved {
            background: rgba(68, 255, 68, 0.2);
            color: #44ff44;
            border: 1px solid #44ff44;
        }

        .status-completed {
            background: rgba(0, 200, 83, 0.2);
            color: #00c853;
            border: 1px solid #00c853;
        }

        .status-rejected {
            background: rgba(255, 68, 68, 0.2);
            color: #ff4444;
            border: 1px solid #ff4444;
        }

        .action-btn {
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            margin: 0 5px;
            text-decoration: none;
            display: inline-block;
        }

        .action-btn:hover {
            transform: scale(0.95);
        }

        .approve-btn {
            background: #44ff44;
            color: #000;
        }

        .reject-btn {
            background: #ff4444;
            color: white;
        }

        .edit-btn {
            background: #ffd700;
            color: #000;
        }

        .view-btn {
            background: #2a2f3a;
            color: white;
        }

        /* Promo Code Form */
        .promo-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
            padding: 20px;
            background: #2a2f3a;
            border-radius: 30px;
        }

        .promo-form input, .promo-form select {
            padding: 12px;
            background: #1a1e24;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
        }

        .promo-form button {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            color: #000;
            border: none;
            padding: 12px 25px;
            border-radius: 30px;
            font-weight: 700;
            cursor: pointer;
        }

        /* Messages */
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

        .admin-nav {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .admin-nav a {
            color: #8e9aaf;
            text-decoration: none;
            padding: 10px 20px;
            border-radius: 30px;
            background: #1a1e24;
            cursor: pointer;
        }

        .admin-nav a:hover {
            background: #2a2f3a;
            color: #ffd700;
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
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }

        .modal.show {
            display: flex;
        }

        .modal-content {
            background: #1a1e24;
            border-radius: 30px;
            padding: 30px;
            width: 90%;
            max-width: 500px;
            border: 2px solid #ffd700;
        }

        .modal-content h3 {
            color: #ffd700;
            margin-bottom: 20px;
        }

        .modal-input {
            width: 100%;
            padding: 12px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            margin-bottom: 15px;
        }

        .modal-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .modal-btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
        }

        .modal-btn.confirm {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            color: #000;
        }

        .modal-btn.cancel {
            background: #2a2f3a;
            color: white;
        }

        .scroll-top {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            color: #000;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 24px;
            box-shadow: 0 5px 20px rgba(255,215,0,0.3);
            z-index: 100;
        }

        .scroll-top:hover {
            transform: translateY(-5px) scale(1.1);
        }

        .risk-info {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            margin-left: 8px;
        }
        
        .risk-low { background: rgba(68,255,68,0.2); color: #44ff44; border: 1px solid #44ff44; }
        .risk-normal { background: rgba(255,215,0,0.2); color: #ffd700; border: 1px solid #ffd700; }
        .risk-high { background: rgba(255,170,0,0.2); color: #ffaa00; border: 1px solid #ffaa00; }
        .risk-extreme { background: rgba(255,68,68,0.2); color: #ff4444; border: 1px solid #ff4444; }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>MULA<span>CRUSH</span> ADMIN</h1>
            <div class="admin-header-right">
                <!-- Notification Bell -->
                <a href="notifications.php" class="notification-bell">
                    <span class="bell-icon">🔔</span>
                    <?php if ($unread_notifications > 0): ?>
                    <span class="notification-badge" id="notificationBadge"><?php echo $unread_notifications; ?></span>
                    <?php endif; ?>
                </a>
                
                <div class="admin-user">
                    <a href="profile.php" class="profile-btn">
                        <span>👤</span> PROFILE
                    </a>
                    <span class="admin-badge">ADMIN</span>
                    <span><?php echo htmlspecialchars($user['username']); ?></span>
                    <a href="../logout.php" class="logout-btn">LOGOUT</a>
                </div>
            </div>
        </div>

        <?php if (isset($success)): ?>
        <div class="success-message">✅ <?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
        <div class="error-message">❌ <?php echo $error; ?></div>
        <?php endif; ?>

        <div class="admin-nav">
            <a onclick="scrollToSection('dashboard')">Dashboard</a>
            <a onclick="scrollToSection('withdrawals')">Withdrawals</a>
            <a onclick="scrollToSection('transactions')">Transactions</a>
            <a onclick="scrollToSection('promo')">Promo Codes</a>
            <a onclick="scrollToSection('bets')">Bets</a>
            <a onclick="scrollToSection('settings')">Settings</a>
            <a onclick="scrollToSection('users')">Users</a>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid" id="dashboard">
            <div class="stat-card">
                <h3>TOTAL REAL DEPOSITS</h3>
                <div class="stat-value">KES <?php echo number_format($deposit_stats['total_deposit_amount'], 2); ?></div>
                <div class="stat-label"><?php echo $deposit_stats['total_deposit_count']; ?> transactions</div>
                <div class="stat-note">Pending: <?php echo $pending_deposits; ?></div>
            </div>
            <div class="stat-card">
                <h3>TOTAL WITHDRAWALS</h3>
                <div class="stat-value">KES <?php echo number_format($withdrawal_stats['total_withdrawal_amount'], 2); ?></div>
                <div class="stat-label"><?php echo $withdrawal_stats['total_withdrawal_count']; ?> transactions</div>
                <div class="stat-note">Net Flow: KES <?php echo number_format($deposit_stats['total_deposit_amount'] - $withdrawal_stats['total_withdrawal_amount'], 2); ?></div>
            </div>
            <div class="stat-card">
                <h3>TODAY'S PROFIT/LOSS</h3>
                <div class="stat-value" style="color: <?php echo $profit_loss >= 0 ? '#44ff44' : '#ff4444'; ?>">
                    KES <?php echo number_format(abs($profit_loss), 2); ?>
                </div>
                <div class="stat-label"><?php echo $profit_loss >= 0 ? 'Profit' : 'Loss'; ?></div>
            </div>
            <div class="stat-card">
                <h3>TODAY'S ACTIVITY</h3>
                <div class="stat-value">KES <?php echo number_format($today_deposit, 2); ?></div>
                <div class="stat-label">Deposits: KES <?php echo number_format($today_deposit, 2); ?></div>
                <div class="stat-note">Withdrawals: KES <?php echo number_format($today_withdrawal, 2); ?></div>
            </div>
        </div>

        <!-- Game Preview with Risk Profile Display -->
        <div class="game-preview">
            <div class="preview-header">
                <h2>🎮 LIVE GAME PREVIEW</h2>
                <span class="preview-badge <?php echo $settings['multiplier_type']; ?>">
                    <?php echo strtoupper($settings['multiplier_type']); ?> MODE
                    <?php if ($settings['multiplier_type'] == 'fixed'): ?>
                    - CRASHES AT <?php echo $settings['fixed_crash_point']; ?>x
                    <?php endif; ?>
                </span>
            </div>
            
            <!-- Risk Profile Card with House Edge Effect -->
            <div class="risk-profile-card">
                <div class="risk-profile-title">
                    <span class="risk-profile-name">⚡ <?php echo $currentRiskProfile['name']; ?> RISK PROFILE</span>
                    <span class="risk-profile-range"><?php echo $currentRiskProfile['description']; ?></span>
                </div>
                <div class="risk-profile-description">
                    Base crash probability: <?php echo ($currentRiskProfile['baseProbability'] * 1000); ?> per 1000 rounds
                </div>
                
                <!-- House Edge Effect Display -->
                <div class="edge-effect">
                    <div class="edge-item">
                        <div class="edge-label">BASE PROBABILITY</div>
                        <div class="edge-value edge-base"><?php echo ($currentRiskProfile['baseProbability'] * 1000); ?>/1000</div>
                    </div>
                    <div class="edge-item">
                        <div class="edge-label">WITH <?php echo $settings['house_edge']; ?>% EDGE</div>
                        <div class="edge-value edge-effective"><?php echo round($effectiveProbability * 1000); ?>/1000</div>
                    </div>
                    <div class="edge-progress">
                        <div class="edge-progress-fill" style="width: <?php echo min(100, ($effectiveProbability / 0.01) * 100); ?>%"></div>
                    </div>
                    <div style="grid-column: span 2; text-align: center; font-size: 11px; color: #8e9aaf;">
                        Expected crash every ~<?php echo $expectedRounds; ?> rounds
                    </div>
                </div>
                
                <!-- Risk Profile Preview -->
                <div class="risk-preview">
                    <?php foreach ($riskProfiles as $key => $profile): ?>
                    <div class="risk-item <?php echo $key; ?> <?php echo ($settings['risk_profile'] == $key) ? 'active' : ''; ?>" onclick="selectRiskProfile('<?php echo $key; ?>')">
                        <div class="risk-color">⚡</div>
                        <div class="risk-name"><?php echo $profile['name']; ?></div>
                        <div class="risk-range"><?php echo $profile['min']; ?>x - <?php echo $profile['max']; ?>x</div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="canvas-container">
                <canvas id="adminCanvas" width="600" height="450"></canvas>
                <div class="preview-multiplier" id="previewMultiplier">1.00x</div>
                <div class="countdown-circle" id="countdownCircle" style="display: none;">
                    <span class="countdown-number" id="countdownNumber">10</span>
                </div>
            </div>
            <div class="game-info">
                <div class="game-info-item">
                    <div class="game-info-label">Current Mode</div>
                    <div class="game-info-value"><?php echo ucfirst($settings['multiplier_type']); ?></div>
                </div>
                <div class="game-info-item">
                    <div class="game-info-label">House Edge</div>
                    <div class="game-info-value"><?php echo $settings['house_edge']; ?>%</div>
                </div>
                <div class="game-info-item">
                    <div class="game-info-label">Risk Profile</div>
                    <div class="game-info-value" style="color: <?php echo $currentRiskProfile['color']; ?>">
                        <?php echo ucfirst($settings['risk_profile']); ?>
                    </div>
                </div>
                <div class="game-info-item">
                    <div class="game-info-label">Status</div>
                    <div class="game-info-value" style="color: <?php echo $settings['game_paused'] ? '#ff4444' : '#44ff44'; ?>">
                        <?php echo $settings['game_paused'] ? 'PAUSED' : 'ACTIVE'; ?>
                    </div>
                </div>
            </div>
            
            <!-- Forced Multiplier Section -->
            <div class="forced-section">
                <h3>⚡ TEMPORARY OVERRIDE</h3>
                <form method="POST" class="forced-form">
                    <input type="number" name="forced_multiplier" class="forced-input" placeholder="Enter multiplier (e.g., 2.5)" step="0.1" min="1.1" value="<?php echo $forcedMultiplier > 0 ? $forcedMultiplier : ''; ?>">
                    <button type="submit" name="set_forced_multiplier" class="forced-btn">SET</button>
                    <?php if ($forcedMultiplier > 0): ?>
                    <button type="submit" name="set_forced_multiplier" value="0" class="forced-btn clear">CLEAR</button>
                    <?php endif; ?>
                </form>
                <?php if ($forcedMultiplier > 0): ?>
                <div class="forced-active">
                    ⚡ ACTIVE: Game will crash at <strong><?php echo $forcedMultiplier; ?>x</strong> (session only)
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Settings Panel -->
        <div class="toggle-section" id="settings" data-toggle="settings">
            <div class="toggle-header" onclick="toggleSection(this, 'settings')">
                <h2>⚙️ GAME SETTINGS</h2>
                <div class="badge">Click to <?php echo isset($_COOKIE['toggle_settings']) && $_COOKIE['toggle_settings'] == 'open' ? 'close' : 'open'; ?></div>
            </div>
            <div class="toggle-content">
                <form method="POST">
                    <div class="settings-grid">
                        <div class="setting-item">
                            <label>Multiplier Type</label>
                            <select name="multiplier_type" id="multiplierType" onchange="toggleFixedInput()">
                                <option value="random" <?php echo $settings['multiplier_type'] == 'random' ? 'selected' : ''; ?>>Random (Affected by Risk Profile & House Edge)</option>
                                <option value="fixed" <?php echo $settings['multiplier_type'] == 'fixed' ? 'selected' : ''; ?>>Fixed</option>
                            </select>
                            <small>Random mode uses risk profile + house edge to determine crashes</small>
                        </div>
                        <div class="setting-item" id="fixedPointInput" style="<?php echo $settings['multiplier_type'] == 'fixed' ? 'display:block' : 'display:none'; ?>">
                            <label>Fixed Crash Point (x)</label>
                            <input type="number" name="fixed_crash_point" step="0.1" min="1.1" max="100" value="<?php echo $settings['fixed_crash_point']; ?>">
                        </div>
                        <div class="setting-item">
                            <label>House Edge (%)</label>
                            <input type="number" name="house_edge" id="houseEdge" step="0.1" min="0" max="20" value="<?php echo $settings['house_edge']; ?>" onchange="updateHouseEdgePreview()">
                            <small>Increases crash probability. Higher edge = more frequent crashes</small>
                            
                            <!-- Live House Edge Preview -->
                            <div class="house-edge-preview" id="houseEdgePreview">
                                <?php
                                $baseProb = $currentRiskProfile['baseProbability'] * 1000;
                                $effectiveProb = $baseProb * (1 + ($settings['house_edge'] / 100));
                                ?>
                                <div class="probability">
                                    <span>Base: <?php echo round($baseProb); ?>/1000</span>
                                    <span>Effective: <span style="color: #ff4444;"><?php echo round($effectiveProb); ?>/1000</span></span>
                                </div>
                                <div class="probability-bar">
                                    <div class="probability-fill" style="width: <?php echo min(100, ($effectiveProb / 20) * 100); ?>%"></div>
                                </div>
                            </div>
                        </div>
                        <div class="setting-item">
                            <label>Risk Profile</label>
                            <select name="risk_profile" id="riskProfileSelect" onchange="updateRiskPreview()">
                                <option value="low" <?php echo $settings['risk_profile'] == 'low' ? 'selected' : ''; ?>>Low (1.2x - 3x) - Safe, frequent small wins</option>
                                <option value="normal" <?php echo $settings['risk_profile'] == 'normal' ? 'selected' : ''; ?>>Normal (1.5x - 10x) - Balanced</option>
                                <option value="high" <?php echo $settings['risk_profile'] == 'high' ? 'selected' : ''; ?>>High (2x - 50x) - Risky, big potential wins</option>
                                <option value="extreme" <?php echo $settings['risk_profile'] == 'extreme' ? 'selected' : ''; ?>>Extreme (3x - 100x) - Very high risk/reward</option>
                            </select>
                            <div id="riskPreview" style="margin-top: 10px; padding: 10px; background: #2a2f3a; border-radius: 20px;">
                                <span style="color: #8e9aaf;">Current selection: </span>
                                <span id="riskRange" style="color: <?php echo $currentRiskProfile['color']; ?>; font-weight: 700;">
                                    <?php echo $currentRiskProfile['description']; ?>
                                </span>
                            </div>
                        </div>
                        <div class="setting-item">
                            <label>Minimum Deposit (KES)</label>
                            <input type="number" name="min_deposit" step="1" min="0" value="<?php echo $settings['min_deposit']; ?>" placeholder="0 for no minimum">
                        </div>
                        <div class="setting-item">
                            <label>Maximum Withdrawal (KES)</label>
                            <input type="number" name="max_withdrawal" step="100" min="100" value="<?php echo $settings['max_withdrawal']; ?>">
                        </div>
                        <div class="setting-item">
                            <label>Withdrawal Fee (KES)</label>
                            <input type="number" name="withdrawal_fee" step="10" min="0" value="<?php echo $settings['withdrawal_fee']; ?>">
                        </div>
                        <div class="setting-item">
                            <label>Game Status</label>
                            <div class="toggle-switch">
                                <input type="checkbox" name="game_paused" <?php echo $settings['game_paused'] ? 'checked' : ''; ?>>
                                <span><?php echo $settings['game_paused'] ? 'Paused' : 'Running'; ?></span>
                            </div>
                        </div>
                    </div>
                    <button type="submit" name="update_settings" class="save-btn">SAVE SETTINGS TO DATABASE</button>
                </form>
            </div>
        </div>

        <!-- Withdrawals Section -->
        <div class="toggle-section" id="withdrawals" data-toggle="withdrawals">
            <div class="toggle-header" onclick="toggleSection(this, 'withdrawals')">
                <h2>💸 WITHDRAWALS <span class="badge"><?php echo count($pending_withdrawals); ?> pending</span></h2>
                <div class="badge">Click to <?php echo isset($_COOKIE['toggle_withdrawals']) && $_COOKIE['toggle_withdrawals'] == 'open' ? 'close' : 'open'; ?></div>
            </div>
            <div class="toggle-content">
                <div class="table-container" style="margin-bottom: 20px;">
                    <div class="table-header">
                        <h3>⏳ PENDING WITHDRAWALS</h3>
                        <span class="badge"><?php echo count($pending_withdrawals); ?></span>
                    </div>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>User</th>
                                    <th>Phone</th>
                                    <th>Amount</th>
                                    <th>Requested</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($pending_withdrawals)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #8e9aaf;">No pending withdrawals</td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($pending_withdrawals as $wd): ?>
                                <tr>
                                    <td>#<?php echo $wd['id']; ?></td>
                                    <td><?php echo htmlspecialchars($wd['username']); ?></td>
                                    <td><?php echo htmlspecialchars($wd['phone']); ?></td>
                                    <td>KES <?php echo number_format($wd['amount'], 2); ?></td>
                                    <td><?php echo date('d M H:i', strtotime($wd['created_at'])); ?></td>
                                    <td>
                                        <button class="action-btn approve-btn" onclick="approveWithdrawal(<?php echo $wd['id']; ?>, <?php echo $wd['amount']; ?>)">APPROVE</button>
                                        <button class="action-btn reject-btn" onclick="rejectWithdrawal(<?php echo $wd['id']; ?>)">REJECT</button>
                                        <button class="action-btn view-btn" onclick="viewWithdrawal(<?php echo $wd['id']; ?>)">VIEW</button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="table-container">
                    <div class="table-header">
                        <h3>✅ PROCESSED WITHDRAWALS</h3>
                    </div>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>User</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Processed</th>
                                    <th>By</th>
                                    <th>Reference</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($processed_withdrawals as $wd): ?>
                                <tr>
                                    <td>#<?php echo $wd['id']; ?></td>
                                    <td><?php echo htmlspecialchars($wd['username']); ?></td>
                                    <td>KES <?php echo number_format($wd['amount'], 2); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $wd['status']; ?>">
                                            <?php echo ucfirst($wd['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo isset($wd['processed_at']) && $wd['processed_at'] ? date('d M H:i', strtotime($wd['processed_at'])) : '-'; ?></td>
                                    <td><?php echo $wd['admin_name'] ?? 'Admin'; ?></td>
                                    <td><?php echo $wd['reference'] ?? '-'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Transactions Section -->
        <div class="toggle-section" id="transactions" data-toggle="transactions">
            <div class="toggle-header" onclick="toggleSection(this, 'transactions')">
                <h2>📊 TRANSACTIONS</h2>
                <div class="badge">Click to <?php echo isset($_COOKIE['toggle_transactions']) && $_COOKIE['toggle_transactions'] == 'open' ? 'close' : 'open'; ?></div>
            </div>
            <div class="toggle-content">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Reference</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $trans): ?>
                            <tr>
                                <td>#<?php echo $trans['id']; ?></td>
                                <td><?php echo htmlspecialchars($trans['username']); ?></td>
                                <td>
                                    <span style="color: <?php 
                                        echo $trans['type'] == 'deposit' ? '#44ff44' : 
                                            ($trans['type'] == 'withdrawal' ? '#ff4444' : 
                                            ($trans['type'] == 'win' ? '#ffd700' : '#8e9aaf')); 
                                    ?>; font-weight: 600;">
                                        <?php echo strtoupper(str_replace('_', ' ', $trans['type'])); ?>
                                    </span>
                                </td>
                                <td>KES <?php echo number_format($trans['amount'], 2); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $trans['status']; ?>">
                                        <?php echo ucfirst($trans['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('d M H:i', strtotime($trans['created_at'])); ?></td>
                                <td><?php echo $trans['reference'] ? substr($trans['reference'], 0, 12) . '...' : '-'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Promo Codes Section -->
        <div class="toggle-section" id="promo" data-toggle="promo">
            <div class="toggle-header" onclick="toggleSection(this, 'promo')">
                <h2>🎁 PROMO CODES</h2>
                <div class="badge">Click to <?php echo isset($_COOKIE['toggle_promo']) && $_COOKIE['toggle_promo'] == 'open' ? 'close' : 'open'; ?></div>
            </div>
            <div class="toggle-content">
                <form method="POST" class="promo-form">
                    <input type="text" name="code" placeholder="Promo Code (e.g., WELCOME50)" required maxlength="20">
                    <input type="number" name="bonus_percentage" placeholder="Bonus %" min="1" max="1000" required>
                    <input type="number" name="min_deposit" placeholder="Min Deposit (KES)" value="0" min="0">
                    <input type="number" name="max_uses" placeholder="Max Uses" value="1" min="1">
                    <input type="date" name="expiry_date" placeholder="Expiry Date">
                    <button type="submit" name="create_promo">CREATE PROMO</button>
                </form>
                
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Bonus</th>
                                <th>Min Deposit</th>
                                <th>Uses</th>
                                <th>Expiry</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($promo_codes)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; color: #8e9aaf;">No promo codes created yet</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($promo_codes as $promo): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($promo['code']); ?></strong></td>
                                <td><?php echo $promo['bonus_percentage']; ?>%</td>
                                <td>KES <?php echo number_format($promo['min_deposit'], 2); ?></td>
                                <td><?php echo ($promo['times_used'] ?? 0); ?>/<?php echo ($promo['max_uses'] ?? 1) ?: '∞'; ?></td>
                                <td><?php echo isset($promo['expiry_date']) ? date('d M Y', strtotime($promo['expiry_date'])) : 'Never'; ?></td>
                                <td>
                                    <span class="status-badge <?php echo (isset($promo['is_active']) && $promo['is_active']) ? 'status-approved' : 'status-rejected'; ?>">
                                        <?php echo (isset($promo['is_active']) && $promo['is_active']) ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="?toggle_promo=<?php echo $promo['id']; ?>" class="action-btn edit-btn" onclick="return confirm('Toggle this promo code?')">
                                        <?php echo (isset($promo['is_active']) && $promo['is_active']) ? 'Disable' : 'Enable'; ?>
                                    </a>
                                    <a href="?delete_promo=<?php echo $promo['id']; ?>" class="action-btn reject-btn" onclick="return confirm('Delete this promo code? This cannot be undone.')">Delete</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Active Bets Section -->
        <div class="toggle-section" id="bets" data-toggle="bets">
            <div class="toggle-header" onclick="toggleSection(this, 'bets')">
                <h2>🎲 ACTIVE BETS</h2>
                <div class="badge">Click to <?php echo isset($_COOKIE['toggle_bets']) && $_COOKIE['toggle_bets'] == 'open' ? 'close' : 'open'; ?></div>
            </div>
            <div class="toggle-content">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Amount</th>
                                <th>Auto Cashout</th>
                                <th>Placed At</th>
                                <th>Current Multiplier</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($active_bets)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: #8e9aaf;">No active bets</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($active_bets as $bet): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($bet['username']); ?></td>
                                <td>KES <?php echo number_format($bet['bet_amount'], 2); ?></td>
                                <td><?php echo $bet['auto_cashout'] ? $bet['auto_cashout'] . 'x' : 'Manual'; ?></td>
                                <td><?php echo date('H:i:s', strtotime($bet['created_at'])); ?></td>
                                <td><span class="live-multiplier">1.00x</span></td>
                                <td>
                                    <button class="action-btn edit-btn" onclick="forceCashout(<?php echo $bet['id']; ?>)">Force Cashout</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Users Summary -->
        <div class="toggle-section" id="users" data-toggle="users">
            <div class="toggle-header" onclick="toggleSection(this, 'users')">
                <h2>👥 USERS SUMMARY</h2>
                <div class="badge">Click to <?php echo isset($_COOKIE['toggle_users']) && $_COOKIE['toggle_users'] == 'open' ? 'close' : 'open'; ?></div>
            </div>
            <div class="toggle-content">
                <?php
                $users = $conn->query("SELECT id, username, phone, account_type, balance, demo_balance, total_deposited, total_withdrawn, created_at FROM users ORDER BY id DESC LIMIT 20");
                $user_list = $users->fetch_all(MYSQLI_ASSOC);
                ?>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Phone</th>
                                <th>Type</th>
                                <th>Real Balance</th>
                                <th>Demo Balance</th>
                                <th>Total Deposited</th>
                                <th>Total Withdrawn</th>
                                <th>Joined</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($user_list as $u): ?>
                            <tr>
                                <td>#<?php echo $u['id']; ?></td>
                                <td><?php echo htmlspecialchars($u['username']); ?></td>
                                <td><?php echo htmlspecialchars($u['phone']); ?></td>
                                <td><?php echo strtoupper($u['account_type']); ?></td>
                                <td>KES <?php echo number_format($u['balance'], 2); ?></td>
                                <td>KES <?php echo number_format($u['demo_balance'] ?? 0, 2); ?></td>
                                <td>KES <?php echo number_format($u['total_deposited'] ?? 0, 2); ?></td>
                                <td>KES <?php echo number_format($u['total_withdrawn'] ?? 0, 2); ?></td>
                                <td><?php echo date('d M Y', strtotime($u['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Scroll to Top Button -->
    <div class="scroll-top" onclick="scrollToTop()">↑</div>

    <!-- Withdrawal Action Modal -->
    <div class="modal" id="withdrawalModal">
        <div class="modal-content">
            <h3 id="modalTitle">Process Withdrawal</h3>
            <input type="hidden" id="withdrawalId">
            <input type="hidden" id="withdrawalAction">
            
            <div id="approveForm">
                <p>Approve withdrawal #<span id="approveId"></span> for KES <span id="approveAmount"></span>?</p>
                <p class="note" style="color: #8e9aaf; font-size: 12px;">This will mark the withdrawal as approved. You can then send payment via M-Pesa.</p>
            </div>
            
            <div id="rejectForm" style="display: none;">
                <p>Reject withdrawal #<span id="rejectId"></span></p>
                <textarea id="rejectNotes" class="modal-input" placeholder="Reason for rejection (optional)" rows="3"></textarea>
            </div>
            
            <div id="sentForm" style="display: none;">
                <p>Mark withdrawal #<span id="sentId"></span> as sent</p>
                <input type="text" id="mpesaCode" class="modal-input" placeholder="M-Pesa Transaction Code" required>
            </div>
            
            <div class="modal-buttons">
                <button class="modal-btn confirm" onclick="submitWithdrawalAction()">CONFIRM</button>
                <button class="modal-btn cancel" onclick="closeModal()">CANCEL</button>
            </div>
        </div>
    </div>

    <script>
        // ============================================
        // NOTIFICATION AUTO-REFRESH
        // ============================================
        function checkNotifications() {
            fetch('check_notifications.php')
                .then(response => response.json())
                .then(data => {
                    const badge = document.getElementById('notificationBadge');
                    if (data.unread > 0) {
                        if (badge) {
                            badge.textContent = data.unread;
                        } else {
                            // Create badge if it doesn't exist
                            const bell = document.querySelector('.notification-bell');
                            const newBadge = document.createElement('span');
                            newBadge.className = 'notification-badge';
                            newBadge.id = 'notificationBadge';
                            newBadge.textContent = data.unread;
                            bell.appendChild(newBadge);
                        }
                    } else {
                        if (badge) {
                            badge.remove();
                        }
                    }
                });
        }

        // Check for new notifications every 30 seconds
        setInterval(checkNotifications, 30000);

        // Show toast for new notifications
        let lastNotificationCount = <?php echo $unread_notifications; ?>;
        setInterval(() => {
            fetch('check_notifications.php')
                .then(response => response.json())
                .then(data => {
                    if (data.unread > lastNotificationCount) {
                        showToast('🔔 New notification received');
                    }
                    lastNotificationCount = data.unread;
                });
        }, 10000);

        function showToast(message) {
            let toast = document.createElement('div');
            toast.style.cssText = `
                position: fixed;
                bottom: 20px;
                right: 20px;
                background: linear-gradient(135deg, #ffd700, #ffaa00);
                color: #000;
                padding: 12px 24px;
                border-radius: 40px;
                font-weight: 600;
                z-index: 10000;
                animation: slideIn 0.3s ease;
                box-shadow: 0 5px 20px rgba(255,215,0,0.3);
                cursor: pointer;
            `;
            toast.textContent = message;
            toast.onclick = () => window.location.href = 'notifications.php';
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 5000);
        }

        // ============================================
        // TOGGLE SECTIONS
        // ============================================
        function toggleSection(header, sectionId) {
            header.classList.toggle('active');
            const content = header.nextElementSibling;
            content.classList.toggle('active');
            
            // Save state to cookie
            const isOpen = content.classList.contains('active');
            document.cookie = 'toggle_' + sectionId + '=' + (isOpen ? 'open' : 'closed') + '; path=/';
        }

        // Initialize toggle sections from cookies
        document.addEventListener('DOMContentLoaded', function() {
            const sections = document.querySelectorAll('.toggle-section');
            sections.forEach(section => {
                const toggleId = section.getAttribute('data-toggle');
                const cookie = document.cookie.split('; ').find(row => row.startsWith('toggle_' + toggleId + '='));
                
                if (cookie) {
                    const value = cookie.split('=')[1];
                    const header = section.querySelector('.toggle-header');
                    const content = section.querySelector('.toggle-content');
                    const badge = header.querySelector('.badge:last-child');
                    
                    if (value === 'open') {
                        header.classList.add('active');
                        content.classList.add('active');
                        if (badge) badge.textContent = 'Click to close';
                    } else {
                        header.classList.remove('active');
                        content.classList.remove('active');
                        if (badge) badge.textContent = 'Click to open';
                    }
                }
            });
        });

        // ============================================
        // RISK PROFILE & HOUSE EDGE FUNCTIONS
        // ============================================
        function updateHouseEdgePreview() {
            const houseEdge = document.getElementById('houseEdge').value;
            const riskProfile = document.getElementById('riskProfileSelect').value;
            
            // Base probabilities for each risk profile
            const baseProbs = {
                'low': 2,      // 2 per 1000
                'normal': 3,    // 3 per 1000
                'high': 5,      // 5 per 1000
                'extreme': 8     // 8 per 1000
            };
            
            const baseProb = baseProbs[riskProfile];
            const effectiveProb = baseProb * (1 + (houseEdge / 100));
            
            const preview = document.getElementById('houseEdgePreview');
            preview.innerHTML = `
                <div class="probability">
                    <span>Base: ${baseProb}/1000</span>
                    <span>Effective: <span style="color: #ff4444;">${Math.round(effectiveProb)}/1000</span></span>
                </div>
                <div class="probability-bar">
                    <div class="probability-fill" style="width: ${Math.min(100, (effectiveProb / 20) * 100)}%"></div>
                </div>
            `;
        }

        function updateRiskPreview() {
            const select = document.getElementById('riskProfileSelect');
            const riskRange = document.getElementById('riskRange');
            const riskPreview = document.getElementById('riskPreview');
            
            const profiles = {
                'low': { text: 'Low (1.2x - 3x)', color: '#44ff44' },
                'normal': { text: 'Normal (1.5x - 10x)', color: '#ffd700' },
                'high': { text: 'High (2x - 50x)', color: '#ffaa00' },
                'extreme': { text: 'Extreme (3x - 100x)', color: '#ff4444' }
            };
            
            const selected = select.value;
            riskRange.textContent = profiles[selected].text;
            riskRange.style.color = profiles[selected].color;
            riskPreview.style.borderColor = profiles[selected].color;
            
            // Also update house edge preview
            updateHouseEdgePreview();
        }

        function selectRiskProfile(profile) {
            document.getElementById('riskProfileSelect').value = profile;
            updateRiskPreview();
            updateHouseEdgePreview();
            
            // Scroll to settings
            document.getElementById('settings').scrollIntoView({ behavior: 'smooth' });
            
            // Show notification
            const profiles = {
                'low': 'Low Risk (1.2x - 3x)',
                'normal': 'Normal Risk (1.5x - 10x)',
                'high': 'High Risk (2x - 50x)',
                'extreme': 'Extreme Risk (3x - 100x)'
            };
            alert(`✅ Selected ${profiles[profile]}\n\nClick "SAVE SETTINGS TO DATABASE" to apply.`);
        }

        // ============================================
        // GAME PREVIEW WITH HOUSE EDGE
        // ============================================
        let canvas = document.getElementById('adminCanvas');
        let ctx = canvas.getContext('2d');
        let multiplier = 1.00;
        let gameState = 'waiting';
        let roundTimer = 10;
        let animationFrame;
        let timerInterval;
        let flyInterval;
        let planeX = 60;
        let planeY = 350;
        let targetX = 540;
        let targetY = 80;
        
        const settings = {
            multiplierType: '<?php echo $settings['multiplier_type']; ?>',
            fixedCrashPoint: <?php echo $settings['fixed_crash_point']; ?>,
            houseEdge: <?php echo $settings['house_edge']; ?>,
            gamePaused: <?php echo $settings['game_paused'] ? 'true' : 'false'; ?>,
            riskProfile: '<?php echo $settings['risk_profile']; ?>'
        };
        
        const forcedMultiplier = <?php echo $forcedMultiplier; ?>;
        
        function getRandomCrashPoint() {
            // This matches the logic in game.php
            let min = 1.5, max = 10.0; // Default normal
            
            switch(settings.riskProfile) {
                case 'low':
                    min = 1.2; max = 3.0;
                    break;
                case 'normal':
                    min = 1.5; max = 10.0;
                    break;
                case 'high':
                    min = 2.0; max = 50.0;
                    break;
                case 'extreme':
                    min = 3.0; max = 100.0;
                    break;
            }
            
            // Apply house edge (makes crashes slightly more likely by reducing the crash point)
            let base = min + Math.random() * (max - min);
            let adjusted = base * (1 - (settings.houseEdge / 200)); // House edge reduces crash point
            
            return Math.max(min * 0.8, adjusted);
        }
        
        function getCrashProbability() {
            // Base probabilities per risk profile
            const baseProbs = {
                'low': 0.002,
                'normal': 0.003,
                'high': 0.005,
                'extreme': 0.008
            };
            
            let prob = baseProbs[settings.riskProfile] || 0.003;
            
            // Apply house edge (increases probability)
            prob *= (1 + (settings.houseEdge / 100));
            
            return prob;
        }
        
        function shouldCrash() {
            if (settings.gamePaused) return false;
            
            if (forcedMultiplier > 0) {
                return multiplier >= forcedMultiplier;
            }
            
            if (settings.multiplierType === 'fixed') {
                return multiplier >= settings.fixedCrashPoint;
            } else {
                // Random mode with risk profile and house edge
                // Method 1: Fixed crash point with random variation
                let crashPoint = getRandomCrashPoint();
                return multiplier >= crashPoint;
                
                // Alternative Method 2: Probability-based (uncomment to use instead)
                // return Math.random() < getCrashProbability();
            }
        }

        function startWaiting() {
            gameState = 'waiting';
            roundTimer = 10;
            multiplier = 1.00;
            
            let countdownCircle = document.getElementById('countdownCircle');
            let countdownNumber = document.getElementById('countdownNumber');
            countdownCircle.style.display = 'flex';
            countdownNumber.textContent = roundTimer;
            
            if (timerInterval) clearInterval(timerInterval);
            timerInterval = setInterval(() => {
                roundTimer--;
                countdownNumber.textContent = roundTimer;
                
                if (roundTimer <= 0) {
                    clearInterval(timerInterval);
                    countdownCircle.style.display = 'none';
                    startFlying();
                }
            }, 1000);
        }

        function startFlying() {
            gameState = 'flying';
            multiplier = 1.00;
            planeX = 60;
            planeY = 350;
            
            if (flyInterval) clearInterval(flyInterval);
            flyInterval = setInterval(() => {
                if (gameState !== 'flying') {
                    clearInterval(flyInterval);
                    return;
                }
                
                multiplier += 0.025;
                document.getElementById('previewMultiplier').textContent = multiplier.toFixed(2) + 'x';
                
                let progress = Math.min((multiplier - 1) / 9, 1);
                planeX = 60 + (targetX - 60) * progress;
                planeY = 350 - (350 - targetY) * progress;
                
                if (shouldCrash()) {
                    crash();
                }
            }, 80);
        }

        function crash() {
            gameState = 'crashed';
            setTimeout(() => {
                startWaiting();
            }, 2000);
        }

        function draw() {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            
            let gradient = ctx.createLinearGradient(0, 0, 0, canvas.height);
            gradient.addColorStop(0, '#1e3a5f');
            gradient.addColorStop(0.5, '#0f2a3f');
            gradient.addColorStop(1, '#0a1a2a');
            ctx.fillStyle = gradient;
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            
            ctx.fillStyle = 'rgba(255,255,255,0.3)';
            for (let i = 0; i < 30; i++) {
                let x = (i * 27) % canvas.width;
                let y = (i * 19) % canvas.height;
                ctx.beginPath();
                ctx.arc(x, y, 1 + Math.random(), 0, Math.PI * 2);
                ctx.fill();
            }
            
            ctx.strokeStyle = 'rgba(255,215,0,0.2)';
            ctx.lineWidth = 2;
            ctx.setLineDash([10, 10]);
            ctx.beginPath();
            ctx.moveTo(60, 350);
            ctx.lineTo(540, 80);
            ctx.stroke();
            ctx.setLineDash([]);
            
            if (gameState === 'flying') {
                ctx.shadowColor = '#ffd700';
                ctx.shadowBlur = 30;
                
                ctx.fillStyle = '#ffffff';
                ctx.beginPath();
                ctx.moveTo(planeX, planeY - 15);
                ctx.lineTo(planeX + 45, planeY - 8);
                ctx.lineTo(planeX + 45, planeY + 8);
                ctx.lineTo(planeX, planeY + 15);
                ctx.lineTo(planeX - 10, planeY);
                ctx.closePath();
                ctx.fill();
                
                ctx.fillStyle = '#cccccc';
                ctx.beginPath();
                ctx.moveTo(planeX + 15, planeY - 15);
                ctx.lineTo(planeX + 30, planeY - 35);
                ctx.lineTo(planeX + 40, planeY - 28);
                ctx.closePath();
                ctx.fill();
                
                ctx.beginPath();
                ctx.moveTo(planeX + 15, planeY + 15);
                ctx.lineTo(planeX + 30, planeY + 35);
                ctx.lineTo(planeX + 40, planeY + 28);
                ctx.closePath();
                ctx.fill();
                
                ctx.fillStyle = '#aaaaaa';
                ctx.beginPath();
                ctx.moveTo(planeX - 10, planeY - 10);
                ctx.lineTo(planeX - 25, planeY - 20);
                ctx.lineTo(planeX - 18, planeY - 10);
                ctx.closePath();
                ctx.fill();
                
                ctx.beginPath();
                ctx.moveTo(planeX - 10, planeY + 10);
                ctx.lineTo(planeX - 25, planeY + 20);
                ctx.lineTo(planeX - 18, planeY + 10);
                ctx.closePath();
                ctx.fill();
                
                ctx.fillStyle = '#00aaff';
                ctx.beginPath();
                ctx.arc(planeX + 25, planeY, 5, 0, Math.PI * 2);
                ctx.fill();
                
                ctx.shadowColor = '#ffaa00';
                ctx.shadowBlur = 20;
                ctx.fillStyle = '#ff9900';
                ctx.beginPath();
                ctx.moveTo(planeX + 45, planeY - 4);
                ctx.lineTo(planeX + 60, planeY);
                ctx.lineTo(planeX + 45, planeY + 4);
                ctx.closePath();
                ctx.fill();
                
                ctx.shadowBlur = 0;
            }
            
            if (gameState === 'crashed') {
                ctx.shadowColor = '#ff4400';
                ctx.shadowBlur = 40;
                
                ctx.font = 'bold 70px "Poppins", Arial, sans-serif';
                ctx.fillStyle = '#ff6600';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('💥', planeX, planeY - 15);
                
                ctx.font = 'bold 50px "Poppins", Arial, sans-serif';
                ctx.fillStyle = '#ffaa00';
                ctx.fillText('💥', planeX - 25, planeY - 40);
                ctx.fillText('💥', planeX + 25, planeY + 25);
                
                ctx.font = 'bold 40px "Poppins", Arial, sans-serif';
                ctx.fillStyle = '#ff4444';
                ctx.fillText('🔥', planeX - 35, planeY - 25);
                ctx.fillText('🔥', planeX + 35, planeY + 15);
                
                ctx.shadowBlur = 0;
            }
            
            animationFrame = requestAnimationFrame(draw);
        }

        startWaiting();
        draw();

        // ============================================
        // WITHDRAWAL FUNCTIONS
        // ============================================
        function approveWithdrawal(id, amount) {
            document.getElementById('modalTitle').textContent = 'Approve Withdrawal';
            document.getElementById('approveForm').style.display = 'block';
            document.getElementById('rejectForm').style.display = 'none';
            document.getElementById('sentForm').style.display = 'none';
            document.getElementById('approveId').textContent = id;
            document.getElementById('approveAmount').textContent = amount.toFixed(2);
            document.getElementById('withdrawalId').value = id;
            document.getElementById('withdrawalAction').value = 'approve';
            document.getElementById('withdrawalModal').classList.add('show');
        }

        function rejectWithdrawal(id) {
            document.getElementById('modalTitle').textContent = 'Reject Withdrawal';
            document.getElementById('approveForm').style.display = 'none';
            document.getElementById('rejectForm').style.display = 'block';
            document.getElementById('sentForm').style.display = 'none';
            document.getElementById('rejectId').textContent = id;
            document.getElementById('withdrawalId').value = id;
            document.getElementById('withdrawalAction').value = 'reject';
            document.getElementById('withdrawalModal').classList.add('show');
        }

        function viewWithdrawal(id) {
            document.getElementById('modalTitle').textContent = 'Mark as Sent';
            document.getElementById('approveForm').style.display = 'none';
            document.getElementById('rejectForm').style.display = 'none';
            document.getElementById('sentForm').style.display = 'block';
            document.getElementById('sentId').textContent = id;
            document.getElementById('withdrawalId').value = id;
            document.getElementById('withdrawalAction').value = 'sent';
            document.getElementById('withdrawalModal').classList.add('show');
        }

        function closeModal() {
            document.getElementById('withdrawalModal').classList.remove('show');
        }

        function submitWithdrawalAction() {
            let id = document.getElementById('withdrawalId').value;
            let action = document.getElementById('withdrawalAction').value;
            let url = '?';
            
            if (action === 'approve') {
                url += 'approve_withdrawal=' + id;
            } else if (action === 'reject') {
                let notes = document.getElementById('rejectNotes').value;
                url += 'reject_withdrawal=' + id + '&notes=' + encodeURIComponent(notes);
            } else if (action === 'sent') {
                let code = document.getElementById('mpesaCode').value;
                if (!code) {
                    alert('Please enter M-Pesa transaction code');
                    return;
                }
                url += 'mark_sent=' + id + '&code=' + encodeURIComponent(code);
            }
            
            window.location.href = url;
        }

        function forceCashout(betId) {
            if (confirm('Force cashout this bet?')) {
                alert('Force cashout feature would be implemented here for bet #' + betId);
            }
        }

        // ============================================
        // UTILITY FUNCTIONS
        // ============================================
        function scrollToSection(sectionId) {
            const element = document.getElementById(sectionId);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth' });
            }
        }

        function scrollToTop() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function toggleFixedInput() {
            let type = document.getElementById('multiplierType').value;
            let fixedInput = document.getElementById('fixedPointInput');
            fixedInput.style.display = type === 'fixed' ? 'block' : 'none';
        }

        // Auto-hide success/error messages
        setTimeout(() => {
            document.querySelectorAll('.success-message, .error-message').forEach(msg => {
                msg.style.transition = 'opacity 0.5s';
                msg.style.opacity = '0';
                setTimeout(() => msg.remove(), 500);
            });
        }, 5000);

        // Cleanup
        window.addEventListener('beforeunload', function() {
            if (animationFrame) cancelAnimationFrame(animationFrame);
            if (timerInterval) clearInterval(timerInterval);
            if (flyInterval) clearInterval(flyInterval);
        });
    </script>
</body>
</html>