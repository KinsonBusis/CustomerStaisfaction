<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <meta name="theme-color" content="#0D9488">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Customer Satisfaction Feedback | BISU Candijay</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary-deep: #0A1C2F;
            --primary-dark: #0F2B3D;
            --accent-teal: #0D9488;
            --accent-teal-light: #E6FFFA;
            --accent-blue: #3B82F6;
            --accent-gold: #F59E0B;
            --success-emerald: #10B981;
            --bg-main: #F4F7FC;
            --cream: #F8FAFE;
            --cream-light: #FFFFFF;
            --black: #1E293B;
            --black-soft: #475569;
            --gray-mid: #94A3B8;
            --border-grace: #E2E8F0;
            --shadow-sm: 0 2px 8px rgba(0, 0, 0, 0.04);
            --shadow-md: 0 4px 16px rgba(0, 0, 0, 0.08);
            --shadow-lg: 0 8px 32px rgba(0, 0, 0, 0.12);
            --transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--bg-main);
            color: var(--black);
            line-height: 1.5;
            padding-bottom: 70px;
            -webkit-tap-highlight-color: transparent;
        }

        /* Mobile-First Navigation */
        .mobile-header {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border-grace);
            padding: 12px 16px;
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 500px;
            margin: 0 auto;
        }

        .logo-area-mobile {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .bisu-logo {
            height: 40px;
            width: auto;
            object-fit: contain;
            border-radius: 8px;
        }

        .brand-text-mobile h1 {
            font-size: 1.1rem;
            font-weight: 700;
            background: linear-gradient(130deg, var(--primary-deep) 0%, var(--accent-teal) 100%);
            background-clip: text;
            -webkit-background-clip: text;
            color: transparent;
        }

        .brand-text-mobile span {
            font-size: 0.6rem;
            color: var(--gray-mid);
            display: block;
        }

        .menu-toggle {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--accent-teal);
            cursor: pointer;
            padding: 8px;
            border-radius: 12px;
            transition: var(--transition);
        }

        .menu-toggle:active {
            background: rgba(13, 148, 136, 0.1);
        }

        /* Mobile Drawer Menu */
        .drawer-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .drawer-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .drawer-menu {
            position: fixed;
            top: 0;
            right: -280px;
            width: 280px;
            height: 100%;
            background: white;
            z-index: 2001;
            transition: right 0.3s ease;
            box-shadow: var(--shadow-lg);
            padding: 20px 0;
            display: flex;
            flex-direction: column;
        }

        .drawer-menu.active {
            right: 0;
        }

        .drawer-header {
            padding: 20px;
            border-bottom: 1px solid var(--border-grace);
            margin-bottom: 16px;
        }

        .drawer-user-info {
            text-align: center;
        }

        .drawer-user-avatar {
            width: 60px;
            height: 60px;
            background: var(--accent-teal);
            border-radius: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
        }

        .drawer-user-avatar i {
            font-size: 2rem;
            color: white;
        }

        .drawer-menu-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 14px 20px;
            color: var(--black);
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
        }

        .drawer-menu-item:active {
            background: rgba(13, 148, 136, 0.1);
        }

        .drawer-menu-item i {
            width: 24px;
            color: var(--accent-teal);
        }

        /* Bottom Navigation Bar */
        .bottom-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(12px);
            border-top: 1px solid var(--border-grace);
            padding: 8px 16px 12px;
            z-index: 1000;
        }

        .bottom-nav-items {
            display: flex;
            justify-content: space-around;
            align-items: center;
            max-width: 500px;
            margin: 0 auto;
        }

        .bottom-nav-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            text-decoration: none;
            color: var(--gray-mid);
            transition: var(--transition);
            padding: 6px 12px;
            border-radius: 24px;
            font-size: 0.7rem;
        }

        .bottom-nav-item i {
            font-size: 1.3rem;
        }

        .bottom-nav-item.active {
            color: var(--accent-teal);
            background: rgba(13, 148, 136, 0.1);
        }

        .bottom-nav-item:active {
            transform: scale(0.95);
        }

        /* Main Container - Mobile First */
        .mobile-container {
            max-width: 500px;
            margin: 0 auto;
            padding: 16px;
        }

        /* Hero Section - Mobile Optimized */
        .hero-card {
            background: linear-gradient(135deg, var(--primary-deep) 0%, var(--primary-dark) 100%);
            border-radius: 24px;
            padding: 24px 20px;
            margin-bottom: 20px;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .hero-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -30%;
            width: 200px;
            height: 200px;
            background: rgba(13, 148, 136, 0.2);
            border-radius: 50%;
        }

        .hero-badge-mobile {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-bottom: 16px;
        }

        .hero-card h2 {
            font-size: 1.6rem;
            font-weight: 700;
            line-height: 1.2;
            margin-bottom: 12px;
        }

        .hero-card p {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 20px;
        }

        .hero-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .btn-mobile-primary {
            flex: 1;
            background: white;
            color: var(--accent-teal);
            padding: 12px 16px;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 600;
            text-align: center;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 0.9rem;
        }

        .btn-mobile-primary:active {
            transform: scale(0.97);
        }

        .btn-mobile-outline {
            flex: 1;
            background: transparent;
            border: 2px solid white;
            color: white;
            padding: 12px 16px;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 600;
            text-align: center;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 0.9rem;
        }

        /* Cards */
        .mobile-card {
            background: var(--cream-light);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-grace);
            transition: var(--transition);
        }

        .mobile-card:active {
            transform: scale(0.99);
        }

        .section-title-mobile {
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--primary-deep);
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title-mobile i {
            color: var(--accent-teal);
            font-size: 1.2rem;
        }

        /* Feature Grid - Mobile */
        .feature-grid-mobile {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .feature-item-mobile {
            background: var(--cream-light);
            border-radius: 16px;
            padding: 16px;
            text-align: center;
            border: 1px solid var(--border-grace);
        }

        .feature-icon-mobile {
            width: 50px;
            height: 50px;
            background: rgba(13, 148, 136, 0.1);
            border-radius: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
        }

        .feature-icon-mobile i {
            font-size: 1.5rem;
            color: var(--accent-teal);
        }

        .feature-item-mobile h4 {
            font-size: 0.9rem;
            margin-bottom: 6px;
        }

        .feature-item-mobile p {
            font-size: 0.75rem;
            color: var(--black-soft);
        }

        /* Stats - Mobile */
        .stats-grid-mobile {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .stat-item-mobile {
            background: var(--cream-light);
            border-radius: 16px;
            padding: 16px 8px;
            text-align: center;
            border: 1px solid var(--border-grace);
        }

        .stat-number-mobile {
            font-size: 1.4rem;
            font-weight: 800;
            color: var(--accent-teal);
        }

        .stat-label-mobile {
            font-size: 0.7rem;
            color: var(--black-soft);
            margin-top: 4px;
        }

        /* Testimonial Carousel */
        .testimonial-scroll {
            overflow-x: auto;
            display: flex;
            gap: 16px;
            padding: 4px 0 16px;
            scroll-snap-type: x mandatory;
            -webkit-overflow-scrolling: touch;
        }

        .testimonial-card-mobile {
            flex: 0 0 85%;
            scroll-snap-align: start;
            background: var(--cream-light);
            border-radius: 20px;
            padding: 20px;
            border: 1px solid var(--border-grace);
        }

        .stars-mobile {
            color: var(--accent-gold);
            margin-bottom: 12px;
            font-size: 0.8rem;
        }

        .testimonial-text {
            font-size: 0.85rem;
            margin-bottom: 12px;
            line-height: 1.5;
        }

        /* CTA Banner - Mobile */
        .cta-banner-mobile {
            background: linear-gradient(115deg, var(--primary-deep) 0%, var(--primary-dark) 100%);
            border-radius: 20px;
            padding: 24px 20px;
            text-align: center;
            color: white;
            margin-bottom: 20px;
        }

        .cta-banner-mobile h3 {
            font-size: 1.2rem;
            margin-bottom: 8px;
        }

        .cta-banner-mobile p {
            font-size: 0.8rem;
            margin-bottom: 16px;
            opacity: 0.9;
        }

        .btn-white-mobile {
            background: white;
            color: var(--accent-teal);
            padding: 12px 20px;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: var(--transition);
        }

        /* Forms - Touch Optimized */
        .form-group-mobile {
            margin-bottom: 20px;
        }

        .form-group-mobile label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            font-size: 0.9rem;
        }

        .form-group-mobile input,
        .form-group-mobile select,
        .form-group-mobile textarea {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid var(--border-grace);
            border-radius: 12px;
            font-size: 16px;
            transition: var(--transition);
            font-family: inherit;
        }

        .form-group-mobile input:focus,
        .form-group-mobile select:focus,
        .form-group-mobile textarea:focus {
            outline: none;
            border-color: var(--accent-teal);
        }

        /* Tables to Cards Conversion */
        .data-card-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .data-item-card {
            background: var(--cream-light);
            border-radius: 16px;
            padding: 16px;
            border-left: 4px solid var(--accent-teal);
            box-shadow: var(--shadow-sm);
        }

        .data-item-title {
            font-weight: 700;
            margin-bottom: 8px;
            font-size: 1rem;
        }

        .data-item-detail {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
            font-size: 0.85rem;
        }

        .data-item-label {
            color: var(--gray-mid);
        }

        .data-item-value {
            font-weight: 500;
        }

        /* Rating Inputs - Touch Friendly */
        .rating-options {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .rating-option {
            flex: 1;
            text-align: center;
        }

        .rating-option input {
            display: none;
        }

        .rating-option label {
            display: block;
            padding: 12px;
            background: var(--bg-main);
            border-radius: 12px;
            cursor: pointer;
            transition: var(--transition);
            font-weight: 500;
        }

        .rating-option input:checked + label {
            background: var(--accent-teal);
            color: white;
        }

        /* Charts Container - Responsive */
        .chart-container {
            background: var(--cream-light);
            border-radius: 20px;
            padding: 16px;
            margin-bottom: 16px;
            border: 1px solid var(--border-grace);
        }

        canvas {
            max-width: 100%;
            height: auto !important;
        }

        /* Footer - Mobile */
        .mobile-footer {
            background: var(--primary-deep);
            color: #CDCDE0;
            padding: 24px 16px;
            margin-top: 20px;
            border-radius: 24px 24px 0 0;
            text-align: center;
        }

        .mobile-footer p {
            font-size: 0.7rem;
            margin-top: 12px;
        }

        /* Loading States */
        .loading-skeleton {
            background: linear-gradient(90deg, var(--border-grace) 25%, var(--bg-main) 50%, var(--border-grace) 75%);
            background-size: 200% 100%;
            animation: loading 1.5s infinite;
        }

        @keyframes loading {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }

        /* Utility Classes */
        .text-center { text-align: center; }
        .mt-2 { margin-top: 8px; }
        .mt-3 { margin-top: 12px; }
        .mb-2 { margin-bottom: 8px; }
        .mb-3 { margin-bottom: 12px; }
        .gap-2 { gap: 8px; }

        /* Touch Optimizations */
        button, 
        .btn-mobile-primary,
        .btn-mobile-outline,
        .btn-white-mobile,
        .bottom-nav-item,
        .drawer-menu-item,
        .feature-item-mobile,
        .mobile-card {
            cursor: pointer;
            min-height: 44px;
        }

        /* Scrollbar Styling */
        ::-webkit-scrollbar {
            width: 4px;
            height: 4px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-main);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--accent-teal);
            border-radius: 4px;
        }

        /* Landscape Orientation */
        @media (orientation: landscape) and (max-height: 500px) {
            body {
                padding-bottom: 0;
            }
            
            .bottom-nav {
                display: none;
            }
            
            .hero-card {
                padding: 16px;
            }
            
            .hero-card h2 {
                font-size: 1.2rem;
            }
        }

        /* Tablet Optimization */
        @media (min-width: 768px) {
            .mobile-container {
                max-width: 700px;
            }
            
            .feature-grid-mobile {
                grid-template-columns: repeat(3, 1fr);
            }
            
            .testimonial-card-mobile {
                flex: 0 0 45%;
            }
        }
    </style>
