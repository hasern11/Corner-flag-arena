<?php
require_once 'config/security.php';
session_start();
send_security_headers();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    // Rate limit booking submissions to prevent upload/spam abuse (10 attempts per 10 minutes per IP)
    if (is_rate_limited('booking_submit', 10, 600)) {
        $mins = get_lockout_minutes_remaining('booking_submit');
        $_SESSION['booking_error'] = "Too many booking submissions. Please wait {$mins} minute(s) before trying again.";
        header("Location: dashboard.php");
        exit();
    }

    $user_id      = (int) $_SESSION['user_id'];
    $user_name    = $_SESSION['user_name'] ?? 'Player';
    $booking_date = trim($_POST['booking_date'] ?? '');
    $time_slot    = trim($_POST['time_slot'] ?? '');

    // Validate fields
    if ($booking_date === '' || $time_slot === '') {
        $_SESSION['booking_error'] = 'All fields are required.';
        header("Location: dashboard.php");
        exit();
    }

    // Verify valid time slot
    $valid_slots = ['2PM-3PM', '3PM-4PM', '4PM-5PM', '5PM-6PM', '6PM-7PM', '7PM-8PM', '8PM-9PM', '9PM-10PM', '10PM-11PM'];
    if (!in_array($time_slot, $valid_slots, true)) {
        $_SESSION['booking_error'] = 'Invalid time slot selected.';
        header("Location: dashboard.php");
        exit();
    }

    // Strict date format & calendar validation
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $booking_date)) {
        $_SESSION['booking_error'] = 'Invalid booking date format.';
        header("Location: dashboard.php");
        exit();
    }
    [$y, $m, $d] = array_map('intval', explode('-', $booking_date));
    if (!checkdate($m, $d, $y) || $booking_date < date('Y-m-d')) {
        $_SESSION['booking_error'] = 'You cannot book a slot in the past.';
        header("Location: dashboard.php");
        exit();
    }

    // Check if slot is already booked
    $stmt = $pdo->prepare("SELECT id FROM bookings WHERE booking_date = ? AND time_slot = ? AND status IN ('pending', 'approved')");
    $stmt->execute([$booking_date, $time_slot]);
    if ($stmt->fetch()) {
        $_SESSION['booking_error'] = 'This time slot is already booked for the selected date.';
        header("Location: dashboard.php");
        exit();
    }

    // Validate and process payment proof upload
    if (!isset($_FILES['payment_proof']) || $_FILES['payment_proof']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['booking_error'] = 'Please upload a valid payment proof.';
        header("Location: dashboard.php");
        exit();
    }

    $file        = $_FILES['payment_proof'];
    $fileName    = $file['name'];
    $fileTmpName = $file['tmp_name'];
    $fileSize    = (int) $file['size'];

    if (!is_uploaded_file($fileTmpName)) {
        $_SESSION['booking_error'] = 'Invalid upload source detected.';
        header("Location: dashboard.php");
        exit();
    }

    // Limit file size to 5MB
    if ($fileSize <= 0 || $fileSize > 5 * 1024 * 1024) {
        $_SESSION['booking_error'] = 'The uploaded file is too large. Max size is 5MB.';
        header("Location: dashboard.php");
        exit();
    }

    // Check file extension against strict allowlist
    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'gif'];
    if (!in_array($fileExt, $allowedExts, true)) {
        $_SESSION['booking_error'] = 'Only image files (JPG, JPEG, PNG, GIF) are allowed for payment proof.';
        header("Location: dashboard.php");
        exit();
    }

    // Inspect actual file content MIME type via finfo
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $fileMime = $finfo ? finfo_file($finfo, $fileTmpName) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif'];
    if (!in_array($fileMime, $allowedMimes, true)) {
        $_SESSION['booking_error'] = 'Only valid image files (JPG, JPEG, PNG, GIF) are allowed for payment proof.';
        header("Location: dashboard.php");
        exit();
    }

    // Verify image header & dimensions (prevents polyglot scripts)
    $imageInfo = @getimagesize($fileTmpName);
    $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
    if ($imageInfo === false || !in_array($imageInfo[2], $allowedTypes, true)) {
        $_SESSION['booking_error'] = 'Invalid image file provided.';
        header("Location: dashboard.php");
        exit();
    }

    // Create uploads folder with safe permissions if missing
    $upload_dir = 'uploads/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Save image with cryptographically random filename and normalized extension
    $safeExt = ($imageInfo[2] === IMAGETYPE_PNG) ? 'png' : (($imageInfo[2] === IMAGETYPE_GIF) ? 'gif' : 'jpg');
    $newFileName = 'proof_' . bin2hex(random_bytes(12)) . '.' . $safeExt;
    $destPath = $upload_dir . $newFileName;

    if (move_uploaded_file($fileTmpName, $destPath)) {
        @chmod($destPath, 0644);
        $stmt = $pdo->prepare("INSERT INTO bookings (user_id, booking_date, time_slot, payment_proof, status) VALUES (?, ?, ?, ?, 'pending')");
        try {
            $stmt->execute([$user_id, $booking_date, $time_slot, $destPath]);
            $booking_id = (int) $pdo->lastInsertId();

            // Record rate-limit hit count softly (only triggers after 10 uploads in 10 min)
            record_failed_attempt('booking_submit', 10, 600);

            // Create admin notification for the new booking
            try {
                $formattedDate = date('M d, Y', strtotime($booking_date));
                $notifTitle = 'New Booking Request';
                $notifMsg   = $user_name . ' booked ' . $time_slot . ' on ' . $formattedDate . ' (awaiting Moniepoint payment verification).';
                $notifStmt  = $pdo->prepare("INSERT INTO admin_notifications (booking_id, title, message, is_read) VALUES (?, ?, ?, 0)");
                $notifStmt->execute([$booking_id, $notifTitle, $notifMsg]);
            } catch (PDOException $ne) {
                // Do not block booking confirmation if notification write fails
            }

            header("Location: booking_success.php?date=" . urlencode($booking_date) . "&slot=" . urlencode($time_slot));
            exit();
        } catch (PDOException $e) {
            if (file_exists($destPath)) {
                @unlink($destPath);
            }
            if ($e->getCode() == 23000) {
                $_SESSION['booking_error'] = 'This slot has just been booked by another user.';
            } else {
                $_SESSION['booking_error'] = 'An error occurred during booking. Please try again.';
            }
            header("Location: dashboard.php");
            exit();
        }
    } else {
        $_SESSION['booking_error'] = 'Failed to save uploaded file. Please try again.';
        header("Location: dashboard.php");
        exit();
    }
} else {
    header("Location: dashboard.php");
    exit();
}
?>
