<?php
// includes/monthly_report_functions.php
// UPDATED for new schema with satisfaction_details and feedback table columns

// Guard clause to prevent redeclaration
if (function_exists('getSatisfactionDescription')) {
    return;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth_functions.php';

/**
 * Get satisfaction description based on mean score
 */
function getSatisfactionDescription($mean) {
    if ($mean >= 4.50) return 'Very Satisfactory';
    if ($mean >= 3.50) return 'Satisfactory';
    if ($mean >= 2.50) return 'Moderately Satisfactory';
    if ($mean >= 1.50) return 'Slightly Satisfactory';
    return 'Not Satisfactory';
}

/**
 * Get color code for satisfaction level
 */
function getSatisfactionColor($mean) {
    if ($mean >= 4.50) return '#28a745';
    if ($mean >= 3.50) return '#17a2b8';
    if ($mean >= 2.50) return '#ffc107';
    if ($mean >= 1.50) return '#fd7e14';
    return '#dc3545';
}

/**
 * Get Citizen's Charter Summary Data - UPDATED for new schema
 * Uses feedback table columns directly
 */
function getCitizenCharterSummary($pdo, $year, $month) {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    
    $results = [];
    $offices = getAllOffices();
    
    foreach ($offices as $office) {
        $office_id = getOfficeIdByName($office);
        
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
                AND (f.office_id = :office_id OR f.unit_office ILIKE :office OR f.served_by ILIKE :office OR f.services_availed ILIKE :office)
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
    
    if (empty($results)) {
        $results[] = [
            'office' => 'No Data Available',
            'total' => 0,
            'male' => 0, 'female' => 0,
            'citizen' => 0, 'business' => 0, 'government' => 0,
            'cc1_1' => 0, 'cc1_2' => 0, 'cc1_3' => 0, 'cc1_4' => 0,
            'cc2_1' => 0, 'cc2_2' => 0, 'cc2_3' => 0, 'cc2_4' => 0, 'cc2_5' => 0,
            'cc3_1' => 0, 'cc3_2' => 0, 'cc3_3' => 0, 'cc3_4' => 0
        ];
    }
    
    return $results;
}

/**
 * Generate Monthly Customer Satisfaction Summary Report - UPDATED for new schema
 */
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
        $office_id = getOfficeIdByName($office);
        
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
                AND (f.office_id = :office_id OR f.unit_office ILIKE :office OR f.served_by ILIKE :office OR f.services_availed ILIKE :office)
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
                'description' => getSatisfactionDescription($mean),
                'color' => getSatisfactionColor($mean)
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
            'description' => getSatisfactionDescription($overall_mean),
            'color' => getSatisfactionColor($overall_mean)
        ];
    }
    
    // Get commendations (from satisfaction only)
    $sql = "SELECT 
            COALESCE(o.office_name, f.unit_office, f.served_by, 'Unknown') as office,
            sd.commendations,
            sd.suggestions,
            f.date_of_visit
            FROM feedback f
            JOIN satisfaction_details sd ON f.id = sd.feedback_id
            LEFT JOIN offices o ON f.office_id = o.id
            WHERE f.feedback_type = 'satisfaction'
            AND (sd.commendations IS NOT NULL AND sd.commendations != '')
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
            ORDER BY COALESCE(o.office_name, f.unit_office, f.served_by), f.date_of_visit DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
    $report['commendations'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    return $report;
}

/**
 * Generate Office Monthly Report Card - UPDATED for new schema
 */
