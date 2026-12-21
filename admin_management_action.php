<?php
require_once 'config/security.php';
session_start();
send_security_headers();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: admin_dashboard.php");
    exit();
}

require_csrf();

require_once 'config/db.php';
require_once 'config/management_helper.php';

$action = $_POST['action'] ?? '';
$redirect_view = $_POST['redirect_view'] ?? 'management';

function redirect_back(string $view, ?string $date = null): void {
    $url = 'admin_dashboard.php?view=' . urlencode($view);
    if ($date !== null && $date !== '') {
        $url .= '&inspection_date=' . urlencode($date);
    }
    header("Location: " . $url);
    exit();
}

try {
    if ($action === 'update_official') {
        $id               = (int) ($_POST['id'] ?? 0);
        $full_name        = trim($_POST['full_name'] ?? '');
        $nickname         = trim($_POST['nickname'] ?? '');
        $position_title   = trim($_POST['position_title'] ?? '');
        $responsibilities = trim($_POST['responsibilities'] ?? '');

        if ($id <= 0 || $full_name === '' || $position_title === '' || $responsibilities === '') {
            $_SESSION['admin_error'] = 'Full name, job title, and responsibilities are required.';
            redirect_back('management');
        }

        $stmt = $pdo->prepare("SELECT * FROM management_officials WHERE id = ?");
        $stmt->execute([$id]);
        $official = $stmt->fetch();

        if (!$official) {
            $_SESSION['admin_error'] = 'Management official record not found.';
            redirect_back('management');
        }

        $photo_path = $official['photo_path'];

        // Optional portrait upload
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                $_SESSION['admin_error'] = 'Failed to upload portrait image.';
                redirect_back('management');
            }

            $file = $_FILES['photo'];
            $fileTmp = $file['tmp_name'];
            $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $fileMime = mime_content_type($fileTmp);
            $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            if (!in_array($fileExt, $allowedExts, true) || !in_array($fileMime, $allowedMimes, true)) {
                $_SESSION['admin_error'] = 'Only JPG, JPEG, PNG, GIF, or WEBP images are allowed for official portraits.';
                redirect_back('management');
            }

            if (@getimagesize($fileTmp) === false) {
                $_SESSION['admin_error'] = 'Invalid image file uploaded.';
                redirect_back('management');
            }

            if ($file['size'] > 5 * 1024 * 1024) {
                $_SESSION['admin_error'] = 'Portrait image is too large. Max size is 5MB.';
                redirect_back('management');
            }

            $uploadDir = 'uploads/officials/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $newFileName = 'official_' . $id . '_' . bin2hex(random_bytes(6)) . '.' . $fileExt;
            $destPath = $uploadDir . $newFileName;

            if (!move_uploaded_file($fileTmp, $destPath)) {
                $_SESSION['admin_error'] = 'Could not save uploaded portrait.';
                redirect_back('management');
            }

            // Delete previous portrait if stored in uploads/officials/
            if (!empty($photo_path) && strpos($photo_path, 'uploads/officials/') === 0 && file_exists($photo_path)) {
                @unlink($photo_path);
            }
            $photo_path = $destPath;
        }

        $nicknameVal = ($nickname === '') ? null : $nickname;
        $upd = $pdo->prepare(
            "UPDATE management_officials
             SET full_name = ?, nickname = ?, position_title = ?, responsibilities = ?, photo_path = ?
             WHERE id = ?"
        );
        $upd->execute([$full_name, $nicknameVal, $position_title, $responsibilities, $photo_path, $id]);
        $_SESSION['admin_success'] = 'Updated official profile for ' . $full_name . '.';
        redirect_back('management');

    } elseif ($action === 'remove_official_photo') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT photo_path, full_name FROM management_officials WHERE id = ?");
        $stmt->execute([$id]);
        $official = $stmt->fetch();

        if ($official) {
            if (!empty($official['photo_path']) && strpos($official['photo_path'], 'uploads/officials/') === 0 && file_exists($official['photo_path'])) {
                @unlink($official['photo_path']);
            }
            $pdo->prepare("UPDATE management_officials SET photo_path = NULL WHERE id = ?")->execute([$id]);
            $_SESSION['admin_success'] = 'Removed portrait for ' . $official['full_name'] . '. Neutral placeholder restored.';
        }
        redirect_back('management');

    } elseif ($action === 'add_staff') {
        $full_name  = trim($_POST['full_name'] ?? '');
        $role_title = trim($_POST['role_title'] ?? 'Arena Attendant');
        $phone      = trim($_POST['phone'] ?? '');

        if ($full_name === '' || $role_title === '') {
            $_SESSION['admin_error'] = 'Staff name and role are required.';
            redirect_back('duties');
        }

        $stmt = $pdo->prepare("INSERT INTO staff_members (full_name, role_title, phone, status) VALUES (?, ?, ?, 'active')");
        $stmt->execute([$full_name, $role_title, ($phone !== '' ? $phone : null)]);
        $_SESSION['admin_success'] = 'Added staff member: ' . $full_name . '.';
        redirect_back('duties');

    } elseif ($action === 'delete_staff') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM staff_members WHERE id = ?")->execute([$id]);
            $_SESSION['admin_success'] = 'Staff member removed.';
        }
        redirect_back('duties');

    } elseif ($action === 'toggle_staff_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT status FROM staff_members WHERE id = ?");
        $stmt->execute([$id]);
        $staff = $stmt->fetch();
        if ($staff) {
            $next = ($staff['status'] === 'active') ? 'inactive' : 'active';
            $pdo->prepare("UPDATE staff_members SET status = ? WHERE id = ?")->execute([$next, $id]);
            $_SESSION['admin_success'] = 'Staff status updated to ' . $next . '.';
        }
        redirect_back('duties');

    } elseif ($action === 'add_duty') {
        $duty_title        = trim($_POST['duty_title'] ?? '');
        $staff_member_id   = !empty($_POST['staff_member_id']) ? (int) $_POST['staff_member_id'] : null;
        $assigned_to_name  = trim($_POST['assigned_to_name'] ?? '');
        $supervised_by     = trim($_POST['supervised_by'] ?? 'Dayyabu Abubakar (COACH)');
        $due_date          = trim($_POST['due_date'] ?? date('Y-m-d'));
        $operational_notes = trim($_POST['operational_notes'] ?? '');

        if ($staff_member_id !== null && $assigned_to_name === '') {
            $s = $pdo->prepare("SELECT full_name FROM staff_members WHERE id = ?");
            $s->execute([$staff_member_id]);
            $row = $s->fetch();
            if ($row) {
                $assigned_to_name = $row['full_name'];
            }
        }

        if ($duty_title === '' || $assigned_to_name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due_date)) {
            $_SESSION['admin_error'] = 'Duty title, responsible staff member, and valid deadline date are required.';
            redirect_back('duties');
        }

        $stmt = $pdo->prepare(
            "INSERT INTO staff_duties (duty_title, staff_member_id, assigned_to_name, supervised_by, due_date, status, operational_notes)
             VALUES (?, ?, ?, ?, ?, 'Pending', ?)"
        );
        $stmt->execute([$duty_title, $staff_member_id, $assigned_to_name, $supervised_by, $due_date, ($operational_notes !== '' ? $operational_notes : null)]);
        $_SESSION['admin_success'] = 'Duty assigned to ' . $assigned_to_name . '.';
        redirect_back('duties');

    } elseif ($action === 'update_duty') {
        $id                 = (int) ($_POST['id'] ?? 0);
        $status             = $_POST['status'] ?? 'Pending';
        $operational_notes  = trim($_POST['operational_notes'] ?? '');
        $performance_rating = trim($_POST['performance_rating'] ?? '');
        $allowedStatuses    = ['Pending', 'Completed', 'Needs Attention'];

        if ($id <= 0 || !in_array($status, $allowedStatuses, true)) {
            $_SESSION['admin_error'] = 'Invalid duty update request.';
            redirect_back('duties');
        }

        $stmt = $pdo->prepare(
            "UPDATE staff_duties SET status = ?, operational_notes = ?, performance_rating = ? WHERE id = ?"
        );
        $stmt->execute([
            $status,
            ($operational_notes !== '' ? $operational_notes : null),
            ($performance_rating !== '' ? $performance_rating : null),
            $id
        ]);
        $_SESSION['admin_success'] = 'Duty record updated.';
        redirect_back('duties');

    } elseif ($action === 'delete_duty') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM staff_duties WHERE id = ?")->execute([$id]);
            $_SESSION['admin_success'] = 'Duty record deleted.';
        }
        redirect_back('duties');

    } elseif ($action === 'update_rule') {
        $id            = (int) ($_POST['id'] ?? 0);
        $section_title = trim($_POST['section_title'] ?? '');
        $rules_text    = trim($_POST['rules_text'] ?? '');

        if ($id <= 0 || $section_title === '' || $rules_text === '') {
            $_SESSION['admin_error'] = 'Rule section title and policies cannot be empty.';
            redirect_back('rules');
        }

        $stmt = $pdo->prepare("UPDATE staff_rules SET section_title = ?, rules_text = ? WHERE id = ?");
        $stmt->execute([$section_title, $rules_text, $id]);
        $_SESSION['admin_success'] = 'Updated Staff Rules Section: ' . $section_title . '.';
        redirect_back('rules');

    } elseif ($action === 'save_inspections') {
        $inspection_date = trim($_POST['inspection_date'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inspection_date)) {
            $inspection_date = date('Y-m-d');
        }

        ensure_daily_inspection_rows($pdo, $inspection_date);

        $statuses        = $_POST['status'] ?? [];
        $notes           = $_POST['notes'] ?? [];
        $allowedStatuses = ['Completed', 'Pending', 'Needs Attention'];
        $updatedBy       = $_SESSION['admin_username'] ?? 'admin';

        $upd = $pdo->prepare(
            "UPDATE daily_inspections
             SET status = ?, notes = ?, updated_by = ?
             WHERE inspection_date = ? AND item_key = ?"
        );

        foreach (get_daily_inspection_template() as $item) {
            $k = $item['key'];
            $st = $statuses[$k] ?? 'Pending';
            if (!in_array($st, $allowedStatuses, true)) {
                $st = 'Pending';
            }
            $noteVal = trim($notes[$k] ?? '');
            $upd->execute([$st, ($noteVal !== '' ? $noteVal : null), $updatedBy, $inspection_date, $k]);
        }

        $_SESSION['admin_success'] = 'Daily facility inspection saved for ' . date('M d, Y', strtotime($inspection_date)) . '.';
        redirect_back('inspections', $inspection_date);

    } elseif ($action === 'change_admin_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $admin_username   = $_SESSION['admin_username'] ?? 'admin';

        if ($current_password === '' || $new_password === '' || $confirm_password === '') {
            $_SESSION['admin_error'] = 'All password fields are required.';
            redirect_back('settings');
        }
        if (strlen($new_password) < 8) {
            $_SESSION['admin_error'] = 'New admin password must be at least 8 characters.';
            redirect_back('settings');
        }
        if ($new_password !== $confirm_password) {
            $_SESSION['admin_error'] = 'New admin passwords do not match.';
            redirect_back('settings');
        }

        $stmt = $pdo->prepare("SELECT id, password_hash FROM admins WHERE username = ? LIMIT 1");
        $stmt->execute([$admin_username]);
        $adminRow = $stmt->fetch();

        if (!$adminRow || !password_verify($current_password, $adminRow['password_hash'])) {
            $_SESSION['admin_error'] = 'Current admin password is incorrect.';
            redirect_back('settings');
        }

        $newHash = password_hash($new_password, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")->execute([$newHash, $adminRow['id']]);
        session_regenerate_id(true);
        $_SESSION['admin_success'] = 'Admin password updated successfully!';
        redirect_back('settings');

    } elseif ($action === 'mark_notifications_read') {
        $pdo->exec("UPDATE admin_notifications SET is_read = 1 WHERE is_read = 0");
        $_SESSION['admin_success'] = 'All booking notifications marked as read.';
        redirect_back($redirect_view ?: 'bookings');

    } else {
        $_SESSION['admin_error'] = 'Unknown management action.';
        redirect_back($redirect_view);
    }
} catch (PDOException $e) {
    $_SESSION['admin_error'] = 'Database operation failed. Please try again.';
    redirect_back($redirect_view);
}
