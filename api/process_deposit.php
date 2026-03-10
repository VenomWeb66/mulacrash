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

// Validate phone number format
$phone = preg_replace('/[^0-9]/', '', $phone);
if (substr($phone, 0, 1) == '0') {
    $phone = '254' . substr($phone, 1);
} elseif (substr($phone, 0, 4) == '2547' && strlen($phone) == 12) {
    // Valid format, keep as is
} elseif (substr($phone, 0, 3) == '254' && strlen($phone) >= 10) {
    // Already in 254 format
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid phone number format. Use 07XXXXXXXX or 2547XXXXXXXX']);
    exit();
}

// Check promo code if provided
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

// Build dynamic insert query based on existing columns
$insert_fields = ['user_id', 'type', 'amount', 'status', 'reference', 'created_at'];
$insert_values = [$user['id'], 'deposit', $amount, 'pending', $reference, date('Y-m-d H:i:s')];
$insert_types = "isdsis"; // i=integer, s=string, d=double, s=string, s=string, s=string

// Add promo_code_id if it exists and we have a promo
if ($promo_id !== null && in_array('promo_code_id', $transactions_columns)) {
    $insert_fields[] = 'promo_code_id';
    $insert_values[] = $promo_id;
    $insert_types .= "i";
}

// Add optional columns if they exist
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

// Build the SQL query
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
    // Update transaction with M-Pesa request ID if mpesa_code column exists
    $mpesa_request_id = $stk_response['CheckoutRequestID'] ?? $stk_response['request_id'] ?? $stk_response['MerchantRequestID'] ?? '';
    
    if (!empty($mpesa_request_id) && in_array('mpesa_code', $transactions_columns)) {
        $stmt = $conn->prepare("UPDATE transactions SET mpesa_code = ? WHERE id = ?");
        $stmt->bind_param("si", $mpesa_request_id, $transaction_id);
        $stmt->execute();
    }
    
    // Store transaction ID in session for verification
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
        $response['message'] .= ' You\'ll get a bonus of KES ' . number_format($bonus, 2) . '!';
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

/**
 * Initiate STK Push via Pesaflux API
 * 
 * @param string $phone Phone number in 254 format
 * @param float $amount Amount to deposit
 * @param string $reference Transaction reference
 * @param int $user_id User ID
 * @return array Response with success status and message
 */
function initiateSTKPush($phone, $amount, $reference, $user_id) {
    // Use the correct endpoint
    $url = "https://api.pesaflux.co.ke/v1/initiatestk";
    
    // Prepare callback URL with transaction reference
    $callback_url = SITE_URL . '/api/mpesa_callback.php?reference=' . urlencode($reference) . '&user_id=' . $user_id;
    
    // IMPORTANT: The API expects 'msisdn' parameter, not 'phone'
    $data = [
        'api_key' => PESAPORTAL_API_KEY, // Use constant from config.php
        'email' => PESAPORTAL_EMAIL,      // Use constant from config.php
        'amount' => (int)$amount,          // API expects integer amount
        'msisdn' => $phone,                // Changed from 'phone' to 'msisdn' as required by API
        'reference' => substr($reference, 0, 12), // M-Pesa reference (max 12 chars)
        'description' => 'MulaCrush Deposit',
        'callback_url' => $callback_url
    ];
    
    // Log the request for debugging
    error_log("Pesaflux STK Push Request to $url: " . json_encode($data));
    
    // Initialize cURL
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Set to true in production
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    // Log the response
    error_log("Pesaflux STK Push Response (HTTP $http_code): " . $response);
    
    if ($curl_error) {
        error_log("CURL Error: " . $curl_error);
        return [
            'success' => false,
            'message' => 'Network error: ' . $curl_error
        ];
    }
    
    if ($http_code == 200 || $http_code == 201) {
        $result = json_decode($response, true);
        
        // Check various success indicators based on Pesaflux response format
        if (isset($result['success']) && $result['success']) {
            return [
                'success' => true,
                'CheckoutRequestID' => $result['CheckoutRequestID'] ?? $result['request_id'] ?? $result['MerchantRequestID'] ?? '',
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
        return [
            'success' => false,
            'message' => 'Payment gateway error (HTTP ' . $http_code . ')'
        ];
    }
}
?>