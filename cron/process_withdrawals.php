<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

// This script can be run every minute to check for approved withdrawals
// and process them automatically via your payment provider

$db = Database::getInstance();
$conn = $db->getConnection();

// Get approved withdrawals that haven't been sent yet
$stmt = $conn->query("SELECT w.*, u.username, u.phone FROM withdrawals w JOIN users u ON w.user_id = u.id WHERE w.status = 'approved'");
$approved = $stmt->fetch_all(MYSQLI_ASSOC);

foreach ($approved as $withdrawal) {
    // Here you would call your payment provider's API to send money
    // For example, using Pesaflux B2C API
    
    $amount_to_send = $withdrawal['user_receives'] ?: $withdrawal['amount'];
    
    // Log that we're processing
    error_log("Processing withdrawal #{$withdrawal['id']} for {$amount_to_send} to {$withdrawal['phone']}");
    
    // After successful API call, mark as completed
    $update = $conn->prepare("UPDATE withdrawals SET status = 'completed', processed_at = NOW() WHERE id = ?");
    $update->bind_param("i", $withdrawal['id']);
    $update->execute();
    
    // Create notification
    $title = "Withdrawal Processed";
    $message = "Your withdrawal of KES " . number_format($withdrawal['amount'], 2) . " has been sent to your M-Pesa account.";
    $notify = $conn->prepare("INSERT INTO notifications (user_id, type, title, message) VALUES (?, 'withdrawal', ?, ?)");
    $notify->bind_param("iss", $withdrawal['user_id'], $title, $message);
    $notify->execute();
}

echo "Processed " . count($approved) . " withdrawals";
?>