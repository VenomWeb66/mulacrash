<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

$db = Database::getInstance();
$conn = $db->getConnection();

echo "<h1>Fixing Transactions Table</h1>";

// Check if transactions table exists
$table_check = $conn->query("SHOW TABLES LIKE 'transactions'");
if ($table_check->num_rows == 0) {
    // Create transactions table
    $conn->query("CREATE TABLE transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        type ENUM('deposit', 'withdrawal', 'bet', 'win', 'bonus', 'referral_bonus', 'promo_bonus') NOT NULL,
        payment_method VARCHAR(50) NULL,
        phone VARCHAR(15) NULL,
        amount DECIMAL(10,2) NOT NULL,
        status ENUM('pending', 'completed', 'cancelled', 'failed') DEFAULT 'pending',
        reference VARCHAR(100) UNIQUE,
        promo_code_id INT NULL,
        mpesa_code VARCHAR(50) NULL,
        admin_notes TEXT NULL,
        processed_by INT NULL,
        processed_at TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id),
        FOREIGN KEY (promo_code_id) REFERENCES promo_codes(id),
        FOREIGN KEY (processed_by) REFERENCES users(id)
    )");
    echo "✅ Created transactions table<br>";
} else {
    // Get existing columns
    $columns = [];
    $col_result = $conn->query("SHOW COLUMNS FROM transactions");
    while ($col = $col_result->fetch_assoc()) {
        $columns[] = $col['Field'];
    }
    
    // Add missing columns
    $columns_to_add = [
        'payment_method' => "VARCHAR(50) NULL AFTER type",
        'phone' => "VARCHAR(15) NULL AFTER payment_method",
        'mpesa_code' => "VARCHAR(50) NULL AFTER promo_code_id",
        'admin_notes' => "TEXT NULL AFTER mpesa_code",
        'processed_by' => "INT NULL AFTER admin_notes",
        'processed_at' => "TIMESTAMP NULL AFTER processed_by"
    ];
    
    foreach ($columns_to_add as $col_name => $col_def) {
        if (!in_array($col_name, $columns)) {
            $conn->query("ALTER TABLE transactions ADD COLUMN $col_name $col_def");
            echo "✅ Added column: $col_name to transactions table<br>";
        } else {
            echo "⏩ Column already exists: $col_name<br>";
        }
    }
}

// Check if withdrawals table needs columns
$table_check = $conn->query("SHOW TABLES LIKE 'withdrawals'");
if ($table_check->num_rows > 0) {
    $columns = [];
    $col_result = $conn->query("SHOW COLUMNS FROM withdrawals");
    while ($col = $col_result->fetch_assoc()) {
        $columns[] = $col['Field'];
    }
    
    $withdraw_columns = [
        'admin_notes' => "TEXT NULL",
        'processed_by' => "INT NULL",
        'mpesa_code' => "VARCHAR(50) NULL"
    ];
    
    foreach ($withdraw_columns as $col_name => $col_def) {
        if (!in_array($col_name, $columns)) {
            $conn->query("ALTER TABLE withdrawals ADD COLUMN $col_name $col_def");
            echo "✅ Added column: $col_name to withdrawals table<br>";
        }
    }
}

echo "<hr>";
echo "<p><a href='wallet.php'>Go to Wallet</a></p>";
?>