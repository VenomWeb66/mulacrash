<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';
// Include notification triggers
require_once 'admin/notification_triggers.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!Auth::isLoggedIn()) {
    header("Location: login.php");
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

// Get settings
$min_deposit = 149;
$max_withdrawal = 50000;
$withdrawal_fee = 0;

$result = $conn->query("SELECT min_deposit, max_withdrawal, withdrawal_fee FROM settings WHERE id = 1");
if ($result && $result->num_rows > 0) {
    $settings = $result->fetch_assoc();
    $min_deposit = $settings['min_deposit'] ?? 149;
    $max_withdrawal = $settings['max_withdrawal'] ?? 50000;
    $withdrawal_fee = $settings['withdrawal_fee'] ?? 0;
}

// API Configuration
$api_key = "PSFXrNnuYpSM";
$api_email = "davidgoliath6@gmail.com";
$deposit_api_url = "https://api.pesaflux.co.ke/v1/initiatestk";

// Check for pending deposit from session
$pendingDeposit = isset($_SESSION['pending_deposit']) ? $_SESSION['pending_deposit'] : null;
$pendingDepositTime = isset($_SESSION['pending_deposit_time']) ? $_SESSION['pending_deposit_time'] : 0;
$currentTime = time();
$depositExpired = ($pendingDeposit && ($currentTime - $pendingDepositTime) > 60);

// Clear expired pending deposit
if ($pendingDeposit && $depositExpired) {
    unset($_SESSION['pending_deposit']);
    unset($_SESSION['pending_deposit_time']);
    $pendingDeposit = null;
}

