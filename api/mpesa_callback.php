<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

// Enable error logging
error_log("========== PESAFLUX CALLBACK RECEIVED ==========");
$raw_input = file_get_contents('php://input');
error_log("Raw callback data: " . $raw_input);

// Parse the callback data - Pesaflux sends JSON
$callback_data = json_decode($raw_input, true);

if (!$callback_data) {
    error_log("Failed to parse JSON callback data");
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit();
}

error_log("Parsed callback data: " . print_r($callback_data, true));

$db = Database::getInstance();
$conn = $db->getConnection();

// PESAFLUX RESPONSE FORMAT - Based on the repository structure
// They typically send response like: {"success":true, "transaction_id":"xxx", "reference":"xxx", "amount":xxx, "phone":"xxx", "status":"completed"}

$success = $callback_data['success'] ?? false;
$transaction_id = $callback_data['transaction_id'] ?? $callback_data['TransactionID'] ?? $callback_data['mpesa_code'] ?? '';
$reference = $callback_data['reference'] ?? $callback_data['Reference'] ?? $_GET['reference'] ?? '';
$amount = $callback_data['amount'] ?? $callback_data['Amount'] ?? 0;
$phone = $callback_data['phone'] ?? $callback_data['PhoneNumber'] ?? $callback_data['msisdn'] ?? '';
$status = $callback_data['status'] ?? $callback_data['Status'] ?? ($success ? 'completed' : 'failed');
$result_desc = $callback_data['message'] ?? $callback_data['Message'] ?? $callback_data['ResultDesc'] ?? '';

error_log("Extracted - Success: " . ($success ? 'true' : 'false'));
error_log("Extracted - Transaction ID: " . $transaction_id);
error_log("Extracted - Reference: " . $reference);
error_log("Extracted - Amount: " . $amount);
error_log("Extracted - Status: " . $status);

// If reference not in body, check URL
if (empty($reference) && isset($_GET['reference'])) {
    $reference = $_GET['reference'];
    error_log("Using reference from URL: " . $reference);
}

if (empty($reference)) {
    error_log("ERROR: Missing reference");
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing reference']);
    exit();
}

// Check if pending_deposits table exists, create if not
$conn->query("CREATE TABLE IF NOT EXISTS pending_deposits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT NOT NULL,
    user_id INT NOT NULL,
    reference VARCHAR(100) UNIQUE NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    phone VARCHAR(15) NOT NULL,
    promo_id INT NULL,
    bonus DECIMAL(10,2) DEFAULT 0,
    status ENUM('pending', 'completed', 'failed') DEFAULT 'pending',
    mpesa_code VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX (reference),
    INDEX (status)
)");

// First, check if we have this pending deposit
$stmt = $conn->prepare("SELECT * FROM pending_deposits WHERE reference = ?");
$stmt->bind_param("s", $reference);
$stmt->execute();
$result = $stmt->get_result();
$pending = $result->fetch_assoc();

if (!$pending) {
    error_log("Pending deposit not found for reference: " . $reference);
    
    // Check if it's in transactions table already
    $stmt = $conn->prepare("SELECT * FROM transactions WHERE reference = ?");
    $stmt->bind_param("s", $reference);
    $stmt->execute();
    $result = $stmt->get_result();
    $transaction = $result->fetch_assoc();
    
    if ($transaction) {
        error_log("Transaction found in transactions table with status: " . $transaction['status']);
        if ($transaction['status'] == 'completed') {
            echo json_encode(['success' => true, 'message' => 'Already processed']);
            exit();
        }
    } else {
        error_log("No transaction found for reference: " . $reference);
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Transaction not found']);
        exit();
    }
} else {
    $user_id = $pending['user_id'];
    error_log("Found pending deposit for user: " . $user_id);
}

// Determine if payment was successful
$is_success = $success || ($status == 'completed' || $status == 'success' || $status == 'COMPLETED');

