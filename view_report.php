<?php
// view_report.php - COMPLETE VERSION WITH ENHANCED CSS AND BEST COMMENT PER OFFICE

session_start();

require_once 'config/database.php';
require_once 'includes/auth_functions.php';
require_once 'includes/feedback_functions.php';
require_once 'includes/monthly_report_functions.php';
require_once 'includes/stats_functions.php';

if (!function_exists('getDBConnection')) {
    require_once 'config/database.php';
}

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_role = $_SESSION['account_type'] ?? 'user';
$user_name = $_SESSION['full_name'] ?? ($user_role === 'director' ? 'QA Director' : ($user_role === 'campus_director' ? 'Campus Director' : 'User'));
$user_avatar = strtoupper(substr($user_name, 0, 2));

$unread_notification_count = 0;
if (function_exists('getUnreadNotificationCount')) {
    $unread_notification_count = getUnreadNotificationCount($_SESSION['user_id']);
}

$pending_count = 0;
if ($user_role === 'admin' && function_exists('getPendingReportsCount')) {
    $pending_count = getPendingReportsCount($_SESSION['user_id']);
}

// Get dynamic signature names
$signature_users = getAllSignatureUsers();
$admin_user = $signature_users['admin'];
$qa_director = $signature_users['qa_director'];
$campus_director = $signature_users['campus_director'];

if (!function_exists('getAllOffices')) {
    function getAllOffices() {
        return [
            'Payroll', 'HR', 'QA', 'Accounting', 'Supply', 'Procurement', 
            'Culture and Arts', 'Alumni Relations', 'Registrar', 'Extension',
            'Learning Resource Center', 'Research', 'SAdS', 'CSO', 'Cashier',
            'MIS', 'SDS', 'Admission', 'CTE', 'CBM', 'Harpooner Office'
        ];
    }
}

