<?php
require_once 'config/security.php';
session_start();
send_security_headers();

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header("Location: admin_dashboard.php");
    exit();
}

require_once 'config/db.php';

$error = '';
$rate_key = 'admin_login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    // Rate limiting — 5 attempts, 15-min lockout (IP-bound in MySQL)
    if (is_rate_limited($rate_key)) {
        $mins = get_lockout_minutes_remaining($rate_key);
        $error = "Too many failed attempts. Please wait {$mins} minute(s) before trying again.";
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            reset_rate_limit($rate_key);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username']  = $admin['username'];
            header("Location: admin_dashboard.php");
            exit();
        } else {
            record_failed_attempt($rate_key);
            $error = 'Invalid admin credentials.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Corner Flag Arena</title>
    <link rel="icon" href="assets/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css?v=<?php echo filemtime(__DIR__ . '/css/style.css'); ?>">
</head>
<body class="admin-login-page">
    <header>
        <div class="header-container">
            <a href="index.php" class="logo-wrapper">
                <img src="assets/logo.png" alt="Corner Flag Arena Logo">
                <div class="logo-text">
                    CORNER FLAG
                    <span>ARENA</span>
                </div>
            </a>
            <ul class="nav-links">
                <li><a href="index.php">Home</a></li>
                <li><a href="management.php">Management</a></li>
                <li><a href="admin_login.php" class="active">Admin Portal</a></li>
            </ul>
        </div>
    </header>

    <main class="admin-login-shell">
        <div class="admin-login-card">
            <div class="admin-login-head">
                <img src="assets/logo.png" alt="Corner Flag Arena Crest" class="admin-login-crest">
                <span class="admin-login-pill">🔒 Authorized Access Only</span>
                <h2>Admin Portal</h2>
                <p>Corner Flag Arena Management &amp; Operations</p>
            </div>

            <div class="admin-login-body">
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger" style="margin-bottom: 1.15rem;">
                        <span>⚠️</span> <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <form action="admin_login.php" method="POST" autocomplete="on">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label for="username">Admin Username</label>
                        <input type="text" id="username" name="username" class="form-control" placeholder="Enter admin username" required autocomplete="username" autofocus>
                    </div>
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-toggle-wrap">
                            <input type="password" id="password" name="password" class="form-control" placeholder="Enter password" required autocomplete="current-password">
                            <button type="button" id="toggleAdminPwd" class="password-toggle-btn" aria-label="Show password">Show</button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block admin-login-submit">
                        Sign In to Dashboard &rarr;
                    </button>
                </form>

                <div class="admin-login-security">
                    Protected by CSRF verification, encrypted sessions &amp; IP rate limiting.
                </div>

                <div class="auth-footer" style="margin-top: 1.25rem;">
                    <a href="index.php">&larr; Back to Main Website</a>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Corner Flag Arena. All rights reserved.</p>
        </div>
    </footer>

    <script>
        const toggleBtn = document.getElementById('toggleAdminPwd');
        const pwdInput = document.getElementById('password');
        if (toggleBtn && pwdInput) {
            toggleBtn.addEventListener('click', function() {
                const isPwd = pwdInput.type === 'password';
                pwdInput.type = isPwd ? 'text' : 'password';
                toggleBtn.textContent = isPwd ? 'Hide' : 'Show';
            });
        }
    </script>
    <script src="assets/nav.js?v=<?php echo filemtime(__DIR__ . '/assets/nav.js'); ?>"></script>
</body>
</html>
