<?php
require_once 'config/security.php';
session_start();
send_security_headers();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'config/db.php';
$user_id = $_SESSION['user_id'];

$error_profile = '';
$success_profile = '';
$error_password = '';
$success_password = '';

// Fetch current user details
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    header("Location: logout.php");
    exit();
}

// Handle Profile Photo Removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_photo'])) {
    require_csrf();
    if (!empty($user['profile_photo']) && strpos($user['profile_photo'], 'uploads/profiles/') === 0 && file_exists($user['profile_photo'])) {
        @unlink($user['profile_photo']);
    }
    $pdo->prepare("UPDATE users SET profile_photo = NULL WHERE id = ?")->execute([$user_id]);
    $user['profile_photo'] = null;
    $success_profile = 'Profile photo removed successfully.';
}

// Handle Profile Details & Photo Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    require_csrf();
    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);

    if (empty($name) || empty($phone)) {
        $error_profile = 'All fields are required.';
    } elseif (!preg_match('/^[0-9]{8,15}$/', $phone)) {
        $error_profile = 'Please enter a valid phone number (8-15 digits).';
    } else {
        // Check if phone number is taken by another user
        $stmt_check = $pdo->prepare("SELECT id FROM users WHERE phone = ? AND id != ?");
        $stmt_check->execute([$phone, $user_id]);
        if ($stmt_check->fetch()) {
            $error_profile = 'This phone number is already registered by another user.';
        } else {
            $new_photo_path = $user['profile_photo'] ?? null;

            // Optional profile photo upload
            if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {
                    $error_profile = 'Failed to upload profile photo.';
                } else {
                    $file = $_FILES['profile_photo'];
                    $fileTmp = $file['tmp_name'];
                    $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                    $fileMime = mime_content_type($fileTmp);
                    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

                    if (!in_array($fileExt, $allowedExts, true) || !in_array($fileMime, $allowedMimes, true)) {
                        $error_profile = 'Only JPG, JPEG, PNG, GIF, or WEBP images are allowed.';
                    } elseif (@getimagesize($fileTmp) === false) {
                        $error_profile = 'Invalid image file uploaded.';
                    } elseif ($file['size'] > 5 * 1024 * 1024) {
                        $error_profile = 'Profile photo is too large. Max size is 5MB.';
                    } else {
                        $uploadDir = 'uploads/profiles/';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }
                        $fileName = 'user_' . (int)$user_id . '_' . bin2hex(random_bytes(6)) . '.' . $fileExt;
                        $destPath = $uploadDir . $fileName;

                        if (move_uploaded_file($fileTmp, $destPath)) {
                            if (!empty($new_photo_path) && strpos($new_photo_path, 'uploads/profiles/') === 0 && file_exists($new_photo_path)) {
                                @unlink($new_photo_path);
                            }
                            $new_photo_path = $destPath;
                        } else {
                            $error_profile = 'Could not save uploaded profile photo.';
                        }
                    }
                }
            }

            if ($error_profile === '') {
                $stmt_update = $pdo->prepare("UPDATE users SET name = ?, phone = ?, profile_photo = ? WHERE id = ?");
                try {
                    $stmt_update->execute([$name, $phone, $new_photo_path, $user_id]);
                    $_SESSION['user_name'] = $name;
                    $success_profile = 'Profile updated successfully!';

                    $user['name'] = $name;
                    $user['phone'] = $phone;
                    $user['profile_photo'] = $new_photo_path;
                } catch (PDOException $e) {
                    $error_profile = 'An error occurred. Please try again.';
                }
            }
        }
    }
}

