<?php
// includes/admin_nav.php
/**
 * ADMIN NAVIGATION COMPONENT
 * Include this in all admin pages for consistent navigation
 */
$current_page = basename($_SERVER['PHP_SELF']);

// Include auth functions if not already included
if (!function_exists('getPendingReportsCount')) {
    require_once __DIR__ . '/auth_functions.php';
}

// Get pending reports count for this admin
$pending_count = 0;
if (isset($_SESSION['user_id'])) {
    $pending_count = getPendingReportsCount($_SESSION['user_id']);
}
?>
<style>
:root {
    --ruby-red: #9B111E;
    --dark-red: #7A0D16;
    --white: #FFFFFF;
    --light-gray: #F5F5F5;
    --medium-gray: #E0E0E0;
    --dark-gray: #333333;
    --gold: #C5A028;
}

header {
    background: linear-gradient(135deg, var(--ruby-red), var(--dark-red));
    color: var(--white);
    padding: 0.8rem 2rem;
    box-shadow: 0 4px 20px rgba(155, 17, 30, 0.3);
    position: sticky;
    top: 0;
    z-index: 1000;
    border-bottom: 3px solid var(--gold);
}

.navbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    max-width: 1600px;
    margin: 0 auto;
}

.logo {
    display: flex;
    align-items: center;
    gap: 0.8rem;
}

.logo-icon {
    width: 40px;
    height: 40px;
    background: var(--white);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
}

.logo-icon i {
    font-size: 1.5rem;
    color: var(--ruby-red);
}

.logo-text {
    display: flex;
    flex-direction: column;
}

.logo-text h1 {
    font-size: 1.4rem;
    font-weight: 600;
    color: var(--white);
}

.logo-subtitle {
    font-size: 0.7rem;
    opacity: 0.9;
    color: var(--gold);
    font-weight: 500;
}

.nav-links {
    display: flex;
    gap: 0.3rem;
    list-style: none;
    align-items: center;
    flex-wrap: wrap;
}

.nav-links a {
    color: var(--white);
    text-decoration: none;
    padding: 0.5rem 0.9rem;
    border-radius: 6px;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.9rem;
    white-space: nowrap;
}

.nav-links a:hover,
.nav-links a.active {
    background: rgba(255,255,255,0.15);
    transform: translateY(-2px);
}

.nav-links a i {
    font-size: 0.9rem;
}

/* Badge for pending count */
.pending-badge {
    background: var(--gold);
    color: var(--ruby-red);
    padding: 2px 6px;
    border-radius: 10px;
    font-size: 0.65rem;
    font-weight: 700;
    margin-left: 4px;
}

/* Pulse animation for new pending reports */
@keyframes pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(255, 193, 7, 0.7);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(255, 193, 7, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(255, 193, 7, 0);
    }
}

.pending-badge.new {
    animation: pulse 2s infinite;
}

.user-info {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    background: rgba(255, 255, 255, 0.1);
    padding: 0.4rem 1rem;
    border-radius: 30px;
    border: 1px solid rgba(255,255,255,0.2);
}

.user-avatar {
    width: 30px;
    height: 30px;
    background: linear-gradient(135deg, var(--gold), #D4AF37);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--ruby-red);
    font-weight: 600;
    font-size: 0.9rem;
    border: 2px solid var(--white);
}

.user-name {
    font-weight: 500;
    font-size: 0.85rem;
    color: white;
}

.user-info a {
    color: white;
    padding: 0.2rem 0.4rem;
}

.user-info a:hover {
    background: rgba(255,255,255,0.2);
    border-radius: 50%;
    transform: none;
}

/* Tooltip for pending reports */
[data-tooltip] {
    position: relative;
    cursor: pointer;
}

[data-tooltip]:before {
    content: attr(data-tooltip);
    position: absolute;
    bottom: -30px;
    left: 50%;
    transform: translateX(-50%);
    background: var(--dark-gray);
    color: white;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.7rem;
    white-space: nowrap;
    display: none;
    z-index: 1000;
}

[data-tooltip]:hover:before {
    display: block;
}

@media (max-width: 1200px) {
    .navbar {
        flex-direction: column;
        gap: 1rem;
    }
    
    .nav-links {
        justify-content: center;
    }
}

@media (max-width: 768px) {
    .navbar {
        flex-direction: column;
        gap: 1rem;
    }
    
    .nav-links {
        flex-direction: column;
        width: 100%;
    }
    
    .nav-links a {
        width: 100%;
        justify-content: center;
    }
    
    .logo h1 {
        font-size: 1.4rem;
    }
    
    .user-info {
        margin-top: 0.5rem;
        width: 100%;
        justify-content: center;
    }
}
</style>

<header>
    <nav class="navbar">
        <div class="logo">
            <div class="logo-icon">
                <i class="fas fa-comment-alt"></i>
            </div>
            <div class="logo-text">
                <h1>Feedback System <span class="logo-subtitle">| Admin Panel</span></h1>
            </div>
        </div>
        
        <ul class="nav-links">
            <li>
                <a href="admin_dashboard.php" <?php echo $current_page == 'admin_dashboard.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            
            <li>
                <a href="admin_feedback.php" <?php echo $current_page == 'admin_feedback.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-list"></i> All Feedback
                </a>
            </li>
            
            <li>
                <a href="admin_users.php" <?php echo $current_page == 'admin_users.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-users"></i> Users
                </a>
            </li>
            
            <li>
                <a href="admin_reports.php" <?php echo $current_page == 'admin_reports.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
            </li>
            
            <li>
                <a href="monthly_analytics.php" <?php echo $current_page == 'monthly_analytics.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-chart-line"></i> Analytics
                </a>
            </li>
            
            <li>
                <a href="admin_monthly_report.php" <?php echo $current_page == 'admin_monthly_report.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-calendar-alt"></i> Monthly CSF
                </a>
            </li>
            
            <!-- Submit to Director Button with Pending Badge -->
            <li>
                <a href="admin_submit_report.php" 
                   <?php echo $current_page == 'admin_submit_report.php' ? 'class="active"' : ''; ?>
                   <?php if ($pending_count > 0): ?>data-tooltip="You have <?php echo $pending_count; ?> pending report(s) awaiting director's review"<?php endif; ?>>
                    <i class="fas fa-paper-plane"></i> Submit to Director
                    <?php if ($pending_count > 0): ?>
                        <span class="pending-badge <?php echo $pending_count > 0 ? 'new' : ''; ?>">
                            <?php echo $pending_count; ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
            
            <!-- NEW: My Submissions Link -->
            <li>
                <a href="admin_my_submissions.php" 
                   <?php echo $current_page == 'admin_my_submissions.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-history"></i> My Submissions
                </a>
            </li>
            
            <li>
                <a href="admin_settings.php" <?php echo $current_page == 'admin_settings.php' ? 'class="active"' : ''; ?>>
                    <i class="fas fa-cog"></i> Settings
                </a>
            </li>
            
            <li class="user-info">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($_SESSION['full_name'] ?? 'Admin', 0, 1)); ?>
                </div>
                <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?></span>
                <a href="logout.php" title="Logout"><i class="fas fa-sign-out-alt"></i></a>
            </li>
        </ul>
    </nav>
</header>

<?php
// Optional: Show a notification if there are pending reports
if ($pending_count > 0):
?>
<script>
// Show a subtle notification in console
console.log('📊 You have <?php echo $pending_count; ?> pending report(s) with the Director');
</script>
<?php endif; ?>