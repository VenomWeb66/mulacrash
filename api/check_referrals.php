<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

// This script should be run by a cron job every few minutes
// Or called when a user makes a deposit

header('Content-Type: application/json');

// Get all pending referrals
$stmt = $pdo->query("SELECT r.*, u.id as user_id, u.balance 
    FROM referrals r 
    JOIN users u ON r.referred_id = u.id 
    WHERE r.status = 'pending'");

$referrals = $stmt->fetchAll();

$rewards_given = 0;

foreach ($referrals as $ref) {
    // Check if referred user has made any deposit
    $stmt = $pdo->prepare("SELECT SUM(amount) as total_deposit FROM transactions 
        WHERE user_id = ? AND type = 'deposit' AND status = 'completed'");
    $stmt->execute([$ref['referred_id']]);
    $deposit = $stmt->fetch();
    
    $total_deposit = $deposit['total_deposit'] ?? 0;
    
    // Minimum deposit is 149
    if ($total_deposit >= 149) {
        // Update referral status to qualified
        $stmt = $pdo->prepare("UPDATE referrals SET status = 'qualified', qualified_at = NOW() WHERE id = ?");
        $stmt->execute([$ref['id']]);
        
        // Give reward to referrer
        $reward = 300;
        
        // Start transaction
        $pdo->beginTransaction();
        
        try {
            // Add reward to referrer's balance
            $stmt = $pdo->prepare("UPDATE users SET balance = balance + ?, referral_earnings = referral_earnings + ?, total_referrals = total_referrals + 1 WHERE id = ?");
            $stmt->execute([$reward, $reward, $ref['referrer_id']]);
            
            // Update referral status to paid
            $stmt = $pdo->prepare("UPDATE referrals SET status = 'paid', paid_at = NOW() WHERE id = ?");
            $stmt->execute([$ref['id']]);
            
            // Create transaction record for the reward
            $stmt = $pdo->prepare("INSERT INTO transactions (user_id, type, amount, status, reference) VALUES (?, 'referral_bonus', ?, 'completed', ?)");
            $reference = 'REF-' . $ref['id'] . '-' . time();
            $stmt->execute([$ref['referrer_id'], $reward, $reference]);
            
            // Create referral transaction
            $stmt = $pdo->prepare("INSERT INTO referral_transactions (referral_id, referrer_id, amount, status) VALUES (?, ?, ?, 'completed')");
            $stmt->execute([$ref['id'], $ref['referrer_id'], $reward]);
            
            $pdo->commit();
            $rewards_given++;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Error processing referral reward: " . $e->getMessage());
        }
    }
}

echo json_encode([
    'success' => true,
    'processed' => $rewards_given,
    'message' => "$rewards_given rewards given"
]);
?>