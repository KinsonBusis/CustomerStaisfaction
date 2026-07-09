<?php
session_start();
require_once 'includes/auth_functions.php';
require_once 'includes/init.php'; // Add this to load all functions and ensure tables exist
require_once 'includes/feedback_functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$pdo = getDBConnection();
$error = '';
$success = '';

// Get offices from feedback_details for dropdown
$offices = [];
try {
    $stmt = $pdo->query("SELECT DISTINCT unit_office FROM feedback_details WHERE unit_office IS NOT NULL AND unit_office != '' ORDER BY unit_office");
    $offices = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // If no offices found, provide default list
    if (empty($offices)) {
        $offices = [
            'Harpooner Office', 'SDS Office', 'HR Office', 'Registrar Office',
            'Extension Office', 'LRC Office', 'Research Office', 'SAdS Office',
            'CSO Office', 'Cashier Office', 'Admission Office', 'CTE Office',
            'CBM Office', 'Payroll Office', 'QA Office', 'MIS Office',
            'Supply Office', 'Procurement Office', 'Culture & Arts Office',
            'Alumni Relations Office'
        ];
    }
} catch (PDOException $e) {
    error_log("Error fetching offices: " . $e->getMessage());
    // Provide default list on error
    $offices = [
        'Harpooner Office', 'SDS Office', 'HR Office', 'Registrar Office',
        'Extension Office', 'LRC Office', 'Research Office', 'SAdS Office',
        'CSO Office', 'Cashier Office', 'Admission Office', 'CTE Office',
        'CBM Office', 'Payroll Office', 'QA Office', 'MIS Office',
        'Supply Office', 'Procurement Office', 'Culture & Arts Office',
        'Alumni Relations Office'
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate required fields
    $required_fields = ['complaint_person', 'complainant_name', 'address', 'sex', 'age', 
                       'civil_status', 'contact_details', 'date_of_incident', 'time_of_incident',
                       'place_of_incident', 'office_unit', 'act_complained', 'narrative_report', 'expected_outcome'];
    
    $valid = true;
    $missing_fields = [];
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $valid = false;
            $missing_fields[] = str_replace('_', ' ', $field);
        }
    }
    
    if (!$valid) {
        $error = 'Required fields missing: ' . implode(', ', $missing_fields);
    }
    
    if ($valid) {
        // Prepare data array for the save function
        $feedback_data = [
            'complaint_person' => $_POST['complaint_person'] ?? null,
            'complainant_name' => $_POST['complainant_name'] ?? null,
            'address' => $_POST['address'] ?? null,
            'sex' => $_POST['sex'] ?? null,
            'age' => $_POST['age'] ?? null,
            'civil_status' => $_POST['civil_status'] ?? null,
            'contact_details' => $_POST['contact_details'] ?? null,
            'date_of_incident' => $_POST['date_of_incident'] ?? null,
            'time_of_incident' => $_POST['time_of_incident'] ?? null,
            'place_of_incident' => $_POST['place_of_incident'] ?? null,
            'office_unit' => $_POST['office_unit'] ?? null,
            'act_complained' => $_POST['act_complained'] ?? null,
            'narrative_report' => $_POST['narrative_report'] ?? null,
            'proof_evidence' => $_POST['proof_evidence'] ?? null,
            'expected_outcome' => $_POST['expected_outcome'] ?? null,
            'is_anonymous' => isset($_POST['is_anonymous']) ? 1 : 0
        ];
        
        // Convert empty strings to NULL
        foreach ($feedback_data as $key => $value) {
            if ($value === '') {
                $feedback_data[$key] = null;
            }
        }
        
        // Fix: Use correct function name - saveComplaintFeedback instead of submitComplaintFeedback
        $result = saveComplaintFeedback($_SESSION['user_id'], $feedback_data);
        
        if ($result['success']) {
            $success = $result['message'] ?? 'Complaint feedback submitted successfully!';
            // Clear form
            $_POST = [];
        } else {
            $error = $result['error'] ?? 'Error submitting feedback. Please try again.';
        }
    }
}

