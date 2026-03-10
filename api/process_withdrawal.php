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
$phone = $input['phone'] ?? $user['phone'];

// Get settings
$settingsResult = $conn->query("SELECT max_withdrawal, withdrawal_fee FROM settings WHERE id = 1");
$settings = $settingsResult->fetch_assoc();
$max_withdrawal = $settings['max_withdrawal'] ?? 50000;
$withdrawal_fee = $settings['withdrawal_fee'] ?? 0;

// Validate
if ($amount < 100) {
    echo json_encode(['success' => false, 'message' => 'Minimum withdrawal is KES 100']);
    exit();
}

if ($amount > $max_withdrawal) {
    echo json_encode(['success' => false, 'message' => 'Maximum withdrawal is KES ' . number_format($max_withdrawal, 2)]);
    exit();
}

if ($amount > $user['balance']) {
    echo json_encode(['success' => false, 'message' => 'Insufficient balance']);
    exit();
}

// Validate phone
$phone = preg_replace('/[^0-9]/', '', $phone);
if (substr($phone, 0, 1) == '0') {
    $phone = '254' . substr($phone, 1);
} elseif (substr($phone, 0, 4) != '2547' || strlen($phone) != 12) {
    echo json_encode(['success' => false, 'message' => 'Invalid phone number format']);
    exit();
}

// Calculate fees
$admin_fee = $withdrawal_fee;
$user_receives = $amount - $admin_fee;

if ($user_receives < 0) {
    echo json_encode(['success' => false, 'message' => 'Amount must be greater than withdrawal fee']);
    exit();
}

// Generate reference
$reference = 'WDR_' . time() . '_' . $user['id'] . '_' . uniqid();

// Deduct from user balance immediately (pending approval)
$stmt = $conn->prepare("UPDATE users SET balance = balance - ? WHERE id = ?");
$stmt->bind_param("di", $amount, $user['id']);
$stmt->execute();

// Create withdrawal request
$stmt = $conn->prepare("INSERT INTO withdrawals (user_id, amount, phone, status, admin_fee, user_receives, reference) VALUES (?, ?, ?, 'pending', ?, ?, ?)");
$stmt->bind_param("idsdds", $user['id'], $amount, $phone, $admin_fee, $user_receives, $reference);
$stmt->execute();
$withdrawal_id = $conn->insert_id;

// Create transaction record
$stmt = $conn->prepare("INSERT INTO transactions (user_id, type, amount, status, reference) VALUES (?, 'withdrawal', ?, 'pending', ?)");
$stmt->bind_param("ids", $user['id'], $amount, $reference);
$stmt->execute();

// Create notification
$title = "Withdrawal Request Submitted";
$message = "Your withdrawal request of KES " . number_format($amount, 2) . " has been submitted for processing.";
$stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, 'withdrawal', ?, ?)");
$stmt->bind_param("iss", $user['id'], $title, $message);
$stmt->execute();

// Notify admin (optional - could send email or just rely on admin dashboard)
error_log("Withdrawal request #{$withdrawal_id} from user {$user['id']} for KES {$amount}");

echo json_encode([
    'success' => true,
    'message' => 'Withdrawal request submitted successfully. It will be processed within 24 hours.',
    'withdrawal_id' => $withdrawal_id,
    'reference' => $reference,
    'user_receives' => $user_receives,
    'admin_fee' => $admin_fee
]);
?>