</head>
<body>

<?php
$isLoggedIn = isset($_SESSION['user_id']);
$isAdmin = ($isLoggedIn && isset($_SESSION['account_type']) && $_SESSION['account_type'] === 'admin');
$dashboardLink = $isAdmin ? 'admin_dashboard.php' : 'user_dashboard.php';
?>

<!-- Mobile Header -->
<div class="mobile-header">
    <div class="header-content">
        <div class="logo-area-mobile">
            <img src="images/bisu-logo.png" alt="BISU Logo" class="bisu-logo" onerror="this.src='https://placehold.co/40x40?text=BISU'">
            <div class="brand-text-mobile">
                <h1>BISU Feedback</h1>
                <span>Candijay Campus</span>
            </div>
        </div>
        <button class="menu-toggle" onclick="toggleDrawer()">
            <i class="fas fa-bars"></i>
        </button>
    </div>
</div>

<!-- Drawer Menu -->
<div class="drawer-overlay" id="drawerOverlay" onclick="toggleDrawer()"></div>
<div class="drawer-menu" id="drawerMenu">
    <div class="drawer-header">
        <div class="drawer-user-info">
            <div class="drawer-user-avatar">
                <i class="fas fa-user-circle"></i>
            </div>
            <?php if ($isLoggedIn): ?>
                <p style="font-weight: 600; margin-top: 8px;"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?></p>
                <p style="font-size: 0.8rem; color: var(--gray-mid);"><?php echo ucfirst($_SESSION['account_type'] ?? 'User'); ?></p>
            <?php else: ?>
                <p style="font-weight: 600; margin-top: 8px;">Guest User</p>
                <p style="font-size: 0.8rem; color: var(--gray-mid);">Please login or register</p>
            <?php endif; ?>
        </div>
    </div>
    <a href="index.php" class="drawer-menu-item">
        <i class="fas fa-home"></i>
        <span>Home</span>
    </a>
    <?php if (!$isLoggedIn): ?>
        <a href="login.php" class="drawer-menu-item">
            <i class="fas fa-key"></i>
            <span>Log in</span>
        </a>
        <a href="register.php" class="drawer-menu-item">
            <i class="fas fa-user-plus"></i>
            <span>Register</span>
        </a>
    <?php else: ?>
        <a href="<?php echo $dashboardLink; ?>" class="drawer-menu-item">
            <i class="fas fa-chalkboard-user"></i>
            <span>Dashboard</span>
        </a>
        <a href="submit_feedback.php" class="drawer-menu-item">
            <i class="fas fa-edit"></i>
            <span>New Feedback</span>
        </a>
        <a href="my_feedback.php" class="drawer-menu-item">
            <i class="fas fa-list"></i>
            <span>My Feedback</span>
        </a>
        <a href="logout.php" class="drawer-menu-item">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
    <?php endif; ?>
