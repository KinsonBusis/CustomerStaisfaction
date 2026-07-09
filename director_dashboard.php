<?php
// director_dashboard.php - PROFESSIONAL ENHANCED VERSION WITH NOTIFICATION SYSTEM
// Fixed: Stats cards now respect selected month filter
// Fixed: Undefined array key error for month values
// Added: Pagination for pending, approved, rejected tabs (5 records per page)
// Added: Fully functional notification bell system

session_start();
require_once 'includes/auth_functions.php';
require_once 'includes/monthly_report_functions.php';
require_once 'includes/notification_functions.php';
require_once 'config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['account_type'] !== 'director') {
    header("Location: login.php");
    exit();
}

$pdo = getDBConnection();
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'pending';
$message = '';
$error = '';

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $report_id = $_POST['report_id'] ?? 0;
    $action = $_POST['action'] ?? '';
    $remarks = trim($_POST['remarks'] ?? '');
    
    if ($report_id && $action) {
        try {
            $pdo->beginTransaction();
            
            $report_sql = "SELECT sr.*, u.full_name as submitted_by_name, u.email as submitted_by_email
                          FROM submitted_reports sr
                          LEFT JOIN users u ON sr.submitted_by = u.id
                          WHERE sr.id = ?";
            $report_stmt = $pdo->prepare($report_sql);
            $report_stmt->execute([$report_id]);
            $report_data = $report_stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$report_data) throw new Exception("Report not found.");
            
            if ($action === 'approve') {
                $sql = "UPDATE submitted_reports 
                        SET status = 'approved', approved_by = ?, approved_at = NOW(), approval_remarks = ?
                        WHERE id = ? AND status = 'pending'";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$_SESSION['user_id'], $remarks, $report_id]);
                
                if ($stmt->rowCount() > 0) {
                    $message = "Report '{$report_data['report_title']}' has been approved successfully!";
                    
                    // Notify submitter (the admin who submitted)
                    if (function_exists('sendReportStatusNotification')) {
                        sendReportStatusNotification($report_data['submitted_by'], $report_data['report_title'], 'approved', $remarks, $report_id);
                    }
                    
                    // ============================================
                    // SEND NOTIFICATION TO CAMPUS DIRECTOR (ONLY ON APPROVE)
                    // ============================================
                    if (function_exists('sendCampusDirectorApprovalNotification')) {
                        sendCampusDirectorApprovalNotification(
                            $report_id, 
                            $report_data['report_title'], 
                            $report_data['submitted_by_name'] ?? 'An admin', 
                            $remarks
                        );
                    }
                } else {
                    throw new Exception("Report may have already been processed.");
                }
            } elseif ($action === 'reject') {
                if (empty($remarks)) {
                    $error = "Remarks are required when disapproving a report.";
                } else {
                    $sql = "UPDATE submitted_reports 
                            SET status = 'rejected', approved_by = ?, approved_at = NOW(), approval_remarks = ?
                            WHERE id = ? AND status = 'pending'";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$_SESSION['user_id'], $remarks, $report_id]);
                    
                    if ($stmt->rowCount() > 0) {
                        $message = "Report '{$report_data['report_title']}' has been disapproved.";
                        
                        // Notify submitter (the admin who submitted)
                        if (function_exists('sendReportStatusNotification')) {
                            sendReportStatusNotification($report_data['submitted_by'], $report_data['report_title'], 'rejected', $remarks, $report_id);
                        }
                        
                        // NO notification to Campus Director on reject
                        error_log("Report #{$report_id} rejected - Campus Director not notified (only notified on approval)");
                    } else {
                        throw new Exception("Report may have already been processed.");
                    }
                }
            }
            
            if (empty($error)) $pdo->commit();
            else $pdo->rollBack();
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error: " . $e->getMessage();
            error_log("Director action error: " . $e->getMessage());
        }
    }
}

// Get selected year and month - FIXED: Properly handle integer conversion
$selected_year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$available_years = range(2025, 2030);

if (!in_array($selected_year, $available_years)) $selected_year = 2025;
if ($selected_month < 1 || $selected_month > 12) $selected_month = (int)date('m');

// Pagination variables
$records_per_page = 5;
$pending_page = isset($_GET['pending_page']) ? (int)$_GET['pending_page'] : 1;
$approved_page = isset($_GET['approved_page']) ? (int)$_GET['approved_page'] : 1;
$rejected_page = isset($_GET['rejected_page']) ? (int)$_GET['rejected_page'] : 1;
$pending_offset = ($pending_page - 1) * $records_per_page;
$approved_offset = ($approved_page - 1) * $records_per_page;
$rejected_offset = ($rejected_page - 1) * $records_per_page;

// ============================================
// STATS CARDS - Now respects selected month
// ============================================
$stats_sql = "SELECT 
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
        COUNT(*) as total_count
        FROM submitted_reports 
        WHERE EXTRACT(YEAR FROM submitted_at) = :year";
$stats_params = [':year' => $selected_year];

// Add month filter to stats if a specific month is selected
if ($selected_month > 0) {
    $stats_sql .= " AND EXTRACT(MONTH FROM submitted_at) = :month";
    $stats_params[':month'] = $selected_month;
}

$stats_stmt = $pdo->prepare($stats_sql);
$stats_stmt->execute($stats_params);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
if (!$stats) $stats = ['pending_count' => 0, 'approved_count' => 0, 'rejected_count' => 0, 'total_count' => 0];

// ============================================
// YEARLY STATISTICS (for annual summary card)
// ============================================
$yearly_sql = "SELECT 
        EXTRACT(YEAR FROM submitted_at) as year,
        COUNT(*) as total_reports,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected,
        COUNT(CASE WHEN report_type = 'csf_summary' THEN 1 END) as csf_reports,
        COUNT(CASE WHEN report_type = 'office_card' THEN 1 END) as office_reports
        FROM submitted_reports
        WHERE EXTRACT(YEAR FROM submitted_at) = :year
        GROUP BY EXTRACT(YEAR FROM submitted_at)";
