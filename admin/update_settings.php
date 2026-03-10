<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!isLoggedIn() || !isAdmin()) {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_settings'])) {
    $multiplier_type = $_POST['multiplier_type'] ?? 'random';
    $fixed_crash_point = floatval($_POST['fixed_crash_point'] ?? 2.0);
    $house_edge = floatval($_POST['house_edge'] ?? 5);
    $game_paused = isset($_POST['game_paused']) ? 1 : 0;
    $risk_profile = $_POST['risk_profile'] ?? 'normal';
    
    // Save settings to database
    $stmt = $pdo->prepare("UPDATE game_settings SET 
        multiplier_type = ?, 
        fixed_crash_point = ?, 
        house_edge = ?, 
        game_paused = ?, 
        risk_profile = ? 
        WHERE id = 1");
    
    if ($stmt->execute([$multiplier_type, $fixed_crash_point, $house_edge, $game_paused, $risk_profile])) {
        $_SESSION['success'] = "Game settings updated successfully!";
        
        // If game is paused, update game state
        if ($game_paused) {
            $stmt = $pdo->prepare("UPDATE game_state SET game_status = 'waiting' WHERE id = 1");
            $stmt->execute();
        }
    } else {
        $_SESSION['error'] = "Failed to update settings";
    }
}

header("Location: index.php#settings");
exit();
?>