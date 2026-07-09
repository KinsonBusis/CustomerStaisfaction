<?php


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
$pending_badge_count = function_exists('getPendingReportsCount') ? getPendingReportsCount($_SESSION['user_id']) : 0;

// Get selected year and month from query parameters
$selected_year = isset($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) && is_numeric($_GET['month']) ? (int)$_GET['month'] : date('m');

// Define the available year range (2025 to 2030)
define('MIN_YEAR', 2025);
define('MAX_YEAR', 2030);

// Ensure selected year is within range
if ($selected_year < MIN_YEAR) {
    $selected_year = MIN_YEAR;
} elseif ($selected_year > MAX_YEAR) {
    $selected_year = MAX_YEAR;
}

// Ensure month is between 1 and 12
if ($selected_month < 1) $selected_month = 1;
if ($selected_month > 12) $selected_month = 12;

// Get available years from database
function getAvailableYears() {
    try {
        $pdo = getDBConnection();
        $check = $pdo->query("SELECT to_regclass('public.feedback')");
        
        $years_with_data = [];
        if ($check && $check->fetchColumn()) {
            $stmt = $pdo->query("SELECT DISTINCT EXTRACT(YEAR FROM created_at) as year FROM feedback ORDER BY year DESC");
            $years_from_feedback = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $years_with_data = array_merge($years_with_data, $years_from_feedback);
            
            $stmt2 = $pdo->query("SELECT DISTINCT EXTRACT(YEAR FROM date_of_visit) as year FROM feedback WHERE date_of_visit IS NOT NULL ORDER BY year DESC");
            $years_from_details = $stmt2->fetchAll(PDO::FETCH_COLUMN);
            $years_with_data = array_merge($years_with_data, $years_from_details);
        }
        
        $all_years = range(MAX_YEAR, MIN_YEAR);
        $years_with_data = array_unique($years_with_data);
        
        return [
            'all_years' => $all_years,
            'years_with_data' => $years_with_data
        ];
        
    } catch (Exception $e) {
        error_log("Error getting available years: " . $e->getMessage());
        return [
            'all_years' => range(MAX_YEAR, MIN_YEAR),
            'years_with_data' => []
        ];
    }
}

// ============================================
// DATA FUNCTIONS FOR CHARTS
// ============================================

function getCardStatistics($year = null, $month = null) {
    try {
        $pdo = getDBConnection();
        $check = $pdo->query("SELECT to_regclass('public.feedback')");
        if (!$check->fetchColumn()) {
            return [
                'total_satisfaction' => 0, 'total_complaints' => 0, 'total_feedback' => 0,
                'avg_rating' => 0, 'anonymous_count' => 0, 'anonymous_percentage' => 0, 'pending_count' => 0
            ];
        }
        
        $params = [];
        $conditions = [];
        
        if ($year) {
            $conditions[] = "EXTRACT(YEAR FROM created_at) = :year";
            $params[':year'] = $year;
        }
        if ($month) {
            $conditions[] = "EXTRACT(MONTH FROM created_at) = :month";
            $params[':month'] = $month;
        }
        
        $where_clause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";
        
        // For future years, return zeros
        if ($year > date('Y')) {
            return [
                'total_satisfaction' => 0, 'total_complaints' => 0, 'total_feedback' => 0,
                'avg_rating' => 0, 'anonymous_count' => 0, 'anonymous_percentage' => 0, 'pending_count' => 0
            ];
        }
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE feedback_type = 'satisfaction' " . ($where_clause ? str_replace('WHERE', 'AND', $where_clause) : ""));
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->execute();
        $total_satisfaction = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE feedback_type = 'complaint' " . ($where_clause ? str_replace('WHERE', 'AND', $where_clause) : ""));
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->execute();
        $total_complaints = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM feedback " . $where_clause);
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->execute();
        $total_feedback = (int)$stmt->fetchColumn();
        
        // Get average rating from satisfaction_details
        $avg_sql = "SELECT AVG((COALESCE(sd.responsiveness,0)+COALESCE(sd.reliability,0)+COALESCE(sd.access_facilities,0)+COALESCE(sd.communication,0)+COALESCE(sd.costs,0)+COALESCE(sd.integrity,0)+COALESCE(sd.assurance,0)+COALESCE(sd.outcome,0))/8.0) as avg_rating 
                    FROM feedback f 
                    JOIN satisfaction_details sd ON f.id = sd.feedback_id 
                    WHERE f.feedback_type = 'satisfaction'";
        
        if ($year) $avg_sql .= " AND EXTRACT(YEAR FROM f.created_at) = :year";
        if ($month) $avg_sql .= " AND EXTRACT(MONTH FROM f.created_at) = :month";
        
        $stmt_avg = $pdo->prepare($avg_sql);
        if ($year) $stmt_avg->bindValue(':year', $year);
        if ($month) $stmt_avg->bindValue(':month', $month);
        $stmt_avg->execute();
        $result = $stmt_avg->fetch(PDO::FETCH_ASSOC);
        $avg_rating = round($result['avg_rating'] ?? 0, 2);
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE is_anonymous = true " . ($where_clause ? str_replace('WHERE', 'AND', $where_clause) : ""));
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->execute();
        $anonymous_count = (int)$stmt->fetchColumn();
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE status = 'pending' " . ($where_clause ? str_replace('WHERE', 'AND', $where_clause) : ""));
        foreach ($params as $key => $val) $stmt->bindValue($key, $val);
        $stmt->execute();
        $pending_count = (int)$stmt->fetchColumn();
        
        $anonymous_percentage = $total_feedback > 0 ? round(($anonymous_count / $total_feedback) * 100, 1) : 0;
        
        return [
            'total_satisfaction' => $total_satisfaction, 'total_complaints' => $total_complaints,
            'total_feedback' => $total_feedback, 'avg_rating' => $avg_rating,
            'anonymous_count' => $anonymous_count, 'anonymous_percentage' => $anonymous_percentage,
            'pending_count' => $pending_count
        ];
    } catch (Exception $e) {
        error_log("Error in getCardStatistics: " . $e->getMessage());
        return ['total_satisfaction'=>0,'total_complaints'=>0,'total_feedback'=>0,'avg_rating'=>0,'anonymous_count'=>0,'anonymous_percentage'=>0,'pending_count'=>0];
    }
}