</div>

<!-- Main Content -->
<main class="mobile-container">
    <!-- Hero Section -->
    <div class="hero-card" data-aos="fade-up">
        <div class="hero-badge-mobile">
            <i class="fas fa-smile"></i> Your satisfaction, our priority
        </div>
        <h2>Welcome to<br><span style="color: var(--accent-teal);">Feedback System</span></h2>
        <p>Share your voice, help us improve, and see your feedback make a difference.</p>
        <div class="hero-actions">
            <?php if (!$isLoggedIn): ?>
                <a href="register.php" class="btn-mobile-primary">
                    <i class="fas fa-pen-alt"></i> Give feedback
                </a>
                <a href="#features" class="btn-mobile-outline" onclick="scrollToFeatures()">
                    <i class="fas fa-info-circle"></i> Learn more
                </a>
            <?php else: ?>
                <a href="<?php echo $dashboardLink; ?>" class="btn-mobile-primary">
                    <i class="fas fa-chalkboard-user"></i> Dashboard
                </a>
                <a href="submit_feedback.php" class="btn-mobile-outline">
                    <i class="fas fa-edit"></i> New feedback
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Features Section -->
    <div id="features">
        <div class="section-title-mobile">
            <i class="fas fa-star-of-life"></i>
            <h3>Designed for impact</h3>
        </div>
        <div class="feature-grid-mobile">
            <div class="feature-item-mobile" data-aos="zoom-in">
                <div class="feature-icon-mobile">
                    <i class="fas fa-bolt"></i>
                </div>
                <h4>Quick & easy</h4>
                <p>Submit in under 2 minutes</p>
            </div>
            <div class="feature-item-mobile" data-aos="zoom-in" data-aos-delay="100">
                <div class="feature-icon-mobile">
                    <i class="fas fa-chart-line"></i>
                </div>
                <h4>Track progress</h4>
                <p>Monitor resolutions</p>
            </div>
            <div class="feature-item-mobile" data-aos="zoom-in" data-aos-delay="200">
                <div class="feature-icon-mobile">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <h4>Secure & private</h4>
                <p>Your data protected</p>
            </div>
            <div class="feature-item-mobile" data-aos="zoom-in" data-aos-delay="300">
                <div class="feature-icon-mobile">
                    <i class="fas fa-clock"></i>
                </div>
                <h4>24/7 Access</h4>
                <p>Any time, anywhere</p>
            </div>
        </div>
    </div>

    <!-- Stats Section -->
    <div class="stats-grid-mobile" data-aos="fade-up">
        <div class="stat-item-mobile">
            <div class="stat-number-mobile">2.8K+</div>
            <div class="stat-label-mobile">Feedbacks</div>
        </div>
        <div class="stat-item-mobile">
            <div class="stat-number-mobile">96%</div>
            <div class="stat-label-mobile">Resolved</div>
        </div>
        <div class="stat-item-mobile">
            <div class="stat-number-mobile">&lt;24h</div>
            <div class="stat-label-mobile">Response time</div>
        </div>
    </div>

    <!-- Testimonials - Horizontal Scroll -->
    <div class="section-title-mobile">
        <i class="fas fa-heart"></i>
        <h3>What our community says</h3>
    </div>
    <div class="testimonial-scroll">
        <div class="testimonial-card-mobile">
            <div class="stars-mobile">
                <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
            </div>
            <p class="testimonial-text">"The system made me feel heard. My suggestion about library hours was implemented!"</p>
            <strong>— Rea A.</strong>
        </div>
        <div class="testimonial-card-mobile">
            <div class="stars-mobile">
                <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
            </div>
            <p class="testimonial-text">"Admin dashboard gives us real insights. It's a game-changer for decision-making."</p>
            <strong>— Dr. Santos</strong>
        </div>
        <div class="testimonial-card-mobile">
            <div class="stars-mobile">
                <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star-half-alt"></i>
            </div>
            <p class="testimonial-text">"Very responsive support. I love the transparency of the feedback loop."</p>
            <strong>— Liza M.</strong>
        </div>
    </div>

    <!-- CTA Banner -->
    <div class="cta-banner-mobile" data-aos="fade-up">
        <h3><i class="fas fa-comment-heart"></i> Ready to make a difference?</h3>
        <p>Your feedback helps shape a better campus experience.</p>
        <?php if (!$isLoggedIn): ?>
            <a href="register.php" class="btn-white-mobile">
                <i class="fas fa-user-check"></i> Join now — it's free
            </a>
        <?php else: ?>
            <a href="<?php echo $dashboardLink; ?>" class="btn-white-mobile">
                <i class="fas fa-chart-simple"></i> Go to dashboard
            </a>
        <?php endif; ?>
    </div>
