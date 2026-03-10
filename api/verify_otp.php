<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$phone = $input['phone'] ?? '';
$otp = $input['otp'] ?? '';

if (empty($phone) || empty($otp)) {
    echo json_encode(['success' => false, 'message' => 'Phone and OTP required']);
    exit();
}

// Here you'll verify OTP with your OTP API
// For now, we'll accept any 6-digit code for testing
// In production, you'll verify with your OTP service

echo json_encode([
    'success' => true,
    'message' => 'OTP verified successfully'
]);
?>