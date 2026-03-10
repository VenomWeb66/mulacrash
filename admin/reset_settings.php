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

$user = Auth::currentUser();
$db = Database::getInstance();
$conn = $db->getConnection();

// Reset settings to default
$default_settings = [
    'multiplier_type' => 'random',
    'fixed_crash_point' => 2.0,
    'house_edge' => 5,
    'game_paused' => 0,
    'risk_profile' => 'normal',
    'min_deposit' => 149,
    'max_withdrawal' => 50000,
    'withdrawal_fee' => 0
];

$stmt = $conn->prepare("UPDATE settings SET 
    multiplier_type = ?, 
    fixed_crash_point = ?, 
    house_edge = ?, 
    game_paused = ?, 
    risk_profile = ?,
    min_deposit = ?,
    max_withdrawal = ?,
    withdrawal_fee = ?
    WHERE id = 1");
$stmt->bind_param("sdddsddd", 
    $default_settings['multiplier_type'],
    $default_settings['fixed_crash_point'],
    $default_settings['house_edge'],
    $default_settings['game_paused'],
    $default_settings['risk_profile'],
    $default_settings['min_deposit'],
    $default_settings['max_withdrawal'],
    $default_settings['withdrawal_fee']
);
$stmt->execute();

// Log the action
$ip = $_SERVER['REMOTE_ADDR'];
$stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, details, ip_address) VALUES (?, 'settings_reset', 'Reset all settings to default', ?)");
$stmt->bind_param("is", $user['id'], $ip);
$stmt->execute();

$_SESSION['success'] = "Settings reset to default successfully!";
header("Location: profile.php");
exit();
?>