<?php
// api/get_notifications.php - COMPLETE FIXED VERSION
// Handles AJAX requests for notifications with proper link conversion

session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit();
}

require_once '../includes/init.php';

$user_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? 'list';

try {
    $pdo = getDBConnection();
    
    if ($action === 'list') {
        // Get notifications with proper ordering - unread first, then by date
        $sql = "SELECT id, title, message, type, link, created_at, is_read 
                FROM notifications 
                WHERE user_id = :user_id 
                ORDER BY is_read ASC, created_at DESC 
                LIMIT 30";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $user_id]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format dates and fix links based on user type
        foreach ($notifications as &$notif) {
            $notif['time_ago'] = timeAgo($notif['created_at']);
            $notif['created_at_formatted'] = date('M d, Y h:i A', strtotime($notif['created_at']));
            
            // ============================================
            // FIX LINKS - Convert admin_feedback.php to view_feedback.php
            // ============================================
            if (!empty($notif['link'])) {
                // Convert any admin_feedback.php links to view_feedback.php
                if (strpos($notif['link'], 'admin_feedback.php') !== false) {
                    $notif['link'] = str_replace('admin_feedback.php', 'view_feedback.php', $notif['link']);
                    error_log("Converted link from admin_feedback.php to view_feedback.php: " . $notif['link']);
                }
                
                // For feedback/complaint notifications, ensure link points to view_feedback.php with correct ID
                if ((strpos($notif['title'], 'Feedback') !== false || 
                     strpos($notif['title'], 'Complaint') !== false) && 
                    strpos($notif['link'], 'view_feedback.php') === false &&
                    strpos($notif['link'], 'id=') !== false) {
                    
                    // Extract the ID and create proper link
                    preg_match('/id=(\d+)/', $notif['link'], $matches);
                    if (isset($matches[1])) {
                        $notif['link'] = "view_feedback.php?id=" . $matches[1];
                        error_log("Created proper view_feedback.php link for notification ID {$notif['id']}");
                    }
                }
                
                // For report notifications, ensure link points to the correct page with anchor
                if (strpos($notif['title'], 'Report') !== false) {
                    if (strpos($notif['link'], 'admin_submit_report.php') === false && 
                        strpos($notif['link'], 'director_review_report.php') === false) {
                        $notif['link'] = "admin_submit_report.php#my-submissions";
                    }
                }
                
                // For welcome notifications without proper link
                if (strpos($notif['title'], 'Welcome') !== false && empty($notif['link'])) {
                    $notif['link'] = "user_dashboard.php";
                }
                
                // Ensure the link doesn't have double slashes
                $notif['link'] = ltrim($notif['link'], '/');
            }
        }
        
        // Get unread count
        $count_sql = "SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = false";
        $count_stmt = $pdo->prepare($count_sql);
        $count_stmt->execute([':user_id' => $user_id]);
        $unread_count = (int)$count_stmt->fetchColumn();
        
        echo json_encode([
            'success' => true,
            'notifications' => $notifications,
            'unread_count' => $unread_count
        ]);
        
    } elseif ($action === 'mark_read') {
        $notification_id = $_GET['id'] ?? 0;
        
        if ($notification_id > 0) {
            $sql = "UPDATE notifications SET is_read = true, read_at = CURRENT_TIMESTAMP 
                    WHERE id = :id AND user_id = :user_id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':id' => $notification_id, ':user_id' => $user_id]);
            
            echo json_encode(['success' => true, 'message' => 'Marked as read']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid notification ID']);
        }
        
    } elseif ($action === 'mark_all_read') {
        $sql = "UPDATE notifications SET is_read = true, read_at = CURRENT_TIMESTAMP 
                WHERE user_id = :user_id AND is_read = false";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $user_id]);
        
        $affected = $stmt->rowCount();
        echo json_encode(['success' => true, 'message' => "$affected notifications marked as read"]);
        
    } elseif ($action === 'count') {
        $sql = "SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = false";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':user_id' => $user_id]);
        
        echo json_encode(['success' => true, 'unread_count' => (int)$stmt->fetchColumn()]);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    error_log("Notification API error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

/**
 * Convert timestamp to human readable time ago
 */
function timeAgo($datetime) {
    $timestamp = strtotime($datetime);
    $diff = time() - $timestamp;
    
    if ($diff < 60) {
        return $diff . ' second' . ($diff != 1 ? 's' : '') . ' ago';
    } elseif ($diff < 3600) {
        $minutes = floor($diff / 60);
        return $minutes . ' minute' . ($minutes != 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours != 1 ? 's' : '') . ' ago';
    } elseif ($diff < 2592000) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days != 1 ? 's' : '') . ' ago';
    } else {
        return date('M d, Y', $timestamp);
    }
}
?>