<?php
// includes/office_user_functions.php - COMPLETELY FIXED VERSION
// Added function guards and explicit column selection

// Guard clause to prevent redeclaration
if (function_exists('getOfficeMembers')) {
    return;
}

/**
 * Get office members (users belonging to an office)
 * FIXED: Added explicit column selection instead of SELECT *
 */
function getOfficeMembers($office_id, $account_types = null) {
    try {
        $pdo = getDBConnection();
        
        // Explicit column list instead of SELECT *
        $sql = "SELECT u.id, u.username, u.full_name, u.email, u.account_type, 
                       u.created_at, u.last_login, u.is_active
                FROM users u
                WHERE u.office_id = ?";
        
        $params = [$office_id];
        
        if ($account_types) {
            if (is_array($account_types)) {
                $placeholders = implode(',', array_fill(0, count($account_types), '?'));
                $sql .= " AND u.account_type IN ($placeholders)";
                $params = array_merge($params, $account_types);
            } else {
                $sql .= " AND u.account_type = ?";
                $params[] = $account_types;
            }
        }
        
        $sql .= " ORDER BY u.full_name ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error getting office members: " . $e->getMessage());
        return [];
    }
}

/**
 * Get office statistics including user counts
 * FIXED: Added explicit column selection with proper COUNT queries
 */
function getOfficeDetailedStats($office_id) {
    try {
        $pdo = getDBConnection();
        
        // Use subqueries for better performance and explicit columns
        $sql = "SELECT 
                o.id,
                o.office_name,
                o.office_code,
                o.office_type,
                o.display_order,
                o.is_active,
                COALESCE((
                    SELECT COUNT(DISTINCT u.id) 
                    FROM users u 
                    WHERE u.office_id = o.id AND u.is_active = true
                ), 0) as total_members,
                COALESCE((
                    SELECT COUNT(DISTINCT u.id) 
                    FROM users u 
                    WHERE u.office_id = o.id 
                    AND u.account_type IN ('faculty', 'staff') 
                    AND u.is_active = true
                ), 0) as faculty_staff_count,
                COALESCE((
                    SELECT COUNT(DISTINCT u.id) 
                    FROM users u 
                    WHERE u.office_id = o.id 
                    AND u.account_type = 'admin' 
                    AND u.is_active = true
                ), 0) as admin_count,
                COALESCE((
                    SELECT COUNT(DISTINCT f.id) 
                    FROM feedback f
                    JOIN feedback_details fd ON f.id = fd.feedback_id
                    WHERE fd.office_id = o.id
                ), 0) as total_feedback,
                COALESCE((
                    SELECT COUNT(DISTINCT f.id) 
                    FROM feedback f
                    JOIN feedback_details fd ON f.id = fd.feedback_id
                    WHERE fd.office_id = o.id AND f.feedback_type = 'satisfaction'
                ), 0) as satisfaction_count,
                COALESCE((
                    SELECT COUNT(DISTINCT f.id) 
                    FROM feedback f
                    JOIN feedback_details fd ON f.id = fd.feedback_id
                    WHERE fd.office_id = o.id AND f.feedback_type = 'complaint'
                ), 0) as complaint_count,
                COALESCE((
                    SELECT COUNT(DISTINCT sr.id) 
                    FROM submitted_reports sr 
                    WHERE sr.report_office_id = o.id
                ), 0) as report_count,
                COALESCE((
                    SELECT COUNT(DISTINCT sr.id) 
                    FROM submitted_reports sr 
                    WHERE sr.report_office_id = o.id AND sr.status = 'approved'
                ), 0) as approved_report_count
                FROM offices o
                WHERE o.id = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$office_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result) {
            return [
                'id' => $office_id,
                'office_name' => null,
                'office_code' => null,
                'office_type' => null,
                'display_order' => 0,
                'is_active' => false,
                'total_members' => 0,
                'faculty_staff_count' => 0,
                'admin_count' => 0,
                'total_feedback' => 0,
                'satisfaction_count' => 0,
                'complaint_count' => 0,
                'report_count' => 0,
                'approved_report_count' => 0
            ];
        }
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Error getting office detailed stats: " . $e->getMessage());
        return [
            'id' => $office_id,
            'office_name' => null,
            'office_code' => null,
            'office_type' => null,
            'display_order' => 0,
            'is_active' => false,
            'total_members' => 0,
            'faculty_staff_count' => 0,
            'admin_count' => 0,
            'total_feedback' => 0,
            'satisfaction_count' => 0,
            'complaint_count' => 0,
            'report_count' => 0,
            'approved_report_count' => 0
        ];
    }
}

