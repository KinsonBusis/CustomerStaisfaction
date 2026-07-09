<?php
// campus_director_dashboard.php - ENHANCED VERSION WITH NOTIFICATION SYSTEM
// All Reports merged into Dashboard Overview with proper month filtering

session_start();
require_once 'includes/auth_functions.php';
require_once 'includes/init.php';

if (!isset($_SESSION['user_id']) || $_SESSION['account_type'] !== 'campus_director') {
    header("Location: login.php");
    exit();
}

$pdo = getDBConnection();

define('CAMPUS_MIN_YEAR', 2025);
define('CAMPUS_MAX_YEAR', 2030);

$selected_year = isset($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) && is_numeric($_GET['month']) && $_GET['month'] > 0 ? (int)$_GET['month'] : null;

if ($selected_year < CAMPUS_MIN_YEAR) $selected_year = CAMPUS_MIN_YEAR;
if ($selected_year > CAMPUS_MAX_YEAR) $selected_year = CAMPUS_MAX_YEAR;

$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$type_filter = isset($_GET['type']) ? $_GET['type'] : 'all';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$view = isset($_GET['view']) ? $_GET['view'] : 'dashboard';

$month_names_full = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

// ============================================
// STATISTICS QUERY - With proper month filtering
// ============================================
$stats_sql = "SELECT 
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
        COUNT(*) as total_count,
        COUNT(CASE WHEN report_type = 'csf_summary' AND status = 'approved' THEN 1 END) as approved_csf_count,
        COUNT(CASE WHEN report_type = 'office_card' AND status = 'approved' THEN 1 END) as approved_office_count,
        COUNT(CASE WHEN report_type = 'csf_summary' THEN 1 END) as total_csf_count,
        COUNT(CASE WHEN report_type = 'office_card' THEN 1 END) as total_office_count,
        COUNT(DISTINCT report_office_id) as unique_offices,
        COUNT(DISTINCT submitted_by) as unique_submitters,
        MAX(approved_at) as latest_approval,
        MIN(approved_at) as earliest_approval
        FROM submitted_reports
        WHERE EXTRACT(YEAR FROM submitted_at) = :year";

$stats_params = [':year' => $selected_year];

// Add month filter if selected
if ($selected_month !== null && $selected_month > 0) {
    $stats_sql .= " AND EXTRACT(MONTH FROM submitted_at) = :month";
    $stats_params[':month'] = $selected_month;
}

$stats_stmt = $pdo->prepare($stats_sql);
$stats_stmt->execute($stats_params);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// ============================================
// MAIN REPORTS QUERY - With proper month filtering
// ============================================
$sql = "SELECT sr.*, 
        u.full_name as submitted_by_name, u.username as submitted_by_username, u.email as submitted_by_email,
        a.full_name as qa_director_name,
        TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
        TO_CHAR(sr.submitted_at, 'HH12:MI AM') as submitted_time,
        TO_CHAR(sr.approved_at, 'FMMonth DD, YYYY') as approved_date,
        TO_CHAR(sr.approved_at, 'HH12:MI AM') as approved_time,
        CASE 
            WHEN sr.report_type = 'csf_summary' THEN 'CSF Summary Report'
            WHEN sr.report_type = 'office_card' THEN 'Office Report Card'
            ELSE 'Unknown Report Type'
        END as report_type_display,
        CASE 
            WHEN sr.report_type = 'csf_summary' THEN 'All Offices'
            ELSE o.office_name
        END as report_coverage
        FROM submitted_reports sr
        LEFT JOIN users u ON sr.submitted_by = u.id
        LEFT JOIN users a ON sr.approved_by = a.id
        LEFT JOIN offices o ON sr.report_office_id = o.id
        WHERE 1=1";

$params = [];
$params[':year'] = $selected_year;
$sql .= " AND EXTRACT(YEAR FROM sr.submitted_at) = :year";

// Add month filter if selected
if ($selected_month !== null && $selected_month > 0) {
    $sql .= " AND EXTRACT(MONTH FROM sr.submitted_at) = :month";
    $params[':month'] = $selected_month;
}

if ($status_filter !== 'all') {
    $sql .= " AND sr.status = :status";
    $params[':status'] = $status_filter;
}
if ($type_filter !== 'all') {
    $sql .= " AND sr.report_type = :type";
    $params[':type'] = $type_filter;
}
if (!empty($date_from)) {
    $sql .= " AND DATE(sr.submitted_at) >= :date_from";
    $params[':date_from'] = $date_from;
}
if (!empty($date_to)) {
    $sql .= " AND DATE(sr.submitted_at) <= :date_to";
    $params[':date_to'] = $date_to;
}
if (!empty($search)) {
    $sql .= " AND (sr.report_title ILIKE :search OR u.full_name ILIKE :search OR o.office_name ILIKE :search)";
    $params[':search'] = "%$search%";
}

