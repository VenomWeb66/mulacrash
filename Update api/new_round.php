<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

// Generate new round ID
$_SESSION['current_round'] = 'RND_' . date('Ymd') . '_' . uniqid();
$_SESSION['round_started'] = time();
$_SESSION['round_active'] = true;
$_SESSION['round_crashed'] = false;
$_SESSION['current_multiplier'] = 1.00;

echo json_encode([
    'success' => true,
    'round' => $_SESSION['current_round']
]);
?>