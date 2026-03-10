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
$demo_amount = floatval($input['demo_amount'] ?? 0);
$admin_fee = floatval($input['admin_fee'] ?? 0);
$real_amount = floatval($input['real_amount'] ?? 0);

// Validate
if ($demo_amount <= 0 || $admin_fee < 0 || $real_amount < 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid amounts']);
    exit();
}

// Start transaction
$conn->begin_transaction();

try {
    // Get current balances
    $stmt = $conn->prepare("SELECT balance, demo_balance FROM users WHERE id = ? FOR UPDATE");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $current = $result->fetch_assoc();
    
    // Verify demo balance matches (or is close enough)
    if (abs($current['demo_balance'] - $demo_amount) > 0.01) {
        // Demo balance changed since check - use current value
        $demo_amount = $current['demo_balance'];
        $admin_fee = $demo_amount * 0.1;
        $real_amount = $demo_amount - $admin_fee;
    }
    
    // Log the conversion
    $log_stmt = $conn->prepare("INSERT INTO transaction_log (user_id, action, demo_before, demo_after, real_before, real_after, amount) VALUES (?, 'demo_to_real', ?, 0, ?, ?, ?)");
    $log_stmt->bind_param("idddd", $user['id'], $current['demo_balance'], $current['balance'], $real_amount, $demo_amount);
    $log_stmt->execute();
    
    // Record admin fee
    if ($admin_fee > 0) {
        $fee_ref = 'CONV_' . time() . '_' . $user['id'];
        $fee_stmt = $conn->prepare("INSERT INTO admin_fees (user_id, amount, type, reference) VALUES (?, ?, 'conversion_fee', ?)");
        $fee_stmt->bind_param("ids", $user['id'], $admin_fee, $fee_ref);
        $fee_stmt->execute();
        
        // Add to admin account (assuming admin ID is 1)
        $admin_stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE id = 1");
        $admin_stmt->bind_param("d", $admin_fee);
        $admin_stmt->execute();
    }
    
    // Update user balances
    $update_stmt = $conn->prepare("UPDATE users SET demo_balance = 0, balance = balance + ? WHERE id = ?");
    $update_stmt->bind_param("di", $real_amount, $user['id']);
    $update_stmt->execute();
    
    // Create transaction record
    $trans_ref = 'CONV_' . time() . '_' . $user['id'];
    $trans_stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, status, reference) VALUES (?, 'conversion', ?, 'completed', ?)");
    $trans_stmt->bind_param("ids", $user['id'], $real_amount, $trans_ref);
    $trans_stmt->execute();
    
    $conn->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'Demo balance converted to real successfully',
        'real_amount' => $real_amount,
        'admin_fee' => $admin_fee
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => 'Conversion failed: ' . $e->getMessage()]);
}
?>