/**
 * Get all offices with member counts
 * FIXED: Added explicit column selection with proper JOINs
 */
function getAllOfficesWithMemberCounts() {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                o.id,
                o.office_name,
                o.office_code,
                o.office_type,
                o.display_order,
                o.is_active,
                o.description,
                o.created_at,
                COUNT(DISTINCT CASE WHEN u.is_active = true THEN u.id END) as member_count,
                COUNT(DISTINCT CASE WHEN u.account_type IN ('faculty', 'staff') AND u.is_active = true THEN u.id END) as faculty_staff_count,
                COUNT(DISTINCT f.id) as feedback_count
                FROM offices o
                LEFT JOIN users u ON o.id = u.office_id
                LEFT JOIN feedback f ON u.id = f.user_id
                WHERE o.is_active = true
                GROUP BY o.id, o.office_name, o.office_code, o.office_type, o.display_order, o.is_active, o.description, o.created_at
                ORDER BY o.display_order ASC, o.office_name ASC";
        
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error getting offices with member counts: " . $e->getMessage());
        return [];
    }
}

/**
 * Get office feedback summary for a specific period
 * NEW FUNCTION: Added for better analytics
 */
function getOfficeFeedbackSummary($office_id, $start_date = null, $end_date = null) {
    try {
        $pdo = getDBConnection();
        
        if (!$start_date) $start_date = date('Y-m-d', strtotime('-30 days'));
        if (!$end_date) $end_date = date('Y-m-d');
        
        $sql = "SELECT 
                COUNT(DISTINCT f.id) as total_feedback,
                COUNT(DISTINCT CASE WHEN f.feedback_type = 'satisfaction' THEN f.id END) as satisfaction_count,
                COUNT(DISTINCT CASE WHEN f.feedback_type = 'complaint' THEN f.id END) as complaint_count,
                AVG(CASE WHEN f.feedback_type = 'satisfaction' THEN 
                    (COALESCE(fd.responsiveness, 0) + COALESCE(fd.reliability, 0) + 
                     COALESCE(fd.access_facilities, 0) + COALESCE(fd.communication, 0) + 
                     COALESCE(fd.costs, 0) + COALESCE(fd.integrity, 0) + 
                     COALESCE(fd.assurance, 0) + COALESCE(fd.outcome, 0)) / 8.0 
                    ELSE NULL END) as avg_rating,
                COUNT(DISTINCT u.id) as unique_users,
                MIN(f.created_at) as first_feedback,
                MAX(f.created_at) as last_feedback
                FROM offices o
                LEFT JOIN feedback_details fd ON o.id = fd.office_id
                LEFT JOIN feedback f ON fd.feedback_id = f.id
                LEFT JOIN users u ON f.user_id = u.id
                WHERE o.id = :office_id
                AND DATE(f.created_at) BETWEEN :start_date AND :end_date";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':office_id' => $office_id,
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'total_feedback' => (int)($result['total_feedback'] ?? 0),
            'satisfaction_count' => (int)($result['satisfaction_count'] ?? 0),
            'complaint_count' => (int)($result['complaint_count'] ?? 0),
            'avg_rating' => round($result['avg_rating'] ?? 0, 2),
            'unique_users' => (int)($result['unique_users'] ?? 0),
            'first_feedback' => $result['first_feedback'] ?? null,
            'last_feedback' => $result['last_feedback'] ?? null
        ];
        
    } catch (Exception $e) {
        error_log("Error getting office feedback summary: " . $e->getMessage());
        return [
            'total_feedback' => 0,
            'satisfaction_count' => 0,
            'complaint_count' => 0,
            'avg_rating' => 0,
            'unique_users' => 0,
            'first_feedback' => null,
            'last_feedback' => null
        ];
    }
}

