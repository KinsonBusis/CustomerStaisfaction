<?php


session_start();
require_once __DIR__ . '/includes/init.php';

if (!isset($_SESSION['user_id']) || $_SESSION['account_type'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$pdo = getDBConnection();
$user_name = $_SESSION['full_name'] ?? 'Admin';
$admin_name = $user_name;

define('MIN_YEAR', 2025);
define('MAX_YEAR', 2030);

$selected_year = isset($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) && is_numeric($_GET['month']) ? (int)$_GET['month'] : 0;

if ($selected_year < MIN_YEAR) $selected_year = MIN_YEAR;
if ($selected_year > MAX_YEAR) $selected_year = MAX_YEAR;
if ($selected_month < 0) $selected_month = 0;
if ($selected_month > 12) $selected_month = 12;

$month_name = $selected_month > 0 ? date('F', mktime(0, 0, 0, $selected_month, 1)) : 'All Months';

$type_filter = $_GET['type'] ?? '';
$status_filter = $_GET['status'] ?? '';
$office_filter = $_GET['office'] ?? '';
$search = $_GET['search'] ?? '';

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

$where_clauses = [];
$params = [];

if ($selected_year) {
    $where_clauses[] = "EXTRACT(YEAR FROM f.created_at) = ?";
    $params[] = $selected_year;
}
if ($selected_month > 0) {
    $where_clauses[] = "EXTRACT(MONTH FROM f.created_at) = ?";
    $params[] = $selected_month;
}
if ($type_filter) {
    $where_clauses[] = "f.feedback_type = ?";
    $params[] = $type_filter;
}
if ($status_filter) {
    $where_clauses[] = "f.status = ?";
    $params[] = $status_filter;
}
if ($office_filter) {
    $where_clauses[] = "(o.office_name ILIKE ? OR f.unit_office ILIKE ? OR f.place_of_incident ILIKE ?)";
    $params[] = "%$office_filter%";
    $params[] = "%$office_filter%";
    $params[] = "%$office_filter%";
}
if ($search) {
    $where_clauses[] = "(u.full_name ILIKE ? OR u.username ILIKE ? OR f.services_availed ILIKE ? OR 
                         cd.narrative_report ILIKE ? OR f.complaint_person ILIKE ? OR 
                         f.unit_office ILIKE ? OR f.place_of_incident ILIKE ? OR o.office_name ILIKE ? OR
                         sd.commendations ILIKE ? OR sd.suggestions ILIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, 
                                    $search_param, $search_param, $search_param, $search_param,
                                    $search_param, $search_param]);
}

$where_sql = empty($where_clauses) ? '' : 'WHERE ' . implode(' AND ', $where_clauses);

$count_sql = "SELECT COUNT(*) FROM feedback f 
              LEFT JOIN users u ON f.user_id = u.id 
              LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
              LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
              LEFT JOIN offices o ON f.office_id = o.id
              $where_sql";
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $per_page);

$sql = "SELECT 
        f.id, f.feedback_type, f.created_at, f.is_anonymous, f.status,
        u.username, u.full_name, u.email,
        f.unit_office, f.services_availed, f.date_of_visit,
        f.client_type, f.sex as satisfaction_sex, f.region_of_residence, f.served_by,
        sd.responsiveness, sd.reliability, sd.access_facilities,
        sd.communication, sd.costs, sd.integrity, sd.assurance, sd.outcome,
        sd.cc1, sd.cc2, sd.cc3, sd.commendations, sd.suggestions,
        f.complaint_person, f.age, f.address, f.civil_status, f.contact_details,
        f.complainant_name, f.place_of_incident, f.date_of_incident, f.time_of_incident,
        cd.act_complained, cd.narrative_report as complaint_narrative,
        cd.expected_outcome, cd.proof_evidence,
        COALESCE(o.office_name, f.unit_office, f.place_of_incident, 'N/A') as display_office,
        o.office_name as resolved_office_name, o.id as resolved_office_id
        FROM feedback f
        LEFT JOIN users u ON f.user_id = u.id
        LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
        LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
        LEFT JOIN offices o ON f.office_id = o.id
        $where_sql
        ORDER BY f.created_at DESC
        LIMIT ? OFFSET ?";

