<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!Auth::isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

$input = json_decode(file_get_contents('php://input'), true);
$demo_balance = floatval($input['demo_balance'] ?? 0);

// Verify demo balance is at least 5000
if ($demo_balance < 5000) {
    echo json_encode(['success' => false, 'message' => 'Demo balance must be at least 5000']);
    exit();
}

// Get admin user (assuming admin ID is 1)
$admin_id = 1;

// Check if admin exists
$admin_check = $conn->query("SELECT id FROM users WHERE id = 1 AND is_admin = 1");
if ($admin_check->num_rows == 0) {
    // Create admin if not exists
    $admin_password = password_hash('admin123', PASSWORD_DEFAULT);
    $conn->query("INSERT INTO users (id, username, phone, password, is_admin, account_type, balance, demo_balance, created_at) 
                  VALUES (1, 'admin', '254700000000', '$admin_password', 1, 'real', 0, 0, NOW()) 
                  ON DUPLICATE KEY UPDATE id=1");
}

// Calculate amounts
$real_amount = 4500; // Amount to add to real balance
$admin_fee = 500;    // Amount to send to admin

// Start transaction
$conn->begin_transaction();

try {
    // Get current user balance
    $stmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ?");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $current = $result->fetch_assoc();
    
    if (!$current) {
        throw new Exception("User not found");
    }
    
    echo json_encode(['debug' => $current]);
    
    // Update user balances
    $new_real_balance = $current['balance'] + $real_amount;
    $stmt = $conn->prepare("UPDATE users SET 
        balance = ?, 
        demo_balance = 0,
        account_type = 'real' 
        WHERE id = ?");
    $stmt->bind_param("di", $new_real_balance, $user['id']);
    $stmt->execute();
    
    // Add admin fee to admin account
    $stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
    $stmt->bind_param("di", $admin_fee, $admin_id);
    $stmt->execute();
    
    // Create transaction record for user
    $user_ref = 'UPGRADE_' . time() . '_' . $user['id'];
    $stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, status, reference, created_at) 
        VALUES (?, 'bonus', ?, 'completed', ?, NOW())");
    $stmt->bind_param("ids", $user['id'], $real_amount, $user_ref);
    $stmt->execute();
    
    // Create transaction record for admin fee
    $admin_ref = 'ADMIN_FEE_' . time() . '_' . $user['id'];
    $stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, status, reference, created_at) 
        VALUES (?, 'bonus', ?, 'completed', ?, NOW())");
    $stmt->bind_param("ids", $admin_id, $admin_fee, $admin_ref);
    $stmt->execute();
    
    // Create notification for user
    $table_check = $conn->query("SHOW TABLES LIKE 'notifications'");
    if ($table_check->num_rows > 0) {
        $title = "Account Upgraded to REAL!";
        $message = "Congratulations! Your demo account has been upgraded to REAL. KES 4,500 added to your real balance.";
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message, created_at) VALUES (?, 'bonus', ?, ?, NOW())");
        $stmt->bind_param("iss", $user['id'], $title, $message);
        $stmt->execute();
    }
    
    $conn->commit();
    
    // Get updated user data
    $stmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ?");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $updated = $result->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'message' => 'Account upgraded successfully',
        'new_real_balance' => $updated['balance'],
        'demo_balance' => $updated['demo_balance'],
        'real_amount_added' => $real_amount,
        'admin_fee' => $admin_fee
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Upgrade failed: ' . $e->getMessage()]);
}
?>