<?php
// includes/stats_functions.php - FINAL UPDATED VERSION for new schema

// Check if already included to prevent redeclaration
if (function_exists('getFeedbackSummary')) {
    return;
}

require_once __DIR__ . '/../config/database.php';

/**
 * Get feedback summary statistics - UPDATED for new schema
 */
function getFeedbackSummary() {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                COUNT(*) as total_feedback,
                COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as total_satisfaction,
                COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as total_complaints,
                COUNT(DISTINCT user_id) as unique_users,
                COUNT(CASE WHEN is_anonymous = TRUE THEN 1 END) as anonymous_count,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
                MIN(created_at) as first_feedback,
                MAX(created_at) as last_feedback
                FROM feedback";
        
        $stmt = $pdo->query($sql);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $defaults = [
            'total_feedback' => 0,
            'total_satisfaction' => 0,
            'total_complaints' => 0,
            'unique_users' => 0,
            'anonymous_count' => 0,
            'anonymous_percentage' => 0,
            'pending_count' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'first_feedback' => null,
            'last_feedback' => null
        ];
        
        $result = array_merge($defaults, $result ?: []);
        $result['anonymous_percentage'] = ($result['total_feedback'] > 0) ? 
            round(($result['anonymous_count'] / $result['total_feedback']) * 100, 1) : 0;
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Error in getFeedbackSummary: " . $e->getMessage());
        return $defaults ?? [];
    }
}

/**
 * Get satisfaction averages - UPDATED to use satisfaction_details
 */
function getSatisfactionAverages($user_id = null, $include_anonymous = true) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                AVG(sd.responsiveness) FILTER (WHERE sd.responsiveness > 0) as avg_responsiveness,
                AVG(sd.reliability) FILTER (WHERE sd.reliability > 0) as avg_reliability,
                AVG(sd.access_facilities) FILTER (WHERE sd.access_facilities > 0) as avg_access,
                AVG(sd.communication) FILTER (WHERE sd.communication > 0) as avg_communication,
                AVG(sd.costs) FILTER (WHERE sd.costs > 0) as avg_costs,
                AVG(sd.integrity) FILTER (WHERE sd.integrity > 0) as avg_integrity,
                AVG(sd.assurance) FILTER (WHERE sd.assurance > 0) as avg_assurance,
                AVG(sd.outcome) FILTER (WHERE sd.outcome > 0) as avg_outcome,
                COUNT(*) as total_count,
                COUNT(CASE WHEN f.is_anonymous = TRUE THEN 1 END) as anonymous_count
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                WHERE f.feedback_type = 'satisfaction'";
        
        $params = [];
        
        if ($user_id !== null) {
            $sql .= " AND f.user_id = :user_id";
            $params[':user_id'] = $user_id;
        }
        
        if (!$include_anonymous) {
            $sql .= " AND (f.is_anonymous = FALSE OR f.is_anonymous IS NULL)";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $defaults = [
            'avg_responsiveness' => 0,
            'avg_reliability' => 0,
            'avg_access' => 0,
            'avg_communication' => 0,
            'avg_costs' => 0,
            'avg_integrity' => 0,
            'avg_assurance' => 0,
            'avg_outcome' => 0,
            'total_count' => 0,
            'anonymous_count' => 0
        ];
        
        $result = array_merge($defaults, $result ?: []);
        
        foreach ($result as $key => $value) {
            if (strpos($key, 'avg_') === 0 && $value !== null) {
                $result[$key] = round((float)$value, 2);
            }
        }
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Error in getSatisfactionAverages: " . $e->getMessage());
        return $defaults ?? [];
    }
}

/**
 * Get performance metrics - UPDATED for new schema
 */
