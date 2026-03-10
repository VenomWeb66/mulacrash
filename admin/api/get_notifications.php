<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

// Check if user is logged in and is admin
if (!Auth::isLoggedIn() || !Auth::isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

$action = $_GET['action'] ?? 'get';

if ($action == 'get') {
    // Get unread count
    $count_result = $conn->query("SELECT COUNT(*) as unread FROM admin_notifications WHERE is_read = 0");
    $unread_count = $count_result->fetch_assoc()['unread'];
    
    // Get recent notifications
    $result = $conn->query("SELECT * FROM admin_notifications ORDER BY created_at DESC LIMIT 20");
    $notifications = $result->fetch_all(MYSQLI_ASSOC);
    
    echo json_encode([
        'success' => true,
        'unread_count' => $unread_count,
        'notifications' => $notifications
    ]);
    
} elseif ($action == 'mark_read') {
    $id = intval($_GET['id'] ?? 0);
    
    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
    } else {
        // Mark all as read
        $conn->query("UPDATE admin_notifications SET is_read = 1");
    }
    
    // Get updated unread count
    $count_result = $conn->query("SELECT COUNT(*) as unread FROM admin_notifications WHERE is_read = 0");
    $unread_count = $count_result->fetch_assoc()['unread'];
    
    echo json_encode([
        'success' => true,
        'unread_count' => $unread_count
    ]);
}
?>