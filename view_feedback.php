<?php
// view_feedback.php - MOBILE OPTIMIZED FOR CLIENTS ONLY (Admins see web layout)
// CORRECTED LOGO FILENAMES: bagong_pilipinas.png and tuv_logo.png

session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/init.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$feedback_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user_id = $_SESSION['user_id'];
$is_admin = (isset($_SESSION['account_type']) && $_SESSION['account_type'] === 'admin');
$is_director = (isset($_SESSION['account_type']) && ($_SESSION['account_type'] === 'director' || $_SESSION['account_type'] === 'campus_director'));
$is_faculty_staff = (isset($_SESSION['account_type']) && ($_SESSION['account_type'] === 'faculty' || $_SESSION['account_type'] === 'staff'));
$user_office = $_SESSION['office'] ?? '';
$user_office_id = $_SESSION['office_id'] ?? null;

// Determine if user is a regular client (non-admin, non-director, non-faculty/staff)
$is_regular_client = !$is_admin && !$is_director && !$is_faculty_staff;

if (!$feedback_id) {
    $redirect = $is_admin ? "admin_dashboard.php" : ($is_faculty_staff ? "faculty_staff_dashboard.php" : "user_dashboard.php");
    header("Location: $redirect?error=invalid_id");
    exit();
}

$feedback = null;
$error_message = null;
$debug_info = [];

try {
    $pdo = getDBConnection();
    
    // Check if satisfaction_details exists for this feedback
    $check_sql = "SELECT id, commendations, suggestions FROM satisfaction_details WHERE feedback_id = ?";
    $check_stmt = $pdo->prepare($check_sql);
    $check_stmt->execute([$feedback_id]);
    $sat_details = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    $debug_info['sat_details_exists'] = $sat_details ? true : false;
    $debug_info['sat_details_id'] = $sat_details ? $sat_details['id'] : null;
    $debug_info['commendations_raw'] = $sat_details ? $sat_details['commendations'] : null;
    $debug_info['suggestions_raw'] = $sat_details ? $sat_details['suggestions'] : null;
    
    // Get feedback with all details
    $sql = "SELECT 
            f.id, f.user_id, f.feedback_type, f.created_at, f.is_anonymous, f.status,
            f.date_of_visit, f.services_availed, f.served_by, f.client_type,
            f.sex as satisfaction_sex, f.region_of_residence, f.unit_office,
            f.complaint_person, f.age, f.address, f.civil_status,
            f.contact_details, f.complainant_name, f.place_of_incident,
            f.date_of_incident, f.time_of_incident,
            u.username, u.full_name, u.email, u.office_id as user_office_id,
            uo.office_name as user_office_name,
            sd.responsiveness, sd.reliability, sd.access_facilities,
            sd.communication, sd.costs, sd.integrity, sd.assurance, sd.outcome,
            sd.cc1, sd.cc2, sd.cc3, 
            sd.commendations, 
            sd.suggestions,
            cd.act_complained, cd.narrative_report as complaint_narrative,
            cd.expected_outcome, cd.proof_evidence,
            o.id as resolved_office_id, o.office_name as resolved_office_name,
            COALESCE(o.office_name, f.unit_office, f.place_of_incident, 'N/A') as display_office
            FROM feedback f
            LEFT JOIN users u ON f.user_id = u.id
            LEFT JOIN offices uo ON u.office_id = uo.id
            LEFT JOIN satisfaction_details sd ON f.id = sd.feedback_id
            LEFT JOIN complaint_details cd ON f.id = cd.feedback_id
            LEFT JOIN offices o ON f.office_id = o.id
            WHERE f.id = ?";
    
    $params = [$feedback_id];
    
    // Permission checks - regular clients only see their own feedback
    if ($is_regular_client) {
        $sql .= " AND f.user_id = ?";
        $params[] = $user_id;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $feedback = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$feedback) {
        $error_message = "Feedback #$feedback_id not found or you don't have permission to view it.";
    }
    
    // Mark notification as read if coming from notification
    if (isset($_GET['notif_id']) && $_GET['notif_id'] > 0 && function_exists('markNotificationAsRead')) {
        markNotificationAsRead($_GET['notif_id'], $user_id);
    }
    
    // Handle status update if admin and form submitted
    if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status']) && function_exists('updateFeedbackStatus')) {
        $new_status = $_POST['status'] ?? 'pending';
        $result = updateFeedbackStatus($feedback_id, $new_status, $_SESSION['full_name'] ?? 'Admin');
        if ($result['success']) {
            header("Location: view_feedback.php?id=$feedback_id&success=1");
            exit();
        }
    }
    
} catch (PDOException $e) {
    error_log("Database error in view_feedback.php: " . $e->getMessage());
    $error_message = "A database error occurred: " . $e->getMessage();
} catch (Exception $e) {
    error_log("General error in view_feedback.php: " . $e->getMessage());
    $error_message = "An error occurred: " . $e->getMessage();
}

