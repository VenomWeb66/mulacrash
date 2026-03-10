<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

$db = Database::getInstance();
$conn = $db->getConnection();

echo "<h1>Fixing User Balances</h1>";

// First, ensure the columns have correct defaults
echo "<h2>Checking database structure...</h2>";

// Check if columns exist and have correct defaults
$columns_to_fix = [
    'balance' => "MODIFY COLUMN balance DECIMAL(10,2) NOT NULL DEFAULT 0.00",
    'demo_balance' => "MODIFY COLUMN demo_balance DECIMAL(10,2) NOT NULL DEFAULT 500.00",
    'account_type' => "ADD COLUMN IF NOT EXISTS account_type ENUM('demo', 'real') DEFAULT 'demo' AFTER demo_balance"
];

foreach ($columns_to_fix as $column => $alter) {
    // Check if column exists
    $check = $conn->query("SHOW COLUMNS FROM users LIKE '$column'");
    if ($check->num_rows > 0) {
        // Column exists, modify it
        $conn->query("ALTER TABLE users $alter");
        echo "✅ Modified column: $column<br>";
    } else {
        // Column doesn't exist, add it
        if ($column == 'account_type') {
            $conn->query("ALTER TABLE users ADD COLUMN account_type ENUM('demo', 'real') DEFAULT 'demo' AFTER demo_balance");
        } else {
            $conn->query("ALTER TABLE users ADD COLUMN $column DECIMAL(10,2) NOT NULL DEFAULT " . ($column == 'balance' ? '0.00' : '500.00'));
        }
        echo "✅ Added column: $column<br>";
    }
}

// Fix all users with NULL or incorrect balances
echo "<h2>Fixing user balances...</h2>";

// Fix NULL balances
$conn->query("UPDATE users SET balance = 0 WHERE balance IS NULL");
$conn->query("UPDATE users SET demo_balance = 500 WHERE demo_balance IS NULL");
$conn->query("UPDATE users SET account_type = 'demo' WHERE account_type IS NULL");

// Fix users where demo_balance is 0 but they should have 500 (new users)
// Only if they have no transactions
$conn->query("UPDATE users u 
              SET demo_balance = 500 
              WHERE demo_balance = 0 
              AND NOT EXISTS (SELECT 1 FROM transactions t WHERE t.user_id = u.id)");

// Show all users and their balances
$result = $conn->query("SELECT id, username, balance, demo_balance, account_type, created_at FROM users ORDER BY id DESC");

echo "<table border='1' cellpadding='8' style='border-collapse: collapse; margin-top: 20px;'>";
echo "<tr><th>ID</th><th>Username</th><th>Real Balance</th><th>Demo Balance</th><th>Account Type</th><th>Created</th></tr>";

while ($row = $result->fetch_assoc()) {
    $color = $row['account_type'] == 'real' ? '#44ff44' : '#ffd700';
    echo "<tr>";
    echo "<td>{$row['id']}</td>";
    echo "<td>{$row['username']}</td>";
    echo "<td style='color: #00c853;'>KES " . number_format($row['balance'], 2) . "</td>";
    echo "<td style='color: #ffd700;'>KES " . number_format($row['demo_balance'], 2) . "</td>";
    echo "<td style='color: $color;'>" . strtoupper($row['account_type']) . "</td>";
    echo "<td>{$row['created_at']}</td>";
    echo "</tr>";
}
echo "</table>";

echo "<hr>";
echo "<p><a href='index.php'>Go to Game</a> | <a href='admin/index.php'>Go to Admin</a></p>";
?>