// Handle Password Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    require_csrf();
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error_password = 'All password fields are required.';
    } elseif (strlen($new_password) < 6) {
        $error_password = 'New password must be at least 6 characters.';
    } elseif ($new_password !== $confirm_password) {
        $error_password = 'New passwords do not match.';
    } else {
        // Verify current password
        if (password_verify($current_password, $user['password'])) {
            // Update password
            $hashed_password = password_hash($new_password, PASSWORD_BCRYPT);
            $stmt_pass = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            try {
                $stmt_pass->execute([$hashed_password, $user_id]);
                $success_password = 'Password changed successfully!';
                
                // Refresh local password hash
                $user['password'] = $hashed_password;
            } catch (PDOException $e) {
                $error_password = 'An error occurred. Please try again.';
            }
        } else {
            $error_password = 'Current password is incorrect.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Corner Flag Arena</title>
    <link rel="icon" href="assets/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css?v=<?php echo filemtime(__DIR__ . '/css/style.css'); ?>">
</head>
<body class="mgmt-page">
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
                <li><a href="management.php">Management &amp; Rules</a></li>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="profile.php" class="active">Profile</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </div>
    </header>

    <div class="container">
        <?php
            $hasAvatar = !empty($user['profile_photo']) && file_exists($user['profile_photo']);
        ?>
        <!-- Profile Banner -->
        <div class="dash-welcome-pro">
            <div style="display: flex; align-items: center; gap: 1.15rem;">
                <div class="user-avatar-ring lg">
                    <?php if ($hasAvatar): ?>
                        <img src="<?php echo htmlspecialchars($user['profile_photo']); ?>" alt="<?php echo htmlspecialchars($user['name']); ?>">
                    <?php else: ?>
                        <span class="user-avatar-initial"><?php echo htmlspecialchars(strtoupper(substr($user['name'], 0, 1))); ?></span>
                    <?php endif; ?>
                </div>
                <div>
                    <span class="dash-eyebrow">Player Account Settings</span>
                    <h2><?php echo htmlspecialchars($user['name']); ?></h2>
                    <p>Upload your profile photo, update your phone number, or change your password.</p>
                </div>
            </div>
        </div>

        <div class="dashboard-layout">
            <!-- Left Column: Profile Details & Photo -->
            <div class="mgmt-section" style="margin-bottom: 0;">
                <div class="mgmt-section-head" style="margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                    <div>
                        <span class="mgmt-section-eyebrow">Personal Info</span>
                        <h3 class="mgmt-section-title" style="font-size: 1.25rem;">Profile &amp; Photo</h3>
                    </div>
                </div>
                
                <?php if (!empty($success_profile)): ?>
                    <div class="alert alert-success">
                        <span>âœ…</span> <?php echo htmlspecialchars($success_profile); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_profile)): ?>
                    <div class="alert alert-danger">
                        <span>âš ï¸</span> <?php echo htmlspecialchars($error_profile); ?>
                    </div>
                <?php endif; ?>

                <div class="profile-photo-box">
                    <div class="user-avatar-ring md">
                        <?php if ($hasAvatar): ?>
                            <img src="<?php echo htmlspecialchars($user['profile_photo']); ?>" alt="<?php echo htmlspecialchars($user['name']); ?>">
                        <?php else: ?>
                            <span class="user-avatar-initial"><?php echo htmlspecialchars(strtoupper(substr($user['name'], 0, 1))); ?></span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div style="font-weight: 800; color: #0b3b22; font-size: 0.96rem;">Player Profile Photo</div>
                        <div style="font-size: 0.8rem; color: var(--ref-slate); margin-bottom: 0.45rem;">JPG, PNG, GIF, or WEBP (max 5MB)</div>
                        <?php if ($hasAvatar): ?>
                            <form action="profile.php" method="POST" style="display: inline;">
                                <?php echo csrf_field(); ?>
                                <button type="submit" name="remove_photo" class="btn btn-danger" style="padding: 0.3rem 0.75rem; font-size: 0.76rem;">Remove Photo</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <form action="profile.php" method="POST" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label for="profile_photo">Upload / Change Profile Photo</label>
                        <input type="file" id="profile_photo" name="profile_photo" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp">
                    </div>
                    <div class="form-group">
                        <label for="name">Full Name</label>
                        <input type="text" id="name" name="name" class="form-control" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                    </div>
                    <button type="submit" name="update_profile" class="btn btn-primary btn-block" style="margin-top: 1.25rem;">Save Profile &amp; Photo</button>
                </form>
            </div>

            <!-- Right Column: Change Password -->
            <div class="mgmt-section" style="margin-bottom: 0;">
                <div class="mgmt-section-head" style="margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                    <div>
                        <span class="mgmt-section-eyebrow">Account Security</span>
                        <h3 class="mgmt-section-title" style="font-size: 1.25rem;">Change Password</h3>
                    </div>
                </div>
                
                <?php if (!empty($success_password)): ?>
                    <div class="alert alert-success">
                        <span>âœ…</span> <?php echo htmlspecialchars($success_password); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($error_password)): ?>
                    <div class="alert alert-danger">
                        <span>âš ï¸</span> <?php echo htmlspecialchars($error_password); ?>
                    </div>
                <?php endif; ?>

                <form action="profile.php" method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password" class="form-control" placeholder="Enter current password" required>
                    </div>
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" placeholder="Minimum 6 characters" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Repeat new password" required>
                    </div>
                    <button type="submit" name="change_password" class="btn btn-yellow btn-block" style="margin-top: 1.5rem;">Change Password</button>
                </form>
            </div>
        </div>
    </div>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Corner Flag Arena. All rights reserved.</p>
        </div>
    </footer>
    <script src="assets/nav.js?v=<?php echo filemtime(__DIR__ . '/assets/nav.js'); ?>"></script>
</body>
</html>