</main>

<!-- Bottom Navigation Bar -->
<nav class="bottom-nav">
    <div class="bottom-nav-items">
        <a href="index.php" class="bottom-nav-item active">
            <i class="fas fa-home"></i>
            <span>Home</span>
        </a>
        <?php if (!$isLoggedIn): ?>
            <a href="login.php" class="bottom-nav-item">
                <i class="fas fa-key"></i>
                <span>Login</span>
            </a>
            <a href="register.php" class="bottom-nav-item">
                <i class="fas fa-user-plus"></i>
                <span>Register</span>
            </a>
        <?php else: ?>
            <a href="<?php echo $dashboardLink; ?>" class="bottom-nav-item">
                <i class="fas fa-chalkboard-user"></i>
                <span>Dashboard</span>
            </a>
            <a href="submit_feedback.php" class="bottom-nav-item">
                <i class="fas fa-edit"></i>
                <span>Feedback</span>
            </a>
            <a href="logout.php" class="bottom-nav-item">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        <?php endif; ?>
    </div>
</nav>

<!-- Mobile Footer -->
<footer class="mobile-footer">
    <i class="fas fa-university fa-2x" style="color: var(--accent-teal);"></i>
    <p style="margin-top: 12px;">BISU Candijay - Customer Satisfaction Feedback System</p>
    <p><i class="fas fa-envelope"></i> feedback@bisu.edu.ph</p>
    <p><i class="fas fa-map-pin"></i> Candijay, Bohol, Philippines</p>
    <p style="margin-top: 16px; font-style: italic;">“Salamat sa imong Feedback”</p>
    <p>© 2026 BISU Candijay. All rights reserved.</p>
