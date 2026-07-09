<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/init.php';

if (!isset($_SESSION['user_id']) || $_SESSION['account_type'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$pdo = getDBConnection();
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'submit';
$error = '';
$success = '';

// ============================================
// HELPER FUNCTIONS FOR VALIDATION
// ============================================

/**
 * Check if office has any feedback data for the selected period
 */
function officeHasFeedbackData($pdo, $office_id, $year, $month) {
    try {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $sql = "SELECT COUNT(*) as count FROM feedback f
                WHERE f.office_id = :office_id
                AND DATE(f.created_at) BETWEEN :start_date AND :end_date";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':office_id' => $office_id,
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return ($result && $result['count'] > 0);
    } catch (Exception $e) {
        error_log("Error checking office feedback data: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if CSF Summary Report already submitted for this month
 */
function hasCSFSummarySubmitted($pdo, $user_id, $year, $month) {
    try {
        $sql = "SELECT COUNT(*) as count FROM submitted_reports 
                WHERE submitted_by = :user_id 
                AND report_year = :year 
                AND report_month = :month 
                AND report_type = 'csf_summary'
                AND status != 'rejected'";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':year' => $year,
            ':month' => $month
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return ($result && $result['count'] > 0);
    } catch (Exception $e) {
        error_log("Error checking CSF summary submission: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if Office Card Report already submitted for this office and month
 */
function hasOfficeCardSubmitted($pdo, $user_id, $office_id, $year, $month) {
    try {
        $sql = "SELECT COUNT(*) as count FROM submitted_reports 
                WHERE submitted_by = :user_id 
                AND report_office_id = :office_id
                AND report_year = :year 
                AND report_month = :month 
                AND report_type = 'office_card'
                AND status != 'rejected'";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':office_id' => $office_id,
            ':year' => $year,
            ':month' => $month
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return ($result && $result['count'] > 0);
    } catch (Exception $e) {
        error_log("Error checking office card submission: " . $e->getMessage());
        return false;
    }
}

/**
 * Check if any report exists for this office and period (to prevent multiple submissions from any admin)
 */
function officeHasExistingReport($pdo, $office_id, $year, $month) {
    try {
        $sql = "SELECT COUNT(*) as count FROM submitted_reports 
                WHERE report_office_id = :office_id
                AND report_year = :year 
                AND report_month = :month 
                AND report_type = 'office_card'
                AND status IN ('pending', 'approved')";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':office_id' => $office_id,
            ':year' => $year,
            ':month' => $month
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return ($result && $result['count'] > 0);
    } catch (Exception $e) {
        error_log("Error checking existing office report: " . $e->getMessage());
        return false;
    }
}

/**
 * Get feedback count for an office in a specific period
 */
function getOfficeFeedbackCount($pdo, $office_id, $year, $month) {
    try {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $sql = "SELECT COUNT(*) as count FROM feedback f
                WHERE f.office_id = :office_id
                AND DATE(f.created_at) BETWEEN :start_date AND :end_date";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':office_id' => $office_id,
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result['count'] ?? 0;
    } catch (Exception $e) {
        error_log("Error getting office feedback count: " . $e->getMessage());
        return 0;
    }
}

// Get offices
$offices_for_dropdown = [];
$offices_list = [];
try {
    $stmt = $pdo->query("SELECT id, office_name FROM offices WHERE is_active = true ORDER BY office_name ASC");
    $offices_for_dropdown = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT office_name FROM offices WHERE is_active = true ORDER BY office_name ASC");
    $offices_list = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Error fetching offices: " . $e->getMessage());
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_report'])) {
    
    $report_title = trim($_POST['report_title'] ?? '');
    $report_type = $_POST['report_type'] ?? 'csf_summary';
    $report_month = $_POST['report_month'] ?? date('m');
    $report_year = $_POST['report_year'] ?? date('Y');
    $report_notes = trim($_POST['report_notes'] ?? '');
    $report_office_id = null;
    $report_office_name = null;
    
    if (empty($report_title)) {
        $error = 'Please enter a report title';
    }
    
    // VALIDATION FOR CSF SUMMARY REPORT - Only 1 per month
    if ($report_type === 'csf_summary') {
        if (hasCSFSummarySubmitted($pdo, $_SESSION['user_id'], $report_year, $report_month)) {
            $month_name = date('F Y', mktime(0,0,0,$report_month,1,$report_year));
            $error = 'You have already submitted a CSF Summary Report for ' . $month_name . '. Only one CSF Summary Report is allowed per month.';
        }
    }
    
    // VALIDATION FOR OFFICE CARD REPORT
    if ($report_type === 'office_card') {
        $report_office_name = trim($_POST['report_office'] ?? '');
        if (empty($report_office_name)) {
            $error = 'Please select an office';
        } else {
            $office_stmt = $pdo->prepare("SELECT id FROM offices WHERE office_name = ? AND is_active = true");
            $office_stmt->execute([$report_office_name]);
            $office = $office_stmt->fetch(PDO::FETCH_ASSOC);
            if ($office) {
                $report_office_id = $office['id'];
            } else {
                $error = 'Selected office not found in database';
            }
        }
        
        if (empty($error)) {
            // Check if office has any feedback data
            $feedback_count = getOfficeFeedbackCount($pdo, $report_office_id, $report_year, $report_month);
            if ($feedback_count == 0) {
                $month_name = date('F Y', mktime(0,0,0,$report_month,1,$report_year));
                $error = 'Cannot submit report for ' . htmlspecialchars($report_office_name) . ' - No feedback records found for ' . $month_name . '.';
            }
            
            // Check if report already exists for this office and month (prevent multiple submissions)
            if (empty($error) && officeHasExistingReport($pdo, $report_office_id, $report_year, $report_month)) {
                $month_name = date('F Y', mktime(0,0,0,$report_month,1,$report_year));
                $error = 'A report for ' . htmlspecialchars($report_office_name) . ' has already been submitted for ' . $month_name . '. Multiple reports for the same office and period are not allowed.';
            }
        }
    }
    
    if (empty($error)) {
        try {
            $sql = "INSERT INTO submitted_reports (
                report_title, report_office_id, report_month, report_year, 
                report_notes, submitted_by, status, submitted_at, report_type, created_at
            ) VALUES (
                :title, :office_id, :month, :year,
                :notes, :submitted_by, 'pending', CURRENT_TIMESTAMP, :type, CURRENT_TIMESTAMP
            )";
            
            $stmt = $pdo->prepare($sql);
            $result = $stmt->execute([
                ':title' => $report_title,
                ':office_id' => $report_office_id,
                ':month' => $report_month,
                ':year' => $report_year,
                ':notes' => $report_notes,
                ':submitted_by' => $_SESSION['user_id'],
                ':type' => $report_type
            ]);
            
            if ($result) {
                $report_id = $pdo->lastInsertId();
                $success_message = ($report_type === 'csf_summary') 
                    ? "CSF Summary Report submitted successfully to Director!"
                    : "Office Report Card for " . htmlspecialchars($report_office_name) . " submitted successfully to Director!";
                $success = $success_message;
                
                // Create notifications for directors
                try {
                    $director_stmt = $pdo->query("SELECT id FROM users WHERE account_type = 'director' AND is_active = true");
                    $directors = $director_stmt->fetchAll(PDO::FETCH_COLUMN);
                    
                    if (!empty($directors)) {
                        $notif_stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, link, created_at) 
                            VALUES (?, 'New Report Submitted', ?, 'report_submitted', ?, CURRENT_TIMESTAMP)");
                        
                        $report_type_display = ($report_type == 'csf_summary') ? 'CSF Summary Report' : 'Office Report Card';
                        $office_display = ($report_type == 'office_card' && !empty($report_office_name)) ? " for $report_office_name" : '';
                        $message = "New $report_type_display$office_display: " . $report_title;
                        $link = "director_review_report.php?id=" . $report_id;
                        
                        foreach ($directors as $director_id) {
                            $notif_stmt->execute([$director_id, $message, $link]);
                        }
                    }
                } catch (Exception $e) {
                    error_log("Notification error: " . $e->getMessage());
                }
                
                echo '<script>
                    setTimeout(function() { 
                        window.location.href = "admin_submit_report.php?tab=submissions&success=1"; 
                    }, 2000);
                </script>';
            } else {
                $error = 'Failed to submit report';
            }
            
        } catch (PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
            error_log("Submit report error: " . $e->getMessage());
        }
    }
}

// ============================================
// PAGINATION & FILTERING FOR MY SUBMISSIONS
// ============================================

// Get filter values
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : '';
$filter_office = isset($_GET['filter_office']) ? $_GET['filter_office'] : '';
$filter_year = isset($_GET['filter_year']) ? $_GET['filter_year'] : '';
$filter_month = isset($_GET['filter_month']) ? $_GET['filter_month'] : '';

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$records_per_page = 10;
$offset = ($page - 1) * $records_per_page;

// Build the WHERE clause for filtering
$where_conditions = ["submitted_by = :user_id"];
$params = [':user_id' => $_SESSION['user_id']];

if (!empty($filter_status)) {
    $where_conditions[] = "sr.status = :status";
    $params[':status'] = $filter_status;
}

if (!empty($filter_type)) {
    $where_conditions[] = "sr.report_type = :report_type";
    $params[':report_type'] = $filter_type;
}

if (!empty($filter_office)) {
    if ($filter_office === 'ALL_OFFICES') {
        $where_conditions[] = "sr.report_office_id IS NULL";
    } else {
        $where_conditions[] = "o.office_name = :office_name";
        $params[':office_name'] = $filter_office;
    }
}

if (!empty($filter_year)) {
    $where_conditions[] .= "sr.report_year = :filter_year";
    $params[':filter_year'] = $filter_year;
}

if (!empty($filter_month)) {
    $where_conditions[] .= "sr.report_month = :filter_month";
    $params[':filter_month'] = str_pad($filter_month, 2, '0', STR_PAD_LEFT);
}

$where_clause = implode(" AND ", $where_conditions);

// Get total count for pagination with filters
$total_reports = 0;
try {
    $count_sql = "SELECT COUNT(*) as total FROM submitted_reports sr
                  LEFT JOIN offices o ON sr.report_office_id = o.id
                  WHERE " . $where_clause;
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($params);
    $total_reports = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (Exception $e) {
    error_log("Error counting reports: " . $e->getMessage());
}

$total_pages = ceil($total_reports / $records_per_page);

// Fetch paginated and filtered reports
$my_reports = [];
try {
    $sql = "SELECT sr.*, 
        COALESCE(o.office_name, 'ALL OFFICES') as report_office_name,
        TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
        CASE 
            WHEN sr.report_type = 'csf_summary' THEN 'CSF Summary Report'
            WHEN sr.report_type = 'office_card' THEN 'Office Report Card'
            ELSE 'Unknown'
        END as report_type_display
        FROM submitted_reports sr
        LEFT JOIN offices o ON sr.report_office_id = o.id
        WHERE " . $where_clause . "
        ORDER BY sr.submitted_at DESC
        LIMIT :limit OFFSET :offset";
    
    $stmt = $pdo->prepare($sql);
    
    // Bind all parameters
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    
    $stmt->execute();
    $my_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching reports: " . $e->getMessage());
}

// Calculate filtered counts for stats display
$pending_count = 0;
$approved_count = 0;
$rejected_count = 0;

foreach ($my_reports as $report) {
    switch ($report['status']) {
        case 'pending': $pending_count++; break;
        case 'approved': $approved_count++; break;
        case 'rejected': $rejected_count++; break;
    }
}

// Get available years for filter dropdown
$available_years = [];
try {
    $year_stmt = $pdo->prepare("SELECT DISTINCT report_year FROM submitted_reports WHERE submitted_by = ? ORDER BY report_year DESC");
    $year_stmt->execute([$_SESSION['user_id']]);
    $available_years = $year_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Error fetching years: " . $e->getMessage());
}

$user_name = $_SESSION['full_name'] ?? 'Admin';
$pending_badge_count = $pending_count;

$is_filtered = !empty($filter_status) || !empty($filter_type) || !empty($filter_office) || !empty($filter_year) || !empty($filter_month);

if (isset($_GET['success']) && empty($success)) {
    $success = 'Report submitted successfully!';
}

// Function to build filter URL
function buildFilterUrl($params_to_update = []) {
    $current_params = $_GET;
    foreach ($params_to_update as $key => $value) {
        if ($value === '' || $value === null) {
            unset($current_params[$key]);
        } else {
            $current_params[$key] = $value;
        }
    }
    $current_params['tab'] = 'submissions';
    $current_params['page'] = 1; // Reset to first page when filters change
    return '?' . http_build_query($current_params);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Submit Report | Admin Panel | BISU Candijay</title>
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
        .nav-menu { flex: 1; display: flex; flex-direction: column; gap: 0.4rem; padding: 0 1.2rem; list-style: none; }
        .nav-link { display: flex; align-items: center; gap: 0.9rem; padding: 0.7rem 1rem; border-radius: 14px; color: var(--text-secondary); text-decoration: none; font-weight: 500; font-size: 0.9rem; transition: var(--transition); }
        .nav-link i { width: 24px; font-size: 1.1rem; }
        .nav-link:hover { background: #F1F5F9; color: var(--accent-teal); }
        .nav-link.active { background: var(--accent-teal-light); color: var(--accent-teal); font-weight: 600; border-left: 3px solid var(--accent-teal); }
        .pending-badge-side { background: var(--accent-red); color: white; padding: 2px 8px; border-radius: 30px; font-size: 0.65rem; font-weight: 700; margin-left: auto; }
        .sidebar-footer { padding: 1.5rem; border-top: 1px solid var(--border-light); margin-top: auto; font-size: 0.7rem; color: var(--text-muted); text-align: center; }
        
        .main-content { margin-left: 280px; min-height: 100vh; background: var(--bg-main); }
        
        .top-bar { position: sticky; top: 0; z-index: 990; background: rgba(255,255,255,0.96); backdrop-filter: blur(8px); border-bottom: 1px solid var(--border-light); padding: 0.75rem 2rem; display: flex; align-items: center; justify-content: flex-end; gap: 1rem; }
        .user-profile { display: flex; align-items: center; gap: 0.8rem; background: #F1F5F9; padding: 0.3rem 0.8rem 0.3rem 0.5rem; border-radius: 50px; cursor: pointer; transition: var(--transition); }
        .user-profile:hover { background: #E9EEF4; }
        .user-avatar { width: 38px; height: 38px; background: linear-gradient(135deg, var(--accent-teal), #2C7A7B); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; color: white; }
        
        .container { padding: 1.8rem 2rem; max-width: 1400px; margin: 0 auto; }
        
        .tabs-nav { display: flex; gap: 0.5rem; margin-bottom: 2rem; border-bottom: 1px solid var(--border-light); }
        .tab-btn { background: transparent; border: none; padding: 0.8rem 1.8rem; font-size: 0.9rem; font-weight: 600; color: var(--text-secondary); cursor: pointer; transition: var(--transition); border-radius: 12px 12px 0 0; display: inline-flex; align-items: center; gap: 0.6rem; }
        .tab-btn:hover { color: var(--accent-teal); background: var(--accent-teal-light); }
        .tab-btn.active { color: var(--accent-teal); background: var(--accent-teal-light); position: relative; }
        .tab-btn.active::after { content: ''; position: absolute; bottom: -1px; left: 0; right: 0; height: 2px; background: var(--accent-teal); }
        .tab-pane { display: none; animation: fadeIn 0.3s ease-out; }
        .tab-pane.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem; }
        .stat-card { background: var(--primary-card); border-radius: 24px; padding: 1.4rem; border: 1px solid var(--border-light); text-align: center; transition: var(--transition); box-shadow: var(--shadow-sm); position: relative; overflow: hidden; }
        .stat-card::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 4px; }
        .stat-card.pending::before { background: var(--accent-gold); }
        .stat-card.approved::before { background: var(--success-emerald); }
        .stat-card.rejected::before { background: var(--accent-red); }
        .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); }
        .stat-card h3 { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; color: var(--text-muted); margin-bottom: 0.5rem; }
        .stat-number { font-size: 2.2rem; font-weight: 800; color: var(--primary-deep); }
        
        /* Filter Bar Styles */
        .filter-bar { background: var(--primary-card); border-radius: 20px; padding: 1rem 1.5rem; margin-bottom: 1.5rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .filter-title { display: flex; align-items: center; gap: 0.6rem; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-light); }
        .filter-title i { color: var(--accent-teal); font-size: 1rem; }
        .filter-title h3 { font-size: 0.85rem; font-weight: 700; color: var(--primary-deep); }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; align-items: flex-end; }
        .filter-group { display: flex; flex-direction: column; gap: 0.4rem; }
        .filter-group label { font-size: 0.7rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.3px; }
        .filter-group select, .filter-group input { padding: 0.6rem 0.8rem; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 12px; font-size: 0.8rem; color: var(--text-primary); transition: var(--transition); }
        .filter-group select:focus, .filter-group input:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 2px rgba(13,148,136,0.1); }
        .filter-actions { display: flex; gap: 0.5rem; align-items: center; }
        .btn-filter { background: var(--accent-teal); color: white; padding: 0.6rem 1.2rem; border-radius: 12px; font-size: 0.75rem; font-weight: 600; border: none; cursor: pointer; transition: var(--transition); display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-filter:hover { background: #0B7A6F; transform: translateY(-1px); }
        .btn-filter.reset { background: #F1F5F9; color: var(--text-secondary); }
        .btn-filter.reset:hover { background: #E9EEF4; }
        .active-filters { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 1rem; padding-top: 0.75rem; border-top: 1px solid var(--border-light); }
        .filter-tag { background: var(--accent-teal-light); color: var(--accent-teal); padding: 0.3rem 0.8rem; border-radius: 30px; font-size: 0.7rem; display: inline-flex; align-items: center; gap: 0.5rem; }
        .filter-tag i { cursor: pointer; opacity: 0.7; transition: var(--transition); }
        .filter-tag i:hover { opacity: 1; color: var(--accent-red); }
        
        .alert { padding: 1rem 1.5rem; margin-bottom: 1.5rem; border-radius: 20px; display: flex; align-items: center; gap: 0.8rem; background: var(--primary-card); border-left: 4px solid; box-shadow: var(--shadow-sm); animation: slideIn 0.3s ease-out; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .alert-success { border-left-color: var(--success-emerald); color: var(--success-emerald); }
        .alert-error { border-left-color: var(--accent-red); color: var(--accent-red); }
        
        .form-card { background: var(--primary-card); border-radius: 28px; padding: 1.5rem; margin-bottom: 1.5rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); transition: var(--transition); }
        .form-card:hover { box-shadow: var(--shadow-md); }
        .form-card h2 { color: var(--primary-deep); font-size: 1rem; font-weight: 700; margin-bottom: 1.2rem; display: flex; align-items: center; gap: 0.7rem; padding-bottom: 0.8rem; border-bottom: 2px solid var(--accent-teal); }
        .form-group { margin-bottom: 1.2rem; }
        .form-group label { display: block; margin-bottom: 0.4rem; font-weight: 600; color: var(--text-secondary); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.3px; }
        .form-group label i { color: var(--accent-teal); margin-right: 0.3rem; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 0.8rem 1rem; background: #F8FAFE; border: 1px solid var(--border-light); border-radius: 16px; font-size: 0.85rem; color: var(--text-primary); transition: var(--transition); font-family: inherit; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--accent-teal); box-shadow: 0 0 0 3px rgba(13,148,136,0.1); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; }
        
        .csf-summary-info { background: var(--accent-teal-light); border-radius: 20px; padding: 1.2rem; margin-top: 0.5rem; }
        .offices-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 0.6rem; margin-top: 0.8rem; }
        .office-tag { background: white; padding: 0.5rem 1rem; border-radius: 40px; font-size: 0.75rem; display: flex; align-items: center; gap: 0.5rem; color: var(--text-secondary); border: 1px solid var(--border-light); }
        .office-tag i { color: var(--accent-teal); font-size: 0.7rem; }
        
        .action-bar { display: flex; gap: 1rem; justify-content: flex-end; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--border-light); }
        .btn { padding: 0.7rem 1.5rem; border-radius: 40px; font-size: 0.85rem; font-weight: 600; cursor: pointer; transition: var(--transition); display: inline-flex; align-items: center; gap: 0.6rem; text-decoration: none; border: none; font-family: inherit; }
        .btn-primary { background: var(--accent-teal); color: white; box-shadow: 0 2px 6px rgba(13,148,136,0.2); }
        .btn-primary:hover { background: #0B7A6F; transform: translateY(-1px); box-shadow: 0 6px 12px rgba(13,148,136,0.25); }
        .btn-primary:disabled { background: var(--text-muted); cursor: not-allowed; transform: none; }
        .btn-secondary { background: #F1F5F9; color: var(--text-secondary); }
        .btn-secondary:hover { background: #E9EEF4; transform: translateY(-1px); }
        .btn-view { background: var(--accent-teal-light); color: var(--accent-teal); }
        .btn-view:hover { background: var(--accent-teal); color: white; transform: translateY(-1px); }
        .btn-resubmit { background: #FEFCE8; color: var(--accent-gold); }
        .btn-resubmit:hover { background: var(--accent-gold); color: white; transform: translateY(-1px); }
        .btn-sm { padding: 0.35rem 1rem; font-size: 0.7rem; }
        
        .reports-section { background: var(--primary-card); border-radius: 28px; border: 1px solid var(--border-light); overflow: hidden; box-shadow: var(--shadow-sm); }
        .section-header { background: #F8FAFE; padding: 1rem 1.5rem; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-light); }
        .section-header h2 { font-size: 1rem; font-weight: 700; color: var(--primary-deep); display: flex; align-items: center; gap: 0.6rem; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
        th { background: #F8FAFE; padding: 1rem; text-align: left; color: var(--primary-deep); font-weight: 700; border-bottom: 1px solid var(--border-light); }
        td { padding: 1rem; border-bottom: 1px solid var(--border-light); color: var(--text-secondary); }
        tr:hover td { background: #F9FBFE; color: var(--text-primary); }
        
        .status-badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.25rem 0.8rem; border-radius: 30px; font-size: 0.7rem; font-weight: 600; }
        .status-pending { background: #FEFCE8; color: var(--accent-gold); }
        .status-approved { background: #E6F7EC; color: var(--success-emerald); }
        .status-rejected { background: #FEF2F2; color: var(--accent-red); }
        
        .empty-state { text-align: center; padding: 3rem; color: var(--text-muted); }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; color: var(--accent-teal); }
        .empty-state h3 { margin-bottom: 0.5rem; color: var(--text-primary); }
        
        .info-message { margin-top: 1rem; padding: 0.75rem; background: var(--accent-teal-light); border-radius: 12px; color: var(--accent-teal); font-size: 0.8rem; display: flex; align-items: center; gap: 0.5rem; }
        .warning-message { background: #FEFCE8; color: var(--accent-gold); border-left: 3px solid var(--accent-gold); }
        .error-message-box { background: #FEF2F2; color: var(--accent-red); border-left: 3px solid var(--accent-red); }
        
        /* Pagination Styles - Centered */
        .pagination-container { padding: 1.5rem; border-top: 1px solid var(--border-light); background: #F8FAFE; display: flex; flex-direction: column; align-items: center; gap: 1rem; }
        .pagination-info { font-size: 0.75rem; color: var(--text-muted); text-align: center; }
        .pagination { display: flex; gap: 0.4rem; flex-wrap: wrap; justify-content: center; }
        .page-link { display: inline-flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; padding: 0 0.75rem; border-radius: 10px; background: white; border: 1px solid var(--border-light); color: var(--text-secondary); font-size: 0.8rem; font-weight: 500; text-decoration: none; transition: var(--transition); }
        .page-link:hover { background: var(--accent-teal-light); border-color: var(--accent-teal); color: var(--accent-teal); }
        .page-link.active { background: var(--accent-teal); border-color: var(--accent-teal); color: white; }
        .page-link.disabled { opacity: 0.5; pointer-events: none; background: #F1F5F9; }
        
        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 2rem; margin-top: 2rem; border-top: 1px solid var(--border-light); text-align: center; font-size: 0.7rem; color: var(--text-muted); }
        
        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .container { padding: 1rem; }
            .form-row { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: 1fr; }
            .tabs-nav { flex-direction: column; gap: 0.3rem; }
            .tab-btn { justify-content: center; }
            .filter-grid { grid-template-columns: 1fr; }
            .filter-actions { grid-column: span 1; }
            .pagination-container { flex-direction: column; text-align: center; }
            .pagination { justify-content: center; }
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
        <div class="user-profile">
            <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
            <div class="user-info-text">
                <span class="name"><?php echo htmlspecialchars($user_name); ?></span>
                <span class="role">Administrator</span>
            </div>
            <a href="logout.php" style="color: var(--text-muted);"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>

    <div class="container">
        <div class="tabs-nav">
            <button class="tab-btn <?php echo $active_tab == 'submit' ? 'active' : ''; ?>" onclick="switchTab('submit')">
                <i class="fas fa-paper-plane"></i> Submit Report
            </button>
            <button class="tab-btn <?php echo $active_tab == 'submissions' ? 'active' : ''; ?>" onclick="switchTab('submissions')">
                <i class="fas fa-history"></i> My Submissions
                <?php if ($pending_count > 0): ?>
                    <span class="pending-badge-side" style="position: static; margin-left: 0.5rem; display: inline-block;"><?php echo $pending_count; ?></span>
                <?php endif; ?>
            </button>
        </div>

        <!-- TAB 1: SUBMIT REPORT -->
        <div id="submitTab" class="tab-pane <?php echo $active_tab == 'submit' ? 'active' : ''; ?>">
            <?php if ($error): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <form method="POST" action="" id="reportForm">
                <div class="form-card">
                    <h2><i class="fas fa-file-alt"></i> Report Details</h2>
                    <div class="form-group">
                        <label><i class="fas fa-heading"></i> Report Title <span style="color: var(--accent-red);">*</span></label>
                        <input type="text" id="report_title" name="report_title" required 
                               value="Monthly Customer Satisfaction Report - <?php echo date('F Y'); ?>">
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-chart-pie"></i> Report Type <span style="color: var(--accent-red);">*</span></label>
                        <select id="report_type" name="report_type" required onchange="handleReportTypeChange()">
                            <option value="csf_summary" selected>📊 CSF Summary Report (All Offices)</option>
                            <option value="office_card">📋 Office Report Card (Specific Office)</option>
                        </select>
                    </div>
                    <div id="officeSelectionArea">
                        <div class="csf-summary-info">
                            <div class="offices-grid">
                                <?php foreach ($offices_list as $office): ?>
                                <div class="office-tag"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($office); ?></div>
                                <?php endforeach; ?>
                            </div>
                            <input type="hidden" name="report_office" value="ALL OFFICES">
                        </div>
                        <div class="info-message" id="csfInfoMessage">
                            <i class="fas fa-info-circle"></i> Note: Only one CSF Summary Report can be submitted per month.
                        </div>
                    </div>
                </div>

                <div class="form-card">
                    <h2><i class="fas fa-calendar-alt"></i> Report Period</h2>
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-calendar"></i> Month <span style="color: var(--accent-red);">*</span></label>
                            <select id="report_month" name="report_month" required onchange="handlePeriodChange()">
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo str_pad($m,2,'0',STR_PAD_LEFT); ?>" <?php echo $m == date('m') ? 'selected' : ''; ?>>
                                    <?php echo date('F', mktime(0,0,0,$m,1)); ?>
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-calendar-alt"></i> Year <span style="color: var(--accent-red);">*</span></label>
                            <select id="report_year" name="report_year" required onchange="handlePeriodChange()">
                                <?php for ($y = date('Y') + 1; $y >= 2024; $y--): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y == date('Y') ? 'selected' : ''; ?>><?php echo $y; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-card">
                    <h2><i class="fas fa-pen"></i> Additional Notes</h2>
                    <div class="form-group">
                        <textarea id="report_notes" name="report_notes" rows="4" placeholder="Enter any additional notes for the Director..."></textarea>
                    </div>
                </div>

                <div class="action-bar">
                    <a href="admin_dashboard.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancel</a>
                    <button type="submit" name="submit_report" id="submitBtn" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Submit to Director
                    </button>
                </div>
            </form>
        </div>

        <!-- TAB 2: MY SUBMISSIONS -->
        <div id="submissionsTab" class="tab-pane <?php echo $active_tab == 'submissions' ? 'active' : ''; ?>">
            <div class="stats-grid">
                <div class="stat-card pending"><h3><i class="fas fa-clock"></i> Pending</h3><div class="stat-number"><?php echo $pending_count; ?></div></div>
                <div class="stat-card approved"><h3><i class="fas fa-check-circle"></i> Approved</h3><div class="stat-number"><?php echo $approved_count; ?></div></div>
                <div class="stat-card rejected"><h3><i class="fas fa-times-circle"></i> Disapproved</h3><div class="stat-number"><?php echo $rejected_count; ?></div></div>
            </div>

            <!-- FILTER BAR -->
            <div class="filter-bar">
                <div class="filter-title">
                    <i class="fas fa-filter"></i>
                    <h3>Filter Submissions</h3>
                </div>
                <form method="GET" action="" id="filterForm">
                    <input type="hidden" name="tab" value="submissions">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label><i class="fas fa-flag-checkered"></i> Status</label>
                            <select name="filter_status">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo $filter_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="approved" <?php echo $filter_status == 'approved' ? 'selected' : ''; ?>>Approved</option>
                                <option value="rejected" <?php echo $filter_status == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label><i class="fas fa-chart-pie"></i> Report Type</label>
                            <select name="filter_type">
                                <option value="">All Types</option>
                                <option value="csf_summary" <?php echo $filter_type == 'csf_summary' ? 'selected' : ''; ?>>CSF Summary Report</option>
                                <option value="office_card" <?php echo $filter_type == 'office_card' ? 'selected' : ''; ?>>Office Report Card</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label><i class="fas fa-building"></i> Office</label>
                            <select name="filter_office">
                                <option value="">All Offices</option>
                                <option value="ALL_OFFICES" <?php echo $filter_office == 'ALL_OFFICES' ? 'selected' : ''; ?>>🚀 ALL OFFICES (CSF Summary)</option>
                                <?php foreach ($offices_list as $office): ?>
                                <option value="<?php echo htmlspecialchars($office); ?>" <?php echo $filter_office == $office ? 'selected' : ''; ?>><?php echo htmlspecialchars($office); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label><i class="fas fa-calendar-alt"></i> Year</label>
                            <select name="filter_year">
                                <option value="">All Years</option>
                                <?php foreach ($available_years as $year): ?>
                                <option value="<?php echo $year; ?>" <?php echo $filter_year == $year ? 'selected' : ''; ?>><?php echo $year; ?></option>
                                <?php endforeach; ?>
                                <?php if (empty($available_years)): ?>
                                <option value="<?php echo date('Y'); ?>" <?php echo $filter_year == date('Y') ? 'selected' : ''; ?>><?php echo date('Y'); ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label><i class="fas fa-calendar"></i> Month</label>
                            <select name="filter_month">
                                <option value="">All Months</option>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo str_pad($m,2,'0',STR_PAD_LEFT); ?>" <?php echo $filter_month == str_pad($m,2,'0',STR_PAD_LEFT) ? 'selected' : ''; ?>>
                                    <?php echo date('F', mktime(0,0,0,$m,1)); ?>
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="filter-actions">
                            <button type="submit" class="btn-filter"><i class="fas fa-search"></i> Apply Filters</button>
                            <a href="?tab=submissions" class="btn-filter reset"><i class="fas fa-undo-alt"></i> Reset</a>
                        </div>
                    </div>
                </form>
                
                <?php if ($is_filtered): ?>
                <div class="active-filters">
                    <?php if (!empty($filter_status)): ?>
                    <span class="filter-tag">Status: <?php echo ucfirst($filter_status); ?> <a href="<?php echo buildFilterUrl(['filter_status' => '']); ?>"><i class="fas fa-times-circle"></i></a></span>
                    <?php endif; ?>
                    <?php if (!empty($filter_type)): ?>
                    <span class="filter-tag">Type: <?php echo $filter_type == 'csf_summary' ? 'CSF Summary' : 'Office Card'; ?> <a href="<?php echo buildFilterUrl(['filter_type' => '']); ?>"><i class="fas fa-times-circle"></i></a></span>
                    <?php endif; ?>
                    <?php if (!empty($filter_office)): ?>
                    <span class="filter-tag">Office: <?php echo $filter_office == 'ALL_OFFICES' ? 'ALL OFFICES' : htmlspecialchars($filter_office); ?> <a href="<?php echo buildFilterUrl(['filter_office' => '']); ?>"><i class="fas fa-times-circle"></i></a></span>
                    <?php endif; ?>
                    <?php if (!empty($filter_year)): ?>
                    <span class="filter-tag">Year: <?php echo htmlspecialchars($filter_year); ?> <a href="<?php echo buildFilterUrl(['filter_year' => '']); ?>"><i class="fas fa-times-circle"></i></a></span>
                    <?php endif; ?>
                    <?php if (!empty($filter_month)): ?>
                    <span class="filter-tag">Month: <?php echo date('F', mktime(0,0,0,$filter_month,1)); ?> <a href="<?php echo buildFilterUrl(['filter_month' => '']); ?>"><i class="fas fa-times-circle"></i></a></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="reports-section">
                <div class="section-header">
                    <h2><i class="fas fa-file-alt"></i> My Submissions</h2>
                    <span class="filter-badge" style="background: var(--accent-teal-light); color: var(--accent-teal); padding: 0.3rem 0.8rem; border-radius: 30px; font-size: 0.75rem;">Total: <?php echo $total_reports; ?></span>
                </div>
                <div class="table-container">
                    <?php if (empty($my_reports)): ?>
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <h3>No Reports Found</h3>
                            <?php if ($is_filtered): ?>
                                <p>No reports match your filter criteria. Try adjusting your filters.</p>
                                <a href="?tab=submissions" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-undo-alt"></i> Clear Filters</a>
                            <?php else: ?>
                                <p>You haven't submitted any reports yet.</p>
                                <button class="btn btn-primary" onclick="switchTab('submit')" style="margin-top: 1rem;"><i class="fas fa-plus"></i> Submit Your First Report</button>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <table>
                            <thead>
                                <tr><th>ID</th><th>Title</th><th>Office</th><th>Period</th><th>Status</th><th>Actions</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($my_reports as $report): ?>
                                <tr>
                                    <td><strong>#<?php echo str_pad($report['id'], 4, '0', STR_PAD_LEFT); ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars(substr($report['report_title'], 0, 40)); ?></strong><br><small style="color: var(--text-muted);"><?php echo $report['report_type_display']; ?></small></td>
                                    <td><?php echo htmlspecialchars($report['report_office_name'] ?? 'ALL OFFICES'); ?></td>
                                    <td><?php echo date('F Y', mktime(0,0,0,$report['report_month'],1,$report['report_year'])); ?></td>
                                    <td><span class="status-badge status-<?php echo $report['status']; ?>"><i class="fas fa-<?php echo $report['status'] == 'pending' ? 'clock' : ($report['status'] == 'approved' ? 'check-circle' : 'times-circle'); ?>"></i> <?php echo ucfirst($report['status']); ?></span></td>
                                    <td>
                                        <div class="action-buttons" style="display: flex; gap: 0.5rem;">
                                            <a href="view_report.php?id=<?php echo $report['id']; ?>" class="btn btn-view btn-sm"><i class="fas fa-eye"></i> View</a>
                                            <?php if ($report['status'] == 'rejected'): ?>
                                                <a href="admin_submit_report.php?resubmit=<?php echo $report['id']; ?>&tab=submit" class="btn btn-resubmit btn-sm"><i class="fas fa-redo"></i> Resubmit</a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <!-- Pagination - CENTERED -->
                        <?php if ($total_pages > 1): ?>
                        <div class="pagination-container">
                            <div class="pagination-info">
                                Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $records_per_page, $total_reports); ?> of <?php echo $total_reports; ?> entries
                            </div>
                            <div class="pagination">
                                <?php
                                // Build URL with current filters
                                $base_url = '?tab=submissions';
                                if (!empty($filter_status)) $base_url .= '&filter_status=' . urlencode($filter_status);
                                if (!empty($filter_type)) $base_url .= '&filter_type=' . urlencode($filter_type);
                                if (!empty($filter_office)) $base_url .= '&filter_office=' . urlencode($filter_office);
                                if (!empty($filter_year)) $base_url .= '&filter_year=' . urlencode($filter_year);
                                if (!empty($filter_month)) $base_url .= '&filter_month=' . urlencode($filter_month);
                                ?>
                                <!-- First Page -->
                                <a href="<?php echo $base_url; ?>&page=1" class="page-link <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <i class="fas fa-angle-double-left"></i>
                                </a>
                                
                                <!-- Previous Page -->
                                <a href="<?php echo $base_url; ?>&page=<?php echo $page - 1; ?>" class="page-link <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <i class="fas fa-angle-left"></i>
                                </a>
                                
                                <!-- Page Numbers -->
                                <?php
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $page + 2);
                                
                                if ($start_page > 1) {
                                    echo '<a href="' . $base_url . '&page=1" class="page-link">1</a>';
                                    if ($start_page > 2) echo '<span class="page-link disabled">...</span>';
                                }
                                
                                for ($i = $start_page; $i <= $end_page; $i++) {
                                    $active_class = ($i == $page) ? 'active' : '';
                                    echo '<a href="' . $base_url . '&page=' . $i . '" class="page-link ' . $active_class . '">' . $i . '</a>';
                                }
                                
                                if ($end_page < $total_pages) {
                                    if ($end_page < $total_pages - 1) echo '<span class="page-link disabled">...</span>';
                                    echo '<a href="' . $base_url . '&page=' . $total_pages . '" class="page-link">' . $total_pages . '</a>';
                                }
                                ?>
                                
                                <!-- Next Page -->
                                <a href="<?php echo $base_url; ?>&page=<?php echo $page + 1; ?>" class="page-link <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                    <i class="fas fa-angle-right"></i>
                                </a>
                                
                                <!-- Last Page -->
                                <a href="<?php echo $base_url; ?>&page=<?php echo $total_pages; ?>" class="page-link <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                    <i class="fas fa-angle-double-right"></i>
                                </a>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<footer>
    <p><i class="fas fa-university"></i> BISU Candijay - Feedback Management System | © <?php echo date('Y'); ?> All rights reserved.</p>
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
    
    function switchTab(tabName) {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tabName);
        // Reset page and filters when switching tabs
        if (tabName === 'submissions') {
            url.searchParams.set('page', '1');
        } else {
            // Clear filter params when switching to submit tab
            url.searchParams.delete('filter_status');
            url.searchParams.delete('filter_type');
            url.searchParams.delete('filter_office');
            url.searchParams.delete('filter_year');
            url.searchParams.delete('filter_month');
            url.searchParams.delete('page');
        }
        window.history.pushState({}, '', url);
        
        document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
        document.querySelectorAll('.tab-pane').forEach(pane => pane.classList.remove('active'));
        
        if (tabName === 'submit') {
            document.querySelector('.tab-btn:first-child').classList.add('active');
            document.getElementById('submitTab').classList.add('active');
        } else {
            document.querySelector('.tab-btn:last-child').classList.add('active');
            document.getElementById('submissionsTab').classList.add('active');
            // Reload the page to apply filters if needed
            window.location.reload();
        }
    }
    
    function handlePeriodChange() {
        const reportType = document.getElementById('report_type').value;
        if (reportType === 'csf_summary') {
            checkCSFSummaryStatus();
        } else {
            checkOfficeData();
        }
    }
    
    function handleReportTypeChange() {
        const reportType = document.getElementById('report_type').value;
        const officeArea = document.getElementById('officeSelectionArea');
        const offices = <?php echo json_encode($offices_for_dropdown); ?>;
        
        if (reportType === 'csf_summary') {
            let html = `<div class="csf-summary-info">
                <div class="offices-grid">`;
            <?php foreach ($offices_list as $office): ?>
            html += `<div class="office-tag"><i class="fas fa-check-circle"></i> <?php echo addslashes($office); ?></div>`;
            <?php endforeach; ?>
            html += `</div><input type="hidden" name="report_office" value="ALL OFFICES"></div>
            <div class="info-message" id="csfInfoMessage">
                <i class="fas fa-info-circle"></i> Note: Only one CSF Summary Report can be submitted per month.
            </div>`;
            officeArea.innerHTML = html;
            checkCSFSummaryStatus();
        } else {
            let options = '<div class="form-group"><label><i class="fas fa-building"></i> Office/Department <span style="color: var(--accent-red);">*</span></label><select name="report_office" id="report_office_select" required onchange="checkOfficeData()"><option value="">-- Select Office --</option>';
            offices.forEach(office => {
                options += `<option value="${escapeHtml(office.office_name)}">${escapeHtml(office.office_name)}</option>`;
            });
            options += '</select></div>';
            options += '<div id="officeDataStatus" style="margin-top: 0.75rem;"></div>';
            options += '<div class="info-message warning-message" style="margin-top: 0.75rem;">';
            options += '<i class="fas fa-exclamation-triangle"></i> <strong>Requirements:</strong> Reports can only be submitted for offices with feedback data. Each office can have only one report per month.';
            options += '</div>';
            officeArea.innerHTML = options;
        }
    }
    
    function checkOfficeData() {
        const officeSelect = document.getElementById('report_office_select');
        const dataStatusDiv = document.getElementById('officeDataStatus');
        const submitBtn = document.getElementById('submitBtn');
        
        if (!officeSelect || !officeSelect.value) {
            if (dataStatusDiv) dataStatusDiv.innerHTML = '';
            if (submitBtn) submitBtn.disabled = false;
            return;
        }
        
        const officeName = officeSelect.value;
        const year = document.getElementById('report_year').value;
        const month = document.getElementById('report_month').value;
        
        if (dataStatusDiv) {
            dataStatusDiv.innerHTML = '<div style="padding: 0.5rem; background: #F1F5F9; border-radius: 10px; font-size: 0.75rem;"><i class="fas fa-spinner fa-spin"></i> Checking office data...</div>';
        }
        
        if (submitBtn) submitBtn.disabled = true;
        
        fetch('check_office_data.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                office_name: officeName,
                year: year,
                month: month
            })
        })
        .then(response => response.json())
        .then(data => {
            if (dataStatusDiv) {
                if (data.has_data) {
                    if (data.has_existing_report) {
                        dataStatusDiv.innerHTML = `<div style="padding: 0.75rem; background: #FEF2F2; border-radius: 12px; color: #EF4444; font-size: 0.8rem;">
                            <i class="fas fa-ban"></i> ⚠️ A report for this office has already been submitted for ${data.month_name}. Multiple reports are not allowed.
                        </div>`;
                        if (submitBtn) submitBtn.disabled = true;
                    } else {
                        dataStatusDiv.innerHTML = `<div style="padding: 0.75rem; background: #E6F7EC; border-radius: 12px; color: #10B981; font-size: 0.8rem;">
                            <i class="fas fa-check-circle"></i> ✓ <strong>${data.feedback_count}</strong> feedback record(s) found for ${data.month_name}. Ready to submit.
                        </div>`;
                        if (submitBtn) submitBtn.disabled = false;
                    }
                } else {
                    dataStatusDiv.innerHTML = `<div style="padding: 0.75rem; background: #FEF2F2; border-radius: 12px; color: #EF4444; font-size: 0.8rem;">
                        <i class="fas fa-times-circle"></i> ❌ No feedback records found for this office in ${data.month_name}. Cannot submit report.
                    </div>`;
                    if (submitBtn) submitBtn.disabled = true;
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            if (dataStatusDiv) {
                dataStatusDiv.innerHTML = '<div style="padding: 0.5rem; background: #FEF2F2; border-radius: 10px; font-size: 0.75rem; color: #EF4444;"><i class="fas fa-exclamation-triangle"></i> Error checking office data</div>';
            }
            if (submitBtn) submitBtn.disabled = false;
        });
    }
    
    function checkCSFSummaryStatus() {
        const year = document.getElementById('report_year').value;
        const month = document.getElementById('report_month').value;
        const reportType = document.getElementById('report_type').value;
        
        if (reportType !== 'csf_summary') return;
        
        fetch('check_csf_status.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                year: year,
                month: month
            })
        })
        .then(response => response.json())
        .then(data => {
            const submitBtn = document.getElementById('submitBtn');
            const infoMessage = document.getElementById('csfInfoMessage');
            
            if (data.has_submitted) {
                if (submitBtn) submitBtn.disabled = true;
                if (infoMessage) {
                    infoMessage.innerHTML = `<i class="fas fa-ban"></i> ⚠️ You have already submitted a CSF Summary Report for ${data.month_name}. Only one report per month is allowed.`;
                    infoMessage.className = 'info-message error-message-box';
                }
                const officeArea = document.getElementById('officeSelectionArea');
                if (officeArea && !officeArea.querySelector('.csf-error')) {
                    const errorDiv = document.createElement('div');
                    errorDiv.className = 'error-message-box';
                    errorDiv.style.cssText = 'margin-top: 1rem; padding: 0.75rem; border-radius: 12px; font-size: 0.8rem;';
                    errorDiv.innerHTML = `<i class="fas fa-ban"></i> You have already submitted a CSF Summary Report for ${data.month_name}. Only one report per month is allowed.`;
                    officeArea.appendChild(errorDiv);
                }
            } else {
                if (submitBtn) submitBtn.disabled = false;
                if (infoMessage) {
                    infoMessage.innerHTML = `<i class="fas fa-info-circle"></i> Note: Only one CSF Summary Report can be submitted per month.`;
                    infoMessage.className = 'info-message';
                }
                const existingError = document.querySelector('.csf-error, .error-message-box');
                if (existingError && existingError.parentElement === document.getElementById('officeSelectionArea')) {
                    existingError.remove();
                }
            }
        })
        .catch(error => console.error('Error:', error));
    }
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    // Auto-hide alerts after 5 seconds
    setTimeout(function() {
        document.querySelectorAll('.alert').forEach(alert => {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        });
    }, 5000);
    
    // Initial checks on page load
    document.addEventListener('DOMContentLoaded', function() {
        const reportType = document.getElementById('report_type').value;
        if (reportType === 'csf_summary') {
            checkCSFSummaryStatus();
        }
    });
</script>
</body>
</html>