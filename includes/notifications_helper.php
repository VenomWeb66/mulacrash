<?php
require_once 'db.php';

class AdminNotifications {
    
    /**
     * Create a new notification
     */
    public static function create($type, $title, $message, $user_id = null, $reference_id = null, $amount = null) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("INSERT INTO admin_notifications (type, title, message, user_id, reference_id, amount) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssiii", $type, $title, $message, $user_id, $reference_id, $amount);
        
        if ($stmt->execute()) {
            $id = $stmt->insert_id;
            
            // Log to error log for debugging
            error_log("Notification created: [$type] $title");
            
            return $id;
        }
        
        return false;
    }
    
    /**
     * Get unread notifications count
     */
    public static function getUnreadCount() {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $result = $conn->query("SELECT COUNT(*) as count FROM admin_notifications WHERE is_read = 0");
        $row = $result->fetch_assoc();
        
        return $row['count'];
    }
    
    /**
     * Get recent notifications
     */
    public static function getRecent($limit = 50) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("SELECT n.*, u.username as user_name 
                                FROM admin_notifications n 
                                LEFT JOIN users u ON n.user_id = u.id 
                                ORDER BY n.created_at DESC 
                                LIMIT ?");
        $stmt->bind_param("i", $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_all(MYSQLI_ASSOC);
    }
    
    /**
     * Mark notification as read
     */
    public static function markAsRead($id) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("UPDATE admin_notifications SET is_read = 1 WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        return $stmt->execute();
    }
    
    /**
     * Mark all notifications as read
     */
    public static function markAllAsRead() {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        return $conn->query("UPDATE admin_notifications SET is_read = 1 WHERE is_read = 0");
    }
    
    /**
     * Delete old notifications (older than 30 days)
     */
    public static function cleanOldNotifications() {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        return $conn->query("DELETE FROM admin_notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    }
    
    /**
     * Get notifications by type
     */
    public static function getByType($type, $limit = 50) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("SELECT n.*, u.username as user_name 
                                FROM admin_notifications n 
                                LEFT JOIN users u ON n.user_id = u.id 
                                WHERE n.type = ? 
                                ORDER BY n.created_at DESC 
                                LIMIT ?");
        $stmt->bind_param("si", $type, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_all(MYSQLI_ASSOC);
    }
    
    /**
     * Get notifications for a specific user
     */
    public static function getByUser($user_id, $limit = 20) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("SELECT * FROM admin_notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ?");
        $stmt->bind_param("ii", $user_id, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_all(MYSQLI_ASSOC);
    }
}