function getPerformanceMetrics() {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                AVG((sd.responsiveness + sd.reliability + sd.access_facilities + 
                 sd.communication + sd.costs + sd.integrity + sd.assurance + sd.outcome) / 8.0) as avg_satisfaction,
                COUNT(*) as total_ratings,
                STDDEV((sd.responsiveness + sd.reliability + sd.access_facilities + 
                 sd.communication + sd.costs + sd.integrity + sd.assurance + sd.outcome) / 8.0) as std_deviation
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                WHERE f.feedback_type = 'satisfaction'
                AND sd.responsiveness IS NOT NULL";
        
        $stmt = $pdo->query($sql);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $current_month = date('Y-m');
        $last_month = date('Y-m', strtotime('-1 month'));
        
        $growth_sql = "SELECT 
            COUNT(CASE WHEN TO_CHAR(created_at, 'YYYY-MM') = :current THEN 1 END) as current_count,
            COUNT(CASE WHEN TO_CHAR(created_at, 'YYYY-MM') = :last THEN 1 END) as last_count
            FROM feedback";
        
        $growth_stmt = $pdo->prepare($growth_sql);
        $growth_stmt->execute([':current' => $current_month, ':last' => $last_month]);
        $growth = $growth_stmt->fetch(PDO::FETCH_ASSOC);
        
        $monthly_growth = 0;
        if (($growth['last_count'] ?? 0) > 0) {
            $monthly_growth = (($growth['current_count'] - $growth['last_count']) / $growth['last_count']) * 100;
        }
        
        return [
            'avg_satisfaction' => round($result['avg_satisfaction'] ?? 0, 2),
            'total_ratings' => (int)($result['total_ratings'] ?? 0),
            'std_deviation' => round($result['std_deviation'] ?? 0, 2),
            'monthly_growth' => round($monthly_growth, 1),
            'current_month_count' => (int)($growth['current_count'] ?? 0),
            'last_month_count' => (int)($growth['last_count'] ?? 0)
        ];
        
    } catch (Exception $e) {
        error_log("Error in getPerformanceMetrics: " . $e->getMessage());
        return [
            'avg_satisfaction' => 0, 
            'total_ratings' => 0,
            'std_deviation' => 0,
            'monthly_growth' => 0,
            'current_month_count' => 0,
            'last_month_count' => 0
        ];
    }
}

/**
 * Get client demographics - UPDATED to use feedback table columns
 */
