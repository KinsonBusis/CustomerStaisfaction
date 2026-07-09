<?php
// includes/init.php
// Central initialization file - FINAL FIXED VERSION

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database configuration FIRST (this creates all tables and core functions)
require_once __DIR__ . '/../config/database.php';

// ============================================
// FUNCTION FILES - Loaded with guards
// ============================================

// List of function files to load (in order of dependency)
$function_files = [
    'auth_functions.php',          // Authentication functions
    'feedback_functions.php',      // Feedback CRUD operations
    'stats_functions.php',         // Statistics and analytics
    'monthly_report_functions.php', // Monthly report generation
    'notification_functions.php',  // Notification system
    'office_user_functions.php',    // Office user management
    'report_functions.php'         // Report helper functions
];

foreach ($function_files as $file) {
    $path = __DIR__ . '/' . $file;
    if (file_exists($path)) {
        require_once $path;
    } else {
        error_log("Warning: Function file not found: $path");
    }
}

// ============================================
// TABLE VALIDATION AND CREATION
// ============================================

/**
 * Check if submitted_reports table exists and has required columns
 * This is a safety check in case the main table creation missed something
 */
function ensureSubmittedReportsTableComplete() {
    try {
        $pdo = getDBConnection();
        
        // Check if report_office_id column exists (for newer schema)
        $check_column = $pdo->query("SELECT column_name FROM information_schema.columns 
                                     WHERE table_name = 'submitted_reports' AND column_name = 'report_office_id'");
        if ($check_column->rowCount() == 0) {
            // Add the column if it doesn't exist
            $pdo->exec("ALTER TABLE submitted_reports ADD COLUMN IF NOT EXISTS report_office_id INTEGER REFERENCES offices(id) ON DELETE SET NULL");
            error_log("Added missing report_office_id column to submitted_reports table");
        }
        
        // Check if report_office column still exists (old schema) and migrate data
        $check_old_column = $pdo->query("SELECT column_name FROM information_schema.columns 
                                        WHERE table_name = 'submitted_reports' AND column_name = 'report_office'");
        if ($check_old_column->rowCount() > 0 && $check_column->rowCount() > 0) {
            // Migrate data from old text column to new ID column
            $pdo->exec("UPDATE submitted_reports sr 
                        SET report_office_id = o.id 
                        FROM offices o 
                        WHERE sr.report_office = o.office_name 
                        AND sr.report_office IS NOT NULL 
                        AND sr.report_office != '' 
                        AND sr.report_office_id IS NULL");
            error_log("Migrated report_office data to report_office_id");
        }
        
    } catch (PDOException $e) {
        error_log("Error ensuring submitted_reports table: " . $e->getMessage());
    }
}

/**
 * Ensure feedback_details table has office_id column
 */
function ensureFeedbackDetailsComplete() {
    try {
        $pdo = getDBConnection();
        
        // Check if office_id column exists
        $check_column = $pdo->query("SELECT column_name FROM information_schema.columns 
                                     WHERE table_name = 'feedback_details' AND column_name = 'office_id'");
        if ($check_column->rowCount() == 0) {
            $pdo->exec("ALTER TABLE feedback_details ADD COLUMN office_id INTEGER REFERENCES offices(id) ON DELETE SET NULL");
            error_log("Added missing office_id column to feedback_details table");
        }
        
        // Migrate data from unit_office to office_id
        $pdo->exec("UPDATE feedback_details fd 
                    SET office_id = o.id 
                    FROM offices o 
                    WHERE fd.unit_office = o.office_name 
                    AND fd.unit_office IS NOT NULL 
                    AND fd.unit_office != '' 
                    AND fd.office_id IS NULL");
        
        // Migrate data from complaint_office to office_id
        $pdo->exec("UPDATE feedback_details fd 
                    SET office_id = o.id 
                    FROM offices o 
                    WHERE fd.complaint_office = o.office_name 
                    AND fd.complaint_office IS NOT NULL 
                    AND fd.complaint_office != '' 
                    AND fd.office_id IS NULL");
        
    } catch (PDOException $e) {
        error_log("Error ensuring feedback_details table: " . $e->getMessage());
    }
}

/**
 * Ensure users table has office_id column
 */
function ensureUsersTableComplete() {
    try {
        $pdo = getDBConnection();
        
        // Check if office_id column exists
        $check_column = $pdo->query("SELECT column_name FROM information_schema.columns 
                                     WHERE table_name = 'users' AND column_name = 'office_id'");
        if ($check_column->rowCount() == 0) {
            $pdo->exec("ALTER TABLE users ADD COLUMN office_id INTEGER REFERENCES offices(id) ON DELETE SET NULL");
            error_log("Added missing office_id column to users table");
        }
        
        // If old office column exists with text data, migrate it
        $check_old_column = $pdo->query("SELECT column_name FROM information_schema.columns 
                                        WHERE table_name = 'users' AND column_name = 'office'");
        if ($check_old_column->rowCount() > 0) {
            $pdo->exec("UPDATE users SET office_id = offices.id 
                        FROM offices 
                        WHERE users.office = offices.office_name 
                        AND users.office IS NOT NULL 
                        AND users.office != '' 
                        AND users.office_id IS NULL");
            error_log("Migrated user office data to office_id");
        }
        
    } catch (PDOException $e) {
        error_log("Error ensuring users table: " . $e->getMessage());
    }
}

/**
 * Create notifications table if not exists (backup check)
 */
function ensureNotificationsTableExists() {
    try {
        $pdo = getDBConnection();
        
        $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
            id SERIAL PRIMARY KEY,
            user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(50) DEFAULT 'info',
            link VARCHAR(255),
            is_read BOOLEAN DEFAULT false,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            read_at TIMESTAMP
        )");
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_user_id ON notifications(user_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_is_read ON notifications(is_read)");
        
    } catch (PDOException $e) {
        error_log("Error creating notifications table: " . $e->getMessage());
    }
}

/**
 * Create activity_log table if not exists (backup check)
 */
function ensureActivityLogTableExists() {
    try {
        $pdo = getDBConnection();
        
        $pdo->exec("CREATE TABLE IF NOT EXISTS activity_log (
            id SERIAL PRIMARY KEY,
            user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
            action VARCHAR(100) NOT NULL,
            details TEXT,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_activity_log_user_id ON activity_log(user_id)");
        
    } catch (PDOException $e) {
        error_log("Error creating activity_log table: " . $e->getMessage());
    }
}

// ============================================
// RUN ALL TABLE VALIDATION FUNCTIONS
// ============================================

// Note: The main ensureAllTablesExist() in database.php already creates 
// all tables. These are just additional safety checks for specific columns.

try {
    ensureSubmittedReportsTableComplete();
    ensureFeedbackDetailsComplete();
    ensureUsersTableComplete();
    ensureNotificationsTableExists();
    ensureActivityLogTableExists();
} catch (Exception $e) {
    error_log("Error in table validation: " . $e->getMessage());
}

// ============================================
// HELPER FUNCTIONS THAT DON'T FIT ELSEWHERE
// ============================================

/**
 * Get current user's office ID from session
 */
function getCurrentUserOfficeId() {
    return isset($_SESSION['office_id']) ? (int)$_SESSION['office_id'] : null;
}

/**
 * Get current user's office name from session
 */
function getCurrentUserOfficeName() {
    return isset($_SESSION['office']) ? $_SESSION['office'] : '';
}

/**
 * Check if current user is associated with an office
 */
function userHasOffice() {
    return !empty(getCurrentUserOfficeId());
}

/**
 * Get system setting value
 */
function getSystemSetting($key, $default = null) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result['setting_value'] : $default;
    } catch (Exception $e) {
        error_log("Error getting system setting: " . $e->getMessage());
        return $default;
    }
}

/**
 * Update system setting
 */
function updateSystemSetting($key, $value) {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value, updated_at) 
                               VALUES (?, ?, CURRENT_TIMESTAMP) 
                               ON CONFLICT (setting_key) 
                               DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP");
        return $stmt->execute([$key, $value]);
    } catch (Exception $e) {
        error_log("Error updating system setting: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if system is in maintenance mode
 */
function isMaintenanceMode() {
    $maintenance = getSystemSetting('maintenance_mode', '0');
    return $maintenance == '1';
}

/**
 * Get items per page setting
 */
function getItemsPerPage() {
    return (int)getSystemSetting('items_per_page', 10);
}

// ============================================
// SESSION CLEANUP AND VALIDATION
// ============================================

/**
 * Validate user session (check if user still exists and is active)
 */
function validateUserSession() {
    if (!isset($_SESSION['user_id'])) {
        return true; // No session to validate
    }
    
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT is_active, account_type, office_id FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user || !$user['is_active']) {
            // User no longer exists or is inactive
            session_destroy();
            header("Location: login.php?error=account_disabled");
            exit();
        }
        
        // Update session with latest data
        if (isset($user['account_type']) && $user['account_type'] != $_SESSION['account_type']) {
            $_SESSION['account_type'] = $user['account_type'];
        }
        
        if (isset($user['office_id']) && $user['office_id'] != ($_SESSION['office_id'] ?? null)) {
            $_SESSION['office_id'] = $user['office_id'];
            if ($user['office_id']) {
                $office_name = getOfficeNameById($user['office_id']);
                $_SESSION['office'] = $office_name;
            }
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Error validating user session: " . $e->getMessage());
        return true; // Don't break on error
    }
}

// Validate session if user is logged in
if (isset($_SESSION['user_id'])) {
    validateUserSession();
}

// ============================================
// COMPATIBILITY FUNCTIONS (for old code)
// ============================================

/**
 * Alias for getCurrentUserOfficeName() - for backward compatibility
 */
function getUserOffice() {
    return getCurrentUserOfficeName();
}

/**
 * Alias for getCurrentUserOfficeId() - for backward compatibility
 */
function getUserOfficeId() {
    return getCurrentUserOfficeId();
}

// NOTE: redirectToDashboard() is defined in auth_functions.php
// Do NOT redeclare it here!

?>