</footer>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
    // Initialize AOS
    AOS.init({
        duration: 600,
        once: true,
        offset: 20,
        easing: 'ease-out-cubic',
    });

    // Drawer functions
    function toggleDrawer() {
        const overlay = document.getElementById('drawerOverlay');
        const drawer = document.getElementById('drawerMenu');
        overlay.classList.toggle('active');
        drawer.classList.toggle('active');
        document.body.style.overflow = overlay.classList.contains('active') ? 'hidden' : '';
    }

    // Close drawer on escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const overlay = document.getElementById('drawerOverlay');
            if (overlay.classList.contains('active')) {
                toggleDrawer();
            }
        }
    });

    // Smooth scroll to features
    function scrollToFeatures() {
        const featuresSection = document.getElementById('features');
        if (featuresSection) {
            featuresSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    // Active link highlighting for bottom navigation
    const currentPath = window.location.pathname.split('/').pop();
    const bottomNavItems = document.querySelectorAll('.bottom-nav-item');
    bottomNavItems.forEach(item => {
        const href = item.getAttribute('href');
        if (href === currentPath || (currentPath === '' && href === 'index.php')) {
            item.classList.add('active');
        } else {
            item.classList.remove('active');
        }
    });

    // Touch feedback for interactive elements
    const interactiveElements = document.querySelectorAll('.btn-mobile-primary, .btn-mobile-outline, .btn-white-mobile, .feature-item-mobile, .mobile-card');
    interactiveElements.forEach(el => {
        el.addEventListener('touchstart', function() {
            this.style.opacity = '0.7';
        });
        el.addEventListener('touchend', function() {
            this.style.opacity = '1';
        });
    });

    // Prevent zoom on input focus (better UX)
    const inputs = document.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.style.fontSize = '16px';
        });
    });

    // Handle orientation change
    window.addEventListener('orientationchange', function() {
        setTimeout(() => {
            window.dispatchEvent(new Event('resize'));
        }, 100);
    });
</script>
</body>
</html>