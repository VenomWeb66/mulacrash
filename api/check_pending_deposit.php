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

// Check if pending_deposits table exists
$table_check = $conn->query("SHOW TABLES LIKE 'pending_deposits'");
if ($table_check->num_rows == 0) {
    echo json_encode(['pending' => false]);
    exit();
}

// Check for any pending deposits for this user
$stmt = $conn->prepare("SELECT * FROM pending_deposits WHERE user_id = ? AND status = 'pending' ORDER BY created_at DESC LIMIT 1");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $pending = $result->fetch_assoc();
    echo json_encode([
        'pending' => true,
        'amount' => $pending['amount'],
        'reference' => $pending['reference'],
        'time' => strtotime($pending['created_at'])
    ]);
} else {
    // Check if there was a completed deposit recently
    $stmt = $conn->prepare("SELECT * FROM transactions WHERE user_id = ? AND type = 'deposit' AND status = 'completed' ORDER BY created_at DESC LIMIT 1");
    $stmt->bind_param("i", $user['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $completed = $result->fetch_assoc();
        echo json_encode([
            'pending' => false,
            'completed' => true,
            'amount' => $completed['amount'],
            'time' => strtotime($completed['created_at'])
        ]);
    } else {
        echo json_encode(['pending' => false]);
    }
}
?>