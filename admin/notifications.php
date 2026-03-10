<?php
// Fix the paths
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once 'notifications_helper.php';

// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in and is admin
if (!Auth::isLoggedIn() || !Auth::isAdmin()) {
    header("Location: ../login.php");
    exit();
}

$user = Auth::currentUser();

// Handle AJAX requests
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] == 'XMLHttpRequest') {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    
    if ($action == 'mark_read') {
        $id = intval($_POST['id'] ?? 0);
        AdminNotifications::markAsRead($id);
        echo json_encode(['success' => true]);
        exit();
    }
    
    if ($action == 'mark_all_read') {
        AdminNotifications::markAllAsRead();
        echo json_encode(['success' => true]);
        exit();
    }
    
    if ($action == 'delete_all') {
        // Delete all notifications
        AdminNotifications::deleteAll();
        echo json_encode(['success' => true]);
        exit();
    }
    
    if ($action == 'delete_selected') {
        $ids = $_POST['ids'] ?? '';
        if (!empty($ids)) {
            $idArray = explode(',', $ids);
            AdminNotifications::deleteMultiple($idArray);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'No notifications selected']);
        }
        exit();
    }
}

// Get all notifications
$notifications = AdminNotifications::getRecent(50);
$unread_count = AdminNotifications::getUnreadCount();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Notifications - MulaCrush</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: #0a0c0f;
            color: white;
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: #1a1e24;
            border-radius: 30px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .header h1 {
            color: #ffd700;
            font-size: 28px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header h1 span {
            color: white;
            font-size: 14px;
            margin-left: 10px;
        }

        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .back-btn {
            background: #2a2f3a;
            color: white;
            text-decoration: none;
            padding: 10px 20px;
            border-radius: 40px;
            font-weight: 600;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn:hover {
            background: #ffd700;
            color: #000;
            transform: translateY(-2px);
        }

        .mark-read-btn {
            background: #ffd700;
            color: #000;
            border: none;
            padding: 10px 20px;
            border-radius: 40px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .mark-read-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255,215,0,0.3);
        }

        .delete-btn {
            background: #ff4444;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 40px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .delete-btn:hover {
            background: #ff6666;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255,68,68,0.3);
        }

        .delete-btn:disabled {
            background: #4a4a5a;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: #1a1e24;
            border-radius: 20px;
            padding: 20px;
            border: 1px solid rgba(255,215,0,0.2);
            text-align: center;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 800;
            color: #ffd700;
        }

        .stat-label {
            color: #8e9aaf;
            font-size: 12px;
            margin-top: 5px;
        }

        /* Selection Bar */
        .selection-bar {
            background: #2a2f3a;
            border-radius: 20px;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: none;
            align-items: center;
            justify-content: space-between;
            border: 1px solid #ffd700;
            animation: slideIn 0.3s ease;
        }

        .selection-bar.show {
            display: flex;
        }

        .selection-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .selection-count {
            background: #ffd700;
            color: #000;
            padding: 5px 15px;
            border-radius: 30px;
            font-weight: 700;
        }

        .selection-actions {
            display: flex;
            gap: 10px;
        }

        .selection-btn {
            padding: 8px 20px;
            border: none;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .selection-btn.delete {
            background: #ff4444;
            color: white;
        }

        .selection-btn.cancel {
            background: #2a2f3a;
            color: white;
            border: 1px solid #8e9aaf;
        }

        .selection-btn:hover {
            transform: translateY(-2px);
        }

        /* Notifications List */
        .notifications-list {
            background: #1a1e24;
            border-radius: 30px;
            padding: 20px;
            border: 1px solid rgba(255,215,0,0.2);
        }

        .notification-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            margin-bottom: 10px;
            background: #2a2f3a;
            border-radius: 20px;
            transition: all 0.3s;
            cursor: pointer;
            border-left: 4px solid transparent;
            position: relative;
        }

        .notification-item.unread {
            background: linear-gradient(135deg, #2a2f3a, #2a1a2a);
            border-left-color: #ffd700;
            box-shadow: 0 0 20px rgba(255,215,0,0.1);
        }

        .notification-item:hover {
            transform: translateX(5px);
            background: #3a404b;
        }

        .notification-item.selected {
            background: #3a404b;
            border: 2px solid #ffd700;
            transform: scale(1.02);
        }

        .notification-checkbox {
            width: 24px;
            height: 24px;
            border: 2px solid #8e9aaf;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            background: #1a1e24;
        }

        .notification-checkbox.checked {
            background: #ffd700;
            border-color: #ffd700;
        }

        .notification-checkbox.checked::after {
            content: '✓';
            color: #000;
            font-weight: bold;
        }

        .notification-icon {
            width: 50px;
            height: 50px;
            background: #1a1e24;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .notification-content {
            flex: 1;
        }

        .notification-title {
            font-weight: 600;
            color: #ffd700;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .notification-message {
            color: #8e9aaf;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .notification-meta {
            display: flex;
            gap: 15px;
            font-size: 11px;
        }

        .notification-time {
            color: #5a6a7a;
        }

        .notification-amount {
            color: #44ff44;
            font-weight: 600;
        }

        .notification-type {
            color: #ffd700;
            font-size: 10px;
            padding: 3px 10px;
            border-radius: 20px;
            background: rgba(255,215,0,0.1);
            border: 1px solid rgba(255,215,0,0.3);
        }

        .notification-type.deposit {
            background: rgba(68,255,68,0.1);
            color: #44ff44;
            border-color: #44ff44;
        }

        .notification-type.withdrawal {
            background: rgba(255,68,68,0.1);
            color: #ff4444;
            border-color: #ff4444;
        }

        .notification-type.referral {
            background: rgba(255,170,0,0.1);
            color: #ffaa00;
            border-color: #ffaa00;
        }

        .notification-type.user {
            background: rgba(100,150,255,0.1);
            color: #6496ff;
            border-color: #6496ff;
        }

        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #8e9aaf;
        }

        .empty-icon {
            font-size: 60px;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .empty-title {
            color: #ffd700;
            font-size: 20px;
            margin-bottom: 10px;
        }

        .loading {
            text-align: center;
            padding: 30px;
            color: #ffd700;
        }

        .loading::after {
            content: '...';
            animation: dots 1.5s steps(4, end) infinite;
        }

        @keyframes dots {
            0%, 20% { content: '.'; }
            40% { content: '..'; }
            60%, 100% { content: '...'; }
        }
        
        @keyframes slideIn {
            from { transform: translateY(-20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        @keyframes slideOut {
            from { transform: translateX(0); opacity: 1; }
            to { transform: translateX(100%); opacity: 0; }
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255,215,0,0.4); }
            70% { box-shadow: 0 0 0 10px rgba(255,215,0,0); }
            100% { box-shadow: 0 0 0 0 rgba(255,215,0,0); }
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.8);
            align-items: center;
            justify-content: center;
            z-index: 10000;
        }
        .modal.show {
            display: flex;
        }
        .modal-content {
            background: #1a1e24;
            border-radius: 30px;
            padding: 30px;
            width: 90%;
            max-width: 400px;
            border: 2px solid #ff4444;
            text-align: center;
        }
        .modal-content h2 {
            color: #ff4444;
            font-size: 24px;
            margin-bottom: 20px;
        }
        .modal-content p {
            color: #8e9aaf;
            margin-bottom: 30px;
        }
        .modal-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
        }
        .modal-btn {
            padding: 12px 30px;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
        }
        .modal-btn.confirm {
            background: #ff4444;
            color: white;
        }
        .modal-btn.confirm:hover {
            background: #ff6666;
            transform: translateY(-2px);
        }
        .modal-btn.cancel {
            background: #2a2f3a;
            color: white;
        }
        .modal-btn.cancel:hover {
            background: #3a404b;
        }
    </style>
</head>
<body>
    <!-- Confirmation Modal -->
    <div class="modal" id="confirmModal">
        <div class="modal-content">
            <h2 id="modalTitle">⚠️ Confirm Delete</h2>
            <p id="modalMessage">Are you sure you want to delete all notifications?</p>
            <div class="modal-buttons">
                <button class="modal-btn confirm" id="confirmBtn" onclick="executeDelete()">DELETE</button>
                <button class="modal-btn cancel" onclick="hideModal()">CANCEL</button>
            </div>
        </div>
    </div>

    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>
                <span>🔔</span> NOTIFICATIONS
                <span id="unreadCount">(<?php echo $unread_count; ?> unread)</span>
            </h1>
            <div class="header-actions">
                <button class="mark-read-btn" onclick="markAllRead()" id="markReadBtn">
                    <span>✓</span> MARK ALL READ
                </button>
                <button class="delete-btn" onclick="showDeleteConfirm()" id="deleteAllBtn">
                    <span>🗑️</span> DELETE ALL
                </button>
                <a href="index.php" class="back-btn">
                    <span>←</span> BACK
                </a>
            </div>
        </div>

        <!-- Selection Bar -->
        <div class="selection-bar" id="selectionBar">
            <div class="selection-info">
                <span class="selection-count" id="selectedCount">0</span>
                <span>notifications selected</span>
            </div>
            <div class="selection-actions">
                <button class="selection-btn delete" onclick="deleteSelected()">Delete Selected</button>
                <button class="selection-btn cancel" onclick="clearSelection()">Cancel</button>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value" id="totalCount"><?php echo count($notifications); ?></div>
                <div class="stat-label">TOTAL</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" id="unreadStat"><?php echo $unread_count; ?></div>
                <div class="stat-label">UNREAD</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" id="todayCount">
                    <?php 
                    $today = array_filter($notifications, function($n) {
                        return date('Y-m-d', strtotime($n['created_at'])) == date('Y-m-d');
                    });
                    echo count($today);
                    ?>
                </div>
                <div class="stat-label">TODAY</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" id="oldCount">
                    <?php 
                    $old = array_filter($notifications, function($n) {
                        return date('Y-m-d', strtotime($n['created_at'])) < date('Y-m-d', strtotime('-7 days'));
                    });
                    echo count($old);
                    ?>
                </div>
                <div class="stat-label">OLDER THAN 7 DAYS</div>
            </div>
        </div>

        <!-- Notifications List -->
        <div class="notifications-list" id="notificationsList">
            <?php if (empty($notifications)): ?>
                <div class="empty-state">
                    <div class="empty-icon">🔔</div>
                    <div class="empty-title">No Notifications</div>
                    <div class="empty-message">When events happen, they'll appear here</div>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $notif): ?>
                <div class="notification-item <?php echo $notif['is_read'] ? '' : 'unread'; ?>" data-id="<?php echo $notif['id']; ?>" onclick="toggleSelect(<?php echo $notif['id']; ?>, event)">
                    <div class="notification-checkbox" id="checkbox-<?php echo $notif['id']; ?>" onclick="toggleSelect(<?php echo $notif['id']; ?>, event); event.stopPropagation();"></div>
                    <div class="notification-icon">
                        <?php
                        switch($notif['type']) {
                            case 'new_user':
                                echo '👤';
                                break;
                            case 'new_referral':
                                echo '👥';
                                break;
                            case 'referral_qualified':
                                echo '💰';
                                break;
                            case 'referral_paid':
                                echo '✅';
                                break;
                            case 'new_deposit':
                                echo '💰';
                                break;
                            case 'withdrawal_request':
                                echo '💸';
                                break;
                            case 'withdrawal_processed':
                                echo '💸';
                                break;
                            case 'big_bet':
                                echo '🎲';
                                break;
                            case 'big_win':
                                echo '🏆';
                                break;
                            default:
                                echo '🔔';
                        }
                        ?>
                    </div>
                    <div class="notification-content" onclick="markRead(<?php echo $notif['id']; ?>)">
                        <div class="notification-title">
                            <?php echo htmlspecialchars($notif['title']); ?>
                            <span class="notification-type <?php 
                                echo strpos($notif['type'], 'deposit') !== false ? 'deposit' : 
                                    (strpos($notif['type'], 'withdrawal') !== false ? 'withdrawal' : 
                                    (strpos($notif['type'], 'referral') !== false ? 'referral' : 
                                    (strpos($notif['type'], 'user') !== false ? 'user' : ''))); 
                            ?>">
                                <?php echo str_replace('_', ' ', $notif['type']); ?>
                            </span>
                        </div>
                        <div class="notification-message">
                            <?php echo htmlspecialchars($notif['message']); ?>
                        </div>
                        <div class="notification-meta">
                            <span class="notification-time">
                                <?php echo date('d M Y H:i', strtotime($notif['created_at'])); ?>
                            </span>
                            <?php if ($notif['amount']): ?>
                            <span class="notification-amount">
                                KES <?php echo number_format($notif['amount'], 2); ?>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        let selectedNotifications = new Set();
        let deleteAction = 'all'; // 'all' or 'selected'
        let deleteIds = [];

        // Toggle notification selection
        function toggleSelect(id, event) {
            event.stopPropagation();
            const checkbox = document.getElementById('checkbox-' + id);
            const item = document.querySelector(`.notification-item[data-id="${id}"]`);
            
            if (selectedNotifications.has(id)) {
                selectedNotifications.delete(id);
                checkbox.classList.remove('checked');
                item.classList.remove('selected');
            } else {
                selectedNotifications.add(id);
                checkbox.classList.add('checked');
                item.classList.add('selected');
            }
            
            updateSelectionBar();
        }

        // Update selection bar
        function updateSelectionBar() {
            const bar = document.getElementById('selectionBar');
            const countSpan = document.getElementById('selectedCount');
            const count = selectedNotifications.size;
            
            if (count > 0) {
                countSpan.textContent = count;
                bar.classList.add('show');
            } else {
                bar.classList.remove('show');
            }
        }

        // Clear selection
        function clearSelection() {
            selectedNotifications.forEach(id => {
                const checkbox = document.getElementById('checkbox-' + id);
                const item = document.querySelector(`.notification-item[data-id="${id}"]`);
                if (checkbox) {
                    checkbox.classList.remove('checked');
                }
                if (item) {
                    item.classList.remove('selected');
                }
            });
            selectedNotifications.clear();
            updateSelectionBar();
        }

        // Show delete confirmation modal
        function showDeleteConfirm() {
            deleteAction = 'all';
            document.getElementById('modalTitle').textContent = '⚠️ Delete All Notifications';
            document.getElementById('modalMessage').textContent = 'Are you sure you want to delete ALL notifications? This action cannot be undone.';
            document.getElementById('confirmModal').classList.add('show');
        }

        // Delete selected notifications
        function deleteSelected() {
            if (selectedNotifications.size === 0) return;
            
            deleteAction = 'selected';
            deleteIds = Array.from(selectedNotifications);
            document.getElementById('modalTitle').textContent = '⚠️ Delete Selected';
            document.getElementById('modalMessage').textContent = `Are you sure you want to delete ${selectedNotifications.size} notification${selectedNotifications.size > 1 ? 's' : ''}?`;
            document.getElementById('confirmModal').classList.add('show');
        }

        // Execute delete
        function executeDelete() {
            hideModal();
            
            if (deleteAction === 'all') {
                deleteAllNotifications();
            } else {
                deleteSelectedNotifications();
            }
        }

        // Delete all notifications
        function deleteAllNotifications() {
            fetch('notifications.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'action=delete_all'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Failed to delete notifications');
                }
            });
        }

        // Delete selected notifications
        function deleteSelectedNotifications() {
            if (deleteIds.length === 0) return;
            
            fetch('notifications.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'action=delete_selected&ids=' + deleteIds.join(',')
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Failed to delete selected notifications');
                }
            });
        }

        // Hide modal
        function hideModal() {
            document.getElementById('confirmModal').classList.remove('show');
        }

        // Mark single notification as read
        function markRead(id) {
            fetch('notifications.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'action=mark_read&id=' + id
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const item = document.querySelector(`.notification-item[data-id="${id}"]`);
                    if (item) {
                        item.classList.remove('unread');
                    }
                    updateCounts();
                }
            });
        }

        // Mark all as read
        function markAllRead() {
            if (!confirm('Mark all notifications as read?')) return;
            
            fetch('notifications.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'action=mark_all_read'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.querySelectorAll('.notification-item').forEach(item => {
                        item.classList.remove('unread');
                    });
                    updateCounts();
                }
            });
        }

        // Update counts
        function updateCounts() {
            const unreadItems = document.querySelectorAll('.notification-item.unread').length;
            const totalItems = document.querySelectorAll('.notification-item').length;
            
            document.getElementById('unreadCount').textContent = '(' + unreadItems + ' unread)';
            document.getElementById('unreadStat').textContent = unreadItems;
            
            // Highlight if any unread
            if (unreadItems > 0) {
                document.querySelector('.mark-read-btn').style.animation = 'pulse 2s infinite';
            } else {
                document.querySelector('.mark-read-btn').style.animation = 'none';
            }
        }

        // Auto-refresh every 30 seconds
        setInterval(() => {
            location.reload();
        }, 30000);

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            updateCounts();
        });
    </script>
</body>
</html>