$params[] = $per_page;
$params[] = $offset;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$feedback_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stats_sql = "SELECT 
    COUNT(*) as total,
    COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as satisfaction,
    COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as complaint,
    COUNT(CASE WHEN is_anonymous = true THEN 1 END) as anonymous
    FROM feedback f WHERE 1=1";

$stats_params = [];
if ($selected_year) {
    $stats_sql .= " AND EXTRACT(YEAR FROM f.created_at) = ?";
    $stats_params[] = $selected_year;
}
if ($selected_month > 0) {
    $stats_sql .= " AND EXTRACT(MONTH FROM f.created_at) = ?";
    $stats_params[] = $selected_month;
}

$stats_stmt = $pdo->prepare($stats_sql);
$stats_stmt->execute($stats_params);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

$total_feedback = $stats['total'] ?? 0;
$satisfaction_percent = $total_feedback > 0 ? round(($stats['satisfaction'] / $total_feedback) * 100, 1) : 0;
$complaint_percent = $total_feedback > 0 ? round(($stats['complaint'] / $total_feedback) * 100, 1) : 0;

$offices_list = [];
try {
    $offices_stmt = $pdo->query("SELECT id, office_name FROM offices WHERE is_active = true ORDER BY office_name");
    $offices_list = $offices_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching offices: " . $e->getMessage());
}