if (!function_exists('getOfficeNameById')) {
    function getOfficeNameById($office_id) {
        if (!$office_id) return 'ALL OFFICES';
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("SELECT office_name FROM offices WHERE id = ? AND is_active = true");
            $stmt->execute([$office_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? $result['office_name'] : 'ALL OFFICES';
        } catch (Exception $e) {
            error_log("Error getting office name: " . $e->getMessage());
            return 'ALL OFFICES';
        }
    }
}

if (!function_exists('generateOfficeMonthlyReportCard')) {
    function generateOfficeMonthlyReportCard($pdo, $office, $year, $month) {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $office_id = null;
        try {
            $stmt = $pdo->prepare("SELECT id FROM offices WHERE office_name ILIKE ? AND is_active = true LIMIT 1");
            $stmt->execute([$office]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $office_id = $result ? (int)$result['id'] : null;
        } catch (Exception $e) {
            error_log("Error getting office ID: " . $e->getMessage());
        }
        
        $report = [
            'office' => $office,
            'office_id' => $office_id,
            'month' => $month,
            'year' => $year,
            'month_name' => date('F', mktime(0, 0, 0, $month, 1)),
            'csf_rating' => [],
            'citizen_charter' => [],
            'commendations' => []
        ];
        
        $sql = "SELECT 
                COUNT(*) as customer_count,
                AVG(sd.responsiveness) as responsiveness,
                AVG(sd.reliability) as reliability,
                AVG(sd.access_facilities) as access_facilities,
                AVG(sd.communication) as communication,
                AVG(sd.costs) as costs,
                AVG(sd.integrity) as integrity,
                AVG(sd.assurance) as assurance,
                AVG(sd.outcome) as outcome
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                WHERE f.feedback_type = 'satisfaction'
                AND (f.office_id = :office_id OR f.unit_office ILIKE :office OR f.served_by ILIKE :office)
                AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':office_id' => $office_id,
            ':office' => '%' . $office . '%',
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        $ratings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($ratings && $ratings['customer_count'] > 0) {
            $mean = ($ratings['responsiveness'] + $ratings['reliability'] + 
                    $ratings['access_facilities'] + $ratings['communication'] + 
                    $ratings['costs'] + $ratings['integrity'] + 
                    $ratings['assurance'] + $ratings['outcome']) / 8;
            
            $report['csf_rating'] = [
                'customers' => $ratings['customer_count'],
                'responsiveness' => round($ratings['responsiveness'], 2),
                'reliability' => round($ratings['reliability'], 2),
                'access_facilities' => round($ratings['access_facilities'], 2),
                'communication' => round($ratings['communication'], 2),
                'costs' => round($ratings['costs'], 2),
                'integrity' => round($ratings['integrity'], 2),
                'assurance' => round($ratings['assurance'], 2),
                'outcome' => round($ratings['outcome'], 2),
                'mean' => round($mean, 2),
                'description' => getSatisfactionDescription($mean)
            ];
        }
        
        // Get best commendation only (longest, most detailed, not generic)
        $comm_sql = "SELECT sd.commendations, sd.suggestions, f.date_of_visit,
                    LENGTH(COALESCE(sd.commendations, '')) as commendation_length
                    FROM feedback f
                    JOIN satisfaction_details sd ON f.id = sd.feedback_id
                    WHERE f.feedback_type = 'satisfaction'
                    AND (f.office_id = :office_id OR f.unit_office ILIKE :office)
                    AND (sd.commendations IS NOT NULL AND sd.commendations != '')
                    AND LENGTH(TRIM(sd.commendations)) > 10
                    AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
                    ORDER BY commendation_length DESC, f.date_of_visit DESC
                    LIMIT 1";
        
        $stmt = $pdo->prepare($comm_sql);
        $stmt->execute([
            ':office_id' => $office_id,
            ':office' => '%' . $office . '%',
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        $report['commendations'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $report;
    }
}

if (!function_exists('getSatisfactionDescription')) {
    function getSatisfactionDescription($mean) {
        if ($mean >= 4.50) return 'Very Satisfactory';
        if ($mean >= 3.50) return 'Satisfactory';
        if ($mean >= 2.50) return 'Moderately Satisfactory';
        if ($mean >= 1.50) return 'Slightly Satisfactory';
        return 'Not Satisfactory';
    }
}

if (!function_exists('getCitizenCharterSummary')) {
    function getCitizenCharterSummary($pdo, $year, $month) {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $results = [];
        $offices = getAllOffices();
        
        foreach ($offices as $office) {
            $office_id = null;
            try {
                $stmt = $pdo->prepare("SELECT id FROM offices WHERE office_name ILIKE ? AND is_active = true LIMIT 1");
                $stmt->execute([$office]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $office_id = $result ? (int)$result['id'] : null;
            } catch (Exception $e) {
                continue;
            }
            
            $sql = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN f.sex = 'Male' THEN 1 ELSE 0 END) as male,
                    SUM(CASE WHEN f.sex = 'Female' THEN 1 ELSE 0 END) as female,
                    SUM(CASE WHEN f.client_type IN ('Citizen', 'Student') THEN 1 ELSE 0 END) as citizen,
                    SUM(CASE WHEN f.client_type = 'Business' THEN 1 ELSE 0 END) as business,
                    SUM(CASE WHEN f.client_type = 'Government' THEN 1 ELSE 0 END) as government,
                    SUM(CASE WHEN sd.cc1 = 1 THEN 1 ELSE 0 END) as cc1_1,
                    SUM(CASE WHEN sd.cc1 = 2 THEN 1 ELSE 0 END) as cc1_2,
                    SUM(CASE WHEN sd.cc1 = 3 THEN 1 ELSE 0 END) as cc1_3,
                    SUM(CASE WHEN sd.cc1 = 4 THEN 1 ELSE 0 END) as cc1_4,
                    SUM(CASE WHEN sd.cc2 = 1 THEN 1 ELSE 0 END) as cc2_1,
                    SUM(CASE WHEN sd.cc2 = 2 THEN 1 ELSE 0 END) as cc2_2,
                    SUM(CASE WHEN sd.cc2 = 3 THEN 1 ELSE 0 END) as cc2_3,
                    SUM(CASE WHEN sd.cc2 = 4 THEN 1 ELSE 0 END) as cc2_4,
                    SUM(CASE WHEN sd.cc2 = 5 THEN 1 ELSE 0 END) as cc2_5,
                    SUM(CASE WHEN sd.cc3 = 1 THEN 1 ELSE 0 END) as cc3_1,
                    SUM(CASE WHEN sd.cc3 = 2 THEN 1 ELSE 0 END) as cc3_2,
                    SUM(CASE WHEN sd.cc3 = 3 THEN 1 ELSE 0 END) as cc3_3,
                    SUM(CASE WHEN sd.cc3 = 4 THEN 1 ELSE 0 END) as cc3_4
                    FROM feedback f
                    JOIN satisfaction_details sd ON f.id = sd.feedback_id
                    WHERE f.feedback_type = 'satisfaction'
                    AND (f.office_id = :office_id OR f.unit_office ILIKE :office)
                    AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':office_id' => $office_id,
                ':office' => '%' . $office . '%',
                ':start_date' => $start_date,
                ':end_date' => $end_date
            ]);
            
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($data && $data['total'] > 0) {
                $data['office'] = $office;
                $results[] = $data;
            }
        }
        
        return $results;
    }
}

if (!function_exists('generateMonthlyCSFSummary')) {
    function generateMonthlyCSFSummary($pdo, $year, $month) {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $report = [
            'month' => $month,
            'year' => $year,
            'month_name' => date('F', mktime(0, 0, 0, $month, 1)),
            'overall_ratings' => [],
            'office_summaries' => [],
            'commendations' => []
        ];
        
        $offices = getAllOffices();
        $total_customers = 0;
        $total_responsiveness = 0;
        $total_reliability = 0;
        $total_access = 0;
        $total_communication = 0;
        $total_costs = 0;
        $total_integrity = 0;
        $total_assurance = 0;
        $total_outcome = 0;
        
        foreach ($offices as $office) {
            $office_id = null;
            try {
                $stmt = $pdo->prepare("SELECT id FROM offices WHERE office_name ILIKE ? AND is_active = true LIMIT 1");
                $stmt->execute([$office]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $office_id = $result ? (int)$result['id'] : null;
            } catch (Exception $e) {
                continue;
            }
            
            $sql = "SELECT 
                    COUNT(*) as customer_count,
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
                    AND (f.office_id = :office_id OR f.unit_office ILIKE :office)
                    AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':office_id' => $office_id,
                ':office' => '%' . $office . '%',
                ':start_date' => $start_date,
                ':end_date' => $end_date
            ]);
            $ratings = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($ratings && $ratings['customer_count'] > 0) {
                $mean = ($ratings['responsiveness'] + $ratings['reliability'] + 
                        $ratings['access_facilities'] + $ratings['communication'] + 
                        $ratings['costs'] + $ratings['integrity'] + 
                        $ratings['assurance'] + $ratings['outcome']) / 8;
                
                $report['office_summaries'][$office] = [
                    'customers' => $ratings['customer_count'],
                    'responsiveness' => round($ratings['responsiveness'], 2),
                    'reliability' => round($ratings['reliability'], 2),
                    'access_facilities' => round($ratings['access_facilities'], 2),
                    'communication' => round($ratings['communication'], 2),
                    'costs' => round($ratings['costs'], 2),
                    'integrity' => round($ratings['integrity'], 2),
                    'assurance' => round($ratings['assurance'], 2),
                    'outcome' => round($ratings['outcome'], 2),
                    'mean' => round($mean, 2),
                    'description' => getSatisfactionDescription($mean)
                ];
                
                $total_customers += $ratings['customer_count'];
                $total_responsiveness += $ratings['responsiveness'] * $ratings['customer_count'];
                $total_reliability += $ratings['reliability'] * $ratings['customer_count'];
                $total_access += $ratings['access_facilities'] * $ratings['customer_count'];
                $total_communication += $ratings['communication'] * $ratings['customer_count'];
                $total_costs += $ratings['costs'] * $ratings['customer_count'];
                $total_integrity += $ratings['integrity'] * $ratings['customer_count'];
                $total_assurance += $ratings['assurance'] * $ratings['customer_count'];
                $total_outcome += $ratings['outcome'] * $ratings['customer_count'];
            }
        }
        
        if ($total_customers > 0) {
            $overall_mean = ($total_responsiveness + $total_reliability + $total_access + 
                            $total_communication + $total_costs + $total_integrity + 
                            $total_assurance + $total_outcome) / (8 * $total_customers);
            
            $report['overall_ratings'] = [
                'customers' => $total_customers,
                'responsiveness' => round($total_responsiveness / $total_customers, 2),
                'reliability' => round($total_reliability / $total_customers, 2),
                'access_facilities' => round($total_access / $total_customers, 2),
                'communication' => round($total_communication / $total_customers, 2),
                'costs' => round($total_costs / $total_customers, 2),
                'integrity' => round($total_integrity / $total_customers, 2),
                'assurance' => round($total_assurance / $total_customers, 2),
                'outcome' => round($total_outcome / $total_customers, 2),
                'mean' => round($overall_mean, 2),
                'description' => getSatisfactionDescription($overall_mean)
            ];
        }
        
        // Get best commendation per office only (longest, most detailed, not generic)
        $sql = "SELECT DISTINCT ON (COALESCE(o.office_name, f.unit_office, f.served_by, 'Unknown'))
                COALESCE(o.office_name, f.unit_office, f.served_by, 'Unknown') as office,
                sd.commendations,
                sd.suggestions,
                f.date_of_visit,
                LENGTH(COALESCE(sd.commendations, '')) as commendation_length
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                LEFT JOIN offices o ON f.office_id = o.id
                WHERE f.feedback_type = 'satisfaction'
                AND (sd.commendations IS NOT NULL AND sd.commendations != '')
                AND LENGTH(TRIM(sd.commendations)) > 10
                AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
                ORDER BY COALESCE(o.office_name, f.unit_office, f.served_by, 'Unknown'), commendation_length DESC, f.date_of_visit DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
        $report['commendations'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $report;
    }
}

$pdo = getDBConnection();
$report_id = $_GET['id'] ?? 0;

$sql = "SELECT sr.*, 
        COALESCE(o.office_name, 'ALL OFFICES') as report_office_name,
        u.full_name as submitted_by_name,
        u.username as submitted_by_username,
        u.email as submitted_by_email,
        a.full_name as approved_by_name,
        a.username as approved_by_username,
        TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
        TO_CHAR(sr.submitted_at, 'HH12:MI AM') as submitted_time,
        TO_CHAR(sr.approved_at, 'FMMonth DD, YYYY') as approved_date,
        TO_CHAR(sr.approved_at, 'HH12:MI AM') as approved_time
        FROM submitted_reports sr
        LEFT JOIN offices o ON sr.report_office_id = o.id
        LEFT JOIN users u ON sr.submitted_by = u.id
        LEFT JOIN users a ON sr.approved_by = a.id
        WHERE sr.id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$report_id]);
$report = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$report) {
    $redirect_page = match($user_role) {
        'admin' => 'admin_dashboard.php',
        'director' => 'director_dashboard.php',
        'campus_director' => 'campus_director_dashboard.php',
        default => 'user_dashboard.php'
    };
    $_SESSION['error'] = "Report not found.";
    header("Location: " . $redirect_page);
    exit();
}

