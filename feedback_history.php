<?php
// feedback_history.php - FULLY FIXED for new schema
session_start();
require_once 'includes/auth_functions.php';
require_once 'includes/init.php';
require_once 'includes/feedback_functions.php';
require_once 'includes/stats_functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Redirect admin to admin view if needed
if (isset($_SESSION['account_type']) && $_SESSION['account_type'] === 'admin') {
    header("Location: admin_feedback.php");
    exit();
}

$pdo = getDBConnection();
$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['full_name'] ?? 'User';
$user_office = $_SESSION['office'] ?? '';
$user_office_id = $_SESSION['office_id'] ?? null;

// Pagination settings
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$offset = ($page - 1) * $per_page;

// Get filter parameters
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : 'all';
$filter_date_from = isset($_GET['filter_date_from']) ? $_GET['filter_date_from'] : '';
$filter_date_to = isset($_GET['filter_date_to']) ? $_GET['filter_date_to'] : '';
$filter_office = isset($_GET['filter_office']) ? $_GET['filter_office'] : '';
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'date_desc';

/**
 * Get distinct offices from user's feedback - FIXED for new schema
 */
function getDistinctOfficesSafely($user_id) {
    $pdo = getDBConnection();
    
    try {
        $offices = [];
        
        // Get offices from unit_office field in feedback table (satisfaction)
        $stmt = $pdo->prepare("SELECT DISTINCT f.unit_office 
                               FROM feedback f 
                               WHERE f.user_id = ? 
                               AND f.feedback_type = 'satisfaction' 
                               AND f.unit_office IS NOT NULL 
                               AND f.unit_office != ''
                               ORDER BY f.unit_office");
        $stmt->execute([$user_id]);
        $offices = array_merge($offices, $stmt->fetchAll(PDO::FETCH_COLUMN));
        
        // Get offices from office_id foreign key (satisfaction)
        $stmt2 = $pdo->prepare("SELECT DISTINCT o.office_name 
                                FROM feedback f 
                                LEFT JOIN offices o ON f.office_id = o.id
                                WHERE f.user_id = ? 
                                AND f.feedback_type = 'satisfaction' 
                                AND f.office_id IS NOT NULL
                                ORDER BY o.office_name");
        $stmt2->execute([$user_id]);
        $offices = array_merge($offices, $stmt2->fetchAll(PDO::FETCH_COLUMN));
        
        // Get offices from place_of_incident field (complaint)
        $stmt3 = $pdo->prepare("SELECT DISTINCT f.place_of_incident 
                                FROM feedback f 
                                WHERE f.user_id = ? 
                                AND f.feedback_type = 'complaint' 
                                AND f.place_of_incident IS NOT NULL 
                                AND f.place_of_incident != ''
                                ORDER BY f.place_of_incident");
        $stmt3->execute([$user_id]);
        $offices = array_merge($offices, $stmt3->fetchAll(PDO::FETCH_COLUMN));
        
        // Remove duplicates and null values
        $offices = array_unique(array_filter($offices));
        return array_values($offices);
        
    } catch (PDOException $e) {
        error_log("Office column error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get user feedback with advanced filtering and pagination - FIXED for new schema
 */
function getUserFeedbackHistory($user_id, $filters, $limit, $offset) {
    $pdo = getDBConnection();
    
    $sql = "SELECT 
            f.id, 
            f.feedback_type, 
            f.created_at, 
            f.is_anonymous, 
            f.status,
            -- Satisfaction fields
            f.unit_office,
            f.date_of_visit,
            f.services_availed,
            f.served_by,
            f.client_type,
            f.sex as satisfaction_sex,
            f.region_of_residence,
            -- Satisfaction ratings
            sd.responsiveness,
            sd.reliability,
            sd.access_facilities,
            sd.communication,
            sd.costs,
            sd.integrity,
            sd.assurance,
            sd.outcome,
            sd.commendations,
            sd.suggestions,
            sd.cc1, sd.cc2, sd.cc3,
            -- Complaint fields
            f.place_of_incident,
            f.complaint_person,
            f.age,
            f.address,
            f.civil_status,
            f.contact_details,
            f.complainant_name,
            f.date_of_incident,
            f.time_of_incident,
            -- Complaint details
            cd.act_complained,
            cd.narrative_report as complaint_narrative,
            cd.expected_outcome,
            cd.proof_evidence,
            -- Office info
            o.office_name as resolved_office_name,
            CASE 
                WHEN f.feedback_type = 'satisfaction' THEN COALESCE(o.office_name, f.unit_office)
                ELSE f.place_of_incident
            END as location,
            CASE 
                WHEN f.feedback_type = 'satisfaction' THEN 
                    ROUND((COALESCE(sd.responsiveness, 0) + COALESCE(sd.reliability, 0) + 
                     COALESCE(sd.access_facilities, 0) + COALESCE(sd.communication, 0) + 
                     COALESCE(sd.costs, 0) + COALESCE(sd.integrity, 0) + 
                     COALESCE(sd.assurance, 0) + COALESCE(sd.outcome, 0)) / 8.0, 2)
                ELSE NULL
            END as avg_rating,
            CASE 
                WHEN f.is_anonymous = TRUE THEN 'Yes'
                ELSE 'No'
            END as anonymous,
            TO_CHAR(f.created_at, 'FMMonth DD, YYYY') as submitted_date,
            TO_CHAR(f.created_at, 'HH12:MI AM') as submitted_time
            FROM feedback f 
            LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
            LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
            LEFT JOIN offices o ON f.office_id = o.id
            WHERE f.user_id = :user_id";
    
    $params = [':user_id' => $user_id];
    
    // Apply type filter
    if ($filters['type'] && $filters['type'] !== 'all') {
        $sql .= " AND f.feedback_type = :type";
        $params[':type'] = $filters['type'];
    }
    
    // Apply search
    if (!empty($filters['search'])) {
        $sql .= " AND (f.id::TEXT LIKE :search OR 
            f.unit_office ILIKE :search OR 
            o.office_name ILIKE :search OR
            f.place_of_incident ILIKE :search OR 
            f.services_availed ILIKE :search OR 
            f.complaint_person ILIKE :search OR 
            cd.act_complained ILIKE :search OR
            sd.commendations ILIKE :search OR
            sd.suggestions ILIKE :search)";
        $params[':search'] = '%' . $filters['search'] . '%';
    }
    
    // Apply date range filters
    if (!empty($filters['date_from'])) {
        $sql .= " AND DATE(f.created_at) >= :date_from";
        $params[':date_from'] = $filters['date_from'];
    }
    
    if (!empty($filters['date_to'])) {
        $sql .= " AND DATE(f.created_at) <= :date_to";
        $params[':date_to'] = $filters['date_to'];
    }
    
    // Apply office filter
    if (!empty($filters['office']) && $filters['office'] !== 'all') {
        $sql .= " AND (f.unit_office = :office OR o.office_name = :office OR f.place_of_incident = :office)";
        $params[':office'] = $filters['office'];
    }
    
    // Apply sorting
    switch ($filters['sort_by']) {
        case 'date_asc':
            $sql .= " ORDER BY f.created_at ASC";
            break;
        case 'type_asc':
            $sql .= " ORDER BY f.feedback_type ASC, f.created_at DESC";
            break;
        case 'type_desc':
            $sql .= " ORDER BY f.feedback_type DESC, f.created_at DESC";
            break;
        case 'rating_asc':
            $sql .= " ORDER BY avg_rating ASC NULLS LAST, f.created_at DESC";
            break;
        case 'rating_desc':
            $sql .= " ORDER BY avg_rating DESC NULLS LAST, f.created_at DESC";
            break;
        default:
            $sql .= " ORDER BY f.created_at DESC";
    }
    
    // Add pagination
    $sql .= " LIMIT :limit OFFSET :offset";
    $params[':limit'] = $limit;
    $params[':offset'] = $offset;
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Get total count for pagination - FIXED for new schema
 */
function getTotalFeedbackCount($user_id, $filters) {
    $pdo = getDBConnection();
    
    $sql = "SELECT COUNT(*) as total FROM feedback f 
            LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
            LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
            LEFT JOIN offices o ON f.office_id = o.id
            WHERE f.user_id = :user_id";
    
    $params = [':user_id' => $user_id];
    
    if ($filters['type'] && $filters['type'] !== 'all') {
        $sql .= " AND f.feedback_type = :type";
        $params[':type'] = $filters['type'];
    }
    
    if (!empty($filters['search'])) {
        $sql .= " AND (f.id::TEXT LIKE :search OR 
            f.unit_office ILIKE :search OR 
            o.office_name ILIKE :search OR
            f.place_of_incident ILIKE :search OR 
            f.services_availed ILIKE :search OR 
            f.complaint_person ILIKE :search OR 
            cd.act_complained ILIKE :search OR
            sd.commendations ILIKE :search OR
            sd.suggestions ILIKE :search)";
        $params[':search'] = '%' . $filters['search'] . '%';
    }
    
    if (!empty($filters['date_from'])) {
        $sql .= " AND DATE(f.created_at) >= :date_from";
        $params[':date_from'] = $filters['date_from'];
    }
    
    if (!empty($filters['date_to'])) {
        $sql .= " AND DATE(f.created_at) <= :date_to";
        $params[':date_to'] = $filters['date_to'];
    }
    
    if (!empty($filters['office']) && $filters['office'] !== 'all') {
        $sql .= " AND (f.unit_office = :office OR o.office_name = :office OR f.place_of_incident = :office)";
        $params[':office'] = $filters['office'];
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    return $result['total'] ?? 0;
}

/**
 * Get submission statistics - FIXED for new schema
 */
function getSubmissionStats($user_id) {
    $pdo = getDBConnection();
    
    $sql = "SELECT 
            COUNT(*) as total_submissions,
            COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as total_satisfaction,
            COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as total_complaints,
            COUNT(CASE WHEN f.is_anonymous = TRUE THEN 1 END) as anonymous_count,
            MAX(f.created_at) as last_submission,
            COUNT(CASE WHEN DATE(f.created_at) = CURRENT_DATE THEN 1 END) as today_count,
            COUNT(CASE WHEN EXTRACT(WEEK FROM f.created_at) = EXTRACT(WEEK FROM CURRENT_DATE) 
                       AND EXTRACT(YEAR FROM f.created_at) = EXTRACT(YEAR FROM CURRENT_DATE) THEN 1 END) as week_count,
            COUNT(CASE WHEN EXTRACT(MONTH FROM f.created_at) = EXTRACT(MONTH FROM CURRENT_DATE) 
                       AND EXTRACT(YEAR FROM f.created_at) = EXTRACT(YEAR FROM CURRENT_DATE) THEN 1 END) as month_count
            FROM feedback f
            WHERE f.user_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$user_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    return [
        'total_submissions' => (int)($result['total_submissions'] ?? 0),
        'total_satisfaction' => (int)($result['total_satisfaction'] ?? 0),
        'total_complaints' => (int)($result['total_complaints'] ?? 0),
        'anonymous_count' => (int)($result['anonymous_count'] ?? 0),
        'last_submission' => $result['last_submission'] ?? null,
        'today_count' => (int)($result['today_count'] ?? 0),
        'week_count' => (int)($result['week_count'] ?? 0),
        'month_count' => (int)($result['month_count'] ?? 0)
    ];
}

/**
 * Export feedback to CSV - FIXED for new schema
 */
function exportFeedbackToCSV($user_id, $filters) {
    $pdo = getDBConnection();
    
    $sql = "SELECT f.id, f.feedback_type, f.created_at,
            CASE 
                WHEN f.feedback_type = 'satisfaction' THEN COALESCE(o.office_name, f.unit_office)
                ELSE f.place_of_incident
            END as location,
            CASE 
                WHEN f.feedback_type = 'satisfaction' THEN 
                    ROUND((COALESCE(sd.responsiveness, 0) + COALESCE(sd.reliability, 0) + 
                     COALESCE(sd.access_facilities, 0) + COALESCE(sd.communication, 0) + 
                     COALESCE(sd.costs, 0) + COALESCE(sd.integrity, 0) + 
                     COALESCE(sd.assurance, 0) + COALESCE(sd.outcome, 0)) / 8.0, 2)
                ELSE NULL
            END as avg_rating,
            CASE WHEN f.is_anonymous = TRUE THEN 'Yes' ELSE 'No' END as anonymous
            FROM feedback f
            LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
            LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
            LEFT JOIN offices o ON f.office_id = o.id
            WHERE f.user_id = :user_id";
    
    $params = [':user_id' => $user_id];
    
    if ($filters['type'] && $filters['type'] !== 'all') {
        $sql .= " AND f.feedback_type = :type";
        $params[':type'] = $filters['type'];
    }
    
    if (!empty($filters['date_from'])) {
        $sql .= " AND DATE(f.created_at) >= :date_from";
        $params[':date_from'] = $filters['date_from'];
    }
    
    if (!empty($filters['date_to'])) {
        $sql .= " AND DATE(f.created_at) <= :date_to";
        $params[':date_to'] = $filters['date_to'];
    }
    
    $sql .= " ORDER BY f.created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Prepare filters array
$filters = [
    'type' => $filter_type,
    'date_from' => $filter_date_from,
    'date_to' => $filter_date_to,
    'office' => $filter_office,
    'search' => $search_term,
    'sort_by' => $sort_by
];

// Get filtered feedback with pagination
$feedbacks = getUserFeedbackHistory($user_id, $filters, $per_page, $offset);
$total_records = getTotalFeedbackCount($user_id, $filters);
$total_pages = ceil($total_records / $per_page);

// Get distinct offices for filter dropdown
$offices = getDistinctOfficesSafely($user_id);

// Get submission statistics
$stats = getSubmissionStats($user_id);

// Handle export request
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $export_data = exportFeedbackToCSV($user_id, $filters);
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=feedback_history_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    
    fputcsv($output, [
        'ID', 'Type', 'Date', 'Location/Office', 'Rating', 'Anonymous', 'Status'
    ]);
    
    foreach ($export_data as $row) {
        fputcsv($output, [
            '#' . str_pad($row['id'], 4, '0', STR_PAD_LEFT),
            ucfirst($row['feedback_type']),
            date('Y-m-d H:i', strtotime($row['created_at'])),
            $row['location'] ?? 'N/A',
            $row['avg_rating'] ? number_format($row['avg_rating'], 1) : 'N/A',
            $row['anonymous'],
            $row['status'] ?? 'pending'
        ]);
    }
    
    fclose($output);
    exit();
}

// Check for messages in session
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback History | BISU Candijay Feedback System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f0f2f5;
            color: #1a1a2e;
        }

        .history-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        /* Header Section */
        .page-header {
            background: linear-gradient(135deg, #9B111E, #7A0D16);
            border-radius: 24px;
            padding: 2rem;
            margin-bottom: 2rem;
            color: white;
            box-shadow: 0 10px 30px rgba(155, 17, 30, 0.2);
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .page-header h1 i {
            font-size: 2rem;
        }

        .page-header p {
            opacity: 0.9;
            font-size: 1rem;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            transition: transform 0.3s, box-shadow 0.3s;
            border: 1px solid rgba(155, 17, 30, 0.1);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(155, 17, 30, 0.15);
        }

        .stat-icon {
            font-size: 2.5rem;
            color: #9B111E;
            margin-bottom: 0.75rem;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            color: #1a1a2e;
            margin-bottom: 0.25rem;
        }

        .stat-label {
            font-size: 0.85rem;
            color: #666;
            font-weight: 500;
        }

        /* Filter Bar */
        .filter-bar {
            background: white;
            border-radius: 20px;
            padding: 1.25rem 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            border: 1px solid #e0e0e0;
        }

        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: flex-end;
        }

        .filter-group {
            flex: 1;
            min-width: 150px;
        }

        .filter-group label {
            display: block;
            font-size: 0.75rem;
            font-weight: 600;
            color: #666;
            margin-bottom: 0.25rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 0.6rem 0.8rem;
            border: 1px solid #ddd;
            border-radius: 12px;
            font-size: 0.85rem;
            font-family: 'Inter', sans-serif;
            background: #f9f9f9;
            transition: all 0.3s;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #9B111E;
            box-shadow: 0 0 0 3px rgba(155, 17, 30, 0.1);
            background: white;
        }

        .btn-filter {
            background: #9B111E;
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 0.85rem;
        }

        .btn-filter:hover {
            background: #7A0D16;
            transform: translateY(-2px);
        }

        .btn-reset {
            background: #6c757d;
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
            font-size: 0.85rem;
            text-align: center;
        }

        .btn-reset:hover {
            background: #5a6268;
        }

        .btn-export {
            background: #28a745;
            color: white;
            border: none;
            padding: 0.6rem 1.2rem;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem;
        }

        .btn-export:hover {
            background: #218838;
        }

        /* Table Styles */
        .feedback-table-container {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            border: 1px solid #e0e0e0;
        }

        .feedback-table {
            width: 100%;
            border-collapse: collapse;
        }

        .feedback-table th {
            background: #f8f9fa;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.85rem;
            color: #555;
            border-bottom: 2px solid #e0e0e0;
        }

        .feedback-table td {
            padding: 1rem;
            border-bottom: 1px solid #f0f0f0;
            font-size: 0.9rem;
            vertical-align: top;
        }

        .feedback-table tr:hover {
            background: #fafafa;
        }

        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        .status-approved {
            background: #d4edda;
            color: #155724;
        }

        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }

        .type-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .type-satisfaction {
            background: #d1ecf1;
            color: #0c5460;
        }

        .type-complaint {
            background: #f8d7da;
            color: #721c24;
        }

        .anonymous-badge {
            background: #e2e3e5;
            color: #383d41;
        }

        /* Rating Stars */
        .rating-stars {
            color: #ffc107;
            font-size: 0.8rem;
            letter-spacing: 2px;
        }

        .rating-value {
            font-weight: 600;
            margin-left: 0.25rem;
            font-size: 0.8rem;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-view {
            background: #9B111E;
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.75rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }

        .btn-view:hover {
            background: #7A0D16;
        }

        .btn-edit {
            background: #17a2b8;
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.75rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }

        .btn-edit:hover {
            background: #138496;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 0.5rem;
            padding: 1.5rem;
            flex-wrap: wrap;
        }

        .pagination a, .pagination span {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            color: #9B111E;
            font-weight: 500;
            transition: all 0.3s;
            border: 1px solid #e0e0e0;
            background: white;
        }

        .pagination a:hover {
            background: #9B111E;
            color: white;
            border-color: #9B111E;
        }

        .pagination .active {
            background: #9B111E;
            color: white;
            border-color: #9B111E;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #666;
        }

        .empty-state i {
            font-size: 3rem;
            color: #ccc;
            margin-bottom: 1rem;
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .feedback-table-container {
            animation: fadeIn 0.4s ease-out;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .history-container {
                padding: 1rem;
            }
            
            .page-header {
                padding: 1.5rem;
            }
            
            .page-header h1 {
                font-size: 1.5rem;
            }
            
            .filter-group {
                min-width: 100%;
            }
            
            .feedback-table {
                font-size: 0.8rem;
            }
            
            .feedback-table th,
            .feedback-table td {
                padding: 0.75rem;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }

        /* Print Styles */
        @media print {
            .filter-bar, .action-buttons, .pagination, .btn-export, .stats-grid {
                display: none;
            }
            
            .feedback-table-container {
                box-shadow: none;
            }
            
            body {
                background: white;
            }
        }
    </style>
</head>
<body>
    <div class="history-container">
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-history"></i>
                My Feedback History
            </h1>
            <p>Track and manage all your submitted feedback and complaints</p>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-pen-alt"></i></div>
                <div class="stat-number"><?php echo number_format($stats['total_submissions']); ?></div>
                <div class="stat-label">Total Submissions</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-smile"></i></div>
                <div class="stat-number"><?php echo number_format($stats['total_satisfaction']); ?></div>
                <div class="stat-label">Satisfaction</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-frown"></i></div>
                <div class="stat-number"><?php echo number_format($stats['total_complaints']); ?></div>
                <div class="stat-label">Complaints</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-user-secret"></i></div>
                <div class="stat-number"><?php echo number_format($stats['anonymous_count']); ?></div>
                <div class="stat-label">Anonymous</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-calendar-week"></i></div>
                <div class="stat-number"><?php echo number_format($stats['week_count']); ?></div>
                <div class="stat-label">This Week</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-calendar-alt"></i></div>
                <div class="stat-number"><?php echo number_format($stats['month_count']); ?></div>
                <div class="stat-label">This Month</div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <form method="GET" class="filter-form">
                <div class="filter-group">
                    <label><i class="fas fa-filter"></i> Feedback Type</label>
                    <select name="filter_type">
                        <option value="all" <?php echo $filter_type == 'all' ? 'selected' : ''; ?>>All Types</option>
                        <option value="satisfaction" <?php echo $filter_type == 'satisfaction' ? 'selected' : ''; ?>>Satisfaction</option>
                        <option value="complaint" <?php echo $filter_type == 'complaint' ? 'selected' : ''; ?>>Complaint</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label><i class="fas fa-building"></i> Office</label>
                    <select name="filter_office">
                        <option value="">All Offices</option>
                        <?php foreach ($offices as $office): ?>
                            <option value="<?php echo htmlspecialchars($office); ?>" <?php echo $filter_office == $office ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($office); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label><i class="fas fa-calendar"></i> Date From</label>
                    <input type="date" name="filter_date_from" value="<?php echo htmlspecialchars($filter_date_from); ?>">
                </div>
                
                <div class="filter-group">
                    <label><i class="fas fa-calendar"></i> Date To</label>
                    <input type="date" name="filter_date_to" value="<?php echo htmlspecialchars($filter_date_to); ?>">
                </div>
                
                <div class="filter-group">
                    <label><i class="fas fa-search"></i> Search</label>
                    <input type="text" name="search" placeholder="Search by ID, office, or details..." value="<?php echo htmlspecialchars($search_term); ?>">
                </div>
                
                <div class="filter-group">
                    <label><i class="fas fa-sort"></i> Sort By</label>
                    <select name="sort_by">
                        <option value="date_desc" <?php echo $sort_by == 'date_desc' ? 'selected' : ''; ?>>Newest First</option>
                        <option value="date_asc" <?php echo $sort_by == 'date_asc' ? 'selected' : ''; ?>>Oldest First</option>
                        <option value="type_asc" <?php echo $sort_by == 'type_asc' ? 'selected' : ''; ?>>Type (A-Z)</option>
                        <option value="type_desc" <?php echo $sort_by == 'type_desc' ? 'selected' : ''; ?>>Type (Z-A)</option>
                        <option value="rating_desc" <?php echo $sort_by == 'rating_desc' ? 'selected' : ''; ?>>Highest Rated</option>
                        <option value="rating_asc" <?php echo $sort_by == 'rating_asc' ? 'selected' : ''; ?>>Lowest Rated</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>&nbsp;</label>
                    <div style="display: flex; gap: 0.5rem;">
                        <button type="submit" class="btn-filter"><i class="fas fa-search"></i> Apply</button>
                        <a href="feedback_history.php" class="btn-reset"><i class="fas fa-undo"></i> Reset</a>
                        <a href="?export=csv&<?php echo http_build_query(array_filter($filters)); ?>" class="btn-export"><i class="fas fa-download"></i> Export</a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Feedback Table -->
        <div class="feedback-table-container">
            <?php if (empty($feedbacks)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>No Feedback Found</h3>
                    <p>You haven't submitted any feedback yet, or no results match your filters.</p>
                    <a href="user_dashboard.php" class="btn-filter" style="display: inline-block; margin-top: 1rem;">
                        <i class="fas fa-plus"></i> Submit Feedback
                    </a>
                </div>
            <?php else: ?>
                <table class="feedback-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Type</th>
                            <th>Date Submitted</th>
                            <th>Location/Office</th>
                            <th>Rating</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($feedbacks as $feedback): ?>
                            <tr>
                                <td>#<?php echo str_pad($feedback['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                <td>
                                    <span class="type-badge type-<?php echo $feedback['feedback_type']; ?>">
                                        <?php echo ucfirst($feedback['feedback_type']); ?>
                                    </span>
                                    <?php if ($feedback['anonymous'] === 'Yes'): ?>
                                        <span class="type-badge anonymous-badge" style="margin-left: 0.25rem;">
                                            <i class="fas fa-user-secret"></i> Anonymous
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?php echo $feedback['submitted_date']; ?></div>
                                    <small style="color: #666;"><?php echo $feedback['submitted_time']; ?></small>
                                </td>
                                <td>
                                    <?php 
                                    $location = '';
                                    if ($feedback['feedback_type'] === 'satisfaction') {
                                        $location = $feedback['unit_office'] ?? $feedback['resolved_office_name'] ?? 'N/A';
                                    } else {
                                        $location = $feedback['place_of_incident'] ?? 'N/A';
                                    }
                                    echo htmlspecialchars($location);
                                    ?>
                                </td>
                                <td>
                                    <?php if ($feedback['feedback_type'] === 'satisfaction' && $feedback['avg_rating'] > 0): ?>
                                        <div class="rating-stars">
                                            <?php 
                                            $rating = round($feedback['avg_rating']);
                                            for ($i = 1; $i <= 5; $i++): 
                                                echo $i <= $rating ? '★' : '☆';
                                            endfor;
                                            ?>
                                            <span class="rating-value">(<?php echo number_format($feedback['avg_rating'], 1); ?>)</span>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #999;">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $feedback['status']; ?>">
                                        <?php echo ucfirst($feedback['status']); ?>
                                    </span>
                                </td>
                                <td class="action-buttons">
                                    <a href="view_feedback.php?id=<?php echo $feedback['id']; ?>" class="btn-view">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                    <?php if ($feedback['status'] === 'pending' && $feedback['feedback_type'] === 'complaint'): ?>
                                        <a href="edit_complaint.php?id=<?php echo $feedback['id']; ?>" class="btn-edit">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query(array_filter($filters)); ?>">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                    <?php endif; ?>
                    
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    
                    for ($i = $start_page; $i <= $end_page; $i++): 
                        $active_class = ($i == $page) ? 'active' : '';
                    ?>
                        <a href="?page=<?php echo $i; ?>&<?php echo http_build_query(array_filter($filters)); ?>" class="<?php echo $active_class; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query(array_filter($filters)); ?>">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>