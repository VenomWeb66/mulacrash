<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

$db = Database::getInstance();
$conn = $db->getConnection();

// Get settings from database
$settings = [
    'multiplier_type' => 'random',
    'fixed_crash_point' => 2.0,
    'house_edge' => 5,
    'game_paused' => 0,
    'risk_profile' => 'normal',
    'min_deposit' => 149,
    'max_withdrawal' => 50000,
    'withdrawal_fee' => 0
];

$result = $conn->query("SELECT * FROM settings WHERE id = 1");
if ($result && $result->num_rows > 0) {
    $db_settings = $result->fetch_assoc();
    foreach ($settings as $key => $value) {
        if (isset($db_settings[$key])) {
            $settings[$key] = $db_settings[$key];
        }
    }
}

echo json_encode([
    'success' => true,
    'settings' => $settings,
    'timestamp' => time()
]);
?>