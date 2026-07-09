<?php
// admin_reports.php - COMPLETE WITH DYNAMIC SIGNATURES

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

// Get dynamic signature names from database
$signature_users = getAllSignatureUsers();
$admin_user = $signature_users['admin'];
$qa_director = $signature_users['qa_director'];
$campus_director = $signature_users['campus_director'];
$current_date = date('F d, Y');

// Get unread notifications count for bell
$unread_notifications = 0;
$initial_notifications = [];
try {
    $notif_check = $pdo->query("SELECT to_regclass('public.notifications')");
    if ($notif_check && $notif_check->fetchColumn()) {
        $notif_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = false");
        $notif_stmt->execute([$_SESSION['user_id']]);
        $unread_notifications = (int)$notif_stmt->fetchColumn();
        
        $notif_list_stmt = $pdo->prepare("SELECT id, title, message, type, link, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY is_read ASC, created_at DESC LIMIT 10");
        $notif_list_stmt->execute([$_SESSION['user_id']]);
        $initial_notifications = $notif_list_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($initial_notifications as &$notif) {
            $timestamp = strtotime($notif['created_at']);
            $diff = time() - $timestamp;
            if ($diff < 60) $notif['time_ago'] = $diff . ' seconds ago';
            elseif ($diff < 3600) $notif['time_ago'] = floor($diff / 60) . ' minutes ago';
            elseif ($diff < 86400) $notif['time_ago'] = floor($diff / 3600) . ' hours ago';
            elseif ($diff < 2592000) $notif['time_ago'] = floor($diff / 86400) . ' days ago';
            else $notif['time_ago'] = date('M d', $timestamp);
            
            if (!empty($notif['link']) && strpos($notif['link'], 'admin_feedback.php') !== false) {
                $notif['link'] = str_replace('admin_feedback.php', 'view_feedback.php', $notif['link']);
            }
        }
    }
} catch (Exception $e) {
    error_log("Error loading notifications: " . $e->getMessage());
    $unread_notifications = 0;
}

// Get selected year and month from query parameters
$selected_year = isset($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) && is_numeric($_GET['month']) ? (int)$_GET['month'] : date('m');
$filter_office = isset($_GET['filter_office']) ? urldecode($_GET['filter_office']) : '';
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'csf_summary';

define('MIN_YEAR', 2025);
define('MAX_YEAR', 2030);

if ($selected_year < MIN_YEAR) $selected_year = MIN_YEAR;
if ($selected_year > MAX_YEAR) $selected_year = MAX_YEAR;
if ($selected_month < 1) $selected_month = 1;
if ($selected_month > 12) $selected_month = 12;

$month_name = date('F', mktime(0, 0, 0, $selected_month, 1));
$start_date = "$selected_year-$selected_month-01";
$end_date = date('Y-m-t', strtotime($start_date));

function getSatisfactionDesc($mean) {
    if ($mean >= 4.50) return 'Very Satisfactory';
    if ($mean >= 3.50) return 'Satisfactory';
    if ($mean >= 2.50) return 'Moderately Satisfactory';
    if ($mean >= 1.50) return 'Slightly Satisfactory';
    return 'Not Satisfactory';
}

function getAllOfficesListSimple() {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->query("SELECT id, office_name FROM offices WHERE is_active = true ORDER BY display_order ASC, office_name ASC");
        $offices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_column($offices, 'office_name');
    } catch (Exception $e) {
        return ['Registrar Office', 'Accounting Office', 'HR Office', 'Library Services', 'IT Support', 'Maintenance Office'];
    }
}

// Get data for reports
$office_performance_sql = "SELECT 
    COALESCE(o.office_name, f.unit_office, 'Unknown') as office_name,
    COUNT(DISTINCT f.id) as total_count,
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
LEFT JOIN offices o ON f.office_id = o.id
WHERE f.feedback_type = 'satisfaction'
AND DATE(f.created_at) BETWEEN :start_date AND :end_date
GROUP BY COALESCE(o.office_name, f.unit_office, 'Unknown')
HAVING COUNT(DISTINCT f.id) > 0
ORDER BY total_count DESC";

$stmt = $pdo->prepare($office_performance_sql);
$stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
$office_performance_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

$office_summaries = [];
$offices_with_data = [];
foreach ($office_performance_data as $op) {
    $mean = ($op['responsiveness'] + $op['reliability'] + $op['access_facilities'] + 
            $op['communication'] + $op['costs'] + $op['integrity'] + 
            $op['assurance'] + $op['outcome']) / 8;
    
    $office_summaries[$op['office_name']] = [
        'customers' => (int)$op['total_count'],
        'responsiveness' => round((float)$op['responsiveness'], 2),
        'reliability' => round((float)$op['reliability'], 2),
        'access_facilities' => round((float)$op['access_facilities'], 2),
        'communication' => round((float)$op['communication'], 2),
        'costs' => round((float)$op['costs'], 2),
        'integrity' => round((float)$op['integrity'], 2),
        'assurance' => round((float)$op['assurance'], 2),
        'outcome' => round((float)$op['outcome'], 2),
        'mean' => round($mean, 2),
        'description' => getSatisfactionDesc($mean)
    ];
    $offices_with_data[] = $op['office_name'];
}

// Citizen Charter Data
$cc_sql = "SELECT 
    COALESCE(o.office_name, f.unit_office, 'Unknown') as office_name,
    COUNT(*) as total,
    SUM(CASE WHEN f.sex = 'Male' THEN 1 ELSE 0 END) as male,
    SUM(CASE WHEN f.sex = 'Female' THEN 1 ELSE 0 END) as female,
    SUM(CASE WHEN f.client_type IN ('Citizen', 'Student', 'Student/Citizen') THEN 1 ELSE 0 END) as citizen,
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
LEFT JOIN offices o ON f.office_id = o.id
WHERE f.feedback_type = 'satisfaction'
AND DATE(f.created_at) BETWEEN :start_date AND :end_date
GROUP BY COALESCE(o.office_name, f.unit_office, 'Unknown')";

$stmt = $pdo->prepare($cc_sql);
$stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
$citizen_charter_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Commendations - Only show 1 best positive comment per office
$commendations_sql = "SELECT 
    COALESCE(o.office_name, f.unit_office, 'Unknown') as office,
    sd.commendations, 
    sd.suggestions, 
    f.date_of_visit,
    LENGTH(sd.commendations) as commendation_length
FROM feedback f
JOIN satisfaction_details sd ON f.id = sd.feedback_id
LEFT JOIN offices o ON f.office_id = o.id
WHERE f.feedback_type = 'satisfaction'
AND (sd.commendations IS NOT NULL AND sd.commendations != '')
AND DATE(f.created_at) BETWEEN :start_date AND :end_date
ORDER BY COALESCE(o.office_name, f.unit_office, 'Unknown'), commendation_length DESC, f.date_of_visit DESC";

