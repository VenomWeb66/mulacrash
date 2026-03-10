<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

// Get game settings
$stmt = $pdo->query("SELECT * FROM game_settings WHERE id = 1");
$settings = $stmt->fetch();

// Get current game state
$stmt = $pdo->query("SELECT * FROM game_state WHERE id = 1");
$state = $stmt->fetch();

// Update game state based on time
$now = time();
$response = ['success' => true, 'settings' => $settings, 'state' => $state];

if ($state['game_status'] == 'waiting') {
    $next_round = strtotime($state['next_round_time']);
    $time_left = max(0, $next_round - $now);
    
    if ($time_left <= 0) {
        // Start new round
        startNewRound($pdo, $settings);
        
        // Get updated state
        $stmt = $pdo->query("SELECT * FROM game_state WHERE id = 1");
        $state = $stmt->fetch();
        $response['state'] = $state;
        $response['message'] = 'round_started';
    } else {
        $response['time_left'] = $time_left;
        $response['message'] = 'waiting';
    }
} 
elseif ($state['game_status'] == 'flying') {
    $round_start = strtotime($state['round_start_time']);
    $elapsed = $now - $round_start;
    
    // Calculate multiplier based on elapsed time
    $multiplier = 1.00 + ($elapsed * 0.035); // 0.035 per second
    
    if ($settings['multiplier_type'] == 'fixed') {
        $crash_point = $settings['fixed_crash_point'];
    } else {
        // Random crash point based on risk profile
        switch ($settings['risk_profile']) {
            case 'low':
                $crash_point = 1.2 + (rand(0, 180) / 100);
                break;
            case 'high':
                $crash_point = 2.0 + (rand(0, 480) / 10);
                break;
            case 'extreme':
                $crash_point = 3.0 + (rand(0, 970) / 10);
                break;
            default: // normal
                $crash_point = 1.5 + (rand(0, 850) / 100);
        }
    }
    
    // Apply house edge
    $crash_point = $crash_point * (1 - ($settings['house_edge'] / 100));
    
    if ($multiplier >= $crash_point) {
        // Crash the round
        endRound($pdo, $multiplier);
        
        $stmt = $pdo->query("SELECT * FROM game_state WHERE id = 1");
        $state = $stmt->fetch();
        $response['state'] = $state;
        $response['message'] = 'crashed';
        $response['crash_point'] = $crash_point;
    } else {
        // Update multiplier in database
        $stmt = $pdo->prepare("UPDATE game_state SET current_multiplier = ? WHERE id = 1");
        $stmt->execute([$multiplier]);
        
        $response['multiplier'] = $multiplier;
        $response['message'] = 'flying';
        $response['crash_point'] = $crash_point;
    }
}

echo json_encode($response);

function startNewRound($pdo, $settings) {
    $round_number = getNextRoundNumber($pdo);
    $now = date('Y-m-d H:i:s');
    $next_round = date('Y-m-d H:i:s', time() + ROUND_DURATION);
    
    $stmt = $pdo->prepare("UPDATE game_state SET 
        current_round = ?,
        current_multiplier = 1.00,
        round_start_time = ?,
        game_status = 'flying',
        next_round_time = ?
        WHERE id = 1");
    $stmt->execute([$round_number, $now, $next_round]);
}

function endRound($pdo, $crash_point) {
    $now = date('Y-m-d H:i:s');
    $next_round = date('Y-m-d H:i:s', time() + ROUND_DURATION);
    
    // Get current round number
    $stmt = $pdo->query("SELECT current_round FROM game_state WHERE id = 1");
    $round = $stmt->fetch();
    
    // Save to round history
    $stmt = $pdo->prepare("INSERT INTO round_history (round_number, crash_point, ended_at) VALUES (?, ?, ?)");
    $stmt->execute([$round['current_round'], $crash_point, $now]);
    
    // Update game state
    $stmt = $pdo->prepare("UPDATE game_state SET 
        game_status = 'crashed',
        crash_point = ?,
        round_end_time = ?,
        next_round_time = ?
        WHERE id = 1");
    $stmt->execute([$crash_point, $now, $next_round]);
    
    // Process all active bets (they lost)
    $stmt = $pdo->prepare("UPDATE bets SET status = 'lost' WHERE status = 'active'");
    $stmt->execute();
}

function getNextRoundNumber($pdo) {
    $stmt = $pdo->query("SELECT MAX(round_number) as max_round FROM round_history");
    $result = $stmt->fetch();
    return ($result['max_round'] ?? 0) + 1;
}
?>