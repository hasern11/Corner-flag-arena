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
$slot_prices_map = get_all_slot_prices();
$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

$u_stmt = $pdo->prepare("SELECT name, profile_photo FROM users WHERE id = ? LIMIT 1");
$u_stmt->execute([$user_id]);
$user_row = $u_stmt->fetch();
$user_photo = ($user_row && !empty($user_row['profile_photo']) && file_exists($user_row['profile_photo'])) ? $user_row['profile_photo'] : null;

// Fetch user's booking stats
$stmt = $pdo->prepare("SELECT COUNT(*) as total, 
                              SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                              SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved 
                       FROM bookings WHERE user_id = ?");
$stmt->execute([$user_id]);
$stats = $stmt->fetch();

$total_bookings = $stats['total'] ?? 0;
$pending_bookings = $stats['pending'] ?? 0;
$approved_bookings = $stats['approved'] ?? 0;

// Fetch latest approved/rejected bookings to show as notifications
$notif_stmt = $pdo->prepare("SELECT * FROM bookings WHERE user_id = ? AND status IN ('approved', 'rejected') ORDER BY created_at DESC LIMIT 3");
$notif_stmt->execute([$user_id]);
$recent_status_updates = $notif_stmt->fetchAll();

// Fetch user's bookings history
$stmt = $pdo->prepare("SELECT * FROM bookings WHERE user_id = ? ORDER BY booking_date DESC, time_slot DESC");
$stmt->execute([$user_id]);
$bookings = $stmt->fetchAll();

$error = '';
$success = '';

if (isset($_SESSION['booking_error'])) {
    $error = $_SESSION['booking_error'];
    unset($_SESSION['booking_error']);
}
if (isset($_SESSION['booking_success'])) {
    $success = $_SESSION['booking_success'];
    unset($_SESSION['booking_success']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Corner Flag Arena</title>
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
                <li><a href="dashboard.php" class="active">Dashboard</a></li>
                <li><a href="profile.php">Profile</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </div>
    </header>

    <div class="container">
        <!-- Welcome Banner -->
        <div class="dash-welcome-pro">
            <div style="display: flex; align-items: center; gap: 1.1rem;">
                <a href="profile.php" class="user-avatar-ring md" title="Update Profile Photo">
                    <?php if ($user_photo): ?>
                        <img src="<?php echo htmlspecialchars($user_photo); ?>" alt="<?php echo htmlspecialchars($user_name); ?>">
                    <?php else: ?>
                        <span class="user-avatar-initial"><?php echo htmlspecialchars(strtoupper(substr($user_name, 0, 1))); ?></span>
                    <?php endif; ?>
                </a>
                <div>
                    <span class="dash-eyebrow">âš½ Player Reservation Portal</span>
                    <h2>Welcome back, <?php echo htmlspecialchars($user_name); ?>!</h2>
                    <p>Check real-time pitch availability (2:00 PM â€“ 11:00 PM), reserve your slot, and track approval status below.</p>
                </div>
            </div>
            <div class="dash-welcome-badge">
                <strong>2PM â€“ 11PM</strong>
                <span>Daily Pitch Hours</span>
            </div>
        </div>

        <!-- Notification Banner System -->
        <?php if (!empty($recent_status_updates)): ?>
            <?php foreach ($recent_status_updates as $update): 
                $date_formatted = date('M d, Y', strtotime($update['booking_date']));
                $status_class = $update['status'] === 'approved' ? 'success' : 'danger';
                $status_icon = $update['status'] === 'approved' ? 'âœ…' : 'âŒ';
                $status_text = $update['status'] === 'approved' ? 'approved' : 'rejected';
            ?>
                <div class="notification-banner">
                    <span class="notification-icon"><?php echo $status_icon; ?></span>
                    <div class="notification-content">
                        <div class="notification-title" style="color: <?php echo $update['status'] === 'approved' ? 'var(--primary-dark)' : 'var(--accent-red)'; ?>">
                            Booking Update
                        </div>
                        <div class="notification-desc">
                            Your booking for <strong><?php echo htmlspecialchars($date_formatted); ?></strong> at <strong><?php echo htmlspecialchars($update['time_slot']); ?></strong> has been <strong><?php echo $status_text; ?></strong> by the administrator.
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="alert alert-success">
                <span>âœ…</span> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <span>âš ï¸</span> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- KPI Cards -->
        <div class="dash-kpi-pro-grid">
            <div class="dash-kpi-pro total">
                <div>
                    <span class="dash-kpi-label">Total Bookings</span>
                    <div class="dash-kpi-num"><?php echo $total_bookings; ?></div>
                    <small class="dash-kpi-sub">All-time reservations</small>
                </div>
                <div class="dash-kpi-icon-box">ðŸ“‹</div>
            </div>
            <div class="dash-kpi-pro pending">
                <div>
                    <span class="dash-kpi-label">Pending Approval</span>
                    <div class="dash-kpi-num"><?php echo $pending_bookings; ?></div>
                    <small class="dash-kpi-sub">Awaiting admin review</small>
                </div>
                <div class="dash-kpi-icon-box">â³</div>
            </div>
            <div class="dash-kpi-pro approved">
                <div>
                    <span class="dash-kpi-label">Approved Bookings</span>
                    <div class="dash-kpi-num"><?php echo $approved_bookings; ?></div>
                    <small class="dash-kpi-sub">Confirmed match slots</small>
                </div>
                <div class="dash-kpi-icon-box">âœ…</div>
            </div>
        </div>

        <!-- Dashboard Layout -->
        <div class="dashboard-layout">
            <!-- Left Column: Booking Form -->
            <div class="mgmt-section dash-panel-pro" style="margin-bottom: 0;">
                <div class="mgmt-section-head" style="margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                    <div>
                        <span class="mgmt-section-eyebrow">Reserve Pitch</span>
                        <h3 class="mgmt-section-title" style="font-size: 1.28rem;">Book a Field</h3>
                    </div>
                </div>
                <form action="payment_instructions.php" method="GET" id="bookingForm">
                    <div class="book-step-block">
                        <div class="book-step-head">
                            <span class="book-step-num">1</span>
                            <label for="booking_date" style="margin: 0;">Select Match Date</label>
                        </div>
                        <input type="date" id="booking_date" name="date" class="form-control book-date-input" min="<?php echo date('Y-m-d'); ?>" required>
                    </div>

                    <div class="book-step-block">
                        <div class="book-step-head" style="justify-content: space-between; width: 100%;">
                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                <span class="book-step-num">2</span>
                                <label style="margin: 0;">Select Time Slot</label>
                            </div>
                            <div class="book-mini-legend">
                                <span><i class="dot-avail"></i> Open</span>
                                <span><i class="dot-booked"></i> Booked</span>
                            </div>
                        </div>
                        
                        <!-- Fully Booked Banner -->
                        <div class="fully-booked-banner" id="fullyBookedBanner" style="display: none;">
                            ðŸš« Fully Booked for this Date
                        </div>

                        <div class="slots-container book-slots-pro" id="slotsGrid">
                            <?php
                            $dashSlots = [
                                '2PM-3PM'   => '2:00 PM - 3:00 PM',
                                '3PM-4PM'   => '3:00 PM - 4:00 PM',
                                '4PM-5PM'   => '4:00 PM - 5:00 PM',
                                '5PM-6PM'   => '5:00 PM - 6:00 PM',
                                '6PM-7PM'   => '6:00 PM - 7:00 PM',
                                '7PM-8PM'   => '7:00 PM - 8:00 PM',
                                '8PM-9PM'   => '8:00 PM - 9:00 PM',
                                '9PM-10PM'  => '9:00 PM - 10:00 PM',
                                '10PM-11PM' => '10:00 PM - 11:00 PM',
                            ];
                            foreach ($dashSlots as $slotKey => $slotText):
                                $slotAmt = (int) ($slot_prices_map[$slotKey] ?? 15000);
                            ?>
                            <label class="slot-option slot-option-pro" data-slot="<?php echo htmlspecialchars($slotKey); ?>">
                                <input type="radio" name="slot" value="<?php echo htmlspecialchars($slotKey); ?>" class="slot-radio" required>
                                <span class="slot-time-text"><?php echo htmlspecialchars($slotText); ?></span>
                                <span class="slot-price-chip">&#8358;<?php echo number_format($slotAmt); ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <p id="slots-info-text" class="book-info-note">Please select a date above to check live slot availability.</p>
                    </div>

                    <!-- Live price display -->
                    <div id="priceBadge" class="book-summary-pro" style="display:none;">
                        <div>
                            <span class="book-summary-label">Selected Slot Rate (1 Hour)</span>
                            <div id="priceDisplay" class="book-summary-amount"></div>
                        </div>
                        <span class="book-summary-pill">Opay Transfer</span>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block book-submit-pro" id="submitBtn" disabled>
                        Proceed to Payment &rarr;
                    </button>
                </form>
            </div>

            <!-- Right Column: Booking History -->
            <div class="mgmt-section dash-panel-pro" style="margin-bottom: 0;">
                <div class="mgmt-section-head" style="margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                    <div>
                        <span class="mgmt-section-eyebrow">Your Reservations</span>
                        <h3 class="mgmt-section-title" style="font-size: 1.28rem;">Booking History</h3>
                    </div>
                    <?php if (!empty($bookings)): ?>
                        <div class="history-filter-pills" id="historyFilterPills">
                            <button type="button" class="history-pill active" data-filter="all">All (<?php echo count($bookings); ?>)</button>
                            <button type="button" class="history-pill" data-filter="pending">Pending</button>
                            <button type="button" class="history-pill" data-filter="approved">Approved</button>
                            <button type="button" class="history-pill" data-filter="rejected">Rejected</button>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (empty($bookings)): ?>
                    <div style="text-align: center; padding: 4rem 1rem; color: var(--text-muted);">
                        <div style="font-size: 3.5rem; margin-bottom: 1rem; opacity: 0.4;">ðŸŸï¸</div>
                        <p>No reservations found. Book a field to get started!</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table id="bookingHistoryTable">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Time Slot</th>
                                    <th>Proof</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <tr data-status="<?php echo htmlspecialchars($booking['status']); ?>">
                                        <td style="font-weight: 700; color: var(--ref-charcoal);"><?php echo date('M d, Y', strtotime($booking['booking_date'])); ?></td>
                                        <td style="font-weight: 600; color: var(--ref-forest);"><?php echo htmlspecialchars($booking['time_slot']); ?></td>
                                        <td>
                                            <button type="button" class="btn btn-secondary zoomable-img" data-src="<?php echo htmlspecialchars($booking['payment_proof']); ?>" style="padding: 0.35rem 0.75rem; font-size: 0.8rem; white-space: nowrap;">ðŸ–¼ï¸ View Receipt</button>
                                        </td>
                                        <td>
                                            <span class="badge badge-<?php echo htmlspecialchars($booking['status']); ?>">
                                                <?php echo htmlspecialchars(ucfirst($booking['status'])); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal for displaying zoomed image -->
    <div id="imageModal" class="modal">
        <span class="modal-close" id="modalClose">&times;</span>
        <img class="modal-content" id="modalImg">
    </div>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Corner Flag Arena. All rights reserved.</p>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Slot prices from PHP
            const slotPrices = <?php echo json_encode($slot_prices_map); ?>;

            const dateInput = document.getElementById('booking_date');
            const slotOptions = document.querySelectorAll('.slot-option');
            const slotsInfoText = document.getElementById('slots-info-text');
            const submitBtn = document.getElementById('submitBtn');
            const fullyBookedBanner = document.getElementById('fullyBookedBanner');

            // Handle date selection
            dateInput.addEventListener('change', function() {
                const selectedDate = this.value;
                if (!selectedDate) {
                    resetSlots();
                    return;
                }

                slotsInfoText.textContent = "Checking slot availability...";
                submitBtn.disabled = true;
                fullyBookedBanner.style.display = 'none';

                // Make AJAX call to fetch booked slots
                fetch('check_slots.php?date=' + selectedDate)
                    .then(response => response.json())
                    .then(bookedSlots => {
                        resetSlots();
                        
                        let availableCount = 0;
                        slotOptions.forEach(option => {
                            const radio = option.querySelector('.slot-radio');
                            const slotName = option.dataset.slot;

                            if (bookedSlots.includes(slotName)) {
                                option.classList.add('booked');
                                option.classList.remove('available');
                                radio.disabled = true;
                            } else {
                                option.classList.add('available');
                                option.classList.remove('booked');
                                radio.disabled = false;
                                availableCount++;
                            }
                        });

                        if (availableCount > 0) {
                            slotsInfoText.textContent = `${availableCount} time slot(s) available. Choose a green slot!`;
                            fullyBookedBanner.style.display = 'none';
                        } else {
                            slotsInfoText.textContent = "All slots are fully booked for this date.";
                            fullyBookedBanner.style.display = 'block';
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        slotsInfoText.textContent = "Failed to load slot availability. Please try again.";
                    });
            });

            function resetSlots() {
                slotOptions.forEach(option => {
                    option.classList.remove('selected', 'booked', 'available');
                    const radio = option.querySelector('.slot-radio');
                    radio.checked = false;
                    radio.disabled = true;
                });
                submitBtn.disabled = true;
            }

            // Handle slot selection (visual state)
            slotOptions.forEach(option => {
                option.addEventListener('click', function() {
                    const radio = this.querySelector('.slot-radio');
                    if (radio.disabled) return;

                    // Unselect others
                    slotOptions.forEach(o => o.classList.remove('selected'));
                    
                    // Select this
                    this.classList.add('selected');
                    radio.checked = true;

                    // Show price for this slot
                    const price = slotPrices[this.dataset.slot];
                    const priceBadge = document.getElementById('priceBadge');
                    const priceDisplay = document.getElementById('priceDisplay');
                    if (price) {
                        priceDisplay.textContent = '\u20a6' + price.toLocaleString();
                        priceBadge.style.display = 'block';
                    }

                    // Enable submit button
                    submitBtn.disabled = false;
                });
            });

            // Booking history status filter pills
            const filterPills = document.querySelectorAll('.history-pill');
            const historyRows = document.querySelectorAll('#bookingHistoryTable tbody tr');
            filterPills.forEach(pill => {
                pill.addEventListener('click', function() {
                    filterPills.forEach(p => p.classList.remove('active'));
                    this.classList.add('active');
                    const status = this.dataset.filter;
                    historyRows.forEach(row => {
                        row.style.display = (status === 'all' || row.dataset.status === status) ? '' : 'none';
                    });
                });
            });

            // Modal viewer for screenshots
            const modal = document.getElementById('imageModal');
            const modalImg = document.getElementById('modalImg');
            const modalClose = document.getElementById('modalClose');
            const zoomableImgs = document.querySelectorAll('.zoomable-img');

            zoomableImgs.forEach(el => {
                el.addEventListener('click', function() {
                    modal.style.display = "block";
                    modalImg.src = this.dataset.src || this.src;
                });
            });

            modalClose.addEventListener('click', function() {
                modal.style.display = "none";
            });

            modal.addEventListener('click', function(e) {
                if (e.target === modal) {
                    modal.style.display = "none";
                }
            });
        });
    </script>
    <script src="assets/nav.js?v=<?php echo filemtime(__DIR__ . '/assets/nav.js'); ?>"></script>
</body>
</html>