$stmt = $pdo->prepare($commendations_sql);
$stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
$all_commendations_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group commendations by office and limit to 1 per office
$filtered_commendations = [];
foreach ($all_commendations_data as $comm) {
    $office = $comm['office'];
    if (!isset($filtered_commendations[$office])) {
        $filtered_commendations[$office] = [];
    }
    if (count($filtered_commendations[$office]) < 1 && !empty(trim($comm['commendations']))) {
        $filtered_commendations[$office][] = $comm;
    }
}

// Flatten the grouped commendations for display
$commendations_data = [];
foreach ($filtered_commendations as $office => $commendations) {
    foreach ($commendations as $comm) {
        $commendations_data[] = $comm;
    }
}

usort($commendations_data, function($a, $b) {
    return strcmp($a['office'], $b['office']);
});

// Monthly Report Card function
function getMonthlyReportCardDataFixed($pdo, $office_name, $year, $month) {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    
    $stmt = $pdo->prepare("SELECT id FROM offices WHERE office_name ILIKE ? AND is_active = true LIMIT 1");
    $stmt->execute([$office_name]);
    $office_row = $stmt->fetch(PDO::FETCH_ASSOC);
    $office_id = $office_row ? $office_row['id'] : null;
    
    $result = ['office' => $office_name, 'office_id' => $office_id, 'csf_rating' => [], 'citizen_charter' => [], 'commendations' => []];
    
    $sql = "SELECT COUNT(*) as customer_count,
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
            AND (f.office_id = :office_id OR f.unit_office ILIKE :office_name OR f.served_by ILIKE :office_name)
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':office_id' => $office_id, ':office_name' => '%' . $office_name . '%', ':start_date' => $start_date, ':end_date' => $end_date]);
    $ratings = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($ratings && $ratings['customer_count'] > 0) {
        $mean = ($ratings['responsiveness'] + $ratings['reliability'] + $ratings['access_facilities'] + 
                $ratings['communication'] + $ratings['costs'] + $ratings['integrity'] + 
                $ratings['assurance'] + $ratings['outcome']) / 8;
        $result['csf_rating'] = [
            'customers' => (int)$ratings['customer_count'],
            'responsiveness' => round((float)$ratings['responsiveness'], 2),
            'reliability' => round((float)$ratings['reliability'], 2),
            'access_facilities' => round((float)$ratings['access_facilities'], 2),
            'communication' => round((float)$ratings['communication'], 2),
            'costs' => round((float)$ratings['costs'], 2),
            'integrity' => round((float)$ratings['integrity'], 2),
            'assurance' => round((float)$ratings['assurance'], 2),
            'outcome' => round((float)$ratings['outcome'], 2),
            'mean' => round($mean, 2),
            'description' => getSatisfactionDesc($mean)
        ];
    }
    
    $cc_sql = "SELECT COUNT(*) as total,
            SUM(CASE WHEN f.sex = 'Male' THEN 1 ELSE 0 END) as male,
            SUM(CASE WHEN f.sex = 'Female' THEN 1 ELSE 0 END) as female,
            SUM(CASE WHEN f.client_type IN ('Citizen', 'Student', 'Student/Citizen') THEN 1 ELSE 0 END) as citizen,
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
            AND (f.office_id = :office_id OR f.unit_office ILIKE :office_name)
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
    
    $stmt = $pdo->prepare($cc_sql);
    $stmt->execute([':office_id' => $office_id, ':office_name' => '%' . $office_name . '%', ':start_date' => $start_date, ':end_date' => $end_date]);
    $result['citizen_charter'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    
    $comm_sql = "SELECT sd.commendations, sd.suggestions, f.date_of_visit
            FROM feedback f
            JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.feedback_type = 'satisfaction'
            AND (f.office_id = :office_id OR f.unit_office ILIKE :office_name)
            AND (sd.commendations IS NOT NULL AND sd.commendations != '')
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
            ORDER BY LENGTH(sd.commendations) DESC, f.date_of_visit DESC
            LIMIT 1";
    
    $stmt = $pdo->prepare($comm_sql);
    $stmt->execute([':office_id' => $office_id, ':office_name' => '%' . $office_name . '%', ':start_date' => $start_date, ':end_date' => $end_date]);
    $result['commendations'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($result['commendations'])) $result['commendations'] = [['commendations' => '', 'suggestions' => '']];
    
    return $result;
}

$all_years = range(MAX_YEAR, MIN_YEAR);
$isFutureYear = $selected_year > date('Y');
$all_offices_list = getAllOfficesListSimple();

