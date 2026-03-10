<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/auth.php';

echo "<h2>Database Connection Test</h2>";

try {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    echo "<p style='color: green;'>✅ Database connected successfully!</p>";
    
    // Check if tables exist
    $tables = ['users', 'bets', 'transactions'];
    foreach ($tables as $table) {
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        if ($result->num_rows > 0) {
            echo "<p style='color: green;'>✅ Table '$table' exists</p>";
        } else {
            echo "<p style='color: red;'>❌ Table '$table' does not exist</p>";
        }
    }
    
    // Check if user is logged in
    if (Auth::isLoggedIn()) {
        $user = Auth::currentUser();
        echo "<p style='color: green;'>✅ User logged in: " . $user['username'] . "</p>";
        
        // Check user bets
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM bets WHERE user_id = ?");
        $stmt->bind_param("i", $user['id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $count = $result->fetch_assoc()['count'];
        echo "<p>📊 You have $count bets in the database</p>";
    } else {
        echo "<p style='color: orange;'>⚠️ No user logged in</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>