<?php
// includes/feedback_functions.php - COMPLETE VERSION WITH USER CONFIRMATION NOTIFICATIONS

// Check if already included
if (function_exists('saveSatisfactionFeedback')) {
    return;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/notification_functions.php';

// ============================================
// VALIDATION FUNCTIONS
// ============================================

/**
 * Validate satisfaction feedback data
 */
function validateSatisfactionFeedback($data) {
    $errors = [];
    
    $required_fields = [
        'unit_office' => 'Unit/Office',
        'date_of_visit' => 'Date of Visit',
        'services_availed' => 'Services Availed',
        'responsiveness' => 'Responsiveness',
        'reliability' => 'Reliability',
        'access_facilities' => 'Access to Facilities',
        'communication' => 'Communication',
        'costs' => 'Costs',
        'integrity' => 'Integrity',
        'assurance' => 'Assurance',
        'outcome' => 'Outcome'
    ];
    
    foreach ($required_fields as $field => $label) {
        if (!isset($data[$field]) || trim($data[$field]) === '') {
            $errors[] = "$label is required";
        }
    }
    
    $rating_fields = [
        'responsiveness', 'reliability', 'access_facilities',
        'communication', 'costs', 'integrity', 'assurance', 'outcome'
    ];
    
    foreach ($rating_fields as $field) {
        if (isset($data[$field]) && (!is_numeric($data[$field]) || $data[$field] < 1 || $data[$field] > 5)) {
            $errors[] = ucfirst(str_replace('_', ' ', $field)) . " must be between 1 and 5";
        }
    }
    
    if (!empty($data['date_of_visit'])) {
        $date = DateTime::createFromFormat('Y-m-d', $data['date_of_visit']);
        if (!$date || $date->format('Y-m-d') !== $data['date_of_visit']) {
            $errors[] = "Invalid date format for Date of Visit";
        } elseif ($date > new DateTime()) {
            $errors[] = "Date of Visit cannot be in the future";
        }
    }
    
    return $errors;
}

/**
 * Validate complaint feedback data
 */
function validateComplaintFeedback($data) {
    $errors = [];
    
    $required_fields = [
        'complaint_person' => 'Person Complained',
        'date_of_incident' => 'Date of Incident',
        'time_of_incident' => 'Time of Incident',
        'place_of_incident' => 'Place of Incident',
        'act_complained' => 'Act Complained',
        'narrative_report' => 'Narrative Report',
        'expected_outcome' => 'Expected Outcome'
    ];
    
    foreach ($required_fields as $field => $label) {
        if (!isset($data[$field]) || trim($data[$field]) === '') {
            $errors[] = "$label is required";
        }
    }
    
    if (!empty($data['age']) && (!is_numeric($data['age']) || $data['age'] < 1 || $data['age'] > 120)) {
        $errors[] = "Age must be between 1 and 120";
    }
    
    if (!empty($data['date_of_incident'])) {
        $date = DateTime::createFromFormat('Y-m-d', $data['date_of_incident']);
        if (!$date || $date->format('Y-m-d') !== $data['date_of_incident']) {
            $errors[] = "Invalid date format for Date of Incident";
        } elseif ($date > new DateTime()) {
            $errors[] = "Date of Incident cannot be in the future";
        }
    }
    
    return $errors;
}

// ============================================
// USER CONFIRMATION NOTIFICATION
// ============================================

/**
 * Send confirmation notification to user when they submit feedback
 */
function sendUserSubmissionConfirmation($user_id, $feedback_id, $feedback_type) {
    try {
        $type_label = $feedback_type === 'satisfaction' ? 'Satisfaction Feedback' : 'Complaint';
        $icon = $feedback_type === 'satisfaction' ? '📊' : '⚠️';
        
        $title = "{$icon} {$type_label} Submitted Successfully";
        $message = "Your {$type_label} (ID: #" . str_pad($feedback_id, 4, '0', STR_PAD_LEFT) . ") has been submitted successfully. Thank you for your feedback!";
        $link = "view_feedback.php?id=" . $feedback_id;
        
        return createNotification($user_id, $title, $message, 'success', $link);
        
    } catch (Exception $e) {
        error_log("Error sending user submission confirmation: " . $e->getMessage());
        return false;
    }
}

// ============================================
// SAVE FUNCTIONS WITH NOTIFICATIONS
// ============================================

/**
 * Save satisfaction feedback - WITH NOTIFICATION TRIGGER FOR ADMINS, OFFICE STAFF, AND USER
 */
function saveSatisfactionFeedback($user_id, $data) {
    try {
        $pdo = getDBConnection();
        $pdo->beginTransaction();
        
        $is_anonymous = isset($data['is_anonymous']) && ($data['is_anonymous'] == 1 || $data['is_anonymous'] === true);
        
        // Get office_id from unit_office if provided - using function from database.php
        $office_id = null;
        $unit_office = !empty($data['unit_office']) ? $data['unit_office'] : null;
        if ($unit_office) {
            $office_id = getOfficeIdByName($unit_office);
        }
        
        // Insert into main feedback table
        $sql = "INSERT INTO feedback (
            user_id, feedback_type, created_at, updated_at, is_anonymous, status,
            date_of_visit, services_availed, served_by, client_type, sex, 
            region_of_residence, unit_office, office_id
        ) VALUES (
            :user_id, 'satisfaction', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, :is_anonymous, 'resolved',
            :date_of_visit, :services_availed, :served_by, :client_type, :sex,
            :region_of_residence, :unit_office, :office_id
        ) RETURNING id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':is_anonymous' => $is_anonymous,
            ':date_of_visit' => !empty($data['date_of_visit']) ? $data['date_of_visit'] : null,
            ':services_availed' => !empty($data['services_availed']) ? $data['services_availed'] : null,
            ':served_by' => !empty($data['served_by']) ? $data['served_by'] : null,
            ':client_type' => !empty($data['client_type']) ? $data['client_type'] : null,
            ':sex' => !empty($data['sex']) ? $data['sex'] : null,
            ':region_of_residence' => !empty($data['region_of_residence']) ? $data['region_of_residence'] : null,
            ':unit_office' => $unit_office,
            ':office_id' => $office_id
        ]);
        $feedback_id = $stmt->fetchColumn();
        
        // Insert into satisfaction_details table
        $sql = "INSERT INTO satisfaction_details (
            feedback_id, responsiveness, reliability, access_facilities,
            communication, costs, integrity, assurance, outcome,
            cc1, cc2, cc3, commendations, suggestions
        ) VALUES (
            :feedback_id, :responsiveness, :reliability, :access_facilities,
            :communication, :costs, :integrity, :assurance, :outcome,
            :cc1, :cc2, :cc3, :commendations, :suggestions
        )";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':feedback_id' => $feedback_id,
            ':responsiveness' => !empty($data['responsiveness']) ? $data['responsiveness'] : null,
            ':reliability' => !empty($data['reliability']) ? $data['reliability'] : null,
            ':access_facilities' => !empty($data['access_facilities']) ? $data['access_facilities'] : null,
            ':communication' => !empty($data['communication']) ? $data['communication'] : null,
            ':costs' => !empty($data['costs']) ? $data['costs'] : null,
            ':integrity' => !empty($data['integrity']) ? $data['integrity'] : null,
            ':assurance' => !empty($data['assurance']) ? $data['assurance'] : null,
            ':outcome' => !empty($data['outcome']) ? $data['outcome'] : null,
            ':cc1' => !empty($data['cc1']) ? $data['cc1'] : null,
            ':cc2' => !empty($data['cc2']) ? $data['cc2'] : null,
            ':cc3' => !empty($data['cc3']) ? $data['cc3'] : null,
            ':commendations' => !empty($data['commendations']) ? $data['commendations'] : null,
            ':suggestions' => !empty($data['suggestions']) ? $data['suggestions'] : null
        ]);
        
        $pdo->commit();
        
        logUserActivity($user_id, 'submitted_satisfaction', "Submitted satisfaction feedback #$feedback_id");
        
        // ============================================
        // SEND CONFIRMATION NOTIFICATION TO USER
        // ============================================
        if (function_exists('sendUserSubmissionConfirmation')) {
            $confirmation_result = sendUserSubmissionConfirmation($user_id, $feedback_id, 'satisfaction');
            error_log("✅ Confirmation notification sent to user #$user_id for satisfaction feedback #$feedback_id: " . ($confirmation_result ? "Success" : "Failed"));
        } else {
            error_log("❌ sendUserSubmissionConfirmation function not found for satisfaction feedback #$feedback_id");
        }
        
        // ============================================
        // SEND NOTIFICATION TO ADMINS
        // ============================================
        $submitter_name = $is_anonymous ? 'Anonymous User' : ($_SESSION['full_name'] ?? 'A user');
        $services_info = !empty($data['services_availed']) ? " Service: " . substr($data['services_availed'], 0, 50) : '';
        
        if (function_exists('sendNewFeedbackNotification')) {
            $result = sendNewFeedbackNotification($feedback_id, 'satisfaction', $submitter_name, $services_info);
            error_log("✅ Notification sent to admins for satisfaction feedback #$feedback_id: " . ($result ? "Success" : "Failed"));
        } else {
            error_log("❌ sendNewFeedbackNotification function not found for satisfaction feedback #$feedback_id");
        }
        
        // ============================================
        // SEND NOTIFICATION TO OFFICE STAFF
        // ============================================
        if ($office_id && function_exists('sendNewFeedbackToOfficeStaff')) {
            $office_staff_result = sendNewFeedbackToOfficeStaff($feedback_id, 'satisfaction', $submitter_name, $office_id, $services_info);
            error_log("✅ Notification sent to office staff for satisfaction feedback #$feedback_id: " . ($office_staff_result ? "Success" : "Failed"));
        } else {
            if (!$office_id) {
                error_log("⚠️ No office_id found for satisfaction feedback #$feedback_id, cannot notify staff");
            }
        }
        
        return ['success' => true, 'feedback_id' => $feedback_id, 'message' => 'Satisfaction feedback submitted successfully!'];
        
    } catch (PDOException $e) {
        if (isset($pdo)) $pdo->rollBack();
        error_log("Error saving satisfaction feedback: " . $e->getMessage());
        return ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Save complaint feedback - WITH NOTIFICATION TRIGGER FOR ADMINS, OFFICE STAFF, AND USER
 */
function saveComplaintFeedback($user_id, $data) {
    try {
        $pdo = getDBConnection();
        $pdo->beginTransaction();
        
        $is_anonymous = isset($data['is_anonymous']) && 
                       ($data['is_anonymous'] == 1 || $data['is_anonymous'] === true);
        
        // Get office_id from place_of_incident if provided - using function from database.php
        $office_id = null;
        $place_of_incident = !empty($data['place_of_incident']) ? $data['place_of_incident'] : null;
        if ($place_of_incident) {
            $office_id = getOfficeIdByName($place_of_incident);
        }
        
        // Prepare complainant data (anonymized if needed)
        $complainant_name = !empty($data['complainant_name']) ? $data['complainant_name'] : null;
        $address = !empty($data['address']) ? $data['address'] : null;
        $sex = !empty($data['sex']) ? $data['sex'] : null;
        $age = !empty($data['age']) ? (int)$data['age'] : null;
        $civil_status = !empty($data['civil_status']) ? $data['civil_status'] : null;
        $contact_details = !empty($data['contact_details']) ? $data['contact_details'] : null;
        
        if ($is_anonymous) {
            $complainant_name = 'Anonymous';
            $address = 'Anonymous';
            $sex = null;
            $age = null;
            $civil_status = null;
            $contact_details = 'Anonymous';
        }
        
        // Insert into main feedback table
        $sql = "INSERT INTO feedback (
            user_id, feedback_type, created_at, updated_at, is_anonymous, status,
            complaint_person, age, address, civil_status, contact_details,
            complainant_name, place_of_incident, date_of_incident, time_of_incident, office_id
        ) VALUES (
            :user_id, 'complaint', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, :is_anonymous, 'resolved',
            :complaint_person, :age, :address, :civil_status, :contact_details,
            :complainant_name, :place_of_incident, :date_of_incident, :time_of_incident, :office_id
        ) RETURNING id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':is_anonymous' => $is_anonymous,
            ':complaint_person' => $data['complaint_person'] ?? null,
            ':age' => $age,
            ':address' => $address,
            ':civil_status' => $civil_status,
            ':contact_details' => $contact_details,
            ':complainant_name' => $complainant_name,
            ':place_of_incident' => $place_of_incident,
            ':date_of_incident' => $data['date_of_incident'] ?? null,
            ':time_of_incident' => $data['time_of_incident'] ?? null,
            ':office_id' => $office_id
        ]);
        $feedback_id = $stmt->fetchColumn();
        
        // Insert into complaint_details table
        $sql = "INSERT INTO complaint_details (
            feedback_id, act_complained, narrative_report, expected_outcome, proof_evidence
        ) VALUES (
            :feedback_id, :act_complained, :narrative_report, :expected_outcome, :proof_evidence
        )";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':feedback_id' => $feedback_id,
            ':act_complained' => $data['act_complained'] ?? null,
            ':narrative_report' => $data['narrative_report'] ?? null,
            ':expected_outcome' => $data['expected_outcome'] ?? null,
            ':proof_evidence' => $data['proof_evidence'] ?? null
        ]);
        
        $pdo->commit();
        
        logUserActivity($user_id, 'submitted_complaint', "Submitted complaint #$feedback_id");
        
        // ============================================
        // SEND CONFIRMATION NOTIFICATION TO USER
        // ============================================
        if (function_exists('sendUserSubmissionConfirmation')) {
            $confirmation_result = sendUserSubmissionConfirmation($user_id, $feedback_id, 'complaint');
            error_log("✅ Confirmation notification sent to user #$user_id for complaint #$feedback_id: " . ($confirmation_result ? "Success" : "Failed"));
        } else {
            error_log("❌ sendUserSubmissionConfirmation function not found for complaint #$feedback_id");
        }
        
        // ============================================
        // SEND NOTIFICATION TO ADMINS
        // ============================================
        $submitter_name = $is_anonymous ? 'Anonymous User' : ($_SESSION['full_name'] ?? 'A user');
        $complaint_info = !empty($data['complaint_person']) ? " Regarding: " . $data['complaint_person'] : '';
        
        if (function_exists('sendNewFeedbackNotification')) {
            $result = sendNewFeedbackNotification($feedback_id, 'complaint', $submitter_name, $complaint_info);
            error_log("✅ Notification sent to admins for complaint #$feedback_id: " . ($result ? "Success" : "Failed"));
        } else {
            error_log("❌ sendNewFeedbackNotification function not found for complaint #$feedback_id");
        }
        
        // ============================================
        // SEND NOTIFICATION TO OFFICE STAFF
        // ============================================
        if ($office_id && function_exists('sendNewFeedbackToOfficeStaff')) {
            $office_staff_result = sendNewFeedbackToOfficeStaff($feedback_id, 'complaint', $submitter_name, $office_id, $complaint_info);
            error_log("✅ Notification sent to office staff for complaint #$feedback_id: " . ($office_staff_result ? "Success" : "Failed"));
        } else {
            if (!$office_id) {
                error_log("⚠️ No office_id found for complaint #$feedback_id, cannot notify staff");
            }
        }
        
        return ['success' => true, 'feedback_id' => $feedback_id, 
                'message' => 'Complaint submitted successfully!'];
        
    } catch (PDOException $e) {
        if (isset($pdo)) $pdo->rollBack();
        error_log("Error saving complaint: " . $e->getMessage());
        return ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
    }
}