$yearly_stmt = $pdo->prepare($yearly_sql);
$yearly_stmt->execute([':year' => $selected_year]);
$yearly_stat = $yearly_stmt->fetch(PDO::FETCH_ASSOC);

if (!$yearly_stat) {
    $yearly_stat = ['year' => $selected_year, 'total_reports' => 0, 'approved' => 0, 'rejected' => 0, 'csf_reports' => 0, 'office_reports' => 0];
}

// Monthly selected stats (for period stats display)
$monthly_selected_sql = "SELECT 
        COUNT(*) as total_reports,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected
        FROM submitted_reports
        WHERE EXTRACT(YEAR FROM submitted_at) = :year AND EXTRACT(MONTH FROM submitted_at) = :month";
$monthly_stmt = $pdo->prepare($monthly_selected_sql);
$monthly_stmt->execute([':year' => $selected_year, ':month' => $selected_month]);
$monthly_selected_stat = $monthly_stmt->fetch(PDO::FETCH_ASSOC);
if (!$monthly_selected_stat) $monthly_selected_stat = ['total_reports' => 0, 'approved' => 0, 'rejected' => 0];

// ============================================
// REPORTS QUERIES - Now respect selected month with Pagination Counts
// ============================================

// Pending reports - filtered by selected year AND month with pagination
$pending_sql = "SELECT sr.*, u.full_name as submitted_by_name, a.full_name as approved_by_name,
        CASE WHEN sr.report_type = 'csf_summary' THEN 'ALL OFFICES' ELSE COALESCE(o.office_name, 'N/A') END as office_display_name,
        TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
        TO_CHAR(sr.submitted_at, 'HH12:MI AM') as submitted_time,
        CASE WHEN sr.report_type = 'csf_summary' THEN 'CSF Summary Report' ELSE 'Office Report Card' END as report_type_display
        FROM submitted_reports sr
        LEFT JOIN users u ON sr.submitted_by = u.id
        LEFT JOIN users a ON sr.approved_by = a.id
        LEFT JOIN offices o ON sr.report_office_id = o.id
        WHERE sr.status = 'pending' 
        AND EXTRACT(YEAR FROM sr.submitted_at) = :year
        AND EXTRACT(MONTH FROM sr.submitted_at) = :month
        ORDER BY sr.submitted_at DESC
        LIMIT :limit OFFSET :offset";

$pending_stmt = $pdo->prepare($pending_sql);
$pending_stmt->bindValue(':year', $selected_year, PDO::PARAM_INT);
$pending_stmt->bindValue(':month', $selected_month, PDO::PARAM_INT);
$pending_stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
$pending_stmt->bindValue(':offset', $pending_offset, PDO::PARAM_INT);
$pending_stmt->execute();
$pending_reports = $pending_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get total pending count for pagination
$pending_count_sql = "SELECT COUNT(*) as total FROM submitted_reports 
                      WHERE status = 'pending' 
                      AND EXTRACT(YEAR FROM submitted_at) = :year 
                      AND EXTRACT(MONTH FROM submitted_at) = :month";
$pending_count_stmt = $pdo->prepare($pending_count_sql);
$pending_count_stmt->execute([':year' => $selected_year, ':month' => $selected_month]);
$total_pending = (int)$pending_count_stmt->fetchColumn();
$total_pending_pages = ceil($total_pending / $records_per_page);

// Approved reports - filtered by selected year AND month with pagination
$approved_sql = "SELECT sr.*, u.full_name as submitted_by_name, a.full_name as approved_by_name,
        CASE WHEN sr.report_type = 'csf_summary' THEN 'ALL OFFICES' ELSE COALESCE(o.office_name, 'N/A') END as office_display_name,
        TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
        TO_CHAR(sr.approved_at, 'FMMonth DD, YYYY') as approved_date,
        TO_CHAR(sr.approved_at, 'HH12:MI AM') as approved_time,
        CASE WHEN sr.report_type = 'csf_summary' THEN 'CSF Summary Report' ELSE 'Office Report Card' END as report_type_display
        FROM submitted_reports sr
        LEFT JOIN users u ON sr.submitted_by = u.id
        LEFT JOIN users a ON sr.approved_by = a.id
        LEFT JOIN offices o ON sr.report_office_id = o.id
        WHERE sr.status = 'approved' 
        AND EXTRACT(YEAR FROM sr.submitted_at) = :year
        AND EXTRACT(MONTH FROM sr.submitted_at) = :month
        ORDER BY sr.approved_at DESC
        LIMIT :limit OFFSET :offset";

$approved_stmt = $pdo->prepare($approved_sql);
$approved_stmt->bindValue(':year', $selected_year, PDO::PARAM_INT);
$approved_stmt->bindValue(':month', $selected_month, PDO::PARAM_INT);
$approved_stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
$approved_stmt->bindValue(':offset', $approved_offset, PDO::PARAM_INT);
$approved_stmt->execute();
$approved_reports = $approved_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get total approved count for pagination
$approved_count_sql = "SELECT COUNT(*) as total FROM submitted_reports 
                       WHERE status = 'approved' 
                       AND EXTRACT(YEAR FROM submitted_at) = :year 
                       AND EXTRACT(MONTH FROM submitted_at) = :month";
$approved_count_stmt = $pdo->prepare($approved_count_sql);
$approved_count_stmt->execute([':year' => $selected_year, ':month' => $selected_month]);
$total_approved = (int)$approved_count_stmt->fetchColumn();
$total_approved_pages = ceil($total_approved / $records_per_page);