if ($user_role === 'admin' && $report['submitted_by'] != $_SESSION['user_id'] && $report['status'] !== 'approved') {
    $redirect_page = 'admin_dashboard.php';
    header("Location: $redirect_page");
    exit();
}

$report_data = null;
$citizen_charter = [];
$office = $report['report_office_name'] ?? 'ALL OFFICES';
$year = $report['report_year'];
$month = $report['report_month'];
$month_name = date('F', mktime(0, 0, 0, $month, 1));

try {
    if ($report['report_type'] === 'csf_summary') {
        $report_data = generateMonthlyCSFSummary($pdo, $year, $month);
        $citizen_charter = getCitizenCharterSummary($pdo, $year, $month);
    } else {
        $report_data = generateOfficeMonthlyReportCard($pdo, $office, $year, $month);
        $citizen_charter_all = getCitizenCharterSummary($pdo, $year, $month);
        if (!empty($citizen_charter_all)) {
            $filtered = array_filter($citizen_charter_all, function($item) use ($office) {
                return stripos($item['office'], $office) !== false;
            });
            $report_data['citizen_charter'] = array_values($filtered);
        } else {
            $report_data['citizen_charter'] = [];
        }
    }
} catch (Exception $e) {
    error_log("Error generating report data: " . $e->getMessage());
    $report_data = ['office_summaries' => [], 'overall_ratings' => [], 'commendations' => [], 'csf_rating' => [], 'citizen_charter' => []];
    $citizen_charter = [];
}

function getDashboardUrl($user_role) {
    return match($user_role) {
        'admin' => 'admin_dashboard.php',
        'director' => 'director_dashboard.php',
        'campus_director' => 'campus_director_dashboard.php',
        default => 'user_dashboard.php'
    };
}

