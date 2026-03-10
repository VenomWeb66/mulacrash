<?php
require_once 'db.php';

class Auth {
    
    public static function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }
    
    public static function currentUser() {
        if (!self::isLoggedIn()) {
            return null;
        }
        
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        // Ensure all expected fields exist
        if ($user) {
            // Set default values for any missing fields
            if (!isset($user['demo_balance'])) {
                $user['demo_balance'] = 500;
            }
            if (!isset($user['balance'])) {
                $user['balance'] = 0;
            }
            if (!isset($user['account_type'])) {
                $user['account_type'] = 'demo';
            }
            if (!isset($user['is_admin'])) {
                $user['is_admin'] = 0;
            }
        }
        
        return $user;
    }
    
    public static function isAdmin() {
        if (!self::isLoggedIn()) return false;
        
        $user = self::currentUser();
        return $user && isset($user['is_admin']) && $user['is_admin'] == 1;
    }
    
    public static function requireLogin() {
        if (!self::isLoggedIn()) {
            header("Location: login.php");
            exit();
        }
    }
    
    public static function requireAdmin() {
        if (!self::isAdmin()) {
            header("Location: index.php");
            exit();
        }
    }
    
    public static function login($username, $password) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? OR phone = ?");
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['is_admin'] = $user['is_admin'] ?? 0;
            return true;
        }
        
        return false;
    }
    
    public static function logout() {
        session_unset();
        session_destroy();
    }
    
    public static function register($username, $phone, $password, $referral_code = null) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        // Check if user exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR phone = ?");
        $stmt->bind_param("ss", $username, $phone);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            return ['success' => false, 'message' => 'Username or phone already exists'];
        }
        
        // Check referral code if provided
        $referrer_id = null;
        if ($referral_code) {
            $stmt = $conn->prepare("SELECT id FROM users WHERE referral_code = ?");
            $stmt->bind_param("s", $referral_code);
            $stmt->execute();
            $result = $stmt->get_result();
            $referrer = $result->fetch_assoc();
            if ($referrer) {
                $referrer_id = $referrer['id'];
            }
        }
        
        // Generate unique referral code for new user
        $new_ref_code = strtoupper(substr(md5(uniqid()), 0, 8));
        
        // Hash password
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert user
        $stmt = $conn->prepare("INSERT INTO users (username, phone, password, referral_code, referred_by, account_type, balance, demo_balance, created_at) VALUES (?, ?, ?, ?, ?, 'demo', 0, 500, NOW())");
        $stmt->bind_param("ssssi", $username, $phone, $hashed, $new_ref_code, $referrer_id);
        
        if ($stmt->execute()) {
            $user_id = $conn->insert_id;
            
            // If referred by someone, create referral record
            if ($referrer_id) {
                $stmt = $conn->prepare("INSERT INTO referrals (referrer_id, referred_id, referral_code, status) VALUES (?, ?, ?, 'pending')");
                $stmt->bind_param("iis", $referrer_id, $user_id, $referral_code);
                $stmt->execute();
            }
            
            return ['success' => true, 'user_id' => $user_id];
        }
        
        return ['success' => false, 'message' => 'Registration failed: ' . $conn->error];
    }
}
?>