// Rejected reports - filtered by selected year AND month with pagination
$rejected_sql = "SELECT sr.*, u.full_name as submitted_by_name, a.full_name as rejected_by_name,
        CASE WHEN sr.report_type = 'csf_summary' THEN 'ALL OFFICES' ELSE COALESCE(o.office_name, 'N/A') END as office_display_name,
        TO_CHAR(sr.submitted_at, 'FMMonth DD, YYYY') as submitted_date,
        TO_CHAR(sr.approved_at, 'FMMonth DD, YYYY') as rejected_date,
        CASE WHEN sr.report_type = 'csf_summary' THEN 'CSF Summary Report' ELSE 'Office Report Card' END as report_type_display
        FROM submitted_reports sr
        LEFT JOIN users u ON sr.submitted_by = u.id
        LEFT JOIN users a ON sr.approved_by = a.id
        LEFT JOIN offices o ON sr.report_office_id = o.id
        WHERE sr.status = 'rejected' 
        AND EXTRACT(YEAR FROM sr.submitted_at) = :year
        AND EXTRACT(MONTH FROM sr.submitted_at) = :month
        ORDER BY sr.approved_at DESC
        LIMIT :limit OFFSET :offset";

$rejected_stmt = $pdo->prepare($rejected_sql);
$rejected_stmt->bindValue(':year', $selected_year, PDO::PARAM_INT);
$rejected_stmt->bindValue(':month', $selected_month, PDO::PARAM_INT);
$rejected_stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
$rejected_stmt->bindValue(':offset', $rejected_offset, PDO::PARAM_INT);
$rejected_stmt->execute();
$rejected_reports = $rejected_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get total rejected count for pagination
$rejected_count_sql = "SELECT COUNT(*) as total FROM submitted_reports 
                       WHERE status = 'rejected' 
                       AND EXTRACT(YEAR FROM submitted_at) = :year 
                       AND EXTRACT(MONTH FROM submitted_at) = :month";
$rejected_count_stmt = $pdo->prepare($rejected_count_sql);
$rejected_count_stmt->execute([':year' => $selected_year, ':month' => $selected_month]);
$total_rejected = (int)$rejected_count_stmt->fetchColumn();
$total_rejected_pages = ceil($total_rejected / $records_per_page);

// Monthly trend data (for chart - shows full year trend for context)
$months = [];
for ($i = 1; $i <= 12; $i++) {
    $months[$i] = ['month_num' => $i, 'month_label' => date('M Y', mktime(0,0,0,$i,1,$selected_year)), 'total' => 0];
}
$monthly_sql = "SELECT EXTRACT(MONTH FROM submitted_at) as month_num, COUNT(*) as total
        FROM submitted_reports WHERE EXTRACT(YEAR FROM submitted_at) = :year
        GROUP BY EXTRACT(MONTH FROM submitted_at) ORDER BY month_num ASC";
$monthly_stmt = $pdo->prepare($monthly_sql);
$monthly_stmt->execute([':year' => $selected_year]);
foreach ($monthly_stmt->fetchAll(PDO::FETCH_ASSOC) as $data) {
    $months[(int)$data['month_num']]['total'] = (int)$data['total'];
}
$trend_chart_data = array_values($months);

$current_user_name = $_SESSION['full_name'] ?? 'Dr. Gina M. Galbo';
$user_avatar = strtoupper(substr($current_user_name, 0, 2));

// Helper function for period display - FIXED: Ensure month is integer
$month_names_full = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];
$display_period = ($selected_month >= 1 && $selected_month <= 12) ? $month_names_full[$selected_month] . ' ' . $selected_year : $selected_year;

/**
 * Helper function to render pagination links
 */
function renderPagination($current_page, $total_pages, $tab_name, $base_params = []) {
    if ($total_pages <= 1) return '';
    
    $html = '<div class="pagination-container">';
    // Previous button
    if ($current_page > 1) {
        $params = array_merge($base_params, [$tab_name . '_page' => $current_page - 1, 'tab' => $tab_name]);
        $html .= '<a href="?' . http_build_query($params) . '" class="pagination-btn"><i class="fas fa-chevron-left"></i> Prev</a>';
    } else {
        $html .= '<span class="pagination-btn disabled"><i class="fas fa-chevron-left"></i> Prev</span>';
    }
    
    // Page numbers
    $start_page = max(1, $current_page - 2);
    $end_page = min($total_pages, $current_page + 2);
    
    if ($start_page > 1) {
        $params = array_merge($base_params, [$tab_name . '_page' => 1, 'tab' => $tab_name]);
        $html .= '<a href="?' . http_build_query($params) . '" class="pagination-btn">1</a>';
        if ($start_page > 2) $html .= '<span class="pagination-dots">...</span>';
    }
    
    for ($i = $start_page; $i <= $end_page; $i++) {
        if ($i == $current_page) {
            $html .= '<span class="pagination-btn active">' . $i . '</span>';
        } else {
            $params = array_merge($base_params, [$tab_name . '_page' => $i, 'tab' => $tab_name]);
            $html .= '<a href="?' . http_build_query($params) . '" class="pagination-btn">' . $i . '</a>';
        }
    }
    
    if ($end_page < $total_pages) {
        if ($end_page < $total_pages - 1) $html .= '<span class="pagination-dots">...</span>';
        $params = array_merge($base_params, [$tab_name . '_page' => $total_pages, 'tab' => $tab_name]);
        $html .= '<a href="?' . http_build_query($params) . '" class="pagination-btn">' . $total_pages . '</a>';
    }
    
    // Next button
    if ($current_page < $total_pages) {
        $params = array_merge($base_params, [$tab_name . '_page' => $current_page + 1, 'tab' => $tab_name]);
        $html .= '<a href="?' . http_build_query($params) . '" class="pagination-btn">Next <i class="fas fa-chevron-right"></i></a>';
    } else {
        $html .= '<span class="pagination-btn disabled">Next <i class="fas fa-chevron-right"></i></span>';
    }
    
    $html .= '</div>';
    return $html;
}

