<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

// Set new password
$new_password = 'admin123';
$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

// Check if admin exists
$stmt = $pdo->prepare("SELECT id FROM users WHERE username = 'admin'");
$stmt->execute();
$admin = $stmt->fetch();

if ($admin) {
    // Update existing admin
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
    $stmt->execute([$hashed_password]);
    echo "Admin password updated successfully!<br>";
    echo "Username: admin<br>";
    echo "Password: " . $new_password . "<br>";
} else {
    // Create new admin
    $stmt = $pdo->prepare("INSERT INTO users (username, phone, password, is_admin, referral_code, account_type, balance) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute(['admin', '254700000000', $hashed_password, 1, 'ADMIN123', 'real', 0]);
    echo "Admin user created successfully!<br>";
    echo "Username: admin<br>";
    echo "Password: " . $new_password . "<br>";
}

// Verify the password
echo "<hr>";
echo "Verification test:<br>";
$test = password_verify('admin123', $hashed_password);
echo "Password 'admin123' verifies: " . ($test ? 'YES' : 'NO') . "<br>";
?>