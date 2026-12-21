<?php
require_once 'config/security.php';
session_start();
send_security_headers();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'config/db.php';
require_once 'config/settings.php';

$date = trim($_GET['date'] ?? '');
$slot = trim($_GET['slot'] ?? '');

$valid_slots = ['2PM-3PM', '3PM-4PM', '4PM-5PM', '5PM-6PM', '6PM-7PM', '7PM-8PM', '8PM-9PM', '9PM-10PM', '10PM-11PM'];

// Strict server-side date & slot validation
if ($date === '' || $slot === '' || !in_array($slot, $valid_slots, true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $_SESSION['booking_error'] = 'Please select a valid date and time slot.';
    header("Location: dashboard.php");
    exit();
}

[$y, $m, $d] = array_map('intval', explode('-', $date));
if (!checkdate($m, $d, $y) || $date < date('Y-m-d')) {
    $_SESSION['booking_error'] = 'Invalid date selected. You cannot book a slot in the past.';
    header("Location: dashboard.php");
    exit();
}

// Re-check availability server-side before showing payment details
$availStmt = $pdo->prepare("SELECT id FROM bookings WHERE booking_date = ? AND time_slot = ? AND status IN ('pending', 'approved') LIMIT 1");
$availStmt->execute([$date, $slot]);
if ($availStmt->fetch()) {
    $_SESSION['booking_error'] = 'This time slot is already booked for the selected date.';
    header("Location: dashboard.php");
    exit();
}

// Always compute price server-side (never trust client-supplied price)
$booking_price = get_slot_price($slot);
$formatted_price = '&#8358;' . number_format($booking_price);

// Official Moniepoint Payment Details (defined server-side)
$bank_name      = 'Moniepoint';
$account_name   = 'Corner Flag Arena';
$account_number = '4006526480';

$formatted_date = date('F d, Y', strtotime($date));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Instructions - Corner Flag Arena</title>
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
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="profile.php">Profile</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </div>
    </header>

    <div class="container" style="max-width: 680px;">
        <div class="mgmt-section">
            <div class="mgmt-section-head" style="margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                <div>
                    <span class="mgmt-section-eyebrow">Verified Bank Transfer</span>
                    <h2 class="mgmt-section-title" style="font-size: 1.45rem;">Payment Instructions</h2>
                </div>
                <span class="payment-secure-badge">🔒 Secure Checkout</span>
            </div>

            <div class="instruction-box">
                <p style="font-size: 1.02rem; margin-bottom: 1rem;">
                    To secure your slot for <strong><?php echo htmlspecialchars($formatted_date); ?></strong> at <strong><?php echo htmlspecialchars($slot); ?></strong>, please transfer <strong style="color: var(--primary-dark);"><?php echo $formatted_price; ?></strong> to the official Moniepoint account below:
                </p>

                <div class="bank-details-card">
                    <div style="margin-bottom: 0.85rem;">
                        <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.6px;">Bank Name</span>
                        <div style="font-size: 1.2rem; font-weight: 800; color: #0b3b22;"><?php echo htmlspecialchars($bank_name); ?></div>
                    </div>
                    <div style="margin-bottom: 0.85rem;">
                        <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.6px;">Account Name</span>
                        <div style="font-size: 1.15rem; font-weight: 700; color: var(--text-dark);"><?php echo htmlspecialchars($account_name); ?></div>
                    </div>
                    <div style="margin-bottom: 0.85rem;">
                        <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.6px;">Account Number</span>
                        <div class="copy-container">
                            <span class="account-num" id="accountNum"><?php echo htmlspecialchars($account_number); ?></span>
                            <button type="button" class="btn-copy" id="btnCopy">Copy</button>
                        </div>
                    </div>
                    <div style="border-top: 2px dashed var(--primary); padding-top: 0.85rem; margin-top: 0.35rem;">
                        <span style="color: var(--text-muted); font-size: 0.78rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.6px;">Amount to Transfer</span>
                        <div style="font-size: 1.7rem; font-weight: 800; color: #0b3b22; letter-spacing: -0.5px; margin-top: 2px;"><?php echo $formatted_price; ?></div>
                        <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;">Per slot (1 hour) &bull; Verified by Admin</div>
                    </div>
                </div>

                <div class="payment-safety-note">
                    <strong>🛡️ Security Notice:</strong> Only transfer to <strong>Moniepoint &bull; 4006526480 (Corner Flag Arena)</strong>. Do not pay into any other account or share your payment receipt outside this page.
                </div>
            </div>

            <!-- Upload payment proof form -->
            <form action="book.php" method="POST" enctype="multipart/form-data" id="paymentForm">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="booking_date" value="<?php echo htmlspecialchars($date); ?>">
                <input type="hidden" name="time_slot" value="<?php echo htmlspecialchars($slot); ?>">

                <div class="form-group">
                    <label style="font-size: 1.02rem; margin-bottom: 0.75rem;">Upload Payment Receipt Screenshot</label>
                    <div class="file-upload-zone" id="fileUploadZone">
                        <div class="file-upload-icon">📷</div>
                        <div class="file-upload-text">Click or Drag &amp; Drop receipt screenshot here</div>
                        <div style="font-size: 0.76rem; color: var(--text-muted); margin-top: 4px;">JPG, JPEG, PNG, or GIF (Max 5MB)</div>
                        <input type="file" id="payment_proof" name="payment_proof" accept=".jpg,.jpeg,.png,.gif,image/jpeg,image/png,image/gif" required>
                    </div>
                    <div id="uploadError" style="display:none; color:#991b1b; background:#fee2e2; border:1px solid #fecaca; padding:0.55rem 0.85rem; border-radius:8px; font-size:0.84rem; margin-top:0.6rem;"></div>
                    <img id="uploadPreview" class="file-upload-preview" alt="Payment Proof Preview">
                </div>

                <div style="display: flex; gap: 1rem; margin-top: 1.75rem;">
                    <a href="dashboard.php" class="btn btn-secondary" style="flex: 1;">Cancel</a>
                    <button type="submit" class="btn btn-primary" style="flex: 2;" id="submitBtn" disabled>Submit Booking Proof</button>
                </div>
            </form>
        </div>
    </div>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Corner Flag Arena. All rights reserved.</p>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const btnCopy = document.getElementById('btnCopy');
            const accountNumText = document.getElementById('accountNum').textContent.trim();

            function markCopied() {
                btnCopy.textContent = 'Copied!';
                btnCopy.style.backgroundColor = '#0b3b22';
                btnCopy.style.color = '#ffffff';
                setTimeout(() => {
                    btnCopy.textContent = 'Copy';
                    btnCopy.style.backgroundColor = 'var(--primary)';
                    btnCopy.style.color = '#0b130f';
                }, 2000);
            }

            btnCopy.addEventListener('click', function() {
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(accountNumText).then(markCopied).catch(() => fallbackCopy());
                } else {
                    fallbackCopy();
                }
            });

            function fallbackCopy() {
                const ta = document.createElement('textarea');
                ta.value = accountNumText;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try {
                    document.execCommand('copy');
                    markCopied();
                } catch (e) {}
                document.body.removeChild(ta);
            }

            const fileInput = document.getElementById('payment_proof');
            const uploadPreview = document.getElementById('uploadPreview');
            const uploadError = document.getElementById('uploadError');
            const submitBtn = document.getElementById('submitBtn');
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];

            fileInput.addEventListener('change', function() {
                const file = this.files[0];
                uploadError.style.display = 'none';

                if (!file) {
                    uploadPreview.style.display = 'none';
                    submitBtn.disabled = true;
                    return;
                }

                if (!allowedTypes.includes(file.type)) {
                    uploadError.textContent = 'Only JPG, JPEG, PNG, or GIF images are allowed.';
                    uploadError.style.display = 'block';
                    fileInput.value = '';
                    uploadPreview.style.display = 'none';
                    submitBtn.disabled = true;
                    return;
                }

                if (file.size > 5 * 1024 * 1024) {
                    uploadError.textContent = 'File is too large. Maximum allowed size is 5MB.';
                    uploadError.style.display = 'block';
                    fileInput.value = '';
                    uploadPreview.style.display = 'none';
                    submitBtn.disabled = true;
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(e) {
                    uploadPreview.src = e.target.result;
                    uploadPreview.style.display = 'block';
                };
                reader.readAsDataURL(file);
                submitBtn.disabled = false;
            });

            document.getElementById('paymentForm').addEventListener('submit', function() {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Submitting Securely...';
            });
        });
    </script>
    <script src="assets/nav.js?v=<?php echo filemtime(__DIR__ . '/assets/nav.js'); ?>"></script>
</body>
</html>
