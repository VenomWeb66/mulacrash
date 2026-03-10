<?php
// Fix the path - go up one level from admin folder
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';

class AdminNotifications {
    
    /**
     * Create a new notification
     */
    public static function create($type, $title, $message, $user_id = null, $reference_id = null, $amount = null) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        // Handle null values properly
        if ($user_id === null || $user_id === '') {
            $user_id = null;
        }
        if ($reference_id === null || $reference_id === '') {
            $reference_id = null;
        }
        if ($amount === null || $amount === '') {
            $amount = null;
        }
        
        $stmt = $conn->prepare("INSERT INTO admin_notifications (type, title, message, user_id, reference_id, amount) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssiid", $type, $title, $message, $user_id, $reference_id, $amount);
        
        if ($stmt->execute()) {
            $id = $stmt->insert_id;
            
            // Log to error log for debugging
            error_log("Notification created: [$type] $title - ID: $id");
            
            return $id;
        } else {
            error_log("Notification creation failed: " . $conn->error);
            return false;
        }
    }
    
    /**
     * Get unread notifications count
     */
    public static function getUnreadCount() {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $result = $conn->query("SELECT COUNT(*) as count FROM admin_notifications WHERE is_read = 0");
        if (!$result) {
            error_log("Error getting unread count: " . $conn->error);
            return 0;
        }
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
     * Delete a single notification by ID
     */
    public static function delete($id) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("DELETE FROM admin_notifications WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        $result = $stmt->execute();
        if ($result) {
            error_log("Notification deleted: ID $id");
        } else {
            error_log("Notification deletion failed for ID $id: " . $conn->error);
        }
        
        return $result;
    }
    
    /**
     * Delete all notifications
     */
    public static function deleteAll() {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $result = $conn->query("DELETE FROM admin_notifications");
        if ($result) {
            error_log("All notifications deleted");
        } else {
            error_log("Delete all notifications failed: " . $conn->error);
        }
        
        return $result;
    }
    
    /**
     * Delete multiple notifications by IDs
     */
    public static function deleteMultiple($ids) {
        if (empty($ids)) {
            return false;
        }
        
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        // Create placeholders for the IN clause
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        
        $stmt = $conn->prepare("DELETE FROM admin_notifications WHERE id IN ($placeholders)");
        $stmt->bind_param($types, ...$ids);
        
        $result = $stmt->execute();
        if ($result) {
            error_log("Multiple notifications deleted: " . implode(',', $ids));
        } else {
            error_log("Delete multiple notifications failed: " . $conn->error);
        }
        
        return $result;
    }
    
    /**
     * Delete notifications older than X days
     */
    public static function deleteOlderThan($days = 30) {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $stmt = $conn->prepare("DELETE FROM admin_notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
        $stmt->bind_param("i", $days);
        
        $result = $stmt->execute();
        if ($result) {
            $affected = $stmt->affected_rows;
            error_log("Deleted $affected notifications older than $days days");
        } else {
            error_log("Delete older than $days days failed: " . $conn->error);
        }
        
        return $result;
    }
    
    /**
     * Get count of all notifications
     */
    public static function getTotalCount() {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        $result = $conn->query("SELECT COUNT(*) as count FROM admin_notifications");
        if (!$result) {
            return 0;
        }
        $row = $result->fetch_assoc();
        
        return $row['count'];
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
?>