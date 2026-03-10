<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$identifier = $input['identifier'] ?? '';

if (empty($identifier)) {
    echo json_encode(['success' => false, 'message' => 'Identifier required']);
    exit();
}

// Check if user exists by username or phone
$stmt = $pdo->prepare("SELECT id, username, phone FROM users WHERE username = ? OR phone = ?");
$stmt->execute([$identifier, $identifier]);
$user = $stmt->fetch();

if ($user) {
    echo json_encode([
        'success' => true,
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'phone' => $user['phone']
        ]
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'No account found with that username or phone number'
    ]);
}
?>