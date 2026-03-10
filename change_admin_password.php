<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

$new_password = 'your_new_password';
$hashed = password_hash($new_password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
$stmt->execute([$hashed]);

echo "Admin password updated successfully! New password: " . $new_password;
?>