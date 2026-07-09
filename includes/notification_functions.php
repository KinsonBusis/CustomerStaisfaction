<?php
// includes/notification_functions.php - COMPLETE WORKING VERSION WITH CAMPUS DIRECTOR NOTIFICATIONS
// Handles all notification creation and management

// Guard clause to prevent redeclaration
if (function_exists('getUnreadNotifications')) {
    return;
}

require_once __DIR__ . '/../config/database.php';

// ============================================
// CORE NOTIFICATION FUNCTIONS
// ============================================

/**
 * Get unread notifications for a user
 */
function getUnreadNotifications($user_id) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT * FROM notifications 
                WHERE user_id = ? AND is_read = false 
                ORDER BY created_at DESC LIMIT 20";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting unread notifications: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all notifications for a user
 */
function getUserNotifications($user_id, $limit = 20) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT * FROM notifications 
                WHERE user_id = ? 
                ORDER BY created_at DESC 
                LIMIT ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting user notifications: " . $e->getMessage());
        return [];
    }
}

/**
 * Create a new notification
 */
function createNotification($user_id, $title, $message, $type = 'info', $link = null) {
    try {
        $pdo = getDBConnection();
        
        $sql = "INSERT INTO notifications (user_id, title, message, type, link, created_at, is_read) 
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP, false)";
        $stmt = $pdo->prepare($sql);
        $success = $stmt->execute([$user_id, $title, $message, $type, $link]);
        
        if ($success) {
            error_log("✅ Notification created for user {$user_id}: {$title} - Link: {$link}");
        } else {
            error_log("❌ Failed to create notification for user {$user_id}");
        }
        
        return $success;
    } catch (Exception $e) {
        error_log("Error creating notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Mark notification as read
 */
function markNotificationAsRead($notification_id, $user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "UPDATE notifications SET is_read = true, read_at = CURRENT_TIMESTAMP 
                WHERE id = ? AND user_id = ?";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$notification_id, $user_id]);
    } catch (Exception $e) {
        error_log("Error marking notification as read: " . $e->getMessage());
        return false;
    }
}

/**
 * Mark all notifications as read for a user
 */
function markAllNotificationsAsRead($user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "UPDATE notifications SET is_read = true, read_at = CURRENT_TIMESTAMP 
                WHERE user_id = ? AND is_read = false";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$user_id]);
    } catch (Exception $e) {
        error_log("Error marking all notifications as read: " . $e->getMessage());
        return false;
    }
}

/**
 * Delete a notification
 */
function deleteNotification($notification_id, $user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "DELETE FROM notifications WHERE id = ? AND user_id = ?";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$notification_id, $user_id]);
    } catch (Exception $e) {
        error_log("Error deleting notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Get unread notification count for a user
 */
function getUnreadNotificationCount($user_id) {
    try {
        $pdo = getDBConnection();
        
        $check = $pdo->query("SELECT to_regclass('public.notifications')");
        if (!$check || !$check->fetchColumn()) {
            return 0;
        }
        
        $sql = "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = false";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id]);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        error_log("Error getting unread notification count: " . $e->getMessage());
        return 0;
    }
}

/**
 * Helper: Get user account type
 */
function getUserAccountType($user_id) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT account_type FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result['account_type'] : 'user';
    } catch (Exception $e) {
        return 'user';
    }
}

/**
 * Get office ID from feedback submission data
 */
function getOfficeIdFromFeedback($feedback_id) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT office_id, unit_office, place_of_incident 
                FROM feedback 
                WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$feedback_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && $result['office_id']) {
            return (int)$result['office_id'];
        }
        
        // Try to find office by name if office_id is null
        if ($result && !empty($result['unit_office'])) {
            $office_sql = "SELECT id FROM offices WHERE office_name ILIKE ?";
            $office_stmt = $pdo->prepare($office_sql);
            $office_stmt->execute(['%' . $result['unit_office'] . '%']);
            $office = $office_stmt->fetch(PDO::FETCH_ASSOC);
            if ($office) {
                return (int)$office['id'];
            }
        }
        
        if ($result && !empty($result['place_of_incident'])) {
            $office_sql = "SELECT id FROM offices WHERE office_name ILIKE ?";
            $office_stmt = $pdo->prepare($office_sql);
            $office_stmt->execute(['%' . $result['place_of_incident'] . '%']);
            $office = $office_stmt->fetch(PDO::FETCH_ASSOC);
            if ($office) {
                return (int)$office['id'];
            }
        }
        
        return null;
    } catch (Exception $e) {
        error_log("Error getting office ID from feedback: " . $e->getMessage());
        return null;
    }
}

