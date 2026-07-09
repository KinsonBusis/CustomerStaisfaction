<?php
// includes/director_nav.php
$current_page = basename($_SERVER['PHP_SELF']);
?>
<style>
.director-nav { background: var(--ruby-red); padding: 0.5rem 2rem; }
.nav-container {
    max-width: 1400px; margin: 0 auto; display: flex;
    justify-content: space-between; align-items: center;
}
.nav-links { display: flex; gap: 0.5rem; list-style: none; }
.nav-links a {
    color: white; text-decoration: none; padding: 0.5rem 1rem;
    border-radius: 4px; display: flex; align-items: center; gap: 0.5rem;
    transition: background 0.3s;
}
.nav-links a:hover, .nav-links a.active { background: rgba(255,255,255,0.2); }
.user-info { display: flex; align-items: center; gap: 1rem; color: white; }
.director-badge-small {
    background: var(--gold); color: var(--ruby-red); padding: 0.2rem 0.5rem;
    border-radius: 4px; font-size: 0.7rem; font-weight: 600;
}
@media (max-width: 768px) {
    .nav-container { flex-direction: column; gap: 0.5rem; }
    .nav-links { flex-wrap: wrap; justify-content: center; }
}
</style>
<nav class="director-nav">
    <div class="nav-container">
        <ul class="nav-links">
            <li><a href="director_dashboard.php" <?php echo $current_page == 'director_dashboard.php' ? 'class="active"' : ''; ?>><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="director_approved.php" <?php echo $current_page == 'director_approved.php' ? 'class="active"' : ''; ?>><i class="fas fa-check-circle"></i> Approved</a></li>
            <li><a href="director_rejected.php" <?php echo $current_page == 'director_rejected.php' ? 'class="active"' : ''; ?>><i class="fas fa-times-circle"></i> Disapproved</a></li>
        </ul>
        <div class="user-info">
            <i class="fas fa-user-tie"></i> <span>Dr. Gina M. Galbo</span>
            <span class="director-badge-small">Director</span>
            <a href="logout.php" style="color: white;"><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>
</nav>