function getClientDemographics() {
    try {
        $pdo = getDBConnection();
        
        $result = [
            'sex' => [],
            'client_type' => [],
            'civil_status' => [],
            'age_groups' => []
        ];
        
        // Sex distribution
        $sex_sql = "SELECT 
                    COALESCE(sex, 'Not Specified') as sex, 
                    COUNT(*) as count 
                    FROM feedback 
                    WHERE sex IS NOT NULL AND feedback_type = 'satisfaction'
                    GROUP BY sex 
                    ORDER BY count DESC";
        $stmt = $pdo->query($sex_sql);
        $result['sex'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Client type distribution
        $type_sql = "SELECT 
                    COALESCE(client_type, 'Not Specified') as client_type, 
                    COUNT(*) as count 
                    FROM feedback 
                    WHERE client_type IS NOT NULL AND feedback_type = 'satisfaction'
                    GROUP BY client_type 
                    ORDER BY count DESC";
        $stmt = $pdo->query($type_sql);
        $result['client_type'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Civil status distribution
        $civil_sql = "SELECT 
                    COALESCE(civil_status, 'Not Specified') as civil_status, 
                    COUNT(*) as count 
                    FROM feedback 
                    WHERE civil_status IS NOT NULL AND feedback_type = 'complaint'
                    GROUP BY civil_status 
                    ORDER BY count DESC";
        $stmt = $pdo->query($civil_sql);
        $result['civil_status'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Age groups distribution
        $age_sql = "SELECT 
                    CASE 
                        WHEN age < 18 THEN 'Under 18'
                        WHEN age BETWEEN 18 AND 25 THEN '18-25'
                        WHEN age BETWEEN 26 AND 35 THEN '26-35'
                        WHEN age BETWEEN 36 AND 50 THEN '36-50'
                        WHEN age > 50 THEN '50+'
                        ELSE 'Not Specified'
                    END as age_group,
                    COUNT(*) as count
                    FROM feedback
                    WHERE age IS NOT NULL AND feedback_type = 'complaint'
                    GROUP BY age_group
                    ORDER BY 
                        CASE age_group
                            WHEN 'Under 18' THEN 1
                            WHEN '18-25' THEN 2
                            WHEN '26-35' THEN 3
                            WHEN '36-50' THEN 4
                            WHEN '50+' THEN 5
                            ELSE 6
                        END";
        $stmt = $pdo->query($age_sql);
        $result['age_groups'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $result;
        
    } catch (Exception $e) {
        error_log("Error in getClientDemographics: " . $e->getMessage());
        return ['sex' => [], 'client_type' => [], 'civil_status' => [], 'age_groups' => []];
    }
}

/**
 * Get monthly feedback stats - UPDATED for new schema
 */
function getMonthlyFeedbackStats($months = 12, $include_anonymous = true) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                TO_CHAR(DATE_TRUNC('month', f.created_at), 'YYYY-MM') as month,
                TO_CHAR(DATE_TRUNC('month', f.created_at), 'Month YYYY') as month_name,
                COUNT(*) as total,
                COUNT(CASE WHEN f.feedback_type = 'satisfaction' THEN 1 END) as satisfaction,
                COUNT(CASE WHEN f.feedback_type = 'complaint' THEN 1 END) as complaints,
                COUNT(CASE WHEN f.is_anonymous = TRUE THEN 1 END) as anonymous,
                AVG(CASE WHEN f.feedback_type = 'satisfaction' THEN 
                    (COALESCE(sd.responsiveness, 0) + COALESCE(sd.reliability, 0) + 
                     COALESCE(sd.access_facilities, 0) + COALESCE(sd.communication, 0) + 
                     COALESCE(sd.costs, 0) + COALESCE(sd.integrity, 0) + 
                     COALESCE(sd.assurance, 0) + COALESCE(sd.outcome, 0)) / 8.0 
                    ELSE NULL END) as avg_rating
                FROM feedback f
                LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id
                WHERE f.created_at >= (CURRENT_TIMESTAMP - (INTERVAL '1 month' * :months))";
        
        $params = [':months' => $months];
        
        if (!$include_anonymous) {
            $sql .= " AND (f.is_anonymous = FALSE OR f.is_anonymous IS NULL)";
        }
        
        $sql .= " GROUP BY DATE_TRUNC('month', f.created_at)
                  ORDER BY month DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error in getMonthlyFeedbackStats: " . $e->getMessage());
        return [];
    }
}

/**
 * Get office performance comparison - UPDATED for new schema (satisfaction_details)
 * This is the CORRECTED function for admin_dashboard.php
 */
function getOfficePerformanceComparison($year = null, $month = null) {
    try {
        $pdo = getDBConnection();
        
        if (!$year) $year = date('Y');
        if (!$month) $month = date('m');
        
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $sql = "SELECT 
                COALESCE(o.office_name, f.unit_office, 'Unknown') as office,
                COUNT(*) as feedback_count,
                COALESCE(AVG(sd.responsiveness), 0) as responsiveness,
                COALESCE(AVG(sd.reliability), 0) as reliability,
                COALESCE(AVG(sd.access_facilities), 0) as access,
                COALESCE(AVG(sd.communication), 0) as communication,
                COALESCE(AVG(sd.costs), 0) as costs,
                COALESCE(AVG(sd.integrity), 0) as integrity,
                COALESCE(AVG(sd.assurance), 0) as assurance,
                COALESCE(AVG(sd.outcome), 0) as outcome
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                LEFT JOIN offices o ON f.office_id = o.id
                WHERE f.feedback_type = 'satisfaction'
                AND (f.office_id IS NOT NULL OR f.unit_office IS NOT NULL)
                AND f.unit_office != ''
                AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
                GROUP BY COALESCE(o.office_name, f.unit_office, 'Unknown')
                HAVING COUNT(*) > 0
                ORDER BY feedback_count DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($results as &$office) {
            $overall = ($office['responsiveness'] + $office['reliability'] + $office['access'] +
                       $office['communication'] + $office['costs'] + $office['integrity'] +
                       $office['assurance'] + $office['outcome']) / 8;
            $office['overall'] = round($overall, 2);
            
            // Color coding based on rating
            if ($overall >= 4.5) $office['color'] = '#28a745';
            elseif ($overall >= 3.5) $office['color'] = '#17a2b8';
            elseif ($overall >= 2.5) $office['color'] = '#ffc107';
            elseif ($overall >= 1.5) $office['color'] = '#fd7e14';
            else $office['color'] = '#dc3545';
            
            // Performance label
            if ($overall >= 4.5) $office['performance'] = 'Excellent';
            elseif ($overall >= 3.5) $office['performance'] = 'Good';
            elseif ($overall >= 2.5) $office['performance'] = 'Average';
            else $office['performance'] = 'Needs Improvement';
        }
        
        return $results;
        
    } catch (Exception $e) {
        error_log("Error in getOfficePerformanceComparison: " . $e->getMessage());
        return [];
    }
}

/**
 * Get top performing offices - UPDATED for new schema
 */
function getTopPerformingOffices($limit = 5, $year = null, $month = null) {
    try {
        $pdo = getDBConnection();
        
        if (!$year) $year = date('Y');
        if (!$month) $month = date('m');
        
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $limit_int = (int)$limit;
        
        $sql = "SELECT 
                COALESCE(o.office_name, f.unit_office, 'Unknown') as office,
                COUNT(*) as feedback_count,
                AVG((COALESCE(sd.responsiveness, 0) + COALESCE(sd.reliability, 0) + 
                     COALESCE(sd.access_facilities, 0) + COALESCE(sd.communication, 0) + 
                     COALESCE(sd.costs, 0) + COALESCE(sd.integrity, 0) + 
                     COALESCE(sd.assurance, 0) + COALESCE(sd.outcome, 0)) / 8.0) as avg_rating
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                LEFT JOIN offices o ON f.office_id = o.id
                WHERE f.feedback_type = 'satisfaction'
                AND (f.office_id IS NOT NULL OR f.unit_office IS NOT NULL)
                AND f.unit_office != ''
                AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
                GROUP BY COALESCE(o.office_name, f.unit_office, 'Unknown')
                HAVING COUNT(*) >= 3
                ORDER BY avg_rating DESC
                LIMIT " . $limit_int;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($results as &$office) {
            $office['avg_rating'] = round($office['avg_rating'], 2);
            if ($office['avg_rating'] >= 4.5) $office['performance'] = 'Excellent';
            elseif ($office['avg_rating'] >= 3.5) $office['performance'] = 'Good';
            elseif ($office['avg_rating'] >= 2.5) $office['performance'] = 'Average';
            else $office['performance'] = 'Needs Improvement';
        }
        
        return $results;
        
    } catch (Exception $e) {
        error_log("Error in getTopPerformingOffices: " . $e->getMessage());
        return [];
    }
}

/**
 * Get satisfaction trend data for charts - UPDATED for new schema
 */
function getSatisfactionTrend($months = 12) {
    try {
        $pdo = getDBConnection();
        
        $months_int = (int)$months;
        $cutoff_date = date('Y-m-d', strtotime("-$months_int months"));
        
        $sql = "SELECT 
                TO_CHAR(DATE_TRUNC('month', f.created_at), 'Mon YYYY') as month,
                EXTRACT(MONTH FROM f.created_at) as month_num,
                EXTRACT(YEAR FROM f.created_at) as year_num,
                COUNT(*) as total,
                AVG((COALESCE(sd.responsiveness, 0) + COALESCE(sd.reliability, 0) + 
                     COALESCE(sd.access_facilities, 0) + COALESCE(sd.communication, 0) + 
                     COALESCE(sd.costs, 0) + COALESCE(sd.integrity, 0) + 
                     COALESCE(sd.assurance, 0) + COALESCE(sd.outcome, 0)) / 8.0) as avg_rating
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                WHERE f.feedback_type = 'satisfaction'
                AND f.created_at >= :cutoff_date
                GROUP BY DATE_TRUNC('month', f.created_at)
                ORDER BY DATE_TRUNC('month', f.created_at) ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':cutoff_date' => $cutoff_date]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error in getSatisfactionTrend: " . $e->getMessage());
        return [];
    }
}

/**
 * Get system stats
 */
function getSystemStats() {
    try {
        $pdo = getDBConnection();
        
        $stats = [];
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM users");
        $stats['total_users'] = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->query("SELECT COUNT(DISTINCT user_id) FROM feedback WHERE created_at >= (CURRENT_TIMESTAMP - INTERVAL '30 days')");
        $stats['active_users'] = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->query("SELECT COUNT(*) FROM feedback");
        $stats['total_feedback'] = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->query("SELECT AVG((responsiveness + reliability + access_facilities + 
                                communication + costs + integrity + assurance + outcome) / 8.0) 
                                FROM satisfaction_details 
                                WHERE responsiveness IS NOT NULL");
        $stats['avg_satisfaction'] = round($stmt->fetchColumn() ?? 0, 2);
        
        return $stats;
    } catch (Exception $e) {
        error_log("Error getting system stats: " . $e->getMessage());
        return [
            'total_users' => 0,
            'active_users' => 0,
            'total_feedback' => 0,
            'avg_satisfaction' => 0
        ];
    }
}
?>