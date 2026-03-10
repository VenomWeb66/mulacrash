<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

// NO AUTH CHECK - We'll use a password verification instead
// This way you can run it even if not logged in

// Check if form was submitted with correct password
$show_form = true;
$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $admin_password = $_POST['admin_password'] ?? '';
    $verification = $_POST['verification'] ?? '';
    
    // Verify admin password
    $db = Database::getInstance();
    $conn = $db->getConnection();
    
    // Get admin user
    $result = $conn->query("SELECT * FROM users WHERE is_admin = 1 LIMIT 1");
    $admin = $result->fetch_assoc();
    
    if ($admin && password_verify($admin_password, $admin['password']) && $verification == 'DELETE ALL USERS') {
        // Password correct - proceed with cleanup
        $admin_id = $admin['id'];
        $admin_username = $admin['username'];
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Disable foreign key checks
            $conn->query("SET FOREIGN_KEY_CHECKS = 0");
            
            // Get list of tables to check which ones exist
            $tables_result = $conn->query("SHOW TABLES");
            $existing_tables = [];
            while ($row = $tables_result->fetch_array()) {
                $existing_tables[] = $row[0];
            }
            
            $message .= "<p>📊 Found tables: " . implode(', ', $existing_tables) . "</p>";
            
            // Delete from notifications if table exists
            if (in_array('notifications', $existing_tables)) {
                $conn->query("DELETE FROM notifications WHERE user_id != {$admin_id}");
                $affected = $conn->affected_rows;
                $message .= "<p>✅ Cleared notifications: {$affected} rows deleted</p>";
            }
            
            // Delete from bets if table exists
            if (in_array('bets', $existing_tables)) {
                $conn->query("DELETE FROM bets WHERE user_id != {$admin_id}");
                $affected = $conn->affected_rows;
                $message .= "<p>✅ Cleared bets: {$affected} rows deleted</p>";
            }
            
            // Delete from transactions if table exists
            if (in_array('transactions', $existing_tables)) {
                $conn->query("DELETE FROM transactions WHERE user_id != {$admin_id}");
                $affected = $conn->affected_rows;
                $message .= "<p>✅ Cleared transactions: {$affected} rows deleted</p>";
            }
            
            // Delete from withdrawals if table exists
            if (in_array('withdrawals', $existing_tables)) {
                $conn->query("DELETE FROM withdrawals WHERE user_id != {$admin_id}");
                $affected = $conn->affected_rows;
                $message .= "<p>✅ Cleared withdrawals: {$affected} rows deleted</p>";
            }
            
            // Handle referrals table - check column names first
            if (in_array('referrals', $existing_tables)) {
                // Check what columns exist in referrals table
                $columns_result = $conn->query("SHOW COLUMNS FROM referrals");
                $referral_columns = [];
                while ($col = $columns_result->fetch_assoc()) {
                    $referral_columns[] = $col['Field'];
                }
                
                // Build query based on existing columns
                if (in_array('referrer_id', $referral_columns) && in_array('referred_id', $referral_columns)) {
                    $conn->query("DELETE FROM referrals WHERE referrer_id != {$admin_id} AND referred_id != {$admin_id}");
                } elseif (in_array('referrer_id', $referral_columns)) {
                    $conn->query("DELETE FROM referrals WHERE referrer_id != {$admin_id}");
                } elseif (in_array('user_id', $referral_columns)) {
                    $conn->query("DELETE FROM referrals WHERE user_id != {$admin_id}");
                }
                $affected = $conn->affected_rows;
                $message .= "<p>✅ Cleared referrals: {$affected} rows deleted</p>";
            }
            
            // Handle referral_transactions if it exists
            if (in_array('referral_transactions', $existing_tables)) {
                // Check columns
                $columns_result = $conn->query("SHOW COLUMNS FROM referral_transactions");
                $ref_trans_columns = [];
                while ($col = $columns_result->fetch_assoc()) {
                    $ref_trans_columns[] = $col['Field'];
                }
                
                if (in_array('referrer_id', $ref_trans_columns)) {
                    $conn->query("DELETE FROM referral_transactions WHERE referrer_id != {$admin_id}");
                } elseif (in_array('user_id', $ref_trans_columns)) {
                    $conn->query("DELETE FROM referral_transactions WHERE user_id != {$admin_id}");
                }
                $affected = $conn->affected_rows;
                $message .= "<p>✅ Cleared referral_transactions: {$affected} rows deleted</p>";
            }
            
            // Update any users that might have referred_by pointing to non-admin users
            $conn->query("UPDATE users SET referred_by = NULL WHERE referred_by != {$admin_id} AND referred_by IS NOT NULL");
            $message .= "<p>✅ Reset referral relationships</p>";
            
            // Delete other users
            $conn->query("DELETE FROM users WHERE id != {$admin_id}");
            $users_deleted = $conn->affected_rows;
            $message .= "<p>✅ Deleted {$users_deleted} user accounts</p>";
            
            // Reset promo codes if table exists
            if (in_array('promo_codes', $existing_tables)) {
                $conn->query("UPDATE promo_codes SET times_used = 0");
                $message .= "<p>✅ Reset promo code usage counts</p>";
            }
            
            // Re-enable foreign key checks
            $conn->query("SET FOREIGN_KEY_CHECKS = 1");
            $message .= "<p>🔒 Foreign key checks re-enabled</p>";
            
            $conn->commit();
            
            $message .= "<h2 style='color: #44ff44; margin-top: 20px;'>✅ Database cleaned successfully!</h2>";
            $message .= "<p>Only admin user '{$admin_username}' (ID: {$admin_id}) remains.</p>";
            $message .= "<p>New users can now register fresh accounts.</p>";
            
            $show_form = false;
            
        } catch (Exception $e) {
            $conn->rollback();
            // Re-enable foreign key checks even on error
            $conn->query("SET FOREIGN_KEY_CHECKS = 1");
            $message = "<h2 style='color: #ff4444;'>❌ Error: " . $e->getMessage() . "</h2>";
            $message .= "<p>Check your database structure. Some tables may have different column names.</p>";
        }
    } else {
        $message = "<h2 style='color: #ff4444;'>❌ Invalid admin password or verification text</h2>";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clean Database - MulaCrush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #0a0c0f, #1a1a2e);
            color: white;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            max-width: 700px;
            width: 100%;
            background: #1a1e24;
            border-radius: 40px;
            padding: 40px;
            border: 2px solid #ff4444;
            box-shadow: 0 20px 40px rgba(255, 68, 68, 0.2);
        }

        h1 {
            color: #ff4444;
            margin-bottom: 20px;
            text-align: center;
            font-size: 28px;
        }

        .warning-box {
            background: rgba(255, 68, 68, 0.1);
            border: 1px solid #ff4444;
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .warning-box h3 {
            color: #ff4444;
            margin-bottom: 10px;
        }

        .warning-box ul {
            color: #8e9aaf;
            margin-left: 20px;
            line-height: 1.8;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #8e9aaf;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-group input {
            width: 100%;
            padding: 15px;
            background: #2a2f3a;
            border: 1px solid #3a404b;
            border-radius: 30px;
            color: white;
            font-size: 16px;
        }

        .form-group input:focus {
            outline: none;
            border-color: #ff4444;
        }

        .btn-danger {
            width: 100%;
            padding: 16px;
            background: #ff4444;
            color: white;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(255, 68, 68, 0.3);
        }

        .btn-secondary {
            background: #2a2f3a;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin-top: 20px;
        }

        .message {
            margin-bottom: 30px;
            line-height: 1.8;
            background: #1a1e24;
            padding: 20px;
            border-radius: 20px;
            border: 1px solid #3a404b;
        }

        .success {
            color: #44ff44;
        }

        .error {
            color: #ff4444;
        }

        .footer {
            margin-top: 30px;
            text-align: center;
            color: #8e9aaf;
            font-size: 12px;
        }

        .table-list {
            background: #2a2f3a;
            padding: 10px;
            border-radius: 10px;
            margin: 10px 0;
            font-family: monospace;
            color: #ffd700;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>⚠️ CLEAN DATABASE</h1>
        
        <div class="warning-box">
            <h3>🚨 DANGER ZONE</h3>
            <ul>
                <li>This will delete ALL user accounts except admin</li>
                <li>All user data will be permanently lost</li>
                <li>This includes bets, transactions, withdrawals, and notifications</li>
                <li>Only the admin account will remain</li>
                <li><strong>This action cannot be undone!</strong></li>
            </ul>
        </div>

        <?php if ($message): ?>
        <div class="message">
            <?php echo $message; ?>
        </div>
        <?php endif; ?>

        <?php if ($show_form): ?>
        <form method="POST" onsubmit="return confirm('⚠️ WARNING: This will DELETE ALL USERS except admin. This action cannot be undone. Are you absolutely sure?')">
            <div class="form-group">
                <label>Admin Password</label>
                <input type="password" name="admin_password" placeholder="Enter admin password" required>
                <small style="color: #8e9aaf;">Default admin password: admin123</small>
            </div>
            
            <div class="form-group">
                <label>Verification</label>
                <input type="text" name="verification" placeholder="Type 'DELETE ALL USERS' to confirm" required pattern="DELETE ALL USERS">
                <small style="color: #8e9aaf; margin-top: 5px; display: block;">Type exactly: DELETE ALL USERS</small>
            </div>
            
            <button type="submit" class="btn-danger">DELETE ALL USERS</button>
        </form>
        <?php endif; ?>

        <div style="text-align: center; margin-top: 20px;">
            <a href="index.php" class="btn-secondary">← Back to Game</a>
            <a href="admin/index.php" class="btn-secondary" style="margin-left: 10px;">Go to Admin</a>
        </div>

        <div class="footer">
            <p>⚠️ Delete this file immediately after use for security!</p>
        </div>
    </div>
</body>
</html>