// Handle withdrawal request
if (isset($_POST['action']) && $_POST['action'] == 'withdraw') {
    header('Content-Type: application/json');
    
    $amount = floatval($_POST['amount'] ?? 0);
    $phone = trim($_POST['phone'] ?? $user['phone']);
    
    if ($amount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Please enter a valid amount']);
        exit;
    }
    
    if ($amount > $max_withdrawal) {
        echo json_encode(['success' => false, 'message' => 'Maximum withdrawal is KES ' . number_format($max_withdrawal, 2)]);
        exit;
    }
    
    if ($amount > $user['balance']) {
        echo json_encode(['success' => false, 'message' => 'Insufficient balance. You have KES ' . number_format($user['balance'], 2)]);
        exit;
    }
    
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (substr($phone, 0, 1) == '0') {
        $phone = '254' . substr($phone, 1);
    }
    
    if (strlen($phone) < 10) {
        echo json_encode(['success' => false, 'message' => 'Invalid phone number']);
        exit;
    }
    
    $reference = 'WDR_' . time() . '_' . $user['id'];
    
    $conn->begin_transaction();
    
    try {
        $stmt = $conn->prepare("UPDATE users SET balance = balance - ? WHERE id = ?");
        $stmt->bind_param("di", $amount, $user['id']);
        $stmt->execute();
        
        $stmt = $conn->prepare("INSERT INTO withdrawals (user_id, amount, phone, status, reference) VALUES (?, ?, ?, 'pending', ?)");
        $stmt->bind_param("idss", $user['id'], $amount, $phone, $reference);
        $stmt->execute();
        $withdrawal_id = $conn->insert_id;
        
        $stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, status, reference) VALUES (?, 'withdrawal', ?, 'pending', ?)");
        $stmt->bind_param("ids", $user['id'], $amount, $reference);
        $stmt->execute();
        
        $conn->commit();
        
        // Send notification for new withdrawal request
        NotificationTriggers::withdrawalRequest($user['id'], $user['username'], $amount, $phone);
        
        echo json_encode(['success' => true, 'message' => '✅ Withdrawal request submitted successfully!']);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

// Handle deposit request with Pesaflux API
if (isset($_POST['action']) && $_POST['action'] == 'deposit') {
    header('Content-Type: application/json');
    
    $amount = floatval($_POST['amount'] ?? 0);
    $phone = $_POST['phone'] ?? $user['phone'];
    $promo_code = $_POST['promo_code'] ?? '';
    
    // Validate phone - format to 254XXXXXXXXX
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (substr($phone, 0, 1) == '0') {
        $phone = '254' . substr($phone, 1);
    }
    
    if ($amount < $min_deposit) {
        echo json_encode(['success' => false, 'message' => 'Minimum deposit is KES ' . $min_deposit]);
        exit;
    }
    
    if (strlen($phone) != 12 || substr($phone, 0, 3) != '254') {
        echo json_encode(['success' => false, 'message' => 'Invalid phone number format. Use 07XXXXXXXX or 2547XXXXXXXX']);
        exit;
    }
    
    // Generate unique reference
    $reference = 'DEP_' . time() . '_' . $user['id'] . '_' . uniqid();
    
    // Prepare API request data
    $postData = [
        'api_key' => $api_key,
        'email' => $api_email,
        'amount' => $amount,
        'msisdn' => $phone,
        'reference' => $reference,
        'description' => 'MulaCrush Deposit'
    ];
    
    // Initialize cURL
    $ch = curl_init($deposit_api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Accept: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $apiResponse = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    error_log("Pesaflux API Response: " . $apiResponse);
    
    if ($curlError) {
        echo json_encode(['success' => false, 'message' => 'API Connection Error: ' . $curlError]);
        exit;
    }
    
    $responseData = json_decode($apiResponse, true);
    
    if ($httpCode == 200) {
        $stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, status, reference, created_at) VALUES (?, 'deposit', ?, 'pending', ?, NOW())");
        $stmt->bind_param("ids", $user['id'], $amount, $reference);
        $stmt->execute();
        $transaction_id = $conn->insert_id;
        
        $_SESSION['pending_deposit'] = [
            'id' => $transaction_id,
            'reference' => $reference,
            'amount' => $amount,
            'phone' => $phone
        ];
        $_SESSION['pending_deposit_time'] = time();
        
        echo json_encode([
            'success' => true,
            'message' => 'STK Push sent successfully! Please check your phone and enter PIN.',
            'pending_deposit' => [
                'amount' => $amount,
                'reference' => $reference
            ]
        ]);
    } else {
        $errorMsg = isset($responseData['errorMessage']) ? $responseData['errorMessage'] : 'Unknown API error';
        echo json_encode(['success' => false, 'message' => 'Payment failed: ' . $errorMsg]);
    }
    exit;
}

// Handle check deposit status (for polling)
if (isset($_GET['check_status']) && isset($_GET['reference'])) {
    header('Content-Type: application/json');
    
    $reference = $_GET['reference'];
    
    $stmt = $conn->prepare("SELECT status FROM transactions WHERE reference = ? AND user_id = ?");
    $stmt->bind_param("si", $reference, $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        if ($row['status'] == 'completed') {
            // Get transaction details for notification
            $stmt = $conn->prepare("SELECT * FROM transactions WHERE reference = ? AND user_id = ?");
            $stmt->bind_param("si", $reference, $user['id']);
            $stmt->execute();
            $trans_result = $stmt->get_result();
            $transaction = $trans_result->fetch_assoc();
            
            if ($transaction) {
                // Check if this was referred deposit for bonus qualification
                if ($user['referred_by']) {
                    $stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
                    $stmt->bind_param("i", $user['referred_by']);
                    $stmt->execute();
                    $ref_result = $stmt->get_result();
                    $referrer = $ref_result->fetch_assoc();
                    
                    if ($referrer && $transaction['amount'] >= 149) {
                        // Send notification for referral qualification
                        NotificationTriggers::referralQualified(
                            $user['referred_by'], 
                            $user['id'], 
                            $user['username'], 
                            $transaction['amount']
                        );
                    }
                }
                
                // Send notification for completed deposit
                $promo_code_used = ''; // You can fetch promo code if used
                NotificationTriggers::newDeposit(
                    $user['id'], 
                    $user['username'], 
                    $transaction['amount'], 
                    'completed', 
                    $promo_code_used
                );
            }
            
            echo json_encode(['status' => 'completed']);
        } elseif ($row['status'] == 'failed') {
            echo json_encode(['status' => 'failed', 'message' => 'Payment failed']);
        } else {
            echo json_encode(['status' => 'pending']);
        }
    } else {
        echo json_encode(['status' => 'timeout']);
    }
    exit;
}

// Get user data
$balance = $user['balance'];

// Get pending withdrawals
$pending = [];
$stmt = $conn->prepare("SELECT * FROM withdrawals WHERE user_id = ? AND status = 'pending' ORDER BY created_at DESC");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $pending[] = $row;
}

// Get transactions
$transactions = [];
$stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $transactions[] = $row;
}

// Calculate totals
$total_deposited = 0;
$total_withdrawn = 0;
foreach ($transactions as $t) {
    if ($t['type'] == 'deposit' && $t['status'] == 'completed') {
        $total_deposited += $t['amount'];
    }
    if ($t['type'] == 'withdrawal' && $t['status'] == 'completed') {
        $total_withdrawn += $t['amount'];
    }
}

