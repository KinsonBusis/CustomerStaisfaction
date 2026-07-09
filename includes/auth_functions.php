<?php
// includes/auth_functions.php - UPDATED with report signature functions

if (function_exists('loginUser')) {
    return;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/notification_functions.php';

/**
 * Register a new user
 */
function registerUser($username, $email, $password, $full_name, $account_type = 'user', $office_id = null) {
    try {
        $pdo = getDBConnection();
        
        $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        
        if ($stmt->rowCount() > 0) {
            return ['success' => false, 'message' => 'Username or email already exists'];
        }
        
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        $sql = "INSERT INTO users (username, email, password, full_name, account_type, office_id, is_active, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, true, CURRENT_TIMESTAMP)";
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$username, $email, $hashed_password, $full_name, $account_type, $office_id])) {
            $new_user_id = $pdo->lastInsertId();
            
            if (function_exists('sendWelcomeNotification')) {
                sendWelcomeNotification($new_user_id, $full_name);
            }
            return ['success' => true, 'message' => 'Registration successful!'];
        }
        return ['success' => false, 'message' => 'Registration failed.'];
        
    } catch (PDOException $e) {
        error_log("Registration error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Registration failed: ' . $e->getMessage()];
    }
}

/**
 * Login user
 */
function loginUser($username, $password) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT u.id, u.username, u.email, u.password, u.account_type, u.full_name, 
                       u.office_id, o.office_name, u.is_active 
                FROM users u
                LEFT JOIN offices o ON u.office_id = o.id
                WHERE u.username = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            return ['success' => false, 'message' => 'Invalid username or password'];
        }
        
        if (!$user['is_active']) {
            return ['success' => false, 'message' => 'Account is deactivated.'];
        }
        
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['account_type'] = $user['account_type'];
            $_SESSION['office_id'] = $user['office_id'];
            $_SESSION['office'] = $user['office_name'] ?? '';
            $_SESSION['logged_in'] = true;
            
            updateLastLogin($user['id']);
            
            return ['success' => true, 'message' => 'Login successful!'];
        }
        
        return ['success' => false, 'message' => 'Invalid username or password'];
        
    } catch (PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Login failed.'];
    }
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

/**
 * Require login
 */
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
}

/**
 * Require role
 */
function requireRole($role) {
    requireLogin();
    if ($_SESSION['account_type'] !== $role) {
        redirectToDashboard();
        exit();
    }
}

/**
 * Redirect to appropriate dashboard
 */
function redirectToDashboard() {
    if (!isset($_SESSION['account_type'])) {
        header("Location: login.php");
        exit();
    }
    
    switch ($_SESSION['account_type']) {
        case 'admin':
            header("Location: admin_dashboard.php");
            break;
        case 'director':
            header("Location: director_dashboard.php");
            break;
        case 'campus_director':
            header("Location: campus_director_dashboard.php");
            break;
        case 'faculty':
        case 'staff':
            header("Location: faculty_staff_dashboard.php");
            break;
        default:
            header("Location: user_dashboard.php");
    }
    exit();
}

/**
 * Logout
 */
function logout() {
    $_SESSION = array();
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time()-3600, '/');
    }
    session_destroy();
    header("Location: login.php");
    exit();
}

/**
 * Get current user
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'email' => $_SESSION['email'],
        'full_name' => $_SESSION['full_name'],
        'account_type' => $_SESSION['account_type'],
        'original_account_type' => $_SESSION['original_account_type'] ?? $_SESSION['account_type'],
        'office_id' => $_SESSION['office_id'] ?? null,
        'office' => $_SESSION['office'] ?? ''
    ];
}

/**
 * Check user type functions
 */
function isCampusDirector() {
    return isset($_SESSION['account_type']) && $_SESSION['account_type'] === 'campus_director';
}

function isQADirector() {
    return isset($_SESSION['account_type']) && $_SESSION['account_type'] === 'director';
}

function isAdmin() {
    return isset($_SESSION['account_type']) && $_SESSION['account_type'] === 'admin';
}