/**
 * Get office performance trend over time
 * NEW FUNCTION: Added for trend analysis
 */
function getOfficePerformanceTrend($office_id, $months = 6) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                TO_CHAR(DATE_TRUNC('month', f.created_at), 'YYYY-MM') as period,
                TO_CHAR(DATE_TRUNC('month', f.created_at), 'Mon YYYY') as month_label,
                COUNT(CASE WHEN f.feedback_type = 'satisfaction' THEN 1 END) as satisfaction_count,
                COUNT(CASE WHEN f.feedback_type = 'complaint' THEN 1 END) as complaint_count,
                AVG(CASE WHEN f.feedback_type = 'satisfaction' THEN 
                    (COALESCE(fd.responsiveness, 0) + COALESCE(fd.reliability, 0) + 
                     COALESCE(fd.access_facilities, 0) + COALESCE(fd.communication, 0) + 
                     COALESCE(fd.costs, 0) + COALESCE(fd.integrity, 0) + 
                     COALESCE(fd.assurance, 0) + COALESCE(fd.outcome, 0)) / 8.0 
                    ELSE NULL END) as avg_rating
                FROM offices o
                LEFT JOIN feedback_details fd ON o.id = fd.office_id
                LEFT JOIN feedback f ON fd.feedback_id = f.id
                WHERE o.id = :office_id
                AND f.created_at >= CURRENT_DATE - (:months || ' months')::INTERVAL
                GROUP BY DATE_TRUNC('month', f.created_at)
                ORDER BY period ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':office_id' => $office_id,
            ':months' => $months
        ]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error getting office performance trend: " . $e->getMessage());
        return [];
    }
}

/**
 * Check if user belongs to an office
 * NEW FUNCTION: Added for permission checking
 */
function userBelongsToOffice($user_id, $office_id) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT COUNT(*) FROM users WHERE id = :user_id AND office_id = :office_id AND is_active = true";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':office_id' => $office_id
        ]);
        
        return (int)$stmt->fetchColumn() > 0;
        
    } catch (Exception $e) {
        error_log("Error checking user office membership: " . $e->getMessage());
        return false;
    }
}

/**
 * Get office by ID with full details including statistics
 * NEW FUNCTION: Single source of truth for office details
 */
function getOfficeWithStats($office_id) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                o.id,
                o.office_name,
                o.office_code,
                o.office_type,
                o.description,
                o.display_order,
                o.is_active,
                o.created_at,
                COUNT(DISTINCT u.id) as total_users,
                COUNT(DISTINCT CASE WHEN u.is_active = true THEN u.id END) as active_users,
                COUNT(DISTINCT f.id) as total_feedback,
                COUNT(DISTINCT CASE WHEN f.feedback_type = 'satisfaction' THEN f.id END) as satisfaction_feedback,
                COUNT(DISTINCT CASE WHEN f.feedback_type = 'complaint' THEN f.id END) as complaint_feedback,
                COUNT(DISTINCT sr.id) as total_reports,
                COUNT(DISTINCT CASE WHEN sr.status = 'approved' THEN sr.id END) as approved_reports
                FROM offices o
                LEFT JOIN users u ON o.id = u.office_id
                LEFT JOIN feedback f ON u.id = f.user_id
                LEFT JOIN submitted_reports sr ON o.id = sr.report_office_id
                WHERE o.id = :office_id
                GROUP BY o.id, o.office_name, o.office_code, o.office_type, o.description, o.display_order, o.is_active, o.created_at";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':office_id' => $office_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$result) {
            return null;
        }
        
        // Add computed fields
        $result['user_engagement_rate'] = $result['total_users'] > 0 
            ? round(($result['active_users'] / $result['total_users']) * 100, 2) 
            : 0;
        $result['feedback_per_user'] = $result['total_users'] > 0 
            ? round($result['total_feedback'] / $result['total_users'], 2) 
            : 0;
        $result['approval_rate'] = $result['total_reports'] > 0 
            ? round(($result['approved_reports'] / $result['total_reports']) * 100, 2) 
            : 0;
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Error getting office with stats: " . $e->getMessage());
        return null;
    }
}

?>