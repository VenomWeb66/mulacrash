<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and is admin
if (!Auth::isLoggedIn() || !Auth::isAdmin()) {
    header("Location: ../login.php");
    exit();
}

$admin = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

$action = $_GET['action'] ?? '';
$withdrawal_id = intval($_GET['id'] ?? 0);

if (!$withdrawal_id) {
    $_SESSION['error'] = "Invalid withdrawal ID";
    header("Location: index.php#withdrawals");
    exit();
}

// Get withdrawal details
$stmt = $conn->prepare("SELECT w.*, u.username, u.phone as user_phone, u.balance FROM withdrawals w JOIN users u ON w.user_id = u.id WHERE w.id = ?");
$stmt->bind_param("i", $withdrawal_id);
$stmt->execute();
$result = $stmt->get_result();
$withdrawal = $result->fetch_assoc();

if (!$withdrawal) {
    $_SESSION['error'] = "Withdrawal not found";
    header("Location: index.php#withdrawals");
    exit();
}

if ($action == 'approve') {
    // Update withdrawal status
    $stmt = $conn->prepare("UPDATE withdrawals SET status = 'approved', processed_by = ?, processed_at = NOW() WHERE id = ?");
    $stmt->bind_param("ii", $admin['id'], $withdrawal_id);
    $stmt->execute();
    
    // Update transaction status
    $stmt = $conn->prepare("UPDATE transactions SET status = 'completed', processed_by = ?, processed_at = NOW() WHERE reference = ?");
    $stmt->bind_param("is", $admin['id'], $withdrawal['reference']);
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
    
    // Here you would initiate the actual M-Pesa payout
    // This would call your payment provider's API to send money to the user
    
    $_SESSION['success'] = "Withdrawal #{$withdrawal_id} approved!";
    
} elseif ($action == 'reject') {
    $notes = $_POST['admin_notes'] ?? 'Rejected by admin';
    
    // Refund user
    $stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
    $stmt->bind_param("di", $withdrawal['amount'], $withdrawal['user_id']);
    $stmt->execute();
    
    // Update withdrawal status
    $stmt = $conn->prepare("UPDATE withdrawals SET status = 'rejected', admin_notes = ?, processed_by = ?, processed_at = NOW() WHERE id = ?");
    $stmt->bind_param("sii", $notes, $admin['id'], $withdrawal_id);
    $stmt->execute();
    
    // Update transaction status
    $stmt = $conn->prepare("UPDATE transactions SET status = 'cancelled', processed_by = ?, processed_at = NOW() WHERE reference = ?");
    $stmt->bind_param("is", $admin['id'], $withdrawal['reference']);
    $stmt->execute();
    
    // Create notification for user
    $title = "Withdrawal Rejected";
    $message = "Your withdrawal request of KES " . number_format($withdrawal['amount'], 2) . " has been rejected. Funds have been returned to your account.";
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, 'withdrawal', ?, ?)");
    $stmt->bind_param("iss", $withdrawal['user_id'], $title, $message);
    $stmt->execute();
    
    $_SESSION['success'] = "Withdrawal #{$withdrawal_id} rejected and user refunded!";
    
} elseif ($action == 'mark_sent') {
    // Mark as completed (payment sent)
    $mpesa_code = $_POST['mpesa_code'] ?? '';
    
    $stmt = $conn->prepare("UPDATE withdrawals SET status = 'completed', mpesa_code = ?, processed_by = ?, processed_at = NOW() WHERE id = ?");
    $stmt->bind_param("sii", $mpesa_code, $admin['id'], $withdrawal_id);
    $stmt->execute();
    
    // Create notification for user
    $title = "Withdrawal Sent";
    $message = "Your withdrawal of KES " . number_format($withdrawal['amount'], 2) . " has been sent to your M-Pesa account.";
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, 'withdrawal', ?, ?)");
    $stmt->bind_param("iss", $withdrawal['user_id'], $title, $message);
    $stmt->execute();
    
    $_SESSION['success'] = "Withdrawal #{$withdrawal_id} marked as sent!";
}

header("Location: index.php#withdrawals");
exit();
?>