$sql .= " ORDER BY CASE sr.status 
            WHEN 'pending' THEN 1 
            WHEN 'approved' THEN 2 
            WHEN 'rejected' THEN 3 
            ELSE 4 
        END, sr.submitted_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$all_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ============================================
// MONTHLY STATISTICS FOR CHARTS - Filter by selected year only (charts show full year trend)
// ============================================
$monthly_sql = "SELECT 
        EXTRACT(YEAR FROM submitted_at) as year,
        EXTRACT(MONTH FROM submitted_at) as month,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
        COUNT(CASE WHEN report_type = 'csf_summary' THEN 1 END) as csf_count,
        COUNT(CASE WHEN report_type = 'office_card' THEN 1 END) as office_count,
        COUNT(*) as total
        FROM submitted_reports
        WHERE EXTRACT(YEAR FROM submitted_at) = :year
        GROUP BY EXTRACT(YEAR FROM submitted_at), EXTRACT(MONTH FROM submitted_at)
        ORDER BY month ASC";
$monthly_stmt = $pdo->prepare($monthly_sql);
$monthly_stmt->execute([':year' => $selected_year]);
$monthly_stats = $monthly_stmt->fetchAll(PDO::FETCH_ASSOC);

// ============================================
// APPROVAL TIME STATS - Filter by year and month
// ============================================
$approval_time_sql = "SELECT 
        AVG(EXTRACT(EPOCH FROM (approved_at - submitted_at))/86400) as avg_approval_days,
        MIN(EXTRACT(EPOCH FROM (approved_at - submitted_at))/86400) as min_approval_days,
        MAX(EXTRACT(EPOCH FROM (approved_at - submitted_at))/86400) as max_approval_days
        FROM submitted_reports
        WHERE status = 'approved' AND approved_at IS NOT NULL
        AND EXTRACT(YEAR FROM submitted_at) = :year";

$approval_params = [':year' => $selected_year];
if ($selected_month !== null && $selected_month > 0) {
    $approval_time_sql .= " AND EXTRACT(MONTH FROM submitted_at) = :month";
    $approval_params[':month'] = $selected_month;
}

$stmt = $pdo->prepare($approval_time_sql);
$stmt->execute($approval_params);
$approval_stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Format months for charts
$formatted_months = [];
$approved_data = [];
$pending_data = [];
$rejected_data = [];

$all_months = [];
for ($m = 1; $m <= 12; $m++) {
    $all_months[$m] = ['approved' => 0, 'pending' => 0, 'rejected' => 0];
}
foreach ($monthly_stats as $stat) {
    $month_num = (int)$stat['month'];
    $all_months[$month_num] = [
        'approved' => (int)$stat['approved'],
        'pending' => (int)$stat['pending'],
        'rejected' => (int)$stat['rejected']
    ];
}
for ($m = 1; $m <= 12; $m++) {
    $formatted_months[] = date('M', mktime(0, 0, 0, $m, 1));
    $approved_data[] = $all_months[$m]['approved'];
    $pending_data[] = $all_months[$m]['pending'];
    $rejected_data[] = $all_months[$m]['rejected'];
}

// Set default values if stats are null
if (!$stats) {
    $stats = ['approved_count' => 0, 'pending_count' => 0, 'rejected_count' => 0, 'total_count' => 0,
              'approved_csf_count' => 0, 'approved_office_count' => 0, 'total_csf_count' => 0,
              'total_office_count' => 0, 'unique_offices' => 0, 'unique_submitters' => 0,
              'latest_approval' => null, 'earliest_approval' => null];
}
if (!$approval_stats) $approval_stats = ['avg_approval_days' => 0, 'min_approval_days' => 0, 'max_approval_days' => 0];