// ============================================
// UPDATE FUNCTIONS WITH NOTIFICATIONS
// ============================================

/**
 * Update feedback status - WITH NOTIFICATION TO SUBMITTER
 */
function updateFeedbackStatus($feedback_id, $new_status, $updated_by_name = null) {
    try {
        $pdo = getDBConnection();
        
        // Get current status and feedback type
        $sql = "SELECT status, feedback_type, user_id, is_anonymous FROM feedback WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$feedback_id]);
        $feedback = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$feedback) {
            return ['success' => false, 'error' => 'Feedback not found'];
        }
        
        $old_status = $feedback['status'];
        $feedback_type = $feedback['feedback_type'];
        $is_anonymous = $feedback['is_anonymous'] === true || $feedback['is_anonymous'] == '1' || $feedback['is_anonymous'] == 1;
        
        if ($old_status === $new_status) {
            return ['success' => true, 'message' => 'Status is already set to this value'];
        }
        
        $sql = "UPDATE feedback SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$new_status, $feedback_id]);
        
        // SEND NOTIFICATION TO THE SUBMITTER (if not anonymous)
        if (!$is_anonymous && $feedback['user_id'] && function_exists('notifyFeedbackStatusUpdate')) {
            notifyFeedbackStatusUpdate($feedback_id, $feedback_type, $old_status, $new_status, $updated_by_name);
        }
        
        logUserActivity($_SESSION['user_id'] ?? 0, 'updated_feedback_status', "Updated feedback #$feedback_id from $old_status to $new_status");
        
        return ['success' => true, 'message' => 'Feedback status updated successfully'];
        
    } catch (PDOException $e) {
        error_log("Error updating feedback status: " . $e->getMessage());
        return ['success' => false, 'error' => 'Database error: ' . $e->getMessage()];
    }
}