function generateOfficeMonthlyReportCard($pdo, $office, $year, $month) {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    
    // Get office_id for this office name
    $office_id = getOfficeIdByName($office);
    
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
    
    // Get CSF ratings - using feedback table and satisfaction_details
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
            AND (f.office_id = :office_id OR f.unit_office ILIKE :office OR f.served_by ILIKE :office OR f.services_availed ILIKE :office)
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
    
    // Get Citizen Charter data for this office
    $cc_sql = "SELECT 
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
    
    $stmt = $pdo->prepare($cc_sql);
    $stmt->execute([
        ':office_id' => $office_id,
        ':office' => '%' . $office . '%',
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ]);
    $report['citizen_charter'] = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get commendations for this office
    $comm_sql = "SELECT 
            sd.commendations,
            sd.suggestions,
            f.date_of_visit
            FROM feedback f
            JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.feedback_type = 'satisfaction'
            AND (f.office_id = :office_id OR f.unit_office ILIKE :office)
            AND (sd.commendations IS NOT NULL AND sd.commendations != '')
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
            ORDER BY f.date_of_visit DESC";
    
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

/**
 * Get Yearly Trend Analysis - UPDATED for new schema
 */
function getYearlyTrendAnalysis($pdo, $year) {
    $sql = "SELECT 
            EXTRACT(MONTH FROM f.date_of_visit) as month,
            COUNT(*) as total_count,
            AVG((sd.responsiveness + sd.reliability + sd.access_facilities + 
                 sd.communication + sd.costs + sd.integrity + sd.assurance + sd.outcome) / 8.0) as avg_satisfaction
            FROM feedback f
            JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.feedback_type = 'satisfaction'
            AND EXTRACT(YEAR FROM f.date_of_visit) = :year
            GROUP BY EXTRACT(MONTH FROM f.date_of_visit)
            ORDER BY month";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':year' => $year]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Get Quality Dimension Analysis - UPDATED for new schema
 */
function getQualityDimensionAnalysis($pdo, $year, $month) {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    
    $dimensions = [
        ['name' => 'Responsiveness', 'field' => 'responsiveness', 'color' => '#9B111E'],
        ['name' => 'Reliability', 'field' => 'reliability', 'color' => '#17a2b8'],
        ['name' => 'Access & Facilities', 'field' => 'access_facilities', 'color' => '#28a745'],
        ['name' => 'Communication', 'field' => 'communication', 'color' => '#ffc107'],
        ['name' => 'Costs', 'field' => 'costs', 'color' => '#fd7e14'],
        ['name' => 'Integrity', 'field' => 'integrity', 'color' => '#6f42c1'],
        ['name' => 'Assurance', 'field' => 'assurance', 'color' => '#20c997'],
        ['name' => 'Outcome', 'field' => 'outcome', 'color' => '#dc3545']
    ];
    
    $results = [];
    
    foreach ($dimensions as $dim) {
        $sql = "SELECT 
                AVG(sd.{$dim['field']}) as score,
                STDDEV(sd.{$dim['field']}) as std_dev
                FROM feedback f
                JOIN satisfaction_details sd ON f.id = sd.feedback_id
                WHERE f.feedback_type = 'satisfaction'
                AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $dim['score'] = round($data['score'] ?? 0, 2);
        $dim['std_dev'] = round($data['std_dev'] ?? 0, 2);
        $results[] = $dim;
    }
    
    return $results;
}

/**
 * Get Monthly Performance Metrics - UPDATED for new schema
 */
function getMonthlyPerformanceMetrics($pdo, $year, $month) {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    
    $metrics = [];
    
    $sql = "SELECT 
            COUNT(*) as total_feedback,
            COUNT(DISTINCT f.user_id) as unique_users,
            SUM(CASE WHEN f.is_anonymous = TRUE THEN 1 ELSE 0 END) as anonymous_count,
            AVG((sd.responsiveness + sd.reliability + sd.access_facilities + 
                 sd.communication + sd.costs + sd.integrity + sd.assurance + sd.outcome) / 8.0) as avg_satisfaction
            FROM feedback f
            JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.feedback_type = 'satisfaction'
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Previous month
    $prev_month = date('Y-m', strtotime("$year-$month -1 month"));
    $prev_start = $prev_month . '-01';
    $prev_end = date('Y-m-t', strtotime($prev_start));
    
    $sql = "SELECT 
            COUNT(*) as total_feedback,
            AVG((sd.responsiveness + sd.reliability + sd.access_facilities + 
                 sd.communication + sd.costs + sd.integrity + sd.assurance + sd.outcome) / 8.0) as avg_satisfaction
            FROM feedback f
            JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.feedback_type = 'satisfaction'
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':start_date' => $prev_start, ':end_date' => $prev_end]);
    $previous = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $metrics['total_feedback'] = (int)($current['total_feedback'] ?? 0);
    $metrics['unique_users'] = (int)($current['unique_users'] ?? 0);
    $metrics['anonymous_count'] = (int)($current['anonymous_count'] ?? 0);
    $metrics['avg_satisfaction'] = round($current['avg_satisfaction'] ?? 0, 2);
    
    $metrics['feedback_growth'] = 0;
    if (($previous['total_feedback'] ?? 0) > 0) {
        $metrics['feedback_growth'] = round((($metrics['total_feedback'] - $previous['total_feedback']) / $previous['total_feedback']) * 100, 1);
    }
    
    $metrics['satisfaction_growth'] = 0;
    if (($previous['avg_satisfaction'] ?? 0) > 0) {
        $metrics['satisfaction_growth'] = round($metrics['avg_satisfaction'] - $previous['avg_satisfaction'], 2);
    }
    
    return $metrics;
}