$dashboard_url = getDashboardUrl($user_role);
$current_date = date('F d, Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>View Report - <?php echo htmlspecialchars($report['report_title']); ?> | BISU Feedback System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        :root {
            --primary-deep: #0A1C2F;
            --primary-dark: #0F2B3D;
            --primary-card: #FFFFFF;
            --accent-teal: #0D9488;
            --accent-teal-light: #E6FFFA;
            --accent-blue: #3B82F6;
            --accent-red: #EF4444;
            --accent-purple: #8B5CF6;
            --accent-gold: #F59E0B;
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
        .sidebar-footer { padding: 1.5rem; border-top: 1px solid var(--border-light); margin-top: auto; font-size: 0.7rem; color: var(--text-muted); text-align: center; }

        .main-content { margin-left: 280px; min-height: 100vh; background: var(--bg-main); }

        .bisu-header {
            background: #FFFFFF;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            padding: 0.8rem 2rem;
            border-bottom: 2px solid var(--primary-deep);
        }
        .header-container {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .header-logo-area {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .bisu-logo {
            height: 50px;
            width: auto;
            object-fit: contain;
        }
        .header-brand h1 {
            font-size: 1.2rem;
            font-weight: 800;
            color: var(--primary-deep);
        }
        .header-brand span {
            font-size: 0.7rem;
            color: var(--text-secondary);
            display: block;
        }
        .header-actions {
            display: flex;
            align-items: center;
            gap: 1.2rem;
        }
        .top-search {
            background: #F1F5F9;
            border-radius: 40px;
            padding: 0.4rem 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .top-search i { color: var(--text-muted); }
        .top-search input {
            background: transparent;
            border: none;
            outline: none;
            color: var(--text-primary);
            font-size: 0.85rem;
            width: 200px;
        }
        .top-search input::placeholder { color: var(--text-muted); }
        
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
        .notification-panel {
            position: absolute;
            top: 65px;
            right: 20px;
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
        .notification-panel.show { display: block; }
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
        .notification-header h4 { font-size: 0.9rem; font-weight: 600; color: var(--primary-deep); }
        .mark-all-read {
            background: none;
            border: none;
            color: var(--accent-teal);
            font-size: 0.7rem;
            cursor: pointer;
        }
        .notification-list { max-height: 380px; overflow-y: auto; }
        .notification-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 1rem 1.2rem;
            border-bottom: 1px solid var(--border-light);
            cursor: pointer;
            transition: var(--transition);
        }
        .notification-item.unread { background: #F0FDF4; border-left: 3px solid var(--accent-teal); }
        .notification-item:hover { background: #F8FAFE; }
        .notification-icon-type {
            width: 32px;
            height: 32px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .notification-icon-type.info { background: #EFF6FF; color: #3B82F6; }
        .notification-icon-type.success { background: #E6F7EC; color: #10B981; }
        .notification-icon-type.danger { background: #FEF2F2; color: #EF4444; }
        .notification-icon-type.warning { background: #FEFCE8; color: #EAB308; }
        .notification-title { font-size: 0.85rem; font-weight: 600; margin-bottom: 4px; color: var(--text-primary); }
        .notification-message { font-size: 0.75rem; color: var(--text-secondary); margin-bottom: 4px; line-height: 1.4; }
        .notification-time { font-size: 0.65rem; color: var(--text-muted); }
        .notification-empty { text-align: center; padding: 2rem; color: var(--text-muted); }
        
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
        .user-profile:hover { background: #E2E8F0; }
        .user-avatar {
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, var(--accent-teal), #2C7A7B);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: white;
        }
        .user-info-text { display: flex; flex-direction: column; }
        .user-info-text .name { font-size: 0.8rem; font-weight: 600; color: var(--text-primary); }
        .user-info-text .role { font-size: 0.65rem; color: var(--text-secondary); }
        .user-profile a { color: var(--text-muted); transition: var(--transition); }
        .user-profile a:hover { color: var(--accent-red); }

        .content-container { padding: 1.8rem 2rem; max-width: 1400px; margin: 0 auto; }

        /* ============================================
           ENHANCED REPORT CONTAINER STYLES
           ============================================ */
        .report-container {
            background: white;
            border-radius: 28px;
            box-shadow: var(--shadow-md);
            overflow: hidden;
            margin-bottom: 2rem;
            border: 1px solid var(--border-light);
            transition: all 0.3s ease;
        }

        .report-container:hover {
            box-shadow: var(--shadow-hover);
        }

        .card-header {
            background: linear-gradient(135deg, #F8FAFE 0%, #FFFFFF 100%);
            padding: 1.5rem 2rem;
            border-bottom: 2px solid var(--accent-teal);
        }

        .header-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            flex-wrap: wrap;
        }

        .header-logo-img {
            height: 65px;
            width: auto;
            object-fit: contain;
            transition: transform 0.3s ease;
        }

        .header-logo-img:hover {
            transform: scale(1.02);
        }

        .header-text h4 {
            color: var(--primary-deep);
            font-size: 0.8rem;
            font-weight: 500;
            letter-spacing: 1px;
            margin: 0;
        }

        .header-text h3 {
            color: var(--primary-deep);
            font-weight: 800;
            font-size: 1.2rem;
            margin: 4px 0;
            letter-spacing: -0.3px;
        }

        .header-text p {
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin: 2px 0;
        }

        .header-motto {
            font-size: 0.7rem;
            color: var(--accent-teal);
            font-weight: 500;
            margin-top: 4px;
            font-style: italic;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .header-right img {
            transition: transform 0.3s ease;
        }

        .header-right img:hover {
            transform: scale(1.05);
        }

        .logo-divider {
            border-left: 2px solid var(--border-light);
            padding-left: 1.5rem;
        }

        .report-title-container {
            padding: 1.5rem 2rem;
            text-align: center;
            background: linear-gradient(135deg, #FFFFFF, #FAFCFE);
            border-bottom: 1px solid var(--border-light);
        }

        .report-title-container h2 {
            font-size: 1.3rem;
            font-weight: 800;
            color: var(--primary-deep);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.5rem;
        }

        .report-title-container p {
            font-size: 0.85rem;
            color: var(--text-secondary);
        }

        .report-title-container p:last-child {
            font-weight: 600;
            color: var(--accent-teal);
        }

        .report-meta {
            background: #F8FAFE;
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            border-bottom: 1px solid var(--border-light);
        }

        .report-type-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.4rem 1.2rem;
            border-radius: 40px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .type-csf {
            background: #EFF6FF;
            color: var(--accent-blue);
        }

        .type-office {
            background: #FEFCE8;
            color: var(--accent-gold);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.3rem 1rem;
            border-radius: 40px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-pending {
            background: #FEFCE8;
            color: #856404;
        }

        .status-approved {
            background: #E6F7EC;
            color: var(--success-emerald);
        }

        .status-rejected {
            background: #FEF2F2;
            color: var(--accent-red);
        }

        .section {
            padding: 1.8rem 2rem;
            border-bottom: 1px solid var(--border-light);
            transition: background 0.2s ease;
        }

        .section:hover {
            background: rgba(244, 247, 252, 0.3);
        }

        .section-title {
            color: var(--primary-deep);
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.8rem;
            padding-bottom: 0.6rem;
            border-bottom: 3px solid var(--accent-teal);
            letter-spacing: -0.2px;
        }

        .section-title i {
            color: var(--accent-teal);
            font-size: 1.2rem;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1.2rem;
            background: linear-gradient(135deg, var(--accent-teal-light) 0%, #F0FDF9 100%);
            padding: 1.5rem;
            border-radius: 20px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
            padding: 0.5rem;
            border-radius: 12px;
            transition: all 0.2s ease;
        }

        .info-item:hover {
            background: rgba(255, 255, 255, 0.6);
            transform: translateX(4px);
        }

        .info-label {
            font-size: 0.7rem;
            font-weight: 700;
            color: var(--accent-teal);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text-primary);
        }

        .table-responsive {
            overflow-x: auto;
            border-radius: 16px;
            border: 1px solid var(--border-light);
            background: white;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8rem;
        }

        th {
            background: #F8FAFE;
            padding: 1rem 0.8rem;
            text-align: center;
            font-weight: 700;
            color: var(--primary-deep);
            border-bottom: 2px solid var(--border-light);
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        td {
            padding: 0.8rem 0.6rem;
            text-align: center;
            border-bottom: 1px solid var(--border-light);
            color: var(--text-secondary);
            font-size: 0.75rem;
        }

        tr:hover td {
            background: #F9FBFE;
        }

        .office-name {
            text-align: left;
            font-weight: 600;
            color: var(--text-primary);
        }

        .overall-row {
            background: linear-gradient(135deg, var(--primary-deep), var(--primary-dark)) !important;
        }

        .overall-row td {
            color: white;
            background: transparent;
            font-weight: 600;
        }

        .rating-high {
            background: #E6F7EC;
            color: var(--success-emerald);
            padding: 0.2rem 0.7rem;
            border-radius: 30px;
            display: inline-block;
            font-weight: 700;
            font-size: 0.7rem;
        }

        .rating-medium {
            background: #FEFCE8;
            color: var(--accent-gold);
            padding: 0.2rem 0.7rem;
            border-radius: 30px;
            display: inline-block;
            font-weight: 700;
            font-size: 0.7rem;
        }

        .rating-low {
            background: #FEF2F2;
            color: var(--accent-red);
            padding: 0.2rem 0.7rem;
            border-radius: 30px;
            display: inline-block;
            font-weight: 700;
            font-size: 0.7rem;
        }

        .commendations-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.75rem;
        }

        .commendations-table th,
        .commendations-table td {
            padding: 0.8rem 0.6rem;
            text-align: left;
            border: 1px solid var(--border-light);
            vertical-align: top;
        }

        .commendations-table th {
            background: #F8FAFE;
            font-weight: 700;
            color: var(--primary-deep);
            text-align: center;
        }

        .commendations-table td:first-child {
            font-weight: 600;
            width: 120px;
        }

        .remarks-section {
            background: linear-gradient(135deg, #FEFCE8 0%, #FFFDF5 100%);
            padding: 1.5rem 2rem;
            margin: 1rem 2rem 2rem;
            border-radius: 20px;
            border-left: 5px solid var(--accent-gold);
            box-shadow: var(--shadow-sm);
        }

        .remarks-section h3 {
            color: #856404;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.7rem;
            font-size: 1rem;
        }

        .remarks-section p {
            color: #5a4a1a;
            line-height: 1.5;
            font-size: 0.85rem;
        }

        .signature-section {
            padding: 2rem;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
            background: linear-gradient(135deg, #FFFFFF, #FAFAFC);
            border-top: 2px solid var(--border-light);
        }

        .signature-box {
            text-align: center;
            padding: 0.5rem;
        }

        .signature-line {
            margin-top: 2rem;
            border-top: 2px solid var(--text-primary);
            padding-top: 1rem;
            transition: all 0.2s ease;
        }

        .signature-box:hover .signature-line {
            border-top-color: var(--accent-teal);
        }

        .signature-name {
            font-weight: 800;
            color: var(--primary-deep);
            font-size: 0.9rem;
            margin-bottom: 0.3rem;
            letter-spacing: 0.3px;
        }

        .signature-title {
            font-size: 0.7rem;
            color: var(--accent-teal);
            font-weight: 500;
        }

        .form-footer {
            padding: 1rem 2rem;
            background: #F8FAFE;
            display: flex;
            justify-content: space-between;
            font-size: 0.7rem;
            color: var(--text-muted);
            border-top: 1px solid var(--border-light);
            font-family: monospace;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 1.5rem;
            flex-wrap: wrap;
        }

        .btn {
            padding: 0.7rem 1.5rem;
            border-radius: 40px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            border: none;
            font-family: inherit;
        }

        .btn-primary {
            background: var(--accent-teal);
            color: white;
            box-shadow: 0 2px 8px rgba(13, 148, 136, 0.2);
        }

        .btn-primary:hover {
            background: #0B7A6F;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.3);
        }

        .btn-secondary {
            background: #F1F5F9;
            color: var(--text-secondary);
        }

        .btn-secondary:hover {
            background: #E2E8F0;
            transform: translateY(-2px);
        }

        .btn-approve {
            background: #E6F7EC;
            color: var(--success-emerald);
        }

        .btn-approve:hover {
            background: var(--success-emerald);
            color: white;
            transform: translateY(-2px);
        }

        .btn-reject {
            background: #FEF2F2;
            color: var(--accent-red);
        }

        .btn-reject:hover {
            background: var(--accent-red);
            color: white;
            transform: translateY(-2px);
        }

        .btn-info {
            background: #EFF6FF;
            color: var(--accent-blue);
        }

        .btn-info:hover {
            background: var(--accent-blue);
            color: white;
            transform: translateY(-2px);
        }

        .empty-data {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--text-muted);
        }

        .empty-data i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
            color: var(--accent-teal);
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: 28px;
            max-width: 500px;
            width: 90%;
            padding: 1.8rem;
            box-shadow: var(--shadow-hover);
            animation: modalFadeIn 0.2s ease;
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: scale(0.95);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        .modal-content textarea {
            width: 100%;
            padding: 0.8rem;
            border-radius: 12px;
            border: 1px solid var(--border-light);
            font-family: 'Inter', sans-serif;
            margin-top: 0.5rem;
            resize: vertical;
            transition: all 0.2s ease;
        }

        .modal-content textarea:focus {
            outline: none;
            border-color: var(--accent-teal);
            box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.1);
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 1.5rem;
        }

        footer {
            background: var(--primary-card);
            padding: 1.5rem;
            text-align: center;
            font-size: 0.7rem;
            color: var(--text-muted);
            border-top: 1px solid var(--border-light);
            margin-top: 2rem;
        }

        /* Animation for Data Loading */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .report-container,
        .section,
        .info-grid {
            animation: fadeInUp 0.4s ease-out forwards;
        }

        /* Scrollbar Styling */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #E2E8F0;
            border-radius: 10px;
        }

        ::-webkit-scrollbar-thumb {
            background: var(--accent-teal);
            border-radius: 10px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #0B7A6F;
        }

        @media (max-width: 1024px) {
            .sidebar { width: 260px; }
            .main-content { margin-left: 260px; }
            .signature-section { grid-template-columns: repeat(2, 1fr); gap: 1.5rem; }
        }

        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .content-container { padding: 1rem; }
            .bisu-header { padding: 0.8rem 1rem; }
            .header-logo-area { gap: 0.5rem; }
            .bisu-logo { height: 40px; }
            .header-brand h1 { font-size: 1rem; }
            .section { padding: 1rem; }
            .report-meta { flex-direction: column; text-align: center; }
            .info-grid { grid-template-columns: 1fr; }
            .action-buttons { flex-direction: column; }
            .btn { width: 100%; justify-content: center; }
            .notification-panel {
                position: fixed;
                top: 70px;
                right: 10px;
                left: 10px;
                width: auto;
            }
            .signature-section { grid-template-columns: 1fr; gap: 1rem; }
            .card-header { padding: 1rem; }
            .header-left { justify-content: center; text-align: center; }
            .header-right { justify-content: center; }
            .report-title-container h2 { font-size: 1rem; }
        }

        @media print {
            .sidebar, .bisu-header, .action-buttons, .btn, .notification-icon, 
            .user-profile, .top-search, .notification-panel, footer, .modal { 
                display: none !important; 
            }
            body { background: white; margin: 0; padding: 0.5in; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .main-content { margin-left: 0 !important; background: white; }
            .content-container { padding: 0; margin: 0; max-width: 100%; }
            .report-container { box-shadow: none; margin: 0; border: none; break-inside: avoid; page-break-inside: avoid; background: white; }
            .card-header { border-bottom: 2px solid #000; padding-bottom: 0.5rem; }
            .header-logo-img { max-height: 50px; }
            .section { padding: 0.5rem 1rem; break-inside: avoid; page-break-inside: avoid; }
            table { font-size: 8pt; break-inside: avoid; }
            th, td { padding: 0.3rem; border: 1px solid #ccc; }
            .signature-section { grid-template-columns: repeat(3, 1fr); break-inside: avoid; page-break-inside: avoid; }
            .report-meta { background: #fafafa; border-bottom: 1px solid #ccc; }
            .remarks-section { break-inside: avoid; page-break-inside: avoid; }
        }
    </style>
</head>
<body>

<?php include_once 'includes/sidebar.php'; ?>

<div class="main-content">
    <div class="bisu-header">
        <div class="header-container">
            <div class="header-logo-area">
            </div>
            
            <div class="header-actions">
                <div class="top-search">
                    <i class="fas fa-search"></i>
                    <input type="text" id="globalSearch" placeholder="Search...">
                </div>
                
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
                        <div class="notification-empty">
                            <i class="fas fa-spinner fa-spin"></i> Loading...
                        </div>
                    </div>
                </div>
                
                <div class="user-profile">
                    <div class="user-avatar"><?php echo $user_avatar; ?></div>
                    <div class="user-info-text">
                        <span class="name"><?php echo htmlspecialchars($user_name); ?></span>
                        <span class="role">
                            <?php echo match($user_role) {
                                'admin' => 'Admin',
                                'director' => 'QA Director',
                                'campus_director' => 'Campus Director',
                                default => 'User'
                            }; ?>
                        </span>
                    </div>
                    <a href="logout.php" style="color: var(--text-muted);"><i class="fas fa-sign-out-alt"></i></a>
                </div>
            </div>
        </div>
    </div>

    <div class="content-container">
        <div class="report-container">
            
            <!-- OFFICIAL LETTERHEAD -->
            <div class="card-header">
                <div class="header-flex">
                    <div class="header-left">
                        <img src="images/bisu-logo.png" alt="BISU Logo" class="header-logo-img">
                        <div class="header-text">
                            <h4>Republic of the Philippines</h4>
                            <h3>BOHOL ISLAND STATE UNIVERSITY</h3>
                            <p>Candijay, 6312, Bohol, Philippines</p>
                            <p class="header-motto">Balance | Integrity | Stewardship | Uprightness</p>
                        </div>
                    </div>
                    <div class="header-right">
                        <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" style="height: 50px; width: auto; object-fit: contain;">
                        <div class="logo-divider">
                            <img src="images/tuv_logo.png" alt="TÜV Rheinland" style="height: 50px; width: auto; object-fit: contain;">
                        </div>
                    </div>
                </div>
            </div>

            <div class="report-title-container">
                <h2><?php echo $report['report_type'] == 'csf_summary' ? 'MONTHLY CUSTOMER SATISFACTION SUMMARY REPORT' : 'MONTHLY OFFICE REPORT CARD'; ?></h2>
                <p><?php echo $month_name . ' ' . $year; ?></p>
                <p>Office: <?php echo htmlspecialchars($office); ?></p>
            </div>

            <!-- Report Meta Information -->
            <div class="report-meta">
                <div>
                    <span class="report-type-badge <?php echo $report['report_type'] == 'csf_summary' ? 'type-csf' : 'type-office'; ?>">
                        <i class="fas <?php echo $report['report_type'] == 'csf_summary' ? 'fa-chart-line' : 'fa-building'; ?>"></i>
                        <?php echo strtoupper(str_replace('_', ' ', $report['report_type'])); ?>
                    </span>
                    <span class="status-badge status-<?php echo $report['status']; ?>">
                        <i class="fas <?php echo $report['status'] == 'approved' ? 'fa-check-circle' : ($report['status'] == 'pending' ? 'fa-clock' : 'fa-times-circle'); ?>"></i>
                        <?php echo ucfirst($report['status']); ?>
                    </span>
                </div>
                <div>
                    <small><i class="fas fa-user"></i> Submitted by: <?php echo htmlspecialchars($report['submitted_by_name']); ?></small>
                    <small style="margin-left: 1rem;"><i class="fas fa-calendar"></i> <?php echo $report['submitted_date']; ?></small>
                </div>
            </div>

            <!-- REPORT CONTENT BASED ON TYPE -->
            <?php if ($report['report_type'] == 'csf_summary'): ?>
                
                <?php if (!empty($citizen_charter)): ?>
                <div class="section">
                    <div class="section-title"><i class="fas fa-file-contract"></i> A. Citizen's Charter Summary</div>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr><th rowspan="2">Office</th><th rowspan="2">Total</th><th colspan="2">Sex</th><th colspan="3">Client Type</th><th colspan="4">CC1</th><th colspan="5">CC2</th><th colspan="4">CC3</th></tr>
                                <tr><th>M</th><th>F</th><th>Citizen</th><th>Business</th><th>Gov't</th><th>1</th><th>2</th><th>3</th><th>4</th><th>1</th><th>2</th><th>3</th><th>4</th><th>5</th><th>1</th><th>2</th><th>3</th><th>4</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($citizen_charter as $cc): ?>
                                <tr><td class="office-name"><?php echo htmlspecialchars($cc['office']); ?></td>
                                    <td><strong><?php echo $cc['total']; ?></strong></td>
                                    <td><?php echo $cc['male']; ?></td>
                                    <td><?php echo $cc['female']; ?></td>
                                    <td><?php echo $cc['citizen']; ?></td>
                                    <td><?php echo $cc['business']; ?></td>
                                    <td><?php echo $cc['government']; ?></td>
                                    <td><?php echo $cc['cc1_1']; ?></td>
                                    <td><?php echo $cc['cc1_2']; ?></td>
                                    <td><?php echo $cc['cc1_3']; ?></td>
                                    <td><?php echo $cc['cc1_4']; ?></td>
                                    <td><?php echo $cc['cc2_1']; ?></td>
                                    <td><?php echo $cc['cc2_2']; ?></td>
                                    <td><?php echo $cc['cc2_3']; ?></td>
                                    <td><?php echo $cc['cc2_4']; ?></td>
                                    <td><?php echo $cc['cc2_5']; ?></td>
                                    <td><?php echo $cc['cc3_1']; ?></td>
                                    <td><?php echo $cc['cc3_2']; ?></td>
                                    <td><?php echo $cc['cc3_3']; ?></td>
                                    <td><?php echo $cc['cc3_4']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($report_data['office_summaries'])): ?>
                <div class="section">
                    <div class="section-title"><i class="fas fa-chart-bar"></i> B. CSF Monthly Ratings</div>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr><th>Office</th><th>Customers</th><th>Responsiveness</th><th>Reliability</th><th>Access</th><th>Communication</th><th>Costs</th><th>Integrity</th><th>Assurance</th><th>Outcome</th><th>Mean</th><th>Description</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($report_data['office_summaries'] as $office_name => $ratings): ?>
                                <tr>
                                    <td class="office-name"><?php echo htmlspecialchars($office_name); ?></td>
                                    <td><strong><?php echo $ratings['customers']; ?></strong></td>
                                    <td><?php echo number_format($ratings['responsiveness'], 2); ?></td>
                                    <td><?php echo number_format($ratings['reliability'], 2); ?></td>
                                    <td><?php echo number_format($ratings['access_facilities'], 2); ?></td>
                                    <td><?php echo number_format($ratings['communication'], 2); ?></td>
                                    <td><?php echo number_format($ratings['costs'], 2); ?></td>
                                    <td><?php echo number_format($ratings['integrity'], 2); ?></td>
                                    <td><?php echo number_format($ratings['assurance'], 2); ?></td>
                                    <td><?php echo number_format($ratings['outcome'], 2); ?></td>
                                    <td><span class="<?php echo $ratings['mean'] >= 4.5 ? 'rating-high' : ($ratings['mean'] >= 2.5 ? 'rating-medium' : 'rating-low'); ?>"><?php echo number_format($ratings['mean'], 2); ?></span></td>
                                    <td><?php echo $ratings['description']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (!empty($report_data['overall_ratings'])): ?>
                                <tr class="overall-row">
                                    <td><strong>OVERALL</strong></td>
                                    <td><strong><?php echo $report_data['overall_ratings']['customers']; ?></strong></td>
                                    <td><?php echo $report_data['overall_ratings']['responsiveness']; ?></td>
                                    <td><?php echo $report_data['overall_ratings']['reliability']; ?></td>
                                    <td><?php echo $report_data['overall_ratings']['access_facilities']; ?></td>
                                    <td><?php echo $report_data['overall_ratings']['communication']; ?></td>
                                    <td><?php echo $report_data['overall_ratings']['costs']; ?></td>
                                    <td><?php echo $report_data['overall_ratings']['integrity']; ?></td>
                                    <td><?php echo $report_data['overall_ratings']['assurance']; ?></td>
                                    <td><?php echo $report_data['overall_ratings']['outcome']; ?></td>
                                    <td><strong><?php echo $report_data['overall_ratings']['mean']; ?></strong></td>
                                    <td><?php echo $report_data['overall_ratings']['description']; ?></td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($report_data['commendations'])): ?>
                <div class="section">
                    <div class="section-title"><i class="fas fa-quote-left"></i> C. CSF Monthly Commendations & Suggestions</div>
                    <div class="table-responsive">
                        <table class="commendations-table">
                            <thead>
                                <tr><th>Office</th><th>Commendations</th><th>Suggestions / Recommendations</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($report_data['commendations'] as $comm): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($comm['office']); ?></strong></td>
                                    <td><?php echo !empty($comm['commendations']) ? nl2br(htmlspecialchars($comm['commendations'])) : '—'; ?></td>
                                    <td><?php echo !empty($comm['suggestions']) ? nl2br(htmlspecialchars($comm['suggestions'])) : '—'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

            <?php elseif ($report['report_type'] == 'office_card'): ?>
                
                <?php if (!empty($report_data['csf_rating'])): ?>
                <div class="section">
                    <div class="section-title"><i class="fas fa-star"></i> CSF Ratings for <?php echo htmlspecialchars($office); ?></div>
                    <div class="info-grid">
                        <div class="info-item"><span class="info-label">Customers Served</span><span class="info-value"><?php echo $report_data['csf_rating']['customers']; ?></span></div>
                        <div class="info-item"><span class="info-label">Responsiveness</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['responsiveness'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Reliability</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['reliability'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Access & Facilities</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['access_facilities'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Communication</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['communication'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Costs</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['costs'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Integrity</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['integrity'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Assurance</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['assurance'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Outcome</span><span class="info-value"><?php echo number_format($report_data['csf_rating']['outcome'], 2); ?>/5</span></div>
                        <div class="info-item"><span class="info-label">Overall Mean</span><span class="info-value"><span class="<?php echo $report_data['csf_rating']['mean'] >= 4.5 ? 'rating-high' : ($report_data['csf_rating']['mean'] >= 2.5 ? 'rating-medium' : 'rating-low'); ?>"><?php echo number_format($report_data['csf_rating']['mean'], 2); ?></span></span></div>
                        <div class="info-item"><span class="info-label">Satisfaction Level</span><span class="info-value"><?php echo $report_data['csf_rating']['description']; ?></span></div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($report_data['commendations'])): ?>
                <div class="section">
                    <div class="section-title"><i class="fas fa-comment"></i> Commendations & Suggestions</div>
                    <div class="table-responsive">
                        <table class="commendations-table">
                            <thead>
                                <tr><th>Office</th><th>Commendations</th><th>Suggestions / Action Points</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($report_data['commendations'] as $comm): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($report_data['office'] ?? $office); ?></strong></td>
                                    <td><?php echo !empty($comm['commendations']) ? nl2br(htmlspecialchars($comm['commendations'])) : '—'; ?></td>
                                    <td><?php echo !empty($comm['suggestions']) ? nl2br(htmlspecialchars($comm['suggestions'])) : '—'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if (empty($report_data['csf_rating']) && empty($report_data['commendations'])): ?>
                <div class="section">
                    <div class="empty-data">
                        <i class="fas fa-chart-line"></i>
                        <p>No report data available for this period.</p>
                        <p style="font-size: 0.75rem; margin-top: 0.5rem;">Try selecting a different month or year.</p>
                    </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Approval/Disapproval Remarks -->
            <?php if ($report['status'] != 'pending' && !empty($report['approval_remarks'])): ?>
            <div class="remarks-section">
                <h3><i class="fas fa-<?php echo $report['status'] == 'approved' ? 'check-circle' : 'times-circle'; ?>"></i> <?php echo $report['status'] == 'approved' ? 'Approval Remarks' : 'Disapproval Remarks'; ?></h3>
                <p><?php echo nl2br(htmlspecialchars($report['approval_remarks'])); ?></p>
                <p style="margin-top: 0.5rem; color: #666;"><i class="fas fa-user-check"></i> Reviewed by: <?php echo htmlspecialchars($report['approved_by_name'] ?? 'N/A'); ?> on <?php echo $report['approved_date'] ?? $current_date; ?></p>
            </div>
            <?php endif; ?>
            
            <!-- SIGNATURE SECTION (CONDITIONAL WITH DYNAMIC NAMES FROM DATABASE) -->
            <?php if ($report['status'] == 'approved'): ?>
            <div class="signature-section">
                
                <!-- 1. PREPARED BY - Admin/Chairperson (Shown to ALL) -->
                <div class="signature-box">
                    <div class="signature-line">
                        <div class="signature-name"><?php echo htmlspecialchars(strtoupper($admin_user['name'])); ?></div>
                        <div class="signature-title"><?php echo htmlspecialchars($admin_user['title']); ?></div>
                        <div style="font-size: 0.65rem; color: var(--text-muted); margin-top: 5px;">
                            Prepared by
                        </div>
                    </div>
                </div>

                <!-- 2. VERIFIED BY - QA Director (Shown ONLY to QA Director and Campus Director) -->
                <?php if ($user_role === 'director' || $user_role === 'campus_director'): ?>
                <div class="signature-box">
                    <div class="signature-line">
                        <div class="signature-name"><?php echo htmlspecialchars($qa_director['name']); ?></div>
                        <div class="signature-title"><?php echo htmlspecialchars($qa_director['title']); ?></div>
                        <div style="font-size: 0.65rem; color: var(--text-muted); margin-top: 5px;">
                            Verified by
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- 3. APPROVED BY - Campus Director (Shown ONLY to Campus Director) -->
                <?php if ($user_role === 'campus_director'): ?>
                <div class="signature-box">
                    <div class="signature-line">
                        <div class="signature-name"><?php echo htmlspecialchars($campus_director['name']); ?></div>
                        <div class="signature-title"><?php echo htmlspecialchars($campus_director['title']); ?></div>
                        <div style="font-size: 0.65rem; color: var(--text-muted); margin-top: 5px;">
                            Approved by
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>
            <?php endif; ?>

            <div class="form-footer">
                <span>Form: <?php echo $report['report_type'] == 'csf_summary' ? 'F-AQA-CSF-002' : 'F-AQA-CSF-001'; ?></span>
                <span>Generated: <?php echo date('F d, Y h:i A'); ?></span>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <?php if ($user_role === 'director'): ?>
                <a href="director_dashboard.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Reports</a>
                <?php if ($report['status'] == 'pending'): ?>
                    <button onclick="openApproveModal(<?php echo $report['id']; ?>)" class="btn btn-approve"><i class="fas fa-check"></i> Approve Report</button>
                    <button onclick="openRejectModal(<?php echo $report['id']; ?>)" class="btn btn-reject"><i class="fas fa-times"></i> Disapprove Report</button>
                <?php endif; ?>
            <?php elseif ($user_role === 'admin'): ?>
                <?php if ($report['submitted_by'] == $_SESSION['user_id']): ?>
                    <a href="admin_submit_report.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to My Submissions</a>
                <?php else: ?>
                    <a href="admin_submit_report.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Reports</a>
                <?php endif; ?>
                <a href="<?php echo $dashboard_url; ?>" class="btn btn-primary"><i class="fas fa-tachometer-alt"></i> Go to Dashboard</a>
            <?php elseif ($user_role === 'campus_director'): ?>
                <a href="campus_director_dashboard.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
                <a href="<?php echo $dashboard_url; ?>" class="btn btn-primary"><i class="fas fa-tachometer-alt"></i> Dashboard Overview</a>
            <?php else: ?>
                <a href="user_dashboard.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            <?php endif; ?>
            
            <button onclick="window.print()" class="btn btn-info"><i class="fas fa-print"></i> Print Report</button>
        </div>
    </div>
</div>

<footer>
    <p><i class="fas fa-university"></i> BISU Candijay - Customer Satisfaction Feedback System | © <?php echo date('Y'); ?> All rights reserved.</p>
</footer>

<!-- Modals for Director -->
<?php if ($user_role === 'director' && $report['status'] == 'pending'): ?>
<div id="approveModal" class="modal">
    <div class="modal-content">
        <h3><i class="fas fa-check-circle" style="color: var(--success-emerald);"></i> Approve Report</h3>
        <form method="POST" action="director_dashboard.php">
            <input type="hidden" name="report_id" id="approveReportId">
            <input type="hidden" name="action" value="approve">
            <textarea name="remarks" placeholder="Remarks (optional)" rows="3"></textarea>
            <div class="modal-actions">
                <button type="button" onclick="closeModals()" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-approve">Confirm Approval</button>
            </div>
        </form>
    </div>
</div>

<div id="rejectModal" class="modal">
    <div class="modal-content">
        <h3><i class="fas fa-times-circle" style="color: var(--accent-red);"></i> Disapprove Report</h3>
        <form method="POST" action="director_dashboard.php">
            <input type="hidden" name="report_id" id="rejectReportId">
            <input type="hidden" name="action" value="reject">
            <textarea name="remarks" placeholder="Reason for disapproval *" required rows="3"></textarea>
            <div class="modal-actions">
                <button type="button" onclick="closeModals()" class="btn btn-secondary">Cancel</button>
                <button type="submit" class="btn btn-reject">Confirm Disapproval</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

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
        globalSearch.addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const tables = document.querySelectorAll('.table-responsive table');
            tables.forEach(table => {
                const rows = table.querySelectorAll('tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    row.style.display = text.includes(searchTerm) ? '' : 'none';
                });
            });
        });
    }
    
    <?php if ($user_role === 'director' && $report['status'] == 'pending'): ?>
    function openApproveModal(id) {
        document.getElementById('approveReportId').value = id;
        document.getElementById('approveModal').style.display = 'flex';
    }
    function openRejectModal(id) {
        document.getElementById('rejectReportId').value = id;
        document.getElementById('rejectModal').style.display = 'flex';
    }
    function closeModals() {
        document.getElementById('approveModal').style.display = 'none';
        document.getElementById('rejectModal').style.display = 'none';
    }
    window.onclick = (e) => { if(e.target.classList.contains('modal')) closeModals(); }
    document.addEventListener('keydown', (e) => { if(e.key === 'Escape') closeModals(); });
    <?php endif; ?>
    
    window.onbeforeprint = function() {
        document.querySelectorAll('.action-buttons, .btn, .notification-icon, .user-profile, .top-search, .notification-panel').forEach(el => el.style.display = 'none');
    };
    window.onafterprint = function() {
        document.querySelectorAll('.action-buttons, .btn, .notification-icon, .user-profile, .top-search, .notification-panel').forEach(el => el.style.display = '');
    };
</script>

<script>
(function() {
    const bell = document.getElementById('notificationBell');
    const panel = document.getElementById('notificationPanel');
    const countBadge = document.getElementById('notificationCount');
    const listContainer = document.getElementById('notificationList');
    const markAllBtn = document.getElementById('markAllReadBtn');
    let isOpen = false;
    
    function loadNotifications() {
        if (!listContainer) return;
        fetch('api/get_notifications.php?action=list')
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    renderNotifications(data.notifications);
                    updateCount(data.unread_count);
                }
            })
            .catch(err => console.error('Error:', err));
    }
    
    function renderNotifications(notifications) {
        if (!notifications || notifications.length === 0) {
            listContainer.innerHTML = '<div class="notification-empty"><i class="fas fa-bell-slash"></i><p>No notifications yet</p></div>';
            return;
        }
        
        const html = notifications.map(notif => `
            <div class="notification-item ${notif.is_read ? '' : 'unread'}" data-id="${notif.id}" data-link="${notif.link || '#'}">
                <div class="notification-icon-type ${notif.type}"><i class="fas ${notif.type === 'success' ? 'fa-check-circle' : (notif.type === 'danger' ? 'fa-exclamation-circle' : 'fa-bell')}"></i></div>
                <div class="notification-content">
                    <div class="notification-title">${escapeHtml(notif.title)}</div>
                    <div class="notification-message">${escapeHtml(notif.message)}</div>
                    <div class="notification-time"><i class="far fa-clock"></i> ${notif.time_ago}</div>
                </div>
            </div>
        `).join('');
        
        listContainer.innerHTML = html;
        
        listContainer.querySelectorAll('.notification-item').forEach(item => {
            item.addEventListener('click', () => {
                const id = item.dataset.id;
                const link = item.dataset.link;
                if (id && !item.classList.contains('read')) {
                    fetch(`api/get_notifications.php?action=mark_read&id=${id}`);
                }
                if (link && link !== '#') window.location.href = link;
            });
        });
    }
    
    function updateCount(count) {
        if (countBadge) {
            countBadge.textContent = count > 99 ? '99+' : count;
            countBadge.style.display = count > 0 ? 'inline-block' : 'none';
        }
    }
    
    function loadUnreadCount() {
        fetch('api/get_notifications.php?action=count')
            .then(res => res.json())
            .then(data => { if (data.success) updateCount(data.unread_count); })
            .catch(err => console.error('Error:', err));
    }
    
    function markAllAsRead() {
        fetch('api/get_notifications.php?action=mark_all_read')
            .then(res => res.json())
            .then(data => { if (data.success) loadNotifications(); });
    }
    
    if (bell) {
        bell.addEventListener('click', (e) => {
            e.stopPropagation();
            if (isOpen) {
                panel.classList.remove('show');
                isOpen = false;
            } else {
                loadNotifications();
                panel.classList.add('show');
                isOpen = true;
            }
        });
    }
    
    if (markAllBtn) markAllBtn.addEventListener('click', markAllAsRead);
    
    document.addEventListener('click', (e) => {
        if (isOpen && panel && !panel.contains(e.target) && !bell.contains(e.target)) {
            panel.classList.remove('show');
            isOpen = false;
        }
    });
    
    loadUnreadCount();
    setInterval(loadUnreadCount, 15000);
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
})();
</script>
</body>
</html>