$base_params = ['year' => $selected_year, 'month' => $selected_month];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Director Dashboard | BISU Quality Assurance</title>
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
        .user-mini { display: flex; align-items: center; gap: 12px; }
        .user-mini-avatar { width: 40px; height: 40px; background: linear-gradient(135deg, var(--accent-teal), #2C7A7B); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-weight: 700; color: white; }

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
        .user-profile:hover {
            background: #E9EEF4;
        }
        .user-profile-avatar {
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

        .content-container { padding: 1.8rem 2rem; max-width: 1600px; margin: 0 auto; }

        /* Welcome Card */
        .welcome-card { background: var(--primary-card); border-radius: 28px; padding: 1.5rem 2rem; margin-bottom: 2rem; box-shadow: var(--shadow-sm); border: 1px solid var(--border-light); display: flex; align-items: center; gap: 1.5rem; flex-wrap: wrap; }
        .welcome-avatar { width: 70px; height: 70px; background: linear-gradient(145deg, #E6FFFA, #CCFBF1); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; color: var(--accent-teal); }
        .welcome-text h2 { font-size: 1.5rem; font-weight: 700; margin-bottom: 0.3rem; color: var(--primary-deep); }
        .welcome-text p { font-size: 0.8rem; color: var(--text-muted); }
        .role-badge { display: inline-flex; align-items: center; gap: 0.5rem; background: #EFF6FF; padding: 0.25rem 1rem; border-radius: 40px; font-size: 0.75rem; color: var(--accent-teal); font-weight: 600; margin-top: 0.5rem; }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.5rem; margin-bottom: 2rem; }
        .stat-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; border: 1px solid var(--border-light); transition: var(--transition); box-shadow: var(--shadow-sm); }
        .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: rgba(13,148,136,0.2); }
        .stat-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
        .stat-icon { width: 48px; height: 48px; border-radius: 24px; display: flex; align-items: center; justify-content: center; font-size: 1.4rem; }
        .stat-icon.blue { background: #EFF6FF; color: var(--accent-blue); }
        .stat-icon.green { background: #E6F7EC; color: var(--success-emerald); }
        .stat-icon.orange { background: #FEFCE8; color: var(--accent-gold); }
        .stat-icon.purple { background: #F3E8FF; color: var(--accent-purple); }
        .stat-value { font-size: 2rem; font-weight: 800; letter-spacing: -1px; color: var(--primary-deep); margin-bottom: 0.2rem; }
        .stat-label { font-size: 0.75rem; font-weight: 500; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.3px; }
        .stat-period-note { font-size: 0.7rem; color: var(--accent-teal); margin-top: 0.5rem; display: inline-block; background: var(--accent-teal-light); padding: 0.2rem 0.6rem; border-radius: 20px; }

        .period-selector { background: var(--primary-card); border-radius: 28px; padding: 1rem 1.5rem; margin-bottom: 2rem; border: 1px solid var(--border-light); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; box-shadow: var(--shadow-sm); }
        .selector-group { display: flex; align-items: center; gap: 12px; background: #F8FAFE; padding: 0.5rem 1.2rem; border-radius: 50px; }
        .selector-group label { font-weight: 600; font-size: 0.8rem; color: var(--text-secondary); }
        .selector-group select { padding: 0.5rem 1rem; border-radius: 30px; border: 1px solid var(--border-light); background: white; font-family: 'Inter', sans-serif; font-weight: 500; cursor: pointer; outline: none; }
        .period-stats { display: flex; gap: 24px; flex-wrap: wrap; }
        .period-stat-item { text-align: center; padding: 0 16px; border-left: 1px solid var(--border-light); }
        .period-stat-item:first-child { border-left: none; }
        .period-stat-value { font-size: 1.3rem; font-weight: 700; color: var(--primary-deep); }
        .period-stat-label { font-size: 0.7rem; color: var(--text-muted); text-transform: uppercase; }

        .annual-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; margin-bottom: 2rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .annual-title { font-weight: 700; font-size: 1rem; margin-bottom: 1rem; display: flex; align-items: center; gap: 8px; color: var(--primary-deep); padding-bottom: 0.8rem; border-bottom: 2px solid var(--accent-teal); }
        .report-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
        .report-table th { text-align: left; padding: 0.8rem; background: #F8FAFE; color: var(--primary-deep); font-weight: 700; border-bottom: 1px solid var(--border-light); }
        .report-table td { padding: 0.8rem; border-bottom: 1px solid var(--border-light); color: var(--text-secondary); }
        .report-table tr:hover td { background: #F9FBFE; color: var(--text-primary); }
        .rating-badge { display: inline-block; padding: 0.2rem 0.7rem; border-radius: 30px; font-size: 0.7rem; font-weight: 600; background: #E6F7EC; color: var(--success-emerald); }

        .chart-card { background: var(--primary-card); border-radius: 28px; padding: 1.4rem; margin-bottom: 2rem; border: 1px solid var(--border-light); box-shadow: var(--shadow-sm); }
        .chart-title { font-weight: 700; font-size: 1rem; margin-bottom: 1rem; display: flex; align-items: center; gap: 8px; color: var(--primary-deep); }
        .chart-container { height: 320px; position: relative; }

        .tabs-container { background: var(--primary-card); border-radius: 28px; margin-bottom: 2rem; border: 1px solid var(--border-light); overflow: hidden; box-shadow: var(--shadow-sm); }
        .tabs-header { display: flex; border-bottom: 1px solid var(--border-light); background: #F8FAFE; }
        .tab-btn { flex: 1; padding: 1rem 1.5rem; background: transparent; border: none; font-size: 0.9rem; font-weight: 600; cursor: pointer; transition: var(--transition); display: flex; align-items: center; justify-content: center; gap: 8px; color: var(--text-secondary); }
        .tab-btn:hover { background: #F1F5F9; color: var(--text-primary); }
        .tab-btn.active { background: white; color: var(--accent-teal); border-bottom: 3px solid var(--accent-teal); }
        .tab-content { display: none; padding: 1.5rem; }
        .tab-content.active { display: block; animation: fadeIn 0.3s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        /* Pagination Styles */
        .pagination-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 1.5rem;
            padding: 1rem 0;
            flex-wrap: wrap;
        }
        .pagination-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 0.5rem 1rem;
            background: #F8FAFE;
            border: 1px solid var(--border-light);
            border-radius: 30px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 0.8rem;
            font-weight: 500;
            transition: var(--transition);
            cursor: pointer;
        }
        .pagination-btn:hover {
            background: var(--accent-teal-light);
            border-color: var(--accent-teal);
            color: var(--accent-teal);
        }
        .pagination-btn.active {
            background: var(--accent-teal);
            border-color: var(--accent-teal);
            color: white;
        }
        .pagination-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }
        .pagination-dots {
            padding: 0.5rem 0.25rem;
            color: var(--text-muted);
            font-size: 0.8rem;
        }
        .records-info {
            text-align: center;
            font-size: 0.7rem;
            color: var(--text-muted);
            margin-top: 0.5rem;
        }

        .record-count { background: var(--accent-teal-light); color: var(--accent-teal); padding: 0.2rem 0.6rem; border-radius: 30px; font-size: 0.7rem; font-weight: 600; margin-left: 8px; }
        .report-type-badge { display: inline-block; padding: 0.2rem 0.7rem; border-radius: 30px; font-size: 0.65rem; font-weight: 600; }
        .type-csf { background: #EFF6FF; color: var(--accent-blue); }
        .type-office { background: #FEFCE8; color: var(--accent-gold); }
        .status-badge { display: inline-block; padding: 0.2rem 0.7rem; border-radius: 30px; font-size: 0.65rem; font-weight: 600; }
        .status-pending { background: #FEFCE8; color: var(--accent-gold); border: 1px solid #FDE68A; }
        .btn { padding: 0.4rem 1rem; border-radius: 12px; font-size: 0.7rem; font-weight: 500; cursor: pointer; transition: var(--transition); text-decoration: none; display: inline-flex; align-items: center; gap: 6px; border: none; font-family: inherit; }
        .btn-view { background: var(--accent-teal-light); color: var(--accent-teal); }
        .btn-view:hover { background: var(--accent-teal); color: white; }
        .btn-approve { background: #E6F7EC; color: var(--success-emerald); }
        .btn-approve:hover { background: var(--success-emerald); color: white; }
        .btn-reject { background: #FEF2F2; color: var(--accent-red); }
        .btn-reject:hover { background: var(--accent-red); color: white; }
        .action-buttons { display: flex; gap: 8px; flex-wrap: wrap; }
        .remarks-link { color: var(--accent-red); text-decoration: underline dotted; cursor: pointer; font-size: 0.7rem; display: inline-flex; align-items: center; gap: 4px; }

        .alert { padding: 1rem 1.5rem; border-radius: 20px; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.8rem; background: var(--primary-card); border-left: 4px solid; box-shadow: var(--shadow-sm); animation: slideIn 0.3s ease-out; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .alert i { font-size: 1.2rem; }
        .empty-state { text-align: center; padding: 3rem 2rem; color: var(--text-muted); }
        .empty-state i { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; color: var(--accent-teal); }

        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); backdrop-filter: blur(4px); z-index: 2000; align-items: center; justify-content: center; }
        .modal-content { background: white; border-radius: 28px; max-width: 500px; width: 90%; padding: 1.5rem; }
        .modal-content h3 { color: var(--primary-deep); margin-bottom: 1rem; display: flex; align-items: center; gap: 8px; }
        .modal-content textarea { width: 100%; padding: 0.8rem; border-radius: 16px; border: 1px solid var(--border-light); font-family: 'Inter', sans-serif; margin-top: 0.5rem; resize: vertical; }
        .modal-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 1.5rem; }

        footer { background: var(--primary-card); border-radius: 28px 28px 0 0; padding: 1.5rem; margin-top: 2rem; border-top: 1px solid var(--border-light); text-align: center; font-size: 0.7rem; color: var(--text-muted); }

        @media (max-width: 1024px) { .sidebar { width: 260px; } .main-content { margin-left: 260px; } }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px; z-index: 1100; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .mobile-toggle { display: block; }
            .content-container { padding: 1rem; }
            .stats-grid { grid-template-columns: 1fr; }
            .period-selector { flex-direction: column; align-items: stretch; }
            .selector-group { justify-content: space-between; }
            .tabs-header { flex-direction: column; }
            .tab-btn { justify-content: center; }
            .report-table {
                display: block;
                overflow-x: auto;
                white-space: nowrap;
            }
            .pagination-container {
                gap: 4px;
            }
            .pagination-btn {
                padding: 0.35rem 0.7rem;
                font-size: 0.7rem;
            }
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
                <div class="user-profile-avatar"><?php echo $user_avatar; ?></div>
                <span style="font-size:0.85rem; font-weight:500;"><?php echo htmlspecialchars(explode(' ', $current_user_name)[0]); ?></span>
                <a href="logout.php" style="color: var(--text-muted);"><i class="fas fa-sign-out-alt"></i></a>
            </div>
        </div>
    </div>

    <div class="content-container">
        <?php if ($message): ?><div class="alert" style="border-left-color: var(--success-emerald);"><i class="fas fa-check-circle" style="color: var(--success-emerald);"></i> <?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert" style="border-left-color: var(--accent-red);"><i class="fas fa-exclamation-circle" style="color: var(--accent-red);"></i> <?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <!-- Welcome Card -->
        <div class="welcome-card">
            <div class="welcome-avatar"><i class="fas fa-user-tie"></i></div>
            <div class="welcome-text">
                <h2>Welcome back, <?php echo htmlspecialchars(explode(' ', $current_user_name)[0]); ?>!</h2>
                <p>Monitor and evaluate submitted reports | Strategic Planning 2025-2030</p>
                <div><span class="role-badge"><i class="fas fa-clipboard-check"></i> Quality Assurance Director</span></div>
            </div>
        </div>

        <!-- Stats Cards - Now showing data for selected month -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon orange"><i class="fas fa-clock"></i></div></div>
                <div class="stat-value"><?php echo $stats['pending_count']; ?></div>
                <div class="stat-label">Pending Review</div>
                <div class="stat-period-note"><i class="fas fa-calendar-alt"></i> <?php echo $display_period; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon green"><i class="fas fa-check-circle"></i></div></div>
                <div class="stat-value"><?php echo $stats['approved_count']; ?></div>
                <div class="stat-label">Approved Reports</div>
                <div class="stat-period-note"><i class="fas fa-calendar-alt"></i> <?php echo $display_period; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon blue"><i class="fas fa-times-circle"></i></div></div>
                <div class="stat-value"><?php echo $stats['rejected_count']; ?></div>
                <div class="stat-label">Disapproved</div>
                <div class="stat-period-note"><i class="fas fa-calendar-alt"></i> <?php echo $display_period; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-header"><div class="stat-icon purple"><i class="fas fa-file-alt"></i></div></div>
                <div class="stat-value"><?php echo $stats['total_count']; ?></div>
                <div class="stat-label">Total Reports</div>
                <div class="stat-period-note"><i class="fas fa-calendar-alt"></i> <?php echo $display_period; ?></div>
            </div>
        </div>

        <!-- Period Selector -->
        <div class="period-selector">
            <form method="GET" style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center;" id="periodForm">
                <input type="hidden" name="tab" id="tabInput" value="<?php echo $active_tab; ?>">
                <input type="hidden" name="pending_page" id="pendingPageInput" value="1">
                <input type="hidden" name="approved_page" id="approvedPageInput" value="1">
                <input type="hidden" name="rejected_page" id="rejectedPageInput" value="1">
                <div class="selector-group"><label><i class="fas fa-calendar-alt"></i> Year:</label><select name="year" onchange="resetPagesAndSubmit()"><?php foreach ($available_years as $year): ?><option value="<?php echo $year; ?>" <?php echo $selected_year == $year ? 'selected' : ''; ?>><?php echo $year; ?> <?php echo $year == date('Y') ? '(Current)' : ''; ?></option><?php endforeach; ?></select></div>
                <div class="selector-group"><label><i class="fas fa-calendar-month"></i> Month:</label><select name="month" onchange="resetPagesAndSubmit()"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?php echo $m; ?>" <?php echo $selected_month == $m ? 'selected' : ''; ?>><?php echo date('F', mktime(0,0,0,$m,1)); ?></option><?php endfor; ?></select></div>
            </form>
        </div>

        <!-- Annual Summary - shows full year data -->
        <div class="annual-card">
            <div class="annual-title"><i class="fas fa-chart-simple" style="color: var(--accent-teal);"></i> Annual Report Summary - <?php echo $selected_year; ?></div>
            <table class="report-table"><thead><tr><th>Year</th><th>Total Reports</th><th>Approved</th><th>Disapproved</th><th>CSF Reports</th><th>Office Cards</th><th>Approval Rate</th></tr></thead>
            <tbody><tr><td><strong><?php echo $yearly_stat['year']; ?></strong></td><td><?php echo $yearly_stat['total_reports']; ?></td><td style="color: var(--success-emerald);"><?php echo $yearly_stat['approved']; ?></td><td style="color: var(--accent-red);"><?php echo $yearly_stat['rejected']; ?></td><td><?php echo $yearly_stat['csf_reports']; ?></td><td><?php echo $yearly_stat['office_reports']; ?></td><td><span class="rating-badge"><?php echo $yearly_stat['total_reports'] > 0 ? round(($yearly_stat['approved'] / $yearly_stat['total_reports']) * 100, 1) : 0; ?>%</span></td></tr></tbody>
            </table>
        </div>

        <!-- Trend Chart - shows full year trend -->
        <div class="chart-card"><div class="chart-title"><i class="fas fa-chart-line" style="color: var(--accent-purple);"></i> Monthly Submissions Trend - <?php echo $selected_year; ?></div><div class="chart-container"><canvas id="lineChart"></canvas></div></div>

        <!-- Tabs - Now showing reports for selected month only -->
        <div class="tabs-container">
            <div class="tabs-header">
                <button class="tab-btn <?php echo $active_tab == 'pending' ? 'active' : ''; ?>" data-tab="pending"><i class="fas fa-clock"></i> Pending <span class="record-count"><?php echo $total_pending; ?></span></button>
                <button class="tab-btn <?php echo $active_tab == 'approved' ? 'active' : ''; ?>" data-tab="approved"><i class="fas fa-check-circle"></i> Approved <span class="record-count"><?php echo $total_approved; ?></span></button>
                <button class="tab-btn <?php echo $active_tab == 'rejected' ? 'active' : ''; ?>" data-tab="rejected"><i class="fas fa-times-circle"></i> Disapproved <span class="record-count"><?php echo $total_rejected; ?></span></button>
            </div>

            <!-- Pending Tab -->
            <div id="tab-pending" class="tab-content <?php echo $active_tab == 'pending' ? 'active' : ''; ?>">
                <?php if (empty($pending_reports)): ?>
                    <div class="empty-state"><i class="fas fa-check-circle"></i><h3>No Pending Reports</h3><p>All reports for <?php echo $display_period; ?> have been reviewed.</p></div>
                <?php else: ?>
                    <table class="report-table">
                        <thead>
                            <tr><th>ID</th><th>Title / Type</th><th>Office</th><th>Period</th><th>Submitted By</th><th>Date</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_reports as $report): ?>
                            <tr class="searchable" data-search="<?php echo strtolower($report['report_title'] . ' ' . ($report['office_display_name'] ?? '') . ' ' . ($report['submitted_by_name'] ?? '')); ?>">
                                <td>#<?php echo str_pad($report['id'],4,'0',STR_PAD_LEFT); ?></td>
                                <td><strong><?php echo htmlspecialchars($report['report_title']); ?></strong><br><span class="report-type-badge <?php echo $report['report_type']=='csf_summary'?'type-csf':'type-office'; ?>"><?php echo $report['report_type_display']; ?></span></td>
                                <td><?php echo htmlspecialchars($report['office_display_name'] ?? 'N/A'); ?></td>
                                <td><?php echo date('F Y', mktime(0,0,0,$report['report_month'],1,$report['report_year'])); ?></td>
                                <td><?php echo htmlspecialchars($report['submitted_by_name'] ?? 'Unknown'); ?></td>
                                <td><?php echo $report['submitted_date']; ?><br><small><?php echo $report['submitted_time']; ?></small></td>
                                <td class="action-buttons"><a href="view_report.php?id=<?php echo $report['id']; ?>" class="btn btn-view"><i class="fas fa-eye"></i> View</a><button onclick="openApproveModal(<?php echo $report['id']; ?>)" class="btn btn-approve"><i class="fas fa-check"></i> Approve</button><button onclick="openRejectModal(<?php echo $report['id']; ?>)" class="btn btn-reject"><i class="fas fa-times"></i> Disapprove</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo renderPagination($pending_page, $total_pending_pages, 'pending', $base_params); ?>
                    <div class="records-info">Showing <?php echo count($pending_reports); ?> of <?php echo $total_pending; ?> pending reports</div>
                <?php endif; ?>
            </div>

            <!-- Approved Tab -->
            <div id="tab-approved" class="tab-content <?php echo $active_tab == 'approved' ? 'active' : ''; ?>">
                <?php if (empty($approved_reports)): ?>
                    <div class="empty-state"><i class="fas fa-check-circle"></i><h3>No Approved Reports</h3><p>No reports have been approved for <?php echo $display_period; ?>.</p></div>
                <?php else: ?>
                    <table class="report-table">
                        <thead>
                            <tr><th>ID</th><th>Title / Type</th><th>Office</th><th>Period</th><th>Submitted By</th><th>Approved Date</th><th>Approved By</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($approved_reports as $report): ?>
                            <tr class="searchable" data-search="<?php echo strtolower($report['report_title'] . ' ' . ($report['office_display_name'] ?? '') . ' ' . ($report['submitted_by_name'] ?? '')); ?>">
                                <td>#<?php echo str_pad($report['id'],4,'0',STR_PAD_LEFT); ?></td>
                                <td><strong><?php echo htmlspecialchars($report['report_title']); ?></strong><br><span class="report-type-badge <?php echo $report['report_type']=='csf_summary'?'type-csf':'type-office'; ?>"><?php echo $report['report_type_display']; ?></span></td>
                                <td><?php echo htmlspecialchars($report['office_display_name'] ?? 'N/A'); ?></td>
                                <td><?php echo date('F Y', mktime(0,0,0,$report['report_month'],1,$report['report_year'])); ?></td>
                                <td><?php echo htmlspecialchars($report['submitted_by_name'] ?? 'Unknown'); ?></td>
                                <td><?php echo $report['approved_date']; ?><br><small><?php echo $report['approved_time']; ?></small></td>
                                <td><?php echo htmlspecialchars($report['approved_by_name'] ?? 'You'); ?></td>
                                <td><a href="view_report.php?id=<?php echo $report['id']; ?>" class="btn btn-view"><i class="fas fa-eye"></i> View</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo renderPagination($approved_page, $total_approved_pages, 'approved', $base_params); ?>
                    <div class="records-info">Showing <?php echo count($approved_reports); ?> of <?php echo $total_approved; ?> approved reports</div>
                <?php endif; ?>
            </div>

            <!-- Rejected Tab -->
            <div id="tab-rejected" class="tab-content <?php echo $active_tab == 'rejected' ? 'active' : ''; ?>">
                <?php if (empty($rejected_reports)): ?>
                    <div class="empty-state"><i class="fas fa-times-circle"></i><h3>No Disapproved Reports</h3><p>No reports have been disapproved for <?php echo $display_period; ?>.</p></div>
                <?php else: ?>
                    <table class="report-table">
                        <thead>
                            <tr><th>ID</th><th>Title / Type</th><th>Office</th><th>Period</th><th>Submitted By</th><th>Disapproved Date</th><th>Reason</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rejected_reports as $report): ?>
                            <tr class="searchable" data-search="<?php echo strtolower($report['report_title'] . ' ' . ($report['office_display_name'] ?? '') . ' ' . ($report['submitted_by_name'] ?? '')); ?>">
                                <td>#<?php echo str_pad($report['id'],4,'0',STR_PAD_LEFT); ?></td>
                                <td><strong><?php echo htmlspecialchars($report['report_title']); ?></strong><br><span class="report-type-badge <?php echo $report['report_type']=='csf_summary'?'type-csf':'type-office'; ?>"><?php echo $report['report_type_display']; ?></span></td>
                                <td><?php echo htmlspecialchars($report['office_display_name'] ?? 'N/A'); ?></td>
                                <td><?php echo date('F Y', mktime(0,0,0,$report['report_month'],1,$report['report_year'])); ?></td>
                                <td><?php echo htmlspecialchars($report['submitted_by_name'] ?? 'Unknown'); ?></td>
                                <td><?php echo $report['rejected_date']; ?></td>
                                <td><?php if (!empty($report['approval_remarks'])): ?><span class="remarks-link" onclick="showRemarks('<?php echo htmlspecialchars(addslashes($report['approval_remarks'])); ?>')"><i class="fas fa-comment"></i> View reason</span><?php else: ?><span style="color:#94A3B8;">No remarks</span><?php endif; ?></td>
                                <td><a href="view_report.php?id=<?php echo $report['id']; ?>" class="btn btn-view"><i class="fas fa-eye"></i> View</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php echo renderPagination($rejected_page, $total_rejected_pages, 'rejected', $base_params); ?>
                    <div class="records-info">Showing <?php echo count($rejected_reports); ?> of <?php echo $total_rejected; ?> disapproved reports</div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Period Summary Footer -->
        <div style="text-align: center; margin-top: 1rem; padding: 1rem; background: #F1F5F9; border-radius: 24px;">
            <p style="font-size: 0.75rem; color: var(--text-muted);">
                <i class="fas fa-chart-simple"></i> 
                Showing data for <strong><?php echo $display_period; ?></strong> | 
                Total reports this period: <strong><?php echo $stats['total_count']; ?></strong> |
                Approval rate: <strong><?php echo $stats['total_count'] > 0 ? round(($stats['approved_count'] / max($stats['total_count'], 1)) * 100, 1) : 0; ?>%</strong>
            </p>
        </div>
        
        <!-- Reset Link -->
        <div style="text-align: right; margin-top: 1rem;">
            <a href="director_dashboard.php" class="btn btn-secondary" style="background: #F1F5F9; padding: 0.5rem 1rem; border-radius: 30px; text-decoration: none; color: var(--text-secondary);"><i class="fas fa-calendar-alt"></i> Current Month</a>
        </div>
    </div>
</div>

<footer><p><i class="fas fa-university"></i> BISU Candijay - Quality Assurance Office | © <?php echo date('Y'); ?> All rights reserved.</p></footer>

<!-- Modals -->
<div id="approveModal" class="modal"><div class="modal-content"><h3><i class="fas fa-check-circle" style="color: var(--success-emerald);"></i> Approve Report</h3><form method="POST"><input type="hidden" name="report_id" id="approveReportId"><input type="hidden" name="action" value="approve"><textarea name="remarks" placeholder="Remarks (optional)" rows="3"></textarea><div class="modal-actions"><button type="button" onclick="closeModals()" class="btn" style="background:#F1F5F9;">Cancel</button><button type="submit" class="btn" style="background: var(--success-emerald); color: white;">Confirm Approve</button></div></form></div></div>

<div id="rejectModal" class="modal"><div class="modal-content"><h3><i class="fas fa-times-circle" style="color: var(--accent-red);"></i> Disapprove Report</h3><form method="POST"><input type="hidden" name="report_id" id="rejectReportId"><input type="hidden" name="action" value="reject"><textarea name="remarks" placeholder="Reason for disapproval *" required rows="3"></textarea><div class="modal-actions"><button type="button" onclick="closeModals()" class="btn" style="background:#F1F5F9;">Cancel</button><button type="submit" class="btn" style="background: var(--accent-red); color: white;">Confirm Disapprove</button></div></form></div></div>

<div id="remarksModal" class="modal"><div class="modal-content"><h3><i class="fas fa-comment"></i> Disapproval Reason</h3><div id="remarksContent" style="background: #FEF2F2; padding: 16px; border-radius: 16px; margin-bottom: 20px; max-height: 300px; overflow-y: auto; font-size: 0.9rem; line-height: 1.5; color: #991B1B;"></div><div class="modal-actions"><button onclick="closeRemarksModal()" class="btn" style="background: var(--accent-teal); color: white; width: 100%; justify-content: center;">Close</button></div></div></div>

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

    // Chart
    const ctxLine = document.getElementById('lineChart').getContext('2d');
    const trendLabels = <?php echo json_encode(array_column($trend_chart_data, 'month_label')); ?>;
    const trendData = <?php echo json_encode(array_column($trend_chart_data, 'total')); ?>;
    new Chart(ctxLine, {
        type: 'line',
        data: { labels: trendLabels, datasets: [{ label: 'Total Submissions', data: trendData, borderColor: '#8B5CF6', backgroundColor: 'rgba(139,92,246,0.05)', tension: 0.3, fill: true, pointBackgroundColor: '#8B5CF6', pointRadius: 4, pointHoverRadius: 6, borderWidth: 2 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${ctx.raw} reports` } } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1, precision: 0 }, grid: { color: '#E2E8F0' } }, x: { grid: { display: false } } } }
    });

    // Tab switching with pagination reset
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');
    const tabInput = document.getElementById('tabInput');
    const pendingPageInput = document.getElementById('pendingPageInput');
    const approvedPageInput = document.getElementById('approvedPageInput');
    const rejectedPageInput = document.getElementById('rejectedPageInput');
    
    function resetPagesForTab(tabId) {
        pendingPageInput.value = 1;
        approvedPageInput.value = 1;
        rejectedPageInput.value = 1;
        tabInput.value = tabId;
        document.getElementById('periodForm').submit();
    }
    
    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const tabId = btn.dataset.tab;
            resetPagesForTab(tabId);
        });
    });

    // Global search
    const globalSearch = document.getElementById('globalSearch');
    if (globalSearch) {
        globalSearch.addEventListener('keyup', () => {
            const term = globalSearch.value.toLowerCase();
            const activeTabId = document.querySelector('.tab-btn.active').dataset.tab;
            const rows = document.querySelectorAll(`#tab-${activeTabId} tbody tr`);
            rows.forEach(row => {
                const searchText = row.dataset.search || '';
                row.style.display = searchText.includes(term) ? '' : 'none';
            });
        });
    }

    // Modal functions
    function openApproveModal(id) { document.getElementById('approveReportId').value = id; document.getElementById('approveModal').style.display = 'flex'; }
    function openRejectModal(id) { document.getElementById('rejectReportId').value = id; document.getElementById('rejectModal').style.display = 'flex'; }
    function closeModals() { document.getElementById('approveModal').style.display = 'none'; document.getElementById('rejectModal').style.display = 'none'; }
    function showRemarks(remarks) { document.getElementById('remarksContent').innerHTML = remarks.replace(/\\/g, '').replace(/\n/g, '<br>'); document.getElementById('remarksModal').style.display = 'flex'; }
    function closeRemarksModal() { document.getElementById('remarksModal').style.display = 'none'; }
    window.onclick = (e) => { if(e.target.classList.contains('modal')) closeModals(); }
    document.addEventListener('keydown', (e) => { if(e.key === 'Escape') { closeModals(); closeRemarksModal(); } });
    
    function resetPagesAndSubmit() {
        pendingPageInput.value = 1;
        approvedPageInput.value = 1;
        rejectedPageInput.value = 1;
        document.getElementById('periodForm').submit();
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