<?php
// user_dashboard.php - MOBILE OPTIMIZED WITH CORRECT LOGO FILENAMES & ENHANCED RATING BUTTONS
// ADDED PAGINATION: 5 RECORDS PER PAGE ON HISTORY TAB

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/init.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (isset($_SESSION['account_type']) && $_SESSION['account_type'] === 'admin') {
    header("Location: admin_dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$pdo = getDBConnection();
$user_name = $_SESSION['full_name'] ?? 'User';
$user_email = $_SESSION['email'] ?? '';

// Get unread notifications count for bell
$unread_notifications = 0;
$initial_notifications = [];
$unread_notification_count = 0;

try {
    $notif_check = $pdo->query("SELECT to_regclass('public.notifications')");
    if ($notif_check && $notif_check->fetchColumn()) {
        $notif_stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = false");
        $notif_stmt->execute([$user_id]);
        $unread_notifications = (int)$notif_stmt->fetchColumn();
        $unread_notification_count = $unread_notifications;
        
        $notif_list_stmt = $pdo->prepare("SELECT id, title, message, type, link, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY is_read ASC, created_at DESC LIMIT 10");
        $notif_list_stmt->execute([$user_id]);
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
    $unread_notification_count = 0;
}

define('USER_MIN_YEAR', 2025);
define('USER_MAX_YEAR', 2030);

$selected_year = isset($_GET['year']) && is_numeric($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) && is_numeric($_GET['month']) && $_GET['month'] > 0 ? (int)$_GET['month'] : null;

if ($selected_year < USER_MIN_YEAR) $selected_year = USER_MIN_YEAR;
if ($selected_year > USER_MAX_YEAR) $selected_year = USER_MAX_YEAR;

$month_names_full = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

function getUserFeedbackStatsWithTrends($user_id, $year = null, $month = null) {
    try {
        $pdo = getDBConnection();
        $target_year = $year ?? date('Y');
        $sql = "SELECT COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as satisfaction_total,
                COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as complaint_total,
                COUNT(*) as total_count FROM feedback WHERE user_id = ? AND EXTRACT(YEAR FROM created_at) = ?";
        $params = [$user_id, $target_year];
        if ($month !== null && $month > 0) { $sql .= " AND EXTRACT(MONTH FROM created_at) = ?"; $params[] = $month; }
        $stmt = $pdo->prepare($sql); $stmt->execute($params);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $trend_sql = "SELECT COUNT(CASE WHEN DATE_TRUNC('month', created_at) = DATE_TRUNC('month', CURRENT_DATE) AND feedback_type = 'satisfaction' THEN 1 END) as satisfaction_this_month,
                COUNT(CASE WHEN DATE_TRUNC('month', created_at) = DATE_TRUNC('month', CURRENT_DATE - INTERVAL '1 month') AND feedback_type = 'satisfaction' THEN 1 END) as satisfaction_last_month,
                COUNT(CASE WHEN DATE_TRUNC('month', created_at) = DATE_TRUNC('month', CURRENT_DATE) AND feedback_type = 'complaint' THEN 1 END) as complaint_this_month,
                COUNT(CASE WHEN DATE_TRUNC('month', created_at) = DATE_TRUNC('month', CURRENT_DATE - INTERVAL '1 month') AND feedback_type = 'complaint' THEN 1 END) as complaint_last_month
                FROM feedback WHERE user_id = ?";
        $stmt2 = $pdo->prepare($trend_sql); $stmt2->execute([$user_id]);
        $trend = $stmt2->fetch(PDO::FETCH_ASSOC);
        
        $defaults = ['satisfaction_total' => 0, 'complaint_total' => 0, 'total_count' => 0, 'satisfaction_this_month' => 0, 'satisfaction_last_month' => 0, 'complaint_this_month' => 0, 'complaint_last_month' => 0];
        $stats = array_merge($defaults, $stats ?: []); $trend = array_merge($defaults, $trend ?: []);
        $stats['satisfaction_trend'] = $trend['satisfaction_last_month'] > 0 ? round((($trend['satisfaction_this_month'] - $trend['satisfaction_last_month']) / $trend['satisfaction_last_month']) * 100, 1) : ($trend['satisfaction_this_month'] > 0 ? 100 : 0);
        $stats['complaint_trend'] = $trend['complaint_last_month'] > 0 ? round((($trend['complaint_this_month'] - $trend['complaint_last_month']) / $trend['complaint_last_month']) * 100, 1) : ($trend['complaint_this_month'] > 0 ? 100 : 0);
        return $stats;
    } catch (Exception $e) { return ['satisfaction_total' => 0, 'complaint_total' => 0, 'total_count' => 0, 'satisfaction_trend' => 0, 'complaint_trend' => 0]; }
}

function getUserMonthlyTrend($user_id, $year = null) {
    try {
        $pdo = getDBConnection(); $target_year = $year ?? date('Y');
        $sql = "SELECT EXTRACT(MONTH FROM created_at) as month_num, COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as satisfaction_count,
                COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as complaint_count, COUNT(*) as total_count
                FROM feedback WHERE user_id = ? AND EXTRACT(YEAR FROM created_at) = ? GROUP BY EXTRACT(MONTH FROM created_at) ORDER BY month_num ASC";
        $stmt = $pdo->prepare($sql); $stmt->execute([$user_id, $target_year]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $months = [];
        for ($m = 1; $m <= 12; $m++) { $monthName = date('M', mktime(0, 0, 0, $m, 1)); $months[$monthName] = ['month_num' => $m, 'satisfaction_count' => 0, 'complaint_count' => 0, 'total_count' => 0]; }
        foreach ($results as $row) { $monthName = date('M', mktime(0, 0, 0, $row['month_num'], 1)); $months[$monthName] = ['month_num' => (int)$row['month_num'], 'satisfaction_count' => (int)$row['satisfaction_count'], 'complaint_count' => (int)$row['complaint_count'], 'total_count' => (int)$row['total_count']]; }
        return $months;
    } catch (Exception $e) { return []; }
}

function getUserAvailableYears($user_id) {
    try { $pdo = getDBConnection(); $sql = "SELECT DISTINCT EXTRACT(YEAR FROM created_at) as year FROM feedback WHERE user_id = ? ORDER BY year DESC"; $stmt = $pdo->prepare($sql); $stmt->execute([$user_id]); $results = $stmt->fetchAll(PDO::FETCH_COLUMN); for ($y = date('Y') + 1; $y <= USER_MAX_YEAR; $y++) { if (!in_array($y, $results)) $results[] = $y; } rsort($results); return empty($results) ? [date('Y')] : $results; } catch (Exception $e) { return [date('Y')]; }
}

function getUserAverageRating($user_id, $year = null, $month = null) {
    try { $pdo = getDBConnection(); $sql = "SELECT AVG(sd.responsiveness) as responsiveness, AVG(sd.reliability) as reliability, AVG(sd.access_facilities) as access_facilities, AVG(sd.communication) as communication, AVG(sd.costs) as costs, AVG(sd.integrity) as integrity, AVG(sd.assurance) as assurance, AVG(sd.outcome) as outcome FROM feedback f JOIN satisfaction_details sd ON f.id = sd.feedback_id WHERE f.user_id = ? AND f.feedback_type = 'satisfaction' AND sd.responsiveness IS NOT NULL"; $params = [$user_id]; if ($year) { $sql .= " AND EXTRACT(YEAR FROM f.created_at) = ?"; $params[] = $year; } if ($month !== null && $month > 0) { $sql .= " AND EXTRACT(MONTH FROM f.created_at) = ?"; $params[] = $month; } $stmt = $pdo->prepare($sql); $stmt->execute($params); $ratings = $stmt->fetch(PDO::FETCH_ASSOC); if (!$ratings) return 0; $total = 0; $count = 0; foreach ($ratings as $rating) { if ($rating !== null && $rating > 0) { $total += $rating; $count++; } } return $count > 0 ? round($total / $count, 2) : 0; } catch (Exception $e) { return 0; }
}

function getUserRecentActivity($user_id, $limit = 10, $year = null, $month = null) {
    try { $pdo = getDBConnection(); $sql = "SELECT f.id, f.feedback_type, f.created_at, CASE WHEN f.feedback_type = 'satisfaction' THEN COALESCE(o.office_name, f.unit_office, 'N/A') ELSE COALESCE(f.place_of_incident, 'N/A') END as location, CASE WHEN f.feedback_type = 'satisfaction' THEN 'Submitted satisfaction feedback' ELSE 'Filed a complaint' END as action, CASE WHEN f.feedback_type = 'satisfaction' THEN (COALESCE(sd.responsiveness,0)+COALESCE(sd.reliability,0)+COALESCE(sd.access_facilities,0)+COALESCE(sd.communication,0)+COALESCE(sd.costs,0)+COALESCE(sd.integrity,0)+COALESCE(sd.assurance,0)+COALESCE(sd.outcome,0))/8.0 ELSE NULL END as avg_rating, TO_CHAR(f.created_at, 'FMMonth DD, YYYY') as submitted_date, TO_CHAR(f.created_at, 'HH12:MI AM') as submitted_time FROM feedback f LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction' LEFT JOIN offices o ON f.office_id = o.id WHERE f.user_id = ?"; $params = [$user_id]; if ($year) { $sql .= " AND EXTRACT(YEAR FROM f.created_at) = ?"; $params[] = $year; } if ($month !== null && $month > 0) { $sql .= " AND EXTRACT(MONTH FROM f.created_at) = ?"; $params[] = $month; } $sql .= " ORDER BY f.created_at DESC LIMIT ?"; $params[] = $limit; $stmt = $pdo->prepare($sql); $stmt->execute($params); $results = $stmt->fetchAll(PDO::FETCH_ASSOC); foreach ($results as &$row) { if (empty($row['location']) || $row['location'] == 'N/A') $row['location'] = ($row['feedback_type'] == 'satisfaction') ? 'Office' : 'Campus'; } return $results; } catch (Exception $e) { return []; }
}

// MODIFIED: getAllUserFeedback with Pagination Support
function getAllUserFeedbackWithPagination($user_id, $limit = 5, $offset = 0, $year_filter = null, $month_filter = null) {
    try { 
        $pdo = getDBConnection(); 
        $sql = "SELECT f.id, f.feedback_type, f.created_at, 
                CASE WHEN f.feedback_type = 'satisfaction' THEN COALESCE(o.office_name, f.unit_office) ELSE f.place_of_incident END as location, 
                CASE WHEN f.feedback_type = 'satisfaction' THEN ROUND((COALESCE(sd.responsiveness,0)+COALESCE(sd.reliability,0)+COALESCE(sd.access_facilities,0)+COALESCE(sd.communication,0)+COALESCE(sd.costs,0)+COALESCE(sd.integrity,0)+COALESCE(sd.assurance,0)+COALESCE(sd.outcome,0))/8.0,2) ELSE NULL END as avg_rating, 
                TO_CHAR(f.created_at, 'FMMonth DD, YYYY') as submitted_date, 
                TO_CHAR(f.created_at, 'HH12:MI AM') as submitted_time 
                FROM feedback f 
                LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction' 
                LEFT JOIN offices o ON f.office_id = o.id 
                WHERE f.user_id = ?"; 
        $params = [$user_id]; 
        if ($year_filter && $year_filter !== 'all') { 
            $sql .= " AND EXTRACT(YEAR FROM f.created_at) = ?"; 
            $params[] = $year_filter; 
        } 
        if ($month_filter !== null && $month_filter > 0) { 
            $sql .= " AND EXTRACT(MONTH FROM f.created_at) = ?"; 
            $params[] = $month_filter; 
        } 
        $sql .= " ORDER BY f.created_at DESC LIMIT ? OFFSET ?"; 
        $params[] = $limit; 
        $params[] = $offset; 
        $stmt = $pdo->prepare($sql); 
        $stmt->execute($params); 
        return $stmt->fetchAll(PDO::FETCH_ASSOC); 
    } catch (Exception $e) { 
        return []; 
    }
}

// NEW: Get total count for pagination
function getTotalFeedbackCount($user_id, $year_filter = null, $month_filter = null) {
    try { 
        $pdo = getDBConnection(); 
        $sql = "SELECT COUNT(*) FROM feedback f WHERE f.user_id = ?"; 
        $params = [$user_id]; 
        if ($year_filter && $year_filter !== 'all') { 
            $sql .= " AND EXTRACT(YEAR FROM f.created_at) = ?"; 
            $params[] = $year_filter; 
        } 
        if ($month_filter !== null && $month_filter > 0) { 
            $sql .= " AND EXTRACT(MONTH FROM f.created_at) = ?"; 
            $params[] = $month_filter; 
        } 
        $stmt = $pdo->prepare($sql); 
        $stmt->execute($params); 
        return (int)$stmt->fetchColumn(); 
    } catch (Exception $e) { 
        return 0; 
    }
}

function getOfficesList() {
    try { $pdo = getDBConnection(); $stmt = $pdo->query("SELECT id, office_name FROM offices WHERE is_active = true ORDER BY office_name"); $offices = $stmt->fetchAll(PDO::FETCH_ASSOC); if (!empty($offices)) return $offices; } catch (Exception $e) {} return [['id' => 1, 'office_name' => 'Registrar Office'], ['id' => 2, 'office_name' => 'Accounting Office'], ['id' => 3, 'office_name' => 'HR Office'], ['id' => 4, 'office_name' => 'IT Support'], ['id' => 5, 'office_name' => 'Library Services'], ['id' => 6, 'office_name' => 'Maintenance Office']];
}

function getUserSubmissionBadge($user_id) {
    try { $pdo = getDBConnection(); $sql = "SELECT COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as satisfaction_count, COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as complaint_count, COUNT(*) as total_count FROM feedback WHERE user_id = ?"; $stmt = $pdo->prepare($sql); $stmt->execute([$user_id]); $counts = $stmt->fetch(PDO::FETCH_ASSOC); $total = $counts['total_count'] ?? 0; if ($total >= 50) $badge_html = '<span class="badge platinum"><i class="fas fa-crown"></i> Platinum Contributor</span>'; elseif ($total >= 30) $badge_html = '<span class="badge gold"><i class="fas fa-medal"></i> Gold Contributor</span>'; elseif ($total >= 15) $badge_html = '<span class="badge silver"><i class="fas fa-medal"></i> Silver Contributor</span>'; elseif ($total >= 5) $badge_html = '<span class="badge bronze"><i class="fas fa-medal"></i> Bronze Contributor</span>'; else $badge_html = '<span class="badge newbie"><i class="fas fa-seedling"></i> New Contributor</span>'; return ['badge' => $badge_html, 'satisfaction' => $counts['satisfaction_count'] ?? 0, 'complaint' => $counts['complaint_count'] ?? 0, 'total' => $total]; } catch (Exception $e) { return ['badge' => '<span class="badge newbie"><i class="fas fa-seedling"></i> New Contributor</span>', 'satisfaction' => 0, 'complaint' => 0, 'total' => 0]; }
}

$stats = getUserFeedbackStatsWithTrends($user_id, $selected_year, $selected_month);
$available_years = getUserAvailableYears($user_id);
$history_year_filter = isset($_GET['history_year']) ? $_GET['history_year'] : 'all';
$monthly_trend = getUserMonthlyTrend($user_id, $selected_year);
$avg_rating = getUserAverageRating($user_id, $selected_year, $selected_month);
$recent_activity = getUserRecentActivity($user_id, 10, $selected_year, $selected_month);

// PAGINATION VARIABLES
$items_per_page = 5;
$current_page = isset($_GET['history_page']) && is_numeric($_GET['history_page']) ? (int)$_GET['history_page'] : 1;
if ($current_page < 1) $current_page = 1;
$offset = ($current_page - 1) * $items_per_page;

$total_feedback_count = getTotalFeedbackCount($user_id, $history_year_filter !== 'all' ? $history_year_filter : null, $selected_month);
$total_pages = ceil($total_feedback_count / $items_per_page);
if ($current_page > $total_pages && $total_pages > 0) $current_page = $total_pages;
$offset = ($current_page - 1) * $items_per_page;

$all_feedback_history = getAllUserFeedbackWithPagination($user_id, $items_per_page, $offset, $history_year_filter !== 'all' ? $history_year_filter : null, $selected_month);

$submission_data = getUserSubmissionBadge($user_id);
$offices = getOfficesList();

$reg_date = function_exists('getUserRegistrationDate') ? getUserRegistrationDate($user_id) : null;
$all_years = range(USER_MAX_YEAR, USER_MIN_YEAR);
$display_period = $selected_month !== null && $selected_month > 0 ? $month_names_full[$selected_month] . ' ' . $selected_year : (string)$selected_year;

// Form handling
$sat_error = ''; $sat_success = ''; $submitted_type = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_satisfaction'])) {
    $is_anonymous = 1;
    $required_fields = ['date_of_visit', 'unit_office', 'cc1', 'responsiveness', 'reliability', 'access_facilities', 'communication', 'costs', 'integrity', 'assurance', 'outcome', 'client_type', 'sex'];
    $valid = true; $missing = [];
    foreach ($required_fields as $f) if (!isset($_POST[$f]) || trim($_POST[$f]) === '') { $valid = false; $missing[] = $f; }
    if ($valid && isset($_POST['cc1']) && $_POST['cc1'] != '4' && (empty($_POST['cc2']) || empty($_POST['cc3']))) { $valid = false; $sat_error = 'Please answer CC2 and CC3'; }
    if ($valid) {
        $feedback_data = ['unit_office' => trim($_POST['unit_office']), 'date_of_visit' => $_POST['date_of_visit'] ?? null, 'services_availed' => $_POST['services_availed'] ?? null, 'responsiveness' => $_POST['responsiveness'] ?? null, 'reliability' => $_POST['reliability'] ?? null, 'access_facilities' => $_POST['access_facilities'] ?? null, 'communication' => $_POST['communication'] ?? null, 'costs' => $_POST['costs'] ?? null, 'integrity' => $_POST['integrity'] ?? null, 'assurance' => $_POST['assurance'] ?? null, 'outcome' => $_POST['outcome'] ?? null, 'commendations' => $_POST['commendations'] ?? null, 'suggestions' => $_POST['suggestions'] ?? null, 'is_anonymous' => $is_anonymous, 'client_type' => $_POST['client_type'] ?? null, 'sex' => $_POST['sex'] ?? null, 'region_of_residence' => $_POST['region_of_residence'] ?? null, 'served_by' => $_POST['served_by'] ?? null, 'cc1' => $_POST['cc1'] ?? null, 'cc2' => $_POST['cc2'] ?? null, 'cc3' => $_POST['cc3'] ?? null, 'status' => 'resolved'];
        foreach ($feedback_data as $k => $v) { if ($v === '') $feedback_data[$k] = null; }
        if (function_exists('saveSatisfactionFeedback')) {
            $result = saveSatisfactionFeedback($_SESSION['user_id'], $feedback_data);
            if ($result['success']) { 
                $sat_success = 'Satisfaction feedback submitted successfully!'; 
                $submitted_type = 'satisfaction';
                $stats = getUserFeedbackStatsWithTrends($user_id, $selected_year, $selected_month); 
                $monthly_trend = getUserMonthlyTrend($user_id, $selected_year); 
                $submission_data = getUserSubmissionBadge($user_id); 
                $recent_activity = getUserRecentActivity($user_id, 10, $selected_year, $selected_month); 
                $total_feedback_count = getTotalFeedbackCount($user_id, $history_year_filter !== 'all' ? $history_year_filter : null, $selected_month);
                $total_pages = ceil($total_feedback_count / $items_per_page);
                $all_feedback_history = getAllUserFeedbackWithPagination($user_id, $items_per_page, $offset, $history_year_filter !== 'all' ? $history_year_filter : null, $selected_month); 
                $avg_rating = getUserAverageRating($user_id, $selected_year, $selected_month); 
            } else $sat_error = $result['error'] ?? 'Error submitting feedback.'; 
        } else $sat_error = 'System error.';
    } else $sat_error = 'Please fill in all required fields. Missing: ' . implode(', ', $missing);
}

$comp_error = ''; $comp_success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_complaint'])) {
    $is_anonymous = isset($_POST['is_anonymous']) ? 1 : 0;
    $required = ['complaint_person', 'date_of_incident', 'time_of_incident', 'place_of_incident', 'act_complained', 'narrative_report', 'expected_outcome', 'complainant_name', 'address', 'sex', 'age', 'civil_status', 'contact_details'];
    $valid = true; $missing = [];
    foreach ($required as $f) if (empty($_POST[$f])) { $valid = false; $missing[] = str_replace('_', ' ', $f); }
    if ($valid) {
        $submission = [
            'complaint_person' => trim($_POST['complaint_person']), 
            'date_of_incident' => $_POST['date_of_incident'] ?? null, 
            'time_of_incident' => $_POST['time_of_incident'] ?? null, 
            'place_of_incident' => trim($_POST['place_of_incident']), 
            'act_complained' => trim($_POST['act_complained']), 
            'narrative_report' => trim($_POST['narrative_report']), 
            'expected_outcome' => trim($_POST['expected_outcome']), 
            'is_anonymous' => $is_anonymous, 
            'proof_evidence' => !empty($_POST['proof_evidence']) ? trim($_POST['proof_evidence']) : null, 
            'status' => 'resolved',
            'complainant_name' => trim($_POST['complainant_name']),
            'address' => trim($_POST['address']),
            'sex' => trim($_POST['sex']),
            'age' => !empty($_POST['age']) ? (int)$_POST['age'] : null,
            'civil_status' => trim($_POST['civil_status']),
            'contact_details' => trim($_POST['contact_details'])
        ];
        if (function_exists('saveComplaintFeedback')) {
            $result = saveComplaintFeedback($user_id, $submission);
            if ($result['success']) { 
                $comp_success = 'Complaint submitted successfully!'; 
                $submitted_type = 'complaint';
                $stats = getUserFeedbackStatsWithTrends($user_id, $selected_year, $selected_month); 
                $monthly_trend = getUserMonthlyTrend($user_id, $selected_year); 
                $submission_data = getUserSubmissionBadge($user_id); 
                $recent_activity = getUserRecentActivity($user_id, 10, $selected_year, $selected_month); 
                $total_feedback_count = getTotalFeedbackCount($user_id, $history_year_filter !== 'all' ? $history_year_filter : null, $selected_month);
                $total_pages = ceil($total_feedback_count / $items_per_page);
                $all_feedback_history = getAllUserFeedbackWithPagination($user_id, $items_per_page, $offset, $history_year_filter !== 'all' ? $history_year_filter : null, $selected_month); 
                $avg_rating = getUserAverageRating($user_id, $selected_year, $selected_month); 
            } else $comp_error = $result['error'] ?? 'Failed to submit complaint.'; 
        } else $comp_error = 'System error.';
    } else $comp_error = 'Please fill in all required complaint details. Missing: ' . implode(', ', $missing);
}

$trend_labels = json_encode(array_keys($monthly_trend));
$trend_satisfaction = json_encode(array_column($monthly_trend, 'satisfaction_count'));
$trend_complaint = json_encode(array_column($monthly_trend, 'complaint_count'));
$trend_total = json_encode(array_column($monthly_trend, 'total_count'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <meta name="theme-color" content="#0D9488">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Dashboard | BISU Candijay Feedback System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.04);
            --shadow-md: 0 4px 16px rgba(0, 0, 0, 0.08);
            --shadow-lg: 0 8px 32px rgba(0, 0, 0, 0.12);
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: var(--bg-main); color: var(--text-primary); overflow-x: hidden; padding-bottom: 70px; -webkit-tap-highlight-color: transparent; }

        /* Mobile Header */
        .mobile-header {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border-light);
            padding: 12px 16px;
        }
        .header-content { display: flex; align-items: center; justify-content: space-between; max-width: 500px; margin: 0 auto; }
        .logo-area-mobile { display: flex; align-items: center; gap: 10px; }
        .bisu-logo { height: 40px; width: auto; object-fit: contain; border-radius: 8px; }
        .brand-text-mobile h1 { font-size: 1.1rem; font-weight: 700; background: linear-gradient(130deg, var(--primary-deep) 0%, var(--accent-teal) 100%); background-clip: text; -webkit-background-clip: text; color: transparent; }
        .brand-text-mobile span { font-size: 0.6rem; color: var(--text-muted); display: block; }
        .menu-toggle { background: none; border: none; font-size: 1.5rem; color: var(--accent-teal); cursor: pointer; padding: 8px; border-radius: 12px; transition: var(--transition); }
        .menu-toggle:active { background: rgba(13, 148, 136, 0.1); }

        /* Drawer Menu */
        .drawer-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.5); z-index: 2000; opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .drawer-overlay.active { opacity: 1; visibility: visible; }
        .drawer-menu { position: fixed; top: 0; right: -280px; width: 280px; height: 100%; background: white; z-index: 2001; transition: right 0.3s ease; box-shadow: var(--shadow-lg); padding: 20px 0; display: flex; flex-direction: column; }
        .drawer-menu.active { right: 0; }
        .drawer-header { padding: 20px; border-bottom: 1px solid var(--border-light); margin-bottom: 16px; }
        .drawer-user-info { text-align: center; }
        .drawer-user-avatar { width: 60px; height: 60px; background: var(--accent-teal); border-radius: 30px; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .drawer-user-avatar i { font-size: 2rem; color: white; }
        .drawer-menu-item { display: flex; align-items: center; gap: 14px; padding: 14px 20px; color: var(--text-primary); text-decoration: none; transition: var(--transition); font-weight: 500; }
        .drawer-menu-item:active { background: rgba(13, 148, 136, 0.1); }
        .drawer-menu-item i { width: 24px; color: var(--accent-teal); }

        /* Bottom Navigation */
        .bottom-nav { position: fixed; bottom: 0; left: 0; right: 0; background: rgba(255, 255, 255, 0.98); backdrop-filter: blur(12px); border-top: 1px solid var(--border-light); padding: 8px 16px 12px; z-index: 1000; }
        .bottom-nav-items { display: flex; justify-content: space-around; align-items: center; max-width: 500px; margin: 0 auto; }
        .bottom-nav-item { display: flex; flex-direction: column; align-items: center; gap: 4px; text-decoration: none; color: var(--text-muted); transition: var(--transition); padding: 6px 12px; border-radius: 24px; font-size: 0.7rem; }
        .bottom-nav-item i { font-size: 1.3rem; }
        .bottom-nav-item.active { color: var(--accent-teal); background: rgba(13, 148, 136, 0.1); }
        .bottom-nav-item:active { transform: scale(0.95); }

        /* Main Container */
        .mobile-container { max-width: 500px; margin: 0 auto; padding: 16px; }
        
        /* Logo Header Banner for Forms */
        .form-logo-header {
            background: linear-gradient(135deg, #F8FAFE 0%, var(--primary-card) 100%);
            border-radius: 20px;
            padding: 16px;
            margin-bottom: 20px;
            border: 1px solid var(--border-light);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .form-logo-group {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .form-logo-img {
            height: 55px;
            width: auto;
            object-fit: contain;
        }
        .form-brand-text h4 {
            font-size: 0.7rem;
            color: var(--text-secondary);
            font-weight: 500;
        }
        .form-brand-text h3 {
            font-size: 0.9rem;
            font-weight: 700;
            color: var(--primary-deep);
        }
        .form-brand-text p {
            font-size: 0.65rem;
            color: var(--text-muted);
        }
        .form-badge-group {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .form-badge-img {
            height: 45px;
            width: auto;
            object-fit: contain;
        }
        .divider-vertical {
            width: 1px;
            height: 40px;
            background: var(--border-light);
        }

        /* Cards */
        .welcome-card { background: var(--primary-card); border-radius: 24px; padding: 20px; margin-bottom: 16px; box-shadow: var(--shadow-sm); border: 1px solid var(--border-light); display: flex; align-items: center; gap: 16px; }
        .welcome-avatar { width: 60px; height: 60px; background: linear-gradient(145deg, #E6FFFA, #CCFBF1); border-radius: 30px; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; color: var(--accent-teal); }
        .welcome-text h2 { font-size: 1.2rem; font-weight: 700; color: var(--primary-deep); }
        .welcome-text p { font-size: 0.75rem; color: var(--text-secondary); }
        .badge-list { display: flex; gap: 8px; margin-top: 8px; flex-wrap: wrap; }
        .badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 12px; border-radius: 30px; font-size: 0.65rem; font-weight: 600; }
        .badge.platinum { background: linear-gradient(135deg, #e5e4e2, #b8b8b8); color: #2c3e50; }
        .badge.gold { background: linear-gradient(135deg, #ffd700, #ffa500); color: #2c3e50; }
        .badge.silver { background: linear-gradient(135deg, #c0c0c0, #a8a8a8); color: #2c3e50; }
        .badge.bronze { background: linear-gradient(135deg, #cd7f32, #b87333); color: white; }
        .badge.newbie { background: linear-gradient(135deg, #64748B, #475569); color: white; }

        /* Period Selector */
        .period-selector-mobile { background: var(--primary-card); border-radius: 20px; padding: 16px; margin-bottom: 16px; border: 1px solid var(--border-light); }
        .period-selector-mobile select { width: 100%; padding: 12px; border-radius: 12px; border: 1px solid var(--border-light); background: white; font-family: inherit; font-size: 14px; margin-bottom: 10px; }
        
        /* Stats Grid */
        .stats-grid-mobile { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 20px; }
        .metric-card-mobile { background: var(--primary-card); border-radius: 20px; padding: 16px; border: 1px solid var(--border-light); }
        .metric-header-mobile { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        .metric-header-mobile h3 { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); }
        .metric-icon-mobile { width: 36px; height: 36px; background: #EFF6FF; border-radius: 16px; display: flex; align-items: center; justify-content: center; }
        .metric-icon-mobile i { color: var(--accent-teal); font-size: 1rem; }
        .metric-value-mobile { font-size: 1.6rem; font-weight: 800; color: var(--primary-deep); }
        .metric-trend-mobile { font-size: 0.6rem; margin-top: 4px; }
        .trend-up { background: #D1FAE5; color: var(--success-emerald); padding: 2px 8px; border-radius: 20px; display: inline-block; }

        /* Mobile Tabs */
        .mobile-tabs { background: var(--primary-card); border-radius: 20px; margin-bottom: 16px; overflow: hidden; }
        .mobile-tab-buttons { display: flex; border-bottom: 1px solid var(--border-light); background: #F8FAFE; }
        .mobile-tab-btn { flex: 1; padding: 14px 8px; background: transparent; border: none; font-weight: 600; font-size: 0.75rem; color: var(--text-secondary); cursor: pointer; transition: var(--transition); display: flex; align-items: center; justify-content: center; gap: 6px; }
        .mobile-tab-btn i { font-size: 0.9rem; }
        .mobile-tab-btn.active { background: white; color: var(--accent-teal); border-bottom: 2px solid var(--accent-teal); }
        .mobile-tab-pane { display: none; padding: 16px; animation: fadeIn 0.3s ease; }
        .mobile-tab-pane.active { display: block; }

        /* Forms - Touch Optimized */
        .form-section-mobile { background: #F8FAFE; border-radius: 16px; padding: 16px; margin-bottom: 16px; }
        .form-section-mobile h3 { font-size: 0.85rem; font-weight: 700; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; }
        .form-grid-mobile { display: flex; flex-direction: column; gap: 12px; }
        .form-group-mobile { display: flex; flex-direction: column; gap: 6px; }
        .form-group-mobile label { font-weight: 600; font-size: 0.75rem; color: var(--text-secondary); }
        .form-group-mobile input, .form-group-mobile select, .form-group-mobile textarea { padding: 12px; border: 1px solid var(--border-light); border-radius: 12px; font-size: 16px; font-family: inherit; transition: all 0.2s; }
        .form-group-mobile input:focus, .form-group-mobile select:focus, .form-group-mobile textarea:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.1); }
        
        /* ========== ENHANCED TOUCH-FRIENDLY RATING BUTTONS ========== */
        .rating-row-mobile { 
            margin-bottom: 16px; 
            padding: 14px; 
            background: white; 
            border-radius: 16px;
            border: 1px solid var(--border-light);
            transition: all 0.2s;
        }
        .rating-row-mobile:active { transform: scale(0.99); }
        .rating-label-mobile { 
            font-weight: 700; 
            font-size: 0.85rem; 
            margin-bottom: 12px;
            color: var(--primary-deep);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .rating-label-mobile i { color: var(--accent-teal); font-size: 0.9rem; }
        .rating-options-mobile { 
            display: flex; 
            gap: 10px; 
            flex-wrap: wrap;
            justify-content: space-between;
        }
        .rating-opt-mobile { 
            flex: 1;
            min-width: 55px;
            text-align: center; 
        }
        .rating-opt-mobile input { display: none; }
        .rating-opt-mobile label { 
            display: block;
            padding: 14px 8px;
            background: #F8FAFE;
            border: 2px solid var(--border-light);
            border-radius: 14px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            text-align: center;
            min-height: 52px;
            line-height: 1.2;
            color: var(--text-secondary);
        }
        /* Rating values styling */
        .rating-opt-mobile label .rating-value {
            font-size: 1.3rem;
            font-weight: 800;
            display: block;
        }
        .rating-opt-mobile label .rating-label-text {
            font-size: 0.6rem;
            font-weight: 500;
            display: block;
            margin-top: 3px;
        }
        /* Hover effect for non-touch devices */
        @media (hover: hover) {
            .rating-opt-mobile label:hover {
                background: var(--accent-teal-light);
                border-color: var(--accent-teal);
                transform: translateY(-2px);
            }
        }
        /* Touch feedback */
        .rating-opt-mobile label:active {
            transform: scale(0.96);
            background: var(--accent-teal);
            border-color: var(--accent-teal);
            color: white;
        }
        /* Selected state */
        .rating-opt-mobile input:checked + label {
            background: var(--accent-teal);
            border-color: var(--accent-teal);
            color: white;
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.3);
        }
        /* N/A option styling */
        .rating-opt-mobile input[value="0"]:checked + label {
            background: #64748B;
            border-color: #64748B;
        }
        
        /* CC Options styling */
        .cc-options-mobile {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 8px;
        }
        .cc-opt-mobile {
            flex: 1;
            min-width: 100px;
        }
        .cc-opt-mobile input { display: none; }
        .cc-opt-mobile label {
            display: block;
            padding: 12px 10px;
            background: #F8FAFE;
            border: 2px solid var(--border-light);
            border-radius: 14px;
            font-size: 0.75rem;
            font-weight: 500;
            cursor: pointer;
            text-align: center;
            transition: all 0.2s;
            min-height: 50px;
        }
        .cc-opt-mobile label:active {
            transform: scale(0.97);
            background: var(--accent-teal);
            color: white;
        }
        .cc-opt-mobile input:checked + label {
            background: var(--accent-teal);
            border-color: var(--accent-teal);
            color: white;
        }

        /* History Cards */
        .history-card-list { display: flex; flex-direction: column; gap: 12px; }
        .history-card { background: white; border-radius: 16px; padding: 14px; border-left: 4px solid var(--accent-teal); box-shadow: var(--shadow-sm); transition: all 0.2s; }
        .history-card:active { transform: scale(0.99); }
        .history-card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
        .history-id { font-weight: 700; font-size: 0.8rem; color: var(--text-primary); }
        .type-badge-mobile { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 20px; font-size: 0.65rem; font-weight: 600; }
        .type-satisfaction { background: #D1FAE5; color: #059669; }
        .type-complaint { background: #FEE2E2; color: #DC2626; }
        .history-card-detail { font-size: 0.7rem; color: var(--text-secondary); margin-bottom: 6px; }
        .history-card-rating { margin: 8px 0; }
        .history-card-action { margin-top: 10px; }
        .btn-view-mobile { display: inline-flex; align-items: center; gap: 6px; padding: 10px 18px; background: var(--accent-teal); color: white; text-decoration: none; border-radius: 30px; font-size: 0.75rem; font-weight: 600; border: none; cursor: pointer; transition: all 0.2s; min-height: 44px; }
        .btn-view-mobile:active { transform: scale(0.96); background: #0B7A6F; }

        /* Pagination Styles */
        .pagination-mobile {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }
        .pagination-mobile a, .pagination-mobile span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            padding: 10px 12px;
            background: white;
            border: 1px solid var(--border-light);
            border-radius: 12px;
            text-decoration: none;
            color: var(--text-primary);
            font-weight: 500;
            font-size: 0.8rem;
            transition: all 0.2s;
            cursor: pointer;
        }
        .pagination-mobile a:active {
            transform: scale(0.96);
            background: var(--accent-teal-light);
        }
        .pagination-mobile .active-page {
            background: var(--accent-teal);
            border-color: var(--accent-teal);
            color: white;
        }
        .pagination-mobile .disabled {
            opacity: 0.5;
            pointer-events: none;
        }
        .pagination-info {
            text-align: center;
            font-size: 0.7rem;
            color: var(--text-muted);
            margin-top: 8px;
        }

        /* Timeline Activity */
        .activity-list { display: flex; flex-direction: column; gap: 12px; }
        .timeline-item-mobile { display: flex; align-items: flex-start; gap: 12px; padding: 12px; background: #F8FAFE; border-radius: 16px; transition: all 0.2s; }
        .timeline-item-mobile:active { background: #E6FFFA; }
        .timeline-icon-mobile { width: 40px; height: 40px; border-radius: 20px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .timeline-icon-mobile.satisfaction { background: #D1FAE5; color: var(--success-emerald); }
        .timeline-icon-mobile.complaint { background: #FEE2E2; color: var(--accent-red); }
        .timeline-content-mobile { flex: 1; }
        .timeline-content-mobile p { font-size: 0.8rem; font-weight: 500; margin-bottom: 4px; }
        .timeline-content-mobile small { font-size: 0.65rem; color: var(--text-muted); }

        /* Chart Container */
        .chart-container-mobile { background: white; border-radius: 20px; padding: 16px; margin-top: 16px; border: 1px solid var(--border-light); }
        canvas { max-height: 250px; width: 100%; }

        /* Alert */
        .alert-mobile { padding: 14px; border-radius: 16px; margin-bottom: 16px; display: flex; align-items: center; gap: 10px; font-size: 0.8rem; }
        .alert-success-mobile { background: #D1FAE5; color: #059669; border-left: 4px solid #10B981; }
        .alert-error-mobile { background: #FEE2E2; color: #DC2626; border-left: 4px solid #EF4444; }

        /* Search */
        .search-mobile { margin-bottom: 16px; }
        .search-mobile input { width: 100%; padding: 14px 16px 14px 44px; border: 1px solid var(--border-light); border-radius: 30px; font-size: 16px; background: white url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="%2394A3B8" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>') no-repeat 15px center; background-size: 18px; }

        /* Notification */
        .notification-icon-mobile { position: relative; cursor: pointer; }
        .notification-icon-mobile i { font-size: 1.3rem; color: var(--text-secondary); }
        .notification-badge-mobile { position: absolute; top: -8px; right: -10px; background: #EF4444; color: white; font-size: 0.6rem; font-weight: 700; padding: 2px 6px; border-radius: 20px; min-width: 18px; text-align: center; }
        .notification-panel-mobile { position: fixed; top: 60px; left: 10px; right: 10px; background: white; border-radius: 20px; box-shadow: var(--shadow-lg); z-index: 2002; display: none; max-height: 80vh; overflow-y: auto; }
        .notification-panel-mobile.show { display: block; }
        .notification-item-mobile { display: flex; gap: 12px; padding: 14px; border-bottom: 1px solid var(--border-light); cursor: pointer; transition: all 0.2s; }
        .notification-item-mobile:active { background: #F0FDF4; }
        .notification-item-mobile.unread { background: #F0FDF4; border-left: 3px solid var(--accent-teal); }

        /* Footer */
        .mobile-footer { background: var(--primary-deep); color: #CDCDE0; padding: 20px 16px; margin-top: 20px; border-radius: 24px 24px 0 0; text-align: center; }
        .mobile-footer p { font-size: 0.7rem; margin-top: 8px; }

        @keyframes fadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
        ::-webkit-scrollbar { width: 4px; }
        ::-webkit-scrollbar-track { background: #E2E8F0; }
        ::-webkit-scrollbar-thumb { background: var(--accent-teal); border-radius: 4px; }
        
        @media (max-width: 480px) { 
            .stats-grid-mobile { gap: 8px; } 
            .metric-value-mobile { font-size: 1.3rem; } 
            .mobile-tab-btn { font-size: 0.65rem; } 
            .form-logo-img { height: 40px; } 
            .form-badge-img { height: 32px; } 
            .divider-vertical { height: 30px; }
            .rating-opt-mobile { min-width: 45px; }
            .rating-opt-mobile label { padding: 10px 4px; min-height: 48px; font-size: 0.85rem; }
            .rating-opt-mobile label .rating-value { font-size: 1rem; }
            .rating-opt-mobile label .rating-label-text { font-size: 0.55rem; }
            .cc-opt-mobile { min-width: 80px; }
            .cc-opt-mobile label { padding: 10px 6px; font-size: 0.7rem; }
        }
        
        /* Touch-friendly improvements for all interactive elements */
        button, .btn-view-mobile, .mobile-tab-btn, .bottom-nav-item, .drawer-menu-item, .menu-toggle {
            cursor: pointer;
            min-height: 44px;
        }
        input, select, textarea {
            font-size: 16px !important;
        }
    </style>
</head>
<body>

<!-- Mobile Header -->
<div class="mobile-header">
    <div class="header-content">
        <div class="logo-area-mobile">
            <img src="images/bisu-logo.png" alt="BISU Logo" class="bisu-logo" onerror="this.src='https://placehold.co/40x40?text=BISU'">
            <div class="brand-text-mobile">
                <h1>BISU Feedback</h1>
                <span>Candijay Campus</span>
            </div>
        </div>
        <div style="display: flex; gap: 12px; align-items: center;">
            <div class="notification-icon-mobile" id="notificationBellMobile">
                <i class="fas fa-bell"></i>
                <span class="notification-badge-mobile" id="notificationCountMobile" style="display: <?php echo $unread_notification_count > 0 ? 'inline-block' : 'none'; ?>;"><?php echo $unread_notification_count > 99 ? '99+' : $unread_notification_count; ?></span>
            </div>
            <button class="menu-toggle" onclick="toggleDrawer()"><i class="fas fa-bars"></i></button>
        </div>
    </div>
</div>

<!-- Notification Panel Mobile -->
<div class="notification-panel-mobile" id="notificationPanelMobile">
    <div class="notification-header" style="padding: 12px; border-bottom: 1px solid var(--border-light); display: flex; justify-content: space-between;">
        <h4 style="font-size: 0.9rem;"><i class="fas fa-bell"></i> Notifications</h4>
        <button id="markAllReadBtnMobile" style="background: none; border: none; color: var(--accent-teal); font-size: 0.7rem; min-height: auto;">Mark all read</button>
    </div>
    <div id="notificationListMobile">
        <?php if (empty($initial_notifications)): ?>
            <div style="text-align: center; padding: 2rem;"><i class="fas fa-bell-slash"></i><p>No notifications</p></div>
        <?php else: ?>
            <?php foreach ($initial_notifications as $notif): ?>
                <div class="notification-item-mobile <?php echo $notif['is_read'] ? '' : 'unread'; ?>" data-id="<?php echo $notif['id']; ?>" data-link="<?php echo $notif['link'] ?? '#'; ?>">
                    <div style="width: 32px; height: 32px; background: #EFF6FF; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                        <i class="fas fa-info-circle" style="color: var(--accent-teal);"></i>
                    </div>
                    <div style="flex: 1;">
                        <div style="font-weight: 600; font-size: 0.8rem;"><?php echo htmlspecialchars($notif['title']); ?></div>
                        <div style="font-size: 0.7rem; color: var(--text-secondary);"><?php echo htmlspecialchars(substr($notif['message'], 0, 60)); ?></div>
                        <div style="font-size: 0.6rem; color: var(--text-muted); margin-top: 4px;"><?php echo $notif['time_ago'] ?? ''; ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Drawer Menu -->
<div class="drawer-overlay" id="drawerOverlay" onclick="toggleDrawer()"></div>
<div class="drawer-menu" id="drawerMenu">
    <div class="drawer-header">
        <div class="drawer-user-info">
            <div class="drawer-user-avatar"><i class="fas fa-user-circle"></i></div>
            <p style="font-weight: 600;"><?php echo htmlspecialchars($user_name); ?></p>
            <p style="font-size: 0.7rem; color: var(--text-muted);"><?php echo htmlspecialchars($user_email); ?></p>
        </div>
    </div>
    <a href="index.php" class="drawer-menu-item"><i class="fas fa-home"></i><span>Home</span></a>
    <a href="logout.php" class="drawer-menu-item"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
</div>

<!-- Main Content -->
<main class="mobile-container">
    <!-- Success/Error Messages -->
    <?php if ($sat_success || $comp_success): ?>
        <div class="alert-mobile alert-success-mobile"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($sat_success ?: $comp_success); ?></div>
    <?php endif; ?>
    <?php if ($sat_error || $comp_error): ?>
        <div class="alert-mobile alert-error-mobile"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($sat_error ?: $comp_error); ?></div>
    <?php endif; ?>

    <!-- Welcome Card -->
    <div class="welcome-card">
        <div class="welcome-avatar"><i class="fas fa-smile"></i></div>
        <div class="welcome-text">
            <h2>Hello, <?php echo htmlspecialchars($user_name); ?>!</h2>
            <p>Your voice matters. Share feedback to help us improve.</p>
            <div class="badge-list"><?php echo $submission_data['badge']; ?></div>
        </div>
    </div>

    <!-- Period Selector -->
    <div class="period-selector-mobile">
        <form method="GET" id="periodForm">
            <select name="year" onchange="this.form.submit()">
                <?php foreach ($all_years as $year_option): ?>
                    <option value="<?php echo $year_option; ?>" <?php echo $selected_year == $year_option ? 'selected' : ''; ?>><?php echo $year_option; ?></option>
                <?php endforeach; ?>
            </select>
            <select name="month" onchange="this.form.submit()">
                <option value="" <?php echo $selected_month === null ? 'selected' : ''; ?>>All Months</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?php echo $m; ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>><?php echo $month_names_full[$m]; ?></option>
                <?php endfor; ?>
            </select>
        </form>
    </div>

    <!-- Stats Cards -->
    <div class="stats-grid-mobile">
        <div class="metric-card-mobile">
            <div class="metric-header-mobile"><h3>Satisfaction</h3><div class="metric-icon-mobile"><i class="fas fa-star"></i></div></div>
            <div class="metric-value-mobile"><?php echo number_format($stats['satisfaction_total']); ?></div>
            <div class="metric-trend-mobile"><?php if ($stats['satisfaction_trend'] > 0): ?><span class="trend-up">↑ +<?php echo $stats['satisfaction_trend']; ?>%</span><?php endif; ?></div>
        </div>
        <div class="metric-card-mobile">
            <div class="metric-header-mobile"><h3>Complaints</h3><div class="metric-icon-mobile"><i class="fas fa-exclamation-triangle"></i></div></div>
            <div class="metric-value-mobile"><?php echo number_format($stats['complaint_total']); ?></div>
            <div class="metric-trend-mobile"><?php if ($stats['complaint_trend'] > 0): ?><span class="trend-up">↑ +<?php echo $stats['complaint_trend']; ?>%</span><?php endif; ?></div>
        </div>
        <div class="metric-card-mobile">
            <div class="metric-header-mobile"><h3>Avg Rating</h3><div class="metric-icon-mobile"><i class="fas fa-star-half-alt"></i></div></div>
            <div class="metric-value-mobile"><?php echo number_format($avg_rating, 1); ?></div>
            <div class="metric-trend-mobile"><?php for ($i=1;$i<=5;$i++) echo '<i class="fas fa-star" style="color: '.($i<=round($avg_rating)?'#F59E0B':'#CBD5E0').'; font-size: 0.7rem;"></i>'; ?></div>
        </div>
        <div class="metric-card-mobile">
            <div class="metric-header-mobile"><h3>Total</h3><div class="metric-icon-mobile"><i class="fas fa-file-alt"></i></div></div>
            <div class="metric-value-mobile"><?php echo number_format($submission_data['total']); ?></div>
            <div class="metric-trend-mobile">All time</div>
        </div>
    </div>

    <!-- Mobile Tabs -->
    <div class="mobile-tabs">
        <div class="mobile-tab-buttons">
            <button class="mobile-tab-btn active" data-tab="sat"><i class="fas fa-star"></i> Satisfaction</button>
            <button class="mobile-tab-btn" data-tab="comp"><i class="fas fa-exclamation-triangle"></i> Complaint</button>
            <button class="mobile-tab-btn" data-tab="history"><i class="fas fa-list"></i> History</button>
        </div>

        <!-- Satisfaction Tab -->
        <div id="tab-sat" class="mobile-tab-pane active">
            <!-- LOGO HEADER FOR SATISFACTION FORM - CORRECTED FILENAMES -->
            <div class="form-logo-header">
                <div class="form-logo-group">
                    <img src="images/bisu-logo.png" alt="BISU Logo" class="form-logo-img" onerror="this.src='https://placehold.co/55x55?text=BISU'">
                    <div class="form-brand-text">
                        <h4>Republic of the Philippines</h4>
                        <h3>BOHOL ISLAND STATE UNIVERSITY</h3>
                        <p>Candijay, 6312, Bohol, Philippines</p>
                        <p style="font-size: 0.6rem; font-style: italic;">Balance | Integrity | Stewardship | Uprightness</p>
                    </div>
                </div>
                <div class="form-badge-group">
                    <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" class="form-badge-img" onerror="this.onerror=null; this.src='https://placehold.co/45x45?text=BP'">
                    <div class="divider-vertical"></div>
                    <img src="images/tuv_logo.png" alt="TÜV Rheinland" class="form-badge-img" onerror="this.onerror=null; this.src='https://placehold.co/45x45?text=TUV'">
                </div>
            </div>

            <form method="POST">
                <input type="hidden" name="submit_satisfaction" value="1">
                
                <div class="form-section-mobile">
                    <h3><i class="fas fa-info-circle"></i> Basic Information</h3>
                    <div class="form-grid-mobile">
                        <div class="form-group-mobile"><label>Date of Visit *</label><input type="date" name="date_of_visit" required value="<?php echo date('Y-m-d'); ?>"></div>
                        <div class="form-group-mobile"><label>Office/Unit *</label><select name="unit_office" required><option value="">Select Office</option><?php foreach ($offices as $o): ?><option value="<?php echo htmlspecialchars($o['office_name']); ?>"><?php echo htmlspecialchars($o['office_name']); ?></option><?php endforeach; ?></select></div>
                        <div class="form-group-mobile"><label>Services Availed</label><input type="text" name="services_availed" placeholder="e.g., Enrollment"></div>
                        <div class="form-group-mobile"><label>Served By</label><input type="text" name="served_by" placeholder="Name of personnel"></div>
                    </div>
                </div>

                <div class="form-section-mobile">
                    <h3><i class="fas fa-id-card"></i> Client Information</h3>
                    <div class="form-grid-mobile">
                        <div class="form-group-mobile"><label>Client Type *</label><select name="client_type" required><option value="">Select</option><option value="Student">Student</option><option value="Citizen">Citizen</option><option value="Business">Business</option><option value="Government">Government</option></select></div>
                        <div class="form-group-mobile"><label>Sex *</label><select name="sex" required><option value="">Select</option><option value="Male">Male</option><option value="Female">Female</option><option value="Prefer not to say">Prefer not to say</option></select></div>
                        <div class="form-group-mobile"><label>Region of Residence</label><input type="text" name="region_of_residence" placeholder="Optional"></div>
                    </div>
                </div>

                <div class="form-section-mobile">
                    <h3><i class="fas fa-chart-line"></i> Service Satisfaction Ratings *</h3>
                    <?php 
                    $dimensions = [
                        'responsiveness' => 'Responsiveness',
                        'reliability' => 'Reliability (Quality)',
                        'access_facilities' => 'Access & Facilities',
                        'communication' => 'Communication',
                        'costs' => 'Costs',
                        'integrity' => 'Integrity',
                        'assurance' => 'Assurance',
                        'outcome' => 'Outcome'
                    ];
                    $rating_labels = ['5' => 'Very Satisfied', '4' => 'Satisfied', '3' => 'Neutral', '2' => 'Dissatisfied', '1' => 'Very Dissatisfied', '0' => 'N/A'];
                    foreach ($dimensions as $field => $label): ?>
                        <div class="rating-row-mobile">
                            <div class="rating-label-mobile"><i class="fas fa-chart-simple"></i> <?php echo $label; ?></div>
                            <div class="rating-options-mobile">
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <div class="rating-opt-mobile">
                                        <input type="radio" name="<?php echo $field; ?>" value="<?php echo $i; ?>" id="sat_<?php echo $field . $i; ?>" required>
                                        <label for="sat_<?php echo $field . $i; ?>">
                                            <span class="rating-value"><?php echo $i; ?></span>
                                            <span class="rating-label-text"><?php echo $rating_labels[$i]; ?></span>
                                        </label>
                                    </div>
                                <?php endfor; ?>
                                <div class="rating-opt-mobile">
                                    <input type="radio" name="<?php echo $field; ?>" value="0" id="sat_<?php echo $field; ?>_na">
                                    <label for="sat_<?php echo $field; ?>_na">
                                        <span class="rating-value">N/A</span>
                                        <span class="rating-label-text">Not Applicable</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="form-section-mobile">
                    <h3><i class="fas fa-file-contract"></i> Citizen's Charter Questions</h3>
                    <div style="margin-bottom: 16px;">
                        <p style="font-weight: 700; font-size: 0.85rem; margin-bottom: 10px; color: var(--primary-deep);">CC1: Your awareness of Citizen's Charter? *</p>
                        <div class="cc-options-mobile">
                            <div class="cc-opt-mobile"><input type="radio" name="cc1" value="1" id="cc1_1" required><label for="cc1_1">Know & saw CC</label></div>
                            <div class="cc-opt-mobile"><input type="radio" name="cc1" value="2" id="cc1_2"><label for="cc1_2">Know but didn't see</label></div>
                            <div class="cc-opt-mobile"><input type="radio" name="cc1" value="3" id="cc1_3"><label for="cc1_3">Learned here</label></div>
                            <div class="cc-opt-mobile"><input type="radio" name="cc1" value="4" id="cc1_4"><label for="cc1_4">Don't know</label></div>
                        </div>
                    </div>
                    <div id="ccFollowUpMobile" style="display: none;">
                        <div style="margin-bottom: 16px;">
                            <p style="font-weight: 700; font-size: 0.85rem; margin-bottom: 10px;">CC2: Was the CC easy to see?</p>
                            <div class="cc-options-mobile">
                                <div class="cc-opt-mobile"><input type="radio" name="cc2" value="1" id="cc2_1"><label for="cc2_1">Easy to see</label></div>
                                <div class="cc-opt-mobile"><input type="radio" name="cc2" value="2" id="cc2_2"><label for="cc2_2">Somewhat easy</label></div>
                                <div class="cc-opt-mobile"><input type="radio" name="cc2" value="3" id="cc2_3"><label for="cc2_3">Difficult to see</label></div>
                                <div class="cc-opt-mobile"><input type="radio" name="cc2" value="4" id="cc2_4"><label for="cc2_4">Not visible</label></div>
                            </div>
                        </div>
                        <div>
                            <p style="font-weight: 700; font-size: 0.85rem; margin-bottom: 10px;">CC3: How much did the CC help?</p>
                            <div class="cc-options-mobile">
                                <div class="cc-opt-mobile"><input type="radio" name="cc3" value="1" id="cc3_1"><label for="cc3_1">Helped very much</label></div>
                                <div class="cc-opt-mobile"><input type="radio" name="cc3" value="2" id="cc3_2"><label for="cc3_2">Somewhat helped</label></div>
                                <div class="cc-opt-mobile"><input type="radio" name="cc3" value="3" id="cc3_3"><label for="cc3_3">Did not help</label></div>
                                <div class="cc-opt-mobile"><input type="radio" name="cc3" value="4" id="cc3_4"><label for="cc3_4">N/A</label></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section-mobile">
                    <h3><i class="fas fa-comments"></i> Additional Feedback</h3>
                    <div class="form-group-mobile"><label>Commendations</label><textarea name="commendations" rows="2" placeholder="What did we do well?"></textarea></div>
                    <div class="form-group-mobile"><label>Suggestions for Improvement</label><textarea name="suggestions" rows="2" placeholder="How can we improve?"></textarea></div>
                </div>

                <div class="form-section-mobile">
                    <div class="terms-box" style="background: #E6FFFA; padding: 14px; border-radius: 14px; font-size: 0.7rem; border-left: 4px solid var(--accent-teal);">
                        <p><i class="fas fa-check-circle" style="color: var(--accent-teal);"></i> I agree that the provided information will be used by the University for legal purposes.</p>
                        <p style="margin-top: 6px;"><i class="fas fa-user-secret" style="color: var(--accent-teal);"></i> This feedback is submitted anonymously.</p>
                    </div>
                </div>

                <button type="submit" class="btn-view-mobile" style="width: 100%; justify-content: center; padding: 14px; margin-top: 8px;"><i class="fas fa-paper-plane"></i> Submit Satisfaction Feedback</button>
            </form>
        </div>

        <!-- Complaint Tab -->
        <div id="tab-comp" class="mobile-tab-pane">
            <!-- LOGO HEADER FOR COMPLAINT FORM - CORRECTED FILENAMES -->
            <div class="form-logo-header">
                <div class="form-logo-group">
                    <img src="images/bisu-logo.png" alt="BISU Logo" class="form-logo-img" onerror="this.src='https://placehold.co/55x55?text=BISU'">
                    <div class="form-brand-text">
                        <h4>Republic of the Philippines</h4>
                        <h3>BOHOL ISLAND STATE UNIVERSITY</h3>
                        <p>Candijay, 6312, Bohol, Philippines</p>
                        <p style="font-size: 0.6rem; font-style: italic;">Balance | Integrity | Stewardship | Uprightness</p>
                    </div>
                </div>
                <div class="form-badge-group">
                    <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" class="form-badge-img" onerror="this.onerror=null; this.src='https://placehold.co/45x45?text=BP'">
                    <div class="divider-vertical"></div>
                    <img src="images/tuv_logo.png" alt="TÜV Rheinland" class="form-badge-img" onerror="this.onerror=null; this.src='https://placehold.co/45x45?text=TUV'">
                </div>
            </div>

            <form method="POST">
                <input type="hidden" name="submit_complaint" value="1">
                
                <div class="form-section-mobile">
                    <h3><i class="fas fa-user-tie"></i> Person Complained Of</h3>
                    <input type="text" name="complaint_person" required placeholder="Enter full name of person being complained about" style="width: 100%; padding: 14px; border-radius: 14px; border: 1px solid var(--border-light); font-size: 16px;">
                </div>

                <div class="form-section-mobile">
                    <h3><i class="fas fa-id-card"></i> Complainant Details</h3>
                    <div class="form-grid-mobile">
                        <div class="form-group-mobile"><label>Full Name *</label><input type="text" name="complainant_name" required placeholder="Your full name"></div>
                        <div class="form-group-mobile"><label>Address *</label><input type="text" name="address" required placeholder="Your complete address"></div>
                        <div class="form-group-mobile"><label>Sex *</label><select name="sex" required><option value="">Select</option><option value="Male">Male</option><option value="Female">Female</option><option value="Prefer not to say">Prefer not to say</option></select></div>
                        <div class="form-group-mobile"><label>Age *</label><input type="number" name="age" required placeholder="Age"></div>
                        <div class="form-group-mobile"><label>Civil Status *</label><select name="civil_status" required><option value="">Select</option><option value="Single">Single</option><option value="Married">Married</option><option value="Widowed">Widowed</option><option value="Separated">Separated</option></select></div>
                        <div class="form-group-mobile"><label>Contact Details *</label><input type="text" name="contact_details" required placeholder="Phone number or email"></div>
                    </div>
                </div>

                <div class="form-section-mobile">
                    <h3><i class="fas fa-exclamation-triangle"></i> Incident Details</h3>
                    <div class="form-grid-mobile">
                        <div class="form-group-mobile"><label>Date of Incident *</label><input type="date" name="date_of_incident" required value="<?php echo date('Y-m-d'); ?>"></div>
                        <div class="form-group-mobile"><label>Time of Incident *</label><input type="time" name="time_of_incident" required value="<?php echo date('H:i'); ?>"></div>
                        <div class="form-group-mobile"><label>Place of Incident *</label><select name="place_of_incident" required><option value="">Select Office/Unit</option><?php foreach ($offices as $o): ?><option value="<?php echo htmlspecialchars($o['office_name']); ?>"><?php echo htmlspecialchars($o['office_name']); ?></option><?php endforeach; ?></select></div>
                        <div class="form-group-mobile"><label>Act/s Complained *</label><textarea name="act_complained" required rows="3" placeholder="Describe the specific acts or details of your complaint"></textarea></div>
                        <div class="form-group-mobile"><label>Narrative Report *</label><textarea name="narrative_report" required rows="4" placeholder="Provide a detailed narrative of what happened"></textarea></div>
                        <div class="form-group-mobile"><label>Proof/Evidence</label><textarea name="proof_evidence" rows="2" placeholder="List any evidence, documents, or witnesses"></textarea></div>
                        <div class="form-group-mobile"><label>Expected Outcome *</label><textarea name="expected_outcome" required rows="2" placeholder="What outcome do you expect?"></textarea></div>
                    </div>
                </div>

                <div class="form-section-mobile">
                    <div class="terms-box" style="background: #E6FFFA; padding: 14px; border-radius: 14px; font-size: 0.7rem; border-left: 4px solid var(--accent-teal);">
                        <p><i class="fas fa-check-circle" style="color: var(--accent-teal);"></i> I bind myself to stand on the truth of this complaint as a COMPLAINANT.</p>
                        <p style="margin-top: 6px;"><i class="fas fa-check-circle" style="color: var(--accent-teal);"></i> I agree that the provided information will be used by the University for legal purposes.</p>
                        <p style="margin-top: 6px;"><i class="fas fa-user-secret" style="color: var(--accent-teal);"></i> This complaint is submitted anonymously by default.</p>
                    </div>
                </div>

                <button type="submit" class="btn-view-mobile" style="width: 100%; justify-content: center; padding: 14px; margin-top: 8px;"><i class="fas fa-paper-plane"></i> Submit Complaint</button>
            </form>
        </div>

        <!-- History Tab -->
        <div id="tab-history" class="mobile-tab-pane">
            <div class="search-mobile"><input type="text" id="searchHistoryMobile" placeholder="Search your feedback..."></div>
            
            <?php if (empty($all_feedback_history) && $total_feedback_count == 0): ?>
                <div style="text-align: center; padding: 2rem; color: var(--text-muted);"><i class="fas fa-inbox" style="font-size: 2rem; opacity: 0.5;"></i><p>No submissions found</p></div>
            <?php else: ?>
                <div class="history-card-list" id="historyListMobile">
                    <?php foreach ($all_feedback_history as $fb): ?>
                        <div class="history-card" data-search="<?php echo strtolower($fb['feedback_type'] . ' ' . $fb['location']); ?>">
                            <div class="history-card-header">
                                <span class="history-id">#<?php echo str_pad($fb['id'], 4, '0', STR_PAD_LEFT); ?></span>
                                <span class="type-badge-mobile type-<?php echo $fb['feedback_type']; ?>"><?php echo ucfirst($fb['feedback_type']); ?></span>
                            </div>
                            <div class="history-card-detail"><i class="fas fa-calendar"></i> <?php echo $fb['submitted_date']; ?> at <?php echo $fb['submitted_time']; ?></div>
                            <div class="history-card-detail"><i class="fas fa-location-dot"></i> <?php echo htmlspecialchars($fb['location'] ?? 'N/A'); ?></div>
                            <?php if ($fb['feedback_type'] == 'satisfaction' && $fb['avg_rating'] > 0): ?>
                                <div class="history-card-rating"><i class="fas fa-star" style="color: #F59E0B;"></i> Rating: <?php echo number_format($fb['avg_rating'], 1); ?> / 5</div>
                            <?php endif; ?>
                            <div class="history-card-action"><a href="view_feedback.php?id=<?php echo $fb['id']; ?>" class="btn-view-mobile"><i class="fas fa-eye"></i> View Details</a></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- PAGINATION -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination-mobile">
                        <?php if ($current_page > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['history_page' => $current_page - 1])); ?>" class="page-link"><i class="fas fa-chevron-left"></i> Prev</a>
                        <?php else: ?>
                            <span class="disabled"><i class="fas fa-chevron-left"></i> Prev</span>
                        <?php endif; ?>
                        
                        <?php
                        $start_page = max(1, $current_page - 2);
                        $end_page = min($total_pages, $current_page + 2);
                        if ($start_page > 1) {
                            echo '<a href="?' . http_build_query(array_merge($_GET, ['history_page' => 1])) . '">1</a>';
                            if ($start_page > 2) echo '<span>...</span>';
                        }
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['history_page' => $i])); ?>" class="page-link <?php echo $i == $current_page ? 'active-page' : ''; ?>"><?php echo $i; ?></a>
                        <?php endfor;
                        if ($end_page < $total_pages):
                            if ($end_page < $total_pages - 1) echo '<span>...</span>';
                            echo '<a href="?' . http_build_query(array_merge($_GET, ['history_page' => $total_pages])) . '">' . $total_pages . '</a>';
                        endif;
                        ?>
                        
                        <?php if ($current_page < $total_pages): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['history_page' => $current_page + 1])); ?>" class="page-link">Next <i class="fas fa-chevron-right"></i></a>
                        <?php else: ?>
                            <span class="disabled">Next <i class="fas fa-chevron-right"></i></span>
                        <?php endif; ?>
                    </div>
                    <div class="pagination-info">
                        Showing <?php echo (($current_page - 1) * $items_per_page) + 1; ?> to <?php echo min($current_page * $items_per_page, $total_feedback_count); ?> of <?php echo $total_feedback_count; ?> entries
                    </div>
                <?php elseif ($total_feedback_count > 0): ?>
                    <div class="pagination-info">
                        Showing <?php echo $total_feedback_count; ?> entries
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Chart -->
            <div class="chart-container-mobile">
                <h4 style="font-size: 0.9rem; margin-bottom: 12px;"><i class="fas fa-chart-line"></i> Monthly Trend - <?php echo $selected_year; ?></h4>
                <canvas id="trendChartMobile"></canvas>
            </div>
        </div>
    </div>

    <!-- Recent Activity -->
    <div style="background: white; border-radius: 20px; padding: 16px; margin-top: 8px; border: 1px solid var(--border-light);">
        <h4 style="font-size: 0.9rem; margin-bottom: 12px;"><i class="fas fa-clock"></i> Recent Activity</h4>
        <?php if (empty($recent_activity)): ?>
            <p style="color: var(--text-muted); font-size: 0.75rem; text-align: center;">No recent activity</p>
        <?php else: ?>
            <div class="activity-list">
                <?php foreach ($recent_activity as $activity): ?>
                    <div class="timeline-item-mobile">
                        <div class="timeline-icon-mobile <?php echo $activity['feedback_type']; ?>"><i class="fas fa-<?php echo $activity['feedback_type'] === 'satisfaction' ? 'star' : 'exclamation-triangle'; ?>"></i></div>
                        <div class="timeline-content-mobile">
                            <p><?php echo $activity['action']; ?> at <strong><?php echo htmlspecialchars($activity['location']); ?></strong></p>
                            <small><?php echo date('M d, Y h:i A', strtotime($activity['created_at'])); ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<!-- Bottom Navigation -->
<nav class="bottom-nav">
    <div class="bottom-nav-items">
        <a href="index.php" class="bottom-nav-item"><i class="fas fa-home"></i><span>Home</span></a>
        <a href="user_dashboard.php" class="bottom-nav-item active"><i class="fas fa-chalkboard-user"></i><span>Dashboard</span></a>
        <a href="logout.php" class="bottom-nav-item"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
    </div>
</nav>

<!-- Footer -->
<footer class="mobile-footer">
    <i class="fas fa-university fa-2x" style="color: var(--accent-teal);"></i>
    <p>BISU Candijay - Customer Satisfaction Feedback System</p>
    <p>© <?php echo date('Y'); ?> All rights reserved.</p>
</footer>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
AOS.init({ duration: 600, once: true });

// Drawer functions
function toggleDrawer() {
    const overlay = document.getElementById('drawerOverlay');
    const drawer = document.getElementById('drawerMenu');
    overlay.classList.toggle('active');
    drawer.classList.toggle('active');
    document.body.style.overflow = overlay.classList.contains('active') ? 'hidden' : '';
}

// Mobile Tabs
const tabBtns = document.querySelectorAll('.mobile-tab-btn');
const panes = document.querySelectorAll('.mobile-tab-pane');
tabBtns.forEach(btn => {
    btn.addEventListener('click', () => {
        const tabId = btn.getAttribute('data-tab');
        tabBtns.forEach(b => b.classList.remove('active'));
        panes.forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById(`tab-${tabId}`).classList.add('active');
    });
});

// CC Follow-up toggle
const ccRadios = document.querySelectorAll('input[name="cc1"]');
const ccFollowUp = document.getElementById('ccFollowUpMobile');
function toggleCC() {
    const selected = document.querySelector('input[name="cc1"]:checked');
    ccFollowUp.style.display = (selected && selected.value !== '4') ? 'block' : 'none';
}
ccRadios.forEach(r => r.addEventListener('change', toggleCC));
toggleCC();

// Search history
const searchInput = document.getElementById('searchHistoryMobile');
if (searchInput) {
    searchInput.addEventListener('keyup', function() {
        const term = this.value.toLowerCase();
        document.querySelectorAll('.history-card').forEach(card => {
            const searchText = card.getAttribute('data-search') || '';
            card.style.display = searchText.includes(term) || card.innerText.toLowerCase().includes(term) ? '' : 'none';
        });
    });
}

// Chart
new Chart(document.getElementById('trendChartMobile').getContext('2d'), {
    type: 'line',
    data: {
        labels: <?php echo $trend_labels; ?>,
        datasets: [
            { label: 'Satisfaction', data: <?php echo $trend_satisfaction; ?>, borderColor: '#10B981', backgroundColor: 'rgba(16,185,129,0.05)', borderWidth: 2.5, tension: 0.3, fill: true, pointRadius: 4, pointHoverRadius: 6 },
            { label: 'Complaints', data: <?php echo $trend_complaint; ?>, borderColor: '#EF4444', backgroundColor: 'rgba(239,68,68,0.05)', borderWidth: 2.5, tension: 0.3, fill: true, pointRadius: 4, pointHoverRadius: 6 }
        ]
    },
    options: { responsive: true, maintainAspectRatio: true, plugins: { legend: { position: 'top', labels: { font: { size: 11 } } }, tooltip: { mode: 'index', intersect: false } } }
});

// Notification Panel Mobile
const bellMobile = document.getElementById('notificationBellMobile');
const panelMobile = document.getElementById('notificationPanelMobile');
let panelOpen = false;

bellMobile.addEventListener('click', (e) => {
    e.stopPropagation();
    panelOpen = !panelOpen;
    panelMobile.classList.toggle('show', panelOpen);
});
document.addEventListener('click', (e) => {
    if (panelOpen && !panelMobile.contains(e.target) && !bellMobile.contains(e.target)) {
        panelMobile.classList.remove('show');
        panelOpen = false;
    }
});

// Mark all read
document.getElementById('markAllReadBtnMobile')?.addEventListener('click', async () => {
    try {
        await fetch('api/get_notifications.php?action=mark_all_read');
        document.querySelectorAll('.notification-item-mobile').forEach(item => item.classList.remove('unread'));
        document.getElementById('notificationCountMobile').style.display = 'none';
        panelMobile.classList.remove('show');
        panelOpen = false;
    } catch(e) { console.error(e); }
});

// Click notification items
document.querySelectorAll('.notification-item-mobile').forEach(item => {
    item.addEventListener('click', async () => {
        const id = item.dataset.id;
        const link = item.dataset.link;
        if (id) await fetch(`api/get_notifications.php?action=mark_read&id=${id}`);
        if (link && link !== '#') window.location.href = link;
    });
});

// Auto-hide alerts
setTimeout(() => {
    document.querySelectorAll('.alert-mobile').forEach(alert => {
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 500);
    });
}, 5000);
</script>
</body>
</html>