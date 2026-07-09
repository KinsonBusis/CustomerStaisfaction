<?php
// Include database configuration first
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth_functions.php';
session_start();

// Redirect if already logged in
if (isLoggedIn()) {
    $redirect = $_SESSION['account_type'] === 'admin' ? 'admin_dashboard.php' : 'user_dashboard.php';
    header("Location: $redirect");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $client_type = $_POST['client_type'] ?? 'citizen';
    
    // Validation
    if (empty($username) || empty($email) || empty($password) || empty($confirm_password) || empty($full_name)) {
        $error = 'All fields are required';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format';
    } else {
        // Force account_type to 'user' for all registrations
        $account_type = 'user';
        
        // Store client_type in session for analytics
        $_SESSION['registration_client_type'] = $client_type;
        
        // Call registerUser with forced 'user' account type
        $result = registerUser($username, $email, $password, $full_name, $account_type);
        
        if ($result['success']) {
            // Redirect to login page with success message
            header("Location: login.php?registration=success");
            exit();
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <meta name="theme-color" content="#0D9488">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Register | BISU Feedback System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;400;500;600;700;800&display=swap" rel="stylesheet">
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
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--bg-main) 0%, var(--cream-light) 100%);
            color: var(--black);
            line-height: 1.5;
            min-height: 100vh;
            padding-bottom: 70px;
            -webkit-tap-highlight-color: transparent;
        }

        /* Mobile Header */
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

        /* Drawer Menu */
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

        /* Bottom Navigation */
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

        /* Main Container */
        .mobile-container {
            max-width: 500px;
            margin: 0 auto;
            padding: 20px 16px;
        }

        /* Register Card */
        .register-card {
            background: var(--cream-light);
            border-radius: 28px;
            padding: 28px 24px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-grace);
            margin-bottom: 20px;
        }

        .auth-header {
            text-align: center;
            margin-bottom: 28px;
        }

        .auth-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--accent-teal), #0B7A6F);
            border-radius: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            box-shadow: 0 8px 20px rgba(13, 148, 136, 0.3);
        }

        .auth-icon i {
            font-size: 2.5rem;
            color: white;
        }

        .auth-header h2 {
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--primary-deep);
            margin-bottom: 6px;
        }

        .auth-header p {
            color: var(--black-soft);
            font-size: 0.85rem;
            margin-bottom: 8px;
        }

        .role-badge {
            display: inline-block;
            padding: 6px 16px;
            border-radius: 40px;
            font-size: 0.7rem;
            font-weight: 600;
            background: linear-gradient(135deg, var(--accent-teal), var(--primary-deep));
            color: white;
        }

        /* Form Styles */
        .auth-form {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-weight: 600;
            color: var(--black);
            font-size: 0.85rem;
        }

        .form-group label i {
            color: var(--accent-teal);
            margin-right: 8px;
            width: 20px;
        }

        .input-wrapper {
            position: relative;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid var(--border-grace);
            border-radius: 16px;
            font-size: 16px;
            transition: var(--transition);
            font-family: inherit;
            background: white;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--accent-teal);
            box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.1);
        }

        .form-group select {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230D9488' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 16px center;
            background-size: 1.2em;
        }

        .password-toggle {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--gray-mid);
            cursor: pointer;
            padding: 8px;
            font-size: 1rem;
        }

        .info-text {
            font-size: 0.7rem;
            color: var(--gray-mid);
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 4px;
        }

        .info-text i {
            font-size: 0.7rem;
        }

        /* Button */
        .btn-register {
            width: 100%;
            padding: 14px 20px;
            border: none;
            border-radius: 40px;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            background: linear-gradient(135deg, var(--accent-teal), #0B7A6F);
            color: white;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 8px;
            min-height: 52px;
        }

        .btn-register:active {
            transform: scale(0.97);
        }

        .btn-register:disabled {
            opacity: 0.7;
            transform: none;
        }

        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-top-color: white;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Form Footer */
        .form-footer {
            text-align: center;
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--border-grace);
        }

        .form-footer p {
            font-size: 0.85rem;
            color: var(--black-soft);
        }

        .form-footer a {
            color: var(--accent-teal);
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .form-footer a:active {
            opacity: 0.7;
        }

        /* Alert Messages */
        .alert {
            padding: 14px 16px;
            border-radius: 16px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.3s ease-out;
            font-size: 0.85rem;
        }

        .alert-error {
            background: rgba(239, 68, 68, 0.08);
            border-left: 4px solid #EF4444;
            color: #B91C1C;
        }

        .alert i {
            font-size: 1.2rem;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Mobile Footer */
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

        /* Utility */
        .text-center {
            text-align: center;
        }

        ::-webkit-scrollbar {
            width: 4px;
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
            .register-card {
                padding: 20px;
            }
            .auth-icon {
                width: 60px;
                height: 60px;
            }
            .auth-icon i {
                font-size: 1.8rem;
            }
            .auth-form {
                gap: 12px;
            }
            .form-group input,
            .form-group select {
                padding: 10px 14px;
            }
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
            <p style="font-weight: 600; margin-top: 8px;">Guest User</p>
            <p style="font-size: 0.8rem; color: var(--gray-mid);">Create an account</p>
        </div>
    </div>
    <a href="index.php" class="drawer-menu-item">
        <i class="fas fa-home"></i>
        <span>Home</span>
    </a>
    <a href="login.php" class="drawer-menu-item">
        <i class="fas fa-key"></i>
        <span>Log in</span>
    </a>
    <a href="register.php" class="drawer-menu-item">
        <i class="fas fa-user-plus"></i>
        <span>Register</span>
    </a>
</div>

<!-- Main Content -->
<main class="mobile-container">
    <div class="register-card" data-aos="fade-up" data-aos-duration="600">
        <div class="auth-header">
            <div class="auth-icon">
                <i class="fas fa-user-plus"></i>
            </div>
            <h2>Create Account</h2>
            <p>Join our community and share your feedback</p>
            <div class="role-badge">
                <i class="fas fa-users"></i> General User Account
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error" data-aos="fade-down">
                <i class="fas fa-exclamation-circle"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <form class="auth-form" method="POST" action="" id="registerForm">
            <div class="form-group">
                <label for="full_name">
                    <i class="fas fa-user"></i> Full Name *
                </label>
                <input type="text" id="full_name" name="full_name" required 
                       value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                       placeholder="Enter your full name"
                       autocomplete="name"
                       inputmode="text">
            </div>

            <div class="form-group">
                <label for="username">
                    <i class="fas fa-user-circle"></i> Username *
                </label>
                <input type="text" id="username" name="username" required 
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                       placeholder="Choose a username"
                       autocomplete="username"
                       inputmode="text">
            </div>

            <div class="form-group">
                <label for="email">
                    <i class="fas fa-envelope"></i> Email Address *
                </label>
                <input type="email" id="email" name="email" required 
                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                       placeholder="Enter your email"
                       autocomplete="email"
                       inputmode="email">
            </div>

            <div class="form-group">
                <label for="client_type">
                    <i class="fas fa-users"></i> Client Type *
                </label>
                <select id="client_type" name="client_type" required>
                    <option value="" disabled <?php echo empty($_POST['client_type']) ? 'selected' : ''; ?>>Select your client type</option>
                    <option value="student" <?php echo (isset($_POST['client_type']) && $_POST['client_type'] === 'student') ? 'selected' : ''; ?>>Student</option>
                    <option value="citizen" <?php echo (isset($_POST['client_type']) && $_POST['client_type'] === 'citizen') ? 'selected' : ''; ?>>Citizen</option>
                    <option value="business" <?php echo (isset($_POST['client_type']) && $_POST['client_type'] === 'business') ? 'selected' : ''; ?>>Business</option>
                    <option value="government" <?php echo (isset($_POST['client_type']) && $_POST['client_type'] === 'government') ? 'selected' : ''; ?>>Government</option>
                </select>
                <div class="info-text">
                    <i class="fas fa-info-circle"></i> Helps us understand our community better.
                </div>
            </div>

            <div class="form-group">
                <label for="password">
                    <i class="fas fa-lock"></i> Password *
                </label>
                <div class="input-wrapper">
                    <input type="password" id="password" name="password" required 
                           placeholder="At least 8 characters"
                           autocomplete="new-password">
                    <button type="button" class="password-toggle" onclick="togglePassword('password')">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
                <div class="info-text" id="passwordStrength">
                    <i class="fas fa-shield-alt"></i> Minimum 8 characters
                </div>
            </div>

            <div class="form-group">
                <label for="confirm_password">
                    <i class="fas fa-lock"></i> Confirm Password *
                </label>
                <div class="input-wrapper">
                    <input type="password" id="confirm_password" name="confirm_password" required 
                           placeholder="Re-enter your password"
                           autocomplete="new-password">
                    <button type="button" class="password-toggle" onclick="togglePassword('confirm_password')">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
                <div class="info-text" id="matchMessage"></div>
            </div>

            <button type="submit" class="btn-register" id="registerBtn">
                <i class="fas fa-user-plus"></i>
                <span>Register Account</span>
            </button>
        </form>

        <div class="form-footer">
            <p>Already have an account? <a href="login.php"><i class="fas fa-sign-in-alt"></i> Log in here</a></p>
        </div>
    </div>
</main>

<!-- Bottom Navigation -->
<nav class="bottom-nav">
    <div class="bottom-nav-items">
        <a href="index.php" class="bottom-nav-item">
            <i class="fas fa-home"></i>
            <span>Home</span>
        </a>
        <a href="login.php" class="bottom-nav-item">
            <i class="fas fa-key"></i>
            <span>Login</span>
        </a>
        <a href="register.php" class="bottom-nav-item active">
            <i class="fas fa-user-plus"></i>
            <span>Register</span>
        </a>
    </div>
</nav>

<!-- Mobile Footer -->
<footer class="mobile-footer">
    <i class="fas fa-university fa-2x" style="color: var(--accent-teal);"></i>
    <p>BISU Candijay - Customer Satisfaction Feedback System</p>
    <p><i class="fas fa-envelope"></i> feedback@bisu.edu.ph</p>
    <p><i class="fas fa-map-pin"></i> Candijay, Bohol, Philippines</p>
    <p style="margin-top: 16px; font-style: italic;">"Salamat sa imong Feedback"</p>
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

    // Password visibility toggle
    function togglePassword(fieldId) {
        const input = document.getElementById(fieldId);
        const toggleBtn = input.parentElement.querySelector('.password-toggle i');
        
        if (input.type === 'password') {
            input.type = 'text';
            toggleBtn.classList.remove('fa-eye');
            toggleBtn.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            toggleBtn.classList.remove('fa-eye-slash');
            toggleBtn.classList.add('fa-eye');
        }
    }

    // Password strength and matching
    const passwordInput = document.getElementById('password');
    const confirmInput = document.getElementById('confirm_password');
    const strengthDiv = document.getElementById('passwordStrength');
    const matchDiv = document.getElementById('matchMessage');

    function checkStrength(pwd) {
        let strength = 0;
        if (pwd.length >= 8) strength++;
        if (pwd.match(/[a-z]/)) strength++;
        if (pwd.match(/[A-Z]/)) strength++;
        if (pwd.match(/[0-9]/)) strength++;
        if (pwd.match(/[^a-zA-Z0-9]/)) strength++;
        return strength;
    }

    function getStrengthText(strength) {
        if (strength <= 2) return { text: 'Weak password - use uppercase, numbers, and symbols', color: '#EF4444', icon: 'exclamation-triangle' };
        if (strength <= 4) return { text: 'Medium strength', color: '#F59E0B', icon: 'check-circle' };
        return { text: 'Strong password!', color: '#10B981', icon: 'check-circle' };
    }

    function updateStrength() {
        const pwd = passwordInput.value;
        const strength = checkStrength(pwd);
        
        if (pwd === '') {
            strengthDiv.innerHTML = '<i class="fas fa-shield-alt"></i> Minimum 8 characters';
            strengthDiv.style.color = 'var(--gray-mid)';
            return;
        }
        
        const result = getStrengthText(strength);
        strengthDiv.innerHTML = `<i class="fas fa-${result.icon}"></i> ${result.text}`;
        strengthDiv.style.color = result.color;
    }

    function validateMatch() {
        if (confirmInput.value === '') {
            matchDiv.innerHTML = '';
            return;
        }
        if (passwordInput.value !== confirmInput.value) {
            matchDiv.innerHTML = '<i class="fas fa-times-circle"></i> Passwords do not match';
            matchDiv.style.color = '#EF4444';
            confirmInput.setCustomValidity('Passwords do not match');
        } else {
            matchDiv.innerHTML = '<i class="fas fa-check-circle"></i> Passwords match';
            matchDiv.style.color = '#10B981';
            confirmInput.setCustomValidity('');
        }
    }

    passwordInput.addEventListener('input', () => {
        updateStrength();
        validateMatch();
    });
    confirmInput.addEventListener('input', validateMatch);

    // Form submission with loading state
    const form = document.getElementById('registerForm');
    const registerBtn = document.getElementById('registerBtn');

    form.addEventListener('submit', function(e) {
        // Additional validation before submission
        const fullName = document.getElementById('full_name').value.trim();
        const username = document.getElementById('username').value.trim();
        const email = document.getElementById('email').value.trim();
        const password = passwordInput.value;
        const confirm = confirmInput.value;
        const clientType = document.getElementById('client_type').value;
        
        if (!fullName || !username || !email || !password || !confirm || !clientType) {
            e.preventDefault();
            showAlert('All fields are required', 'error');
            return;
        }
        
        if (password !== confirm) {
            e.preventDefault();
            showAlert('Passwords do not match', 'error');
            return;
        }
        
        if (password.length < 8) {
            e.preventDefault();
            showAlert('Password must be at least 8 characters', 'error');
            return;
        }
        
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(email)) {
            e.preventDefault();
            showAlert('Please enter a valid email address', 'error');
            return;
        }
        
        // Show loading state
        registerBtn.disabled = true;
        registerBtn.innerHTML = '<div class="spinner"></div><span>Creating account...</span>';
    });

    // Show alert function
    function showAlert(message, type) {
        const existingAlert = document.querySelector('.alert');
        if (existingAlert) existingAlert.remove();
        
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type}`;
        alertDiv.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
            <span>${message}</span>
        `;
        
        const registerCard = document.querySelector('.register-card');
        const authHeader = document.querySelector('.auth-header');
        registerCard.insertBefore(alertDiv, authHeader.nextSibling);
        
        setTimeout(() => {
            alertDiv.style.opacity = '0';
            setTimeout(() => alertDiv.remove(), 300);
        }, 4000);
    }

    // Auto-dismiss error alerts
    setTimeout(function() {
        document.querySelectorAll('.alert').forEach(alert => {
            alert.style.transition = 'opacity 0.5s';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 500);
        });
    }, 5000);

    // Active link highlighting for bottom navigation
    const currentPath = window.location.pathname.split('/').pop();
    const bottomNavItems = document.querySelectorAll('.bottom-nav-item');
    bottomNavItems.forEach(item => {
        const href = item.getAttribute('href');
        if (href === currentPath) {
            item.classList.add('active');
        }
    });

    // Touch feedback
    const interactiveElements = document.querySelectorAll('.btn-register, .bottom-nav-item, .drawer-menu-item, .menu-toggle, .password-toggle');
    interactiveElements.forEach(el => {
        el.addEventListener('touchstart', function() {
            this.style.opacity = '0.7';
        });
        el.addEventListener('touchend', function() {
            this.style.opacity = '1';
        });
        el.addEventListener('touchcancel', function() {
            this.style.opacity = '1';
        });
    });

    // Prevent zoom on input focus
    const inputs = document.querySelectorAll('input, select');
    inputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.style.fontSize = '16px';
        });
    });
</script>
</body>
</html>