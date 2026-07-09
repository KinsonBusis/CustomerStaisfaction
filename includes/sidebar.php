<?php
// includes/sidebar.php - Dynamic sidebar based on account_type from users table

// Get current page filename
$current_page = basename($_SERVER['PHP_SELF']);

// Get account type from session (set during login from users table account_type column)
// Possible values: 'admin', 'user', or other roles you might have
$account_type = $_SESSION['account_type'] ?? 'user';
$user_name = $_SESSION['full_name'] ?? ($account_type === 'admin' ? 'Administrator' : 'User');

// Get pending reports count for admin (only if admin and function exists)
$pending_badge_count = 0;
if ($account_type === 'admin' && function_exists('getPendingReportsCount')) {
    $pending_badge_count = getPendingReportsCount($_SESSION['user_id'] ?? 0);
}

// Get unread notifications count
$unread_notification_count = $unread_notification_count ?? 0;

// Function to check if current page matches
function isActive($page, $current_page) {
    return $page === $current_page ? 'active' : '';
}

// Get query string parameters for preserving filters (admin only)
$query_string = '';
if ($account_type === 'admin') {
    if (isset($_GET['year']) || isset($_GET['month']) || isset($_GET['history_year'])) {
        $params = [];
        if (isset($_GET['year'])) $params['year'] = $_GET['year'];
        if (isset($_GET['month'])) $params['month'] = $_GET['month'];
        if (isset($_GET['history_year'])) $params['history_year'] = $_GET['history_year'];
        if (!empty($params)) {
            $query_string = '?' . http_build_query($params);
        }
    }
}
?>

<div class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <img src="images/bisu-logo.png" alt="BISU Logo" onerror="this.style.display='none'">
        <div class="brand-text">
            <h1>BISU Feedback</h1>
            <?php if ($account_type === 'admin'): ?>
                <span>Administration Portal</span>
            <?php else: ?>
                <span>| BISU Candijay</span>
            <?php endif; ?>
        </div>
    </div>
    
    <ul class="nav-menu">
        <?php if ($account_type === 'admin'): ?>
            <!-- ========== ADMIN MENU (account_type = 'admin') ========== -->
            <li class="nav-item">
                <a href="admin_dashboard.php<?php echo $query_string; ?>" class="nav-link <?php echo isActive('admin_dashboard.php', $current_page); ?>">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a href="admin_feedback.php<?php echo $query_string; ?>" class="nav-link <?php echo isActive('admin_feedback.php', $current_page); ?>">
                    <i class="fas fa-clipboard-list"></i> All Feedback
                </a>
            </li>
            <li class="nav-item">
                <a href="admin_reports.php" class="nav-link <?php echo isActive('admin_reports.php', $current_page); ?>">
                    <i class="fas fa-chart-bar"></i> Reports
                </a>
            </li>
            <li class="nav-item">
                <a href="admin_users.php" class="nav-link <?php echo isActive('admin_users.php', $current_page); ?>">
                    <i class="fas fa-users"></i> Users
                </a>
            </li>
            <li class="nav-item">
                <a href="admin_submit_report.php" class="nav-link <?php echo isActive('admin_submit_report.php', $current_page); ?>">
                    <i class="fas fa-paper-plane"></i> Submit Report
                    <?php if ($pending_badge_count > 0): ?>
                        <span class="sidebar-badge"><?php echo $pending_badge_count; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            
        <?php elseif ($account_type === 'user'): ?>
            <!-- ========== USER MENU (account_type = 'user') ========== -->
            <li class="nav-item">
                <a href="user_dashboard.php" class="nav-link <?php echo isActive('user_dashboard.php', $current_page); ?>">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
            
        <?php else: ?>
            <!-- ========== DEFAULT MENU (other account types) ========== -->
            <li class="nav-item">
                <a href="dashboard.php" class="nav-link <?php echo isActive('dashboard.php', $current_page); ?>">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
            </li>
        <?php endif; ?>
    </ul>
    
    <div class="sidebar-footer">
        <?php if ($account_type === 'admin'): ?>
            <p><i class="fas fa-shield-alt"></i> Secure Admin Area</p>
            <p><i class="fas fa-user-cog"></i> <?php echo htmlspecialchars($user_name); ?></p>
        <?php elseif ($account_type === 'user'): ?>
            <p><i class="fas fa-user-check"></i> User Access</p>
            <p><i class="fas fa-user"></i> <?php echo htmlspecialchars($user_name); ?></p>
        <?php else: ?>
            <p><i class="fas fa-user"></i> <?php echo htmlspecialchars($user_name); ?></p>
        <?php endif; ?>
        <p>v3.0 • BISU Candijay</p>
    </div>
</div>

