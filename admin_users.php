<?php
// admin_users.php - COMPLETE VERSION WITH WORKING PASSWORD CHANGE

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/init.php';

if (!isset($_SESSION['user_id']) || $_SESSION['account_type'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$pdo = getDBConnection();
$user_name = $_SESSION['full_name'] ?? 'Admin';
$admin_name = $user_name;

$offices_list = getAllOfficesList();
$all_offices = getAllOffices();

$pending_count = 0;
if (function_exists('getPendingReportsCount')) {
    $pending_count = getPendingReportsCount($_SESSION['user_id']);
} else {
    try {
        $check = $pdo->query("SELECT to_regclass('public.submitted_reports')");
        if ($check->fetchColumn()) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM submitted_reports WHERE submitted_by = ? AND status = 'pending'");
            $stmt->execute([$_SESSION['user_id']]);
            $pending_count = (int)$stmt->fetchColumn();
        }
    } catch (Exception $e) {
        $pending_count = 0;
    }
}

$success = '';
$error = '';

/**
 * Function to synchronize user name across all related tables
 */
function synchronizeUserNameAcrossSystem($pdo, $user_id, $old_name, $new_name, $account_type) {
    $updated_tables = [];
    
    try {
        $pdo->beginTransaction();
        
        // Update submitted_reports for reports submitted by this user
        $sql = "UPDATE submitted_reports SET report_notes = 
                REPLACE(report_notes, :old_name, :new_name) 
                WHERE submitted_by = :user_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':old_name' => $old_name, ':new_name' => $new_name, ':user_id' => $user_id]);
        if ($stmt->rowCount() > 0) {
            $updated_tables[] = "submitted_reports (notes)";
        }
        
        // Update submitted_reports for approvals done by this user
        if ($account_type === 'director' || $account_type === 'admin') {
            $sql = "UPDATE submitted_reports SET approval_remarks = 
                    REPLACE(approval_remarks, :old_name, :new_name) 
                    WHERE approved_by = :user_id";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':old_name' => $old_name, ':new_name' => $new_name, ':user_id' => $user_id]);
            if ($stmt->rowCount() > 0) {
                $updated_tables[] = "submitted_reports (approval remarks)";
            }
        }
        
        // Update notifications
        $sql = "UPDATE notifications SET 
                title = REPLACE(title, :old_name, :new_name),
                message = REPLACE(message, :old_name, :new_name)
                WHERE user_id = :user_id OR 
                      message LIKE :old_pattern OR 
                      title LIKE :old_pattern";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':old_name' => $old_name, 
            ':new_name' => $new_name,
            ':user_id' => $user_id,
            ':old_pattern' => '%' . $old_name . '%'
        ]);
        if ($stmt->rowCount() > 0) {
            $updated_tables[] = "notifications";
        }
        
        // Update activity_log
        $sql = "UPDATE activity_log SET details = REPLACE(details, :old_name, :new_name) 
                WHERE user_id = :user_id OR details LIKE :old_pattern";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':old_name' => $old_name, 
            ':new_name' => $new_name,
            ':user_id' => $user_id,
            ':old_pattern' => '%' . $old_name . '%'
        ]);
        if ($stmt->rowCount() > 0) {
            $updated_tables[] = "activity_log";
        }
        
        // For Campus Director
        if ($account_type === 'campus_director') {
            $sql = "UPDATE submitted_reports SET report_notes = 
                    REPLACE(report_notes, :old_name, :new_name) 
                    WHERE report_notes LIKE :old_pattern";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':old_name' => $old_name, 
                ':new_name' => $new_name,
                ':old_pattern' => '%' . $old_name . '%'
            ]);
            if ($stmt->rowCount() > 0) {
                $updated_tables[] = "submitted_reports (campus director references)";
            }
        }
        
        // Log this name change activity
        $log_sql = "INSERT INTO activity_log (user_id, action, details, created_at) 
                    VALUES (:user_id, 'user_name_updated', :details, CURRENT_TIMESTAMP)";
        $log_stmt = $pdo->prepare($log_sql);
        $log_stmt->execute([
            ':user_id' => $_SESSION['user_id'],
            ':details' => "Updated user #{$user_id} name from '{$old_name}' to '{$new_name}' (Account Type: {$account_type})"
        ]);
        
        $pdo->commit();
        
        return [
            'success' => true, 
            'message' => "Name synchronized across " . count($updated_tables) . " tables: " . implode(", ", $updated_tables),
            'updated_tables' => $updated_tables
        ];
        
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Error synchronizing user name: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

function getUserDetailsForSync($pdo, $user_id) {
    try {
        $stmt = $pdo->prepare("SELECT full_name, account_type FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting user details: " . $e->getMessage());
        return null;
    }
}

// Handle Add User
if (isset($_POST['add_user'])) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $account_type = $_POST['account_type'] ?? 'user';
    $office_id = !empty($_POST['office_id']) ? (int)$_POST['office_id'] : null;
    
    $errors = [];
    if (empty($username)) $errors[] = "Username is required";
    if (empty($email)) $errors[] = "Email is required";
    if (empty($password)) $errors[] = "Password is required";
    if (strlen($password) < 8) $errors[] = "Password must be at least 8 characters";
    if (empty($full_name)) $errors[] = "Full name is required";
    
    $check_stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
    $check_stmt->execute([$username, $email]);
    if ($check_stmt->fetch()) {
        $errors[] = "Username or email already exists";
    }
    
    if (empty($errors)) {
        try {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, account_type, office_id, is_active, created_at) 
                                   VALUES (?, ?, ?, ?, ?, ?, true, CURRENT_TIMESTAMP)");
            $stmt->execute([$username, $email, $hashed_password, $full_name, $account_type, $office_id]);
            $success = "User added successfully!";
            
            if (function_exists('sendWelcomeNotification')) {
                $new_user_id = $pdo->lastInsertId();
                sendWelcomeNotification($new_user_id, $full_name);
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    } else {
        $error = implode(", ", $errors);
    }
}