$page_title = ($feedback && ($feedback['feedback_type'] ?? '') == 'complaint') ? 'View Complaint' : 'View Satisfaction Feedback';
$user_name = $_SESSION['full_name'] ?? 'User';
$is_anonymous_val = $feedback && isset($feedback['is_anonymous']) && ($feedback['is_anonymous'] === true || $feedback['is_anonymous'] == '1' || $feedback['is_anonymous'] == 1);

// Determine which layout to use
$use_mobile_layout = $is_regular_client;
?>

<!--  ========== MOBILE LAYOUT (FOR REGULAR CLIENTS ONLY) ==========  -->
<?php if ($use_mobile_layout && $feedback): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <meta name="theme-color" content="#0D9488">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title><?php echo htmlspecialchars($page_title); ?> | BISU Feedback</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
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
            --accent-gold: #F59E0B;
            --success-emerald: #10B981;
            --bg-main: #F4F7FC;
            --text-primary: #1E293B;
            --text-secondary: #475569;
            --text-muted: #94A3B8;
            --border-light: #E2E8F0;
            --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.04);
            --shadow-md: 0 4px 16px rgba(0, 0, 0, 0.08);
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: var(--bg-main); color: var(--text-primary); padding-bottom: 80px; -webkit-tap-highlight-color: transparent; }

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
        .brand-text-mobile h1 { font-size: 1rem; font-weight: 700; background: linear-gradient(130deg, var(--primary-deep) 0%, var(--accent-teal) 100%); background-clip: text; -webkit-background-clip: text; color: transparent; }
        .brand-text-mobile span { font-size: 0.55rem; color: var(--text-muted); display: block; }
        .back-button { background: none; border: none; font-size: 1.3rem; color: var(--accent-teal); cursor: pointer; padding: 8px; border-radius: 12px; }

        /* Bottom Navigation */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(12px);
            border-top: 1px solid var(--border-light);
            padding: 8px 16px 12px;
            z-index: 1000;
        }
        .bottom-nav-items { display: flex; justify-content: space-around; align-items: center; max-width: 500px; margin: 0 auto; }
        .bottom-nav-item { display: flex; flex-direction: column; align-items: center; gap: 4px; text-decoration: none; color: var(--text-muted); transition: var(--transition); padding: 6px 12px; border-radius: 24px; font-size: 0.65rem; }
        .bottom-nav-item i { font-size: 1.2rem; }
        .bottom-nav-item.active { color: var(--accent-teal); background: rgba(13, 148, 136, 0.1); }

        /* Main Container */
        .mobile-container { max-width: 500px; margin: 0 auto; padding: 16px; }

        /* Cards */
        .mobile-card {
            background: var(--primary-card);
            border-radius: 20px;
            margin-bottom: 16px;
            border: 1px solid var(--border-light);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }
        .mobile-card-header {
            background: #F8FAFE;
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .mobile-card-header h2 {
            font-size: 0.9rem;
            font-weight: 700;
            color: var(--primary-deep);
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .mobile-card-header h2 i { color: var(--accent-teal); }
        .mobile-card-body { padding: 16px; }

        /* Badges */
        .badge-mobile {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 30px;
            font-size: 0.65rem;
            font-weight: 600;
        }
        .badge-satisfaction { background: #D1FAE5; color: #059669; }
        .badge-complaint { background: #FEE2E2; color: #DC2626; }
        .badge-pending { background: #FEFCE8; color: #EAB308; }
        .badge-resolved { background: #D1FAE5; color: #059669; }
        .badge-reviewed { background: #EFF6FF; color: #3B82F6; }
        .badge-anonymous { background: #F1F5F9; color: #8B5CF6; }

        /* Info List */
        .info-list { display: flex; flex-direction: column; gap: 12px; }
        .info-row {
            background: #F8FAFE;
            padding: 12px;
            border-radius: 14px;
            border: 1px solid var(--border-light);
        }
        .info-label {
            font-size: 0.65rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .info-label i { color: var(--accent-teal); width: 18px; }
        .info-value {
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--text-primary);
            word-break: break-word;
        }

        /* Rating Items */
        .rating-item {
            background: #F8FAFE;
            padding: 10px 12px;
            border-radius: 12px;
            margin-bottom: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .rating-label { font-weight: 600; font-size: 0.75rem; }
        .rating-score {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 700;
        }
        .rating-high { background: #D1FAE5; color: #059669; }
        .rating-medium { background: #FEFCE8; color: #EAB308; }
        .rating-low { background: #FEE2E2; color: #DC2626; }

        /* Action Buttons */
        .action-buttons-mobile {
            display: flex;
            gap: 12px;
            margin-top: 16px;
        }
        .btn-mobile {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 16px;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
            cursor: pointer;
            border: none;
            font-family: inherit;
        }
        .btn-primary-mobile { background: var(--accent-teal); color: white; }
        .btn-primary-mobile:active { transform: scale(0.97); }
        .btn-outline-mobile { background: transparent; border: 1px solid var(--accent-teal); color: var(--accent-teal); }
        .btn-outline-mobile:active { transform: scale(0.97); }

        /* Logo Header */
        .form-logo-header {
            background: linear-gradient(135deg, #F8FAFE 0%, var(--primary-card) 100%);
            border-radius: 20px;
            padding: 16px;
            margin-bottom: 16px;
            border: 1px solid var(--border-light);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .form-logo-group { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .form-logo-img { height: 45px; width: auto; object-fit: contain; }
        .form-brand-text h4 { font-size: 0.65rem; color: var(--text-secondary); }
        .form-brand-text h3 { font-size: 0.85rem; font-weight: 700; color: var(--primary-deep); }
        .form-brand-text p { font-size: 0.6rem; color: var(--text-muted); }
        .form-badge-group { display: flex; align-items: center; gap: 10px; }
        .form-badge-img { height: 35px; width: auto; object-fit: contain; }

        /* Alert */
        .alert-mobile {
            padding: 12px;
            border-radius: 14px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.75rem;
        }
        .alert-success-mobile { background: #D1FAE5; color: #059669; border-left: 4px solid #10B981; }

        @media (max-width: 480px) {
            .form-logo-img { height: 35px; }
            .form-badge-img { height: 28px; }
            .form-brand-text h3 { font-size: 0.7rem; }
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
                <span>View Feedback</span>
            </div>
        </div>
        <button class="back-button" onclick="history.back()"><i class="fas fa-arrow-left"></i></button>
    </div>
</div>

<main class="mobile-container">
    <?php if (isset($_GET['success'])): ?>
        <div class="alert-mobile alert-success-mobile"><i class="fas fa-check-circle"></i> Status updated successfully!</div>
    <?php endif; ?>

    <!-- Logo Banner - CORRECTED FILENAMES -->
    <div class="form-logo-header">
        <div class="form-logo-group">
            <img src="images/bisu-logo.png" alt="BISU Logo" class="form-logo-img" onerror="this.src='https://placehold.co/45x45?text=BISU'">
            <div class="form-brand-text">
                <h4>Republic of the Philippines</h4>
                <h3>BOHOL ISLAND STATE UNIVERSITY</h3>
                <p>Candijay, Bohol</p>
            </div>
        </div>
        <div class="form-badge-group">
            <!-- FIXED: Corrected filename - bagong_pilipinas.png -->
            <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" class="form-badge-img" onerror="this.onerror=null; this.src='https://placehold.co/35x35?text=BP'">
            <!-- FIXED: Corrected filename - tuv_logo.png -->
            <img src="images/tuv_logo.png" alt="TÜV Rheinland" class="form-badge-img" onerror="this.onerror=null; this.src='https://placehold.co/35x35?text=TUV'">
        </div>
    </div>

    <!-- Feedback Header Card -->
    <div class="mobile-card">
        <div class="mobile-card-header">
            <h2><i class="fas fa-info-circle"></i> Feedback Details</h2>
            <div>
                <span class="badge-mobile <?php echo $feedback['feedback_type'] === 'satisfaction' ? 'badge-satisfaction' : 'badge-complaint'; ?>">
                    <i class="fas fa-<?php echo $feedback['feedback_type'] === 'satisfaction' ? 'star' : 'exclamation-triangle'; ?>"></i>
                    <?php echo ucfirst($feedback['feedback_type']); ?>
                </span>
                <span class="badge-mobile badge-<?php echo $feedback['status'] ?? 'pending'; ?>" style="margin-left: 6px;">
                    <i class="fas fa-flag"></i> <?php echo ucfirst($feedback['status'] ?? 'Pending'); ?>
                </span>
            </div>
        </div>
        <div class="mobile-card-body">
            <div class="info-list">
                <div class="info-row">
                    <div class="info-label"><i class="fas fa-hashtag"></i> Feedback ID</div>
                    <div class="info-value">#<?php echo str_pad($feedback_id, 4, '0', STR_PAD_LEFT); ?></div>
                </div>
                <div class="info-row">
                    <div class="info-label"><i class="fas fa-calendar"></i> Submitted</div>
                    <div class="info-value"><?php echo date('F d, Y h:i A', strtotime($feedback['created_at'])); ?></div>
                </div>
                <div class="info-row">
                    <div class="info-label"><i class="fas fa-building"></i> Office</div>
                    <div class="info-value"><?php echo htmlspecialchars($feedback['display_office'] ?? 'N/A'); ?></div>
                </div>
                <?php if ($is_anonymous_val): ?>
                <div class="info-row">
                    <div class="info-label"><i class="fas fa-user-secret"></i> Status</div>
                    <div class="info-value">Submitted Anonymously</div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($feedback['feedback_type'] === 'satisfaction'): ?>
        <!-- Satisfaction Content -->
        <div class="mobile-card">
            <div class="mobile-card-header"><h2><i class="fas fa-concierge-bell"></i> Service Information</h2></div>
            <div class="mobile-card-body">
                <div class="info-list">
                    <div class="info-row"><div class="info-label"><i class="fas fa-calendar-day"></i> Date of Visit</div><div class="info-value"><?php echo htmlspecialchars($feedback['date_of_visit'] ?? 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-building"></i> Unit/Office</div><div class="info-value"><?php echo htmlspecialchars($feedback['unit_office'] ?? 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-user-tie"></i> Served By</div><div class="info-value"><?php echo htmlspecialchars($feedback['served_by'] ?? 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-users"></i> Client Type</div><div class="info-value"><?php echo htmlspecialchars($feedback['client_type'] ?? 'N/A'); ?></div></div>
                </div>
            </div>
        </div>

        <!-- Ratings -->
        <div class="mobile-card">
            <div class="mobile-card-header"><h2><i class="fas fa-chart-line"></i> Quality Ratings</h2></div>
            <div class="mobile-card-body">
                <?php
                $dimensions = [
                    'responsiveness' => 'Responsiveness',
                    'reliability' => 'Reliability',
                    'access_facilities' => 'Access & Facilities',
                    'communication' => 'Communication',
                    'costs' => 'Costs',
                    'integrity' => 'Integrity',
                    'assurance' => 'Assurance',
                    'outcome' => 'Outcome'
                ];
                foreach ($dimensions as $field => $label):
                    $rating = $feedback[$field] ?? 0;
                    $rating_class = $rating >= 4 ? 'rating-high' : ($rating >= 3 ? 'rating-medium' : 'rating-low');
                ?>
                    <div class="rating-item">
                        <span class="rating-label"><?php echo $label; ?></span>
                        <span class="rating-score <?php echo $rating_class; ?>"><?php echo $rating; ?>/5</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Comments -->
        <div class="mobile-card">
            <div class="mobile-card-header"><h2><i class="fas fa-comments"></i> Comments</h2></div>
            <div class="mobile-card-body">
                <div class="info-row" style="margin-bottom: 12px;">
                    <div class="info-label"><i class="fas fa-thumbs-up"></i> Commendations</div>
                    <div class="info-value">
                        <?php 
                        $commendations = trim($feedback['commendations'] ?? '');
                        echo !empty($commendations) ? nl2br(htmlspecialchars($commendations)) : '<em style="color: var(--text-muted);">None provided</em>';
                        ?>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-label"><i class="fas fa-lightbulb"></i> Suggestions</div>
                    <div class="info-value">
                        <?php 
                        $suggestions = trim($feedback['suggestions'] ?? '');
                        echo !empty($suggestions) ? nl2br(htmlspecialchars($suggestions)) : '<em style="color: var(--text-muted);">None provided</em>';
                        ?>
                    </div>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- Complaint Content -->
        <div class="mobile-card">
            <div class="mobile-card-header"><h2><i class="fas fa-exclamation-circle"></i> Complaint Details</h2></div>
            <div class="mobile-card-body">
                <div class="info-list">
                    <div class="info-row"><div class="info-label"><i class="fas fa-user-friends"></i> Person Complained</div><div class="info-value"><?php echo htmlspecialchars($feedback['complaint_person'] ?? 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-calendar"></i> Date of Incident</div><div class="info-value"><?php echo htmlspecialchars($feedback['date_of_incident'] ?? 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-clock"></i> Time of Incident</div><div class="info-value"><?php echo htmlspecialchars($feedback['time_of_incident'] ?? 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-map-marker-alt"></i> Place</div><div class="info-value"><?php echo htmlspecialchars($feedback['place_of_incident'] ?? 'N/A'); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-gavel"></i> Act Complained</div><div class="info-value"><?php echo nl2br(htmlspecialchars($feedback['act_complained'] ?? 'N/A')); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-file-alt"></i> Narrative</div><div class="info-value"><?php echo nl2br(htmlspecialchars($feedback['complaint_narrative'] ?? 'N/A')); ?></div></div>
                    <div class="info-row"><div class="info-label"><i class="fas fa-bullseye"></i> Expected Outcome</div><div class="info-value"><?php echo nl2br(htmlspecialchars($feedback['expected_outcome'] ?? 'N/A')); ?></div></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Action Buttons -->
    <div class="action-buttons-mobile">
        <button class="btn-mobile btn-outline-mobile" onclick="history.back()"><i class="fas fa-arrow-left"></i> Go Back</button>
        <a href="user_dashboard.php" class="btn-mobile btn-primary-mobile"><i class="fas fa-home"></i> Dashboard</a>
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

</body>
</html>

<?php elseif (!$feedback): ?>
<!-- Error Page for Mobile Clients -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Not Found | BISU Feedback</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #F4F7FC; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .error-card { background: white; border-radius: 28px; padding: 40px 24px; text-align: center; max-width: 400px; margin: 0 auto; box-shadow: 0 8px 32px rgba(0,0,0,0.08); border: 1px solid #E2E8F0; }
        .error-card i { font-size: 4rem; color: #EF4444; margin-bottom: 20px; }
        .error-card h2 { font-size: 1.5rem; margin-bottom: 12px; color: #1E293B; }
        .error-card p { color: #64748B; margin-bottom: 24px; font-size: 0.9rem; }
        .btn { display: inline-block; padding: 12px 24px; background: #0D9488; color: white; text-decoration: none; border-radius: 40px; font-weight: 600; margin: 0 6px; }
        .btn-outline { background: transparent; border: 1px solid #0D9488; color: #0D9488; }
        .btn-group { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
    </style>
</head>
<body>
    <div class="error-card">
        <i class="fas fa-exclamation-triangle"></i>
        <h2>Feedback Not Found</h2>
        <p><?php echo htmlspecialchars($error_message ?: 'The feedback you are looking for does not exist or you do not have permission to view it.'); ?></p>
        <div class="btn-group">
            <a href="javascript:history.back()" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Go Back</a>
            <a href="user_dashboard.php" class="btn"><i class="fas fa-home"></i> Dashboard</a>
        </div>
    </div>
</body>
</html>
<?php endif; ?>


<!-- ========== WEB LAYOUT (FOR ADMINS, DIRECTORS, FACULTY/STAFF) ========== -->
<?php if (!$use_mobile_layout && $feedback): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo $feedback ? htmlspecialchars($page_title) : 'Feedback Not Found'; ?> | BISU Feedback System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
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
            --transition: all 0.2s ease;
        }
        body { font-family: 'Inter', sans-serif; background: var(--bg-main); color: var(--text-primary); min-height: 100vh; }
        
        /* Navigation */
        .top-bar {
            background: var(--primary-card);
            border-bottom: 1px solid var(--border-light);
            padding: 0.75rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: var(--shadow-sm);
        }
        .logo-area {
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }
        .bisu-logo {
            height: 45px;
            width: auto;
            object-fit: contain;
            border-radius: 4px;
        }
        .brand-text h1 { font-size: 1.2rem; font-weight: 800; color: var(--primary-deep); }
        .brand-text span { font-size: 0.65rem; color: var(--text-muted); }
        
        /* Main Content */
        main { padding: 2rem; max-width: 1200px; margin: 0 auto; }
        
        /* Cards */
        .card {
            background: var(--primary-card);
            border-radius: 24px;
            border: 1px solid var(--border-light);
            margin-bottom: 1.5rem;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }
        .card-header {
            background: #F8FAFE;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .card-header h2 {
            font-size: 1rem;
            font-weight: 700;
            color: var(--primary-deep);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .card-header h2 i { color: var(--accent-teal); }
        .card-body { padding: 1.5rem; }
        
        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.8rem;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        .badge-satisfaction { background: #E6F7EC; color: var(--success-emerald); }
        .badge-complaint { background: #FEF2F2; color: var(--accent-red); }
        .badge-pending { background: #FEFCE8; color: #EAB308; }
        .badge-reviewed { background: #EFF6FF; color: var(--accent-blue); }
        .badge-resolved { background: #E6F7EC; color: var(--success-emerald); }
        .badge-anonymous { background: #F1F5F9; color: var(--accent-purple); }
        
        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1rem;
        }
        .info-item {
            background: #F8FAFE;
            padding: 1rem;
            border-radius: 16px;
            border: 1px solid var(--border-light);
        }
        .info-label {
            font-size: 0.7rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }
        .info-label i { color: var(--accent-teal); }
        .info-value {
            font-size: 0.9rem;
            font-weight: 500;
            color: var(--text-primary);
            word-break: break-word;
        }
        
        /* Rating Table */
        .rating-table { width: 100%; border-collapse: collapse; }
        .rating-table th, .rating-table td {
            padding: 0.8rem;
            text-align: left;
            border-bottom: 1px solid var(--border-light);
        }
        .rating-table th {
            background: #F8FAFE;
            font-weight: 700;
            color: var(--primary-deep);
        }
        .rating-value {
            display: inline-block;
            padding: 0.2rem 0.8rem;
            border-radius: 30px;
            font-weight: 700;
        }
        .rating-high { background: #E6F7EC; color: var(--success-emerald); }
        .rating-medium { background: #FEFCE8; color: var(--accent-gold); }
        .rating-low { background: #FEF2F2; color: var(--accent-red); }
        
        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 1.3rem;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
            cursor: pointer;
            border: none;
            font-family: inherit;
        }
        .btn-primary { background: var(--accent-teal); color: white; }
        .btn-primary:hover { background: #0B7A6F; transform: translateY(-2px); }
        .btn-secondary { background: #F1F5F9; color: var(--text-secondary); }
        .btn-secondary:hover { background: #E2E8F0; transform: translateY(-2px); }
        .btn-outline { background: transparent; border: 1px solid var(--accent-teal); color: var(--accent-teal); }
        .btn-outline:hover { background: var(--accent-teal-light); transform: translateY(-2px); }
        
        .action-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            margin-top: 1rem;
        }
        
        .error-container {
            background: white;
            border-radius: 24px;
            padding: 3rem;
            text-align: center;
            max-width: 500px;
            margin: 2rem auto;
        }
        .alert-success {
            background: #E6F7EC;
            color: var(--success-emerald);
            padding: 1rem;
            border-radius: 12px;
            margin-bottom: 1rem;
        }
        
        @media (max-width: 768px) {
            main { padding: 1rem; }
            .top-bar { flex-direction: column; }
            .info-grid { grid-template-columns: 1fr; }
            .action-buttons { flex-direction: column; }
            .btn { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>

<div class="top-bar">
    <div class="logo-area">
        <img src="images/bisu-logo.png" alt="BISU Logo" class="bisu-logo">
        <div class="brand-text">
            <h1>BISU Feedback</h1>
            <span>Admin Portal</span>
        </div>
    </div>
    <div class="logo-area" style="gap: 1rem;">
        <!-- FIXED: Corrected filename - bagong_pilipinas.png -->
        <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" style="height: 40px; width: auto; object-fit: contain;" onerror="this.onerror=null; this.src='https://placehold.co/40x40?text=BP'">
        <div style="border-left: 1px solid var(--border-light); padding-left: 1rem;">
            <!-- FIXED: Corrected filename - tuv_logo.png -->
            <img src="images/tuv_logo.png" alt="TÜV Rheinland" style="height: 40px; width: auto; object-fit: contain;" onerror="this.onerror=null; this.src='https://placehold.co/40x40?text=TUV'">
        </div>
    </div>
</div>

<main>
    <?php if (isset($_GET['success'])): ?>
        <div class="alert-success"><i class="fas fa-check-circle"></i> Status updated successfully!</div>
    <?php endif; ?>
    
    <?php if (!$feedback): ?>
        <div class="error-container">
            <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: var(--accent-red); margin-bottom: 1rem;"></i>
            <h2 style="margin-bottom: 0.5rem;">Feedback Not Found</h2>
            <p style="color: var(--text-muted); margin-bottom: 1.5rem;"><?php echo htmlspecialchars($error_message ?: 'The feedback you are looking for does not exist.'); ?></p>
            <div class="action-buttons" style="justify-content: center;">
                <a href="javascript:history.back()" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Go Back</a>
                <a href="<?php echo $is_admin ? 'admin_feedback.php' : ($is_faculty_staff ? 'faculty_staff_dashboard.php' : 'user_dashboard.php'); ?>" class="btn btn-primary"><i class="fas fa-home"></i> Dashboard</a>
            </div>
        </div>
    <?php else: ?>
        <!-- Header Card -->
        <div class="card" style="margin-bottom: 1.5rem;">
            <div class="card-header" style="background: #F8FAFE; padding: 1.5rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; width: 100%;">
                    <div style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
                        <img src="images/bisu-logo.png" alt="BISU Logo" style="height: 55px; width: auto;">
                        <div>
                            <h4 style="color: var(--primary-deep); font-size: 1.1rem;">Republic of the Philippines</h4>
                            <h3 style="color: var(--primary-deep); font-weight: 700;">BOHOL ISLAND STATE UNIVERSITY</h3>
                            <p style="font-size: 0.8rem; color: var(--text-secondary);">Candijay, 6312, Bohol, Philippines</p>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <!-- FIXED: Corrected filename - bagong_pilipinas.png -->
                        <img src="images/bagong_pilipinas.png" alt="Bagong Pilipinas" style="height: 50px; width: auto;" onerror="this.onerror=null; this.src='https://placehold.co/50x50?text=BP'">
                        <div style="border-left: 2px solid var(--border-light); padding-left: 1rem;">
                            <!-- FIXED: Corrected filename - tuv_logo.png -->
                            <img src="images/tuv_logo.png" alt="TÜV Rheinland" style="height: 50px; width: auto;" onerror="this.onerror=null; this.src='https://placehold.co/50x50?text=TUV'">
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1rem;">
                    <h2 style="font-size: 1.3rem;"><i class="fas fa-info-circle" style="color: var(--accent-teal);"></i> Feedback Details</h2>
                    <div>
                        <span class="badge <?php echo $feedback['feedback_type'] === 'satisfaction' ? 'badge-satisfaction' : 'badge-complaint'; ?>">
                            <i class="fas fa-<?php echo $feedback['feedback_type'] === 'satisfaction' ? 'star' : 'exclamation-triangle'; ?>"></i>
                            <?php echo ucfirst($feedback['feedback_type']); ?>
                        </span>
                        <span class="badge badge-<?php echo $feedback['status'] ?? 'pending'; ?>" style="margin-left: 0.5rem;">
                            <i class="fas fa-flag"></i> <?php echo ucfirst($feedback['status'] ?? 'Pending'); ?>
                        </span>
                        <?php if ($is_anonymous_val): ?>
                            <span class="badge badge-anonymous" style="margin-left: 0.5rem;"><i class="fas fa-user-secret"></i> Anonymous</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="info-grid">
                    <div class="info-item"><div class="info-label"><i class="fas fa-hashtag"></i> Feedback ID</div><div class="info-value">#<?php echo str_pad($feedback_id, 4, '0', STR_PAD_LEFT); ?></div></div>
                    <div class="info-item"><div class="info-label"><i class="fas fa-calendar"></i> Submitted Date</div><div class="info-value"><?php echo date('F d, Y h:i A', strtotime($feedback['created_at'])); ?></div></div>
                    <?php if (!$is_anonymous_val && ($is_admin || $is_director)): ?>
                    <div class="info-item"><div class="info-label"><i class="fas fa-user"></i> Submitted By</div><div class="info-value"><?php echo htmlspecialchars($feedback['full_name'] ?? $feedback['username'] ?? 'Unknown'); ?></div></div>
                    <?php endif; ?>
                    <div class="info-item"><div class="info-label"><i class="fas fa-building"></i> Office</div><div class="info-value"><?php echo htmlspecialchars($feedback['display_office'] ?? 'N/A'); ?></div></div>
                </div>
            </div>
        </div>
        
        <?php if ($feedback['feedback_type'] === 'satisfaction'): ?>
            <div class="card"><div class="card-header"><h2><i class="fas fa-concierge-bell"></i> Service Information</h2></div><div class="card-body"><div class="info-grid">
                <div class="info-item"><div class="info-label"><i class="fas fa-calendar-day"></i> Date of Visit</div><div class="info-value"><?php echo htmlspecialchars($feedback['date_of_visit'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-building"></i> Unit/Office</div><div class="info-value"><?php echo htmlspecialchars($feedback['unit_office'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-user-tie"></i> Served By</div><div class="info-value"><?php echo htmlspecialchars($feedback['served_by'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-users"></i> Client Type</div><div class="info-value"><?php echo htmlspecialchars($feedback['client_type'] ?? 'N/A'); ?></div></div>
            </div></div></div>
            
            <div class="card"><div class="card-header"><h2><i class="fas fa-chart-line"></i> Quality Dimensions Ratings</h2></div><div class="card-body" style="overflow-x: auto;">
                <table class="rating-table"><thead><tr><th>Dimension</th><th>Rating</th><th>Evaluation</th></tr></thead><tbody>
                <?php
                $dimensions = ['responsiveness'=>'Responsiveness','reliability'=>'Reliability','access_facilities'=>'Access & Facilities','communication'=>'Communication','costs'=>'Costs','integrity'=>'Integrity','assurance'=>'Assurance','outcome'=>'Outcome'];
                $rating_labels = [5=>'Very Satisfied',4=>'Satisfied',3=>'Neutral',2=>'Dissatisfied',1=>'Very Dissatisfied'];
                foreach ($dimensions as $field => $label):
                    $rating = $feedback[$field] ?? 0;
                    $rating_class = $rating >= 4 ? 'rating-high' : ($rating >= 3 ? 'rating-medium' : 'rating-low');
                ?>
                <tr><td><strong><?php echo $label; ?></strong></td><td><span class="rating-value <?php echo $rating_class; ?>"><?php echo $rating; ?>/5</span></td><td><?php echo $rating_labels[$rating] ?? ($rating > 0 ? 'Rated' : 'Not rated'); ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
            </div></div>
            
            <div class="card"><div class="card-header"><h2><i class="fas fa-comments"></i> Comments & Feedback</h2></div><div class="card-body">
                <div class="info-item" style="margin-bottom: 1rem;"><div class="info-label"><i class="fas fa-thumbs-up"></i> Commendations</div><div class="info-value"><?php $c=trim($feedback['commendations']??''); echo !empty($c) ? nl2br(htmlspecialchars($c)) : '<em style="color: var(--text-muted);">None provided</em>'; ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-lightbulb"></i> Suggestions</div><div class="info-value"><?php $s=trim($feedback['suggestions']??''); echo !empty($s) ? nl2br(htmlspecialchars($s)) : '<em style="color: var(--text-muted);">None provided</em>'; ?></div></div>
            </div></div>
            
        <?php else: ?>
            <div class="card"><div class="card-header"><h2><i class="fas fa-exclamation-circle"></i> Complaint Details</h2></div><div class="card-body"><div class="info-grid">
                <div class="info-item"><div class="info-label"><i class="fas fa-user-friends"></i> Person Complained</div><div class="info-value"><?php echo htmlspecialchars($feedback['complaint_person'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-calendar"></i> Date of Incident</div><div class="info-value"><?php echo htmlspecialchars($feedback['date_of_incident'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-clock"></i> Time of Incident</div><div class="info-value"><?php echo htmlspecialchars($feedback['time_of_incident'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-map-marker-alt"></i> Place of Incident</div><div class="info-value"><?php echo htmlspecialchars($feedback['place_of_incident'] ?? 'N/A'); ?></div></div>
                <div class="info-item full-width"><div class="info-label"><i class="fas fa-gavel"></i> Act Complained</div><div class="info-value"><?php echo nl2br(htmlspecialchars($feedback['act_complained'] ?? 'N/A')); ?></div></div>
                <div class="info-item full-width"><div class="info-label"><i class="fas fa-file-alt"></i> Narrative Report</div><div class="info-value"><?php echo nl2br(htmlspecialchars($feedback['complaint_narrative'] ?? 'N/A')); ?></div></div>
                <div class="info-item full-width"><div class="info-label"><i class="fas fa-bullseye"></i> Expected Outcome</div><div class="info-value"><?php echo nl2br(htmlspecialchars($feedback['expected_outcome'] ?? 'N/A')); ?></div></div>
            </div></div></div>
            
            <?php if (!$is_anonymous_val || $is_admin): ?>
            <div class="card"><div class="card-header"><h2><i class="fas fa-user"></i> Complainant Information</h2></div><div class="card-body"><div class="info-grid">
                <div class="info-item"><div class="info-label"><i class="fas fa-user"></i> Name</div><div class="info-value"><?php echo htmlspecialchars($feedback['complainant_name'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-map-pin"></i> Address</div><div class="info-value"><?php echo htmlspecialchars($feedback['address'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-venus-mars"></i> Sex</div><div class="info-value"><?php echo htmlspecialchars($feedback['satisfaction_sex'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-birthday-cake"></i> Age</div><div class="info-value"><?php echo htmlspecialchars($feedback['age'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-ring"></i> Civil Status</div><div class="info-value"><?php echo htmlspecialchars($feedback['civil_status'] ?? 'N/A'); ?></div></div>
                <div class="info-item"><div class="info-label"><i class="fas fa-phone"></i> Contact</div><div class="info-value"><?php echo htmlspecialchars($feedback['contact_details'] ?? 'N/A'); ?></div></div>
            </div></div></div>
            <?php endif; ?>
        <?php endif; ?>
        
        <div class="action-buttons">
            <a href="javascript:history.back()" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Go Back</a>
            <?php if ($is_admin): ?>
                <a href="admin_feedback.php" class="btn btn-outline"><i class="fas fa-list"></i> All Feedback</a>
            <?php else: ?>
                <a href="<?php echo $is_faculty_staff ? 'faculty_staff_dashboard.php' : 'user_dashboard.php'; ?>" class="btn btn-outline"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <?php endif; ?>
        </div>
        
        <?php if ($is_admin && function_exists('updateFeedbackStatus')): ?>
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header"><h2><i class="fas fa-edit"></i> Update Status</h2></div>
            <div class="card-body">
                <form method="POST" style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
                    <select name="status" style="padding: 0.6rem 1rem; border-radius: 12px; border: 1px solid var(--border-light); font-family: inherit;">
                        <option value="pending" <?php echo ($feedback['status'] ?? 'pending') === 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="reviewed" <?php echo ($feedback['status'] ?? '') === 'reviewed' ? 'selected' : ''; ?>>Reviewed</option>
                        <option value="resolved" <?php echo ($feedback['status'] ?? '') === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                        <option value="approved" <?php echo ($feedback['status'] ?? '') === 'approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="rejected" <?php echo ($feedback['status'] ?? '') === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                    </select>
                    <button type="submit" name="update_status" class="btn btn-primary"><i class="fas fa-save"></i> Update Status</button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
<?php endif; ?>