function getMonthlyTrendData($pdo, $year) {
    try {
        $monthly_data = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthly_data[$m] = ['satisfaction' => 0, 'complaints' => 0, 'avg_rating' => 0];
        }
        
        $sql = "SELECT 
                EXTRACT(MONTH FROM created_at) as month_num,
                COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as satisfaction_count,
                COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as complaint_count
                FROM feedback
                WHERE EXTRACT(YEAR FROM created_at) = :year
                GROUP BY EXTRACT(MONTH FROM created_at)
                ORDER BY month_num ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':year' => $year]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($results as $row) {
            $month_num = (int)$row['month_num'];
            $monthly_data[$month_num]['satisfaction'] = (int)$row['satisfaction_count'];
            $monthly_data[$month_num]['complaints'] = (int)$row['complaint_count'];
        }
        
        $avg_sql = "SELECT 
                    EXTRACT(MONTH FROM f.created_at) as month_num,
                    AVG((COALESCE(sd.responsiveness,0) + COALESCE(sd.reliability,0) + 
                         COALESCE(sd.access_facilities,0) + COALESCE(sd.communication,0) + 
                         COALESCE(sd.costs,0) + COALESCE(sd.integrity,0) + 
                         COALESCE(sd.assurance,0) + COALESCE(sd.outcome,0)) / 8.0) as avg_rating
                    FROM feedback f
                    JOIN satisfaction_details sd ON f.id = sd.feedback_id
                    WHERE f.feedback_type = 'satisfaction'
                    AND EXTRACT(YEAR FROM f.created_at) = :year
                    GROUP BY EXTRACT(MONTH FROM f.created_at)";
        
        $stmt_avg = $pdo->prepare($avg_sql);
        $stmt_avg->execute([':year' => $year]);
        $avg_results = $stmt_avg->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($avg_results as $row) {
            $month_num = (int)$row['month_num'];
            $monthly_data[$month_num]['avg_rating'] = round($row['avg_rating'] ?? 0, 2);
        }
        
        return $monthly_data;
        
    } catch (Exception $e) {
        error_log("Error in getMonthlyTrendData: " . $e->getMessage());
        $empty = [];
        for ($m = 1; $m <= 12; $m++) {
            $empty[$m] = ['satisfaction' => 0, 'complaints' => 0, 'avg_rating' => 0];
        }
        return $empty;
    }
}

function getQualityDimensionsData($pdo, $year, $month) {
    try {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $dimensions = [
            'responsiveness' => ['name' => 'Responsiveness', 'color' => '#0D9488'],
            'reliability' => ['name' => 'Reliability', 'color' => '#10B981'],
            'access_facilities' => ['name' => 'Access & Facilities', 'color' => '#8B5CF6'],
            'communication' => ['name' => 'Communication', 'color' => '#F59E0B'],
            'costs' => ['name' => 'Costs', 'color' => '#EF4444'],
            'integrity' => ['name' => 'Integrity', 'color' => '#3B82F6'],
            'assurance' => ['name' => 'Assurance', 'color' => '#EC4899'],
            'outcome' => ['name' => 'Outcome', 'color' => '#14B8A6']
        ];
        
        $results = [];
        
        foreach ($dimensions as $key => $dim) {
            $sql = "SELECT 
                    COALESCE(AVG(sd.$key), 0) as score,
                    COUNT(*) as count
                    FROM feedback f
                    JOIN satisfaction_details sd ON f.id = sd.feedback_id
                    WHERE f.feedback_type = 'satisfaction'
                    AND sd.$key IS NOT NULL
                    AND DATE(f.created_at) BETWEEN :start_date AND :end_date";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':start_date' => $start_date,
                ':end_date' => $end_date
            ]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $results[] = [
                'name' => $dim['name'],
                'score' => round($data['score'] ?? 0, 2),
                'color' => $dim['color'],
                'count' => (int)($data['count'] ?? 0)
            ];
        }
        
        if (empty($results) || array_sum(array_column($results, 'score')) == 0) {
            foreach ($dimensions as $key => $dim) {
                $results[] = [
                    'name' => $dim['name'],
                    'score' => 0,
                    'color' => $dim['color'],
                    'count' => 0
                ];
            }
        }
        
        return $results;
        
    } catch (Exception $e) {
        error_log("Error in getQualityDimensionsData: " . $e->getMessage());
        return [];
    }
}