// ============================================
// GET FUNCTIONS
// ============================================

/**
 * Get feedback by ID
 */
function getFeedbackById($feedback_id, $user_id = null, $is_admin = false, $is_faculty_staff = false, $user_office = null) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                f.id, f.user_id, f.feedback_type, f.created_at, f.updated_at,
                f.is_anonymous, f.status,
                f.date_of_visit, f.services_availed, f.served_by, f.client_type,
                f.sex, f.region_of_residence, f.unit_office, f.office_id,
                f.complaint_person, f.age, f.address, f.civil_status,
                f.contact_details, f.complainant_name, f.place_of_incident,
                f.date_of_incident, f.time_of_incident,
                u.username, u.full_name, u.email,
                sd.responsiveness, sd.reliability, sd.access_facilities,
                sd.communication, sd.costs, sd.integrity, sd.assurance, sd.outcome,
                sd.cc1, sd.cc2, sd.cc3, sd.commendations, sd.suggestions,
                cd.act_complained, cd.narrative_report as complaint_narrative,
                cd.expected_outcome, cd.proof_evidence,
                o.office_name as display_office
                FROM feedback f
                LEFT JOIN users u ON f.user_id = u.id
                LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
                LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
                LEFT JOIN offices o ON f.office_id = o.id
                WHERE f.id = ?";
        
        $params = [$feedback_id];
        
        if ($user_id !== null && !$is_admin && !$is_faculty_staff) {
            $sql .= " AND f.user_id = ?";
            $params[] = $user_id;
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $feedback = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Handle anonymous data masking
        if ($feedback && isset($feedback['is_anonymous']) && 
            ($feedback['is_anonymous'] === true || $feedback['is_anonymous'] == '1' || $feedback['is_anonymous'] == 1)) {
            if (!$is_admin) {
                $feedback['complainant_name'] = 'Anonymous';
                $feedback['address'] = 'Anonymous';
                $feedback['contact_details'] = 'Anonymous';
                $feedback['sex'] = 'Anonymous';
                $feedback['age'] = null;
                $feedback['civil_status'] = 'Anonymous';
                $feedback['client_type'] = 'Anonymous';
                $feedback['region_of_residence'] = 'Anonymous';
                $feedback['served_by'] = 'Anonymous';
                $feedback['full_name'] = 'Anonymous User';
                $feedback['username'] = 'anonymous';
                $feedback['email'] = 'anonymous@feedback.system';
            } else {
                $feedback['was_anonymous'] = true;
            }
        }
        
        return $feedback;
        
    } catch (PDOException $e) {
        error_log("Error in getFeedbackById: " . $e->getMessage());
        return false;
    }
}

