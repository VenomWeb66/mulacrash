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
$amount = floatval($input['amount'] ?? 0);
$promo_code = $input['promo_code'] ?? '';
$phone = $input['phone'] ?? $user['phone'];

// Get minimum deposit from settings
$settings_result = $conn->query("SELECT min_deposit FROM settings WHERE id = 1");
$settings = $settings_result->fetch_assoc();
$min_deposit = $settings['min_deposit'] ?? 149;

if ($amount < $min_deposit) {
    echo json_encode(['success' => false, 'message' => 'Minimum deposit is KES ' . $min_deposit]);
    exit();
}

// Validate phone number
$phone = preg_replace('/[^0-9]/', '', $phone);
if (substr($phone, 0, 1) == '0') {
    $phone = '254' . substr($phone, 1);
} elseif (substr($phone, 0, 4) != '2547' || strlen($phone) != 12) {
    echo json_encode(['success' => false, 'message' => 'Invalid phone number format']);
    exit();
}

// Check promo code
$bonus = 0;
$promo_id = null;
$promo_details = null;

if (!empty($promo_code)) {
    $stmt = $conn->prepare("SELECT * FROM promo_codes WHERE code = ? AND is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE()) AND (max_uses > times_used OR max_uses = 0)");
    $stmt->bind_param("s", $promo_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $promo = $result->fetch_assoc();
    
    if ($promo && $amount >= $promo['min_deposit']) {
        $bonus = ($amount * $promo['bonus_percentage']) / 100;
        $promo_id = $promo['id'];
        $promo_details = $promo;
    }
}

// Generate unique reference
$reference = 'DEP_' . time() . '_' . $user['id'] . '_' . uniqid();

// Check which columns exist in transactions table
$transactions_columns = [];
$col_result = $conn->query("SHOW COLUMNS FROM transactions");
if ($col_result) {
    while ($col = $col_result->fetch_assoc()) {
        $transactions_columns[] = $col['Field'];
    }
}

// Build dynamic insert query
$insert_fields = ['user_id', 'type', 'amount', 'status', 'reference', 'created_at'];
$insert_values = [$user['id'], 'deposit', $amount, 'pending', $reference, date('Y-m-d H:i:s')];
$insert_types = "isdsis";

if ($promo_id !== null && in_array('promo_code_id', $transactions_columns)) {
    $insert_fields[] = 'promo_code_id';
    $insert_values[] = $promo_id;
    $insert_types .= "i";
}

if (in_array('payment_method', $transactions_columns)) {
    $insert_fields[] = 'payment_method';
    $insert_values[] = 'mpesa';
    $insert_types .= "s";
}

if (in_array('phone', $transactions_columns)) {
    $insert_fields[] = 'phone';
    $insert_values[] = $phone;
    $insert_types .= "s";
}

$placeholders = implode(', ', array_fill(0, count($insert_fields), '?'));
$fields_str = implode(', ', $insert_fields);
$sql = "INSERT INTO transactions ($fields_str) VALUES ($placeholders)";

$stmt = $conn->prepare($sql);
$stmt->bind_param($insert_types, ...$insert_values);
$stmt->execute();
$transaction_id = $conn->insert_id;

// Initiate STK Push via Pesaflux
$stk_response = initiateSTKPush($phone, $amount, $reference, $user['id']);

if ($stk_response['success']) {
    // Update transaction with M-Pesa request ID
    $mpesa_request_id = $stk_response['CheckoutRequestID'] ?? $stk_response['request_id'] ?? $stk_response['MerchantRequestID'] ?? '';
    
    if (!empty($mpesa_request_id) && in_array('mpesa_code', $transactions_columns)) {
        $stmt = $conn->prepare("UPDATE transactions SET mpesa_code = ? WHERE id = ?");
        $stmt->bind_param("si", $mpesa_request_id, $transaction_id);
        $stmt->execute();
    }
    
    $_SESSION['last_transaction'] = [
        'id' => $transaction_id,
        'reference' => $reference,
        'amount' => $amount,
        'phone' => $phone
    ];
    
    $response = [
        'success' => true,
        'message' => 'STK Push sent to your phone. Please enter your M-Pesa PIN to complete the payment.',
        'transaction_id' => $transaction_id,
        'reference' => $reference
    ];
    
    if ($bonus > 0) {
        $response['bonus'] = $bonus;
    }
    
    echo json_encode($response);
} else {
    // Update transaction as failed
    if (in_array('status', $transactions_columns)) {
        $stmt = $conn->prepare("UPDATE transactions SET status = 'failed' WHERE id = ?");
        $stmt->bind_param("i", $transaction_id);
        $stmt->execute();
    }
    
    echo json_encode([
        'success' => false,
        'message' => $stk_response['message'] ?? 'Failed to initiate payment'
    ]);
}

function initiateSTKPush($phone, $amount, $reference, $user_id) {
    $url = "https://api.pesaflux.co.ke/v1/initiatestk";
    
    $callback_url = SITE_URL . '/api/mpesa_callback.php?reference=' . urlencode($reference) . '&user_id=' . $user_id;
    
    $data = [
        'api_key' => "PSFXrNnuYpSM",
        'email' => "davidgoliath6@gmail.com",
        'amount' => $amount,
        'msisdn' => $phone,
        'reference' => substr($reference, 0, 12),
        'description' => 'MulaCrush Deposit',
        'callback_url' => $callback_url
    ];
    
    error_log("Pesaflux STK Push Request: " . json_encode($data));
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    error_log("Pesaflux STK Push Response (HTTP $http_code): " . $response);
    
    if ($curl_error) {
        return ['success' => false, 'message' => 'Network error: ' . $curl_error];
    }
    
    if ($http_code == 200 || $http_code == 201) {
        $result = json_decode($response, true);
        
        if (isset($result['success']) && $result['success']) {
            return [
                'success' => true,
                'CheckoutRequestID' => $result['CheckoutRequestID'] ?? $result['request_id'] ?? '',
                'response' => $result
            ];
        } elseif (isset($result['ResultCode']) && ($result['ResultCode'] == '0' || $result['ResultCode'] == 0)) {
            return [
                'success' => true,
                'CheckoutRequestID' => $result['CheckoutRequestID'] ?? '',
                'response' => $result
            ];
        } elseif (isset($result['status']) && $result['status'] == 'success') {
            return [
                'success' => true,
                'CheckoutRequestID' => $result['request_id'] ?? '',
                'response' => $result
            ];
        } else {
            return [
                'success' => false,
                'message' => $result['errorMessage'] ?? $result['message'] ?? $result['error'] ?? 'Payment gateway error'
            ];
        }
    } else {
        return ['success' => false, 'message' => 'Payment gateway error (HTTP ' . $http_code . ')'];
    }
}
?>