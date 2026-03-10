<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!isLoggedIn() || !isAdmin()) {
    header("Location: ../login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $code = strtoupper($_POST['code'] ?? '');
    $bonus_percentage = intval($_POST['bonus_percentage'] ?? 0);
    $min_deposit = floatval($_POST['min_deposit'] ?? 0);
    $max_uses = intval($_POST['max_uses'] ?? 1);
    $expiry_date = $_POST['expiry_date'] ?? null;
    
    // Validate
    if (empty($code) || $bonus_percentage <= 0) {
        $_SESSION['error'] = "Invalid promo code data";
        header("Location: index.php#promo");
        exit();
    }
    
    // Check if code exists
    $stmt = $pdo->prepare("SELECT id FROM promo_codes WHERE code = ?");
    $stmt->execute([$code]);
    if ($stmt->fetch()) {
        $_SESSION['error'] = "Promo code already exists";
        header("Location: index.php#promo");
        exit();
    }
    
    // Insert promo code
    $stmt = $pdo->prepare("INSERT INTO promo_codes (code, bonus_percentage, min_deposit, max_uses, expiry_date) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$code, $bonus_percentage, $min_deposit, $max_uses, $expiry_date]);
    
    $_SESSION['success'] = "Promo code created successfully!";
    header("Location: index.php#promo");
    exit();
}
?>