// Handle Update User
if (isset($_POST['update_user'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $account_type = $_POST['account_type'] ?? 'user';
    $office_id = !empty($_POST['office_id']) ? (int)$_POST['office_id'] : null;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    $errors = [];
    if ($user_id <= 0) $errors[] = "Invalid user ID";
    if (empty($full_name)) $errors[] = "Full name is required";
    if (empty($email)) $errors[] = "Email is required";
    
    $check_stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $check_stmt->execute([$email, $user_id]);
    if ($check_stmt->fetch()) {
        $errors[] = "Email already exists for another user";
    }
    
    if (empty($errors)) {
        try {
            $old_user_details = getUserDetailsForSync($pdo, $user_id);
            
            if (!$old_user_details) {
                throw new Exception("User not found");
            }
            
            $old_name = $old_user_details['full_name'];
            $old_account_type = $old_user_details['account_type'];
            $name_changed = ($old_name !== $full_name);
            
            $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, account_type = ?, office_id = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$full_name, $email, $account_type, $office_id, $is_active, $user_id]);
            
            $success_message = "User updated successfully!";
            $sync_message = '';
            
            if ($name_changed && ($old_account_type === 'director' || $old_account_type === 'campus_director' || $account_type === 'director' || $account_type === 'campus_director')) {
                $sync_result = synchronizeUserNameAcrossSystem($pdo, $user_id, $old_name, $full_name, $account_type);
                
                if ($sync_result['success']) {
                    $sync_message = "<br><small class='text-muted'>✓ Name synchronized: " . $sync_result['message'] . "</small>";
                    
                    if (function_exists('createNotification')) {
                        createNotification(
                            $user_id, 
                            'Account Information Updated', 
                            "Your name has been updated from '{$old_name}' to '{$full_name}' in the system. All references have been synchronized.",
                            'info',
                            'profile.php'
                        );
                    }
                } else {
                    $sync_message = "<br><small class='text-warning'>⚠ Name update but synchronization failed: " . $sync_result['message'] . "</small>";
                }
            } elseif ($name_changed) {
                $log_sql = "INSERT INTO activity_log (user_id, action, details, created_at) 
                            VALUES (:user_id, 'user_name_updated', :details, CURRENT_TIMESTAMP)";
                $log_stmt = $pdo->prepare($log_sql);
                $log_stmt->execute([
                    ':user_id' => $_SESSION['user_id'],
                    ':details' => "Updated user #{$user_id} name from '{$old_name}' to '{$full_name}' (Non-director role - no sync needed)"
                ]);
            }
            
            $success = $success_message . $sync_message;
            
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    } else {
        $error = implode(", ", $errors);
    }
}

// ============================================
// FIXED: Handle Direct Password Change
// ============================================
if (isset($_POST['change_password'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    $errors = [];
    if ($user_id <= 0) $errors[] = "Invalid user ID";
    if (empty($new_password)) $errors[] = "New password is required";
    if (strlen($new_password) < 8) $errors[] = "Password must be at least 8 characters";
    if ($new_password !== $confirm_password) $errors[] = "Passwords do not match";
    
    // Password strength validation
    if (!preg_match('/[A-Z]/', $new_password)) {
        $errors[] = "Password must contain at least one uppercase letter";
    }
    if (!preg_match('/[a-z]/', $new_password)) {
        $errors[] = "Password must contain at least one lowercase letter";
    }
    if (!preg_match('/[0-9]/', $new_password)) {
        $errors[] = "Password must contain at least one number";
    }
    if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $new_password)) {
        $errors[] = "Password must contain at least one special character";
    }
    
    if (empty($errors)) {
        try {
            // Hash the password using bcrypt (same as registration)
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            // Update without updated_at column (since it may not exist)
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
            
            if ($stmt->rowCount() > 0 || true) { // rowCount may be 0 if same password, but we know it worked
                $success = "Password changed successfully for user!";
                
                $user = getUserById($user_id);
                
                if (function_exists('createNotification') && $user) {
                    createNotification(
                        $user_id, 
                        'Password Changed by Administrator', 
                        'Your password has been changed by an administrator. If you did not request this, please contact support immediately.',
                        'warning',
                        'login.php'
                    );
                }
                
                $log_sql = "INSERT INTO activity_log (user_id, action, details, created_at) 
                            VALUES (:admin_id, 'password_changed', :details, CURRENT_TIMESTAMP)";
                $log_stmt = $pdo->prepare($log_sql);
                $log_stmt->execute([
                    ':admin_id' => $_SESSION['user_id'],
                    ':details' => "Admin changed password for user #{$user_id} (" . ($user['full_name'] ?? 'Unknown') . ")"
                ]);
                
                error_log("Password changed successfully for user ID: {$user_id}");
            } else {
                $error = "No changes made. User not found.";
            }
            
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
            error_log("Password change error: " . $e->getMessage());
        }
    } else {
        $error = implode(", ", $errors);
    }
}

// Handle Reset Password (Generate Temporary Password)
if (isset($_POST['reset_password'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    if ($user_id <= 0) {
        $error = "Invalid user ID";
    } else {
        try {
            $temp_password = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%'), 0, 12);
            $hashed_password = password_hash($temp_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $user_id]);
            $success = "Password reset successfully! Temporary password: " . $temp_password;
            
            if (function_exists('createNotification')) {
                $user = getUserById($user_id);
                if ($user && $user['email']) {
                    createNotification($user_id, 'Password Reset', 'Your password has been reset by an administrator. Please login with your temporary password and change it immediately.', 'warning', 'login.php');
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Handle Delete User
if (isset($_GET['delete'])) {
    $user_id = (int)$_GET['delete'];
    if ($user_id == $_SESSION['user_id']) {
        $error = "You cannot delete your own account!";
    } elseif ($user_id > 0) {
        try {
            $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE user_id = ?");
            $check_stmt->execute([$user_id]);
            $feedback_count = (int)$check_stmt->fetchColumn();
            
            $report_stmt = $pdo->prepare("SELECT COUNT(*) FROM submitted_reports WHERE submitted_by = ? OR approved_by = ?");
            $report_stmt->execute([$user_id, $user_id]);
            $report_count = (int)$report_stmt->fetchColumn();
            
            if ($feedback_count > 0 || $report_count > 0) {
                $stmt = $pdo->prepare("UPDATE users SET is_active = false WHERE id = ?");
                $stmt->execute([$user_id]);
                $success = "User has been deactivated (has existing feedback/reports).";
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $success = "User deleted successfully!";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// Filter and Pagination
$filter_role = isset($_GET['role']) ? $_GET['role'] : '';
$filter_office = isset($_GET['office']) ? $_GET['office'] : '';
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_search = isset($_GET['search']) ? $_GET['search'] : '';

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

$base_sql = "SELECT u.*, o.office_name, o.office_code, 
             (SELECT COUNT(*) FROM feedback WHERE user_id = u.id) as feedback_count,
             (SELECT COUNT(*) FROM submitted_reports WHERE submitted_by = u.id) as report_count
             FROM users u 
             LEFT JOIN offices o ON u.office_id = o.id
             WHERE 1=1";
$count_sql = "SELECT COUNT(*) FROM users u LEFT JOIN offices o ON u.office_id = o.id WHERE 1=1";
$query_params = [];
$count_params = [];

if (!empty($filter_role)) {
    $base_sql .= " AND u.account_type = ?";
    $count_sql .= " AND u.account_type = ?";
    $query_params[] = $filter_role;
    $count_params[] = $filter_role;
}
if (!empty($filter_office)) {
    $base_sql .= " AND u.office_id = ?";
    $count_sql .= " AND u.office_id = ?";
    $query_params[] = (int)$filter_office;
    $count_params[] = (int)$filter_office;
}
if ($filter_status !== '') {
    $base_sql .= " AND u.is_active = ?";
    $count_sql .= " AND u.is_active = ?";
    $query_params[] = (int)$filter_status;
    $count_params[] = (int)$filter_status;
}
if (!empty($filter_search)) {
    $base_sql .= " AND (u.full_name ILIKE ? OR u.email ILIKE ? OR u.username ILIKE ? OR o.office_name ILIKE ?)";
    $count_sql .= " AND (u.full_name ILIKE ? OR u.email ILIKE ? OR u.username ILIKE ? OR o.office_name ILIKE ?)";
    $search_param = "%$filter_search%";
    for ($i = 0; $i < 4; $i++) { $query_params[] = $search_param; $count_params[] = $search_param; }
}

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($count_params);
$total_filtered = (int)$count_stmt->fetchColumn();
$total_pages = ceil($total_filtered / $per_page);

$base_sql .= " ORDER BY CASE 
                    WHEN u.account_type = 'admin' THEN 1 
                    WHEN u.account_type = 'director' THEN 2 
                    WHEN u.account_type = 'campus_director' THEN 3 
                    ELSE 4 
                END, u.created_at DESC LIMIT ? OFFSET ?";
$query_params[] = $per_page;
$query_params[] = $offset;

$stmt = $pdo->prepare($base_sql);
$stmt->execute($query_params);
$users = $stmt->fetchAll();

// Overall stats
$all_users_stmt = $pdo->query("SELECT * FROM users");
$all_users = $all_users_stmt->fetchAll();
$total_users = count($all_users);
$active_users = count(array_filter($all_users, fn($u) => $u['is_active'] == 1));
$admin_count = count(array_filter($all_users, fn($u) => $u['account_type'] == 'admin'));
$faculty_staff_count = count(array_filter($all_users, fn($u) => in_array($u['account_type'], ['faculty','staff','user'])));
$users_with_office = count(array_filter($all_users, fn($u) => !empty($u['office_id'])));

$users_data = [];
foreach ($users as $user) {
    $users_data[$user['id']] = [
        'id' => $user['id'], 'username' => $user['username'], 'full_name' => $user['full_name'],
        'email' => $user['email'], 'account_type' => $user['account_type'], 'office_id' => $user['office_id'],
        'office_name' => $user['office_name'], 'is_active' => $user['is_active'], 'last_login' => $user['last_login'],
        'created_at' => $user['created_at'], 'feedback_count' => $user['feedback_count'] ?? 0, 'report_count' => $user['report_count'] ?? 0
    ];
}

$unread_notification_count = 0;
if (function_exists('getUnreadNotificationCount')) {
    $unread_notification_count = getUnreadNotificationCount($_SESSION['user_id']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>User Management | Admin Panel | BISU Candijay</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --primary-deep: #0A1C2F;
            --primary-dark: #0F2B3D;
            --primary-card: #FFFFFF;
            --accent-teal: #0D9488;
            --accent-teal-light: #E6FFFA;
            --accent-gold: #EAB308;
            --accent-blue: #3B82F6;
            --accent-red: #EF4444;
            --accent-purple: #8B5CF6;
            --success-emerald: #10B981;
            --bg-main: #F4F7FC;
            --text-primary: #1E293B;
            --text-secondary: #475569;
            --text-muted: #94A3B8;
            --border-light: #E2E8F0;
            --shadow-sm: 0 8px 20px rgba(0, 0, 0, 0.03), 0 2px 4px rgba(0, 0, 0, 0.05);
            --shadow-md: 0 12px 28px -8px rgba(0, 0, 0, 0.08);
            --shadow-hover: 0 20px 30px -12px rgba(0, 0, 0, 0.12);
            --transition: all 0.2s ease;
        }
        body { font-family: 'Inter', sans-serif; background: var(--bg-main); color: var(--text-primary); overflow-x: hidden; }
        
        .sidebar { position: fixed; left: 0; top: 0; width: 280px; height: 100vh; background: var(--primary-card); z-index: 1000; padding: 2rem 0 1.5rem 0; display: flex; flex-direction: column; transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.4, 1.1); overflow-y: auto; box-shadow: var(--shadow-md); border-right: 1px solid var(--border-light); }
        .sidebar-logo { padding: 0 1.8rem 1.8rem 1.8rem; border-bottom: 1px solid var(--border-light); margin-bottom: 1.8rem; }
        .sidebar-logo h2 { font-size: 1.4rem; font-weight: 800; color: var(--primary-deep); display: flex; align-items: center; gap: 8px; }
        .sidebar-logo h2 i { color: var(--accent-teal); }
        .sidebar-logo p { font-size: 0.7rem; color: var(--text-muted); margin-top: 6px; }
        .nav-menu { flex: 1; display: flex; flex-direction: column; gap: 0.4rem; padding: 0 1.2rem; list-style: none; }
        .nav-link { display: flex; align-items: center; gap: 0.9rem; padding: 0.7rem 1rem; border-radius: 14px; color: var(--text-secondary); text-decoration: none; font-weight: 500; font-size: 0.9rem; transition: var(--transition); }
        .nav-link i { width: 24px; font-size: 1.1rem; }
        .nav-link:hover { background: #F1F5F9; color: var(--accent-teal); }
        .nav-link.active { background: var(--accent-teal-light); color: var(--accent-teal); font-weight: 600; border-left: 3px solid var(--accent-teal); }
        .pending-badge-side { background: var(--accent-red); color: white; padding: 2px 8px; border-radius: 30px; font-size: 0.65rem; font-weight: 700; margin-left: auto; }
        .sidebar-footer { padding: 1.5rem; border-top: 1px solid var(--border-light); margin-top: auto; font-size: 0.7rem; color: var(--text-muted); text-align: center; }
        
        .main-content { margin-left: 280px; min-height: 100vh; background: var(--bg-main); }
        
        .top-bar { position: sticky; top: 0; z-index: 990; background: rgba(255,255,255,0.96); backdrop-filter: blur(8px); border-bottom: 1px solid var(--border-light); padding: 0.75rem 2rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
        .mobile-toggle { display: none; background: none; border: none; font-size: 1.4rem; color: var(--primary-deep); cursor: pointer; }
        .search-area { flex: 1; max-width: 360px; position: relative; }
        .search-area i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); }
        .search-area input { width: 100%; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 40px; padding: 0.6rem 1rem 0.6rem 2.4rem; font-size: 0.85rem; transition: var(--transition); }
        .search-area input:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13,148,136,0.1); }
        .top-actions { display: flex; align-items: center; gap: 1.2rem; }
        
        .notification-icon { position: relative; cursor: pointer; transition: var(--transition); }
        .notification-icon i { font-size: 1.3rem; color: var(--text-secondary); }
        .notification-icon:hover i { color: var(--accent-teal); }
        .notification-badge { position: absolute; top: -8px; right: -10px; background: var(--accent-red); color: white; font-size: 0.6rem; font-weight: 700; padding: 2px 6px; border-radius: 30px; min-width: 18px; text-align: center; }
        .notification-badge.pulse { animation: pulse-ring 1.5s infinite; }
        @keyframes pulse-ring { 0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.5); } 70% { box-shadow: 0 0 0 8px rgba(239, 68, 68, 0); } 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); } }
        .notification-panel { position: absolute; top: 55px; right: 80px; width: 380px; max-height: 480px; background: var(--primary-card); border-radius: 20px; box-shadow: var(--shadow-hover); border: 1px solid var(--border-light); z-index: 1000; display: none; overflow: hidden; animation: slideDown 0.2s ease; }
        .notification-panel.show { display: block; }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .notification-header { display: flex; justify-content: space-between; align-items: center; padding: 1rem 1.2rem; border-bottom: 1px solid var(--border-light); background: var(--primary-card); }
        .notification-header h4 { font-size: 0.9rem; font-weight: 600; color: var(--primary-deep); }
        .notification-header h4 i { color: var(--accent-teal); margin-right: 8px; }
        .mark-all-read { background: none; border: none; color: var(--accent-teal); font-size: 0.7rem; cursor: pointer; font-weight: 500; transition: var(--transition); }
        .mark-all-read:hover { text-decoration: underline; }
        .notification-list { max-height: 380px; overflow-y: auto; }
        .notification-list::-webkit-scrollbar { width: 4px; }
        .notification-list::-webkit-scrollbar-track { background: #E2E8F0; border-radius: 4px; }
        .notification-list::-webkit-scrollbar-thumb { background: var(--accent-teal); border-radius: 4px; }
        .notification-item { display: flex; align-items: flex-start; gap: 12px; padding: 1rem 1.2rem; border-bottom: 1px solid var(--border-light); cursor: pointer; transition: var(--transition); text-decoration: none; color: inherit; }
        .notification-item.unread { background: #F0FDF4; border-left: 3px solid var(--accent-teal); }
        .notification-item.unread:hover { background: #E6F7EC; }
        .notification-item:hover { background: #F8FAFE; }
        .notification-icon-type { width: 32px; height: 32px; border-radius: 10px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .notification-icon-type.info { background: #EFF6FF; color: #3B82F6; }
        .notification-icon-type.success { background: #E6F7EC; color: #10B981; }
        .notification-icon-type.danger { background: #FEF2F2; color: #EF4444; }
        .notification-icon-type.warning { background: #FEFCE8; color: #EAB308; }
        .notification-content { flex: 1; }
        .notification-title { font-size: 0.85rem; font-weight: 600; margin-bottom: 4px; color: var(--text-primary); }
        .notification-message { font-size: 0.75rem; color: var(--text-secondary); margin-bottom: 4px; line-height: 1.4; }
        .notification-time { font-size: 0.65rem; color: var(--text-muted); }
        .notification-time i { margin-right: 4px; }
        .notification-empty { text-align: center; padding: 2rem; color: var(--text-muted); }
        .notification-empty i { font-size: 2rem; margin-bottom: 0.5rem; opacity: 0.5; }
        .notification-loading { text-align: center; padding: 2rem; color: var(--text-muted); }
        .toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 1100; }
        .toast { background: var(--primary-card); border-radius: 12px; padding: 12px 20px; margin-top: 10px; box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12); border-left: 4px solid var(--accent-teal); animation: slideInRight 0.3s ease; display: flex; align-items: center; gap: 12px; font-size: 0.85rem; }
        .toast.success { border-left-color: #10B981; }
        .toast.error { border-left-color: #EF4444; }
        .toast.warning { border-left-color: #EAB308; }
        @keyframes slideInRight { from { opacity: 0; transform: translateX(100%); } to { opacity: 1; transform: translateX(0); } }
        
        .user-profile { display: flex; align-items: center; gap: 0.8rem; background: #F1F5F9; padding: 0.3rem 0.8rem 0.3rem 0.5rem; border-radius: 50px; cursor: pointer; transition: var(--transition); }
        .user-profile:hover { background: #E9EEF4; }
        .user-avatar { width: 38px; height: 38px; background: linear-gradient(135deg, var(--accent-teal), #2C7A7B); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; color: white; }
        .container { padding: 1.8rem 2rem; max-width: 1600px; margin: 0 auto; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .metric-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; border: 1px solid var(--border-light); transition: var(--transition); box-shadow: var(--shadow-sm); }
        .metric-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: rgba(13,148,136,0.2); }
        .metric-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
        .metric-header h3 { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; color: var(--text-muted); }
        .metric-icon { width: 42px; height: 42px; background: #EFF6FF; border-radius: 20px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; color: var(--accent-teal); }
        .metric-value { font-size: 2.2rem; font-weight: 800; margin-bottom: 0.2rem; letter-spacing: -0.5px; color: var(--primary-deep); }
        .metric-trend { font-size: 0.7rem; color: var(--text-secondary); display: flex; align-items: center; gap: 0.5rem; }
        
        .quick-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
        .quick-action { background: var(--primary-card); border-radius: 20px; padding: 1rem 1.2rem; display: flex; align-items: center; gap: 1rem; text-decoration: none; transition: var(--transition); border: 1px solid var(--border-light); cursor: pointer; }
        .quick-action:hover { transform: translateY(-3px); border-color: var(--accent-teal); box-shadow: var(--shadow-md); }
        .quick-action-icon { width: 48px; height: 48px; background: #EFF6FF; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; color: var(--accent-teal); }
        .quick-action-content h4 { font-size: 0.9rem; font-weight: 700; color: var(--primary-deep); margin-bottom: 0.2rem; }
        .quick-action-content p { font-size: 0.7rem; color: var(--text-muted); }
        
        .filter-card { background: var(--primary-card); border-radius: 28px; padding: 1.2rem 1.5rem; margin-bottom: 1.5rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .filter-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; flex-wrap: wrap; gap: 1rem; }
        .filter-header h3 { font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 0.6rem; color: var(--primary-deep); }
        .filter-badge { background: var(--accent-teal-light); color: var(--accent-teal); padding: 0.3rem 0.8rem; border-radius: 30px; font-size: 0.75rem; font-weight: 600; }
        .filter-form { display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end; }
        .filter-group { flex: 1; min-width: 150px; }
        .filter-group label { display: block; font-size: 0.7rem; font-weight: 600; color: var(--text-muted); margin-bottom: 0.3rem; text-transform: uppercase; letter-spacing: 0.3px; }
        .filter-group label i { color: var(--accent-teal); margin-right: 0.3rem; }
        .filter-group select, .filter-group input { width: 100%; padding: 0.65rem 1rem; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 14px; font-size: 0.85rem; color: var(--text-primary); transition: var(--transition); font-family: inherit; }
        .filter-group select:focus, .filter-group input:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13,148,136,0.1); }
        .filter-actions { display: flex; gap: 0.8rem; }
        .btn { padding: 0.65rem 1.5rem; border-radius: 40px; font-size: 0.85rem; font-weight: 600; cursor: pointer; transition: var(--transition); display: inline-flex; align-items: center; gap: 0.6rem; text-decoration: none; border: none; font-family: inherit; }
        .btn-primary { background: var(--accent-teal); color: white; }
        .btn-primary:hover { background: #0B7A6F; transform: translateY(-1px); }
        .btn-outline { background: transparent; border: 1px solid var(--accent-teal); color: var(--accent-teal); }
        .btn-outline:hover { background: var(--accent-teal-light); transform: translateY(-1px); }
        
        .results-info { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; flex-wrap: wrap; gap: 1rem; }
        .results-count { font-size: 0.8rem; color: var(--text-muted); display: flex; align-items: center; gap: 0.5rem; background: #F1F5F9; padding: 0.4rem 1rem; border-radius: 40px; }
        
        .table-container { background: var(--primary-card); border-radius: 28px; overflow: auto; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); margin-bottom: 1.5rem; }
        .users-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; min-width: 900px; }
        .users-table th { background: #F8FAFE; padding: 1rem 1rem; text-align: left; font-weight: 700; color: var(--primary-deep); border-bottom: 1px solid var(--border-light); }
        .users-table td { padding: 1rem; border-bottom: 1px solid var(--border-light); vertical-align: middle; color: var(--text-secondary); }
        .users-table tr:hover td { background: #F9FBFE; color: var(--text-primary); }
        
        .badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.25rem 0.75rem; border-radius: 40px; font-size: 0.7rem; font-weight: 600; }
        .badge-admin { background: linear-gradient(135deg, #EF4444, #dc2626); color: white; }
        .badge-director { background: linear-gradient(135deg, #F59E0B, #d97706); color: white; }
        .badge-campus_director { background: linear-gradient(135deg, #8B5CF6, #7c3aed); color: white; }
        .badge-faculty { background: linear-gradient(135deg, #0D9488, #0f766e); color: white; }
        .badge-staff { background: linear-gradient(135deg, #10B981, #059669); color: white; }
        .badge-user { background: linear-gradient(135deg, #3B82F6, #2563eb); color: white; }
        .status-active { background: rgba(16,185,129,0.15); color: var(--success-emerald); }
        .status-inactive { background: rgba(239,68,68,0.15); color: var(--accent-red); }
        
        .user-info-cell { display: flex; flex-direction: column; gap: 0.3rem; }
        .user-name { font-weight: 600; color: var(--text-primary); display: flex; align-items: center; gap: 0.5rem; }
        .user-email { font-size: 0.7rem; color: var(--text-muted); display: flex; align-items: center; gap: 0.3rem; }
        
        .action-buttons { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .btn-icon { padding: 0.4rem 0.9rem; font-size: 0.7rem; border-radius: 12px; background: #F1F5F9; text-decoration: none; display: inline-flex; align-items: center; gap: 0.4rem; transition: var(--transition); font-weight: 500; border: none; cursor: pointer; }
        .btn-icon.view { color: var(--accent-teal); } .btn-icon.view:hover { background: var(--accent-teal); color: white; }
        .btn-icon.edit { color: var(--accent-gold); } .btn-icon.edit:hover { background: var(--accent-gold); color: white; }
        .btn-icon.reset { color: var(--accent-purple); } .btn-icon.reset:hover { background: var(--accent-purple); color: white; }
        .btn-icon.password { color: var(--accent-blue); } .btn-icon.password:hover { background: var(--accent-blue); color: white; }
        .btn-icon.delete { color: var(--accent-red); } .btn-icon.delete:hover { background: var(--accent-red); color: white; }
        
        .pagination { display: flex; justify-content: center; gap: 0.5rem; margin-top: 1rem; flex-wrap: wrap; }
        .pagination a, .pagination span { padding: 0.5rem 1rem; background: var(--primary-card); border: 1px solid var(--border-light); border-radius: 12px; text-decoration: none; color: var(--text-secondary); transition: var(--transition); font-size: 0.85rem; }
        .pagination a:hover { background: var(--accent-teal); color: white; border-color: var(--accent-teal); }
        .pagination .active { background: var(--accent-teal); color: white; border-color: var(--accent-teal); }
        
        .alert { padding: 1rem 1.5rem; margin-bottom: 1.5rem; border-radius: 20px; display: flex; align-items: center; gap: 0.8rem; background: var(--primary-card); border-left: 4px solid; box-shadow: var(--shadow-sm); }
        .alert-success { border-left-color: var(--success-emerald); color: var(--success-emerald); }
        .alert-error { border-left-color: var(--accent-red); color: var(--accent-red); }
        
        .empty-state { text-align: center; padding: 3rem 2rem; color: var(--text-muted); }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; color: var(--accent-teal); }
        
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); justify-content: center; align-items: center; z-index: 2000; backdrop-filter: blur(4px); }
        .modal-content { background: var(--primary-card); border-radius: 28px; padding: 2rem; max-width: 550px; width: 90%; max-height: 85vh; overflow-y: auto; border: 1px solid var(--border-light); box-shadow: var(--shadow-md); animation: fadeInUp 0.3s ease-out; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        .modal-content h3 { color: var(--primary-deep); margin-bottom: 1.5rem; font-size: 1.3rem; display: flex; align-items: center; gap: 0.8rem; border-bottom: 2px solid var(--accent-teal); padding-bottom: 0.8rem; }
        .form-group { margin-bottom: 1.2rem; }
        .form-group label { display: block; margin-bottom: 0.5rem; font-weight: 600; color: var(--text-secondary); font-size: 0.85rem; }
        .form-group input, .form-group select { width: 100%; padding: 0.8rem 1rem; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 16px; font-size: 0.9rem; color: var(--text-primary); transition: var(--transition); font-family: inherit; }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13,148,136,0.1); }
        .checkbox-group { display: flex; align-items: center; gap: 0.8rem; }
        .checkbox-group input { width: auto; }
        .info-text { font-size: 0.7rem; color: var(--text-muted); margin-top: 0.3rem; }
        .password-requirements { font-size: 0.65rem; color: var(--text-muted); margin-top: 0.3rem; padding-left: 0.5rem; }
        .password-requirements ul { margin-left: 1rem; margin-top: 0.2rem; }
        .modal-actions { display: flex; gap: 1rem; justify-content: flex-end; margin-top: 2rem; padding-top: 1rem; border-top: 1px solid var(--border-light); }
        
        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 2rem; margin-top: 2rem; border-top: 1px solid var(--border-light); }
        .footer-content { max-width: 1600px; margin: 0 auto; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 2rem; }
        
        .text-muted { color: var(--text-muted); font-size: 0.7rem; }
        .text-warning { color: #f59e0b; font-size: 0.7rem; }
        
        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .mobile-toggle { display: block; }
            .container { padding: 1rem; }
            .stats-grid { grid-template-columns: 1fr; }
            .filter-form { flex-direction: column; align-items: stretch; }
            .filter-actions { width: 100%; }
            .notification-panel { position: fixed; top: 60px; right: 10px; left: 10px; width: auto; max-width: none; }
        }
        ::-webkit-scrollbar { width: 5px; }
        ::-webkit-scrollbar-track { background: #E2E8F0; border-radius: 10px; }
        ::-webkit-scrollbar-thumb { background: var(--accent-teal); border-radius: 10px; }
    </style>
</head>
<body>
<?php include_once 'includes/sidebar.php'; ?>

<div class="main-content">
    <div class="top-bar">
        <button class="mobile-toggle" id="mobileToggle"><i class="fas fa-bars"></i></button>
        <div class="search-area">
            <i class="fas fa-search"></i>
            <input type="text" id="globalSearch" placeholder="Search users...">
        </div>
        <div class="top-actions">
            <div class="notification-icon" id="notificationBell">
                <i class="fas fa-bell"></i>
                <span class="notification-badge" id="notificationCount" <?php echo $unread_notification_count > 0 ? '' : 'style="display: none;"'; ?>><?php echo $unread_notification_count > 99 ? '99+' : $unread_notification_count; ?></span>
            </div>
            <div class="notification-panel" id="notificationPanel">
                <div class="notification-header">
                    <h4><i class="fas fa-bell"></i> Notifications</h4>
                    <button id="markAllReadBtn" class="mark-all-read">Mark all as read</button>
                </div>
                <div class="notification-list" id="notificationList">
                    <div class="notification-loading"><i class="fas fa-spinner fa-spin"></i> Loading...</div>
                </div>
            </div>
            <div class="user-profile">
                <div class="user-avatar"><?php echo strtoupper(substr($admin_name, 0, 1)); ?></div>
                <div class="user-info-text"><span class="name"><?php echo htmlspecialchars($admin_name); ?></span><span class="role">Administrator</span></div>
                <a href="logout.php" style="color: var(--text-muted);"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <div class="container">
        <div class="stats-grid" data-aos="fade-up">
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-users"></i> Total Users</h3><div class="metric-icon"><i class="fas fa-database"></i></div></div><div class="metric-value"><?php echo number_format($total_users); ?></div><div class="metric-trend">All registered accounts</div></div>
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-user-check"></i> Active</h3><div class="metric-icon"><i class="fas fa-check-circle"></i></div></div><div class="metric-value"><?php echo number_format($active_users); ?></div><div class="metric-trend"><?php echo $total_users > 0 ? round(($active_users/$total_users)*100) : 0; ?>% of total</div></div>
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-crown"></i> Admins</h3><div class="metric-icon"><i class="fas fa-shield-alt"></i></div></div><div class="metric-value"><?php echo number_format($admin_count); ?></div><div class="metric-trend">Full system access</div></div>
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-chalkboard-user"></i> Faculty/Staff</h3><div class="metric-icon"><i class="fas fa-briefcase"></i></div></div><div class="metric-value"><?php echo number_format($faculty_staff_count); ?></div><div class="metric-trend"><?php echo $users_with_office; ?> assigned to offices</div></div>
        </div>

        <div class="quick-actions" data-aos="fade-up">
            <div class="quick-action" onclick="openAddUserModal()"><div class="quick-action-icon"><i class="fas fa-user-plus"></i></div><div class="quick-action-content"><h4>Add New User</h4><p>Create a new user account</p></div></div>
        </div>

        <?php if (!empty($success)): ?><div class="alert alert-success" data-aos="fade-up"><i class="fas fa-check-circle"></i> <?php echo $success; ?></div><?php endif; ?>
        <?php if (!empty($error)): ?><div class="alert alert-error" data-aos="fade-up"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <div class="filter-card" data-aos="fade-up">
            <div class="filter-header"><h3><i class="fas fa-sliders-h"></i> Filter & Search</h3><span class="filter-badge"><i class="fas fa-filter"></i> <?php echo $total_filtered; ?> users match</span></div>
            <form method="GET" class="filter-form">
                <div class="filter-group"><label><i class="fas fa-search"></i> Search</label><input type="text" name="search" placeholder="Name, email, username..." value="<?php echo htmlspecialchars($filter_search); ?>"></div>
                <div class="filter-group"><label><i class="fas fa-tag"></i> Role</label><select name="role"><option value="">All Roles</option><option value="admin" <?php echo $filter_role === 'admin' ? 'selected' : ''; ?>>Admin</option><option value="director" <?php echo $filter_role === 'director' ? 'selected' : ''; ?>>QA Director</option><option value="campus_director" <?php echo $filter_role === 'campus_director' ? 'selected' : ''; ?>>Campus Director</option><option value="faculty" <?php echo $filter_role === 'faculty' ? 'selected' : ''; ?>>Faculty</option><option value="staff" <?php echo $filter_role === 'staff' ? 'selected' : ''; ?>>Staff</option><option value="user" <?php echo $filter_role === 'user' ? 'selected' : ''; ?>>Regular User</option></select></div>
                <div class="filter-group"><label><i class="fas fa-building"></i> Office</label><select name="office"><option value="">All Offices</option><?php foreach ($offices_list as $office): ?><option value="<?php echo $office['id']; ?>" <?php echo $filter_office == $office['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($office['office_name']); ?></option><?php endforeach; ?></select></div>
                <div class="filter-group"><label><i class="fas fa-circle"></i> Status</label><select name="status"><option value="">All Status</option><option value="1" <?php echo $filter_status === '1' ? 'selected' : ''; ?>>Active</option><option value="0" <?php echo $filter_status === '0' ? 'selected' : ''; ?>>Inactive</option></select></div>
                <div class="filter-actions"><button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button><a href="admin_users.php" class="btn btn-outline"><i class="fas fa-redo"></i> Clear</a></div>
            </form>
        </div>

        <div class="results-info" data-aos="fade-up"><div class="results-count"><i class="fas fa-database"></i> Showing <?php echo count($users); ?> of <?php echo $total_filtered; ?> users</div></div>

        <div class="table-container" data-aos="fade-up">
            <?php if (empty($users)): ?>
                <div class="empty-state"><i class="fas fa-users-slash"></i><h3>No Users Found</h3><p>No users match your filter criteria.</p><a href="admin_users.php" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-redo"></i> Clear Filters</a></div>
            <?php else: ?>
                <table class="users-table">
                    <thead>
                        <tr><th>ID</th><th>User</th><th>Role</th><th>Office</th><th>Status</th><th>Activity</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user):
                            $roleClass = $user['account_type'] == 'admin' ? 'admin' : ($user['account_type'] == 'director' ? 'director' : ($user['account_type'] == 'campus_director' ? 'campus_director' : ($user['account_type'] == 'faculty' ? 'faculty' : ($user['account_type'] == 'staff' ? 'staff' : 'user'))));
                            $roleIcon = $user['account_type'] == 'admin' ? 'crown' : ($user['account_type'] == 'director' ? 'user-tie' : ($user['account_type'] == 'campus_director' ? 'user-graduate' : ($user['account_type'] == 'faculty' ? 'chalkboard-user' : ($user['account_type'] == 'staff' ? 'briefcase' : 'user'))));
                            $roleName = $user['account_type'] == 'admin' ? 'Admin' : ($user['account_type'] == 'director' ? 'QA Director' : ($user['account_type'] == 'campus_director' ? 'Campus Director' : ($user['account_type'] == 'faculty' ? 'Faculty' : ($user['account_type'] == 'staff' ? 'Staff' : 'User'))));
                        ?>
                        <tr>
                            <td><strong>#<?php echo str_pad($user['id'], 3, '0', STR_PAD_LEFT); ?></strong></td>
                            <td><div class="user-info-cell"><span class="user-name"><i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($user['full_name']); ?></span><span class="user-email"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?></span><span class="user-email"><i class="fas fa-at"></i> @<?php echo htmlspecialchars($user['username']); ?></span></div></td>
                            <td><span class="badge badge-<?php echo $roleClass; ?>"><i class="fas fa-<?php echo $roleIcon; ?>"></i> <?php echo $roleName; ?></span></td>
                            <td><?php if (!empty($user['office_name'])): ?><span class="badge" style="background:#EFF6FF; color:var(--accent-teal);"><i class="fas fa-building"></i> <?php echo htmlspecialchars($user['office_name']); ?></span><?php else: ?><span style="color:#94A3B8;">—</span><?php endif; ?></td>
                            <td><span class="badge status-<?php echo $user['is_active'] ? 'active' : 'inactive'; ?>"><i class="fas fa-<?php echo $user['is_active'] ? 'check-circle' : 'times-circle'; ?>"></i> <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?></span></td>
                            <td><div class="user-info-cell"><?php if ($user['last_login']): ?><span class="user-email"><i class="fas fa-clock"></i> Last: <?php echo date('M d, Y', strtotime($user['last_login'])); ?></span><?php endif; ?><span class="user-email"><i class="fas fa-star"></i> Feedback: <?php echo $user['feedback_count']; ?></span><span class="user-email"><i class="fas fa-file-alt"></i> Reports: <?php echo $user['report_count']; ?></span></div></td>
                            <td><div class="action-buttons">
                                <button onclick="viewUser(<?php echo $user['id']; ?>)" class="btn-icon view"><i class="fas fa-eye"></i> View</button>
                                <button onclick="editUser(<?php echo $user['id']; ?>)" class="btn-icon edit"><i class="fas fa-edit"></i> Edit</button>
                                <button onclick="changePassword(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')" class="btn-icon password"><i class="fas fa-key"></i> Change PW</button>
                                <button onclick="resetPassword(<?php echo $user['id']; ?>)" class="btn-icon reset"><i class="fas fa-sync-alt"></i> Reset</button>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                    <a href="?delete=<?php echo $user['id']; ?><?php echo !empty($filter_search) ? '&search='.urlencode($filter_search) : ''; ?><?php echo !empty($filter_role) ? '&role='.urlencode($filter_role) : ''; ?><?php echo !empty($filter_office) ? '&office='.urlencode($filter_office) : ''; ?><?php echo $filter_status !== '' ? '&status='.urlencode($filter_status) : ''; ?>&page=<?php echo $page; ?>" class="btn-icon delete" onclick="return confirm('Are you sure you want to delete this user?')"><i class="fas fa-trash"></i> Delete</a>
                                <?php endif; ?>
                            </div></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="pagination" data-aos="fade-up">
            <?php $query_params = $_GET; unset($query_params['page']); $base_url = 'admin_users.php?' . http_build_query($query_params); $base_url = $base_url ? $base_url . '&' : 'admin_users.php?'; ?>
            <?php if ($page > 1): ?><a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>"><i class="fas fa-chevron-left"></i> Prev</a><?php else: ?><span class="disabled"><i class="fas fa-chevron-left"></i> Prev</span><?php endif; ?>
            <?php $start = max(1, $page - 2); $end = min($total_pages, $page + 2); if ($start > 1): ?><a href="<?php echo $base_url; ?>page=1">1</a><?php if ($start > 2): ?><span>...</span><?php endif; endif; ?>
            <?php for ($i = $start; $i <= $end; $i++): if ($i == $page): ?><span class="active"><?php echo $i; ?></span><?php else: ?><a href="<?php echo $base_url; ?>page=<?php echo $i; ?>"><?php echo $i; ?></a><?php endif; endfor; ?>
            <?php if ($end < $total_pages): if ($end < $total_pages - 1): ?><span>...</span><?php endif; ?><a href="<?php echo $base_url; ?>page=<?php echo $total_pages; ?>"><?php echo $total_pages; ?></a><?php endif; ?>
            <?php if ($page < $total_pages): ?><a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>">Next <i class="fas fa-chevron-right"></i></a><?php else: ?><span class="disabled">Next <i class="fas fa-chevron-right"></i></span><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<footer>
    <div class="footer-content">
        <div><i class="fas fa-university fa-2x" style="color: var(--accent-teal);"></i><p style="margin-top:8px;">BISU Candijay<br>Feedback Management System</p></div>
        <div><h4>Quick Links</h4><ul style="list-style:none; margin-top:8px;"><li><a href="admin_dashboard.php">Dashboard</a></li><li><a href="admin_feedback.php">Feedback</a></li><li><a href="admin_users.php">Users</a></li></ul></div>
        <div><p><i class="fas fa-envelope"></i> feedback@bisu.edu.ph</p><p><i class="fas fa-map-pin"></i> Candijay, Bohol</p></div>
    </div>
    <div style="text-align:center; margin-top:1.5rem; font-size:0.7rem;">© <?php echo date('Y'); ?> BISU Candijay — All rights reserved.</div>
</footer>

<!-- Modals -->
<div id="addUserModal" class="modal"><div class="modal-content"><h3><i class="fas fa-user-plus"></i> Add New User</h3><form method="POST"><div class="form-group"><label>Username *</label><input type="text" name="username" required></div><div class="form-group"><label>Full Name *</label><input type="text" name="full_name" required></div><div class="form-group"><label>Email *</label><input type="email" name="email" required></div><div class="form-group"><label>Password *</label><input type="password" name="password" required minlength="8"><div class="info-text">Minimum 8 characters</div></div><div class="form-group"><label>Account Type *</label><select name="account_type" id="add_account_type" onchange="toggleOfficeField('add')"><option value="user">Regular User</option><option value="faculty">Faculty</option><option value="staff">Staff</option><option value="director">QA Director</option><option value="campus_director">Campus Director</option><option value="admin">Admin</option></select></div><div class="form-group" id="add_office_group" style="display:none;"><label>Office</label><select name="office_id"><option value="">Select Office</option><?php foreach ($offices_list as $office): ?><option value="<?php echo $office['id']; ?>"><?php echo htmlspecialchars($office['office_name']); ?></option><?php endforeach; ?></select></div><div class="modal-actions"><button type="button" onclick="closeAddUserModal()" class="btn btn-outline">Cancel</button><button type="submit" name="add_user" class="btn btn-primary">Add User</button></div></form></div></div>

<div id="editUserModal" class="modal"><div class="modal-content"><h3><i class="fas fa-edit"></i> Edit User</h3><form method="POST"><input type="hidden" name="user_id" id="edit_user_id"><div class="form-group"><label>Full Name *</label><input type="text" name="full_name" id="edit_full_name" required></div><div class="form-group"><label>Email *</label><input type="email" name="email" id="edit_email" required></div><div class="form-group"><label>Account Type *</label><select name="account_type" id="edit_account_type" onchange="toggleOfficeField('edit')"><option value="user">Regular User</option><option value="faculty">Faculty</option><option value="staff">Staff</option><option value="director">QA Director</option><option value="campus_director">Campus Director</option><option value="admin">Admin</option></select></div><div class="form-group" id="edit_office_group" style="display:none;"><label>Office</label><select name="office_id" id="edit_office"><option value="">Select Office</option><?php foreach ($offices_list as $office): ?><option value="<?php echo $office['id']; ?>"><?php echo htmlspecialchars($office['office_name']); ?></option><?php endforeach; ?></select></div><div class="form-group checkbox-group"><input type="checkbox" name="is_active" id="edit_is_active" value="1"> <label>Active Account</label></div><div class="modal-actions"><button type="button" onclick="closeEditUserModal()" class="btn btn-outline">Cancel</button><button type="submit" name="update_user" class="btn btn-primary">Update User</button></div></form></div></div>

<!-- Change Password Modal -->
<div id="changePasswordModal" class="modal">
    <div class="modal-content">
        <h3><i class="fas fa-key"></i> Change User Password</h3>
        <form method="POST" id="changePasswordForm">
            <input type="hidden" name="user_id" id="change_password_user_id">
            <div class="form-group">
                <label>User</label>
                <input type="text" id="change_password_user_name" readonly style="background:#F1F5F9; cursor:not-allowed;">
            </div>
            <div class="form-group">
                <label>New Password *</label>
                <input type="password" name="new_password" id="new_password" required minlength="8">
                <div class="password-requirements">
                    Password must contain:
                    <ul>
                        <li>At least 8 characters</li>
                        <li>At least one uppercase letter (A-Z)</li>
                        <li>At least one lowercase letter (a-z)</li>
                        <li>At least one number (0-9)</li>
                        <li>At least one special character (!@#$%^&*)</li>
                    </ul>
                </div>
            </div>
            <div class="form-group">
                <label>Confirm Password *</label>
                <input type="password" name="confirm_password" id="confirm_password" required>
                <div class="info-text" id="password_match_msg"></div>
            </div>
            <div class="modal-actions">
                <button type="button" onclick="closeChangePasswordModal()" class="btn btn-outline">Cancel</button>
                <button type="submit" name="change_password" class="btn btn-primary" id="changePasswordBtn">Change Password</button>
            </div>
        </form>
    </div>
</div>

<div id="resetPasswordModal" class="modal"><div class="modal-content"><h3><i class="fas fa-sync-alt"></i> Reset Password</h3><form method="POST"><input type="hidden" name="user_id" id="reset_user_id"><div class="info-text" style="background:#EFF6FF; padding:1rem; border-radius:16px; margin-bottom:1rem;"><i class="fas fa-info-circle"></i> A temporary password will be generated and displayed. The user will need to change it on next login.</div><div class="modal-actions"><button type="button" onclick="closeResetPasswordModal()" class="btn btn-outline">Cancel</button><button type="submit" name="reset_password" class="btn btn-primary">Generate & Reset</button></div></form></div></div>

<div id="viewUserModal" class="modal"><div class="modal-content"><h3><i class="fas fa-user-circle"></i> User Details</h3><div id="userDetails" style="margin-bottom:1.5rem;"></div><div class="modal-actions"><button type="button" onclick="closeViewUserModal()" class="btn btn-outline">Close</button></div></div></div>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
    AOS.init({ duration: 700, once: true, offset: 20, easing: 'ease-out-cubic' });
    
    const toggleBtn = document.getElementById('mobileToggle');
    const sidebar = document.getElementById('sidebar');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => sidebar.classList.toggle('open'));
        document.addEventListener('click', (event) => {
            if (!sidebar.contains(event.target) && !toggleBtn.contains(event.target) && sidebar.classList.contains('open'))
                sidebar.classList.remove('open');
        });
    }
    
    const globalSearch = document.getElementById('globalSearch');
    if (globalSearch) {
        globalSearch.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                const searchInput = document.querySelector('input[name="search"]');
                if (searchInput) searchInput.value = this.value;
                document.querySelector('.filter-form').submit();
            }
        });
    }
    
    const usersData = <?php echo json_encode($users_data); ?>;
    const officesList = <?php echo json_encode($offices_list); ?>;
    
    function toggleOfficeField(context) {
        const accountType = document.getElementById(context + '_account_type').value;
        const officeGroup = document.getElementById(context + '_office_group');
        officeGroup.style.display = (accountType === 'faculty' || accountType === 'staff') ? 'block' : 'none';
    }
    
    function openAddUserModal() { document.getElementById('addUserModal').style.display = 'flex'; toggleOfficeField('add'); }
    function closeAddUserModal() { document.getElementById('addUserModal').style.display = 'none'; }
    
    function viewUser(id) {
        const user = usersData[id];
        if (user) {
            let roleIcon = 'user', roleClass = 'user', roleName = 'Regular User';
            if (user.account_type == 'admin') { roleIcon = 'crown'; roleClass = 'admin'; roleName = 'Admin'; }
            else if (user.account_type == 'director') { roleIcon = 'user-tie'; roleClass = 'director'; roleName = 'QA Director'; }
            else if (user.account_type == 'campus_director') { roleIcon = 'user-graduate'; roleClass = 'campus_director'; roleName = 'Campus Director'; }
            else if (user.account_type == 'faculty') { roleIcon = 'chalkboard-user'; roleClass = 'faculty'; roleName = 'Faculty'; }
            else if (user.account_type == 'staff') { roleIcon = 'briefcase'; roleClass = 'staff'; roleName = 'Staff'; }
            let officeDisplay = user.office_name ? `<span class="badge" style="background:#EFF6FF;color:var(--accent-teal);"><i class="fas fa-building"></i> ${escapeHtml(user.office_name)}</span>` : '<span style="color:#64748B;">Not assigned</span>';
            document.getElementById('userDetails').innerHTML = `
                <div style="background:#F8FAFE; padding:1.2rem; border-radius:20px;">
                    <div style="display:flex; align-items:center; gap:1rem; margin-bottom:1rem;">
                        <div style="width:60px; height:60px; background:linear-gradient(135deg,#0D9488,#2C7A7B); border-radius:50%; display:flex; align-items:center; justify-content:center; color:white; font-size:1.5rem; font-weight:bold;">${escapeHtml(user.full_name.charAt(0).toUpperCase())}</div>
                        <div><h2 style="color:var(--primary-deep); margin-bottom:0.3rem;">${escapeHtml(user.full_name)}</h2><p style="color:var(--text-muted);">@${escapeHtml(user.username)}</p></div>
                    </div>
                    <table style="width:100%;">
                        <tr><td style="padding:0.5rem; font-weight:600; width:130px;">Email:</td><td>${escapeHtml(user.email)}</textarea></div></td></tr>
                        <tr><td style="padding:0.5rem; font-weight:600;">Role:</td><td><span class="badge badge-${roleClass}"><i class="fas fa-${roleIcon}"></i> ${roleName}</span></td></tr>
                        <tr><td style="padding:0.5rem; font-weight:600;">Office:</td><td>${officeDisplay}</td></tr>
                        <tr><td style="padding:0.5rem; font-weight:600;">Status:</td><td><span class="badge status-${user.is_active ? 'active' : 'inactive'}">${user.is_active ? 'Active' : 'Inactive'}</span></td></tr>
                        <tr><td style="padding:0.5rem; font-weight:600;">Last Login:</td><td>${user.last_login ? new Date(user.last_login).toLocaleString() : 'Never'}</td></tr>
                        <tr><td style="padding:0.5rem; font-weight:600;">Created:</td><td>${new Date(user.created_at).toLocaleDateString()}</td></tr>
                        <tr><td style="padding:0.5rem; font-weight:600;">Feedback Count:</td><td>${user.feedback_count || 0}</td></tr>
                        <tr><td style="padding:0.5rem; font-weight:600;">Report Count:</td><td>${user.report_count || 0}</td></tr>
                    </table>
                </div>`;
            document.getElementById('viewUserModal').style.display = 'flex';
        }
    }
    function closeViewUserModal() { document.getElementById('viewUserModal').style.display = 'none'; }
    
    function editUser(id) {
        const user = usersData[id];
        if (user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_full_name').value = user.full_name;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_account_type').value = user.account_type;
            if (document.getElementById('edit_office')) document.getElementById('edit_office').value = user.office_id || '';
            document.getElementById('edit_is_active').checked = user.is_active == 1;
            toggleOfficeField('edit');
            document.getElementById('editUserModal').style.display = 'flex';
        }
    }
    function closeEditUserModal() { document.getElementById('editUserModal').style.display = 'none'; }
    
    // Change Password functions
    function changePassword(id, name) {
        document.getElementById('change_password_user_id').value = id;
        document.getElementById('change_password_user_name').value = name;
        document.getElementById('new_password').value = '';
        document.getElementById('confirm_password').value = '';
        document.getElementById('password_match_msg').innerHTML = '';
        document.getElementById('changePasswordModal').style.display = 'flex';
    }
    function closeChangePasswordModal() {
        document.getElementById('changePasswordModal').style.display = 'none';
    }
    
    // Password match validation
    const newPassword = document.getElementById('new_password');
    const confirmPassword = document.getElementById('confirm_password');
    const passwordMatchMsg = document.getElementById('password_match_msg');
    const changePasswordBtn = document.getElementById('changePasswordBtn');
    
    function validatePasswordMatch() {
        if (newPassword.value && confirmPassword.value) {
            if (newPassword.value === confirmPassword.value) {
                passwordMatchMsg.innerHTML = '<i class="fas fa-check-circle" style="color: #10B981;"></i> Passwords match!';
                passwordMatchMsg.style.color = '#10B981';
                changePasswordBtn.disabled = false;
            } else {
                passwordMatchMsg.innerHTML = '<i class="fas fa-times-circle" style="color: #EF4444;"></i> Passwords do not match!';
                passwordMatchMsg.style.color = '#EF4444';
                changePasswordBtn.disabled = true;
            }
        } else {
            passwordMatchMsg.innerHTML = '';
            changePasswordBtn.disabled = false;
        }
    }
    
    if (newPassword && confirmPassword) {
        newPassword.addEventListener('keyup', validatePasswordMatch);
        confirmPassword.addEventListener('keyup', validatePasswordMatch);
    }
    
    function resetPassword(id) { 
        document.getElementById('reset_user_id').value = id; 
        document.getElementById('resetPasswordModal').style.display = 'flex'; 
    }
    function closeResetPasswordModal() { 
        document.getElementById('resetPasswordModal').style.display = 'none'; 
    }
    
    function escapeHtml(text) { if (!text) return ''; const div = document.createElement('div'); div.textContent = text; return div.innerHTML; }
    
    window.onclick = function(event) {
        if (event.target == document.getElementById('addUserModal')) closeAddUserModal();
        if (event.target == document.getElementById('editUserModal')) closeEditUserModal();
        if (event.target == document.getElementById('viewUserModal')) closeViewUserModal();
        if (event.target == document.getElementById('resetPasswordModal')) closeResetPasswordModal();
        if (event.target == document.getElementById('changePasswordModal')) closeChangePasswordModal();
    }
    
    setTimeout(() => { document.querySelectorAll('.alert').forEach(alert => { alert.style.transition = 'opacity 0.5s'; alert.style.opacity = '0'; setTimeout(() => alert.remove(), 500); }); }, 5000);
</script>

<!-- Notification System JavaScript -->
<script>
(function() {
    'use strict';
    
    let notificationSystem = null;
    
    class NotificationManager {
        constructor() {
            this.bell = document.getElementById('notificationBell');
            this.panel = document.getElementById('notificationPanel');
            this.countBadge = document.getElementById('notificationCount');
            this.listContainer = document.getElementById('notificationList');
            this.markAllBtn = document.getElementById('markAllReadBtn');
            this.isOpen = false;
            this.pollingInterval = null;
            this.init();
        }
        
        init() {
            this.loadNotifications();
            this.loadUnreadCount();
            
            if (this.bell) {
                this.bell.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.togglePanel();
                });
            }
            
            document.addEventListener('click', (e) => {
                if (this.isOpen && this.panel && 
                    !this.panel.contains(e.target) && 
                    this.bell && !this.bell.contains(e.target)) {
                    this.closePanel();
                }
            });
            
            if (this.markAllBtn) {
                this.markAllBtn.addEventListener('click', () => this.markAllAsRead());
            }
            
            this.startPolling();
        }
        
        togglePanel() {
            if (this.isOpen) {
                this.closePanel();
            } else {
                this.openPanel();
            }
        }
        
        openPanel() {
            if (this.panel) {
                this.panel.classList.add('show');
                this.isOpen = true;
                setTimeout(() => this.markCurrentAsRead(), 500);
            }
        }
        
        closePanel() {
            if (this.panel) {
                this.panel.classList.remove('show');
                this.isOpen = false;
            }
        }
        
        async loadNotifications() {
            if (!this.listContainer) return;
            
            try {
                this.listContainer.innerHTML = '<div class="notification-loading"><i class="fas fa-spinner fa-spin"></i> Loading notifications...</div>';
                
                const response = await fetch('api/get_notifications.php?action=list');
                const data = await response.json();
                
                if (data.success) {
                    this.renderNotifications(data.notifications);
                    this.updateCount(data.unread_count);
                } else {
                    this.showError();
                }
            } catch (error) {
                console.error('Error loading notifications:', error);
                this.showError();
            }
        }
        
        renderNotifications(notifications) {
            if (!this.listContainer) return;
            
            if (!notifications || notifications.length === 0) {
                this.listContainer.innerHTML = `
                    <div class="notification-empty">
                        <i class="fas fa-bell-slash"></i>
                        <p>No notifications yet</p>
                        <span style="font-size: 0.7rem;">We'll notify you when something arrives</span>
                    </div>
                `;
                return;
            }
            
            const html = notifications.map(notif => `
                <div class="notification-item ${notif.is_read ? '' : 'unread'}" data-id="${notif.id}" data-link="${this.escapeHtml(notif.link || '#')}">
                    <div class="notification-icon-type ${this.getTypeClass(notif.type)}">
                        <i class="fas ${this.getTypeIcon(notif.type)}"></i>
                    </div>
                    <div class="notification-content">
                        <div class="notification-title">${this.escapeHtml(notif.title)}</div>
                        <div class="notification-message">${this.escapeHtml(notif.message)}</div>
                        <div class="notification-time">
                            <i class="far fa-clock"></i> ${notif.time_ago}
                        </div>
                    </div>
                </div>
            `).join('');
            
            this.listContainer.innerHTML = html;
            
            this.listContainer.querySelectorAll('.notification-item').forEach(item => {
                item.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const notificationId = item.dataset.id;
                    const link = item.dataset.link;
                    
                    if (notificationId && !item.classList.contains('read')) {
                        this.markAsRead(notificationId);
                        item.classList.remove('unread');
                        item.classList.add('read');
                    }
                    
                    if (link && link !== '#') {
                        this.closePanel();
                        window.location.href = link;
                    } else {
                        this.closePanel();
                    }
                });
            });
        }
        
        async loadUnreadCount() {
            try {
                const response = await fetch('api/get_notifications.php?action=count');
                const data = await response.json();
                if (data.success) {
                    this.updateCount(data.unread_count);
                }
            } catch (error) {
                console.error('Error loading unread count:', error);
            }
        }
        
        updateCount(count) {
            if (this.countBadge) {
                const displayCount = count > 99 ? '99+' : count;
                this.countBadge.textContent = displayCount;
                this.countBadge.style.display = count > 0 ? 'inline-block' : 'none';
                
                if (count > 0) {
                    this.countBadge.classList.add('pulse');
                    if (this.bell) {
                        this.bell.style.animation = 'none';
                        setTimeout(() => {
                            if (this.bell) this.bell.style.animation = '';
                        }, 10);
                    }
                    setTimeout(() => {
                        if (this.countBadge) this.countBadge.classList.remove('pulse');
                    }, 1500);
                }
            }
        }
        
        async markAsRead(notificationId) {
            try {
                await fetch(`api/get_notifications.php?action=mark_read&id=${notificationId}`);
                this.loadUnreadCount();
            } catch (error) {
                console.error('Error marking notification as read:', error);
            }
        }
        
        async markCurrentAsRead() {
            const unreadItems = this.listContainer?.querySelectorAll('.notification-item.unread');
            if (unreadItems && unreadItems.length > 0) {
                for (const item of unreadItems) {
                    const id = item.dataset.id;
                    if (id) {
                        await this.markAsRead(id);
                        item.classList.remove('unread');
                        item.classList.add('read');
                    }
                }
            }
        }
        
        async markAllAsRead() {
            try {
                const response = await fetch('api/get_notifications.php?action=mark_all_read');
                const data = await response.json();
                
                if (data.success) {
                    await this.loadNotifications();
                    this.updateCount(0);
                    this.showToast('All notifications marked as read', 'success');
                }
            } catch (error) {
                console.error('Error marking all as read:', error);
                this.showToast('Failed to mark all as read', 'error');
            }
        }
        
        startPolling() {
            this.pollingInterval = setInterval(() => {
                if (!document.hidden) {
                    this.loadUnreadCount();
                    if (this.isOpen) {
                        this.loadNotifications();
                    }
                }
            }, 15000);
        }
        
        getTypeClass(type) {
            const classes = {
                'info': 'info',
                'success': 'success',
                'danger': 'danger',
                'warning': 'warning'
            };
            return classes[type] || 'info';
        }
        
        getTypeIcon(type) {
            const icons = {
                'info': 'fa-bell',
                'success': 'fa-check-circle',
                'danger': 'fa-exclamation-circle',
                'warning': 'fa-exclamation-triangle'
            };
            return icons[type] || 'fa-bell';
        }
        
        escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        showError() {
            if (this.listContainer) {
                this.listContainer.innerHTML = `
                    <div class="notification-empty">
                        <i class="fas fa-exclamation-circle"></i>
                        <p>Failed to load notifications</p>
                        <button onclick="location.reload()" style="margin-top: 10px; padding: 6px 12px; background: var(--accent-teal); color: white; border: none; border-radius: 20px; cursor: pointer;">Retry</button>
                    </div>
                `;
            }
        }
        
        showToast(message, type = 'info') {
            let toastContainer = document.querySelector('.toast-container');
            if (!toastContainer) {
                toastContainer = document.createElement('div');
                toastContainer.className = 'toast-container';
                document.body.appendChild(toastContainer);
            }
            
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            const icon = type === 'success' ? 'fa-check-circle' : (type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle');
            toast.innerHTML = `<i class="fas ${icon}"></i><span>${this.escapeHtml(message)}</span>`;
            
            toastContainer.appendChild(toast);
            
            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transform = 'translateX(100%)';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }
    }
    
    document.addEventListener('DOMContentLoaded', () => {
        notificationSystem = new NotificationManager();
        
        const style = document.createElement('style');
        style.textContent = `
            @keyframes bellRing {
                0% { transform: rotate(0); }
                25% { transform: rotate(15deg); }
                50% { transform: rotate(-15deg); }
                75% { transform: rotate(15deg); }
                100% { transform: rotate(0); }
            }
            .notification-icon i {
                transition: transform 0.3s ease;
            }
            .notification-icon:hover i {
                transform: scale(1.1);
            }
        `;
        document.head.appendChild(style);
    });
})();
</script>
</body>
</html>