<?php
// update_feedback_status.php - UPDATED for new schema with satisfaction_details and complaint_details
session_start();
require_once 'includes/auth_functions.php';
require_once 'includes/feedback_functions.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['account_type'] !== 'admin') {
    header("Location: login.php");
    exit();
}

if (isset($_GET['id']) && isset($_GET['status'])) {
    $id = intval($_GET['id']);
    $status = $_GET['status'];
    $remarks = $_GET['remarks'] ?? '';
    
    // Validate status
    $allowed_statuses = ['pending', 'reviewed', 'resolved', 'rejected'];
    if (!in_array($status, $allowed_statuses)) {
        header("Location: admin_dashboard.php?error=Invalid status");
        exit();
    }
    
    try {
        $pdo = getDBConnection();
        
        // Start transaction
        $pdo->beginTransaction();
        
        // Update feedback status
        $sql = "UPDATE feedback SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([$status, $id]);
        
        if ($result) {
            // If there are remarks, store them in the appropriate details table
            if (!empty($remarks)) {
                // Check if it's a complaint or satisfaction
                $check_sql = "SELECT feedback_type FROM feedback WHERE id = ?";
                $check_stmt = $pdo->prepare($check_sql);
                $check_stmt->execute([$id]);
                $feedback_type = $check_stmt->fetchColumn();
                
                if ($feedback_type === 'complaint') {
                    // Check if admin_remarks column exists in complaint_details
                    $check_column = $pdo->query("SELECT column_name FROM information_schema.columns 
                                                 WHERE table_name = 'complaint_details' AND column_name = 'admin_remarks'");
                    if ($check_column->rowCount() > 0) {
                        $sql_details = "UPDATE complaint_details SET admin_remarks = ?, updated_at = CURRENT_TIMESTAMP WHERE feedback_id = ?";
                        $stmt_details = $pdo->prepare($sql_details);
                        $stmt_details->execute([$remarks, $id]);
                    } else {
                        // If column doesn't exist, log the remark
                        error_log("Remark for complaint #$id: $remarks");
                    }
                } else {
                    // For satisfaction, check if admin_remarks column exists in satisfaction_details
                    $check_column = $pdo->query("SELECT column_name FROM information_schema.columns 
                                                 WHERE table_name = 'satisfaction_details' AND column_name = 'admin_remarks'");
                    if ($check_column->rowCount() > 0) {
                        $sql_details = "UPDATE satisfaction_details SET admin_remarks = ?, updated_at = CURRENT_TIMESTAMP WHERE feedback_id = ?";
                        $stmt_details = $pdo->prepare($sql_details);
                        $stmt_details->execute([$remarks, $id]);
                    } else {
                        // If column doesn't exist, log the remark
                        error_log("Remark for satisfaction feedback #$id: $remarks");
                    }
                }
            }
            
            // Log the action
            error_log("Admin updated feedback ID $id to status: $status" . ($remarks ? " with remarks: $remarks" : ""));
            
            // Create notification for the user (if notification functions exist)
            if (function_exists('sendFeedbackStatusNotification')) {
                // Get user_id for this feedback
                $user_stmt = $pdo->prepare("SELECT user_id FROM feedback WHERE id = ?");
                $user_stmt->execute([$id]);
                $user_id = $user_stmt->fetchColumn();
                if ($user_id) {
                    sendFeedbackStatusNotification($user_id, $id, $status);
                }
            }
            
            $pdo->commit();
            
            // Set success message in session
            $_SESSION['success_message'] = "Feedback status updated successfully.";
            
            // Redirect back to view feedback
            header("Location: view_feedback.php?id=" . $id);
            exit();
        } else {
            $pdo->rollBack();
            throw new Exception("Failed to update feedback status");
        }
        
    } catch (Exception $e) {
        if (isset($pdo)) {
            $pdo->rollBack();
        }
        error_log("Error updating feedback: " . $e->getMessage());
        $_SESSION['error_message'] = "Error updating feedback status: " . $e->getMessage();
        header("Location: admin_dashboard.php");
        exit();
    }
}

// If no valid parameters, redirect to dashboard
header("Location: admin_dashboard.php");
exit();
?>  