$years_with_data = [];
try {
    $check = $pdo->query("SELECT to_regclass('public.feedback')");
    if ($check && $check->fetchColumn()) {
        $stmt = $pdo->query("SELECT DISTINCT EXTRACT(YEAR FROM created_at) as year FROM feedback ORDER BY year DESC");
        $years_with_data = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (Exception $e) {
    error_log("Error getting available years: " . $e->getMessage());
}

$all_years = range(MAX_YEAR, MIN_YEAR);

$pending_count = 0;
if (function_exists('getPendingReportsCount')) {
    $pending_count = getPendingReportsCount($_SESSION['user_id']);
} else {
    try {
        $check = $pdo->query("SELECT to_regclass('public.submitted_reports')");
        if ($check && $check->fetchColumn()) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM submitted_reports WHERE submitted_by = ? AND status = 'pending'");
            $stmt->execute([$_SESSION['user_id']]);
            $pending_count = (int)$stmt->fetchColumn();
        }
    } catch (Exception $e) {
        $pending_count = 0;
    }
}

// Get unread notifications count for bell
$unread_notifications = 0;
try {
    $notif_check = $pdo->query("SELECT to_regclass('public.notifications')");
    if ($notif_check && $notif_check->fetchColumn()) {
        $notif_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = false");
        $notif_stmt->execute([$_SESSION['user_id']]);
        $unread_notifications = (int)$notif_stmt->fetchColumn();
    }
} catch (Exception $e) {
    $unread_notifications = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Feedback Management | Admin Panel | BISU Candijay</title>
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
        
        /* Sidebar */
        .sidebar { position: fixed; left: 0; top: 0; width: 280px; height: 100vh; background: var(--primary-card); z-index: 1000; padding: 2rem 0 1.5rem 0; display: flex; flex-direction: column; transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.4, 1.1); overflow-y: auto; box-shadow: var(--shadow-md); border-right: 1px solid var(--border-light); }
        .sidebar-logo { padding: 0 1.8rem 1.8rem 1.8rem; border-bottom: 1px solid var(--border-light); margin-bottom: 1.8rem; }
        .sidebar-logo h2 { font-size: 1.4rem; font-weight: 800; color: var(--primary-deep); display: flex; align-items: center; gap: 8px; }
        .sidebar-logo h2 i { color: var(--accent-teal); }
        .sidebar-logo p { font-size: 0.7rem; color: var(--text-muted); margin-top: 6px; }
        .nav-menu { flex: 1; display: flex; flex-direction: column; gap: 0.4rem; padding: 0 1.2rem; }
        .nav-item { list-style: none; }
        .nav-link { display: flex; align-items: center; gap: 0.9rem; padding: 0.7rem 1rem; border-radius: 14px; color: var(--text-secondary); text-decoration: none; font-weight: 500; font-size: 0.9rem; transition: var(--transition); }
        .nav-link i { width: 24px; font-size: 1.1rem; text-align: center; }
        .nav-link:hover { background: #F1F5F9; color: var(--accent-teal); }
        .nav-link.active { background: var(--accent-teal-light); color: var(--accent-teal); font-weight: 600; border-left: 3px solid var(--accent-teal); }
        .pending-badge-side { background: var(--accent-red); color: white; padding: 2px 8px; border-radius: 30px; font-size: 0.65rem; font-weight: 700; margin-left: auto; }
        .sidebar-footer { padding: 1.5rem; border-top: 1px solid var(--border-light); margin-top: auto; font-size: 0.7rem; color: var(--text-muted); text-align: center; }
        
        /* Main content */
        .main-content { margin-left: 280px; min-height: 100vh; background: var(--bg-main); }
        
        .top-bar { position: sticky; top: 0; z-index: 990; background: rgba(255, 255, 255, 0.96); backdrop-filter: blur(8px); border-bottom: 1px solid var(--border-light); padding: 0.75rem 2rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
        .mobile-toggle { display: none; background: none; border: none; font-size: 1.4rem; color: var(--primary-deep); cursor: pointer; }
        .search-area { flex: 1; max-width: 360px; position: relative; }
        .search-area i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); }
        .search-area input { width: 100%; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 40px; padding: 0.6rem 1rem 0.6rem 2.4rem; font-size: 0.85rem; transition: var(--transition); }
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
        .notification-footer {
            padding: 0.8rem 1.2rem;
            text-align: center;
            border-top: 1px solid var(--border-light);
            background: #F8FAFE;
        }
        .notification-footer a {
            font-size: 0.75rem;
            color: var(--accent-teal);
            text-decoration: none;
            font-weight: 500;
        }
        .notification-footer a:hover {
            text-decoration: underline;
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
        
        /* Metrics Grid */
        .metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .metric-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; border: 1px solid var(--border-light); transition: var(--transition); box-shadow: var(--shadow-sm); }
        .metric-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: rgba(13, 148, 136, 0.2); }
        .metric-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
        .metric-header h3 { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; color: var(--text-muted); }
        .metric-icon { width: 42px; height: 42px; background: #EFF6FF; border-radius: 20px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; color: var(--accent-teal); }
        .metric-value { font-size: 2.2rem; font-weight: 800; margin-bottom: 0.2rem; letter-spacing: -0.5px; color: var(--primary-deep); }
        .metric-trend { font-size: 0.7rem; color: var(--text-secondary); display: flex; align-items: center; gap: 0.5rem; }
        
        /* Filter Section */
        .filter-section { background: var(--primary-card); border-radius: 28px; padding: 1.5rem; margin-bottom: 2rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .filter-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; flex-wrap: wrap; gap: 1rem; }
        .filter-header h3 { font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 0.6rem; color: var(--primary-deep); }
        .filter-badge { background: var(--accent-teal-light); color: var(--accent-teal); padding: 0.3rem 0.8rem; border-radius: 30px; font-size: 0.75rem; font-weight: 600; }
        .filter-form { display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end; }
        .filter-group { flex: 1; min-width: 150px; }
        .filter-group label { display: block; font-size: 0.7rem; font-weight: 600; color: var(--text-muted); margin-bottom: 0.3rem; text-transform: uppercase; letter-spacing: 0.3px; }
        .filter-group label i { color: var(--accent-teal); margin-right: 0.3rem; }
        .filter-group select, .filter-group input { width: 100%; padding: 0.65rem 1rem; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 14px; font-size: 0.85rem; color: var(--text-primary); transition: var(--transition); font-family: inherit; }
        .filter-group select:focus, .filter-group input:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.1); }
        .filter-actions { display: flex; gap: 0.8rem; }
        .btn { padding: 0.65rem 1.5rem; border-radius: 40px; font-size: 0.85rem; font-weight: 600; cursor: pointer; transition: var(--transition); display: inline-flex; align-items: center; gap: 0.6rem; text-decoration: none; border: none; font-family: inherit; }
        .btn-primary { background: var(--accent-teal); color: white; box-shadow: 0 2px 6px rgba(13, 148, 136, 0.2); }
        .btn-primary:hover { background: #0B7A6F; transform: translateY(-1px); }
        .btn-outline { background: transparent; border: 1px solid var(--accent-teal); color: var(--accent-teal); }
        .btn-outline:hover { background: var(--accent-teal-light); transform: translateY(-1px); }
        
        /* Results Info */
        .results-info { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; flex-wrap: wrap; gap: 1rem; }
        .results-count { font-size: 0.8rem; color: var(--text-muted); display: flex; align-items: center; gap: 0.5rem; background: #F1F5F9; padding: 0.4rem 1rem; border-radius: 40px; }
        .results-count i { color: var(--accent-teal); }
        
        /* Table Styles */
        .table-container { background: var(--primary-card); border-radius: 28px; overflow: auto; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); margin-bottom: 1.5rem; }
        .feedback-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; min-width: 800px; }
        .feedback-table th { background: #F8FAFE; padding: 1rem 1rem; text-align: left; font-weight: 700; color: var(--primary-deep); border-bottom: 1px solid var(--border-light); }
        .feedback-table td { padding: 1rem; border-bottom: 1px solid var(--border-light); vertical-align: middle; color: var(--text-secondary); }
        .feedback-table tr:hover td { background: #F9FBFE; color: var(--text-primary); }
        
        /* Badges */
        .badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.25rem 0.75rem; border-radius: 40px; font-size: 0.7rem; font-weight: 600; }
        .badge-success { background: #E6F7EC; color: var(--success-emerald); }
        .badge-danger { background: #FEF2F2; color: var(--accent-red); }
        .badge-warning { background: #FEFCE8; color: var(--accent-gold); }
        .badge-info { background: #EFF6FF; color: var(--accent-blue); }
        .badge-anonymous { background: #F1F5F9; color: var(--accent-purple); }
        
        /* User Info Cell */
        .user-info-cell { display: flex; align-items: center; gap: 0.8rem; }
        .user-avatar-small { width: 36px; height: 36px; background: linear-gradient(135deg, var(--accent-teal), #2C7A7B); border-radius: 12px; display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; font-size: 0.9rem; flex-shrink: 0; }
        .user-details { line-height: 1.4; }
        .user-name { font-weight: 600; color: var(--text-primary); font-size: 0.85rem; }
        .anonymous-indicator { color: var(--accent-purple); }
        
        /* Action Buttons */
        .action-buttons { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .btn-icon { padding: 0.4rem 0.9rem; font-size: 0.7rem; border-radius: 12px; background: #F1F5F9; color: var(--accent-teal); text-decoration: none; display: inline-flex; align-items: center; gap: 0.4rem; transition: var(--transition); font-weight: 500; }
        .btn-icon:hover { background: var(--accent-teal); color: white; transform: translateY(-2px); }
        
        /* Pagination */
        .pagination { display: flex; justify-content: center; gap: 0.5rem; margin-top: 1rem; flex-wrap: wrap; }
        .pagination a, .pagination span { padding: 0.5rem 1rem; background: var(--primary-card); border: 1px solid var(--border-light); border-radius: 12px; text-decoration: none; color: var(--text-secondary); transition: var(--transition); font-size: 0.85rem; }
        .pagination a:hover { background: var(--accent-teal); color: white; border-color: var(--accent-teal); }
        .pagination .active { background: var(--accent-teal); color: white; border-color: var(--accent-teal); }
        .pagination .disabled { opacity: 0.5; cursor: not-allowed; pointer-events: none; }
        
        /* Empty State */
        .no-results { text-align: center; padding: 3rem 2rem; color: var(--text-muted); }
        .no-results i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; color: var(--accent-teal); }
        
        /* Footer */
        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 2rem; margin-top: 2rem; border-top: 1px solid var(--border-light); }
        .footer-content { max-width: 1600px; margin: 0 auto; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 2rem; }
        .footer-content a { color: var(--text-secondary); text-decoration: none; transition: var(--transition); }
        .footer-content a:hover { color: var(--accent-teal); }
        
        /* Responsive */
        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .mobile-toggle { display: block; }
            .container { padding: 1rem; }
            .metrics-grid { grid-template-columns: 1fr; }
            .filter-form { flex-direction: column; align-items: stretch; }
            .filter-actions { width: 100%; }
            .filter-actions .btn { flex: 1; justify-content: center; }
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
        <div class="search-area">
            <i class="fas fa-search"></i>
            <input type="text" id="globalSearch" placeholder="Search feedback, users..." value="<?php echo htmlspecialchars($search); ?>">
        </div>
        <div class="top-actions">
            <!-- Notification Bell -->
            <div class="notification-icon" id="notificationBell">
                <i class="fas fa-bell"></i>
                <span class="notification-badge" id="notificationCount" style="display: <?php echo $unread_notifications > 0 ? 'inline-block' : 'none'; ?>;"><?php echo $unread_notifications > 99 ? '99+' : $unread_notifications; ?></span>
            </div>
            
            <!-- Notification Dropdown Panel -->
            <div class="notification-panel" id="notificationPanel">
                <div class="notification-header">
                    <h4><i class="fas fa-bell"></i> Notifications</h4>
                    <button id="markAllReadBtn" class="mark-all-read">Mark all as read</button>
                </div>
                <div class="notification-list" id="notificationList">
                    <div class="notification-loading"><i class="fas fa-spinner fa-spin"></i> Loading notifications...</div>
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
                    <input type="hidden" name="type" value="<?php echo htmlspecialchars($type_filter); ?>">
                    <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">
                    <input type="hidden" name="office" value="<?php echo htmlspecialchars($office_filter); ?>">
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-alt"></i> Year:</label>
                        <select name="year" onchange="this.form.submit()">
                            <?php foreach ($all_years as $year): ?>
                                <option value="<?php echo $year; ?>" <?php echo $selected_year == $year ? 'selected' : ''; ?>>
                                    <?php echo $year; ?> <?php echo $year == date('Y') ? '(Current)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-month"></i> Month:</label>
                        <select name="month" onchange="this.form.submit()">
                            <option value="0" <?php echo $selected_month == 0 ? 'selected' : ''; ?>>All Months</option>
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo $m; ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>>
                                    <?php echo date('F', mktime(0, 0, 0, $m, 1)); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <!-- Metrics Cards -->
        <div class="metrics-grid" data-aos="fade-up">
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-comments"></i> Total Feedback</h3><div class="metric-icon"><i class="fas fa-database"></i></div></div><div class="metric-value"><?php echo number_format($stats['total'] ?? 0); ?></div><div class="metric-trend">For <?php echo $month_name . ' ' . $selected_year; ?></div></div>
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-star"></i> Satisfaction</h3><div class="metric-icon"><i class="fas fa-smile"></i></div></div><div class="metric-value"><?php echo number_format($stats['satisfaction'] ?? 0); ?></div><div class="metric-trend"><?php echo $satisfaction_percent; ?>% of total</div></div>
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-exclamation-triangle"></i> Complaints</h3><div class="metric-icon"><i class="fas fa-frown"></i></div></div><div class="metric-value"><?php echo number_format($stats['complaint'] ?? 0); ?></div><div class="metric-trend"><?php echo $complaint_percent; ?>% of total</div></div>
            <div class="metric-card"><div class="metric-header"><h3><i class="fas fa-user-secret"></i> Anonymous</h3><div class="metric-icon"><i class="fas fa-mask"></i></div></div><div class="metric-value"><?php echo number_format($stats['anonymous'] ?? 0); ?></div><div class="metric-trend">Hidden identities</div></div>
        </div>

        <!-- Advanced Filter Section -->
        <div class="filter-section" data-aos="fade-up">
            <div class="filter-header">
                <h3><i class="fas fa-sliders-h"></i> Advanced Filters</h3>
                <span class="filter-badge"><i class="fas fa-filter"></i> <?php echo $total_records; ?> records found</span>
            </div>
            <form method="GET" class="filter-form" id="filterForm">
                <input type="hidden" name="year" value="<?php echo $selected_year; ?>">
                <input type="hidden" name="month" value="<?php echo $selected_month; ?>">
                <div class="filter-group"><label><i class="fas fa-tag"></i> Type</label><select name="type"><option value="">All Types</option><option value="satisfaction" <?php echo $type_filter === 'satisfaction' ? 'selected' : ''; ?>>Satisfaction</option><option value="complaint" <?php echo $type_filter === 'complaint' ? 'selected' : ''; ?>>Complaint</option></select></div>
                <div class="filter-group"><label><i class="fas fa-flag"></i> Status</label><select name="status"><option value="">All Status</option><option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option><option value="reviewed" <?php echo $status_filter === 'reviewed' ? 'selected' : ''; ?>>Reviewed</option><option value="resolved" <?php echo $status_filter === 'resolved' ? 'selected' : ''; ?>>Resolved</option></select></div>
                <div class="filter-group"><label><i class="fas fa-building"></i> Office</label><select name="office"><option value="">All Offices</option><?php foreach ($offices_list as $office): ?><option value="<?php echo htmlspecialchars($office['office_name']); ?>" <?php echo $office_filter === $office['office_name'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($office['office_name']); ?></option><?php endforeach; ?></select></div>
                <div class="filter-group"><label><i class="fas fa-search"></i> Keyword</label><input type="text" name="search" placeholder="Name, service, complaint..." value="<?php echo htmlspecialchars($search); ?>"></div>
                <div class="filter-actions"><button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Apply Filters</button><a href="admin_feedback.php?year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>" class="btn btn-outline"><i class="fas fa-redo"></i> Clear</a></div>
            </form>
        </div>

        <!-- Results Info -->
        <div class="results-info" data-aos="fade-up">
            <div class="results-count"><i class="fas fa-database"></i> Showing <strong><?php echo count($feedback_list); ?></strong> of <strong><?php echo number_format($total_records); ?></strong> records</div>
        </div>

        <!-- Feedback Table -->
        <div class="table-container" data-aos="fade-up">
            <?php if (empty($feedback_list)): ?>
                <div class="no-results"><i class="fas fa-inbox"></i><h3>No feedback found</h3><p>Try adjusting your filters or check back later.</p><a href="admin_feedback.php?year=<?php echo $selected_year; ?>&month=<?php echo $selected_month; ?>" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-redo"></i> Clear Filters</a></div>
            <?php else: ?>
                <table class="feedback-table">
                    <thead>
                        <tr><th>ID</th><th>Type</th><th>Submitted By</th><th>Office/Unit</th><th>Status</th><th>Date</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($feedback_list as $fb): 
                            $is_anonymous = isset($fb['is_anonymous']) && ($fb['is_anonymous'] === true || $fb['is_anonymous'] == '1' || $fb['is_anonymous'] == 1);
                            $office_name = $fb['display_office'] ?? 'N/A';
                        ?>
                        <tr>
                            <td><strong>#<?php echo str_pad($fb['id'], 4, '0', STR_PAD_LEFT); ?></strong></td>
                            <td><?php if ($fb['feedback_type'] === 'satisfaction'): ?><span class="badge badge-success"><i class="fas fa-star"></i> Satisfaction</span><?php else: ?><span class="badge badge-danger"><i class="fas fa-exclamation-triangle"></i> Complaint</span><?php endif; ?></td>
                            <td><div class="user-info-cell"><div class="user-avatar-small"><?php if ($is_anonymous) { echo '<i class="fas fa-user-secret"></i>'; } else { echo strtoupper(substr($fb['full_name'] ?? $fb['username'] ?? 'U', 0, 1)); } ?></div><div class="user-details"><div class="user-name"><?php if ($is_anonymous) { echo '<span class="anonymous-indicator"><i class="fas fa-user-secret"></i> Anonymous</span>'; } else { echo htmlspecialchars($fb['full_name'] ?? $fb['username'] ?? 'Unknown'); } ?></div></div></div></td>
                            <td><?php echo htmlspecialchars($office_name); ?></td>
                            <td><span class="badge badge-<?php echo $fb['status'] == 'pending' ? 'warning' : ($fb['status'] == 'reviewed' ? 'info' : 'success'); ?>"><?php echo ucfirst($fb['status'] ?? 'pending'); ?></span></td>
                            <td><div><?php echo date('M d, Y', strtotime($fb['created_at'])); ?></div><small style="color: var(--text-muted);"><?php echo date('h:i A', strtotime($fb['created_at'])); ?></small></td>
                            <td><div class="action-buttons"><a href="view_feedback.php?id=<?php echo $fb['id']; ?>" class="btn-icon"><i class="fas fa-eye"></i> View</a></div></div></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination" data-aos="fade-up">
            <?php 
            $query_params = $_GET;
            unset($query_params['page']);
            $base_url = 'admin_feedback.php?' . http_build_query($query_params);
            $base_url = $base_url ? $base_url . '&' : 'admin_feedback.php?';
            
            if ($page > 1): ?><a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>"><i class="fas fa-chevron-left"></i> Prev</a><?php else: ?><span class="disabled"><i class="fas fa-chevron-left"></i> Prev</span><?php endif;
            
            $start = max(1, $page - 2); $end = min($total_pages, $page + 2);
            if ($start > 1): ?><a href="<?php echo $base_url; ?>page=1">1</a><?php if ($start > 2): ?><span>...</span><?php endif; endif;
            for ($i = $start; $i <= $end; $i++): if ($i == $page): ?><span class="active"><?php echo $i; ?></span><?php else: ?><a href="<?php echo $base_url; ?>page=<?php echo $i; ?>"><?php echo $i; ?></a><?php endif; endfor;
            if ($end < $total_pages): if ($end < $total_pages - 1): ?><span>...</span><?php endif; ?><a href="<?php echo $base_url; ?>page=<?php echo $total_pages; ?>"><?php echo $total_pages; ?></a><?php endif;
            if ($page < $total_pages): ?><a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>">Next <i class="fas fa-chevron-right"></i></a><?php else: ?><span class="disabled">Next <i class="fas fa-chevron-right"></i></span><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<footer>
    <div class="footer-content">
        <div><i class="fas fa-university fa-2x" style="color: var(--accent-teal);"></i><p style="margin-top: 8px;">BISU Candijay<br>Feedback Management System</p></div>
        <div><h4>Quick Links</h4><ul style="list-style:none; margin-top:8px;"><li><a href="admin_dashboard.php">Dashboard</a></li><li><a href="admin_feedback.php">Feedback</a></li><li><a href="admin_users.php">Users</a></li></ul></div>
        <div><p><i class="fas fa-envelope"></i> feedback@bisu.edu.ph</p><p><i class="fas fa-map-pin"></i> Candijay, Bohol</p></div>
    </div>
    <div style="text-align:center; margin-top:1.5rem; font-size:0.7rem;">© <?php echo date('Y'); ?> BISU Candijay — All rights reserved.</div>
</footer>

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
                document.getElementById('filterForm').submit();
            }
        });
    }
    
    // ============================================
    // NOTIFICATION SYSTEM - UPDATED WITH IMPROVED HANDLING
    // ============================================
    
    (function() {
        'use strict';
        
        let notificationSystem = null;
        let toastContainer = null;
        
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
                this.loadUnreadCount();
                this.createToastContainer();
                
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
            
            createToastContainer() {
                if (!document.querySelector('.toast-container')) {
                    toastContainer = document.createElement('div');
                    toastContainer.className = 'toast-container';
                    document.body.appendChild(toastContainer);
                } else {
                    toastContainer = document.querySelector('.toast-container');
                }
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
                    this.loadNotifications();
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
                        this.showError(data.error || 'Failed to load notifications');
                    }
                } catch (error) {
                    console.error('Error loading notifications:', error);
                    this.showError('Network error. Please try again.');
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
                                <i class="far fa-clock"></i> ${notif.time_ago || this.formatDate(notif.created_at)}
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
                        }
                        
                        this.closePanel();
                        
                        if (link && link !== '#') {
                            window.location.href = link;
                        }
                    });
                });
            }
            
            formatDate(dateString) {
                const date = new Date(dateString);
                return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
            }
            
            async loadUnreadCount() {
                try {
                    const response = await fetch('api/get_notifications.php?action=count');
                    const data = await response.json();
                    if (data.success) {
                        const oldCount = parseInt(this.countBadge?.textContent || '0');
                        const newCount = data.unread_count;
                        
                        this.updateCount(newCount);
                        
                        // Show toast for new notifications
                        if (newCount > oldCount && newCount > 0 && !this.isOpen) {
                            this.showToast(`${newCount - oldCount} new notification(s) received`, 'info');
                        }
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
                    
                    const item = this.listContainer?.querySelector(`.notification-item[data-id="${notificationId}"]`);
                    if (item) {
                        item.classList.remove('unread');
                        item.classList.add('read');
                    }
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
                        }
                    }
                }
            }
            
            async markAllAsRead() {
                try {
                    const response = await fetch('api/get_notifications.php?action=mark_all_read');
                    const data = await response.json();
                    
                    if (data.success) {
                        this.updateCount(0);
                        const unreadItems = this.listContainer?.querySelectorAll('.notification-item.unread');
                        if (unreadItems) {
                            unreadItems.forEach(item => item.classList.remove('unread'));
                        }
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
                    'info': 'fa-info-circle',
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
            
            showError(message) {
                if (this.listContainer) {
                    this.listContainer.innerHTML = `
                        <div class="notification-empty">
                            <i class="fas fa-exclamation-circle"></i>
                            <p>${this.escapeHtml(message)}</p>
                            <button onclick="location.reload()" style="margin-top: 10px; padding: 6px 12px; background: var(--accent-teal); color: white; border: none; border-radius: 20px; cursor: pointer;">Retry</button>
                        </div>
                    `;
                }
            }
            
            showToast(message, type = 'info') {
                if (!toastContainer) {
                    this.createToastContainer();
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
                }, 4000);
            }
        }
        
        // Initialize notification system
        document.addEventListener('DOMContentLoaded', () => {
            notificationSystem = new NotificationManager();
        });
    })();
</script>
</body>
</html>