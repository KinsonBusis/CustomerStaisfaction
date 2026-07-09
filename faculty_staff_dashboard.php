<?php
// faculty_staff_dashboard.php - PROFESSIONAL ENHANCED VERSION WITH NOTIFICATIONS
// Modern UI matching director dashboard style with improved visual design

session_start();

require_once 'includes/init.php';
require_once 'includes/auth_functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if (!isFacultyStaff()) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$pdo = getDBConnection();
$user_name = $_SESSION['full_name'] ?? 'Faculty/Staff';
$user_office_id = $_SESSION['office_id'] ?? null;
$user_office_name = $_SESSION['office'] ?? 'Not Assigned';

if (!$user_office_id) {
    echo '<!DOCTYPE html>
    <html>
    <head><title>No Office Assigned</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: "Inter", sans-serif; background: #F4F7FC; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .error-box { background: #FFFFFF; padding: 2rem; border-radius: 28px; text-align: center; max-width: 500px; box-shadow: 0 20px 35px -12px rgba(0,0,0,0.1); border: 1px solid #E2E8F0; }
        .error-box i { font-size: 3rem; color: #E53E3E; margin-bottom: 1rem; }
        .error-box h2 { color: #1E3A5F; margin-bottom: 1rem; font-weight: 700; }
        .error-box p { color: #4A5568; margin-bottom: 1.5rem; }
        .btn { background: #1E3A5F; color: white; padding: 0.75rem 1.5rem; border: none; border-radius: 40px; cursor: pointer; text-decoration: none; display: inline-block; font-weight: 600; transition: all 0.2s; }
        .btn:hover { background: #2B4C6E; transform: translateY(-1px); }
    </style>
    </head>
    <body>
        <div class="error-box">
            <i class="fas fa-building"></i>
            <h2>No Office Assigned</h2>
            <p>Your account is not assigned to any office. Please contact the administrator to assign you to an office.</p>
            <a href="logout.php" class="btn">Logout</a>
        </div>
    </body>
    </html>';
    exit();
}

$month_names_full = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];

$selected_year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) && is_numeric($_GET['month']) && $_GET['month'] > 0 ? (int)$_GET['month'] : null;
$available_years = [];

define('FACULTY_MIN_YEAR', 2025);
define('FACULTY_MAX_YEAR', 2030);

if ($selected_year < FACULTY_MIN_YEAR) $selected_year = FACULTY_MIN_YEAR;
if ($selected_year > FACULTY_MAX_YEAR) $selected_year = FACULTY_MAX_YEAR;

try {
    $year_sql = "SELECT DISTINCT EXTRACT(YEAR FROM f.created_at) as year 
                 FROM feedback f
                 WHERE f.office_id = :office_id AND f.feedback_type = 'satisfaction'
                 ORDER BY year DESC";
    $year_stmt = $pdo->prepare($year_sql);
    $year_stmt->execute([':office_id' => $user_office_id]);
    $available_years = $year_stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($available_years)) $available_years = [date('Y')];
    
    $current_year = date('Y');
    for ($y = $current_year + 1; $y <= FACULTY_MAX_YEAR; $y++) {
        if (!in_array($y, $available_years)) $available_years[] = $y;
    }
    rsort($available_years);
    
    if (!in_array($selected_year, $available_years)) $selected_year = $available_years[0] ?? date('Y');
} catch (Exception $e) {
    $available_years = range(FACULTY_MAX_YEAR, FACULTY_MIN_YEAR);
    rsort($available_years);
    error_log("Error getting available years: " . $e->getMessage());
}

$office_stats = ['total_feedback' => 0, 'satisfaction_count' => 0, 'complaint_count' => 0, 'avg_rating' => 0, 'unique_users' => 0, 'this_month_count' => 0];
$dimension_ratings = ['responsiveness' => 0, 'reliability' => 0, 'access_facilities' => 0, 'communication' => 0, 'costs' => 0, 'integrity' => 0, 'assurance' => 0, 'outcome' => 0, 'total_count' => 0];
$monthly_trend = array_fill(1, 12, 0);
$recent_feedback = [];

try {
    $where_clause = "f.office_id = :office_id AND f.feedback_type = 'satisfaction' AND EXTRACT(YEAR FROM f.created_at) = :year";
    $params = [':office_id' => $user_office_id, ':year' => $selected_year];
    
    if ($selected_month !== null && $selected_month > 0) {
        $where_clause .= " AND EXTRACT(MONTH FROM f.created_at) = :month";
        $params[':month'] = $selected_month;
    }
    
    $sql = "SELECT COUNT(DISTINCT f.id) as total_feedback, COUNT(DISTINCT f.id) as satisfaction_count, 0 as complaint_count, COUNT(DISTINCT f.user_id) as unique_users FROM feedback f WHERE " . $where_clause;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) {
        $office_stats['total_feedback'] = (int)($result['total_feedback'] ?? 0);
        $office_stats['satisfaction_count'] = (int)($result['satisfaction_count'] ?? 0);
        $office_stats['unique_users'] = (int)($result['unique_users'] ?? 0);
    }
    
    $avg_sql = "SELECT AVG((COALESCE(sd.responsiveness,0)+COALESCE(sd.reliability,0)+COALESCE(sd.access_facilities,0)+COALESCE(sd.communication,0)+COALESCE(sd.costs,0)+COALESCE(sd.integrity,0)+COALESCE(sd.assurance,0)+COALESCE(sd.outcome,0))/8.0) as avg_rating
            FROM feedback f INNER JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.feedback_type = 'satisfaction' AND f.office_id = :office_id AND EXTRACT(YEAR FROM f.created_at) = :year";
    $rating_params = [':office_id' => $user_office_id, ':year' => $selected_year];
    if ($selected_month !== null && $selected_month > 0) { $avg_sql .= " AND EXTRACT(MONTH FROM f.created_at) = :month"; $rating_params[':month'] = $selected_month; }
    $stmt = $pdo->prepare($avg_sql); $stmt->execute($rating_params);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $office_stats['avg_rating'] = round($result['avg_rating'] ?? 0, 2);
    
    $sql = "SELECT COUNT(DISTINCT f.id) as this_month_count FROM feedback f WHERE f.office_id = :office_id AND f.feedback_type = 'satisfaction'
            AND EXTRACT(YEAR FROM f.created_at) = EXTRACT(YEAR FROM CURRENT_DATE) AND EXTRACT(MONTH FROM f.created_at) = EXTRACT(MONTH FROM CURRENT_DATE)";
    $stmt = $pdo->prepare($sql); $stmt->execute([':office_id' => $user_office_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $office_stats['this_month_count'] = (int)($result['this_month_count'] ?? 0);
    
    $dim_sql = "SELECT AVG(sd.responsiveness) as responsiveness, AVG(sd.reliability) as reliability, AVG(sd.access_facilities) as access_facilities, AVG(sd.communication) as communication, AVG(sd.costs) as costs, AVG(sd.integrity) as integrity, AVG(sd.assurance) as assurance, AVG(sd.outcome) as outcome, COUNT(*) as total_count
            FROM feedback f INNER JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.feedback_type = 'satisfaction' AND f.office_id = :office_id AND EXTRACT(YEAR FROM f.created_at) = :year";
    $dim_params = [':office_id' => $user_office_id, ':year' => $selected_year];
    if ($selected_month !== null && $selected_month > 0) { $dim_sql .= " AND EXTRACT(MONTH FROM f.created_at) = :month"; $dim_params[':month'] = $selected_month; }
    $stmt = $pdo->prepare($dim_sql); $stmt->execute($dim_params);
    $dim_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $dimension_ratings = ['responsiveness' => round($dim_result['responsiveness'] ?? 0, 2), 'reliability' => round($dim_result['reliability'] ?? 0, 2), 'access_facilities' => round($dim_result['access_facilities'] ?? 0, 2), 'communication' => round($dim_result['communication'] ?? 0, 2), 'costs' => round($dim_result['costs'] ?? 0, 2), 'integrity' => round($dim_result['integrity'] ?? 0, 2), 'assurance' => round($dim_result['assurance'] ?? 0, 2), 'outcome' => round($dim_result['outcome'] ?? 0, 2), 'total_count' => (int)($dim_result['total_count'] ?? 0)];
    
    $monthly_trend = array_fill(1, 12, 0);
    $trend_sql = "SELECT EXTRACT(MONTH FROM f.created_at) as month_num, COUNT(*) as satisfaction_count FROM feedback f INNER JOIN satisfaction_details sd ON f.id = sd.feedback_id WHERE f.feedback_type = 'satisfaction' AND f.office_id = :office_id AND EXTRACT(YEAR FROM f.created_at) = :year GROUP BY EXTRACT(MONTH FROM f.created_at)";
    $stmt = $pdo->prepare($trend_sql); $stmt->execute([':office_id' => $user_office_id, ':year' => $selected_year]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) { $monthly_trend[(int)$row['month_num']] = (int)$row['satisfaction_count']; }
    
    $feedback_sql = "SELECT DISTINCT f.id, f.feedback_type, f.created_at, f.is_anonymous, f.status, f.unit_office, f.date_of_visit, f.services_availed, f.served_by, f.client_type, f.sex, f.region_of_residence, sd.responsiveness, sd.reliability, sd.access_facilities, sd.communication, sd.costs, sd.integrity, sd.assurance, sd.outcome, sd.commendations, sd.suggestions, u.username, u.full_name as user_name, TO_CHAR(f.created_at, 'FMMonth DD, YYYY') as submitted_date, TO_CHAR(f.created_at, 'HH12:MI AM') as submitted_time, COALESCE(o.office_name, f.unit_office, 'N/A') as location
            FROM feedback f LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id LEFT JOIN users u ON f.user_id = u.id LEFT JOIN offices o ON f.office_id = o.id
            WHERE f.office_id = :office_id AND f.feedback_type = 'satisfaction' AND EXTRACT(YEAR FROM f.created_at) = :year";
    $feedback_params = [':office_id' => $user_office_id, ':year' => $selected_year];
    if ($selected_month !== null && $selected_month > 0) { $feedback_sql .= " AND EXTRACT(MONTH FROM f.created_at) = :month"; $feedback_params[':month'] = $selected_month; }
    $feedback_sql .= " ORDER BY f.created_at DESC";
    $stmt = $pdo->prepare($feedback_sql); $stmt->execute($feedback_params);
    $recent_feedback = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($recent_feedback as &$fb) {
        if (isset($fb['is_anonymous']) && ($fb['is_anonymous'] == true || $fb['is_anonymous'] == 't')) {
            $fb['display_name_html'] = '<i class="fas fa-user-secret"></i> Anonymous';
            $fb['display_name'] = 'Anonymous';
        } else {
            $fb['display_name_html'] = '<i class="fas fa-user"></i> ' . htmlspecialchars($fb['user_name'] ?? 'Unknown');
            $fb['display_name'] = $fb['user_name'] ?? 'Unknown';
        }
        $fb['avg_rating'] = (floatval($fb['responsiveness'] ?? 0) + floatval($fb['reliability'] ?? 0) + floatval($fb['access_facilities'] ?? 0) + floatval($fb['communication'] ?? 0) + floatval($fb['costs'] ?? 0) + floatval($fb['integrity'] ?? 0) + floatval($fb['assurance'] ?? 0) + floatval($fb['outcome'] ?? 0)) / 8;
        $fb['avg_rating'] = round($fb['avg_rating'], 1);
        $fb['feedback_type'] = 'satisfaction';
    }
} catch (Exception $e) {
    error_log("Dashboard error: " . $e->getMessage());
    $recent_feedback = [];
}

$satisfaction_rate = ($office_stats['total_feedback'] > 0) ? round(($office_stats['satisfaction_count'] / $office_stats['total_feedback']) * 100, 1) : 0;
$month_names = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$satisfaction_data = [];
for ($i = 1; $i <= 12; $i++) { $satisfaction_data[] = $monthly_trend[$i] ?? 0; }

$report_error = null;
if (isset($_POST['generate_monthly_report'])) {
    $report_month = (int)($_POST['report_month'] ?? date('m'));
    $report_year = (int)($_POST['report_year'] ?? date('Y'));
    $start_date = "$report_year-$report_month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    $month_name = date('F', mktime(0, 0, 0, $report_month, 1));
    
    $sql = "SELECT f.*, sd.*, u.full_name as user_name FROM feedback f JOIN satisfaction_details sd ON f.id = sd.feedback_id LEFT JOIN users u ON f.user_id = u.id WHERE f.office_id = :office_id AND f.feedback_type = 'satisfaction' AND DATE(f.created_at) BETWEEN :start_date AND :end_date";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':office_id' => $user_office_id, ':start_date' => $start_date, ':end_date' => $end_date]);
    $report_feedback = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($report_feedback)) {
        $report_error = "No satisfaction feedback data available for the selected month.";
    } else {
        $total_customers = count($report_feedback);
        $sex = ['M' => 0, 'F' => 0];
        $client_type = ['Citizen' => 0, 'Business' => 0, 'Government' => 0, 'Student' => 0];
        $cc1 = ['1' => 0, '2' => 0, '3' => 0, '4' => 0];
        $cc2 = ['1' => 0, '2' => 0, '3' => 0, '4' => 0, '5' => 0];
        $cc3 = ['1' => 0, '2' => 0, '3' => 0, '4' => 0];
        $dimensions = ['responsiveness' => [], 'reliability' => [], 'access_facilities' => [], 'communication' => [], 'costs' => [], 'integrity' => [], 'assurance' => [], 'outcome' => []];
        $commendations = []; $suggestions = [];
        
        foreach ($report_feedback as $fb) {
            if (isset($fb['sex'])) { if (strtoupper($fb['sex']) == 'MALE' || $fb['sex'] == 'M') $sex['M']++; elseif (strtoupper($fb['sex']) == 'FEMALE' || $fb['sex'] == 'F') $sex['F']++; }
            if (isset($fb['client_type'])) { $ct = strtolower($fb['client_type']); if ($ct == 'citizen') $client_type['Citizen']++; elseif ($ct == 'business') $client_type['Business']++; elseif ($ct == 'government') $client_type['Government']++; elseif ($ct == 'student') $client_type['Student']++; }
            if (isset($fb['cc1']) && $fb['cc1'] >= 1 && $fb['cc1'] <= 4) $cc1[(string)$fb['cc1']]++; 
            if (isset($fb['cc2']) && $fb['cc2'] >= 1 && $fb['cc2'] <= 5) $cc2[(string)$fb['cc2']]++; 
            if (isset($fb['cc3']) && $fb['cc3'] >= 1 && $fb['cc3'] <= 4) $cc3[(string)$fb['cc3']]++; 
            foreach ($dimensions as $dim => $values) { if (isset($fb[$dim]) && $fb[$dim] > 0) $dimensions[$dim][] = (float)$fb[$dim]; }
            if (!empty($fb['commendations'])) $commendations[] = $fb['commendations'];
            if (!empty($fb['suggestions'])) $suggestions[] = $fb['suggestions'];
        }
        
        $dimension_averages = [];
        foreach ($dimensions as $dim => $values) { $dimension_averages[$dim] = !empty($values) ? round(array_sum($values) / count($values), 2) : 0; }
        $all_ratings = array_filter($dimension_averages);
        $overall_mean = !empty($all_ratings) ? round(array_sum($all_ratings) / count($all_ratings), 2) : 0;
        if ($overall_mean >= 4.50) $description = 'Very Satisfactory'; elseif ($overall_mean >= 3.50) $description = 'Satisfactory'; elseif ($overall_mean >= 2.50) $description = 'Moderately Satisfactory'; elseif ($overall_mean >= 1.50) $description = 'Slightly Satisfactory'; else $description = 'Not Satisfactory';
        
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'];
        $base_url = $protocol . $host . '/feedback-system/';
        $image_path = $base_url . 'images/';
        
        // FIXED: Use correct logo filenames
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Monthly Report Card - ' . htmlspecialchars($user_office_name) . ' - ' . $month_name . ' ' . $report_year . '</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { font-family: "Arial", "Helvetica", sans-serif; background: white; padding: 20px; }
            .report-container { max-width: 1280px; margin: 0 auto; background: white; }
            .header { background: white; padding: 10px 0px 20px 0px; margin-bottom: 15px; }
            .logo-row { display: flex; align-items: center; justify-content: space-between; width: 100%; }
            .left-section { display: flex; align-items: center; gap: 15px; }
            .bisu-logo { width: 80px; height: auto; object-fit: contain; }
            .text-info { text-align: left; font-family: Arial, Helvetica, sans-serif; color: #000; }
            .republic { font-size: 11px; margin-bottom: 2px; }
            .university { font-size: 16px; font-weight: bold; margin-bottom: 2px; }
            .address { font-size: 11px; margin-bottom: 2px; }
            .office-line { font-size: 11px; margin-bottom: 6px; }
            .office-line .underline-blank { display: inline-block; min-width: 250px; border-bottom: 1px solid #000; padding-bottom: 1px; text-align: left; }
            .motto { font-size: 11px; font-style: italic; }
            .right-logos { display: flex; align-items: center; gap: 15px; }
            .bp-logo { width: 70px; height: auto; object-fit: contain; }
            .tuv-logo { width: 110px; height: auto; object-fit: contain; }
            .report-title { text-align: center; margin: 20px 0 10px 0; }
            .report-title h2 { font-size: 14px; font-weight: bold; text-decoration: underline; }
            .report-title p { font-size: 11px; margin-top: 5px; }
            .section-title { font-size: 12px; font-weight: bold; margin: 15px 0 10px 0; text-decoration: underline; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 15px; font-size: 10px; }
            th, td { border: 1px solid #000; padding: 6px 4px; text-align: center; vertical-align: top; }
            th { background-color: #f0f0f0; font-weight: bold; }
            .text-left { text-align: left; }
            .footer { margin-top: 20px; font-size: 9px; text-align: center; border-top: 1px solid #ccc; padding-top: 10px; }
            .no-print { text-align: center; margin: 20px auto; padding: 15px; background: #f0f0f0; border-radius: 8px; max-width: 400px; }
            .no-print button { background: #6E1A2F; color: white; border: none; padding: 8px 20px; margin: 0 8px; border-radius: 5px; cursor: pointer; font-size: 12px; }
            .no-print button:hover { background: #4F1323; }
            @media print { .no-print { display: none; } body { padding: 0; margin: 0; } @page { size: landscape; margin: 0.5cm; } }
        </style></head><body>
        <div class="report-container">
            <div class="header">
                <div class="logo-row">
                    <div class="left-section">
                        <img src="' . $image_path . 'bisu-logo.png" alt="BISU Logo" class="bisu-logo">
                        <div class="text-info">
                            <div class="republic">Republic of the Philippines</div>
                            <div class="university">BOHOL ISLAND STATE UNIVERSITY</div>
                            <div class="address">Candijay, 6312, Bohol, Philippines</div>
                            <div class="office-line">Office of the <span class="underline-blank">' . htmlspecialchars($user_office_name) . '</span></div>
                            <div class="motto">Balance | Integrity | Stewardship | Uprightness</div>
                        </div>
                    </div>
                    <div class="right-logos">
                        <!-- FIXED: Use bagong_pilipinas.png -->
                        <img src="' . $image_path . 'bagong_pilipinas.png" alt="Bagong Pilipinas" class="bp-logo">
                        <!-- FIXED: Use tuv_logo.png -->
                        <img src="' . $image_path . 'tuv_logo.png" alt="TUV Rheinland Certified" class="tuv-logo">
                    </div>
                </div>
            </div>
            <div class="report-title"><h2>MONTHLY REPORT CARD</h2><p>Office Concerned : ' . htmlspecialchars($user_office_name) . '<br>Month : ' . $month_name . ' ' . $report_year . '</p></div>
            <div class="section-title">A. Citizen\'s Charter Summary Result</div>
            <div style="overflow-x:auto;"><table><thead><tr><th rowspan="2">Number of Customers (f)</th><th colspan="2">Sex</th><th colspan="4">Client Type</th><th colspan="4">CC1</th><th colspan="5">CC2</th><th colspan="4">CC3</th></tr></thead><tbody><tr><td><strong>' . $total_customers . '</strong></td><td>' . $sex['M'] . '</td><td>' . $sex['F'] . '</td><td>' . $client_type['Citizen'] . '</td><td>' . $client_type['Business'] . '</td><td>' . $client_type['Government'] . '</td><td>' . $client_type['Student'] . '</td><td>' . $cc1['1'] . '</td><td>' . $cc1['2'] . '</td><td>' . $cc1['3'] . '</td><td>' . $cc1['4'] . '</td><td>' . $cc2['1'] . '</td><td>' . $cc2['2'] . '</td><td>' . $cc2['3'] . '</td><td>' . $cc2['4'] . '</td><td>' . $cc2['5'] . '</td><td>' . $cc3['1'] . '</td><td>' . $cc3['2'] . '</td><td>' . $cc3['3'] . '</td><td>' . $cc3['4'] . '</td></tr></tbody></table></div>
            <div class="section-title">B. CSF Monthly Rating</div>
            <div style="overflow-x:auto;"><table><thead><tr><th>Number of Customers (f)</th><th>Responsiveness</th><th>Reliability (Quality)</th><th>Access & Facilities</th><th>Communication</th><th>Costs</th><th>Integrity</th><th>Assurance</th><th>Outcome</th><th>Mean Satisfaction</th><th>Description</th></tr></thead><tbody><tr><td><strong>' . $total_customers . '</strong></td><td>' . number_format($dimension_averages['responsiveness'], 2) . '</td><td>' . number_format($dimension_averages['reliability'], 2) . '</td><td>' . number_format($dimension_averages['access_facilities'], 2) . '</td><td>' . number_format($dimension_averages['communication'], 2) . '</td><td>' . number_format($dimension_averages['costs'], 2) . '</td><td>' . number_format($dimension_averages['integrity'], 2) . '</td><td>' . number_format($dimension_averages['assurance'], 2) . '</td><td>' . number_format($dimension_averages['outcome'], 2) . '</td><td><strong>' . number_format($overall_mean, 2) . '</strong></td><td>' . $description . '</td></tr></tbody></table></div>
            <div class="section-title">C. CSF Monthly Commendations and Suggestions</div>
            <div style="overflow-x:auto;"><table><thead><tr><th>Office</th><th>Commendations</th><th>Detail of Suggestions</th><th>Root Cause</th><th>Action Plan</th><th>Target of Implementation</th><th>Status of Implementation</th><th>Not Implemented (Open)</th></tr></thead><tbody>';
        if (!empty($commendations) || !empty($suggestions)) {
            $max_rows = max(count($commendations), count($suggestions), 1);
            for ($i = 0; $i < $max_rows; $i++) {
                $html .= '<tr><td>' . htmlspecialchars($user_office_name) . '</td><td class="text-left">' . (!empty($commendations[$i]) ? nl2br(htmlspecialchars($commendations[$i])) : '&mdash;') . '</td><td class="text-left">' . (!empty($suggestions[$i]) ? nl2br(htmlspecialchars($suggestions[$i])) : 'None') . '</td><td class="text-left">None</td><td class="text-left">None</td><td class="text-left">None</td><td class="text-left">On-going / To be Implemented (Closed)</td><td class="text-left">Not Implemented (Open)</td></tr>';
            }
        } else {
            $html .= '<tr><td>' . htmlspecialchars($user_office_name) . '</td><td class="text-left">&mdash;</td><td class="text-left">None</td><td class="text-left">None</td><td class="text-left">None</td><td class="text-left">None</td><td class="text-left">On-going / To be Implemented (Closed)</td><td class="text-left">Not Implemented (Open)</td></tr>';
        }
        $html .= '</tbody></table></div><div class="footer">F-AQA-CSF-001 | Rev. 3 | 09/09/25 | Page 1 of 1</div></div><div class="no-print"><button onclick="window.print();"><i class="fas fa-print"></i> Print / Save as PDF (Landscape)</button><button onclick="window.close();"><i class="fas fa-times"></i> Close</button></div><script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script></body></html>';
        
        header('Content-Type: text/html');
        header('Content-Disposition: attachment; filename="Monthly_Report_Card_' . preg_replace('/[^a-zA-Z0-9]/', '_', $user_office_name) . '_' . $report_year . '_' . str_pad($report_month, 2, '0', STR_PAD_LEFT) . '.html"');
        echo $html;
        exit();
    }
}

$page = isset($_GET['feedback_page']) ? max(1, (int)$_GET['feedback_page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;
$total_feedback_records = count($recent_feedback);
$total_pages = ceil($total_feedback_records / $per_page);
$paginated_feedback = array_slice($recent_feedback, $offset, $per_page);

$query_params = ['year' => $selected_year];
if ($selected_month !== null && $selected_month > 0) { $query_params['month'] = $selected_month; }
$base_query_string = http_build_query($query_params);
$all_years = range(FACULTY_MAX_YEAR, FACULTY_MIN_YEAR);
$display_period = $selected_month !== null && $selected_month > 0 ? $month_names_full[$selected_month] . ' ' . $selected_year : (string)$selected_year;
$user_avatar = strtoupper(substr($user_name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Office Dashboard | <?php echo htmlspecialchars($user_office_name); ?></title>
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

        /* Sidebar */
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

        /* Main Content */
        .main-content { margin-left: 280px; min-height: 100vh; background: var(--bg-main); }

        /* Top Bar */
        .top-bar { position: sticky; top: 0; z-index: 990; background: rgba(255,255,255,0.96); backdrop-filter: blur(8px); border-bottom: 1px solid var(--border-light); padding: 0.75rem 2rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
        .mobile-toggle { display: none; background: none; border: none; font-size: 1.4rem; color: var(--primary-deep); cursor: pointer; }
        .search-bar { display: flex; align-items: center; background: #F8FAFE; padding: 0.5rem 1rem; border-radius: 40px; gap: 10px; width: 260px; border: 1px solid var(--border-light); }
        .search-bar i { color: var(--text-muted); }
        .search-bar input { background: transparent; border: none; outline: none; font-size: 0.85rem; width: 100%; font-family: 'Inter', sans-serif; }
        
        /* Notification System Styles */
        .notification-icon { position: relative; cursor: pointer; transition: var(--transition); }
        .notification-icon i { font-size: 1.3rem; color: var(--text-secondary); }
        .notification-icon:hover i { color: var(--accent-teal); }
        .notification-badge { position: absolute; top: -8px; right: -10px; background: var(--accent-red); color: white; font-size: 0.6rem; font-weight: 700; padding: 2px 6px; border-radius: 30px; min-width: 18px; text-align: center; }
        .notification-badge.pulse { animation: pulse-ring 1.5s infinite; }
        @keyframes pulse-ring { 0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.5); } 70% { box-shadow: 0 0 0 8px rgba(239, 68, 68, 0); } 100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); } }
        .notification-panel { position: absolute; top: 55px; right: 20px; width: 380px; max-height: 480px; background: var(--primary-card); border-radius: 20px; box-shadow: var(--shadow-hover); border: 1px solid var(--border-light); z-index: 1000; display: none; overflow: hidden; animation: slideDown 0.2s ease; }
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
        .toast-container { position: fixed; bottom: 20px; right: 20px; z-index: 1100; }
        .toast { background: var(--primary-card); border-radius: 12px; padding: 12px 20px; margin-top: 10px; box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12); border-left: 4px solid var(--accent-teal); animation: slideInRight 0.3s ease; display: flex; align-items: center; gap: 12px; font-size: 0.85rem; }
        .toast.success { border-left-color: #10B981; }
        .toast.error { border-left-color: #EF4444; }
        .toast.warning { border-left-color: #EAB308; }
        @keyframes slideInRight { from { opacity: 0; transform: translateX(100%); } to { opacity: 1; transform: translateX(0); } }
        
        .top-actions { display: flex; align-items: center; gap: 1.2rem; }
        .user-profile { display: flex; align-items: center; gap: 0.8rem; background: #F1F5F9; padding: 0.3rem 0.8rem 0.3rem 0.5rem; border-radius: 50px; cursor: pointer; transition: var(--transition); }
        .user-profile:hover { background: #E9EEF4; }
        .user-profile-avatar { width: 36px; height: 36px; background: linear-gradient(135deg, var(--accent-teal), #2C7A7B); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; color: white; }

        .content-container { padding: 1.8rem 2rem; max-width: 1600px; margin: 0 auto; }

        /* Welcome Card */
        .welcome-card { background: var(--primary-card); border-radius: 28px; padding: 1.5rem 2rem; margin-bottom: 2rem; box-shadow: var(--shadow-sm); border: 1px solid var(--border-light); display: flex; align-items: center; gap: 1.5rem; flex-wrap: wrap; }
        .welcome-avatar { width: 70px; height: 70px; background: linear-gradient(145deg, #E6FFFA, #CCFBF1); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: var(--accent-teal); }
        .welcome-text h2 { font-size: 1.5rem; font-weight: 700; margin-bottom: 0.3rem; color: var(--primary-deep); }
        .welcome-text p { font-size: 0.8rem; color: var(--text-muted); }
        .role-badge { display: inline-flex; align-items: center; gap: 0.5rem; background: #EFF6FF; padding: 0.25rem 1rem; border-radius: 40px; font-size: 0.75rem; color: var(--accent-teal); font-weight: 600; margin-top: 0.5rem; }
        .office-stats { display: flex; gap: 1rem; margin-top: 0.6rem; flex-wrap: wrap; }
        .office-stats small { display: inline-flex; align-items: center; gap: 0.4rem; background: #F8FAFC; padding: 0.2rem 0.8rem; border-radius: 30px; font-size: 0.7rem; color: var(--text-secondary); }

        /* Stats Grid */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; border: 1px solid var(--border-light); transition: var(--transition); box-shadow: var(--shadow-sm); }
        .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: rgba(13,148,136,0.2); }
        .stat-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
        .stat-icon { width: 48px; height: 48px; border-radius: 24px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
        .stat-icon.blue { background: #EFF6FF; color: var(--accent-blue); }
        .stat-icon.green { background: #E6F7EC; color: var(--success-emerald); }
        .stat-icon.orange { background: #FEFCE8; color: var(--accent-gold); }
        .stat-icon.purple { background: #F3E8FF; color: var(--accent-purple); }
        .stat-icon.teal { background: var(--accent-teal-light); color: var(--accent-teal); }
        .stat-value { font-size: 2rem; font-weight: 800; letter-spacing: -1px; color: var(--primary-deep); margin-bottom: 0.2rem; }
        .stat-label { font-size: 0.75rem; font-weight: 500; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.3px; }
        .stat-period-note { font-size: 0.7rem; color: var(--accent-teal); margin-top: 0.5rem; display: inline-block; background: var(--accent-teal-light); padding: 0.2rem 0.6rem; border-radius: 20px; }
        .rating-stars-display { display: inline-flex; align-items: center; gap: 2px; margin-left: 8px; }

        /* Period Selector */
        .period-selector { background: var(--primary-card); border-radius: 28px; padding: 1rem 1.5rem; margin-bottom: 2rem; border: 1px solid var(--border-light); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; box-shadow: var(--shadow-sm); }
        .selector-group { display: flex; align-items: center; gap: 12px; background: #F8FAFE; padding: 0.5rem 1.2rem; border-radius: 50px; }
        .selector-group label { font-weight: 600; font-size: 0.8rem; color: var(--text-secondary); }
        .selector-group select { padding: 0.5rem 1rem; border-radius: 30px; border: 1px solid var(--border-light); background: white; font-family: 'Inter', sans-serif; font-weight: 500; cursor: pointer; outline: none; }

        /* Cards */
        .chart-card, .dimension-card, .report-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; margin-bottom: 2rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.2rem; }
        .card-header h3 { font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 0.6rem; color: var(--primary-deep); }
        .card-header h3 i { color: var(--accent-teal); }
        .chart-container { height: 320px; position: relative; }

        /* Dimension Grid */
        .dimension-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; }
        .dimension-item { background: #F8FAFE; padding: 0.9rem; border-radius: 20px; transition: var(--transition); }
        .dimension-label { display: flex; justify-content: space-between; margin-bottom: 0.6rem; font-size: 0.75rem; font-weight: 600; color: var(--text-secondary); }
        .dimension-bar { width: 100%; height: 6px; background: #E2E8F0; border-radius: 6px; overflow: hidden; }
        .dimension-fill { height: 100%; background: var(--accent-teal); border-radius: 6px; transition: width 0.6s ease; }

        /* Report Form */
        .report-form { display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end; }
        .form-group { flex: 1; min-width: 150px; }
        .form-group label { display: block; font-size: 0.7rem; font-weight: 600; color: var(--text-muted); margin-bottom: 0.3rem; text-transform: uppercase; }
        .form-group select { width: 100%; padding: 0.65rem 1rem; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 14px; font-size: 0.85rem; color: var(--text-primary); transition: var(--transition); font-family: inherit; }
        .form-group select:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13,148,136,0.1); }

        /* Buttons */
        .btn { padding: 0.4rem 1rem; border-radius: 12px; font-size: 0.7rem; font-weight: 500; cursor: pointer; transition: var(--transition); text-decoration: none; display: inline-flex; align-items: center; gap: 6px; border: none; font-family: inherit; }
        .btn-primary { background: var(--accent-teal); color: white; box-shadow: 0 2px 6px rgba(13,148,136,0.2); }
        .btn-primary:hover { background: #0B7A6F; transform: translateY(-1px); }
        .btn-outline { background: transparent; border: 1px solid var(--accent-teal); color: var(--accent-teal); }
        .btn-outline:hover { background: var(--accent-teal-light); transform: translateY(-1px); }
        .btn-secondary { background: var(--primary-card); border: 1px solid var(--border-light); color: var(--text-secondary); }
        .btn-secondary:hover { background: #F1F5F9; }

        /* Table Styles */
        .report-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
        .report-table th { text-align: left; padding: 0.8rem; background: #F8FAFE; color: var(--primary-deep); font-weight: 700; border-bottom: 1px solid var(--border-light); }
        .report-table td { padding: 0.8rem; border-bottom: 1px solid var(--border-light); color: var(--text-secondary); }
        .report-table tr:hover td { background: #F9FBFE; color: var(--text-primary); }
        .feedback-type-badge { display: inline-flex; align-items: center; gap: 0.3rem; padding: 0.25rem 0.75rem; border-radius: 40px; font-size: 0.7rem; font-weight: 600; background: #E6F7EC; color: var(--success-emerald); }
        .rating-stars { color: var(--accent-gold); letter-spacing: 2px; font-size: 0.7rem; }
        .empty-state { text-align: center; padding: 3rem 2rem; color: var(--text-muted); background: var(--primary-card); border-radius: 28px; border: 1px solid var(--border-light); }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; color: var(--accent-teal); }

        /* Pagination */
        .pagination-container { display: flex; justify-content: center; margin-top: 1rem; gap: 0.5rem; flex-wrap: wrap; align-items: center; }
        .pagination-container .btn.disabled { opacity: 0.5; cursor: not-allowed; pointer-events: none; }

        /* Alert */
        .alert { padding: 1rem 1.5rem; border-radius: 20px; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.8rem; background: var(--primary-card); border-left: 4px solid; box-shadow: var(--shadow-sm); animation: slideIn 0.3s ease-out; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }

        /* Footer */
        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 1.5rem; margin-top: 2rem; border-top: 1px solid var(--border-light); text-align: center; font-size: 0.7rem; color: var(--text-muted); }

        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .mobile-toggle { display: block; }
            .content-container { padding: 1rem; }
            .stats-grid { grid-template-columns: 1fr; }
            .dimension-grid { grid-template-columns: 1fr; }
            .period-selector { flex-direction: column; align-items: stretch; }
            .selector-group { justify-content: space-between; }
            .welcome-card { flex-direction: column; align-items: flex-start; }
            .report-table { font-size: 0.7rem; }
            .report-table th, .report-table td { padding: 0.5rem; }
            .notification-panel { position: fixed; top: 60px; right: 10px; left: 10px; width: auto; max-width: none; }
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
        <div class="search-bar"><i class="fas fa-search"></i><input type="text" id="globalSearch" placeholder="Search feedback..."></div>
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
                <div class="user-profile-avatar"><?php echo $user_avatar; ?></div>
                <span style="font-size:0.85rem; font-weight:500;"><?php echo htmlspecialchars(explode(' ', $user_name)[0]); ?></span>
                <a href="logout.php" style="color: var(--text-muted);"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <div class="content-container">
        <!-- Welcome Card -->
        <div class="welcome-card">
            <div class="welcome-avatar"><i class="fas fa-chalkboard-user"></i></div>
            <div class="welcome-text">
                <h2>Welcome back, <?php echo htmlspecialchars(explode(' ', $user_name)[0]); ?>!</h2>
                <p>Monitor customer satisfaction feedback for your office</p>
                <div><span class="role-badge"><i class="fas fa-building"></i> <?php echo htmlspecialchars($user_office_name); ?></span></div>
                <div class="office-stats">
                    <small><i class="fas fa-file-alt"></i> Total: <?php echo number_format($office_stats['total_feedback']); ?></small>
                    <small><i class="fas fa-star"></i> Satisfaction: <?php echo number_format($office_stats['satisfaction_count']); ?></small>
                    <small><i class="fas fa-users"></i> Unique Users: <?php echo number_format($office_stats['unique_users']); ?></small>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon teal"><i class="fas fa-file-alt"></i></div></div>
                <div class="stat-value"><?php echo number_format($office_stats['total_feedback']); ?></div>
                <div class="stat-label">Total Feedback</div>
                <div class="stat-period-note"><i class="fas fa-calendar-alt"></i> <?php echo $display_period; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon green"><i class="fas fa-smile"></i></div></div>
                <div class="stat-value"><?php echo $satisfaction_rate; ?>%</div>
                <div class="stat-label">Satisfaction Rate</div>
                <div class="stat-period-note"><i class="fas fa-star"></i> <?php echo $office_stats['satisfaction_count']; ?> positive</div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon orange"><i class="fas fa-star-half-alt"></i></div></div>
                <div class="stat-value"><?php echo number_format($office_stats['avg_rating'], 1); ?></div>
                <div class="stat-label">Average Rating</div>
                <div class="rating-stars-display"><?php for ($i=1;$i<=5;$i++) echo '<i class="fas fa-star" style="color: '.($i<=round($office_stats['avg_rating'])?'#F59E0B':'#CBD5E0').'; font-size:0.7rem;"></i>'; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon blue"><i class="fas fa-calendar-week"></i></div></div>
                <div class="stat-value"><?php echo number_format($office_stats['this_month_count']); ?></div>
                <div class="stat-label">This Month</div>
                <div class="stat-period-note"><i class="fas fa-calendar-alt"></i> Current month</div>
            </div>
        </div>

        <!-- Period Selector -->
        <div class="period-selector">
            <form method="GET" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center;">
                <div class="selector-group"><label><i class="fas fa-calendar-alt"></i> Year:</label><select name="year" onchange="this.form.submit()"><?php foreach ($all_years as $year_option): ?><option value="<?php echo $year_option; ?>" <?php echo $selected_year == $year_option ? 'selected' : ''; ?>><?php echo $year_option; ?> <?php echo $year_option == date('Y') ? '(Current)' : ''; ?></option><?php endforeach; ?></select></div>
                <div class="selector-group"><label><i class="fas fa-calendar-month"></i> Month:</label><select name="month" onchange="this.form.submit()"><option value="" <?php echo $selected_month === null ? 'selected' : ''; ?>>All Months</option><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?php echo $m; ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>><?php echo $month_names_full[$m]; ?></option><?php endfor; ?></select></div>
            </form>
        </div>

        <!-- Monthly Trend Chart -->
        <div class="chart-card">
            <div class="card-header">
                <h3><i class="fas fa-chart-line"></i> Monthly Satisfaction Trend - <?php echo $selected_year; ?></h3>
                <span style="font-size:0.7rem; color: var(--text-muted);">Showing <?php echo $display_period; ?></span>
            </div>
            <div class="chart-container">
                <canvas id="trendChart"></canvas>
            </div>
        </div>

        <!-- Satisfaction Dimensions -->
        <div class="dimension-card">
            <div class="card-header">
                <h3><i class="fas fa-star-half-alt"></i> Satisfaction Dimensions</h3>
                <span style="font-size:0.7rem; color: var(--text-muted);">Based on <?php echo $dimension_ratings['total_count']; ?> ratings (<?php echo $display_period; ?>)</span>
            </div>
            <div class="dimension-grid">
                <?php $dim_items = ['responsiveness' => 'Responsiveness', 'reliability' => 'Reliability', 'access_facilities' => 'Access & Facilities', 'communication' => 'Communication', 'costs' => 'Costs', 'integrity' => 'Integrity', 'assurance' => 'Assurance', 'outcome' => 'Outcome']; foreach ($dim_items as $key => $label): $val = $dimension_ratings[$key] ?? 0; ?>
                <div class="dimension-item">
                    <div class="dimension-label"><span><?php echo $label; ?></span><span><?php echo number_format($val, 1); ?>/5</span></div>
                    <div class="dimension-bar"><div class="dimension-fill" style="width: <?php echo ($val/5)*100; ?>%"></div></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Generate Report Card Section -->
        <div id="reportSection" class="report-card">
            <div class="card-header">
                <div>
                    <h3><i class="fas fa-file-alt"></i> Generate Monthly Report Card</h3>
                    <p style="color: var(--text-muted); font-size: 0.75rem; margin-top: 4px;">Create a formatted monthly report card for your office</p>
                </div>
            </div>
            <form method="POST" class="report-form">
                <div class="form-group"><label>Month</label><select name="report_month"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?php echo str_pad($m,2,'0',STR_PAD_LEFT); ?>"><?php echo $month_names_full[$m]; ?></option><?php endfor; ?></select></div>
                <div class="form-group"><label>Year</label><select name="report_year"><?php for ($y = FACULTY_MAX_YEAR; $y >= FACULTY_MIN_YEAR; $y--): ?><option value="<?php echo $y; ?>" <?php echo $y == $selected_year ? 'selected' : ''; ?>><?php echo $y; ?></option><?php endfor; ?></select></div>
                <div class="report-buttons"><button type="submit" name="generate_monthly_report" class="btn btn-primary"><i class="fas fa-download"></i> Generate Report</button></div>
            </form>
            <?php if ($report_error): ?><div class="alert" style="border-left-color: var(--accent-red); margin-top: 1rem;"><i class="fas fa-exclamation-circle" style="color: var(--accent-red);"></i> <?php echo $report_error; ?></div><?php endif; ?>
        </div>

        <!-- Feedback Table Section -->
        <div id="feedbackSection">
            <div class="card-header" style="margin-bottom: 1rem;">
                <h3><i class="fas fa-table-list"></i> Satisfaction Feedback Details</h3>
                <span class="stat-period-note"><?php echo $total_feedback_records; ?> records (Page <?php echo $page; ?> of <?php echo $total_pages ?: 1; ?>)</span>
            </div>
            
            <?php if (empty($paginated_feedback)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>No Satisfaction Feedback Yet</h3>
                    <p>No satisfaction feedback submissions for <?php echo htmlspecialchars($user_office_name); ?> <?php echo $display_period; ?>.</p>
                </div>
            <?php else: ?>
                <div class="report-table-wrapper" style="background: var(--primary-card); border-radius: 28px; overflow-x: auto; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm);">
                    <table class="report-table">
                        <thead>
                            <tr><th>Date</th><th>Type</th><th>From</th><th>Location</th><th>Rating</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paginated_feedback as $fb): ?>
                            <tr class="searchable-row" data-search="<?php echo strtolower($fb['display_name'] . ' ' . ($fb['location'] ?? '') . ' ' . ($fb['commendations'] ?? '')); ?>">
                                <td style="white-space:nowrap;">
                                    <?php echo $fb['submitted_date'] ?? date('M d, Y', strtotime($fb['created_at'])); ?>
                                    <br><small style="color:var(--text-muted);"><?php echo $fb['submitted_time'] ?? date('h:i A', strtotime($fb['created_at'])); ?></small>
                                </td>
                                <td><span class="feedback-type-badge"><i class="fas fa-star"></i> Satisfaction</span></td>
                                <td><?php echo $fb['display_name_html'] ?? 'Unknown'; ?></td>
                                <td><?php echo htmlspecialchars($fb['location'] ?? 'N/A'); ?></td>
                                <td>
                                    <div class="rating-stars"><?php $rating = round($fb['avg_rating'] ?? 0); for ($i=1;$i<=5;$i++): ?><i class="fas fa-star" style="color: <?php echo $i <= $rating ? '#F59E0B' : '#CBD5E0'; ?>;"></i><?php endfor; ?></div>
                                    <small><?php echo number_format($fb['avg_rating'] ?? 0, 1); ?>/5.0</small>
                                    <?php if (!empty($fb['commendations'])): ?><br><small><i class="fas fa-quote-left"></i> <?php echo htmlspecialchars(substr($fb['commendations'], 0, 60)); ?></small><?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($total_pages > 1): ?>
                <div class="pagination-container">
                    <?php if ($page > 1): ?>
                        <a href="?<?php echo $base_query_string; ?>&feedback_page=<?php echo $page - 1; ?>" class="btn btn-outline"><i class="fas fa-chevron-left"></i> Previous</a>
                    <?php else: ?>
                        <span class="btn btn-outline disabled"><i class="fas fa-chevron-left"></i> Previous</span>
                    <?php endif; ?>
                    
                    <?php 
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    if ($start_page > 1) {
                        echo '<a href="?' . $base_query_string . '&feedback_page=1" class="btn btn-outline">1</a>';
                        if ($start_page > 2) echo '<span class="btn btn-outline disabled">...</span>';
                    }
                    for ($i = $start_page; $i <= $end_page; $i++):
                        if ($i == $page): ?>
                            <span class="btn btn-primary" style="background: var(--accent-teal); color: white;"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?<?php echo $base_query_string; ?>&feedback_page=<?php echo $i; ?>" class="btn btn-outline"><?php echo $i; ?></a>
                        <?php endif;
                    endfor;
                    if ($end_page < $total_pages):
                        if ($end_page < $total_pages - 1) echo '<span class="btn btn-outline disabled">...</span>';
                        echo '<a href="?' . $base_query_string . '&feedback_page=' . $total_pages . '" class="btn btn-outline">' . $total_pages . '</a>';
                    endif;
                    ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?<?php echo $base_query_string; ?>&feedback_page=<?php echo $page + 1; ?>" class="btn btn-outline">Next <i class="fas fa-chevron-right"></i></a>
                    <?php else: ?>
                        <span class="btn btn-outline disabled">Next <i class="fas fa-chevron-right"></i></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php if ($selected_year != date('Y') || $selected_month !== null): ?>
            <div style="text-align: right; margin-top: 1rem;">
                <a href="faculty_staff_dashboard.php" class="btn btn-secondary"><i class="fas fa-redo"></i> Reset to Current Period</a>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Period Summary Footer -->
        <div style="text-align: center; margin-top: 1.5rem; padding: 1rem; background: #F1F5F9; border-radius: 24px;">
            <p style="font-size: 0.75rem; color: var(--text-muted);">
                <i class="fas fa-chart-simple"></i> 
                Showing data for <strong><?php echo $display_period; ?></strong> | 
                Total feedback: <strong><?php echo $office_stats['total_feedback']; ?></strong> |
                Average rating: <strong><?php echo number_format($office_stats['avg_rating'], 1); ?>/5.0</strong> |
                Satisfaction rate: <strong><?php echo $satisfaction_rate; ?>%</strong>
            </p>
        </div>
    </div>
</div>

<footer>
    <p><i class="fas fa-university"></i> BISU Candijay - Customer Satisfaction Feedback System | © <?php echo date('Y'); ?> All rights reserved.</p>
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

    // Global search functionality
    const globalSearch = document.getElementById('globalSearch');
    if (globalSearch) {
        globalSearch.addEventListener('keyup', function() {
            const term = this.value.toLowerCase();
            const rows = document.querySelectorAll('.searchable-row');
            rows.forEach(row => {
                const searchText = row.dataset.search || '';
                row.style.display = searchText.includes(term) ? '' : 'none';
            });
        });
    }

    // Trend Chart
    const ctx = document.getElementById('trendChart').getContext('2d');
    const monthLabels = <?php echo json_encode($month_names); ?>;
    const satisfactionData = <?php echo json_encode($satisfaction_data); ?>;
    
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: monthLabels,
            datasets: [{
                label: 'Satisfaction Feedback (<?php echo $selected_year; ?>)',
                data: satisfactionData,
                borderColor: '#0D9488',
                backgroundColor: 'rgba(13,148,136,0.05)',
                borderWidth: 2.5,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#0D9488',
                pointBorderColor: '#FFFFFF',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { labels: { color: '#5A6E85', font: { size: 11 } } },
                tooltip: { callbacks: { label: (ctx) => ctx.dataset.label + ': ' + ctx.raw + ' submissions' } }
            },
            scales: {
                y: { beginAtZero: true, title: { display: true, text: 'Number of Submissions', color: '#8A99B0' }, grid: { color: '#E2E8F0' }, ticks: { color: '#5A6E85', stepSize: 1 } },
                x: { title: { display: true, text: 'Month', color: '#8A99B0' }, grid: { display: false }, ticks: { color: '#5A6E85' } }
            }
        }
    });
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
                setTimeout(() => this.loadNotifications(), 100);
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
            
            this.listContainer.querySelectorAll('.notification-item').forEach(item => {
                item.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const notificationId = item.dataset.id;
                    const link = item.dataset.link;
                    
                    if (notificationId && !item.classList.contains('read')) {
                        this.markAsRead(notificationId);
                        item.classList.remove('unread');
                        item.classList.add('read');
                    }
                    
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
                    if (this.bell) {
                        this.bell.style.animation = 'none';
                        setTimeout(() => { if (this.bell) this.bell.style.animation = ''; }, 10);
                    }
                    setTimeout(() => { if (this.countBadge) this.countBadge.classList.remove('pulse'); }, 1500);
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
            this.pollingInterval = setInterval(() => {
                if (!document.hidden) {
                    this.loadUnreadCount();
                    if (this.isOpen) {
                        this.loadNotifications();
                    }
                }
            }, 15000);
        }
        
        getTypeClass(type) {
            const classes = { 'info': 'info', 'success': 'success', 'danger': 'danger', 'warning': 'warning' };
            return classes[type] || 'info';
        }
        
        getTypeIcon(type) {
            const icons = { 'info': 'fa-bell', 'success': 'fa-check-circle', 'danger': 'fa-exclamation-circle', 'warning': 'fa-exclamation-triangle' };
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
        
        const style = document.createElement('style');
        style.textContent = `
            @keyframes bellRing { 0% { transform: rotate(0); } 25% { transform: rotate(15deg); } 50% { transform: rotate(-15deg); } 75% { transform: rotate(15deg); } 100% { transform: rotate(0); } }
            .notification-icon i { transition: transform 0.3s ease; }
            .notification-icon:hover i { transform: scale(1.1); }
        `;
        document.head.appendChild(style);
    });
})();
</script>
</body>
</html>