function isFacultyStaff() {
    return isset($_SESSION['account_type']) && 
           ($_SESSION['account_type'] === 'faculty' || $_SESSION['account_type'] === 'staff');
}

/**
 * Get user registration date
 */
function getUserRegistrationDate($user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "SELECT created_at FROM users WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result['created_at'] : null;
    } catch (Exception $e) {
        error_log("Error getting user registration date: " . $e->getMessage());
        return null;
    }
}

/**
 * Get pending reports count for a user
 */
function getPendingReportsCount($user_id) {
    try {
        $pdo = getDBConnection();
        
        $check = $pdo->query("SELECT to_regclass('public.submitted_reports')");
        if (!$check || !$check->fetchColumn()) {
            return 0;
        }
        
        $sql = "SELECT COUNT(*) FROM submitted_reports 
                WHERE submitted_by = ? AND status = 'pending'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id]);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        error_log("Error in getPendingReportsCount: " . $e->getMessage());
        return 0;
    }
}

/**
 * Check if report already submitted for a period
 */
function hasSubmittedReport($user_id, $year, $month, $office_id = null) {
    try {
        $pdo = getDBConnection();
        
        $check = $pdo->query("SELECT to_regclass('public.submitted_reports')");
        if (!$check || !$check->fetchColumn()) {
            return false;
        }
        
        $sql = "SELECT id FROM submitted_reports 
                WHERE submitted_by = ? AND report_year = ? AND report_month = ? 
                AND status != 'rejected'";
        $params = [$user_id, $year, $month];
        
        if ($office_id !== null) {
            $sql .= " AND report_office_id = ?";
            $params[] = $office_id;
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ? true : false;
    } catch (Exception $e) {
        error_log("Error in hasSubmittedReport: " . $e->getMessage());
        return false;
    }
}

/**
 * Submit report to director
 */
function submitReportToDirector($data) {
    try {
        $pdo = getDBConnection();
        
        $required = ['report_title', 'report_month', 'report_year', 'submitted_by', 'report_type'];
        foreach ($required as $field) {
            if (empty($data[$field])) {
                return ['success' => false, 'message' => "Missing required field: $field"];
            }
        }
        
        if ($data['report_type'] === 'office_card' && empty($data['report_office_id'])) {
            return ['success' => false, 'message' => 'Office is required for Office Report Card'];
        }
        
        if (hasSubmittedReport($data['submitted_by'], $data['report_year'], $data['report_month'], $data['report_office_id'] ?? null)) {
            return ['success' => false, 'message' => 'You have already submitted a report for this month and office'];
        }
        
        $sql = "INSERT INTO submitted_reports (
            report_title, report_office_id, report_month, report_year, 
            report_notes, submitted_by, status, submitted_at, report_type, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, 'pending', CURRENT_TIMESTAMP, ?, CURRENT_TIMESTAMP)
        RETURNING id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $data['report_title'],
            $data['report_office_id'] ?? null,
            $data['report_month'],
            $data['report_year'],
            $data['report_notes'] ?? null,
            $data['submitted_by'],
            $data['report_type']
        ]);
        
        $report_id = $stmt->fetchColumn();
        
        // Get submitter name
        $submitter_name = $_SESSION['full_name'] ?? 'An admin';
        
        // Notify admins/directors about new report
        if (function_exists('notifyAdminsNewReport')) {
            notifyAdminsNewReport($report_id, $data['report_title'], $submitter_name);
        }
        
        return [
            'success' => true, 
            'message' => 'Report submitted successfully to the Director!',
            'report_id' => $report_id
        ];
        
    } catch (PDOException $e) {
        error_log("Error submitting report: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Update report status (approve/reject) - WITH NOTIFICATION
 */
function updateReportStatus($report_id, $status, $approved_by, $remarks = null) {
    try {
        $pdo = getDBConnection();
        
        $sql = "UPDATE submitted_reports 
                SET status = ?, approved_by = ?, approved_at = CURRENT_TIMESTAMP, approval_remarks = ?
                WHERE id = ? AND status = 'pending'";
        
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([$status, $approved_by, $remarks, $report_id]);
        
        if ($result && $stmt->rowCount() > 0) {
            // Get the report to send notification
            $report_sql = "SELECT sr.*, u.full_name as submitter_name, u.email as submitter_email
                          FROM submitted_reports sr
                          JOIN users u ON sr.submitted_by = u.id
                          WHERE sr.id = ?";
            $report_stmt = $pdo->prepare($report_sql);
            $report_stmt->execute([$report_id]);
            $report = $report_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($report && function_exists('sendReportStatusNotification')) {
                // Send notification to the submitter
                sendReportStatusNotification(
                    $report['submitted_by'], 
                    $report['report_title'], 
                    $status, 
                    $remarks,
                    $report_id
                );
            }
            
            return ['success' => true, 'message' => "Report has been {$status} successfully"];
        }
        
        return ['success' => false, 'message' => 'Report not found or already processed'];
        
    } catch (Exception $e) {
        error_log("Error updating report status: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Get user submitted reports
 */
function getUserSubmittedReports($user_id) {
    try {
        $pdo = getDBConnection();
        
        $check = $pdo->query("SELECT to_regclass('public.submitted_reports')");
        if (!$check || !$check->fetchColumn()) {
            return [];
        }
        
        $sql = "SELECT sr.*, 
                COALESCE(o.office_name, 'All Offices') as report_office_name,
                a.full_name as approved_by_name,
                TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
                TO_CHAR(sr.submitted_at, 'HH12:MI AM') as submitted_time,
                TO_CHAR(sr.approved_at, 'FMMonth DD, YYYY') as approved_date,
                TO_CHAR(sr.approved_at, 'HH12:MI AM') as approved_time,
                CASE 
                    WHEN sr.report_type = 'csf_summary' THEN 'CSF Summary Report'
                    WHEN sr.report_type = 'office_card' THEN 'Office Report Card'
                    ELSE 'Unknown Report Type'
                END as report_type_display
                FROM submitted_reports sr
                LEFT JOIN offices o ON sr.report_office_id = o.id
                LEFT JOIN users a ON sr.approved_by = a.id
                WHERE sr.submitted_by = ?
                ORDER BY 
                    CASE sr.status 
                        WHEN 'pending' THEN 1 
                        WHEN 'approved' THEN 2 
                        ELSE 3 
                    END,
                    sr.submitted_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting user submissions: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all reports for director
 */
function getAllReportsForDirector() {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT sr.*, 
                COALESCE(o.office_name, 'All Offices') as report_office_name,
                u.full_name as submitted_by_name, 
                u.username as submitted_by_username,
                u.email as submitted_by_email,
                a.full_name as approved_by_name,
                TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
                TO_CHAR(sr.submitted_at, 'HH12:MI AM') as submitted_time,
                TO_CHAR(sr.approved_at, 'FMMonth DD, YYYY') as approved_date,
                TO_CHAR(sr.approved_at, 'HH12:MI AM') as approved_time,
                CASE 
                    WHEN sr.report_type = 'csf_summary' THEN 'CSF Summary Report'
                    WHEN sr.report_type = 'office_card' THEN 'Office Report Card'
                    ELSE 'Unknown Report Type'
                END as report_type_display
                FROM submitted_reports sr
                LEFT JOIN offices o ON sr.report_office_id = o.id
                LEFT JOIN users u ON sr.submitted_by = u.id
                LEFT JOIN users a ON sr.approved_by = a.id
                ORDER BY 
                    CASE sr.status 
                        WHEN 'pending' THEN 1 
                        WHEN 'approved' THEN 2 
                        ELSE 3 
                    END,
                    sr.submitted_at DESC";
        
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting all reports: " . $e->getMessage());
        return [];
    }
}

/**
 * Get user by ID
 */
function getUserById($user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "SELECT u.id, u.username, u.email, u.full_name, u.account_type, u.is_active, 
                       u.created_at, u.last_login, u.office_id, o.office_name as office_name
                FROM users u
                LEFT JOIN offices o ON u.office_id = o.id
                WHERE u.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting user by ID: " . $e->getMessage());
        return false;
    }
}

/**
 * Update last login
 */
function updateLastLogin($user_id) {
    try {
        $pdo = getDBConnection();
        $sql = "UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$user_id]);
    } catch (Exception $e) {
        error_log("Error updating last login: " . $e->getMessage());
        return false;
    }
}

/**
 * Change user password
 */
function changeUserPassword($user_id, $new_password) {
    try {
        $pdo = getDBConnection();
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $sql = "UPDATE users SET password = ? WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$hashed_password, $user_id]);
    } catch (Exception $e) {
        error_log("Error changing password: " . $e->getMessage());
        return false;
    }
}

// ============================================
// REPORT SIGNATURE FUNCTIONS - DYNAMIC NAMES
// ============================================

/**
 * Get Admin user (for Prepared by signature)
 * Returns the first active admin user
 */
function getAdminUser() {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE account_type = 'admin' AND is_active = true ORDER BY id ASC LIMIT 1");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            return [
                'id' => $result['id'],
                'name' => $result['full_name'],
                'email' => $result['email'],
                'title' => 'Chairperson, Customer Satisfaction Assessment Team'
            ];
        }
        
        // Fallback if no admin found
        return [
            'id' => null,
            'name' => 'DEXTER T. HINAYON',
            'email' => 'admin@bisu.edu.ph',
            'title' => 'Chairperson, Customer Satisfaction Assessment Team'
        ];
    } catch (Exception $e) {
        error_log("Error getting Admin user: " . $e->getMessage());
        return [
            'id' => null,
            'name' => 'DEXTER T. HINAYON',
            'email' => 'admin@bisu.edu.ph',
            'title' => 'Chairperson, Customer Satisfaction Assessment Team'
        ];
    }
}

/**
 * Get QA Director (account_type = 'director')
 * Returns the first active QA Director user
 */
function getQADirector() {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE account_type = 'director' AND is_active = true ORDER BY id ASC LIMIT 1");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            return [
                'id' => $result['id'],
                'name' => $result['full_name'],
                'email' => $result['email'],
                'title' => 'Campus Quality Assurance Director'
            ];
        }
        
        // Fallback if no QA Director found
        return [
            'id' => null,
            'name' => 'GINA M. GALBO, EdD',
            'email' => 'qa@bisu.edu.ph',
            'title' => 'Campus Quality Assurance Director'
        ];
    } catch (Exception $e) {
        error_log("Error getting QA Director: " . $e->getMessage());
        return [
            'id' => null,
            'name' => 'GINA M. GALBO, EdD',
            'email' => 'qa@bisu.edu.ph',
            'title' => 'Campus Quality Assurance Director'
        ];
    }
}

/**
 * Get Campus Director (account_type = 'campus_director')
 * Returns the first active Campus Director user
 */
function getCampusDirector() {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE account_type = 'campus_director' AND is_active = true ORDER BY id ASC LIMIT 1");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            return [
                'id' => $result['id'],
                'name' => $result['full_name'],
                'email' => $result['email'],
                'title' => 'Campus Director'
            ];
        }
        
        // Fallback if no Campus Director found
        return [
            'id' => null,
            'name' => 'LUZMINDA G. MACHETE, EdD',
            'email' => 'director@bisu.edu.ph',
            'title' => 'Campus Director'
        ];
    } catch (Exception $e) {
        error_log("Error getting Campus Director: " . $e->getMessage());
        return [
            'id' => null,
            'name' => 'LUZMINDA G. MACHETE, EdD',
            'email' => 'director@bisu.edu.ph',
            'title' => 'Campus Director'
        ];
    }
}

/**
 * Get all signature names at once (for efficiency)
 */
function getAllSignatureUsers() {
    return [
        'admin' => getAdminUser(),
        'qa_director' => getQADirector(),
        'campus_director' => getCampusDirector()
    ];
}
?>