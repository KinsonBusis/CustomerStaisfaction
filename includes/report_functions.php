<?php
// includes/report_functions.php
// Report helper functions for admin_reports.php

if (function_exists('getOfficePerformanceFromDB')) {
    return;
}

require_once __DIR__ . '/../config/database.php';

/**
 * Get office performance data directly from database
 */
function getOfficePerformanceFromDB($pdo, $year, $month) {
    try {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $sql = "SELECT 
                COALESCE(fd.unit_office, 'Unknown') as office,
                COUNT(*) as feedback_count,
                COALESCE(AVG(fd.responsiveness), 0) as responsiveness,
                COALESCE(AVG(fd.reliability), 0) as reliability,
                COALESCE(AVG(fd.access_facilities), 0) as access,
                COALESCE(AVG(fd.communication), 0) as communication,
                COALESCE(AVG(fd.costs), 0) as costs,
                COALESCE(AVG(fd.integrity), 0) as integrity,
                COALESCE(AVG(fd.assurance), 0) as assurance,
                COALESCE(AVG(fd.outcome), 0) as outcome
                FROM feedback f
                JOIN feedback_details fd ON f.id = fd.feedback_id
                WHERE f.feedback_type = 'satisfaction'
                AND fd.unit_office IS NOT NULL
                AND fd.unit_office != ''
                AND DATE(fd.date_of_visit) BETWEEN :start_date AND :end_date
                GROUP BY fd.unit_office
                HAVING COUNT(*) > 0
                ORDER BY feedback_count DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':start_date' => $start_date,
            ':end_date' => $end_date
        ]);
        
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Calculate overall rating for each office
        foreach ($results as &$office) {
            $overall = ($office['responsiveness'] + $office['reliability'] + $office['access'] +
                       $office['communication'] + $office['costs'] + $office['integrity'] +
                       $office['assurance'] + $office['outcome']) / 8;
            $office['overall'] = round($overall, 2);
            
            // Add color based on rating
            if ($overall >= 4.5) $office['color'] = '#27ae60';
            elseif ($overall >= 3.5) $office['color'] = '#2980b9';
            elseif ($overall >= 2.5) $office['color'] = '#f39c12';
            elseif ($overall >= 1.5) $office['color'] = '#fd7e14';
            else $office['color'] = '#e74c3c';
        }
        
        return $results;
    } catch (Exception $e) {
        error_log("Error getting office performance: " . $e->getMessage());
        return [];
    }
}

/**
 * Get dimension analysis data directly from database
 */
function getDimensionAnalysisFromDB($pdo, $year, $month) {
    try {
        $start_date = "$year-$month-01";
        $end_date = date('Y-m-t', strtotime($start_date));
        
        $dimensions = [
            'responsiveness' => ['name' => 'Responsiveness', 'color' => '#6E1A2F'],
            'reliability' => ['name' => 'Reliability', 'color' => '#27ae60'],
            'access_facilities' => ['name' => 'Access & Facilities', 'color' => '#2980b9'],
            'communication' => ['name' => 'Communication', 'color' => '#f39c12'],
            'costs' => ['name' => 'Costs', 'color' => '#fd7e14'],
            'integrity' => ['name' => 'Integrity', 'color' => '#6f42c1'],
            'assurance' => ['name' => 'Assurance', 'color' => '#20c997'],
            'outcome' => ['name' => 'Outcome', 'color' => '#e74c3c']
        ];
        
        $results = [];
        foreach ($dimensions as $key => $dim) {
            $sql = "SELECT 
                    AVG($key) as score,
                    STDDEV($key) as std_dev,
                    COUNT(*) as count
                    FROM feedback f
                    JOIN feedback_details fd ON f.id = fd.feedback_id
                    WHERE f.feedback_type = 'satisfaction'
                    AND $key IS NOT NULL
                    AND $key > 0
                    AND DATE(fd.date_of_visit) BETWEEN :start_date AND :end_date";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $results[] = [
                'name' => $dim['name'],
                'score' => round($data['score'] ?? 0, 2),
                'std_dev' => round($data['std_dev'] ?? 0, 2),
                'color' => $dim['color'],
                'count' => $data['count'] ?? 0
            ];
        }
        
        return $results;
    } catch (Exception $e) {
        error_log("Error getting dimension analysis: " . $e->getMessage());
        return [];
    }
}

/**
 * Get yearly trends data directly from database
 */
function getYearlyTrendsFromDB($pdo, $year) {
    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        
        if ($driver == 'pgsql') {
            $sql = "SELECT 
                    EXTRACT(MONTH FROM created_at) as month,
                    COUNT(*) as total,
                    COUNT(CASE WHEN feedback_type = 'satisfaction' THEN 1 END) as satisfaction,
                    COUNT(CASE WHEN feedback_type = 'complaint' THEN 1 END) as complaints
                    FROM feedback
                    WHERE EXTRACT(YEAR FROM created_at) = :year
                    GROUP BY EXTRACT(MONTH FROM created_at)
                    ORDER BY month";
        } else {
            $sql = "SELECT 
                    MONTH(created_at) as month,
                    COUNT(*) as total,
                    SUM(CASE WHEN feedback_type = 'satisfaction' THEN 1 ELSE 0 END) as satisfaction,
                    SUM(CASE WHEN feedback_type = 'complaint' THEN 1 ELSE 0 END) as complaints
                    FROM feedback
                    WHERE YEAR(created_at) = :year
                    GROUP BY MONTH(created_at)
                    ORDER BY month";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':year' => $year]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting yearly trends: " . $e->getMessage());
        return [];
    }
}
?>