/**
 * Get Office Performance Summary by Office ID - UPDATED for new schema
 */
function getOfficePerformanceSummary($pdo, $office_id, $year, $month) {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    
    $sql = "SELECT 
            COUNT(*) as total_feedback,
            COUNT(CASE WHEN f.feedback_type = 'satisfaction' THEN 1 END) as satisfaction_count,
            COUNT(CASE WHEN f.feedback_type = 'complaint' THEN 1 END) as complaint_count,
            AVG(CASE WHEN f.feedback_type = 'satisfaction' THEN 
                (sd.responsiveness + sd.reliability + sd.access_facilities + 
                 sd.communication + sd.costs + sd.integrity + sd.assurance + sd.outcome) / 8.0 
                ELSE NULL END) as avg_rating
            FROM feedback f
            LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id
            WHERE f.office_id = :office_id
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':office_id' => $office_id,
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ]);
    
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Export Analytics to CSV - UPDATED for new schema
 */
function exportAnalyticsToCSV($pdo, $year, $month, $type = 'summary') {
    $month_name = date('F', mktime(0, 0, 0, $month, 1));
    $filename = "BISU_Analytics_{$month_name}_{$year}_{$type}.csv";
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    
    if ($type == 'summary') {
        fputcsv($output, ['BOHOL ISLAND STATE UNIVERSITY - CANDIJAY CAMPUS']);
        fputcsv($output, ['MONTHLY ANALYTICS SUMMARY']);
        fputcsv($output, ["Month: {$month_name} {$year}"]);
        fputcsv($output, []);
        
        $metrics = getMonthlyPerformanceMetrics($pdo, $year, $month);
        fputcsv($output, ['KEY METRICS']);
        fputcsv($output, ['Metric', 'Value']);
        fputcsv($output, ['Total Feedback', $metrics['total_feedback']]);
        fputcsv($output, ['Average Satisfaction', $metrics['avg_satisfaction']]);
        fputcsv($output, ['Unique Users', $metrics['unique_users']]);
        fputcsv($output, ['Anonymous Count', $metrics['anonymous_count']]);
        fputcsv($output, ['Feedback Growth (%)', $metrics['feedback_growth']]);
        fputcsv($output, ['Satisfaction Growth', $metrics['satisfaction_growth']]);
        fputcsv($output, []);
        
        $dimensions = getQualityDimensionAnalysis($pdo, $year, $month);
        fputcsv($output, ['QUALITY DIMENSIONS']);
        fputcsv($output, ['Dimension', 'Score', 'Standard Deviation']);
        foreach ($dimensions as $dim) {
            fputcsv($output, [$dim['name'], $dim['score'], $dim['std_dev']]);
        }
    }
    
    fclose($output);
    exit();
}

/**
 * Get Feedback by Office ID - Monthly - UPDATED for new schema
 */
function getFeedbackByOfficeIdMonthly($pdo, $office_id, $year, $month) {
    $start_date = "$year-$month-01";
    $end_date = date('Y-m-t', strtotime($start_date));
    
    $sql = "SELECT f.*, sd.*, u.username, u.full_name
            FROM feedback f
            LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id
            LEFT JOIN users u ON f.user_id = u.id
            WHERE f.office_id = :office_id
            AND DATE(f.date_of_visit) BETWEEN :start_date AND :end_date
            ORDER BY f.date_of_visit DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':office_id' => $office_id,
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ]);
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

?>