if ($is_success) {
    // Payment successful - AUTOMATIC CONFIRMATION
    error_log("✅ Payment SUCCESSFUL for reference: $reference");
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Get the correct amount (use callback amount if available, otherwise use pending amount)
        $final_amount = $amount > 0 ? $amount : $pending['amount'];
        $bonus = $pending['bonus'] ?? 0;
        $total_amount = $final_amount + $bonus;
        
        error_log("Adding to balance: Amount=$final_amount, Bonus=$bonus, Total=$total_amount");
        
        // Update pending deposit status
        if ($pending) {
            $stmt = $conn->prepare("UPDATE pending_deposits SET status = 'completed', mpesa_code = ? WHERE reference = ?");
            $stmt->bind_param("ss", $transaction_id, $reference);
            $stmt->execute();
            $user_id = $pending['user_id'];
        }
        
        // Update transaction status
        $stmt = $conn->prepare("UPDATE transactions SET status = 'completed', mpesa_code = ? WHERE reference = ?");
        $stmt->bind_param("ss", $transaction_id, $reference);
        $stmt->execute();
        
        // Add money to user's real balance
        $stmt = $conn->prepare("UPDATE users SET balance = balance + ?, total_deposited = total_deposited + ? WHERE id = ?");
        $stmt->bind_param("ddi", $total_amount, $final_amount, $user_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Failed to update user balance: " . $conn->error);
        }
        
        error_log("✅ User balance updated. Added KES " . $total_amount . " to user " . $user_id);
        
        // If there's a bonus, record it as a separate transaction
        if ($bonus > 0 && $pending && $pending['promo_id']) {
            $bonus_ref = 'BONUS_' . time() . '_' . $user_id;
            $stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, status, reference, promo_code_id) VALUES (?, 'promo_bonus', ?, 'completed', ?, ?)");
            $stmt->bind_param("idsi", $user_id, $bonus, $bonus_ref, $pending['promo_id']);
            $stmt->execute();
            
            // Update promo code usage
            $stmt = $conn->prepare("UPDATE promo_codes SET times_used = times_used + 1 WHERE id = ?");
            $stmt->bind_param("i", $pending['promo_id']);
            $stmt->execute();
        }
        
        // Create notification for user
        $table_check = $conn->query("SHOW TABLES LIKE 'notifications'");
        if ($table_check && $table_check->num_rows > 0) {
            $title = "Deposit Successful";
            $message = "KES " . number_format($final_amount, 2) . " has been added to your account.";
            if ($bonus > 0) {
                $message .= " You received a bonus of KES " . number_format($bonus, 2) . "!";
            }
            $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message, created_at) VALUES (?, 'deposit', ?, ?, NOW())");
            $stmt->bind_param("iss", $user_id, $title, $message);
            $stmt->execute();
        }
        
        // Remove from pending_deposits after successful processing
        if ($pending) {
            $stmt = $conn->prepare("DELETE FROM pending_deposits WHERE reference = ?");
            $stmt->bind_param("s", $reference);
            $stmt->execute();
        }
        
        $conn->commit();
        
        error_log("✅ Transaction committed successfully");
        
        // Return success response to Pesaflux
        echo json_encode([
            'success' => true,
            'message' => 'Payment processed successfully',
            'status' => 'completed'
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        error_log("❌ Database error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    
} else {
    // Payment failed
    error_log("❌ Payment FAILED for reference: $reference. Reason: $result_desc");
    
    // Update pending deposit status
    if ($pending) {
        $stmt = $conn->prepare("UPDATE pending_deposits SET status = 'failed' WHERE reference = ?");
        $stmt->bind_param("s", $reference);
        $stmt->execute();
    }
    
    // Update transaction status
    $stmt = $conn->prepare("UPDATE transactions SET status = 'failed', mpesa_code = ? WHERE reference = ?");
    $stmt->bind_param("ss", $transaction_id, $reference);
    $stmt->execute();
    
    echo json_encode([
        'success' => false,
        'message' => 'Payment failed',
        'result_desc' => $result_desc
    ]);
}

error_log("========== PESAFLUX CALLBACK END ==========");
?>