$all_years = range(CAMPUS_MAX_YEAR, CAMPUS_MIN_YEAR);
$month_name = $selected_month !== null && $selected_month > 0 ? $month_names_full[$selected_month] : 'All Months';
$display_period = $selected_month !== null && $selected_month > 0 ? $month_name . ' ' . $selected_year : $selected_year;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Campus Director Dashboard | BISU Candijay</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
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
        .top-bar { position: sticky; top: 0; z-index: 990; background: rgba(255,255,255,0.96); backdrop-filter: blur(8px); border-bottom: 1px solid var(--border-light); padding: 0.75rem 2rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
        .mobile-toggle { display: none; background: none; border: none; font-size: 1.4rem; color: var(--primary-deep); cursor: pointer; }
        .search-bar { display: flex; align-items: center; background: #F8FAFE; padding: 0.5rem 1rem; border-radius: 40px; gap: 10px; width: 260px; border: 1px solid var(--border-light); }
        .search-bar i { color: var(--text-muted); }
        .search-bar input { background: transparent; border: none; outline: none; font-size: 0.85rem; width: 100%; font-family: 'Inter', sans-serif; }
        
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
        .user-avatar {
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, var(--accent-purple), #7c3aed);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: white;
        }

        .content-container { padding: 1.8rem 2rem; max-width: 1600px; margin: 0 auto; }
        
        .welcome-card { background: linear-gradient(135deg, var(--accent-purple), #7c3aed); border-radius: 28px; padding: 1.5rem 2rem; margin-bottom: 2rem; box-shadow: var(--shadow-md); border: none; display: flex; align-items: center; gap: 1.5rem; flex-wrap: wrap; }
        .welcome-avatar { width: 70px; height: 70px; background: rgba(255,255,255,0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: white; }
        .welcome-text h2 { font-size: 1.5rem; font-weight: 700; margin-bottom: 0.3rem; color: white; }
        .welcome-text p { font-size: 0.8rem; color: rgba(255,255,255,0.8); }
        .role-badge { display: inline-flex; align-items: center; gap: 0.5rem; background: rgba(255,255,255,0.2); padding: 0.25rem 1rem; border-radius: 40px; font-size: 0.75rem; color: white; margin-top: 0.5rem; }

        /* Period Selector - Director Dashboard Style */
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
        .period-stats {
            display: flex;
            gap: 24px;
            flex-wrap: wrap;
        }
        .period-stat-item {
            text-align: center;
            padding: 0 16px;
            border-left: 1px solid var(--border-light);
        }
        .period-stat-item:first-child {
            border-left: none;
        }
        .period-stat-value {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--primary-deep);
        }
        .period-stat-label {
            font-size: 0.7rem;
            color: var(--text-muted);
            text-transform: uppercase;
        }
        .current-badge {
            background: rgba(16, 185, 129, 0.15);
            color: var(--success-emerald);
            padding: 0.25rem 0.75rem;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 500;
        }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; border: 1px solid var(--border-light); transition: var(--transition); box-shadow: var(--shadow-sm); }
        .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: rgba(13,148,136,0.2); }
        .stat-number { font-size: 2rem; font-weight: 800; letter-spacing: -1px; color: var(--primary-deep); margin-bottom: 0.2rem; }
        .stat-label { font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.3px; color: var(--text-muted); }
        .stat-period-note { font-size: 0.7rem; color: var(--accent-teal); margin-top: 0.5rem; display: inline-block; background: var(--accent-teal-light); padding: 0.2rem 0.6rem; border-radius: 20px; }

        .view-tabs { display: flex; gap: 0.5rem; margin-bottom: 2rem; background: var(--primary-card); padding: 0.5rem; border-radius: 50px; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .tab { padding: 0.7rem 1.5rem; border-radius: 40px; cursor: pointer; font-weight: 600; font-size: 0.85rem; color: var(--text-secondary); transition: var(--transition); text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
        .tab i { font-size: 0.9rem; }
        .tab.active { background: var(--accent-teal); color: white; box-shadow: var(--shadow-sm); }
        .tab:hover:not(.active) { background: var(--accent-teal-light); color: var(--accent-teal); }

        .filter-bar { background: var(--primary-card); border-radius: 28px; padding: 1rem 1.5rem; margin-bottom: 2rem; border: 1px solid var(--border-light); display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; box-shadow: var(--shadow-sm); }
        .filter-group { display: flex; align-items: center; gap: 0.5rem; background: #F8FAFE; padding: 0.3rem 1rem; border-radius: 40px; }
        .filter-group label { font-weight: 600; font-size: 0.75rem; color: var(--text-muted); }
        .filter-group select, .filter-group input { padding: 0.5rem 0.8rem; border: 1px solid var(--border-light); border-radius: 30px; font-size: 0.8rem; background: white; outline: none; }
        .btn { padding: 0.5rem 1rem; border-radius: 40px; font-size: 0.75rem; font-weight: 600; cursor: pointer; transition: var(--transition); text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; border: none; font-family: inherit; }
        .btn-primary { background: var(--accent-teal); color: white; }
        .btn-primary:hover { background: #0B7A6F; transform: translateY(-1px); }
        .btn-secondary { background: #F1F5F9; color: var(--text-secondary); }
        .btn-view { background: var(--accent-teal-light); color: var(--accent-teal); }
        .btn-view:hover { background: var(--accent-teal); color: white; }

        .reports-section { background: var(--primary-card); border-radius: 28px; border: 1px solid var(--border-light); overflow: hidden; box-shadow: var(--shadow-sm); margin-bottom: 2rem; }
        .section-header { background: #F8FAFE; padding: 1rem 1.5rem; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-light); }
        .section-header h2 { font-size: 1rem; font-weight: 700; color: var(--primary-deep); display: flex; align-items: center; gap: 0.6rem; }
        .table-container { overflow-x: auto; padding: 0 1rem 1rem 1rem; }
        table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
        th { background: #F8FAFE; padding: 1rem; text-align: left; font-weight: 700; color: var(--primary-deep); border-bottom: 1px solid var(--border-light); }
        td { padding: 1rem; border-bottom: 1px solid var(--border-light); color: var(--text-secondary); }
        tr:hover td { background: #F9FBFE; color: var(--text-primary); }

        .report-type-badge { display: inline-block; padding: 0.2rem 0.7rem; border-radius: 30px; font-size: 0.65rem; font-weight: 600; }
        .type-csf { background: #EFF6FF; color: var(--accent-blue); }
        .type-office { background: #FEFCE8; color: var(--accent-gold); }
        .status-badge { display: inline-block; padding: 0.2rem 0.7rem; border-radius: 30px; font-size: 0.65rem; font-weight: 600; }
        .status-approved { background: #E6F7EC; color: var(--success-emerald); }
        .status-pending { background: #FEFCE8; color: var(--accent-gold); }
        .status-rejected { background: #FEF2F2; color: var(--accent-red); }

        .analytics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .analytics-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .analytics-card h3 { font-size: 1rem; font-weight: 700; color: var(--primary-deep); margin-bottom: 1rem; display: flex; align-items: center; gap: 0.6rem; border-bottom: 2px solid var(--accent-teal); padding-bottom: 0.5rem; }
        .chart-container { height: 280px; position: relative; }

        .empty-state { text-align: center; padding: 3rem 2rem; color: var(--text-muted); }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; color: var(--accent-teal); }

        .pagination { display: flex; justify-content: center; gap: 0.5rem; margin-top: 1.5rem; padding: 1rem; }
        .page-btn { padding: 0.4rem 0.8rem; border-radius: 8px; background: #F1F5F9; color: var(--text-secondary); text-decoration: none; font-size: 0.75rem; transition: var(--transition); display: inline-block; }
        .page-btn:hover, .page-btn.active { background: var(--accent-teal); color: white; }
        .page-btn.disabled { opacity: 0.5; cursor: not-allowed; pointer-events: none; }

        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 1.5rem; margin-top: 2rem; border-top: 1px solid var(--border-light); text-align: center; font-size: 0.7rem; color: var(--text-muted); }

        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .mobile-toggle { display: block; }
            .content-container { padding: 1rem; }
            .stats-grid { grid-template-columns: 1fr; }
            .analytics-grid { grid-template-columns: 1fr; }
            .view-tabs { flex-wrap: wrap; border-radius: 24px; background: transparent; padding: 0; gap: 0.5rem; }
            .tab { background: white; border: 1px solid var(--border-light); }
            .filter-bar { flex-direction: column; align-items: stretch; }
            .filter-group { justify-content: space-between; }
            .period-selector { flex-direction: column; align-items: stretch; }
            .selector-group { justify-content: space-between; }
            .period-stats { justify-content: space-between; }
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
        <div class="search-bar"><i class="fas fa-search"></i><input type="text" id="globalSearch" placeholder="Search reports..."></div>
        <div class="top-actions" style="display: flex; align-items: center; gap: 1.2rem;">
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
                <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['full_name'] ?? 'CD', 0, 2)); ?></div>
                <span style="font-size:0.85rem; font-weight:500;"><?php echo htmlspecialchars(explode(' ', $_SESSION['full_name'] ?? 'Campus Director')[0]); ?></span>
                <a href="logout.php" style="color: var(--text-muted);"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <div class="content-container">
        <!-- Welcome Card -->
        <div class="welcome-card">
            <div class="welcome-avatar"><i class="fas fa-university"></i></div>
            <div class="welcome-text">
                <h2>Welcome back, <?php echo htmlspecialchars(explode(' ', $_SESSION['full_name'] ?? 'Campus Director')[0]); ?>!</h2>
                <p>Monitor all QA reports and office performance | Strategic Planning 2025-2030</p>
                <div><span class="role-badge"><i class="fas fa-trophy"></i> Campus Director Oversight</span></div>
            </div>
        </div>

        <!-- Period Selector - Director Dashboard Style -->
        <div class="period-selector" data-aos="fade-up">
            <div style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center;">
                <form method="GET" id="periodForm" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center;">
                    <input type="hidden" name="view" value="<?php echo $view; ?>">
                    <input type="hidden" name="status" value="<?php echo $status_filter; ?>">
                    <input type="hidden" name="type" value="<?php echo $type_filter; ?>">
                    <input type="hidden" name="date_from" value="<?php echo $date_from; ?>">
                    <input type="hidden" name="date_to" value="<?php echo $date_to; ?>">
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                    
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-alt"></i> Year:</label>
                        <select name="year" onchange="document.getElementById('periodForm').submit()">
                            <?php foreach ($all_years as $year_option): ?>
                                <option value="<?php echo $year_option; ?>" <?php echo $selected_year == $year_option ? 'selected' : ''; ?>>
                                    <?php echo $year_option; ?> <?php echo $year_option == date('Y') ? '(Current)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-month"></i> Month:</label>
                        <select name="month" onchange="document.getElementById('periodForm').submit()">
                            <option value="" <?php echo $selected_month === null ? 'selected' : ''; ?>>All Months</option>
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo $m; ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>>
                                    <?php echo $month_names_full[$m]; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </form>
            </div>
          
        </div>

        <!-- View Tabs -->
        <div class="view-tabs">
            <a href="?view=dashboard&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>" class="tab <?php echo $view == 'dashboard' ? 'active' : ''; ?>"><i class="fas fa-tachometer-alt"></i> Dashboard Overview</a>
            <a href="?view=approved&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>" class="tab <?php echo $view == 'approved' ? 'active' : ''; ?>"><i class="fas fa-check-circle"></i> Approved Reports</a>
        </div>

        <?php if ($view == 'dashboard'): ?>
            <!-- DASHBOARD VIEW -->
            
            <!-- Statistics Cards with period indication -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $stats['total_count'] ?? 0; ?></div>
                    <div class="stat-label">Total Reports</div>
                    <small style="color: var(--text-muted);">CSF: <?php echo $stats['total_csf_count'] ?? 0; ?> | Office: <?php echo $stats['total_office_count'] ?? 0; ?></small>
                    <div class="stat-period-note"><i class="fas fa-calendar-alt"></i> <?php echo $display_period; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: var(--success-emerald);"><?php echo $stats['approved_count'] ?? 0; ?></div>
                    <div class="stat-label">Approved Reports</div>
                    <small style="color: var(--text-muted);"><?php echo $stats['total_count'] > 0 ? round(($stats['approved_count'] / max($stats['total_count'], 1)) * 100, 1) : 0; ?>% approval rate</small>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: var(--accent-gold);"><?php echo $stats['pending_count'] ?? 0; ?></div>
                    <div class="stat-label">Pending Review</div>
                    <small style="color: var(--text-muted);">Awaiting QA Director</small>
                </div>
                <div class="stat-card">
                    <div class="stat-number" style="color: var(--accent-red);"><?php echo $stats['rejected_count'] ?? 0; ?></div>
                    <div class="stat-label">Disapproved</div>
                    <small style="color: var(--text-muted);">Returned for revision</small>
                </div>
            </div>

            <!-- Charts Section - showing full year trend -->
            <div class="analytics-grid">
                <div class="analytics-card"><h3><i class="fas fa-chart-pie"></i> Report Distribution (<?php echo $display_period; ?>)</h3><div class="chart-container"><canvas id="reportTypeChart"></canvas></div></div>
                <div class="analytics-card"><h3><i class="fas fa-chart-line"></i> Monthly Trends - <?php echo $selected_year; ?></h3><div class="chart-container"><canvas id="monthlyTrendsChart"></canvas></div></div>
            </div>
            <!-- ALL REPORTS TABLE -->
            <div class="reports-section">
                <div class="section-header">
                    <h2><i class="fas fa-file-alt"></i> All Reports (Pending, Approved, Disapproved)</h2>
                   
                </div>
                
                <!-- Filter Bar inside Dashboard -->
                <div class="filter-bar" style="margin: 1rem 1rem 0 1rem; width: auto;">
                    <div class="filter-group"><label>Status:</label>
                        <select id="statusFilter" onchange="updateFilters()">
                            <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="approved" <?php echo $status_filter == 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="rejected" <?php echo $status_filter == 'rejected' ? 'selected' : ''; ?>>Disapproved</option>
                        </select>
                    </div>
                    <div class="filter-group"><label>Type:</label>
                        <select id="typeFilter" onchange="updateFilters()">
                            <option value="all" <?php echo $type_filter == 'all' ? 'selected' : ''; ?>>All Types</option>
                            <option value="csf_summary" <?php echo $type_filter == 'csf_summary' ? 'selected' : ''; ?>>CSF Summary</option>
                            <option value="office_card" <?php echo $type_filter == 'office_card' ? 'selected' : ''; ?>>Office Card</option>
                        </select>
                    </div>
                    <div class="filter-group"><label>From:</label><input type="date" id="dateFrom" value="<?php echo $date_from; ?>"></div>
                    <div class="filter-group"><label>To:</label><input type="date" id="dateTo" value="<?php echo $date_to; ?>"></div>
                    <div class="filter-group"><label>Search:</label><input type="text" id="searchInput" placeholder="Title, office..." value="<?php echo htmlspecialchars($search); ?>"></div>
                    <div class="filter-actions"><button onclick="updateFilters()" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button>
                    <a href="?view=dashboard&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>" class="btn btn-secondary"><i class="fas fa-redo"></i> Reset Filters</a></div>
                </div>
                
                <div class="table-container">
                    <?php if (empty($all_reports)): ?>
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <h3>No Reports Found</h3>
                            <p>No reports found for <?php echo $display_period; ?>.</p>
                            <?php if ($selected_month !== null && $selected_month > 0): ?>
                                <p style="margin-top: 0.5rem;">Try selecting "All Months" or a different period.</p>
                            <?php endif; ?>
                            <a href="?view=dashboard&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>" class="btn btn-primary" style="margin-top: 1rem;">Clear All Filters</a>
                        </div>
                    <?php else: ?>
                        <?php
                        $reports_page = isset($_GET['reports_page']) ? (int)$_GET['reports_page'] : 1;
                        $per_page = 10;
                        $total_reports = count($all_reports);
                        $total_pages = ceil($total_reports / $per_page);
                        if ($reports_page < 1) $reports_page = 1;
                        if ($reports_page > $total_pages && $total_pages > 0) $reports_page = $total_pages;
                        $offset = ($reports_page - 1) * $per_page;
                        $paginated_reports = array_slice($all_reports, $offset, $per_page);
                        ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Title</th>
                                    <th>Type</th>
                                    <th>Coverage</th>
                                    <th>Period</th>
                                    <th>Submitted By</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($paginated_reports as $report): ?>
                                <tr>
                                    <td>#<?php echo str_pad($report['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                    <td><strong><?php echo htmlspecialchars($report['report_title']); ?></strong><br><small style="color: var(--text-muted);"><?php echo htmlspecialchars(substr($report['report_notes'] ?? '', 0, 50)); ?></small></td>
                                    <td><span class="report-type-badge <?php echo $report['report_type'] == 'csf_summary' ? 'type-csf' : 'type-office'; ?>"><?php echo $report['report_type_display']; ?></span></td>
                                    <td><?php echo htmlspecialchars($report['report_coverage'] ?? 'N/A'); ?></td>
                                    <td><?php echo date('F Y', mktime(0,0,0,$report['report_month'],1,$report['report_year'])); ?></td>
                                    <td><?php echo htmlspecialchars($report['submitted_by_name'] ?? 'Unknown'); ?></td>
                                    <td><span class="status-badge status-<?php echo $report['status']; ?>"><?php echo ucfirst($report['status']); ?></span></td>
                                    <td><a href="view_report.php?id=<?php echo $report['id']; ?>" class="btn btn-view btn-sm"><i class="fas fa-eye"></i> View</a></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php if ($reports_page > 1): ?>
                                <a href="?view=dashboard&reports_page=<?php echo $reports_page - 1; ?>&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>&status=<?php echo $status_filter; ?>&type=<?php echo $type_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo urlencode($search); ?>" class="page-btn"><i class="fas fa-chevron-left"></i> Prev</a>
                            <?php else: ?>
                                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i> Prev</span>
                            <?php endif; ?>
                            
                            <?php 
                            $start_page = max(1, $reports_page - 2);
                            $end_page = min($total_pages, $reports_page + 2);
                            if ($start_page > 1) {
                                echo '<a href="?view=dashboard&reports_page=1&year=' . $selected_year . '&month=' . $selected_month . '&status=' . $status_filter . '&type=' . $type_filter . '&date_from=' . $date_from . '&date_to=' . $date_to . '&search=' . urlencode($search) . '" class="page-btn">1</a>';
                                if ($start_page > 2) echo '<span class="page-btn disabled">...</span>';
                            }
                            for ($i = $start_page; $i <= $end_page; $i++): ?>
                                <a href="?view=dashboard&reports_page=<?php echo $i; ?>&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>&status=<?php echo $status_filter; ?>&type=<?php echo $type_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo urlencode($search); ?>" class="page-btn <?php echo $i == $reports_page ? 'active' : ''; ?>"><?php echo $i; ?></a>
                            <?php endfor;
                            if ($end_page < $total_pages) {
                                if ($end_page < $total_pages - 1) echo '<span class="page-btn disabled">...</span>';
                                echo '<a href="?view=dashboard&reports_page=' . $total_pages . '&year=' . $selected_year . '&month=' . $selected_month . '&status=' . $status_filter . '&type=' . $type_filter . '&date_from=' . $date_from . '&date_to=' . $date_to . '&search=' . urlencode($search) . '" class="page-btn">' . $total_pages . '</a>';
                            }
                            ?>
                            
                            <?php if ($reports_page < $total_pages): ?>
                                <a href="?view=dashboard&reports_page=<?php echo $reports_page + 1; ?>&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>&status=<?php echo $status_filter; ?>&type=<?php echo $type_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo urlencode($search); ?>" class="page-btn">Next <i class="fas fa-chevron-right"></i></a>
                            <?php else: ?>
                                <span class="page-btn disabled">Next <i class="fas fa-chevron-right"></i></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($view == 'approved'): ?>
            <!-- APPROVED REPORTS VIEW -->
            <div class="filter-bar">
                <div class="filter-group"><label>Type:</label>
                    <select id="typeFilterApproved" onchange="updateFiltersApproved()">
                        <option value="all" <?php echo $type_filter == 'all' ? 'selected' : ''; ?>>All Types</option>
                        <option value="csf_summary" <?php echo $type_filter == 'csf_summary' ? 'selected' : ''; ?>>CSF Summary</option>
                        <option value="office_card" <?php echo $type_filter == 'office_card' ? 'selected' : ''; ?>>Office Card</option>
                    </select>
                </div>
                <div class="filter-group"><label>From:</label><input type="date" id="dateFromApproved" value="<?php echo $date_from; ?>"></div>
                <div class="filter-group"><label>To:</label><input type="date" id="dateToApproved" value="<?php echo $date_to; ?>"></div>
                <div class="filter-group"><label>Search:</label><input type="text" id="searchInputApproved" placeholder="Title, office..." value="<?php echo htmlspecialchars($search); ?>"></div>
                <div class="filter-actions"><button onclick="updateFiltersApproved()" class="btn btn-primary"><i class="fas fa-filter"></i> Filter</button><a href="?view=approved&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>" class="btn btn-secondary"><i class="fas fa-redo"></i> Reset</a></div>
            </div>

            <div class="stats-grid" style="grid-template-columns: repeat(3, 1fr);">
                <div class="stat-card"><div class="stat-number" style="color: var(--success-emerald);"><?php echo $stats['approved_count'] ?? 0; ?></div><div class="stat-label">Total Approved</div><div class="stat-period-note"><i class="fas fa-calendar-alt"></i> <?php echo $display_period; ?></div></div>
                <div class="stat-card"><div class="stat-number"><?php echo $stats['approved_csf_count'] ?? 0; ?></div><div class="stat-label">CSF Reports</div></div>
                <div class="stat-card"><div class="stat-number"><?php echo $stats['approved_office_count'] ?? 0; ?></div><div class="stat-label">Office Cards</div></div>
            </div>

            <div class="reports-section">
                <div class="section-header"><h2><i class="fas fa-check-circle"></i> Approved Reports</h2><span>Total: <?php echo $stats['approved_count'] ?? 0; ?></span></div>
                <div class="table-container">
                    <?php $approved_only = array_filter($all_reports, fn($r) => $r['status'] == 'approved'); if (empty($approved_only)): ?>
                        <div class="empty-state"><i class="fas fa-check-circle"></i><h3>No Approved Reports</h3><p>No reports have been approved by the QA Director for <?php echo $display_period; ?>.</p></div>
                    <?php else: ?>
                        <?php
                        $page_approved = isset($_GET['page_approved']) ? (int)$_GET['page_approved'] : 1;
                        $per_page_approved = 10;
                        $total_approved = count($approved_only);
                        $total_pages_approved = ceil($total_approved / $per_page_approved);
                        $offset_approved = ($page_approved - 1) * $per_page_approved;
                        $paginated_approved = array_slice($approved_only, $offset_approved, $per_page_approved);
                        ?>
                        <table>
                            <thead><tr><th>ID</th><th>Title</th><th>Type</th><th>Coverage</th><th>Period</th><th>Approved Date</th><th>Approved By</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($paginated_approved as $report): ?>
                                <tr>
                                    <td>#<?php echo str_pad($report['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                    <td><strong><?php echo htmlspecialchars($report['report_title']); ?></strong></td>
                                    <td><span class="report-type-badge <?php echo $report['report_type'] == 'csf_summary' ? 'type-csf' : 'type-office'; ?>"><?php echo $report['report_type_display']; ?></span></td>
                                    <td><?php echo htmlspecialchars($report['report_coverage'] ?? 'N/A'); ?></td>
                                    <td><?php echo date('F Y', mktime(0,0,0,$report['report_month'],1,$report['report_year'])); ?></td>
                                    <td><?php echo $report['approved_date'] ?? 'N/A'; ?></td>
                                    <td><?php echo htmlspecialchars($report['qa_director_name'] ?? 'Dr. Gina M. Galbo'); ?></td>
                                    <td><a href="view_report.php?id=<?php echo $report['id']; ?>" class="btn btn-view btn-sm"><i class="fas fa-eye"></i> View</a></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <?php if ($total_pages_approved > 1): ?>
                        <div class="pagination">
                            <?php if ($page_approved > 1): ?>
                                <a href="?view=approved&page_approved=<?php echo $page_approved - 1; ?>&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>&type=<?php echo $type_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo urlencode($search); ?>" class="page-btn"><i class="fas fa-chevron-left"></i> Prev</a>
                            <?php else: ?>
                                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i> Prev</span>
                            <?php endif; ?>
                            <?php for ($i = 1; $i <= $total_pages_approved; $i++): ?>
                                <a href="?view=approved&page_approved=<?php echo $i; ?>&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>&type=<?php echo $type_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo urlencode($search); ?>" class="page-btn <?php echo $i == $page_approved ? 'active' : ''; ?>"><?php echo $i; ?></a>
                            <?php endfor; ?>
                            <?php if ($page_approved < $total_pages_approved): ?>
                                <a href="?view=approved&page_approved=<?php echo $page_approved + 1; ?>&year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>&type=<?php echo $type_filter; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&search=<?php echo urlencode($search); ?>" class="page-btn">Next <i class="fas fa-chevron-right"></i></a>
                            <?php else: ?>
                                <span class="page-btn disabled">Next <i class="fas fa-chevron-right"></i></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- Summary Footer -->
        <div style="text-align: center; margin-top: 1rem; padding: 1rem; background: #F1F5F9; border-radius: 24px;">
            <p style="font-size: 0.75rem; color: var(--text-muted);">
                <i class="fas fa-chart-simple"></i> 
                Showing data for <strong><?php echo $display_period; ?></strong> | 
                Strategic Planning Period 2025-2030 | BISU Candijay - Campus Director's Office
            </p>
        </div>
        
        <!-- Refresh Dashboard Link -->
        <div style="text-align: right; margin-top: 1rem;">
            <a href="campus_director_dashboard.php?year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>&view=dashboard" class="btn btn-secondary"><i class="fas fa-chart-line"></i> Refresh Dashboard</a>
        </div>
    </div>
</div>

<footer><p><i class="fas fa-university"></i> BISU Candijay - Campus Director's Office | © <?php echo date('Y'); ?> All rights reserved.</p></footer>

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

    <?php if ($view == 'dashboard'): ?>
    // Report Type Distribution Chart (shows only filtered data)
    new Chart(document.getElementById('reportTypeChart'), {
        type: 'doughnut',
        data: { 
            labels: ['CSF Summary Reports', 'Office Report Cards'], 
            datasets: [{ 
                data: [<?php echo $stats['total_csf_count'] ?? 0; ?>, <?php echo $stats['total_office_count'] ?? 0; ?>], 
                backgroundColor: ['#3B82F6', '#10B981'], 
                borderWidth: 0, 
                hoverOffset: 10 
            }] 
        },
        options: { 
            responsive: true, 
            maintainAspectRatio: false, 
            cutout: '60%', 
            plugins: { 
                legend: { position: 'bottom', labels: { font: { size: 11 } } } 
            } 
        }
    });
    
    // Monthly Trends Chart (shows full year trend)
    new Chart(document.getElementById('monthlyTrendsChart'), {
        type: 'line',
        data: { 
            labels: <?php echo json_encode($formatted_months); ?>, 
            datasets: [
                { label: 'Approved', data: <?php echo json_encode($approved_data); ?>, borderColor: '#10B981', backgroundColor: 'rgba(16,185,129,0.05)', tension: 0.3, fill: true, borderWidth: 2, pointBackgroundColor: '#10B981', pointRadius: 3 },
                { label: 'Pending', data: <?php echo json_encode($pending_data); ?>, borderColor: '#F59E0B', backgroundColor: 'rgba(245,158,11,0.05)', tension: 0.3, fill: true, borderWidth: 2, pointBackgroundColor: '#F59E0B', pointRadius: 3 },
                { label: 'Disapproved', data: <?php echo json_encode($rejected_data); ?>, borderColor: '#EF4444', backgroundColor: 'rgba(239,68,68,0.05)', tension: 0.3, fill: true, borderWidth: 2, pointBackgroundColor: '#EF4444', pointRadius: 3 }
            ] 
        },
        options: { 
            responsive: true, 
            maintainAspectRatio: false, 
            plugins: { legend: { position: 'bottom' } }, 
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1, precision: 0 } } } 
        }
    });
    <?php endif; ?>

    // Filter functions for Dashboard (All Reports)
    function updateFilters() {
        const status = document.getElementById('statusFilter')?.value || 'all';
        const type = document.getElementById('typeFilter')?.value || 'all';
        const dateFrom = document.getElementById('dateFrom')?.value || '';
        const dateTo = document.getElementById('dateTo')?.value || '';
        const search = document.getElementById('searchInput')?.value || '';
        const year = <?php echo $selected_year; ?>;
        const month = <?php echo $selected_month !== null ? $selected_month : 'null'; ?>;
        window.location.href = `?view=dashboard&year=${year}&month=${month}&status=${status}&type=${type}&date_from=${dateFrom}&date_to=${dateTo}&search=${encodeURIComponent(search)}`;
    }
    
    // Filter functions for Approved Reports
    function updateFiltersApproved() {
        const type = document.getElementById('typeFilterApproved')?.value || 'all';
        const dateFrom = document.getElementById('dateFromApproved')?.value || '';
        const dateTo = document.getElementById('dateToApproved')?.value || '';
        const search = document.getElementById('searchInputApproved')?.value || '';
        const year = <?php echo $selected_year; ?>;
        const month = <?php echo $selected_month !== null ? $selected_month : 'null'; ?>;
        window.location.href = `?view=approved&year=${year}&month=${month}&type=${type}&date_from=${dateFrom}&date_to=${dateTo}&search=${encodeURIComponent(search)}`;
    }
    
    // Global search
    const globalSearch = document.getElementById('globalSearch');
    if (globalSearch) {
        globalSearch.addEventListener('keypress', (e) => { 
            if (e.key === 'Enter') {
                const year = <?php echo $selected_year; ?>;
                const month = <?php echo $selected_month !== null ? $selected_month : 'null'; ?>;
                window.location.href = `?view=dashboard&year=${year}&month=${month}&search=${encodeURIComponent(globalSearch.value)}`; 
            }
        });
    }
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
                this.countBadge.style.display = count > 0 ? 'flex' : 'none';
                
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