<style>
/* Sidebar Styles */
.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 280px;
    height: 100vh;
    background: var(--primary-card, #FFFFFF);
    z-index: 1000;
    padding: 2rem 0 1.5rem 0;
    display: flex;
    flex-direction: column;
    transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.4, 1.1);
    overflow-y: auto;
    box-shadow: var(--shadow-md, 0 12px 28px -8px rgba(0, 0, 0, 0.08));
    border-right: 1px solid var(--border-light, #E2E8F0);
}

/* Custom scrollbar */
.sidebar::-webkit-scrollbar {
    width: 4px;
}

.sidebar::-webkit-scrollbar-track {
    background: #E2E8F0;
    border-radius: 4px;
}

.sidebar::-webkit-scrollbar-thumb {
    background: var(--accent-teal, #0D9488);
    border-radius: 4px;
}

.sidebar-logo {
    padding: 0 1.8rem 1.8rem 1.8rem;
    border-bottom: 1px solid var(--border-light, #E2E8F0);
    margin-bottom: 1.8rem;
    display: flex;
    align-items: center;
    gap: 1rem;
}

.sidebar-logo img {
    height: 45px;
    width: auto;
    object-fit: contain;
}

/* Brand Text Styles - Enhanced with gradient */
.brand-text {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
}

.brand-text h1 {
    font-size: 1.5rem;
    font-weight: 800;
    letter-spacing: -0.3px;
    background: linear-gradient(130deg, var(--primary-deep, #0A1C2F) 0%, var(--accent-teal, #0D9488) 100%);
    background-clip: text;
    -webkit-background-clip: text;
    color: transparent;
    margin: 0;
}

.brand-text span {
    font-size: 0.7rem;
    font-weight: 500;
    color: var(--gray-mid, #64748B);
    display: block;
    margin-top: -2px;
}

.nav-menu {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0 1.2rem;
    list-style: none;
    margin: 0;
}

.nav-item {
    list-style: none;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    padding: 0.7rem 1rem;
    border-radius: 14px;
    color: var(--text-secondary, #475569);
    text-decoration: none;
    font-weight: 500;
    font-size: 0.9rem;
    transition: all 0.2s ease;
}

.nav-link i {
    width: 24px;
    font-size: 1.1rem;
    text-align: center;
}

.nav-link:hover {
    background: #F1F5F9;
    color: var(--accent-teal, #0D9488);
}

.nav-link.active {
    background: var(--accent-teal-light, #E6FFFA);
    color: var(--accent-teal, #0D9488);
    font-weight: 600;
    border-left: 3px solid var(--accent-teal, #0D9488);
}

.sidebar-badge {
    background: var(--accent-red, #EF4444);
    color: white;
    font-size: 0.6rem;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 30px;
    margin-left: auto;
    min-width: 20px;
    text-align: center;
}

.sidebar-footer {
    padding: 1.5rem;
    border-top: 1px solid var(--border-light, #E2E8F0);
    margin-top: auto;
    font-size: 0.7rem;
    color: var(--text-muted, #94A3B8);
    text-align: center;
}

.sidebar-footer i {
    margin-right: 4px;
}

.sidebar-footer p {
    margin: 4px 0;
}

/* CSS Variables for fallback */
:root {
    --primary-deep: #0A1C2F;
    --accent-teal: #0D9488;
    --accent-teal-light: #E6FFFA;
    --text-secondary: #475569;
    --text-muted: #94A3B8;
    --border-light: #E2E8F0;
    --accent-red: #EF4444;
    --gray-mid: #64748B;
    --shadow-md: 0 12px 28px -8px rgba(0, 0, 0, 0.08);
    --primary-card: #FFFFFF;
}

/* Mobile responsive */
@media (max-width: 768px) {
    .sidebar {
        transform: translateX(-100%);
        width: 280px;
        z-index: 1100;
    }
    
    .sidebar.open {
        transform: translateX(0);
    }
    
    .nav-link {
        padding: 0.6rem 0.9rem;
        font-size: 0.85rem;
    }
    
    .sidebar-logo {
        padding: 0 1.2rem 1.2rem 1.2rem;
    }
    
    .brand-text h1 {
        font-size: 1.2rem;
    }
}

/* Desktop - sidebar always visible */
@media (min-width: 769px) {
    .sidebar {
        transform: translateX(0) !important;
    }
}
</style>

<script>
// Mobile sidebar toggle
document.addEventListener('DOMContentLoaded', function() {
    const toggleBtn = document.getElementById('mobileToggle');
    const sidebar = document.getElementById('sidebar');
    
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            sidebar.classList.toggle('open');
        });
        
        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            if (window.innerWidth <= 768 && 
                sidebar.classList.contains('open') && 
                !sidebar.contains(event.target) && 
                !toggleBtn.contains(event.target)) {
                sidebar.classList.remove('open');
            }
        });
        
        // Handle window resize
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) {
                sidebar.classList.remove('open');
            }
        });
    }
});
</script>