function getOfficePerformanceData($pdo, $year, $month) {
    try {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $offices = getAllOfficesList();
        $results = [];
        
        foreach ($offices as $office) {
            $office_name = $office['office_name'];
            $office_id = $office['id'];
            
            $sql = "SELECT 
                    COUNT(*) as feedback_count,
                    COALESCE(AVG(sd.responsiveness), 0) as responsiveness,
                    COALESCE(AVG(sd.reliability), 0) as reliability,
                    COALESCE(AVG(sd.access_facilities), 0) as access_facilities,
                    COALESCE(AVG(sd.communication), 0) as communication,
                    COALESCE(AVG(sd.costs), 0) as costs,
                    COALESCE(AVG(sd.integrity), 0) as integrity,
                    COALESCE(AVG(sd.assurance), 0) as assurance,
                    COALESCE(AVG(sd.outcome), 0) as outcome
                    FROM feedback f
                    JOIN satisfaction_details sd ON f.id = sd.feedback_id
                    WHERE f.feedback_type = 'satisfaction'
                    AND (f.office_id = :office_id OR f.unit_office ILIKE :office_name)
                    AND DATE(f.created_at) BETWEEN :start_date AND :end_date";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':office_id' => $office_id,
                ':office_name' => '%' . $office_name . '%',
                ':start_date' => $start_date,
                ':end_date' => $end_date
            ]);
            
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($data && $data['feedback_count'] > 0) {
                $overall = ($data['responsiveness'] + $data['reliability'] + $data['access_facilities'] +
                           $data['communication'] + $data['costs'] + $data['integrity'] +
                           $data['assurance'] + $data['outcome']) / 8;
                
                $results[] = [
                    'office' => $office_name,
                    'office_id' => $office_id,
                    'feedback_count' => (int)$data['feedback_count'],
                    'responsiveness' => round($data['responsiveness'], 2),
                    'reliability' => round($data['reliability'], 2),
                    'access' => round($data['access_facilities'], 2),
                    'communication' => round($data['communication'], 2),
                    'costs' => round($data['costs'], 2),
                    'integrity' => round($data['integrity'], 2),
                    'assurance' => round($data['assurance'], 2),
                    'outcome' => round($data['outcome'], 2),
                    'overall' => round($overall, 2)
                ];
            }
        }
        
        usort($results, function($a, $b) {
            return $b['overall'] <=> $a['overall'];
        });
        
        foreach ($results as &$office) {
            if ($office['overall'] >= 4.5) {
                $office['performance'] = 'Excellent';
                $office['color'] = '#10B981';
            } elseif ($office['overall'] >= 3.5) {
                $office['performance'] = 'Good';
                $office['color'] = '#F59E0B';
            } elseif ($office['overall'] >= 2.5) {
                $office['performance'] = 'Average';
                $office['color'] = '#8B5CF6';
            } else {
                $office['performance'] = 'Needs Improvement';
                $office['color'] = '#EF4444';
            }
        }
        
        return $results;
        
    } catch (Exception $e) {
        error_log("Error in getOfficePerformanceData: " . $e->getMessage());
        return [];
    }
}

function getCardRecentFeedback($limit = 8, $year = null, $month = null) {
    try {
        $pdo = getDBConnection();
        $check = $pdo->query("SELECT to_regclass('public.feedback')");
        if (!$check->fetchColumn()) return [];
        
        if ($year > date('Y')) return [];
        
        $sql = "SELECT f.id, f.feedback_type, f.created_at, u.full_name, u.username, f.is_anonymous 
                FROM feedback f 
                LEFT JOIN users u ON f.user_id = u.id";
        
        $conditions = [];
        $params = [];
        
        if ($year) {
            $conditions[] = "EXTRACT(YEAR FROM f.created_at) = :year";
            $params[':year'] = $year;
        }
        if ($month) {
            $conditions[] = "EXTRACT(MONTH FROM f.created_at) = :month";
            $params[':month'] = $month;
        }
        
        if (!empty($conditions)) {
            $sql .= " WHERE " . implode(" AND ", $conditions);
        }
        
        $sql .= " ORDER BY f.created_at DESC LIMIT :limit";
        $params[':limit'] = $limit;
        
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        
        $feedback = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($feedback as &$item) {
            if (isset($item['is_anonymous']) && ($item['is_anonymous'] === true || $item['is_anonymous'] == 't')) {
                $item['was_anonymous'] = true;
                $item['full_name'] = 'Anonymous User';
            }
        }
        return $feedback;
    } catch (Exception $e) {
        error_log("Error getting recent feedback: " . $e->getMessage());
        return [];
    }
}

// Get all data with filters
$available_years_data = getAvailableYears();
$all_years = $available_years_data['all_years'];
$years_with_data = $available_years_data['years_with_data'];
$cardStats = getCardStatistics($selected_year, $selected_month);
$recentFeedback = getCardRecentFeedback(8, $selected_year, $selected_month);
$monthlyTrendData = getMonthlyTrendData($pdo, $selected_year);
$dimensions = getQualityDimensionsData($pdo, $selected_year, $selected_month);
$officePerformance = getOfficePerformanceData($pdo, $selected_year, $selected_month);

$isFutureYear = $selected_year > date('Y');
$isCurrentYear = $selected_year == date('Y');
$month_name = date('F', mktime(0, 0, 0, $selected_month, 1));

// Prepare chart data arrays
$monthly_labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$monthly_satisfaction = [];
$monthly_complaints = [];
$monthly_ratings = [];

for ($m = 1; $m <= 12; $m++) {
    $monthly_satisfaction[] = $monthlyTrendData[$m]['satisfaction'];
    $monthly_complaints[] = $monthlyTrendData[$m]['complaints'];
    $monthly_ratings[] = $monthlyTrendData[$m]['avg_rating'];
}

$dimension_labels = array_column($dimensions, 'name');
$dimension_values = array_column($dimensions, 'score');
$dimension_colors = array_column($dimensions, 'color');

$hasMonthlyData = array_sum($monthly_satisfaction) > 0 || array_sum($monthly_complaints) > 0;
$hasDimensionData = array_sum($dimension_values) > 0;
$hasOfficeData = !empty($officePerformance);