// Get user's name for default complainant name
$complainant_default = $_SESSION['full_name'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Feedback - Feedback System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --ruby-red: #9B111E;
            --dark-red: #7A0D16;
            --light-red: #E44D5C;
            --white: #FFFFFF;
            --light-gray: #F5F5F5;
            --medium-gray: #E0E0E0;
            --dark-gray: #333333;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, var(--light-gray) 0%, #f9f9f9 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        header {
            background: var(--ruby-red);
            color: var(--white);
            padding: 1rem 2rem;
            box-shadow: 0 4px 12px rgba(155, 17, 30, 0.2);
        }

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1200px;
            margin: 0 auto;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .logo h1 {
            font-size: 1.8rem;
            font-weight: 600;
        }

        .logo-subtitle {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-left: 0.5rem;
        }

        .nav-links {
            display: flex;
            gap: 2rem;
            list-style: none;
        }

        .nav-links a {
            color: var(--white);
            text-decoration: none;
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            transition: background-color 0.3s;
        }

        .nav-links a:hover {
            background-color: rgba(255, 255, 255, 0.1);
        }

        main {
            flex: 1;
            padding: 2rem;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: var(--white);
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(155, 17, 30, 0.1);
            overflow: hidden;
        }

        .page-header {
            background: var(--ruby-red);
            color: var(--white);
            padding: 1.5rem 2rem;
        }

        .page-header h1 {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }

        .page-header p {
            opacity: 0.9;
            font-size: 0.95rem;
        }

        .content {
            padding: 2rem;
        }

        .form-section {
            margin-bottom: 2rem;
            padding: 1.5rem;
            background: var(--light-gray);
            border-radius: 8px;
            border-left: 4px solid var(--ruby-red);
        }

        .form-section h2 {
            color: var(--dark-gray);
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            color: var(--dark-gray);
            font-weight: 500;
            font-size: 0.9rem;
        }

        .form-group label i {
            color: var(--ruby-red);
            margin-right: 0.3rem;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 0.8rem 1rem;
            border: 2px solid var(--medium-gray);
            border-radius: 6px;
            font-size: 1rem;
            transition: all 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--ruby-red);
            box-shadow: 0 0 0 3px rgba(155, 17, 30, 0.1);
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }

        .checkbox-group {
            flex-direction: row;
            align-items: center;
            gap: 1rem;
        }

        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .checkbox-group label {
            cursor: pointer;
        }

        .btn {
            padding: 0.9rem 1.5rem;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary {
            background: var(--ruby-red);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--dark-red);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(155, 17, 30, 0.3);
        }

        .btn-secondary {
            background: var(--medium-gray);
            color: var(--dark-gray);
        }

        .btn-secondary:hover {
            background: #d0d0d0;
        }

        .btn-large {
            padding: 1rem 2rem;
            font-size: 1.1rem;
        }

        .form-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
            margin-top: 2rem;
            padding-top: 1rem;
            border-top: 2px solid var(--medium-gray);
        }

        .alert {
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
        }

        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .privacy-notice {
            background: #e7f3ff;
            border-left: 4px solid #0066cc;
            padding: 1rem;
            border-radius: 4px;
            margin-bottom: 2rem;
            font-size: 0.9rem;
            color: #004085;
        }

        .privacy-notice i {
            margin-right: 0.5rem;
            color: #0066cc;
        }

        .required-field::after {
            content: " *";
            color: var(--ruby-red);
            font-weight: bold;
        }

        footer {
            background: var(--dark-gray);
            color: var(--white);
            text-align: center;
            padding: 1.5rem;
            margin-top: auto;
        }

        @media (max-width: 768px) {
            .navbar {
                flex-direction: column;
                gap: 1rem;
            }
            
            .nav-links {
                gap: 1rem;
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .form-actions .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <header>
        <nav class="navbar">
            <div class="logo">
                <i class="fas fa-comment-alt fa-2x"></i>
                <div>
                    <h1>Feedback System <span class="logo-subtitle">| Customer Satisfaction</span></h1>
                </div>
            </div>
            <ul class="nav-links">
                <li><a href="user_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                <li><a href="satisfaction_feedback.php"><i class="fas fa-star"></i> Satisfaction</a></li>
                <li><a href="submit_feedback.php" class="active"><i class="fas fa-exclamation-triangle"></i> Complaint</a></li>
                <li><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout (<?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>)</a></li>
            </ul>
        </nav>
    </header>
    <main>
        <div class="container">
            <div class="page-header">
                <h1><i class="fas fa-edit"></i> Complaint Feedback Form</h1>
                <p>Please fill out this form with the needed data/information. Rest assured that the data/information gathered will be handled with confidentiality which is in accordance with the DATA PRIVACY ACT.</p>
            </div>
            
            <div class="content">
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
                <?php endif; ?>

                <div class="privacy-notice">
                    <i class="fas fa-shield-alt"></i>
                    <strong>Data Privacy Notice:</strong> By submitting this form, you agree that the information provided will be used by the institution for whatever legal purpose it may serve, in accordance with the DATA PRIVACY ACT.
                </div>

                <form method="POST" action="" id="complaintForm">
                    <!-- Person Being Complained About -->
                    <div class="form-section">
                        <h2><i class="fas fa-user"></i> Person Being Complained About</h2>
                        <div class="form-group">
                            <label for="complaint_person" class="required-field"><i class="fas fa-user-tie"></i> Name of Person Complaint Of</label>
                            <input type="text" id="complaint_person" name="complaint_person" required 
                                   value="<?php echo htmlspecialchars($_POST['complaint_person'] ?? ''); ?>"
                                   placeholder="Enter the name of the person you are complaining about">
                        </div>
                    </div>

                    <!-- Complainant Details -->
                    <div class="form-section">
                        <h2><i class="fas fa-id-card"></i> Complainant Details</h2>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="complainant_name" class="required-field"><i class="fas fa-user"></i> Name of Complainant</label>
                                <input type="text" id="complainant_name" name="complainant_name" required 
                                       value="<?php echo htmlspecialchars($_POST['complainant_name'] ?? $complainant_default); ?>"
                                       placeholder="Enter your full name">
                            </div>

                            <div class="form-group">
                                <label for="address" class="required-field"><i class="fas fa-map-marker-alt"></i> Address</label>
                                <input type="text" id="address" name="address" required 
                                       value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>"
                                       placeholder="Enter your complete address">
                            </div>

                            <div class="form-group">
                                <label for="sex" class="required-field"><i class="fas fa-venus-mars"></i> Sex</label>
                                <select id="sex" name="sex" required>
                                    <option value="">Select Sex</option>
                                    <option value="Male" <?php echo (isset($_POST['sex']) && $_POST['sex'] == 'Male') ? 'selected' : ''; ?>>Male</option>
                                    <option value="Female" <?php echo (isset($_POST['sex']) && $_POST['sex'] == 'Female') ? 'selected' : ''; ?>>Female</option>
                                    <option value="Other" <?php echo (isset($_POST['sex']) && $_POST['sex'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="age" class="required-field"><i class="fas fa-calendar-alt"></i> Age</label>
                                <input type="number" id="age" name="age" required min="1" max="120"
                                       value="<?php echo htmlspecialchars($_POST['age'] ?? ''); ?>"
                                       placeholder="Enter your age">
                            </div>

                            <div class="form-group">
                                <label for="civil_status" class="required-field"><i class="fas fa-heart"></i> Civil Status</label>
                                <select id="civil_status" name="civil_status" required>
                                    <option value="">Select Civil Status</option>
                                    <option value="Single" <?php echo (isset($_POST['civil_status']) && $_POST['civil_status'] == 'Single') ? 'selected' : ''; ?>>Single</option>
                                    <option value="Married" <?php echo (isset($_POST['civil_status']) && $_POST['civil_status'] == 'Married') ? 'selected' : ''; ?>>Married</option>
                                    <option value="Divorced" <?php echo (isset($_POST['civil_status']) && $_POST['civil_status'] == 'Divorced') ? 'selected' : ''; ?>>Divorced</option>
                                    <option value="Widowed" <?php echo (isset($_POST['civil_status']) && $_POST['civil_status'] == 'Widowed') ? 'selected' : ''; ?>>Widowed</option>
                                    <option value="Separated" <?php echo (isset($_POST['civil_status']) && $_POST['civil_status'] == 'Separated') ? 'selected' : ''; ?>>Separated</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="contact_details" class="required-field"><i class="fas fa-phone"></i> Contact Details</label>
                                <input type="text" id="contact_details" name="contact_details" required 
                                       value="<?php echo htmlspecialchars($_POST['contact_details'] ?? ''); ?>"
                                       placeholder="Phone number or email">
                            </div>
                        </div>
                    </div>

                    <!-- Complaint Details -->
                    <div class="form-section">
                        <h2><i class="fas fa-exclamation-triangle"></i> Complaint Details</h2>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="date_of_incident" class="required-field"><i class="fas fa-calendar"></i> Date of Incident</label>
                                <input type="date" id="date_of_incident" name="date_of_incident" required 
                                       value="<?php echo htmlspecialchars($_POST['date_of_incident'] ?? date('Y-m-d')); ?>">
                            </div>

                            <div class="form-group">
                                <label for="time_of_incident" class="required-field"><i class="fas fa-clock"></i> Time of Incident</label>
                                <input type="time" id="time_of_incident" name="time_of_incident" required 
                                       value="<?php echo htmlspecialchars($_POST['time_of_incident'] ?? date('H:i')); ?>">
                            </div>

                            <div class="form-group full-width">
                                <label for="place_of_incident" class="required-field"><i class="fas fa-map-pin"></i> Place of Incident</label>
                                <input type="text" id="place_of_incident" name="place_of_incident" required 
                                       value="<?php echo htmlspecialchars($_POST['place_of_incident'] ?? ''); ?>"
                                       placeholder="Where did the incident occur?">
                            </div>

                            <div class="form-group full-width">
                                <label for="office_unit" class="required-field"><i class="fas fa-building"></i> Office/Unit Being Complained About</label>
                                <select id="office_unit" name="office_unit" required>
                                    <option value="">Select Office/Unit</option>
                                    <?php foreach ($offices as $office): ?>
                                        <option value="<?php echo htmlspecialchars($office); ?>" 
                                            <?php echo (isset($_POST['office_unit']) && $_POST['office_unit'] == $office) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($office); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small style="color: #666;">Select the specific office/unit this complaint is about</small>
                            </div>

                            <div class="form-group full-width">
                                <label for="act_complained" class="required-field"><i class="fas fa-gavel"></i> Act/s Complained of / Details of Complaint</label>
                                <textarea id="act_complained" name="act_complained" required 
                                          placeholder="Describe the specific acts or details of your complaint"><?php echo htmlspecialchars($_POST['act_complained'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-group full-width">
                                <label for="narrative_report" class="required-field"><i class="fas fa-file-alt"></i> Narrative Report of Complaint</label>
                                <textarea id="narrative_report" name="narrative_report" required 
                                          placeholder="Provide a detailed narrative of what happened"><?php echo htmlspecialchars($_POST['narrative_report'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-group full-width">
                                <label for="proof_evidence"><i class="fas fa-file"></i> Proof of Complaint (Documents/Evidence/Witnesses)</label>
                                <textarea id="proof_evidence" name="proof_evidence" 
                                          placeholder="List any documents, evidence, or witnesses (optional)"><?php echo htmlspecialchars($_POST['proof_evidence'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-group full-width">
                                <label for="expected_outcome" class="required-field"><i class="fas fa-check-circle"></i> Complaint Outcome / Expected Result</label>
                                <textarea id="expected_outcome" name="expected_outcome" required 
                                          placeholder="What outcome would you like to have/expect?"><?php echo htmlspecialchars($_POST['expected_outcome'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Terms and Anonymous Option -->
                    <div class="form-section">
                        <h2><i class="fas fa-file-signature"></i> Terms of Agreement</h2>
                        <div class="form-group checkbox-group" style="flex-direction: row; align-items: center;">
                            <input type="checkbox" id="is_anonymous" name="is_anonymous" value="1"
                                   <?php echo isset($_POST['is_anonymous']) ? 'checked' : ''; ?>>
                            <label for="is_anonymous">Submit anonymously (your personal information will be hidden)</label>
                        </div>
                        
                        <div style="margin-top: 1.5rem; padding: 1rem; background: var(--white); border-radius: 4px; font-size: 0.95rem;">
                            <p style="margin-bottom: 0.5rem;"><i class="fas fa-check-circle" style="color: var(--ruby-red);"></i> Upon filling-up this form, I bind myself to stand on the truth of this complaint as a <strong>COMPLAINANT/AGGRIEVED PARTY</strong> on behalf of the public and the institution for legal proceedings may be required as provided by the existing laws.</p>
                            <p><i class="fas fa-check-circle" style="color: var(--ruby-red);"></i> I agree that the provided information asked herein will be used by the University for whatever legal purpose it may serve.</p>
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="user_dashboard.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancel</a>
                        <button type="submit" class="btn btn-primary btn-large" id="submitBtn"><i class="fas fa-paper-plane"></i> Submit Complaint</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
    <footer>
        <p>&copy; <?php echo date('Y'); ?> Customer Satisfaction Feedback System. All rights reserved.</p>
        <p style="margin-top: 0.5rem; font-size: 0.9rem; opacity: 0.8;">
            "Salamat sa imong Feedback"
        </p>
    </footer>
    
    <script>
        // Add loading animation style
        const style = document.createElement('style');
        style.textContent = `
            .loading {
                display: inline-block;
                width: 16px;
                height: 16px;
                border: 2px solid rgba(255,255,255,0.3);
                border-radius: 50%;
                border-top-color: white;
                animation: spin 1s ease-in-out infinite;
            }
            @keyframes spin {
                to { transform: rotate(360deg); }
            }
        `;
        document.head.appendChild(style);
        
        function validateForm() {
            // Additional validation if needed
            return true;
        }
        
        // Handle anonymous checkbox
        document.getElementById('is_anonymous')?.addEventListener('change', function() {
            if (this.checked) {
                if (!confirm('By submitting anonymously, your personal information will be hidden from public view. Are you sure?')) {
                    this.checked = false;
                }
            }
        });
        
        // Form submission loading state
        document.getElementById('complaintForm').addEventListener('submit', function(e) {
            const submitBtn = document.getElementById('submitBtn');
            submitBtn.innerHTML = '<span class="loading"></span> Submitting...';
            submitBtn.disabled = true;
        });
        
        // Auto-dismiss alerts
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+Enter to submit
            if (e.ctrlKey && e.key === 'Enter') {
                e.preventDefault();
                document.getElementById('complaintForm').submit();
            }
            // Escape to cancel
            if (e.key === 'Escape') {
                if (confirm('Are you sure you want to cancel? Your changes will be lost.')) {
                    window.location.href = 'user_dashboard.php';
                }
            }
        });
        
        // Age validation
        document.getElementById('age').addEventListener('input', function() {
            const age = parseInt(this.value);
            if (age < 1) this.value = 1;
            if (age > 120) this.value = 120;
        });
        
        // Auto-fill complainant name from session if available and field is empty
        window.addEventListener('load', function() {
            const complainantField = document.getElementById('complainant_name');
            // Name is already set from PHP
        });
    </script>
</body>
</html>