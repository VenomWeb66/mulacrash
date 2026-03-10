<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$phone = $input['phone'] ?? '';
$username = $input['username'] ?? '';
$action = $input['action'] ?? 'send_otp';

if (empty($phone)) {
    echo json_encode(['success' => false, 'message' => 'Phone number required']);
    exit();
}

// Generate 6-digit OTP
$otp = sprintf("%06d", mt_rand(1, 999999));

// Here you'll integrate with your actual OTP API
// For example:
/*
$api_url = 'YOUR_OTP_API_ENDPOINT';
$api_key = 'YOUR_API_KEY';

$data = [
    'api_key' => $api_key,
    'phone' => $phone,
    'message' => "Your MulaCrush password reset OTP is: $otp",
    'otp' => $otp
];

$ch = curl_init($api_url);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$response = curl_exec($ch);
curl_close($ch);

$result = json_decode($response, true);

if ($result['success']) {
    echo json_encode(['success' => true, 'otp' => $otp]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to send OTP']);
}
*/

// TEMPORARY SIMULATION - REMOVE WHEN INTEGRATING REAL API
echo json_encode([
    'success' => true,
    'otp' => $otp,
    'message' => 'OTP sent successfully'
]);
?>