// Build query string for filters
$query_string = "?year=" . $selected_year . "&month=" . str_pad($selected_month, 2, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Admin Dashboard | BISU Candijay Feedback System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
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
        
        /* Sidebar */
        .sidebar {
            position: fixed; left: 0; top: 0; width: 280px; height: 100vh;
            background: var(--primary-card); z-index: 1000; padding: 2rem 0 1.5rem 0;
            display: flex; flex-direction: column; transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.4, 1.1);
            overflow-y: auto; box-shadow: var(--shadow-md); border-right: 1px solid var(--border-light);
        }
        .sidebar-logo { padding: 0 1.8rem 1.8rem 1.8rem; border-bottom: 1px solid var(--border-light); margin-bottom: 1.8rem; }
        .sidebar-logo h2 { font-size: 1.4rem; font-weight: 800; color: var(--primary-deep); display: flex; align-items: center; gap: 8px; }
        .sidebar-logo h2 i { color: var(--accent-teal); }
        .sidebar-logo p { font-size: 0.7rem; color: var(--text-muted); margin-top: 6px; }
        .nav-menu { flex: 1; display: flex; flex-direction: column; gap: 0.4rem; padding: 0 1.2rem; }
        .nav-item { list-style: none; }
        .nav-link {
            display: flex; align-items: center; gap: 0.9rem; padding: 0.7rem 1rem;
            border-radius: 14px; color: var(--text-secondary); text-decoration: none;
            font-weight: 500; font-size: 0.9rem; transition: var(--transition);
        }
        .nav-link i { width: 24px; font-size: 1.1rem; text-align: center; }
        .nav-link:hover { background: #F1F5F9; color: var(--accent-teal); }
        .nav-link.active { background: var(--accent-teal-light); color: var(--accent-teal); font-weight: 600; border-left: 3px solid var(--accent-teal); }
        .pending-badge-side { background: var(--accent-red); color: white; padding: 2px 8px; border-radius: 30px; font-size: 0.65rem; font-weight: 700; margin-left: auto; }
        .sidebar-footer { padding: 1.5rem; border-top: 1px solid var(--border-light); margin-top: auto; font-size: 0.7rem; color: var(--text-muted); text-align: center; }
        
        /* Main content */
        .main-content { margin-left: 280px; min-height: 100vh; background: var(--bg-main); }
        .top-bar {
            position: sticky; top: 0; z-index: 990; background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(8px); border-bottom: 1px solid var(--border-light);
            padding: 0.75rem 2rem; display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 1rem;
        }
        .mobile-toggle { display: none; background: none; border: none; font-size: 1.4rem; color: var(--primary-deep); cursor: pointer; }
        .search-area { flex: 1; max-width: 360px; position: relative; }
        .search-area i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); }
        .search-area input {
            width: 100%; background: #F8FAFE; border: 1px solid var(--border-light);
            border-radius: 40px; padding: 0.6rem 1rem 0.6rem 2.4rem;
            font-size: 0.85rem; transition: var(--transition);
        }
        .search-area input:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.1); }
        .top-actions { display: flex; align-items: center; gap: 1.2rem; }
        
        /* ============================================
           NOTIFICATION SYSTEM STYLES
           ============================================ */
        .notification-icon {
            position: relative;
            cursor: pointer;
            transition: var(--transition);
        }
        .notification-icon i {
            font-size: 1.3rem;
            color: var(--text-secondary);
        }
        .notification-icon:hover i {
            color: var(--accent-teal);
        }
        .notification-badge {
            position: absolute;
            top: -8px;
            right: -10px;
            background: var(--accent-red);
            color: white;
            font-size: 0.6rem;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 30px;
            min-width: 18px;
            text-align: center;
        }
        .notification-badge.pulse {
            animation: pulse-ring 1.5s infinite;
        }
        @keyframes pulse-ring {
            0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.5); }
            70% { box-shadow: 0 0 0 8px rgba(239, 68, 68, 0); }
            100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
        }
        .notification-panel {
            position: absolute;
            top: 55px;
            right: 80px;
            width: 380px;
            max-height: 480px;
            background: var(--primary-card);
            border-radius: 20px;
            box-shadow: var(--shadow-hover);
            border: 1px solid var(--border-light);
            z-index: 1000;
            display: none;
            overflow: hidden;
            animation: slideDown 0.2s ease;
        }
        .notification-panel.show {
            display: block;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 1.2rem;
            border-bottom: 1px solid var(--border-light);
            background: var(--primary-card);
        }
        .notification-header h4 {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--primary-deep);
        }
        .notification-header h4 i {
            color: var(--accent-teal);
            margin-right: 8px;
        }
        .mark-all-read {
            background: none;
            border: none;
            color: var(--accent-teal);
            font-size: 0.7rem;
            cursor: pointer;
            font-weight: 500;
            transition: var(--transition);
        }
        .mark-all-read:hover {
            text-decoration: underline;
        }
        .notification-list {
            max-height: 380px;
            overflow-y: auto;
        }
        .notification-list::-webkit-scrollbar {
            width: 4px;
        }
        .notification-list::-webkit-scrollbar-track {
            background: #E2E8F0;
            border-radius: 4px;
        }
        .notification-list::-webkit-scrollbar-thumb {
            background: var(--accent-teal);
            border-radius: 4px;
        }
        .notification-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 1rem 1.2rem;
            border-bottom: 1px solid var(--border-light);
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            color: inherit;
        }
        .notification-item.unread {
            background: #F0FDF4;
            border-left: 3px solid var(--accent-teal);
        }
        .notification-item.unread:hover {
            background: #E6F7EC;
        }
        .notification-item:hover {
            background: #F8FAFE;
        }
        .notification-icon-type {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .notification-icon-type.info {
            background: #EFF6FF;
            color: #3B82F6;
        }
        .notification-icon-type.success {
            background: #E6F7EC;
            color: #10B981;
        }
        .notification-icon-type.danger {
            background: #FEF2F2;
            color: #EF4444;
        }
        .notification-icon-type.warning {
            background: #FEFCE8;
            color: #EAB308;
        }
        .notification-content {
            flex: 1;
        }
        .notification-title {
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: 4px;
            color: var(--text-primary);
        }
        .notification-message {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-bottom: 4px;
            line-height: 1.4;
        }
        .notification-time {
            font-size: 0.65rem;
            color: var(--text-muted);
        }
        .notification-time i {
            margin-right: 4px;
        }
        .notification-empty {
            text-align: center;
            padding: 2rem;
            color: var(--text-muted);
        }
        .notification-empty i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            opacity: 0.5;
        }
        .notification-loading {
            text-align: center;
            padding: 2rem;
            color: var(--text-muted);
        }
        .toast-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1100;
        }
        .toast {
            background: var(--primary-card);
            border-radius: 12px;
            padding: 12px 20px;
            margin-top: 10px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
            border-left: 4px solid var(--accent-teal);
            animation: slideInRight 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.85rem;
        }
        .toast.success { border-left-color: #10B981; }
        .toast.error { border-left-color: #EF4444; }
        .toast.warning { border-left-color: #EAB308; }
        @keyframes slideInRight {
            from { opacity: 0; transform: translateX(100%); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            background: #F1F5F9;
            padding: 0.3rem 0.8rem 0.3rem 0.5rem;
            border-radius: 50px;
            cursor: pointer;
            transition: var(--transition);
        }
        .user-profile:hover {
            background: #E9EEF4;
        }
        .user-avatar {
            width: 38px;
            height: 38px;
            background: linear-gradient(135deg, var(--accent-teal), #2C7A7B);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: white;
        }
        .container { padding: 1.8rem 2rem; max-width: 1600px; margin: 0 auto; }
        
        /* Period Selector */
        .period-selector {
            background: var(--primary-card);
            border-radius: 28px;
            padding: 1rem 1.5rem;
            margin-bottom: 2rem;
            border: 1px solid var(--border-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            box-shadow: var(--shadow-sm);
        }
        .selector-group {
            display: flex;
            align-items: center;
            gap: 12px;
            background: #F8FAFE;
            padding: 0.5rem 1.2rem;
            border-radius: 50px;
        }
        .selector-group label {
            font-weight: 600;
            font-size: 0.8rem;
            color: var(--text-secondary);
        }
        .selector-group select {
            padding: 0.5rem 1rem;
            border-radius: 30px;
            border: 1px solid var(--border-light);
            background: white;
            font-family: 'Inter', sans-serif;
            font-weight: 500;
            cursor: pointer;
            outline: none;
        }
        
        /* Metrics grid */
        .metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .metric-card {
            background: var(--primary-card); border-radius: 28px; padding: 1.4rem;
            border: 1px solid var(--border-light); transition: var(--transition); box-shadow: var(--shadow-sm);
        }
        .metric-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: rgba(13, 148, 136, 0.2); }
        .metric-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
        .metric-header h3 { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; color: var(--text-muted); }
        .metric-icon { width: 42px; height: 42px; background: #EFF6FF; border-radius: 20px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; color: var(--accent-teal); }
        .metric-value { font-size: 2.2rem; font-weight: 800; margin-bottom: 0.2rem; letter-spacing: -0.5px; color: var(--primary-deep); }
        .metric-trend { font-size: 0.7rem; color: var(--text-secondary); display: flex; align-items: center; gap: 0.5rem; }
        
        .annual-card {
            background: var(--primary-card);
            border-radius: 28px;
            padding: 1.4rem;
            margin-bottom: 2rem;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-sm);
        }
        .annual-title {
            font-weight: 700;
            font-size: 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--primary-deep);
            padding-bottom: 0.8rem;
            border-bottom: 2px solid var(--accent-teal);
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8rem;
        }
        .report-table th {
            text-align: left;
            padding: 0.8rem;
            background: #F8FAFE;
            color: var(--primary-deep);
            font-weight: 700;
            border-bottom: 1px solid var(--border-light);
        }
        .report-table td {
            padding: 0.8rem;
            border-bottom: 1px solid var(--border-light);
            color: var(--text-secondary);
        }
        .rating-badge {
            display: inline-block;
            padding: 0.2rem 0.7rem;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
            background: #E6F7EC;
            color: var(--success-emerald);
        }
        
        .charts-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 1.5rem; margin-bottom: 1.8rem; }
        .chart-card {
            background: var(--primary-card); border-radius: 28px; padding: 1.4rem 1.6rem;
            border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); transition: var(--transition);
        }
        .chart-title { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; flex-wrap: wrap; }
        .chart-title h4 { font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 0.6rem; color: var(--primary-deep); }
        .chart-title h4 i { color: var(--accent-teal); }
        .chart-container canvas { max-height: 260px; width: 100%; }
        
        .data-table-card {
            background: var(--primary-card); border-radius: 28px; padding: 1.4rem 1.6rem;
            margin-bottom: 1.8rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm);
        }
        .table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; flex-wrap: wrap; }
        .table-header h4 { font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 0.6rem; }
        .modern-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
        .modern-table th { text-align: left; padding: 1rem 0.8rem; background: #F8FAFE; color: var(--primary-deep); font-weight: 700; border-bottom: 1px solid var(--border-light); }
        .modern-table td { padding: 0.9rem 0.8rem; border-bottom: 1px solid var(--border-light); color: var(--text-secondary); }
        .status-badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.25rem 0.75rem; border-radius: 40px; font-size: 0.7rem; font-weight: 600; }
        .status-satisfaction { background: #E6F7EC; color: var(--success-emerald); }
        .status-complaint { background: #FEF2F2; color: var(--accent-red); }
        .anonymous-badge { background: #F1F5F9; color: var(--accent-purple); padding: 0.2rem 0.6rem; border-radius: 30px; font-size: 0.7rem; display: inline-flex; align-items: center; gap: 0.3rem; }
        .btn-small { background: #F1F5F9; padding: 0.3rem 1rem; border-radius: 30px; font-size: 0.7rem; text-decoration: none; color: var(--accent-teal); font-weight: 600; transition: var(--transition); }
        .btn-small:hover { background: var(--accent-teal-light); }
        
        .office-comp-table { width: 100%; border-collapse: collapse; font-size: 0.75rem; }
        .office-comp-table th { padding: 0.8rem 0.5rem; background: #F8FAFE; color: var(--primary-deep); font-weight: 700; text-align: left; }
        .office-comp-table td { padding: 0.7rem 0.5rem; border-bottom: 1px solid var(--border-light); }
        .rating-high { background: #E6F7EC; color: var(--success-emerald); }
        .rating-medium { background: #FEFCE8; color: var(--accent-gold); }
        .rating-low { background: #FEF2F2; color: var(--accent-red); }
        .empty-state { text-align: center; padding: 2rem; color: var(--text-muted); }
        .data-coming-soon { background: #F8FAFE; border-radius: 28px; padding: 2rem; text-align: center; margin-bottom: 1.5rem; }
        
        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 2rem; margin-top: 2rem; border-top: 1px solid var(--border-light); }
        
        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .mobile-toggle { display: block; }
            .container { padding: 1rem; }
            .metrics-grid { grid-template-columns: 1fr; }
            .charts-row { grid-template-columns: 1fr; }
            .period-selector { flex-direction: column; align-items: stretch; }
            .notification-panel {
                position: fixed;
                top: 60px;
                right: 10px;
                left: 10px;
                width: auto;
                max-width: none;
            }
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
            <input type="text" id="globalSearch" placeholder="Search feedback...">
        </div>
        <div class="top-actions">
            <!-- Notification Bell -->
            <div class="notification-icon" id="notificationBell">
                <i class="fas fa-bell"></i>
                <span class="notification-badge" id="notificationCount" style="display: none;">0</span>
            </div>
            
            <!-- Notification Dropdown Panel -->
            <div class="notification-panel" id="notificationPanel">
                <div class="notification-header">
                    <h4><i class="fas fa-bell"></i> Notifications</h4>
                    <button id="markAllReadBtn" class="mark-all-read">Mark all as read</button>
                </div>
                <div class="notification-list" id="notificationList">
                    <div class="notification-loading">
                        <i class="fas fa-spinner fa-spin"></i> Loading...
                    </div>
                </div>
            </div>
            
            <div class="user-profile">
                <div class="user-avatar"><?php echo strtoupper(substr($admin_name, 0, 1)); ?></div>
                <div class="user-info-text">
                    <span class="name"><?php echo htmlspecialchars($admin_name); ?></span>
                    <span class="role">Administrator</span>
                </div>
                <a href="logout.php" style="color: var(--text-muted);"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <div class="container">
        <!-- Period Selector -->
        <div class="period-selector" data-aos="fade-up">
            <div style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center;">
                <form method="GET" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center;">
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-alt"></i> Year:</label>
                        <select name="year" onchange="this.form.submit()">
                            <?php for ($y = MIN_YEAR; $y <= MAX_YEAR; $y++): ?>
                                <option value="<?php echo $y; ?>" <?php echo $selected_year == $y ? 'selected' : ''; ?>>
                                    <?php echo $y; ?> <?php echo $y == date('Y') ? '(Current)' : ''; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-month"></i> Month:</label>
                        <select name="month" onchange="this.form.submit()">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo $m; ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>>
                                    <?php echo date('F', mktime(0,0,0,$m,1)); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Future Year Planning Message -->
        <?php if ($isFutureYear && $cardStats['total_feedback'] == 0): ?>
        <div class="data-coming-soon" data-aos="fade-up">
            <i class="fas fa-chart-line" style="font-size: 2rem; color: var(--accent-teal);"></i>
            <h4 style="margin-bottom: 0.5rem; margin-top: 0.5rem;">Planning for <?php echo $selected_year; ?></h4>
            <p style="color: var(--text-muted);">This is a future planning year. Data will appear here as feedback submissions are received.</p>
        </div>
        <?php endif; ?>
        
        <!-- Annual Summary Card -->
        <div class="annual-card" data-aos="fade-up">
            <div class="annual-title"><i class="fas fa-chart-simple" style="color: var(--accent-teal);"></i> Annual Feedback Summary - <?php echo $selected_year; ?></div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>Year</th>
                        <th>Total Feedback</th>
                        <th>Satisfaction</th>
                        <th>Complaints</th>
                        <th>Anonymous</th>
                        <th>Avg Rating</th>
                        <th>Satisfaction Rate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $annual_total = $cardStats['total_feedback'];
                    $annual_satisfaction = $cardStats['total_satisfaction'];
                    $annual_complaints = $cardStats['total_complaints'];
                    $annual_anonymous = $cardStats['anonymous_count'];
                    $annual_avg_rating = $cardStats['avg_rating'];
                    $satisfaction_rate = $annual_total > 0 ? round(($annual_satisfaction / $annual_total) * 100, 1) : 0;
                    ?>
                    <tr>
                        <td><strong><?php echo $selected_year; ?></strong></td>
                        <td><?php echo number_format($annual_total); ?></td>
                        <td style="color: var(--success-emerald);"><?php echo number_format($annual_satisfaction); ?></td>
                        <td style="color: var(--accent-red);"><?php echo number_format($annual_complaints); ?></td>
                        <td><?php echo number_format($annual_anonymous); ?></td>
                        <td><?php echo number_format($annual_avg_rating, 2); ?></td>
                        <td><span class="rating-badge"><?php echo $satisfaction_rate; ?>%</span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Metrics Cards -->
        <div class="metrics-grid" data-aos="fade-up">
            <div class="metric-card">
                <div class="metric-header"><h3><i class="fas fa-comments"></i> Total Feedback</h3><div class="metric-icon"><i class="fas fa-database"></i></div></div>
                <div class="metric-value"><?php echo number_format($cardStats['total_feedback']); ?></div>
                <div class="metric-trend"><?php echo $month_name . ' ' . $selected_year; ?></div>
            </div>
            <div class="metric-card">
                <div class="metric-header"><h3><i class="fas fa-star"></i> Satisfaction</h3><div class="metric-icon"><i class="fas fa-smile"></i></div></div>
                <div class="metric-value"><?php echo number_format($cardStats['total_satisfaction']); ?></div>
                <div class="metric-trend"><?php echo $cardStats['total_feedback'] ? round(($cardStats['total_satisfaction'] / $cardStats['total_feedback']) * 100, 1) : 0; ?>% of total</div>
            </div>
            <div class="metric-card">
                <div class="metric-header"><h3><i class="fas fa-exclamation-triangle"></i> Complaints</h3><div class="metric-icon"><i class="fas fa-frown"></i></div></div>
                <div class="metric-value"><?php echo number_format($cardStats['total_complaints']); ?></div>
                <div class="metric-trend"><?php echo $cardStats['pending_count']; ?> pending review</div>
            </div>
            <div class="metric-card">
                <div class="metric-header"><h3><i class="fas fa-chart-line"></i> Avg Rating</h3><div class="metric-icon"><i class="fas fa-star-half-alt"></i></div></div>
                <div class="metric-value"><?php echo number_format($cardStats['avg_rating'], 1); ?></div>
                <div class="metric-trend"><i class="fas fa-star" style="color: #F59E0B;"></i> out of 5.0</div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="charts-row" data-aos="fade-up">
            <div class="chart-card">
                <div class="chart-title"><h4><i class="fas fa-chart-line"></i> Monthly Trend - <?php echo $selected_year; ?></h4><span style="font-size:0.7rem;">Satisfaction vs Complaints</span></div>
                <div class="chart-container">
                    <?php if ($hasMonthlyData): ?>
                        <canvas id="trendLineChart"></canvas>
                    <?php else: ?>
                        <div class="empty-state"><i class="fas fa-chart-line" style="font-size: 2rem;"></i><p>No monthly trend data available for <?php echo $selected_year; ?></p></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="chart-card">
                <div class="chart-title"><h4><i class="fas fa-chart-bar"></i> Service Dimensions - <?php echo $month_name . ' ' . $selected_year; ?></h4><span style="font-size:0.7rem;">Average ratings (0-5)</span></div>
                <div class="chart-container">
                    <?php if ($hasDimensionData): ?>
                        <canvas id="dimensionBarChart"></canvas>
                    <?php else: ?>
                        <div class="empty-state"><i class="fas fa-chart-bar" style="font-size: 2rem;"></i><p>No dimension data available</p></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Office Comparison Table -->
        <div class="data-table-card" data-aos="fade-up">
            <div class="table-header">
                <h4><i class="fas fa-building"></i> Office Performance Comparison - <?php echo $month_name . ' ' . $selected_year; ?></h4>
                <span class="btn-outline-sm" style="cursor: default;">Performance Summary</span>
            </div>
            <div style="overflow-x: auto;">
                <?php if (empty($officePerformance)): ?>
                    <div class="empty-state"><i class="fas fa-building"></i><p>No office performance data available for <?php echo $month_name . ' ' . $selected_year; ?></p></div>
                <?php else: ?>
                    <table class="office-comp-table">
                        <thead>
                            <tr>
                                <th>Rank</th><th>Office</th><th>Responsiveness</th><th>Reliability</th><th>Access</th><th>Communication</th><th>Costs</th><th>Integrity</th><th>Assurance</th><th>Outcome</th><th>Overall</th><th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($officePerformance as $index => $office): 
                                $rating_class = $office['overall'] >= 4.5 ? 'rating-high' : ($office['overall'] >= 3.5 ? 'rating-medium' : 'rating-low');
                            ?>
                            <tr>
                                <td><strong>#<?php echo $index + 1; ?></strong></td>
                                <td><strong><?php echo htmlspecialchars($office['office']); ?></strong><br><span style="font-size:0.65rem;">(<?php echo $office['feedback_count']; ?> reviews)</span></td>
                                <td><?php echo number_format($office['responsiveness'], 2); ?></td>
                                <td><?php echo number_format($office['reliability'], 2); ?></td>
                                <td><?php echo number_format($office['access'], 2); ?></td>
                                <td><?php echo number_format($office['communication'], 2); ?></td>
                                <td><?php echo number_format($office['costs'], 2); ?></td>
                                <td><?php echo number_format($office['integrity'], 2); ?></td>
                                <td><?php echo number_format($office['assurance'], 2); ?></td>
                                <td><?php echo number_format($office['outcome'], 2); ?></td>
                                <td><span class="rating-badge <?php echo $rating_class; ?>"><?php echo number_format($office['overall'], 2); ?></span></td>
                                <td><?php echo $office['performance']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Feedback Table -->
        <div class="data-table-card" data-aos="fade-up">
            <div class="table-header">
                <h4><i class="fas fa-clock"></i> Recent Submissions - <?php echo $month_name . ' ' . $selected_year; ?></h4>
                <a href="admin_feedback.php<?php echo $query_string; ?>" class="btn-outline-sm">View All <i class="fas fa-arrow-right"></i></a>
            </div>
            <div style="overflow-x: auto;">
                <?php if (empty($recentFeedback)): ?>
                    <div class="empty-state"><i class="fas fa-inbox"></i><p>No feedback submissions for <?php echo $month_name . ' ' . $selected_year; ?></p></div>
                <?php else: ?>
                    <table class="modern-table">
                        <thead><tr><th>ID</th><th>Type</th><th>User</th><th>Date</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($recentFeedback as $feedback): ?>
                            <tr>
                                <td>#<?php echo str_pad($feedback['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                <td><span class="status-badge status-<?php echo $feedback['feedback_type']; ?>"><i class="fas fa-<?php echo $feedback['feedback_type'] === 'satisfaction' ? 'star' : 'exclamation-triangle'; ?>"></i> <?php echo ucfirst($feedback['feedback_type']); ?></span></td>
                                <td><?php if (isset($feedback['was_anonymous']) && $feedback['was_anonymous']): ?><span class="anonymous-badge"><i class="fas fa-user-secret"></i> Anonymous</span><?php else: ?><?php echo htmlspecialchars($feedback['full_name'] ?? ($feedback['username'] ?? 'Unknown')); ?><?php endif; ?></td>
                                <td><?php echo date('M d, Y', strtotime($feedback['created_at'])); ?></td>
                                <td><a href="view_feedback.php?id=<?php echo $feedback['id']; ?>" class="btn-small">View</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Summary Footer Note -->
        <div style="text-align: center; margin-top: 0.5rem; padding: 0.75rem; background: #F1F5F9; border-radius: 24px; font-size: 0.75rem; color: var(--text-muted);">
            <i class="fas fa-chart-simple"></i> Showing data for <strong><?php echo $month_name . ' ' . $selected_year; ?></strong> | 
            Total submissions: <?php echo number_format($cardStats['total_feedback']); ?> | 
            Average satisfaction: <?php echo number_format($cardStats['avg_rating'], 2); ?>/5.0
        </div>
        
        <!-- Reset Button Row -->
        <div style="text-align: right; margin-top: 1rem;">
            <a href="admin_dashboard.php" class="btn-outline-sm"><i class="fas fa-redo"></i> Reset to Current Period</a>
        </div>
    </div>
</div>

<footer>
    <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 1.5rem;">
        <div><i class="fas fa-university fa-2x" style="color: var(--accent-teal);"></i><p style="margin-top: 8px;">BISU Candijay<br>Feedback Management System</p></div>
        <div><p><i class="fas fa-envelope"></i> feedback@bisu.edu.ph</p><p><i class="fas fa-map-pin"></i> Candijay, Bohol</p></div>
    </div>
    <div style="text-align: center; margin-top: 1.5rem; font-size: 0.7rem;">© <?php echo date('Y'); ?> BISU Candijay — All rights reserved.</div>
</footer>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
    AOS.init({ duration: 700, once: true, offset: 20, easing: 'ease-out-cubic' });
    
    // Mobile sidebar toggle
    const toggleBtn = document.getElementById('mobileToggle');
    const sidebar = document.getElementById('sidebar');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => sidebar.classList.toggle('open'));
        document.addEventListener('click', (event) => {
            if (!sidebar.contains(event.target) && !toggleBtn.contains(event.target) && sidebar.classList.contains('open'))
                sidebar.classList.remove('open');
        });
    }
    
    // Global search redirect
    const globalSearch = document.getElementById('globalSearch');
    if (globalSearch) {
        globalSearch.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                window.location.href = 'admin_feedback.php?search=' + encodeURIComponent(this.value);
            }
        });
    }
    
    // Charts
    <?php if ($hasMonthlyData): ?>
    const lineCtx = document.getElementById('trendLineChart')?.getContext('2d');
    if (lineCtx) {
        new Chart(lineCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($monthly_labels); ?>,
                datasets: [
                    { label: 'Satisfaction', data: <?php echo json_encode($monthly_satisfaction); ?>, borderColor: '#10B981', backgroundColor: 'rgba(16,185,129,0.05)', borderWidth: 2.5, pointBackgroundColor: '#10B981', pointBorderColor: '#FFFFFF', pointRadius: 4, tension: 0.3, fill: true },
                    { label: 'Complaints', data: <?php echo json_encode($monthly_complaints); ?>, borderColor: '#EF4444', backgroundColor: 'rgba(239,68,68,0.02)', borderWidth: 2.5, pointBackgroundColor: '#EF4444', pointBorderColor: '#FFFFFF', pointRadius: 4, tension: 0.3, fill: true }
                ]
            },
            options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { labels: { font: { size: 11 } } }, tooltip: { mode: 'index' } }, scales: { y: { beginAtZero: true, grid: { color: '#E2E8F0' } } } }
        });
    }
    <?php endif; ?>
    
    <?php if ($hasDimensionData): ?>
    const barCtx = document.getElementById('dimensionBarChart')?.getContext('2d');
    if (barCtx) {
        new Chart(barCtx, {
            type: 'bar',
            data: { labels: <?php echo json_encode($dimension_labels); ?>, datasets: [{ label: 'Average Rating (0-5)', data: <?php echo json_encode($dimension_values); ?>, backgroundColor: <?php echo json_encode($dimension_colors); ?>, borderRadius: 10, barPercentage: 0.65 }] },
            options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { display: false }, tooltip: { callbacks: { label: (ctx) => `Rating: ${ctx.raw} / 5.0` } } }, scales: { y: { max: 5, min: 0, ticks: { stepSize: 1 }, grid: { color: '#E2E8F0' } } } }
        });
    }
    <?php endif; ?>
</script>

<!-- Notification System JavaScript - UPDATED -->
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
                // Mark as read when opening panel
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
            
            // Add click handlers with proper redirect
            this.listContainer.querySelectorAll('.notification-item').forEach(item => {
                item.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const notificationId = item.dataset.id;
                    const link = item.dataset.link;
                    
                    // Mark as read first if unread
                    if (notificationId && !item.classList.contains('read')) {
                        this.markAsRead(notificationId);
                        item.classList.remove('unread');
                        item.classList.add('read');
                    }
                    
                    // Handle redirect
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
                    // Animate bell icon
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
            // Poll every 15 seconds for new notifications
            this.pollingInterval = setInterval(() => {
                if (!document.hidden) {
                    this.loadUnreadCount();
                    // If panel is open, refresh notifications
                    if (this.isOpen) {
                        this.loadNotifications();
                    }
                }
            }, 15000); // Changed from 30 to 15 seconds for more responsive updates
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
        
        // Add CSS animation for bell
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