/**
 * Get user feedback
 */
function getUserFeedback($user_id, $limit = null) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                f.id, f.feedback_type, f.created_at, f.is_anonymous, f.status,
                f.unit_office as satisfaction_location,
                f.place_of_incident as complaint_location,
                sd.responsiveness, sd.reliability, sd.access_facilities,
                sd.communication, sd.costs, sd.integrity, sd.assurance, sd.outcome,
                cd.act_complained, cd.narrative_report as complaint_narrative,
                cd.expected_outcome,
                CASE 
                    WHEN f.feedback_type = 'satisfaction' THEN f.unit_office
                    ELSE f.place_of_incident
                END as location
                FROM feedback f
                LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
                LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
                WHERE f.user_id = :user_id
                ORDER BY f.created_at DESC";
        
        if ($limit) {
            $sql .= " LIMIT :limit";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':user_id', $user_id, PDO::PARAM_INT);
        if ($limit) {
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Error in getUserFeedback: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all feedback for admin
 */
function getAllFeedback($type = null, $limit = null) {
    try {
        $pdo = getDBConnection();
        
        $sql = "SELECT 
                f.id, f.user_id, f.feedback_type, f.created_at, f.is_anonymous, f.status,
                f.unit_office, f.place_of_incident, f.office_id,
                u.username, u.full_name, u.email, u.account_type,
                sd.responsiveness, sd.reliability, sd.access_facilities,
                sd.communication, sd.costs, sd.integrity, sd.assurance, sd.outcome,
                sd.commendations, sd.suggestions,
                cd.act_complained, cd.narrative_report as complaint_narrative,
                cd.expected_outcome, cd.proof_evidence,
                o.office_name as display_office
                FROM feedback f
                LEFT JOIN users u ON f.user_id = u.id
                LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id AND f.feedback_type = 'satisfaction'
                LEFT JOIN complaint_details cd ON f.id = cd.feedback_id AND f.feedback_type = 'complaint'
                LEFT JOIN offices o ON f.office_id = o.id
                WHERE 1=1";
        
        $params = [];
        
        if ($type) {
            $sql .= " AND f.feedback_type = ?";
            $params[] = $type;
        }
        
        $sql .= " ORDER BY f.created_at DESC";
        
        if ($limit) {
            $sql .= " LIMIT ?";
            $params[] = $limit;
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch (PDOException $e) {
        error_log("Error in getAllFeedback: " . $e->getMessage());
        return [];
    }
}

// ============================================
// HELPER FUNCTIONS
// ============================================

/**
 * Log user activity
 */
function logUserActivity($user_id, $action, $details) {
    try {
        $pdo = getDBConnection();
        
        $sql = "INSERT INTO activity_log (user_id, action, details, ip_address, user_agent, created_at) 
                VALUES (:user_id, :action, :details, :ip_address, :user_agent, CURRENT_TIMESTAMP)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':action' => $action,
            ':details' => $details,
            ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (PDOException $e) {
        error_log("Error logging activity: " . $e->getMessage());
    }
}
?>