// Get user's toggle preference from cookie
$toggle_preference = isset($_COOKIE['transaction_toggle']) ? $_COOKIE['transaction_toggle'] : 'all';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Wallet - MulaCrush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: #0a0c0f;
            color: white;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 15px;
            padding-bottom: 80px;
        }

        .container {
            max-width: 400px;
            width: 100%;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .header h1 {
            color: #ffd700;
            font-size: 24px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn {
            color: #8e9aaf;
            text-decoration: none;
            padding: 8px 16px;
            background: #1a1e24;
            border-radius: 30px;
            font-size: 13px;
            transition: all 0.3s;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .back-btn:hover {
            background: #ffd700;
            color: #000;
            transform: translateY(-2px);
        }

        .balance-card {
            background: linear-gradient(135deg, #1a1e24, #252b38);
            border-radius: 30px;
            padding: 30px;
            margin-bottom: 20px;
            text-align: center;
            border: 2px solid rgba(255,215,0,0.3);
            box-shadow: 0 10px 30px rgba(255,215,0,0.1);
            position: relative;
            overflow: hidden;
        }

        .balance-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, rgba(255,215,0,0.1) 0%, transparent 70%);
            border-radius: 50%;
            animation: shine 3s infinite;
        }

        @keyframes shine {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .balance-label {
            color: #8e9aaf;
            font-size: 14px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .balance-amount {
            font-size: 48px;
            font-weight: 700;
            color: #ffd700;
            text-shadow: 0 0 20px rgba(255,215,0,0.3);
        }

        .actions {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }

        .btn {
            flex: 1;
            padding: 16px;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-deposit {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            color: #000;
            box-shadow: 0 5px 15px rgba(255,215,0,0.3);
        }

        .btn-deposit:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(255,215,0,0.5);
        }

        .btn-withdraw {
            background: linear-gradient(135deg, #2a2f3a, #1a1e24);
            color: white;
            border: 1px solid rgba(255,215,0,0.3);
        }

        .btn-withdraw:hover {
            background: #ff4444;
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(255,68,68,0.3);
            border-color: #ff4444;
        }

        .pending-deposit {
            background: linear-gradient(135deg, #1a3a3a, #2a4a4a);
            border: 2px solid #ffaa00;
            border-radius: 30px;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: pulse 2s infinite;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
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
            width: 50px;
            height: 50px;
            background: #ffaa00;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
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

        .info-box {
            background: rgba(255, 170, 0, 0.1);
            border: 2px solid #ffaa00;
            border-radius: 20px;
            padding: 15px;
            margin-bottom: 20px;
            font-size: 13px;
            color: #ffaa00;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255,170,0,0.3); }
            50% { box-shadow: 0 0 10px 0 rgba(255,170,0,0.5); }
            100% { box-shadow: 0 0 0 0 rgba(255,170,0,0.3); }
        }

        .info-box strong {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            color: #ffaa00;
        }

        .info-box ul {
            margin-left: 20px;
            color: #8e9aaf;
        }

        .info-box li {
            margin-bottom: 5px;
        }

        .pending-box {
            background: linear-gradient(135deg, #1a1e24, #2a1a1a);
            border-left: 4px solid #ffaa00;
            border-radius: 20px;
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,170,0,0.3);
        }

        .pending-box h3 {
            color: #ffaa00;
            margin-bottom: 15px;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .pending-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            margin-bottom: 8px;
            background: rgba(255,170,0,0.1);
            border-radius: 15px;
            border: 1px solid rgba(255,170,0,0.2);
            transition: transform 0.2s;
        }

        .pending-item:hover {
            transform: translateX(5px);
            background: rgba(255,170,0,0.15);
        }

        .pending-amount {
            color: #ffaa00;
            font-weight: 700;
            font-size: 16px;
        }

        .pending-date {
            color: #8e9aaf;
            font-size: 11px;
        }

        .stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: #1a1e24;
            border-radius: 20px;
            padding: 15px;
            text-align: center;
            border: 1px solid rgba(255,215,0,0.1);
            transition: transform 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: #ffd700;
        }

        .stat-label {
            color: #8e9aaf;
            font-size: 11px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .stat-value {
            color: #ffd700;
            font-size: 20px;
            font-weight: 700;
        }

        .transactions {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .transaction-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .transaction-header h3 {
            color: #ffd700;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .toggle-container {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .toggle-label {
            font-size: 11px;
            color: #8e9aaf;
        }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 22px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #2a2f3a;
            transition: .3s;
            border-radius: 22px;
            border: 1px solid #3a404b;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 2px;
            bottom: 1px;
            background-color: #8e9aaf;
            transition: .3s;
            border-radius: 50%;
        }

        input:checked + .toggle-slider {
            background-color: #ffd700;
            border-color: #ffd700;
        }

        input:checked + .toggle-slider:before {
            transform: translateX(22px);
            background-color: #000;
        }

        .no-transactions {
            text-align: center;
            color: #8e9aaf;
            padding: 30px;
            font-style: italic;
        }

        .transaction-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid #2a2f3a;
            transition: all 0.3s;
        }

        .transaction-item:hover {
            background: rgba(255,215,0,0.05);
            padding-left: 10px;
            padding-right: 10px;
            border-radius: 15px;
        }

        .transaction-item:last-child {
            border-bottom: none;
        }

        .trans-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .trans-type {
            font-weight: 600;
            color: white;
            text-transform: capitalize;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .trans-date {
            font-size: 10px;
            color: #8e9aaf;
        }

        .trans-amount {
            font-weight: 700;
            font-size: 18px;
        }

        .trans-amount.positive {
            color: #44ff44;
            text-shadow: 0 0 10px rgba(68,255,68,0.3);
        }

        .trans-amount.negative {
            color: #ff4444;
            text-shadow: 0 0 10px rgba(255,68,68,0.3);
        }

        .trans-status {
            font-size: 10px;
            padding: 4px 12px;
            border-radius: 20px;
            display: inline-block;
            margin-top: 5px;
            font-weight: 600;
        }

        .status-completed {
            background: rgba(68,255,68,0.1);
            color: #44ff44;
            border: 1px solid #44ff44;
        }

        .status-pending {
            background: rgba(255,170,0,0.1);
            color: #ffaa00;
            border: 1px solid #ffaa00;
        }

        .status-failed {
            background: rgba(255,68,68,0.1);
            color: #ff4444;
            border: 1px solid #ff4444;
        }

        .tip-box {
            background: rgba(255,215,0,0.1);
            border-left: 4px solid #ffd700;
            border-radius: 20px;
            padding: 15px;
            color: #8e9aaf;
            font-size: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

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
            z-index: 1000;
            padding: 20px;
            backdrop-filter: blur(5px);
        }

        .modal.show {
            display: flex;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background: #1a1e24;
            border-radius: 40px;
            padding: 30px;
            width: 100%;
            max-width: 350px;
            border: 2px solid #ffd700;
            box-shadow: 0 0 30px rgba(255,215,0,0.3);
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from {
                transform: translateY(50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-content h2 {
            color: #ffd700;
            text-align: center;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .modal-content input {
            width: 100%;
            padding: 14px;
            margin-bottom: 15px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            font-size: 16px;
            transition: all 0.3s;
        }

        .modal-content input:focus {
            outline: none;
            border-color: #ffd700;
            box-shadow: 0 0 15px rgba(255,215,0,0.3);
        }

        .modal-content small {
            display: block;
            color: #8e9aaf;
            font-size: 11px;
            margin-bottom: 15px;
            text-align: center;
        }

        .modal-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .modal-btn {
            flex: 1;
            padding: 14px;
            border: none;
            border-radius: 30px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .modal-btn.confirm {
            background: linear-gradient(135deg, #ffd700, #ffaa00);
            color: #000;
            box-shadow: 0 5px 15px rgba(255,215,0,0.3);
        }

        .modal-btn.confirm:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(255,215,0,0.5);
        }

        .modal-btn.cancel {
            background: #2a2f3a;
            color: white;
            border: 1px solid #3a404b;
        }

        .modal-btn.cancel:hover {
            background: #ff4444;
            border-color: #ff4444;
        }

        .modal-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #1a1e24;
            display: flex;
            justify-content: space-around;
            padding: 10px 0 15px;
            border-top: 2px solid #ffd700;
            max-width: 400px;
            margin: 0 auto;
            border-radius: 40px 40px 0 0;
            backdrop-filter: blur(10px);
            box-shadow: 0 -5px 20px rgba(255,215,0,0.2);
        }

        .nav-item {
            color: #8e9aaf;
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            font-size: 11px;
            transition: all 0.3s;
            padding: 5px 15px;
            border-radius: 30px;
        }

        .nav-item.active {
            color: #ffd700;
            background: rgba(255,215,0,0.1);
        }

        .nav-icon {
            font-size: 22px;
        }

        .footer {
            text-align: center;
            color: #4a4a5a;
            font-size: 10px;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><span>👛</span> WALLET</h1>
            <a href="menu.php" class="back-btn">← MENU</a>
        </div>

        <div class="balance-card">
            <div class="balance-label">
                <span>💰</span> YOUR BALANCE <span>💰</span>
            </div>
            <div class="balance-amount">KES <?php echo number_format($balance, 2); ?></div>
        </div>

        <div class="actions">
            <button class="btn btn-deposit" onclick="showModal('deposit')">
                <span>💰</span> DEPOSIT
            </button>
            <button class="btn btn-withdraw" onclick="showModal('withdraw')">
                <span>💸</span> WITHDRAW
            </button>
        </div>

        <div class="pending-deposit <?php echo ($pendingDeposit && !$depositExpired) ? '' : 'hidden'; ?>" id="pendingDeposit">
            <div class="pending-deposit-icon" id="pendingDepositIcon">⏳</div>
            <div class="pending-deposit-content">
                <div class="pending-deposit-title" id="pendingDepositTitle">Processing Deposit</div>
                <div class="pending-deposit-amount" id="pendingDepositAmount">KES <?php echo $pendingDeposit ? number_format($pendingDeposit['amount'], 2) : '0'; ?></div>
                <div class="pending-deposit-timer" id="pendingDepositTimer">Waiting for confirmation...</div>
            </div>
        </div>

        <div class="info-box">
            <strong>📋 WITHDRAWAL RULES</strong>
            <ul>
                <li>💎 Maximum per transaction: KES <?php echo number_format($max_withdrawal, 2); ?></li>
                <?php if ($withdrawal_fee > 0): ?>
                <li>⚙️ Admin fee: KES <?php echo number_format($withdrawal_fee, 2); ?></li>
                <?php endif; ?>
                <li>⏳ Funds deducted immediately, held for admin approval</li>
                <li>🕐 Processing time: up to 24 hours</li>
                <li>✅ You'll be notified when approved</li>
            </ul>
        </div>

        <?php if (!empty($pending)): ?>
        <div class="pending-box">
            <h3><span>⏳</span> PENDING WITHDRAWALS</h3>
            <?php foreach ($pending as $p): ?>
            <div class="pending-item">
                <div>
                    <span class="pending-amount">KES <?php echo number_format($p['amount'], 2); ?></span>
                </div>
                <div>
                    <span class="pending-date"><?php echo date('d M H:i', strtotime($p['created_at'])); ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="stats">
            <div class="stat-card">
                <div class="stat-label"><span>📥</span> TOTAL DEPOSITED</div>
                <div class="stat-value">KES <?php echo number_format($total_deposited, 2); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label"><span>📤</span> TOTAL WITHDRAWN</div>
                <div class="stat-value">KES <?php echo number_format($total_withdrawn, 2); ?></div>
            </div>
        </div>

        <div class="transactions">
            <div class="transaction-header">
                <h3><span>📋</span> RECENT TRANSACTIONS</h3>
                <div class="toggle-container">
                    <span class="toggle-label" id="toggleLabel"><?php echo $toggle_preference == 'hide_all' ? 'Show All' : 'Hide All'; ?></span>
                    <label class="toggle-switch">
                        <input type="checkbox" id="transactionToggle" <?php echo $toggle_preference == 'hide_all' ? 'checked' : ''; ?> onchange="toggleTransactions()">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
            </div>
            
            <div id="transactionList">
                <?php if (empty($transactions)): ?>
                    <div class="no-transactions">
                        <span>📭</span> No transactions yet
                    </div>
                <?php else: ?>
                    <?php foreach ($transactions as $t): ?>
                        <div class="transaction-item <?php echo $t['type']; ?>" data-type="<?php echo $t['type']; ?>">
                            <div class="trans-info">
                                <span class="trans-type">
                                    <?php 
                                    if ($t['type'] == 'deposit') echo '💰 Deposit';
                                    elseif ($t['type'] == 'withdrawal') echo '💸 Withdrawal';
                                    elseif ($t['type'] == 'win') echo '🎲 Win';
                                    elseif ($t['type'] == 'bonus') echo '🎁 Bonus';
                                    elseif ($t['type'] == 'referral_bonus') echo '👥 Referral';
                                    else echo ucfirst($t['type']);
                                    ?>
                                </span>
                                <span class="trans-date"><?php echo date('d M Y H:i', strtotime($t['created_at'])); ?></span>
                                <span class="trans-status status-<?php echo $t['status']; ?>">
                                    <?php 
                                    if ($t['status'] == 'completed') echo '✅ Completed';
                                    elseif ($t['status'] == 'pending') echo '⏳ Pending';
                                    elseif ($t['status'] == 'failed') echo '❌ Failed';
                                    else echo ucfirst($t['status']);
                                    ?>
                                </span>
                            </div>
                            <div class="trans-amount <?php echo in_array($t['type'], ['deposit', 'win', 'bonus', 'referral_bonus']) ? 'positive' : 'negative'; ?>">
                                <?php echo in_array($t['type'], ['deposit', 'win', 'bonus', 'referral_bonus']) ? '+' : '-'; ?> KES <?php echo number_format($t['amount'], 2); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="tip-box">
            <span>💡</span>
            <span><strong>Pro Tip:</strong> Deposits are instant via M-Pesa. Withdrawals are processed by admin within 24 hours. You'll receive a notification when your withdrawal is approved.</span>
        </div>

        <div class="footer">
            mulacrush.co.ke © <?php echo date('Y'); ?>
        </div>
    </div>

    <!-- Deposit Modal -->
    <div class="modal" id="depositModal">
        <div class="modal-content">
            <h2><span>💰</span> DEPOSIT VIA M-PESA</h2>
            <div class="quick-amounts" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 15px;">
                <button class="quick-amount" style="background: #2a2f3a; border: 1px solid #3a404b; color: white; padding: 10px; border-radius: 30px; cursor: pointer;" onclick="setDepositAmount(100)">100</button>
                <button class="quick-amount" style="background: #2a2f3a; border: 1px solid #3a404b; color: white; padding: 10px; border-radius: 30px; cursor: pointer;" onclick="setDepositAmount(500)">500</button>
                <button class="quick-amount" style="background: #2a2f3a; border: 1px solid #3a404b; color: white; padding: 10px; border-radius: 30px; cursor: pointer;" onclick="setDepositAmount(1000)">1000</button>
                <button class="quick-amount" style="background: #2a2f3a; border: 1px solid #3a404b; color: white; padding: 10px; border-radius: 30px; cursor: pointer;" onclick="setDepositAmount(2000)">2000</button>
                <button class="quick-amount" style="background: #2a2f3a; border: 1px solid #3a404b; color: white; padding: 10px; border-radius: 30px; cursor: pointer;" onclick="setDepositAmount(5000)">5000</button>
                <button class="quick-amount" style="background: #2a2f3a; border: 1px solid #3a404b; color: white; padding: 10px; border-radius: 30px; cursor: pointer;" onclick="setDepositAmount(10000)">10000</button>
            </div>
            
            <form id="depositForm">
                <input type="hidden" name="action" value="deposit">
                
                <div class="form-group">
                    <input type="number" name="amount" id="depositAmount" placeholder="Amount (min <?php echo $min_deposit; ?>)" min="<?php echo $min_deposit; ?>" step="1" required>
                    <small style="display: block; color: #8e9aaf; margin-top: 5px;">Minimum deposit: KES <?php echo $min_deposit; ?></small>
                </div>
                
                <div class="form-group">
                    <input type="tel" name="phone" id="depositPhone" value="<?php echo htmlspecialchars($user['phone']); ?>" placeholder="M-Pesa Number" required>
                </div>
                
                <div class="form-group">
                    <input type="text" name="promo_code" id="promoCode" placeholder="Promo Code (Optional)">
                </div>
                
                <div class="modal-buttons">
                    <button type="button" class="modal-btn confirm" id="depositSubmitBtn" onclick="processDeposit()">
                        <span>💳</span> SEND STK PUSH
                    </button>
                    <button type="button" class="modal-btn cancel" onclick="hideModal('deposit')">
                        <span>✖️</span> CANCEL
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Withdraw Modal -->
    <div class="modal" id="withdrawModal">
        <div class="modal-content">
            <h2><span>💸</span> WITHDRAW FUNDS</h2>
            <input type="number" id="withdrawAmount" placeholder="Amount" min="1" max="<?php echo min($balance, $max_withdrawal); ?>" step="1">
            <input type="text" id="withdrawPhone" placeholder="M-Pesa Number" value="<?php echo htmlspecialchars($user['phone']); ?>">
            <small>Max: KES <?php echo number_format(min($balance, $max_withdrawal), 2); ?></small>
            <?php if ($withdrawal_fee > 0): ?>
            <small>Fee: KES <?php echo number_format($withdrawal_fee, 2); ?></small>
            <?php endif; ?>
            <div class="modal-buttons">
                <button class="modal-btn confirm" onclick="processWithdraw()">
                    <span>💸</span> WITHDRAW
                </button>
                <button class="modal-btn cancel" onclick="hideModal('withdraw')">
                    <span>✖️</span> CANCEL
                </button>
            </div>
        </div>
    </div>

    <nav class="bottom-nav">
        <a href="index.php" class="nav-item">
            <span class="nav-icon">🎮</span>
            <span>Game</span>
        </a>
        <a href="bets.php" class="nav-item">
            <span class="nav-icon">📊</span>
            <span>Bets</span>
        </a>
        <a href="wallet.php" class="nav-item active">
            <span class="nav-icon">👛</span>
            <span>Wallet</span>
        </a>
        <a href="menu.php" class="nav-item">
            <span class="nav-icon">☰</span>
            <span>Menu</span>
        </a>
    </nav>

    <script>
        // Pending deposit variables
        let pendingDeposit = <?php echo ($pendingDeposit && !$depositExpired) ? 'true' : 'false'; ?>;
        let pendingDepositAmount = <?php echo $pendingDeposit ? $pendingDeposit['amount'] : 0; ?>;
        let pendingDepositReference = '<?php echo $pendingDeposit ? $pendingDeposit['reference'] : ''; ?>';
        let pendingDepositTime = <?php echo $pendingDepositTime ?: 0; ?>;
        let currentTime = <?php echo $currentTime; ?>;
        let depositPollInterval = null;
        let depositTimerInterval = null;
        let depositTimeout = null;

        const pendingDepositEl = document.getElementById('pendingDeposit');
        const pendingDepositIcon = document.getElementById('pendingDepositIcon');
        const pendingDepositTitle = document.getElementById('pendingDepositTitle');
        const pendingDepositAmountSpan = document.getElementById('pendingDepositAmount');
        const pendingDepositTimerSpan = document.getElementById('pendingDepositTimer');

        if (pendingDeposit) {
            startDepositTimer();
            startDepositPolling(pendingDepositReference);
        }

        function startDepositTimer() {
            if (!pendingDeposit) return;
            
            let timeLeft = 60 - (currentTime - pendingDepositTime);
            if (timeLeft < 0) timeLeft = 0;
            
            function updateTimer() {
                if (timeLeft <= 0) {
                    if (depositTimerInterval) {
                        clearInterval(depositTimerInterval);
                        depositTimerInterval = null;
                    }
                } else {
                    pendingDepositTimerSpan.textContent = `Auto-cancels in ${timeLeft}s`;
                    timeLeft--;
                }
            }
            
            updateTimer();
            depositTimerInterval = setInterval(updateTimer, 1000);
        }

        function startDepositPolling(reference) {
            if (!reference) return;
            
            if (depositPollInterval) {
                clearInterval(depositPollInterval);
            }
            
            depositPollInterval = setInterval(() => {
                fetch('wallet.php?check_status=1&reference=' + encodeURIComponent(reference))
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'completed') {
                            stopDepositPolling();
                            if (depositTimerInterval) {
                                clearInterval(depositTimerInterval);
                                depositTimerInterval = null;
                            }
                            
                            pendingDepositEl.classList.remove('hidden', 'fade-out');
                            pendingDepositEl.classList.add('success');
                            pendingDepositIcon.textContent = '✅';
                            pendingDepositIcon.style.animation = 'none';
                            pendingDepositTitle.textContent = 'DEPOSIT SUCCESSFUL';
                            pendingDepositTitle.style.color = '#44ff44';
                            pendingDepositTimerSpan.textContent = 'Added to your balance';
                            
                            setTimeout(() => {
                                location.reload();
                            }, 2000);
                            
                        } else if (data.status === 'failed') {
                            stopDepositPolling();
                            if (depositTimerInterval) {
                                clearInterval(depositTimerInterval);
                                depositTimerInterval = null;
                            }
                            
                            pendingDepositEl.classList.remove('hidden', 'fade-out');
                            pendingDepositEl.classList.add('error');
                            pendingDepositIcon.textContent = '❌';
                            pendingDepositIcon.style.animation = 'none';
                            pendingDepositTitle.textContent = 'DEPOSIT FAILED';
                            pendingDepositTitle.style.color = '#ff4444';
                            pendingDepositTimerSpan.textContent = data.message || 'Payment failed';
                            
                            setTimeout(() => {
                                pendingDepositEl.classList.add('fade-out');
                                setTimeout(() => {
                                    pendingDepositEl.classList.add('hidden');
                                    pendingDepositEl.classList.remove('error', 'fade-out');
                                    pendingDeposit = false;
                                }, 300);
                            }, 3000);
                            
                        } else if (data.status === 'timeout') {
                            stopDepositPolling();
                            if (depositTimerInterval) {
                                clearInterval(depositTimerInterval);
                                depositTimerInterval = null;
                            }
                            
                            pendingDeposit = false;
                            pendingDepositEl.classList.add('fade-out');
                            setTimeout(() => {
                                pendingDepositEl.classList.add('hidden');
                                pendingDepositEl.classList.remove('fade-out');
                            }, 300);
                        }
                    })
                    .catch(error => console.error('Poll error:', error));
            }, 2000);
            
            let timeLeft = 60 - (currentTime - pendingDepositTime);
            if (timeLeft < 0) timeLeft = 0;
            
            depositTimeout = setTimeout(() => {
                stopDepositPolling();
                if (depositTimerInterval) {
                    clearInterval(depositTimerInterval);
                    depositTimerInterval = null;
                }
                
                if (pendingDeposit) {
                    pendingDeposit = false;
                    pendingDepositEl.classList.add('fade-out');
                    setTimeout(() => {
                        pendingDepositEl.classList.add('hidden');
                        pendingDepositEl.classList.remove('fade-out');
                    }, 300);
                }
            }, timeLeft * 1000);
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

        function showModal(type) {
            document.getElementById(type + 'Modal').classList.add('show');
        }
        
        function hideModal(type) {
            document.getElementById(type + 'Modal').classList.remove('show');
        }
        
        function setDepositAmount(amount) {
            document.getElementById('depositAmount').value = amount;
        }
        
        function processDeposit() {
            const amount = document.getElementById('depositAmount').value;
            const phone = document.getElementById('depositPhone').value;
            const promoCode = document.getElementById('promoCode').value;
            
            if (!amount || amount < <?php echo $min_deposit; ?>) {
                alert('❌ Minimum deposit is KES <?php echo $min_deposit; ?>');
                return;
            }
            
            const btn = document.getElementById('depositSubmitBtn');
            btn.disabled = true;
            btn.innerHTML = '<span>⏳</span> SENDING...';
            
            const formData = new FormData();
            formData.append('action', 'deposit');
            formData.append('amount', amount);
            formData.append('phone', phone);
            formData.append('promo_code', promoCode);
            
            fetch('wallet.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    hideModal('deposit');
                    
                    pendingDeposit = true;
                    pendingDepositAmount = parseFloat(amount);
                    pendingDepositReference = data.pending_deposit.reference;
                    pendingDepositTime = Math.floor(Date.now() / 1000);
                    
                    pendingDepositEl.classList.remove('hidden', 'success', 'error', 'fade-out');
                    pendingDepositIcon.textContent = '⏳';
                    pendingDepositIcon.style.animation = 'spin 2s linear infinite';
                    pendingDepositTitle.textContent = 'Processing Deposit';
                    pendingDepositTitle.style.color = '';
                    pendingDepositAmountSpan.textContent = 'KES ' + parseFloat(amount).toFixed(2);
                    pendingDepositTimerSpan.textContent = 'Waiting for confirmation...';
                    
                    currentTime = Math.floor(Date.now() / 1000);
                    pendingDepositTime = currentTime;
                    startDepositTimer();
                    startDepositPolling(data.pending_deposit.reference);
                    
                    alert('✅ ' + data.message);
                } else {
                    alert('❌ ' + data.message);
                    btn.disabled = false;
                    btn.innerHTML = '<span>💳</span> SEND STK PUSH';
                }
            })
            .catch(error => {
                alert('❌ Network error. Please try again.');
                btn.disabled = false;
                btn.innerHTML = '<span>💳</span> SEND STK PUSH';
                console.error('Deposit error:', error);
            });
        }
        
        function processWithdraw() {
            const amount = document.getElementById('withdrawAmount').value;
            const phone = document.getElementById('withdrawPhone').value;
            
            if (!amount || amount <= 0) {
                alert('❌ Please enter a valid amount');
                return;
            }
            
            const btn = document.querySelector('#withdrawModal .confirm');
            btn.disabled = true;
            btn.innerHTML = '<span>⏳</span> PROCESSING...';
            
            const formData = new FormData();
            formData.append('action', 'withdraw');
            formData.append('amount', amount);
            formData.append('phone', phone);
            
            fetch('wallet.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('❌ ' + data.message);
                    btn.disabled = false;
                    btn.innerHTML = '<span>💸</span> WITHDRAW';
                }
            })
            .catch(error => {
                alert('❌ Network error. Please try again.');
                btn.disabled = false;
                btn.innerHTML = '<span>💸</span> WITHDRAW';
            });
        }

        function toggleTransactions() {
            const toggle = document.getElementById('transactionToggle');
            const label = document.getElementById('toggleLabel');
            const items = document.querySelectorAll('.transaction-item');
            const isChecked = toggle.checked;
            
            const date = new Date();
            date.setTime(date.getTime() + (30 * 24 * 60 * 60 * 1000));
            
            if (isChecked) {
                // Hide ALL transactions
                document.cookie = 'transaction_toggle=hide_all; expires=' + date.toUTCString() + '; path=/';
                label.textContent = 'Show All';
                items.forEach(item => {
                    item.style.display = 'none';
                });
            } else {
                // Show ALL transactions
                document.cookie = 'transaction_toggle=all; expires=' + date.toUTCString() + '; path=/';
                label.textContent = 'Hide All';
                items.forEach(item => {
                    item.style.display = 'flex';
                });
            }
        }

        // Initialize based on cookie preference
        document.addEventListener('DOMContentLoaded', function() {
            const toggle = document.getElementById('transactionToggle');
            const label = document.getElementById('toggleLabel');
            const items = document.querySelectorAll('.transaction-item');
            const isChecked = toggle.checked;
            
            if (isChecked) {
                label.textContent = 'Show All';
                items.forEach(item => {
                    item.style.display = 'none';
                });
            } else {
                label.textContent = 'Hide All';
                items.forEach(item => {
                    item.style.display = 'flex';
                });
            }
        });

        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('show');
            }
        }

        window.addEventListener('beforeunload', function() {
            if (depositPollInterval) clearInterval(depositPollInterval);
            if (depositTimerInterval) clearInterval(depositTimerInterval);
            if (depositTimeout) clearTimeout(depositTimeout);
        });
    </script>
</body>
</html>