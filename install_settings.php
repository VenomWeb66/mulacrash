<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

$db = Database::getInstance();
$conn = $db->getConnection();

// Create settings table
$sql = "CREATE TABLE IF NOT EXISTS settings (
    id INT PRIMARY KEY DEFAULT 1,
    multiplier_type ENUM('random', 'fixed') DEFAULT 'random',
    fixed_crash_point DECIMAL(5,2) DEFAULT 2.00,
    house_edge DECIMAL(5,2) DEFAULT 5.00,
    game_paused BOOLEAN DEFAULT FALSE,
    risk_profile ENUM('low', 'normal', 'high', 'extreme') DEFAULT 'normal',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";

if ($conn->query($sql)) {
    echo "✅ Settings table created successfully<br>";
} else {
    echo "❌ Error creating settings table: " . $conn->error . "<br>";
}

// Insert default settings
$check = $conn->query("SELECT * FROM settings WHERE id = 1");
if ($check->num_rows == 0) {
    $insert = "INSERT INTO settings (id) VALUES (1)";
    if ($conn->query($insert)) {
        echo "✅ Default settings inserted<br>";
    } else {
        echo "❌ Error inserting default settings: " . $conn->error . "<br>";
    }
} else {
    echo "✅ Settings already exist<br>";
}

echo "<br><a href='admin/index.php'>Go to Admin Dashboard</a>";
?>