// ============================================
// FEEDBACK NOTIFICATION FUNCTIONS
// ============================================

/**
 * Send notification to office staff when feedback is submitted for their office
 */
function sendNewFeedbackToOfficeStaff($feedback_id, $feedback_type, $submitter_name, $office_id, $additional_info = '') {
    try {
        $pdo = getDBConnection();
        
        // Get all faculty/staff members for this office
        $staff_sql = "SELECT id, full_name, email 
                      FROM users 
                      WHERE office_id = :office_id 
                      AND account_type IN ('faculty', 'staff') 
                      AND is_active = true";
        
        $staff_stmt = $pdo->prepare($staff_sql);
        $staff_stmt->execute([':office_id' => $office_id]);
        $staff_members = $staff_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($staff_members)) {
            error_log("No faculty/staff found for office ID: $office_id to notify about feedback #$feedback_id");
            return false;
        }
        
        $type_label = $feedback_type === 'satisfaction' ? 'Satisfaction Feedback' : 'Complaint';
        $icon = $feedback_type === 'satisfaction' ? '📊' : '⚠️';
        
        $title = "{$icon} New {$type_label} for Your Office";
        
        $display_name = ($submitter_name === 'Anonymous User' || strpos($submitter_name, 'Anonymous') !== false) 
            ? 'Someone' 
            : $submitter_name;
        
        $message = "{$display_name} submitted new {$type_label} for your office.";
        
        if ($additional_info) {
            $message .= " " . $additional_info;
        }
        
        // Get office name for better context
        $office_sql = "SELECT office_name FROM offices WHERE id = ?";
        $office_stmt = $pdo->prepare($office_sql);
        $office_stmt->execute([$office_id]);
        $office_name = $office_stmt->fetchColumn();
        
        if ($office_name) {
            $message .= " | Office: " . $office_name;
        }
        
        // Link to view feedback
        $link = "view_feedback.php?id=" . $feedback_id;
        
        $success = true;
        $notified_count = 0;
        
        foreach ($staff_members as $staff) {
            $sql = "INSERT INTO notifications (user_id, title, message, type, link, created_at, is_read) 
                    VALUES (?, ?, ?, 'info', ?, CURRENT_TIMESTAMP, false)";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$staff['id'], $title, $message, $link])) {
                $notified_count++;
                error_log("✅ Notification sent to staff: {$staff['full_name']} (ID: {$staff['id']}) for feedback #{$feedback_id}");
            } else {
                $success = false;
                error_log("❌ Failed to create notification for staff ID: {$staff['id']}");
            }
        }
        
        error_log("✅ Notification sent to {$notified_count} staff members for office ID: $office_id about new {$type_label} #{$feedback_id}");
        return $success;
        
    } catch (Exception $e) {
        error_log("❌ Error sending office staff notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Send notification when new feedback is submitted - MAIN FUNCTION
 * This ensures admins get real-time notifications
 */
function sendNewFeedbackNotification($feedback_id, $feedback_type, $submitter_name, $additional_info = '') {
    try {
        $pdo = getDBConnection();
        
        $type_label = $feedback_type === 'satisfaction' ? 'Satisfaction Feedback' : 'Complaint';
        $icon = $feedback_type === 'satisfaction' ? '📊' : '⚠️';
        
        $title = "{$icon} New {$type_label} Submitted";
        
        // Create a detailed message
        $message = "{$submitter_name} submitted new {$type_label}. ID: #" . str_pad($feedback_id, 4, '0', STR_PAD_LEFT);
        
        if ($additional_info) {
            $message .= $additional_info;
        }
        
        // Add office info if available
        try {
            $office_sql = "SELECT COALESCE(o.office_name, f.unit_office, f.place_of_incident) as office_name
                          FROM feedback f
                          LEFT JOIN offices o ON f.office_id = o.id
                          WHERE f.id = ?";
            $office_stmt = $pdo->prepare($office_sql);
            $office_stmt->execute([$feedback_id]);
            $office_data = $office_stmt->fetch(PDO::FETCH_ASSOC);
            if ($office_data && $office_data['office_name']) {
                $message .= " | Office: " . $office_data['office_name'];
            }
        } catch (Exception $e) {
            // Ignore office lookup errors
        }
        
        // CORRECT LINK: Use view_feedback.php
        $link = "view_feedback.php?id=" . $feedback_id;
        
        // Get all admins and directors
        $admin_sql = "SELECT id FROM users WHERE account_type IN ('admin', 'director') AND is_active = true";
        $admin_stmt = $pdo->query($admin_sql);
        $admins = $admin_stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($admins)) {
            error_log("⚠️ No admins found to notify about new feedback #$feedback_id");
            return false;
        }
        
        $success = true;
        $notified_count = 0;
        
        foreach ($admins as $admin_id) {
            // Create notification with type = 'info' for new feedback
            $sql = "INSERT INTO notifications (user_id, title, message, type, link, created_at, is_read) 
                    VALUES (?, ?, ?, 'info', ?, CURRENT_TIMESTAMP, false)";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$admin_id, $title, $message, $link])) {
                $notified_count++;
            } else {
                $success = false;
                error_log("❌ Failed to create notification for admin ID: $admin_id");
            }
        }
        
        error_log("✅ Notification sent to {$notified_count} admins about new {$type_label} #{$feedback_id}");
        return $success;
        
    } catch (Exception $e) {
        error_log("❌ Error sending new feedback notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Send notification when feedback status is updated
 * Notifies the original submitter
 */
function notifyFeedbackStatusUpdate($feedback_id, $feedback_type, $old_status, $new_status, $updated_by_name = null) {
    try {
        $pdo = getDBConnection();
        
        // Get the feedback owner (user who submitted it)
        $sql = "SELECT f.user_id, u.full_name as owner_name, f.is_anonymous, f.feedback_type
                FROM feedback f
                LEFT JOIN users u ON f.user_id = u.id
                WHERE f.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$feedback_id]);
        $feedback = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$feedback || !$feedback['user_id']) {
            return false;
        }
        
        // Don't notify if anonymous user
        $is_anonymous = isset($feedback['is_anonymous']) && 
                       ($feedback['is_anonymous'] === true || $feedback['is_anonymous'] == '1' || $feedback['is_anonymous'] == 1);
        
        if ($is_anonymous) {
            error_log("Not notifying anonymous user about status update for feedback #$feedback_id");
            return true;
        }
        
        $type_label = $feedback_type === 'satisfaction' ? 'Feedback' : 'Complaint';
        $status_labels = [
            'pending' => 'Pending Review',
            'reviewed' => 'Reviewed',
            'resolved' => 'Resolved',
            'approved' => 'Approved',
            'rejected' => 'Rejected'
        ];
        
        $old_label = $status_labels[$old_status] ?? ucfirst($old_status);
        $new_label = $status_labels[$new_status] ?? ucfirst($new_status);
        
        $title = "Your {$type_label} Status Updated";
        $message = "Your {$type_label} (#" . str_pad($feedback_id, 4, '0', STR_PAD_LEFT) . ") has been updated from '{$old_label}' to '{$new_label}'.";
        
        if ($updated_by_name) {
            $message .= " Updated by: {$updated_by_name}.";
        }
        
        // Use view_feedback.php for both admin and regular users
        $link = "view_feedback.php?id=" . $feedback_id;
        
        $result = createNotification($feedback['user_id'], $title, $message, 'success', $link);
        error_log("Status update notification for user {$feedback['user_id']}: " . ($result ? "Success" : "Failed"));
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Error sending feedback status update notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Send notification to Campus Director when report is APPROVED by QA Director
 * This function is called only when status is 'approved'
 */
function sendCampusDirectorApprovalNotification($report_id, $report_title, $submitted_by, $remarks = null) {
    try {
        $pdo = getDBConnection();
        
        // Get Campus Director user(s) - account_type = 'campus_director'
        $director_sql = "SELECT id, full_name, email 
                         FROM users 
                         WHERE account_type = 'campus_director' 
                         AND is_active = true";
        $director_stmt = $pdo->prepare($director_sql);
        $director_stmt->execute();
        $directors = $director_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($directors)) {
            error_log("No Campus Director found to notify about report #$report_id");
            return false;
        }
        
        $title = "✅ Report Approved: {$report_title}";
        $message = "QA Director has APPROVED the report '{$report_title}' submitted by {$submitted_by}.";
        
        if ($remarks) {
            $message .= " Remarks: " . substr($remarks, 0, 200);
        }
        
        $link = "view_report.php?id=" . $report_id;
        
        $success = true;
        $notified_count = 0;
        
        foreach ($directors as $director) {
            $sql = "INSERT INTO notifications (user_id, title, message, type, link, created_at, is_read) 
                    VALUES (?, ?, ?, 'success', ?, CURRENT_TIMESTAMP, false)";
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute([$director['id'], $title, $message, $link])) {
                $notified_count++;
                error_log("✅ Approval notification sent to Campus Director: {$director['full_name']} (ID: {$director['id']}) for report #{$report_id}");
            } else {
                $success = false;
                error_log("❌ Failed to create approval notification for Campus Director ID: {$director['id']}");
            }
        }
        
        error_log("✅ Approval notification sent to {$notified_count} Campus Director(s) about report #{$report_id}");
        return $success;
        
    } catch (Exception $e) {
        error_log("❌ Error sending Campus Director approval notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Send report status notification to submitter
 */
function sendReportStatusNotification($user_id, $report_title, $status, $remarks = null, $report_id = null) {
    try {
        $status_label = $status === 'approved' ? 'approved' : 'disapproved';
        $icon = $status === 'approved' ? '✅' : '❌';
        $type = $status === 'approved' ? 'success' : 'danger';
        
        $title = "{$icon} Report {$status_label}: {$report_title}";
        $message = "Your report '{$report_title}' has been {$status_label} by the QA Director.";
        
        if ($remarks) {
            $message .= "\n\nRemarks: " . $remarks;
        }
        
        $link = $report_id ? "admin_submit_report.php#my-submissions" : "admin_submit_report.php";
        
        return createNotification($user_id, $title, $message, $type, $link);
        
    } catch (Exception $e) {
        error_log("Error sending report status notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Notify admins when a new report is submitted
 */
function notifyAdminsNewReport($report_id, $report_title, $submitter_name) {
    try {
        $pdo = getDBConnection();
        
        $title = "📋 New Report Submitted";
        $message = "{$submitter_name} submitted a new report: '{$report_title}' for review.";
        $link = "director_review_report.php?id=" . $report_id;
        
        // Get all directors and admins
        $admin_sql = "SELECT id FROM users WHERE account_type IN ('admin', 'director') AND is_active = true";
        $admin_stmt = $pdo->query($admin_sql);
        $admins = $admin_stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($admins)) {
            return false;
        }
        
        $success = true;
        foreach ($admins as $admin_id) {
            if (!createNotification($admin_id, $title, $message, 'warning', $link)) {
                $success = false;
            }
        }
        
        error_log("Report notification sent to " . count($admins) . " admins");
        return $success;
        
    } catch (Exception $e) {
        error_log("Error notifying admins about new report: " . $e->getMessage());
        return false;
    }
}

// ============================================
// USER NOTIFICATION FUNCTIONS
// ============================================

/**
 * Send a welcome notification to new users
 */
function sendWelcomeNotification($user_id, $user_name) {
    $title = "Welcome to BISU Feedback System!";
    $message = "Welcome {$user_name}! Thank you for joining our feedback system. Your feedback helps us improve our services at BISU Candijay Campus.";
    $link = "user_dashboard.php";
    
    return createNotification($user_id, $title, $message, 'success', $link);
}

/**
 * Send notification when feedback is approved/rejected
 */
function sendFeedbackModerationNotification($user_id, $feedback_id, $feedback_type, $action, $remarks = null) {
    $title = "Feedback " . ucfirst($action);
    
    $action_text = $action === 'approved' ? 'approved' : 'rejected';
    $type = $action === 'approved' ? 'success' : 'danger';
    
    $message = "Your {$feedback_type} feedback (#" . str_pad($feedback_id, 4, '0', STR_PAD_LEFT) . ") has been {$action_text}.";
    
    if ($remarks) {
        $message .= "\n\nRemarks: " . $remarks;
    }
    
    $link = "view_feedback.php?id=" . $feedback_id;
    
    return createNotification($user_id, $title, $message, $type, $link);
}

// ============================================
// MAINTENANCE FUNCTIONS
// ============================================

/**
 * Clean up old notifications (older than 30 days)
 */
function cleanupOldNotifications() {
    try {
        $pdo = getDBConnection();
        $sql = "DELETE FROM notifications WHERE created_at < (CURRENT_TIMESTAMP - INTERVAL '30 days')";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $deleted = $stmt->rowCount();
        error_log("Cleaned up {$deleted} old notifications");
        return $deleted;
    } catch (Exception $e) {
        error_log("Error cleaning up old notifications: " . $e->getMessage());
        return 0;
    }
}

/**
 * Get notification by ID
 */
function getNotificationById($notification_id, $user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "SELECT * FROM notifications WHERE id = ? AND user_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$notification_id, $user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting notification by ID: " . $e->getMessage());
        return null;
    }
}

/**
 * Get recent notifications for a user with pagination
 */
function getRecentNotifications($user_id, $limit = 10, $offset = 0) {
    try {
        $pdo = getDBConnection();
        $sql = "SELECT * FROM notifications 
                WHERE user_id = ? 
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id, $limit, $offset]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting recent notifications: " . $e->getMessage());
        return [];
    }
}

/**
 * Bulk create notifications for multiple users
 */
function bulkCreateNotifications($user_ids, $title, $message, $type = 'info', $link = null) {
    if (empty($user_ids)) {
        return false;
    }
    
    try {
        $pdo = getDBConnection();
        $success = true;
        
        foreach ($user_ids as $user_id) {
            if (!createNotification($user_id, $title, $message, $type, $link)) {
                $success = false;
            }
        }
        
        return $success;
    } catch (Exception $e) {
        error_log("Error in bulkCreateNotifications: " . $e->getMessage());
        return false;
    }
}

/**
 * Get notifications by type for a user
 */
function getNotificationsByType($user_id, $type, $limit = 20) {
    try {
        $pdo = getDBConnection();
        $sql = "SELECT * FROM notifications 
                WHERE user_id = ? AND type = ? 
                ORDER BY created_at DESC 
                LIMIT ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id, $type, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting notifications by type: " . $e->getMessage());
        return [];
    }
}

/**
 * Get unread notifications count grouped by type
 */
function getUnreadCountByType($user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "SELECT type, COUNT(*) as count 
                FROM notifications 
                WHERE user_id = ? AND is_read = false 
                GROUP BY type";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $counts = ['info' => 0, 'success' => 0, 'warning' => 0, 'danger' => 0];
        foreach ($results as $row) {
            if (isset($counts[$row['type']])) {
                $counts[$row['type']] = (int)$row['count'];
            }
        }
        
        return $counts;
    } catch (Exception $e) {
        error_log("Error getting unread count by type: " . $e->getMessage());
        return ['info' => 0, 'success' => 0, 'warning' => 0, 'danger' => 0];
    }
}

// ============================================
// SYSTEM NOTIFICATION FUNCTIONS
// ============================================

/**
 * Send system maintenance notification to all users
 */
function notifySystemMaintenance($message, $maintenance_start, $maintenance_end) {
    try {
        $pdo = getDBConnection();
        
        $title = "System Maintenance Notice";
        $full_message = "{$message}\n\nMaintenance Period: " . date('F j, Y g:i A', strtotime($maintenance_start)) . 
                        " to " . date('F j, Y g:i A', strtotime($maintenance_end));
        
        // Get all active users
        $sql = "SELECT id FROM users WHERE is_active = true";
        $stmt = $pdo->query($sql);
        $users = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $success = true;
        foreach ($users as $user_id) {
            if (!createNotification($user_id, $title, $full_message, 'warning', null)) {
                $success = false;
            }
        }
        
        error_log("System maintenance notification sent to " . count($users) . " users");
        return $success;
        
    } catch (Exception $e) {
        error_log("Error sending system maintenance notification: " . $e->getMessage());
        return false;
    }
}

/**
 * Send notification to office members
 */
function notifyOfficeMembers($office_id, $title, $message, $type = 'info', $link = null) {
    try {
        $pdo = getDBConnection();
        
        // Get all active users in this office
        $sql = "SELECT id FROM users WHERE office_id = ? AND is_active = true";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$office_id]);
        $users = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($users)) {
            return true; // No users to notify
        }
        
        $success = true;
        foreach ($users as $user_id) {
            if (!createNotification($user_id, $title, $message, $type, $link)) {
                $success = false;
            }
        }
        
        error_log("Office notification sent to " . count($users) . " members of office ID: $office_id");
        return $success;
        
    } catch (Exception $e) {
        error_log("Error notifying office members: " . $e->getMessage());
        return false;
    }
}

/**
 * Get all active users (for system-wide notifications)
 */
function getAllActiveUsers() {
    try {
        $pdo = getDBConnection();
        $sql = "SELECT id FROM users WHERE is_active = true";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        error_log("Error getting all active users: " . $e->getMessage());
        return [];
    }
}
?>