$monthly_card_data = null;
if ($report_type === 'monthly_card' && !empty($filter_office) && $filter_office !== 'all') {
    $monthly_card_data = getMonthlyReportCardDataFixed($pdo, $filter_office, $selected_year, $selected_month);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo $report_type === 'csf_summary' ? 'CSF Summary Report' : 'Monthly Report Card'; ?> | Admin Reports</title>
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
        .nav-menu { flex: 1; display: flex; flex-direction: column; gap: 0.4rem; padding: 0 1.2rem; }
        .nav-item { list-style: none; }
        .nav-link { display: flex; align-items: center; gap: 0.9rem; padding: 0.7rem 1rem; border-radius: 14px; color: var(--text-secondary); text-decoration: none; font-weight: 500; font-size: 0.9rem; transition: var(--transition); }
        .nav-link i { width: 24px; font-size: 1.1rem; text-align: center; }
        .nav-link:hover { background: #F1F5F9; color: var(--accent-teal); }
        .nav-link.active { background: var(--accent-teal-light); color: var(--accent-teal); font-weight: 600; border-left: 3px solid var(--accent-teal); }
        .pending-badge-side { background: var(--accent-red); color: white; padding: 2px 8px; border-radius: 30px; font-size: 0.65rem; font-weight: 700; margin-left: auto; }
        .sidebar-footer { padding: 1.5rem; border-top: 1px solid var(--border-light); margin-top: auto; font-size: 0.7rem; color: var(--text-muted); text-align: center; }
        
        .main-content { margin-left: 280px; min-height: 100vh; background: var(--bg-main); }
        
        .top-bar { position: sticky; top: 0; z-index: 990; background: rgba(255, 255, 255, 0.96); backdrop-filter: blur(8px); border-bottom: 1px solid var(--border-light); padding: 0.75rem 2rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
        .mobile-toggle { display: none; background: none; border: none; font-size: 1.4rem; color: var(--primary-deep); cursor: pointer; }
        .search-area { flex: 1; max-width: 360px; position: relative; }
        .search-area i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); }
        .search-area input { width: 100%; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 40px; padding: 0.6rem 1rem 0.6rem 2.4rem; font-size: 0.85rem; transition: var(--transition); }
        .search-area input:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.1); }
        .top-actions { display: flex; align-items: center; gap: 1.2rem; }
        
        .notification-icon { position: relative; cursor: pointer; transition: var(--transition); }
        .notification-icon i { font-size: 1.3rem; color: var(--text-secondary); }
        .notification-icon:hover i { color: var(--accent-teal); }
        .notification-badge { position: absolute; top: -8px; right: -10px; background: var(--accent-red); color: white; font-size: 0.6rem; font-weight: 700; padding: 2px 6px; border-radius: 30px; min-width: 18px; text-align: center; }
        .notification-badge.pulse { animation: pulse-ring 1.5s infinite; }
        @keyframes pulse-ring { 0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.5); } 70% { box-shadow: 0 0 0 8px rgba(239, 68, 68, 0); } 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); } }
        .notification-panel { position: absolute; top: 55px; right: 0; width: 380px; max-height: 480px; background: var(--primary-card); border-radius: 20px; box-shadow: var(--shadow-hover); border: 1px solid var(--border-light); z-index: 1000; display: none; overflow: hidden; animation: slideDown 0.2s ease; }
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
        .notification-footer { padding: 0.8rem 1.2rem; text-align: center; border-top: 1px solid var(--border-light); background: #F8FAFE; }
        .notification-footer a { font-size: 0.75rem; color: var(--accent-teal); text-decoration: none; font-weight: 500; }
        .notification-footer a:hover { text-decoration: underline; }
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
        
        .period-selector { background: var(--primary-card); border-radius: 28px; padding: 1rem 1.5rem; margin-bottom: 2rem; border: 1px solid var(--border-light); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; box-shadow: var(--shadow-sm); }
        .selector-group { display: flex; align-items: center; gap: 12px; background: #F8FAFE; padding: 0.5rem 1.2rem; border-radius: 50px; }
        .selector-group label { font-weight: 600; font-size: 0.8rem; color: var(--text-secondary); }
        .selector-group select { padding: 0.5rem 1rem; border-radius: 30px; border: 1px solid var(--border-light); background: white; font-family: 'Inter', sans-serif; font-weight: 500; cursor: pointer; outline: none; }
        .report-type-group { display: flex; align-items: center; gap: 8px; background: #F8FAFE; padding: 0.5rem 1.2rem; border-radius: 50px; }
        .report-type-group label { font-weight: 600; font-size: 0.8rem; color: var(--text-secondary); }
        .report-type-group select { padding: 0.5rem 1rem; border-radius: 30px; border: 1px solid var(--border-light); background: white; font-family: 'Inter', sans-serif; font-weight: 500; cursor: pointer; outline: none; }
        .period-actions { display: flex; gap: 0.6rem; flex-wrap: wrap; align-items: center; }
        .btn-primary-sm { background: var(--accent-teal); color: white; padding: 0.5rem 1.2rem; border-radius: 40px; font-size: 0.8rem; font-weight: 600; border: none; transition: var(--transition); cursor: pointer; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-primary-sm:hover { background: #0B7A6F; transform: translateY(-1px); }
        .btn-outline-sm { background: transparent; border: 1px solid var(--border-light); padding: 0.5rem 1.2rem; border-radius: 40px; font-size: 0.8rem; font-weight: 500; text-decoration: none; color: var(--text-secondary); transition: var(--transition); display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-outline-sm:hover { border-color: var(--accent-teal); color: var(--accent-teal); }
        .btn-success-sm { background: var(--success-emerald); color: white; padding: 0.5rem 1.2rem; border-radius: 40px; font-size: 0.8rem; font-weight: 600; border: none; transition: var(--transition); cursor: pointer; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-success-sm:hover { background: #0E9F6E; transform: translateY(-1px); }
        .current-badge { background: rgba(16, 185, 129, 0.15); color: var(--success-emerald); padding: 0.25rem 0.75rem; border-radius: 30px; font-size: 0.7rem; font-weight: 500; }
        .future-badge { background: rgba(139, 92, 246, 0.15); color: var(--accent-purple); padding: 0.25rem 0.75rem; border-radius: 30px; font-size: 0.7rem; font-weight: 500; }
        .filter-badge-tag { background: var(--accent-teal-light); color: var(--accent-teal); padding: 0.3rem 1rem; border-radius: 40px; font-size: 0.75rem; display: inline-block; }
        
        /* ============================================
           REPORT CARD HEADER STYLES - OFFICIAL LETTERHEAD
           ============================================ */
        .report-card { background: var(--primary-card); border-radius: 0px; border: none; overflow: hidden; margin-bottom: 2rem; box-shadow: var(--shadow-sm); transition: var(--transition); width: 100%; }
        .report-card:hover { box-shadow: var(--shadow-md); }
        .report-card-header {
            background: white;
            padding: 10px 0 10px 0;
            border-bottom: 2px solid #000;
            margin-bottom: 0.5rem;
        }

        .letterhead-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            width: 100%;
            padding: 0 10px;
        }

        .letterhead-left {
            flex: 0 0 80px;
            text-align: left;
        }
        .letterhead-left img {
            max-width: 80px;
            height: auto;
        }

        .letterhead-center {
            flex: 1;
            text-align: left;
            padding: 0 15px 0 20px;
        }
        .letterhead-republic {
            font-family: 'Times New Roman', serif;
            font-size: 0.75rem;
            font-weight: 400;
            color: #333;
        }
        .letterhead-university {
            font-family: 'Times New Roman', serif;
            font-size: 1.2rem;
            font-weight: 700;
            color: #000;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            line-height: 1.2;
            margin: 2px 0;
        }
        .letterhead-address {
            font-family: 'Times New Roman', serif;
            font-size: 0.8rem;
            font-weight: 400;
            color: #555;
            margin: 0;
        }
        .letterhead-office-line {
            font-family: 'Times New Roman', serif;
            font-size: 0.85rem;
            font-weight: 700;
            color: #000;
            margin-top: 4px;
            border-bottom: 1px solid #000;
            display: inline-block;
            min-width: 200px;
        }
        .letterhead-motto {
            font-family: 'Times New Roman', serif;
            font-style: italic;
            font-size: 0.7rem;
            color: #333;
            margin-top: 2px;
        }

        .letterhead-right {
            flex: 0 0 180px;
            text-align: right;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
        }
        .letterhead-right img {
            max-height: 55px;
            width: auto;
        }

        .report-title {
            margin-top: 10px;
            text-align: center;
            padding-top: 10px;
        }
        .report-title h2 {
            font-size: 1.1rem;
            font-weight: 700;
            color: #000;
            text-transform: uppercase;
        }
        .report-title p {
            font-size: 0.75rem;
            color: #333;
            margin-top: 0.2rem;
        }
        
        .report-card-section { padding: 1.2rem; border-bottom: 1px solid var(--border-light); }
        .report-card-section h3 { font-size: 0.85rem; font-weight: 700; color: var(--primary-deep); margin-bottom: 0.8rem; padding-bottom: 0.3rem; border-bottom: 2px solid var(--accent-teal); display: inline-block; }
        
        .data-table, .commendations-table { width: 100%; border-collapse: collapse; font-size: 0.7rem; }
        .data-table th, .commendations-table th { background: #F8FAFE; padding: 0.7rem 0.4rem; text-align: center; border: 1px solid var(--border-light); font-weight: 700; color: var(--primary-deep); }
        .data-table td, .commendations-table td { padding: 0.5rem 0.3rem; text-align: center; border: 1px solid var(--border-light); color: var(--text-secondary); }
        .commendations-table td:first-child { text-align: left; }
        .commendations-table td:nth-child(2), .commendations-table td:nth-child(3) { text-align: left; }
        .rating-high { background: rgba(16, 185, 129, 0.1); color: var(--success-emerald); font-weight: 600; padding: 0.15rem 0.4rem; border-radius: 4px; display: inline-block; }
        .footer-note { background: #F8FAFE; padding: 0.5rem; text-align: center; font-size: 0.6rem; color: var(--text-muted); border-top: 1px solid var(--border-light); }
        
        .empty-state { text-align: center; padding: 3rem 2rem; background: var(--primary-card); border-radius: 28px; border: 1px solid var(--border-light); }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; color: var(--accent-teal); }
        
        /* Signature Section Styles */
        .signature-section {
            margin-top: 20px;
            padding: 20px 20px 10px 20px;
            border-top: 1px solid #000;
            display: block;
        }
        
        .signature-container {
            display: flex;
            justify-content: space-between;
            padding: 0 20px;
            gap: 30px;
        }
        
        .signature-block {
            text-align: center;
            flex: 1;
        }
        
        .signature-line {
            margin-top: 40px;
            border-top: 1px solid #000;
            width: 100%;
        }
        
        .signature-name {
            font-family: 'Times New Roman', serif;
            font-size: 10pt;
            font-weight: 700;
            margin-top: 5px;
        }
        
        .signature-title {
            font-family: 'Times New Roman', serif;
            font-size: 8pt;
            margin-top: 2px;
        }
        
        .signature-date {
            font-family: 'Times New Roman', serif;
            font-size: 8pt;
            margin-top: 2px;
        }
        
        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 2rem; margin-top: 2rem; border-top: 1px solid var(--border-light); }
        .footer-content { max-width: 1600px; margin: 0 auto; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 2rem; }
        
        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) { 
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; } 
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; } 
            .top-bar { padding: 0.75rem 1rem; } 
            .container { padding: 1rem; }
            .period-selector { flex-direction: column; align-items: stretch; }
            .selector-group { justify-content: space-between; }
            .report-type-group { justify-content: space-between; }
            .period-actions { justify-content: center; }
            .notification-panel { position: fixed; top: 60px; right: 10px; left: 10px; width: auto; max-width: none; }
            .letterhead-container { flex-direction: column; align-items: center; }
            .letterhead-left, .letterhead-right { flex: 0 0 auto; margin: 5px 0; }
            .letterhead-center { width: 100%; }
            .letterhead-right { justify-content: center; }
            .signature-container { flex-direction: column; gap: 20px; }
        }
        
        /* PRINT STYLES */
        @media print {
            .sidebar, .top-bar, .period-selector, .btn, .notification-icon, .period-actions,
            .search-area, .user-profile, .mobile-toggle, .toast-container, .notification-panel,
            footer, .action-buttons, .btn-outline-sm, .btn-success-sm, .btn-primary-sm {
                display: none !important;
            }

            @page {
                size: A4 landscape;
                margin: 12mm 15mm 12mm 15mm;
            }

            body {
                background: white !important;
                margin: 0 !important;
                padding: 0 !important;
                print-color-adjust: exact !important;
                -webkit-print-color-adjust: exact !important;
            }

            .main-content {
                margin-left: 0 !important;
                background: white !important;
                width: 100% !important;
            }

            .container {
                padding: 0 !important;
                margin: 0 auto !important;
                max-width: 100% !important;
            }

            .report-card {
                box-shadow: none !important;
                margin: 0 auto !important;
                border: none !important;
                background: white !important;
                page-break-after: always !important;
            }
            
            .report-card:last-child {
                page-break-after: avoid !important;
            }

            .report-card-header {
                border-bottom: 2px solid #000 !important;
                padding: 4px 0 4px 0 !important;
                margin-bottom: 6px !important;
            }

            .letterhead-container {
                display: flex !important;
                justify-content: center !important;
                align-items: center !important;
                width: 100% !important;
                padding: 0 4px !important;
                gap: 16px !important;
            }

            .letterhead-left { flex: 0 0 55px !important; }
            .letterhead-left img { max-width: 55px !important; }

            .letterhead-republic { font-size: 7pt !important; }
            .letterhead-university { font-size: 11pt !important; }
            .letterhead-address { font-size: 7.5pt !important; }
            .letterhead-office-line { font-size: 7.5pt !important; }
            .letterhead-motto { font-size: 6.5pt !important; }

            .letterhead-right { flex: 0 0 110px !important; }
            .letterhead-right img { max-height: 32px !important; }

            .report-title h2 { font-size: 10.5pt !important; }
            .report-title p { font-size: 8pt !important; }

            .data-table, .commendations-table {
                font-size: 6.5pt !important;
            }

            .data-table th, .commendations-table th {
                background: white !important;
                border: 1px solid #000 !important;
                font-size: 6pt !important;
            }

            .data-table td, .commendations-table td {
                border: 1px solid #000 !important;
                font-size: 6.5pt !important;
            }

            .signature-section {
                display: block !important;
                margin-top: 10px !important;
                padding-top: 10px !important;
            }
            
            .signature-container {
                display: flex !important;
                justify-content: space-between !important;
                gap: 20px !important;
            }
            
            .signature-block {
                flex: 1 !important;
            }
            
            .signature-line {
                margin-top: 30px !important;
            }
            
            .signature-name {
                font-size: 9pt !important;
            }
            
            .signature-title {
                font-size: 7pt !important;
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
            <input type="text" id="globalSearch" placeholder="Search feedback, users...">
        </div>
        <div class="top-actions">
            <!-- Notification Bell -->
            <div class="notification-icon" id="notificationBell">
                <i class="fas fa-bell"></i>
                <span class="notification-badge" id="notificationCount" style="display: <?php echo $unread_notifications > 0 ? 'inline-block' : 'none'; ?>;"><?php echo $unread_notifications > 99 ? '99+' : $unread_notifications; ?></span>
            </div>
            
            <div class="notification-panel" id="notificationPanel">
                <div class="notification-header">
                    <h4><i class="fas fa-bell"></i> Notifications</h4>
                    <button id="markAllReadBtn" class="mark-all-read">Mark all as read</button>
                </div>
                <div class="notification-list" id="notificationList">
                    <?php if (empty($initial_notifications)): ?>
                        <div class="notification-empty">
                            <i class="fas fa-bell-slash"></i>
                            <p>No notifications yet</p>
                            <span style="font-size: 0.7rem;">We'll notify you when something arrives</span>
                        </div>
                    <?php else: ?>
                        <?php foreach ($initial_notifications as $notif): 
                            $type_class = $notif['type'] ?? 'info';
                            $type_icon = $notif['type'] === 'success' ? 'fa-check-circle' : ($notif['type'] === 'danger' ? 'fa-exclamation-circle' : ($notif['type'] === 'warning' ? 'fa-exclamation-triangle' : 'fa-info-circle'));
                        ?>
                            <div class="notification-item <?php echo $notif['is_read'] ? '' : 'unread'; ?>" data-id="<?php echo $notif['id']; ?>" data-link="<?php echo $notif['link'] ?? '#'; ?>">
                                <div class="notification-icon-type <?php echo $type_class; ?>">
                                    <i class="fas <?php echo $type_icon; ?>"></i>
                                </div>
                                <div class="notification-content">
                                    <div class="notification-title"><?php echo htmlspecialchars($notif['title']); ?></div>
                                    <div class="notification-message"><?php echo htmlspecialchars(substr($notif['message'], 0, 80)) . (strlen($notif['message']) > 80 ? '...' : ''); ?></div>
                                    <div class="notification-time">
                                        <i class="far fa-clock"></i> <?php echo $notif['time_ago'] ?? date('M d', strtotime($notif['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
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
            <div style="display: flex; flex-wrap: wrap; gap: 16px; align-items: center;">
                <form method="GET" style="display: flex; flex-wrap: wrap; gap: 16px; align-items: center;">
                    <input type="hidden" name="filter_office" value="<?php echo htmlspecialchars($filter_office); ?>">
                    <input type="hidden" name="report_type" value="<?php echo htmlspecialchars($report_type); ?>">
                    
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-alt"></i> Year:</label>
                        <select name="year" onchange="this.form.submit()">
                            <?php foreach ($all_years as $year): ?>
                                <option value="<?php echo $year; ?>" <?php echo $selected_year == $year ? 'selected' : ''; ?>>
                                    <?php echo $year; ?> <?php if ($year == date('Y')): ?>(Current)<?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="selector-group">
                        <label><i class="fas fa-calendar-month"></i> Month:</label>
                        <select name="month" onchange="this.form.submit()">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo str_pad($m, 2, '0', STR_PAD_LEFT); ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>>
                                    <?php echo date('F', mktime(0, 0, 0, $m, 1)); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="report-type-group">
                        <label><i class="fas fa-file-alt"></i> Report:</label>
                        <select name="report_type" onchange="this.form.submit()">
                            <option value="csf_summary" <?php echo $report_type == 'csf_summary' ? 'selected' : ''; ?>>CSF Summary Report</option>
                            <option value="monthly_card" <?php echo $report_type == 'monthly_card' ? 'selected' : ''; ?>>Monthly Report Card</option>
                        </select>
                    </div>
                    
                    <?php if ($report_type === 'csf_summary'): ?>
                    <div class="selector-group">
                        <label><i class="fas fa-building"></i> Office:</label>
                        <select name="filter_office" onchange="this.form.submit()">
                            <option value="" <?php echo empty($filter_office) ? 'selected' : ''; ?>>All Offices</option>
                            <?php foreach($offices_with_data as $office): ?>
                                <option value="<?php echo urlencode($office); ?>" <?php echo $filter_office == $office ? 'selected' : ''; ?>><?php echo htmlspecialchars($office); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                    <div class="selector-group">
                        <label><i class="fas fa-building"></i> Office:</label>
                        <select name="filter_office" onchange="this.form.submit()">
                            <option value="" <?php echo empty($filter_office) ? 'selected' : ''; ?> disabled>-- Select Office --</option>
                            <?php foreach($all_offices_list as $office): ?>
                                <option value="<?php echo urlencode($office); ?>" <?php echo $filter_office == $office ? 'selected' : ''; ?>><?php echo htmlspecialchars($office); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
            <div class="period-actions">
                <?php if ($selected_year == date('Y') && $selected_month == date('m')): ?>
                    <span class="current-badge"><i class="fas fa-star"></i> Current Period</span>
                <?php elseif ($isFutureYear): ?>
                    <span class="future-badge"><i class="fas fa-clock"></i> Future Year</span>
                <?php endif; ?>
                <a href="admin_reports.php" class="btn-outline-sm"><i class="fas fa-redo"></i> Reset</a>
                <button onclick="window.print()" class="btn-success-sm"><i class="fas fa-print"></i> Print</button>
            </div>
        </div>
        
        <!-- Filter Active Badge -->
        <?php if (!empty($filter_office) && $filter_office !== 'all'): ?>
        <div style="text-align: center; margin-bottom: 1.5rem;">
            <span class="filter-badge-tag"><i class="fas fa-filter"></i> 
                <?php if ($report_type === 'csf_summary'): ?>
                    Showing data for: <strong><?php echo htmlspecialchars($filter_office); ?></strong>
                <?php else: ?>
                    Monthly Report Card for: <strong><?php echo htmlspecialchars($filter_office); ?></strong>
                <?php endif; ?>
            </span>
        </div>
        <?php endif; ?>

        <!-- CSF SUMMARY REPORT VIEW -->
        <?php if ($report_type === 'csf_summary'): ?>
            
            <?php if (empty($office_performance_data)): ?>
                <div class="empty-state" data-aos="fade-up">
                    <i class="fas fa-chart-line fa-3x"></i>
                    <h4 style="margin-top: 1rem;">No Data Available</h4>
                    <p>No feedback data available for <?php echo $month_name . ' ' . $selected_year; ?></p>
                    <p style="font-size: 0.85rem; margin-top: 0.5rem;">Try selecting a different month or year.</p>
                </div>
            <?php else:
                /* Build shared letterhead HTML once */
                ob_start(); ?>
                    <div class="report-card-header">
                        <div class="letterhead-container">
                            <div class="letterhead-left">
                                <img src="images/bisu-logo.png" alt="BISU Seal" style="max-width:80px;height:auto;">
                            </div>
                            <div class="letterhead-center">
                                <div class="letterhead-republic">Republic of the Philippines</div>
                                <div class="letterhead-university">BOHOL ISLAND STATE UNIVERSITY</div>
                                <div class="letterhead-address">Candijay, 6312, Bohol, Philippines</div>
                                <div class="letterhead-office-line">Office of the Quality Assurance</div>
                                <div class="letterhead-motto">Balance | Integrity | Stewardship | Uprightness</div>
                            </div>
                            <div class="letterhead-right">
                                <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" style="max-height:50px;width:auto;">
                                <img src="images/tuv_logo.png" alt="TUV Rheinland" style="max-height:55px;width:auto;">
                            </div>
                        </div>
                        <div class="report-title">
                            <h2>MONTHLY CUSTOMER SATISFACTION SUMMARY FORM - (<?php echo $month_name . ' ' . $selected_year; ?>)</h2>
                        </div>
                    </div>
                <?php $shared_letterhead = ob_get_clean(); ?>

                <!-- PAGE 1 — Section A -->
                <div class="report-card print-page">
                    <?php echo $shared_letterhead; ?>
                    
                    <div class="report-card-section">
                        <h3>A. Citizen's Charter Summary Result</h3>
                        <div style="overflow-x: auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th rowspan="2">Offices</th>
                                        <th rowspan="2">Number of Customers (f)</th>
                                        <th colspan="2">Sex</th>
                                        <th colspan="3">Client Type</th>
                                        <th colspan="4">CC1</th>
                                        <th colspan="5">CC2</th>
                                        <th colspan="4">CC3</th>
                                    </tr>
                                    <tr>
                                        <th>M</th><th>F</th>
                                        <th>Citizen</th><th>Business</th><th>Government</th>
                                        <th>CC1-1</th><th>CC1-2</th><th>CC1-3</th><th>CC1-4</th>
                                        <th>CC2-1</th><th>CC2-2</th><th>CC2-3</th><th>CC2-4</th><th>CC2-5</th>
                                        <th>CC3-1</th><th>CC3-2</th><th>CC3-3</th><th>CC3-4</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $displayed_cc = $citizen_charter_data;
                                    if (!empty($filter_office) && $filter_office !== 'all') {
                                        $displayed_cc = array_filter($citizen_charter_data, function($cc) use ($filter_office) {
                                            return $cc['office_name'] === $filter_office;
                                        });
                                    }
                                    if (!empty($displayed_cc)): foreach($displayed_cc as $cc): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($cc['office_name']); ?></strong></td>
                                            <td><span class="rating-high"><?php echo $cc['total'] ?? 0; ?></span></td>
                                            <td><?php echo $cc['male'] ?? 0; ?></td>
                                            <td><?php echo $cc['female'] ?? 0; ?></td>
                                            <td><?php echo $cc['citizen'] ?? 0; ?></td>
                                            <td><?php echo $cc['business'] ?? 0; ?></td>
                                            <td><?php echo $cc['government'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc1_1'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc1_2'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc1_3'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc1_4'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc2_1'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc2_2'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc2_3'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc2_4'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc2_5'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc3_1'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc3_2'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc3_3'] ?? 0; ?></td>
                                            <td><?php echo $cc['cc3_4'] ?? 0; ?></td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                    <?php if (!empty($displayed_cc)):
                                        $t=0; $m=0; $f=0; $ci=0; $bi=0; $go=0;
                                        $c11=0;$c12=0;$c13=0;$c14=0;
                                        $c21=0;$c22=0;$c23=0;$c24=0;$c25=0;
                                        $c31=0;$c32=0;$c33=0;$c34=0;
                                        foreach($displayed_cc as $cc){
                                            $t+=$cc['total']??0; $m+=$cc['male']??0; $f+=$cc['female']??0;
                                            $ci+=$cc['citizen']??0; $bi+=$cc['business']??0; $go+=$cc['government']??0;
                                            $c11+=$cc['cc1_1']??0;$c12+=$cc['cc1_2']??0;$c13+=$cc['cc1_3']??0;$c14+=$cc['cc1_4']??0;
                                            $c21+=$cc['cc2_1']??0;$c22+=$cc['cc2_2']??0;$c23+=$cc['cc2_3']??0;$c24+=$cc['cc2_4']??0;$c25+=$cc['cc2_5']??0;
                                            $c31+=$cc['cc3_1']??0;$c32+=$cc['cc3_2']??0;$c33+=$cc['cc3_3']??0;$c34+=$cc['cc3_4']??0;
                                        }
                                    ?>
                                    <tr style="font-weight:700;">
                                        <td><strong>Overall Rating</strong></td>
                                        <td><?php echo $t; ?></td>
                                        <td><?php echo $m; ?></td>
                                        <td><?php echo $f; ?></td>
                                        <td><?php echo $ci; ?></td>
                                        <td><?php echo $bi; ?></td>
                                        <td><?php echo $go; ?></td>
                                        <td><?php echo $c11; ?></td>
                                        <td><?php echo $c12; ?></td>
                                        <td><?php echo $c13; ?></td>
                                        <td><?php echo $c14; ?></td>
                                        <td><?php echo $c21; ?></td>
                                        <td><?php echo $c22; ?></td>
                                        <td><?php echo $c23; ?></td>
                                        <td><?php echo $c24; ?></td>
                                        <td><?php echo $c25; ?></td>
                                        <td><?php echo $c31; ?></td>
                                        <td><?php echo $c32; ?></td>
                                        <td><?php echo $c33; ?></td>
                                        <td><?php echo $c34; ?></td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="footer-note">F-AQA-CSF-002 | Rev. 3 | 09/09/25 | Page 1 of 5</div>
                </div>

                <!-- PAGE 2-3 — Section B -->
                <div class="report-card print-page">
                    <?php echo $shared_letterhead; ?>

                    <div class="report-card-section">
                        <h3>B. CSF Monthly Summary Rating</h3>
                        <div style="display:flex; justify-content:flex-end; margin-bottom:4px;">
                            <span style="font-family:'Times New Roman',serif; font-size:0.8rem; font-weight:600;">Campus: Candijay</span>
                        </div>
                        <div style="overflow-x: auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Offices</th>
                                        <th>Number of Customers (f)</th>
                                        <th>Responsiveness</th>
                                        <th>Reliability (Quality)</th>
                                        <th>Access &amp; Facilities</th>
                                        <th>Communication</th>
                                        <th>Costs</th>
                                        <th>Integrity</th>
                                        <th>Assurance</th>
                                        <th>Outcome</th>
                                        <th>Mean Satisfaction</th>
                                        <th>Description</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $displayed_summaries = $office_summaries;
                                    if (!empty($filter_office) && $filter_office !== 'all') {
                                        $displayed_summaries = array_filter($office_summaries, function($office) use ($filter_office) {
                                            return $office === $filter_office;
                                        }, ARRAY_FILTER_USE_KEY);
                                    }
                                    if (!empty($displayed_summaries)): foreach($displayed_summaries as $office => $ratings): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($office); ?></strong></td>
                                            <td><?php echo $ratings['customers']; ?></td>
                                            <td><?php echo number_format($ratings['responsiveness'],2); ?></td>
                                            <td><?php echo number_format($ratings['reliability'],2); ?></td>
                                            <td><?php echo number_format($ratings['access_facilities'],2); ?></td>
                                            <td><?php echo number_format($ratings['communication'],2); ?></td>
                                            <td><?php echo number_format($ratings['costs'],2); ?></td>
                                            <td><?php echo number_format($ratings['integrity'],2); ?></td>
                                            <td><?php echo number_format($ratings['assurance'],2); ?></td>
                                            <td><?php echo number_format($ratings['outcome'],2); ?></td>
                                            <td><?php echo number_format($ratings['mean'],2); ?></td>
                                            <td><?php echo $ratings['description']; ?></td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                    <?php
                                    if (!empty($displayed_summaries)):
                                        $total_c=0; $sum_r=$sum_rl=$sum_a=$sum_co=$sum_cs=$sum_i=$sum_as=$sum_o=0;
                                        foreach($displayed_summaries as $r){
                                            $total_c+=$r['customers'];
                                            $sum_r+=$r['responsiveness']; $sum_rl+=$r['reliability'];
                                            $sum_a+=$r['access_facilities']; $sum_co+=$r['communication'];
                                            $sum_cs+=$r['costs']; $sum_i+=$r['integrity'];
                                            $sum_as+=$r['assurance']; $sum_o+=$r['outcome'];
                                        }
                                        $cnt=count($displayed_summaries);
                                        $ov_r=round($sum_r/$cnt,2); $ov_rl=round($sum_rl/$cnt,2);
                                        $ov_a=round($sum_a/$cnt,2); $ov_co=round($sum_co/$cnt,2);
                                        $ov_cs=round($sum_cs/$cnt,2); $ov_i=round($sum_i/$cnt,2);
                                        $ov_as=round($sum_as/$cnt,2); $ov_o=round($sum_o/$cnt,2);
                                        $ov_mean=round(($ov_r+$ov_rl+$ov_a+$ov_co+$ov_cs+$ov_i+$ov_as+$ov_o)/8,2);
                                    ?>
                                    <tr style="font-weight:700;">
                                        <td><strong>Overall Rating</strong></td>
                                        <td><?php echo $total_c; ?></td>
                                        <td><?php echo number_format($ov_r,2); ?></td>
                                        <td><?php echo number_format($ov_rl,2); ?></td>
                                        <td><?php echo number_format($ov_a,2); ?></td>
                                        <td><?php echo number_format($ov_co,2); ?></td>
                                        <td><?php echo number_format($ov_cs,2); ?></td>
                                        <td><?php echo number_format($ov_i,2); ?></td>
                                        <td><?php echo number_format($ov_as,2); ?></td>
                                        <td><?php echo number_format($ov_o,2); ?></td>
                                        <td><?php echo number_format($ov_mean,2); ?></td>
                                        <td><?php echo getSatisfactionDesc($ov_mean); ?></td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="footer-note">F-AQA-CSF-002 | Rev. 3 | 09/09/25 | Page 2 of 5</div>
                </div>

                <!-- PAGE 4 — Section C -->
                <div class="report-card print-page">
                    <?php echo $shared_letterhead; ?>

                    <div class="report-card-section">
                        <h3>C. CSF Monthly Commendations &amp; Suggestions</h3>
                        <div style="overflow-x: auto;">
                            <table class="commendations-table">
                                <thead>
                                    <tr>
                                        <th rowspan="2">Office</th>
                                        <th rowspan="2">Commendations</th>
                                        <th rowspan="2">Detail of Suggestions</th>
                                        <th rowspan="2">Root Cause</th>
                                        <th rowspan="2">Action Plan</th>
                                        <th rowspan="2">Target of Implementation</th>
                                        <th colspan="3">Status of Implementation</th>
                                    </tr>
                                    <tr>
                                        <th>Implemented (Closed)</th>
                                        <th>On-going / To be Implemented (Open)</th>
                                        <th>Not Implemented</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $displayed_commendations = $commendations_data;
                                    if (!empty($filter_office) && $filter_office !== 'all') {
                                        $displayed_commendations = array_filter($commendations_data, function($comm) use ($filter_office) {
                                            return $comm['office'] === $filter_office;
                                        });
                                    }
                                    if (!empty($displayed_commendations)): foreach($displayed_commendations as $comm): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($comm['office']); ?></strong></td>
                                            <td><?php echo nl2br(htmlspecialchars($comm['commendations'] ?? '')); ?></td>
                                            <td><?php echo nl2br(htmlspecialchars($comm['suggestions'] ?? '')); ?></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                        </tr>
                                    <?php endforeach; else: ?>
                                        <tr><td colspan="9" style="text-align:center;">No commendations recorded this period</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="footer-note">F-AQA-CSF-002 | Rev. 3 | 09/09/25 | Page 4 of 5</div>
                </div>

                <!-- PAGE 5 — Signatures with DYNAMIC NAMES -->
                <div class="report-card print-page">
                    <?php echo $shared_letterhead; ?>

                    <!-- SIGNATURE SECTION - DYNAMIC NAMES FROM DATABASE -->
                    <div class="signature-section">
                        <div class="signature-container">
                            <div class="signature-block">
                                <p style="font-family: 'Times New Roman', serif; font-size: 9pt; font-weight: 600; margin-bottom: 5px;">Prepared:</p>
                                <div class="signature-line"></div>
                                <div class="signature-name"><?php echo htmlspecialchars(strtoupper($admin_user['name'])); ?></div>
                                <div class="signature-title"><?php echo htmlspecialchars($admin_user['title']); ?></div>
                            </div>
                            
                            <div class="signature-block">
                                <p style="font-family: 'Times New Roman', serif; font-size: 9pt; font-weight: 600; margin-bottom: 5px;">Approved:</p>
                                <div class="signature-line"></div>
                                <div class="signature-name"><?php echo htmlspecialchars(strtoupper($campus_director['name'])); ?></div>
                                <div class="signature-title"><?php echo htmlspecialchars($campus_director['title']); ?></div>
                            </div>
                            
                            <div class="signature-block">
                                <p style="font-family: 'Times New Roman', serif; font-size: 9pt; font-weight: 600; margin-bottom: 5px;">Verified:</p>
                                <div class="signature-line"></div>
                                <div class="signature-name"><?php echo htmlspecialchars($qa_director['name']); ?></div>
                                <div class="signature-title"><?php echo htmlspecialchars($qa_director['title']); ?></div>
                                <div class="signature-date">Date: <?php echo $current_date; ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="footer-note">F-AQA-CSF-002 | Rev. 3 | 09/09/25 | Page 5 of 5</div>
                </div>
            <?php endif; ?>

        <!-- MONTHLY REPORT CARD VIEW -->
        <?php elseif ($report_type === 'monthly_card'): ?>
            
            <?php if (empty($filter_office) || $filter_office === 'all'): ?>
                <div class="empty-state" data-aos="fade-up">
                    <i class="fas fa-building fa-3x"></i>
                    <h4 style="margin-top: 1rem;">Select an Office</h4>
                    <p>Please select a specific office to view the Monthly Report Card</p>
                    <p style="font-size: 0.85rem; margin-top: 0.5rem;">Use the office filter dropdown above to select an office.</p>
                </div>
            <?php elseif (!$monthly_card_data || empty($monthly_card_data['csf_rating'])): ?>
                <div class="empty-state" data-aos="fade-up">
                    <i class="fas fa-chart-line fa-3x"></i>
                    <h4 style="margin-top: 1rem;">No Data Available</h4>
                    <p>No feedback data available for <strong><?php echo htmlspecialchars($filter_office); ?></strong> in <?php echo $month_name . ' ' . $selected_year; ?></p>
                    <p style="font-size: 0.85rem; margin-top: 0.5rem;">Try selecting a different month or year.</p>
                </div>
            <?php else: 
                $office_cc = $monthly_card_data['citizen_charter'] ?? [];
                $office_ratings = $monthly_card_data['csf_rating'] ?? [];
                $office_commendations = $monthly_card_data['commendations'] ?? [];
                if(empty($office_commendations)) $office_commendations = [['commendations' => '', 'suggestions' => '']];
                $mean = $office_ratings['mean'] ?? 0;
            ?>
            <div class="monthly-card-wrapper">
            <div class="report-card" data-aos="fade-up">
                
                <!-- OFFICIAL LETTERHEAD HEADER -->
                <div class="report-card-header">
                    <div class="letterhead-container">
                        <div class="letterhead-left">
                            <img src="images/bisu-logo.png" alt="BISU Seal" style="max-width: 80px; height: auto;">
                        </div>
                        
                        <div class="letterhead-center">
                            <div class="letterhead-republic">Republic of the Philippines</div>
                            <div class="letterhead-university">BOHOL ISLAND STATE UNIVERSITY</div>
                            <div class="letterhead-address">Candijay, 6312, Bohol, Philippines</div>
                            <div class="letterhead-office-line">Office of the Quality Assurance</div>
                            <div class="letterhead-motto">Balance | Integrity | Stewardship | Uprightness</div>
                        </div>
                        
                        <div class="letterhead-right">
                            <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" style="max-height: 50px; width: auto;">
                            <img src="images/tuv_logo.png" alt="TÜV Rheinland" style="max-height: 55px; width: auto;">
                        </div>
                    </div>
                    
                    <div class="report-title">
                        <h2>MONTHLY REPORT CARD</h2>
                        <p>Office Concerned : <?php echo htmlspecialchars($filter_office); ?><br>Month : <?php echo $month_name . ' ' . $selected_year; ?></p>
                    </div>
                </div>
                
                <div class="report-card-section">
                    <h3>A. Citizen's Charter Summary Result</h3>
                    <div style="overflow-x: auto;">
                        <table class="data-table">
                            <thead>
                                <tr><th>Number of Customers (f)</th><th colspan="2">Sex</th><th colspan="3">Client Type</th><th colspan="4">CC1</th><th colspan="5">CC2</th><th colspan="4">CC3</th></tr>
                                <tr><th>f</th><th>M</th><th>F</th><th>Citizen</th><th>Business</th><th>Government</th><th>1</th><th>2</th><th>3</th><th>4</th><th>1</th><th>2</th><th>3</th><th>4</th><th>5</th><th>1</th><th>2</th><th>3</th><th>4</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><span class="rating-high"><?php echo $office_cc['total'] ?? 0; ?></span></td>
                                    <td><?php echo $office_cc['male'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['female'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['citizen'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['business'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['government'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc1_1'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc1_2'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc1_3'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc1_4'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc2_1'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc2_2'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc2_3'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc2_4'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc2_5'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc3_1'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc3_2'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc3_3'] ?? 0; ?></td>
                                    <td><?php echo $office_cc['cc3_4'] ?? 0; ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <div class="report-card-section">
                    <h3>B. CSF Monthly Rating</h3>
                    <div style="overflow-x: auto;">
                        <table class="data-table">
                            <thead>
                                <tr><th>Customers (f)</th><th>Responsiveness</th><th>Reliability</th><th>Access & Facilities</th><th>Communication</th><th>Costs</th><th>Integrity</th><th>Assurance</th><th>Outcome</th><th>Mean</th><th>Description</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><strong><?php echo $office_ratings['customers'] ?? 0; ?></strong></td>
                                    <td><?php echo number_format($office_ratings['responsiveness'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($office_ratings['reliability'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($office_ratings['access_facilities'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($office_ratings['communication'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($office_ratings['costs'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($office_ratings['integrity'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($office_ratings['assurance'] ?? 0, 2); ?></td>
                                    <td><?php echo number_format($office_ratings['outcome'] ?? 0, 2); ?></td>
                                    <td><span class="rating-high"><?php echo number_format($mean, 2); ?></span></td>
                                    <td><?php echo getSatisfactionDesc($mean); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <div class="report-card-section">
                    <h3>C. CSF Monthly Commendations and Suggestions</h3>
                    <div style="overflow-x: auto;">
                        <table class="commendations-table">
                            <thead><tr><th>Office</th><th>Commendations</th><th>Suggestions / Action Points</th></tr></thead>
                            <tbody>
                                <?php foreach($office_commendations as $comm): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($filter_office); ?></strong></td>
                                    <td><?php echo !empty($comm['commendations']) ? nl2br(htmlspecialchars($comm['commendations'])) : '—'; ?></td>
                                    <td><?php echo !empty($comm['suggestions']) ? nl2br(htmlspecialchars($comm['suggestions'])) : 'None'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- SIGNATURE SECTION - DYNAMIC NAMES FROM DATABASE (Hidden on Monthly Report Card as requested) -->
                <!-- Signatures removed from Monthly Report Card as per original design -->
                
                <div class="footer-note">F-AQA-CSF-001 | Rev. 3 | 09/09/25 | Page 1 of 1 | BISU Candijay QA Office</div>
            </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <!-- Summary Footer -->
        <div style="text-align: center; margin-top: 1rem; padding: 1rem; background: #F1F5F9; border-radius: 24px;">
            <p style="font-size: 0.75rem; color: var(--text-muted);">
                <i class="fas fa-chart-simple"></i> 
                <?php if ($report_type === 'csf_summary'): ?>
                    CSF Summary Report for <strong><?php echo $month_name . ' ' . $selected_year; ?></strong> | 
                    <?php echo count($office_performance_data); ?> office(s) with data
                <?php else: ?>
                    Monthly Report Card for <strong><?php echo htmlspecialchars($filter_office); ?></strong> | 
                    <?php echo $month_name . ' ' . $selected_year; ?>
                <?php endif; ?>
                | <i class="fas fa-calendar-alt"></i> Strategic Planning Period 2025-2030 | BISU Candijay
            </p>
        </div>
        
        <!-- Back to Dashboard Link -->
        <div style="text-align: right; margin-top: 1rem;">
            <a href="admin_dashboard.php?year=<?php echo $selected_year; ?>&month=<?php echo str_pad($selected_month, 2, '0', STR_PAD_LEFT); ?>" class="btn-outline-sm"><i class="fas fa-chart-line"></i> Back to Dashboard</a>
        </div>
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
            if (e.key === 'Enter') window.location.href = 'admin_feedback.php?search=' + encodeURIComponent(this.value);
        });
    }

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
        
        document.addEventListener('DOMContentLoaded', () => {
            notificationSystem = new NotificationManager();
        });
    })();
</script>

<script>
function doPrint() {
    document.querySelectorAll('.print-page [data-aos], .print-page').forEach(function(el) {
        el.removeAttribute('data-aos');
        el.removeAttribute('data-aos-delay');
        el.removeAttribute('data-aos-duration');
    });
    window.print();
}
</script>
</body>
</html>