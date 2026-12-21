<?php
require_once 'config/security.php';
session_start();
send_security_headers();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit();
}

require_once 'config/db.php';
require_once 'config/settings.php';
require_once 'config/management_helper.php';

// Fetch overall KPI stats
$stats_stmt = $pdo->query("SELECT COUNT(*) as total,
                                 SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                                 SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved
                          FROM bookings");
$stats = $stats_stmt->fetch();

$total_bookings    = (int) ($stats['total'] ?? 0);
$pending_bookings  = (int) ($stats['pending'] ?? 0);
$approved_bookings = (int) ($stats['approved'] ?? 0);

$slot_prices_lookup = get_all_slot_prices();
$fallback_price     = (int) get_setting('booking_price', '15000');

// Accurate slot-based total revenue & current month stats
$current_month_key   = date('Y-m');
$current_month_label = date('F Y');
$total_revenue       = 0;
$month_bookings      = 0;
$month_approved      = 0;
$month_pending       = 0;
$month_revenue       = 0;

$rev_stmt = $pdo->query("SELECT booking_date, time_slot, status FROM bookings");
while ($bRow = $rev_stmt->fetch()) {
    $slotAmt = (int) ($slot_prices_lookup[$bRow['time_slot']] ?? $fallback_price);
    $isThisMonth = (substr($bRow['booking_date'], 0, 7) === $current_month_key);

    if ($bRow['status'] === 'approved') {
        $total_revenue += $slotAmt;
    }
    if ($isThisMonth) {
        $month_bookings++;
        if ($bRow['status'] === 'approved') {
            $month_approved++;
            $month_revenue += $slotAmt;
        } elseif ($bRow['status'] === 'pending') {
            $month_pending++;
        }
    }
}

// Fetch admin booking notifications
$unread_notifications = 0;
$recent_notifications = [];
try {
    $unread_notifications = (int) $pdo->query("SELECT COUNT(*) FROM admin_notifications WHERE is_read = 0")->fetchColumn();
    $recent_notifications = $pdo->query(
        "SELECT id, booking_id, title, message, is_read, created_at
         FROM admin_notifications
         ORDER BY created_at DESC, id DESC
         LIMIT 6"
    )->fetchAll();
} catch (PDOException $e) {
    $unread_notifications = 0;
    $recent_notifications = [];
}

$view = $_GET['view'] ?? 'bookings';

// Fetch bookings or users depending on view
if ($view === 'users') {
    $stmt = $pdo->query("SELECT * FROM users ORDER BY created_at DESC");
    $users = $stmt->fetchAll();
} elseif ($view === 'calendar') {
    // Fetch all pending and approved bookings for the calendar visualization
    $stmt = $pdo->query("SELECT b.*, u.name as user_name, u.phone as user_phone 
                         FROM bookings b 
                         JOIN users u ON b.user_id = u.id 
                         WHERE b.status IN ('pending', 'approved') 
                         ORDER BY b.booking_date ASC, b.time_slot ASC");
    $calendar_bookings = $stmt->fetchAll();
} elseif ($view === 'settings') {
    $slot_prices = get_all_slot_prices();
} elseif ($view === 'management') {
    $officials = $pdo->query("SELECT * FROM management_officials ORDER BY rank_order ASC")->fetchAll();
} elseif ($view === 'inspections') {
    $inspection_date = $_GET['inspection_date'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inspection_date)) {
        $inspection_date = date('Y-m-d');
    }
    $inspections = ensure_daily_inspection_rows($pdo, $inspection_date);
    $inspection_history = $pdo->query(
        "SELECT inspection_date,
                SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) as completed_count,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'Needs Attention' THEN 1 ELSE 0 END) as attention_count,
                MAX(updated_by) as last_updated_by
         FROM daily_inspections
         GROUP BY inspection_date
         ORDER BY inspection_date DESC
         LIMIT 14"
    )->fetchAll();
} elseif ($view === 'duties') {
    $staff_members = $pdo->query("SELECT * FROM staff_members ORDER BY status ASC, full_name ASC")->fetchAll();
    $staff_duties  = $pdo->query("SELECT * FROM staff_duties ORDER BY due_date DESC, id DESC")->fetchAll();
} elseif ($view === 'rules') {
    $staff_rules = $pdo->query("SELECT * FROM staff_rules ORDER BY sort_order ASC")->fetchAll();
} else {
    $stmt = $pdo->query("SELECT b.*, u.name as user_name, u.phone as user_phone 
                         FROM bookings b 
                         JOIN users u ON b.user_id = u.id 
                         ORDER BY b.booking_date DESC, b.time_slot DESC");
    $bookings = $stmt->fetchAll();
}

$error = '';
$success = '';

if (isset($_SESSION['admin_error'])) {
    $error = $_SESSION['admin_error'];
    unset($_SESSION['admin_error']);
}
if (isset($_SESSION['admin_success'])) {
    $success = $_SESSION['admin_success'];
    unset($_SESSION['admin_success']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Corner Flag Arena</title>
    <link rel="icon" href="assets/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css?v=<?php echo filemtime(__DIR__ . '/css/style.css'); ?>">
</head>
<body class="admin-pro">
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
                <li><span class="admin-mode-pill">👑 Admin Portal</span></li>
                <li><a href="management.php" target="_blank">Public Site</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </div>
    </header>

    <div class="admin-layout">
        <!-- Sidebar Navigation -->
        <aside class="admin-sidebar">
            <div class="admin-sidebar-label">Reservations</div>
            <ul class="admin-sidebar-nav">
                <li>
                    <a href="admin_dashboard.php?view=bookings" class="<?php echo $view === 'bookings' ? 'active' : ''; ?>">
                        <span>📋 Bookings List</span>
                        <?php if ($pending_bookings > 0): ?>
                            <span class="sidebar-count-badge"><?php echo (int) $pending_bookings; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="admin_dashboard.php?view=calendar" class="<?php echo $view === 'calendar' ? 'active' : ''; ?>">
                        <span>📅 Visual Calendar</span>
                    </a>
                </li>
                <li>
                    <a href="admin_dashboard.php?view=users" class="<?php echo $view === 'users' ? 'active' : ''; ?>">
                        <span>👥 Registered Users</span>
                    </a>
                </li>
            </ul>

            <div class="admin-sidebar-label" style="margin-top: 1.5rem;">Leadership &amp; Staff</div>
            <ul class="admin-sidebar-nav">
                <li>
                    <a href="admin_dashboard.php?view=management" class="<?php echo $view === 'management' ? 'active' : ''; ?>">
                        <span>👔 Management Profiles</span>
                    </a>
                </li>
                <li>
                    <a href="admin_dashboard.php?view=inspections" class="<?php echo $view === 'inspections' ? 'active' : ''; ?>">
                        <span>🧹 Daily Inspections</span>
                    </a>
                </li>
                <li>
                    <a href="admin_dashboard.php?view=duties" class="<?php echo $view === 'duties' ? 'active' : ''; ?>">
                        <span>📝 Staff &amp; Duties</span>
                    </a>
                </li>
                <li>
                    <a href="admin_dashboard.php?view=rules" class="<?php echo $view === 'rules' ? 'active' : ''; ?>">
                        <span>📜 Staff Rules</span>
                    </a>
                </li>
            </ul>

            <div class="admin-sidebar-label" style="margin-top: 1.5rem;">System</div>
            <ul class="admin-sidebar-nav">
                <li>
                    <a href="admin_dashboard.php?view=settings" class="<?php echo $view === 'settings' ? 'active' : ''; ?>">
                        <span>⚙️ Slot Pricing</span>
                    </a>
                </li>
                <li>
                    <a href="index.php">
                        <span>🏠 Main Website</span>
                    </a>
                </li>
            </ul>
        </aside>

        <!-- Main Content Panel -->
        <main class="admin-main">
            <!-- Executive Top Bar -->
            <?php
                $viewTitles = [
                    'bookings'    => ['title' => 'Executive Operations Dashboard', 'sub' => 'Reservations, Approvals & Live Pitch Activity'],
                    'calendar'    => ['title' => 'Matchday Visual Calendar',       'sub' => 'Monthly Pitch Schedule & Slot Allocation'],
                    'users'       => ['title' => 'Registered Players Directory',   'sub' => 'Customer Accounts & Contact Records'],
                    'management'  => ['title' => 'Management & Leadership Team',   'sub' => 'Official Profiles, Portraits & Responsibilities'],
                    'inspections' => ['title' => 'Daily Facility Inspections',     'sub' => 'Cleanliness, Pitch Readiness & Maintenance Log'],
                    'duties'      => ['title' => 'Staff Roster & Duty Tracker',    'sub' => 'Daily Assignments & Operational Performance'],
                    'rules'       => ['title' => 'Official Staff Regulations',     'sub' => 'Arena Policies, Discipline & Accountability'],
                    'settings'    => ['title' => 'Pitch Slot Pricing Settings',    'sub' => 'Configure Hourly Rates (2:00 PM – 11:00 PM)'],
                ];
                $currentMeta = $viewTitles[$view] ?? $viewTitles['bookings'];
            ?>
            <div class="admin-top-banner">
                <div class="admin-top-left">
                    <div class="admin-crest-icon">⚽</div>
                    <div>
                        <span class="dash-eyebrow" style="color: #f6d57a;">Corner Flag Arena &bull; Administration</span>
                        <h1><?php echo htmlspecialchars($currentMeta['title']); ?></h1>
                        <p class="admin-top-sub"><?php echo htmlspecialchars($currentMeta['sub']); ?></p>
                    </div>
                </div>
                <div class="admin-top-right">
                    <div class="admin-top-meta">
                        <span class="admin-meta-chip admin-notif-chip" id="adminNotifBadgeChip" title="Unread booking notifications">🔔 <span id="adminNotifCount"><?php echo $unread_notifications; ?></span> Alert<?php echo $unread_notifications === 1 ? '' : 's'; ?></span>
                        <span class="admin-meta-chip">👤 <?php echo htmlspecialchars($_SESSION['admin_username'] ?? 'admin'); ?></span>
                        <span class="admin-meta-chip">📅 <?php echo date('D, M j, Y'); ?></span>
                    </div>
                    <div class="admin-quick-links">
                        <a href="admin_dashboard.php?view=calendar" class="admin-quick-btn">📅 Calendar</a>
                        <a href="admin_dashboard.php?view=inspections" class="admin-quick-btn">🧹 Inspections</a>
                    </div>
                </div>
            </div>

            <!-- Live Admin Booking Notification Strip -->
            <div id="liveNotifBanner" class="admin-notif-panel" style="<?php echo $unread_notifications > 0 ? '' : 'display: none;'; ?>">
                <div class="admin-notif-head">
                    <div>
                        <strong>🔔 New Booking Notification<?php echo $unread_notifications > 1 ? 's' : ''; ?> (<span id="liveNotifBannerCount"><?php echo $unread_notifications; ?></span> unread)</strong>
                    </div>
                    <form action="admin_management_action.php" method="POST" style="display:inline;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="mark_notifications_read">
                        <input type="hidden" name="redirect_view" value="<?php echo htmlspecialchars($view); ?>">
                        <button type="submit" class="btn btn-secondary" style="padding: 0.32rem 0.78rem; font-size: 0.78rem;">✓ Mark All Read</button>
                    </form>
                </div>
                <div class="admin-notif-list" id="liveNotifList">
                    <?php foreach ($recent_notifications as $nf): ?>
                        <?php if ((int)$nf['is_read'] === 0): ?>
                            <div class="admin-notif-item">
                                <span><strong><?php echo htmlspecialchars($nf['title']); ?>:</strong> <?php echo htmlspecialchars($nf['message']); ?></span>
                                <small><?php echo date('M d, H:i', strtotime($nf['created_at'])); ?></small>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Admin Alert Messages -->
            <?php if (!empty($success)): ?>
                <div class="alert alert-success">
                    <span>✅</span> <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <span>⚠️</span> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <!-- KPI Summary Cards -->
            <div class="admin-kpi-pro-grid">
                <div class="dash-kpi-pro total">
                    <div>
                        <span class="dash-kpi-label">Total Reservations</span>
                        <div class="dash-kpi-num"><?php echo $total_bookings; ?></div>
                        <small class="dash-kpi-sub">All recorded bookings</small>
                    </div>
                    <div class="dash-kpi-icon-box">📋</div>
                </div>
                <div class="dash-kpi-pro pending">
                    <div>
                        <span class="dash-kpi-label">Awaiting Verification</span>
                        <div class="dash-kpi-num"><?php echo $pending_bookings; ?></div>
                        <small class="dash-kpi-sub">Pending admin approval</small>
                    </div>
                    <div class="dash-kpi-icon-box">⏳</div>
                </div>
                <div class="dash-kpi-pro approved">
                    <div>
                        <span class="dash-kpi-label">Approved Games</span>
                        <div class="dash-kpi-num"><?php echo $approved_bookings; ?></div>
                        <small class="dash-kpi-sub">Confirmed match slots</small>
                    </div>
                    <div class="dash-kpi-icon-box">✅</div>
                </div>
                <div class="dash-kpi-pro revenue">
                    <div>
                        <span class="dash-kpi-label">Total Revenue</span>
                        <div class="dash-kpi-num">₦<?php echo number_format($total_revenue); ?></div>
                        <small class="dash-kpi-sub">From approved games</small>
                    </div>
                    <div class="dash-kpi-icon-box">💰</div>
                </div>
            </div>

            <!-- Monthly Performance KPI Strip -->
            <div class="admin-monthly-kpi-grid">
                <div class="dash-kpi-pro month-bookings">
                    <div>
                        <span class="dash-kpi-label">Total Bookings (<?php echo htmlspecialchars($current_month_label); ?>)</span>
                        <div class="dash-kpi-num"><?php echo $month_bookings; ?></div>
                        <small class="dash-kpi-sub"><?php echo $month_approved; ?> approved &bull; <?php echo $month_pending; ?> pending this month</small>
                    </div>
                    <div class="dash-kpi-icon-box">📆</div>
                </div>
                <div class="dash-kpi-pro month-revenue">
                    <div>
                        <span class="dash-kpi-label">Total Money Earned (<?php echo htmlspecialchars($current_month_label); ?>)</span>
                        <div class="dash-kpi-num">₦<?php echo number_format($month_revenue); ?></div>
                        <small class="dash-kpi-sub">Approved Moniepoint slot payments this month</small>
                    </div>
                    <div class="dash-kpi-icon-box">🏦</div>
                </div>
            </div>

            <!-- Table Panel -->
            <div class="mgmt-section" style="margin-bottom: 0;">
                <?php if ($view === 'users'): ?>
                    <h3 class="panel-title">Registered Users</h3>
                    <?php if (empty($users)): ?>
                        <p style="color: var(--text-muted); text-align: center; padding: 2rem;">No registered users found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Phone Number</th>
                                        <th>Registration Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td>#<?php echo $user['id']; ?></td>
                                            <td style="font-weight: 600; color: var(--primary-dark);"><?php echo htmlspecialchars($user['name']); ?></td>
                                            <td><?php echo htmlspecialchars($user['phone']); ?></td>
                                            <td><?php echo date('M d, Y H:i', strtotime($user['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                <?php elseif ($view === 'settings'): ?>
                    <div class="mgmt-section-head" style="margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                        <div>
                            <span class="mgmt-section-eyebrow">Revenue &amp; Rate Management</span>
                            <h3 class="mgmt-section-title" style="font-size: 1.32rem;">Pitch Slot Pricing Settings</h3>
                            <p style="color: var(--ref-slate); font-size: 0.9rem; margin-top: 0.25rem;">
                                Set hourly rates for all 9 daily pitch slots (2:00 PM – 11:00 PM). Updates take effect immediately across the website.
                            </p>
                        </div>
                        <div class="settings-bulk-bar">
                            <span style="font-size: 0.78rem; font-weight: 700; color: var(--ref-forest);">Quick Fill All:</span>
                            <div class="settings-bulk-input-wrap">
                                <span>&#8358;</span>
                                <input type="number" id="bulkPriceInput" min="1" step="500" placeholder="15000">
                            </div>
                            <button type="button" id="applyBulkPriceBtn" class="btn btn-secondary" style="padding: 0.42rem 0.85rem; font-size: 0.8rem;">Apply to All</button>
                        </div>
                    </div>

                    <form action="admin_update_settings.php" method="POST" id="settingsForm">
                        <?php echo csrf_field(); ?>
                        <div class="settings-pricing-grid">
                            <?php
                            $slot_labels = [
                                '2PM-3PM'   => ['label' => '2:00 PM – 3:00 PM',  'session' => 'Early Afternoon',    'icon' => '☀️', 'prime' => false],
                                '3PM-4PM'   => ['label' => '3:00 PM – 4:00 PM',  'session' => 'Mid Afternoon',      'icon' => '☀️', 'prime' => false],
                                '4PM-5PM'   => ['label' => '4:00 PM – 5:00 PM',  'session' => 'Afternoon Kick-off', 'icon' => '☀️', 'prime' => false],
                                '5PM-6PM'   => ['label' => '5:00 PM – 6:00 PM',  'session' => 'Golden Hour',        'icon' => '🌅', 'prime' => false],
                                '6PM-7PM'   => ['label' => '6:00 PM – 7:00 PM',  'session' => 'Twilight Clash',     'icon' => '🌙', 'prime' => true],
                                '7PM-8PM'   => ['label' => '7:00 PM – 8:00 PM',  'session' => 'Prime Time Lights',  'icon' => '🌙', 'prime' => true],
                                '8PM-9PM'   => ['label' => '8:00 PM – 9:00 PM',  'session' => 'Evening Showdown',   'icon' => '🌙', 'prime' => true],
                                '9PM-10PM'  => ['label' => '9:00 PM – 10:00 PM', 'session' => 'Night Lights',       'icon' => '🌙', 'prime' => false],
                                '10PM-11PM' => ['label' => '10:00 PM – 11:00 PM','session' => 'Closing Clash',      'icon' => '🌙', 'prime' => false],
                            ];
                            foreach ($slot_labels as $slot => $meta):
                                $price = $slot_prices[$slot] ?? 15000;
                            ?>
                            <div class="settings-slot-card <?php echo $meta['prime'] ? 'is-prime' : ''; ?>">
                                <div class="settings-slot-top">
                                    <span class="settings-slot-period"><?php echo $meta['icon'] . ' ' . htmlspecialchars($meta['session']); ?></span>
                                    <?php if ($meta['prime']): ?>
                                        <span class="pricing-prime-tag">Prime Time</span>
                                    <?php endif; ?>
                                </div>
                                <div class="settings-slot-time"><?php echo htmlspecialchars($meta['label']); ?></div>
                                <div class="settings-price-input-group">
                                    <span class="settings-currency">&#8358;</span>
                                    <input
                                        type="number"
                                        class="slot-price-input"
                                        name="price_<?php echo $slot; ?>"
                                        value="<?php echo $price; ?>"
                                        min="1" step="1" required
                                    >
                                    <span class="settings-unit">/ hr</span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="settings-save-footer">
                            <span style="font-size: 0.84rem; color: var(--ref-slate);">
                                ✅ Changes apply immediately to the Home Page, User Dashboard, and Payment Instructions.
                            </span>
                            <button type="submit" id="saveBtn" class="btn btn-primary" style="padding: 0.72rem 1.75rem; font-size: 0.96rem;">💾 Save All Slot Prices</button>
                        </div>
                    </form>

                    <!-- Admin Account Security (Change Password) -->
                    <div class="mgmt-section-head" style="margin-top: 2.5rem; margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                        <div>
                            <span class="mgmt-section-eyebrow">Admin Security</span>
                            <h3 class="mgmt-section-title" style="font-size: 1.25rem;">Change Admin Password</h3>
                            <p style="color: var(--ref-slate); font-size: 0.88rem; margin-top: 0.25rem;">
                                Update the administrator login password for <strong><?php echo htmlspecialchars($_SESSION['admin_username'] ?? 'admin'); ?></strong>. Minimum 8 characters.
                            </p>
                        </div>
                    </div>

                    <form action="admin_management_action.php" method="POST" style="background: #f8fafc; border: 1px solid #d1e7da; border-radius: 14px; padding: 1.4rem;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="change_admin_password">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
                            <div>
                                <label for="admin_current_password" style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">Current Password</label>
                                <input type="password" id="admin_current_password" name="current_password" class="form-control" required placeholder="Enter current password">
                            </div>
                            <div>
                                <label for="admin_new_password" style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">New Password (min 8 chars)</label>
                                <input type="password" id="admin_new_password" name="new_password" class="form-control" required minlength="8" placeholder="Enter strong password">
                            </div>
                            <div>
                                <label for="admin_confirm_password" style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">Confirm New Password</label>
                                <input type="password" id="admin_confirm_password" name="confirm_password" class="form-control" required minlength="8" placeholder="Repeat new password">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-yellow" style="padding: 0.65rem 1.5rem; font-size: 0.92rem;">🔒 Update Admin Password</button>
                    </form>

                    <script>
                        document.getElementById('applyBulkPriceBtn').addEventListener('click', function() {
                            var bulkVal = document.getElementById('bulkPriceInput').value;
                            if (!bulkVal || parseInt(bulkVal, 10) <= 0) {
                                alert('Please enter a valid positive amount first.');
                                return;
                            }
                            document.querySelectorAll('.slot-price-input').forEach(function(inp) {
                                inp.value = parseInt(bulkVal, 10);
                            });
                        });
                        document.getElementById('settingsForm').addEventListener('submit', function() {
                            var btn = document.getElementById('saveBtn');
                            btn.textContent = 'Saving...';
                            btn.disabled = true;
                        });
                    </script>

                <?php elseif ($view === 'management'): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
                        <h3 class="panel-title" style="margin-bottom: 0; border-bottom: none; padding-bottom: 0;">Management Profiles &amp; Portraits</h3>
                        <a href="management.php" target="_blank" class="btn btn-secondary" style="padding: 0.45rem 0.9rem; font-size: 0.85rem;">🌐 View Public Page</a>
                    </div>
                    <p style="color: var(--text-muted); margin-bottom: 1.5rem;">
                        Upload or replace official photographs, update names/nicknames, and maintain responsibilities. Neutral placeholders are shown publicly until a portrait is uploaded.
                    </p>
                    <div style="display: grid; gap: 1.5rem;">
                        <?php foreach ($officials as $official): ?>
                            <div style="border: 1px solid var(--border); border-left: 4px solid var(--primary); border-radius: var(--radius-sm); padding: 1.5rem; background: var(--bg-light);">
                                <div style="display: flex; gap: 1.5rem; flex-wrap: wrap; align-items: flex-start;">
                                    <div style="text-align: center; min-width: 176px;">
                                        <div class="exec-portrait-frame" style="margin: 0 auto;">
                                            <?php echo render_official_portrait($official['photo_path'], $official['full_name']); ?>
                                        </div>
                                        <?php if (!empty($official['photo_path'])): ?>
                                            <form action="admin_management_action.php" method="POST" style="margin-top: 0.75rem;">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="remove_official_photo">
                                                <input type="hidden" name="id" value="<?php echo (int) $official['id']; ?>">
                                                <button type="submit" class="btn btn-danger" style="padding: 0.35rem 0.7rem; font-size: 0.78rem;">Remove Photo</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                    <form action="admin_management_action.php" method="POST" enctype="multipart/form-data" style="flex: 1; min-width: 260px;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="action" value="update_official">
                                        <input type="hidden" name="id" value="<?php echo (int) $official['id']; ?>">
                                        <div style="font-size: 0.8rem; font-weight: 800; color: var(--primary-dark); text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 0.75rem;">
                                            <?php echo htmlspecialchars($official['rank_label']); ?>
                                        </div>
                                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.9rem; margin-bottom: 0.9rem;">
                                            <div>
                                                <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">Full Official Name</label>
                                                <input type="text" name="full_name" class="form-control" required value="<?php echo htmlspecialchars($official['full_name']); ?>">
                                            </div>
                                            <div>
                                                <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">Official Nickname (optional)</label>
                                                <input type="text" name="nickname" class="form-control" value="<?php echo htmlspecialchars($official['nickname'] ?? ''); ?>" placeholder="e.g. AA MAGAJI">
                                            </div>
                                            <div>
                                                <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">Job Title</label>
                                                <input type="text" name="position_title" class="form-control" required value="<?php echo htmlspecialchars($official['position_title']); ?>">
                                            </div>
                                            <div>
                                                <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">Upload / Replace Photo (JPG, PNG, WEBP, max 5MB)</label>
                                                <input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp">
                                            </div>
                                        </div>
                                        <div style="margin-bottom: 0.9rem;">
                                            <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">Responsibilities (one per line)</label>
                                            <textarea name="responsibilities" rows="5" class="form-control" required><?php echo htmlspecialchars($official['responsibilities']); ?></textarea>
                                        </div>
                                        <button type="submit" class="btn btn-primary" style="padding: 0.55rem 1.2rem; font-size: 0.9rem;">Save Official Profile</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($view === 'inspections'): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
                        <h3 class="panel-title" style="margin-bottom: 0; border-bottom: none; padding-bottom: 0;">Daily Cleanliness &amp; Facility Inspection</h3>
                        <form method="GET" action="admin_dashboard.php" style="display: flex; gap: 0.5rem; align-items: center;">
                            <input type="hidden" name="view" value="inspections">
                            <label for="inspection_date" style="font-size: 0.85rem; font-weight: 700;">Date:</label>
                            <input type="date" id="inspection_date" name="inspection_date" value="<?php echo htmlspecialchars($inspection_date); ?>" class="form-control" style="width: auto; padding: 0.4rem 0.65rem;">
                            <button type="submit" class="btn btn-secondary" style="padding: 0.45rem 0.9rem; font-size: 0.85rem;">Load Date</button>
                        </form>
                    </div>
                    <p style="color: var(--text-muted); margin-bottom: 1.25rem;">
                        Facility Supervisor checklist (<strong>Hassan Ahmad</strong>). Each date is stored independently for operational accountability and inspection history.
                    </p>
                    <?php
                        $cntCompleted = 0; $cntPending = 0; $cntAttention = 0;
                        foreach ($inspections as $insRow) {
                            if ($insRow['status'] === 'Completed') $cntCompleted++;
                            elseif ($insRow['status'] === 'Needs Attention') $cntAttention++;
                            else $cntPending++;
                        }
                    ?>
                    <div class="ops-kpi-strip">
                        <div class="ops-kpi-box completed">
                            <span>Completed</span>
                            <strong><?php echo $cntCompleted; ?></strong>
                        </div>
                        <div class="ops-kpi-box pending">
                            <span>Pending</span>
                            <strong><?php echo $cntPending; ?></strong>
                        </div>
                        <div class="ops-kpi-box attention">
                            <span>Needs Attention</span>
                            <strong><?php echo $cntAttention; ?></strong>
                        </div>
                    </div>
                    <form action="admin_management_action.php" method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="save_inspections">
                        <input type="hidden" name="inspection_date" value="<?php echo htmlspecialchars($inspection_date); ?>">
                        <div class="inspection-grid">
                            <?php foreach ($inspections as $row): ?>
                                <?php
                                    $k = $row['item_key'];
                                    $pillClass = 'status-pending';
                                    if ($row['status'] === 'Completed') $pillClass = 'status-completed';
                                    elseif ($row['status'] === 'Needs Attention') $pillClass = 'status-attention';
                                ?>
                                <div class="inspection-item-card">
                                    <div class="inspection-item-top">
                                        <span class="inspection-item-title"><?php echo (int) $row['item_order']; ?>. <?php echo htmlspecialchars($row['item_label']); ?></span>
                                        <span class="status-pill <?php echo $pillClass; ?>"><?php echo htmlspecialchars($row['status']); ?></span>
                                    </div>
                                    <div style="font-size: 0.78rem; color: var(--club-slate);">
                                        Responsible: <strong>Hassan Ahmad</strong> (Facility Supervisor)
                                    </div>
                                    <div style="display: grid; grid-template-columns: 165px 1fr; gap: 0.6rem;">
                                        <select name="status[<?php echo htmlspecialchars($k); ?>]" class="form-control" style="padding: 0.42rem 0.6rem; font-size: 0.85rem;">
                                            <option value="Completed" <?php echo $row['status'] === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                                            <option value="Pending" <?php echo $row['status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="Needs Attention" <?php echo $row['status'] === 'Needs Attention' ? 'selected' : ''; ?>>Needs Attention</option>
                                        </select>
                                        <input type="text" name="notes[<?php echo htmlspecialchars($k); ?>]" value="<?php echo htmlspecialchars($row['notes'] ?? ''); ?>" class="form-control" style="padding: 0.42rem 0.6rem; font-size: 0.85rem;" placeholder="Inspector notes or issues...">
                                    </div>
                                    <div style="font-size: 0.74rem; color: var(--text-muted);">
                                        <?php echo !empty($row['updated_by']) ? 'Last updated by ' . htmlspecialchars($row['updated_by']) . ' on ' . date('M d, H:i', strtotime($row['updated_at'])) : 'Not saved yet for this date'; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div style="margin-top: 1.5rem;">
                            <button type="submit" class="btn btn-primary" style="padding: 0.65rem 1.5rem;">Save Daily Inspection (<?php echo date('M d, Y', strtotime($inspection_date)); ?>)</button>
                        </div>
                    </form>

                    <?php if (!empty($inspection_history)): ?>
                        <h4 style="margin-top: 2.25rem; margin-bottom: 0.75rem; color: var(--primary-dark);">Recent Inspection Records</h4>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Completed</th>
                                        <th>Pending</th>
                                        <th>Needs Attention</th>
                                        <th>Recorded By</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($inspection_history as $hist): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo date('M d, Y', strtotime($hist['inspection_date'])); ?></td>
                                            <td><span class="status-pill status-completed"><?php echo (int) $hist['completed_count']; ?> Completed</span></td>
                                            <td><span class="status-pill status-pending"><?php echo (int) $hist['pending_count']; ?> Pending</span></td>
                                            <td><span class="status-pill status-attention"><?php echo (int) $hist['attention_count']; ?> Needs Attention</span></td>
                                            <td><?php echo htmlspecialchars($hist['last_updated_by'] ?? '—'); ?></td>
                                            <td>
                                                <a href="admin_dashboard.php?view=inspections&inspection_date=<?php echo urlencode($hist['inspection_date']); ?>" class="btn btn-secondary" style="padding: 0.3rem 0.7rem; font-size: 0.8rem;">Open</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                <?php elseif ($view === 'duties'): ?>
                    <h3 class="panel-title">Staff Roster &amp; Daily Duty Management</h3>
                    <p style="color: var(--text-muted); margin-bottom: 1.5rem;">
                        The Head of Operations (Dayyabu Abubakar — COACH) coordinates staff duties, while the Facility Supervisor (Hassan Ahmad) monitors cleanliness and maintenance.
                    </p>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
                        <!-- Add Staff Member -->
                        <div style="border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 1.25rem; background: var(--bg-light);">
                            <h4 style="margin-bottom: 1rem; color: var(--primary-dark);">Add Arena Staff Member</h4>
                            <form action="admin_management_action.php" method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="add_staff">
                                <div style="margin-bottom: 0.75rem;">
                                    <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Full Name</label>
                                    <input type="text" name="full_name" class="form-control" required placeholder="e.g. Musa Ibrahim">
                                </div>
                                <div style="margin-bottom: 0.75rem;">
                                    <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Role / Position</label>
                                    <input type="text" name="role_title" class="form-control" required value="Arena Attendant">
                                </div>
                                <div style="margin-bottom: 0.9rem;">
                                    <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Phone (optional)</label>
                                    <input type="text" name="phone" class="form-control" placeholder="080...">
                                </div>
                                <button type="submit" class="btn btn-primary" style="padding: 0.5rem 1.1rem; font-size: 0.88rem;">Add Staff Member</button>
                            </form>
                        </div>

                        <!-- Assign Daily Duty -->
                        <div style="border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 1.25rem; background: var(--bg-light);">
                            <h4 style="margin-bottom: 1rem; color: var(--primary-dark);">Assign Staff Duty</h4>
                            <form action="admin_management_action.php" method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="add_duty">
                                <div style="margin-bottom: 0.75rem;">
                                    <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Task / Duty Description</label>
                                    <input type="text" name="duty_title" class="form-control" required placeholder="e.g. Clean changing rooms &amp; arrange corner flags">
                                </div>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin-bottom: 0.75rem;">
                                    <div>
                                        <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Select Staff (if added)</label>
                                        <select name="staff_member_id" class="form-control">
                                            <option value="">-- Custom / Manual Name --</option>
                                            <?php foreach ($staff_members as $st): ?>
                                                <?php if ($st['status'] === 'active'): ?>
                                                    <option value="<?php echo (int) $st['id']; ?>"><?php echo htmlspecialchars($st['full_name'] . ' (' . $st['role_title'] . ')'); ?></option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Or Responsible Name</label>
                                        <input type="text" name="assigned_to_name" class="form-control" placeholder="Worker name">
                                    </div>
                                </div>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; margin-bottom: 0.75rem;">
                                    <div>
                                        <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Supervisor</label>
                                        <select name="supervised_by" class="form-control">
                                            <option value="Dayyabu Abubakar (COACH)">Dayyabu Abubakar (COACH) — Head of Operations</option>
                                            <option value="Hassan Ahmad">Hassan Ahmad — Facility Supervisor</option>
                                            <option value="Abdulbasit Abdallah (BASI)">Abdulbasit Abdallah (BASI) — Assistant GM</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Deadline Date</label>
                                        <input type="date" name="due_date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                                <div style="margin-bottom: 0.9rem;">
                                    <label style="display:block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.25rem;">Operational Notes (optional)</label>
                                    <input type="text" name="operational_notes" class="form-control" placeholder="Instructions or reported issue">
                                </div>
                                <button type="submit" class="btn btn-primary" style="padding: 0.5rem 1.1rem; font-size: 0.88rem;">Assign Duty</button>
                            </form>
                        </div>
                    </div>

                    <!-- Staff Roster Table -->
                    <h4 style="margin-bottom: 0.75rem; color: var(--primary-dark);">Arena Staff Roster</h4>
                    <?php if (empty($staff_members)): ?>
                        <p style="color: var(--text-muted); margin-bottom: 1.5rem;">No additional arena staff members added yet.</p>
                    <?php else: ?>
                        <div class="table-responsive" style="margin-bottom: 2rem;">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Role</th>
                                        <th>Phone</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($staff_members as $st): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo htmlspecialchars($st['full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($st['role_title']); ?></td>
                                            <td><?php echo htmlspecialchars($st['phone'] ?? '—'); ?></td>
                                            <td>
                                                <span class="status-pill <?php echo $st['status'] === 'active' ? 'status-completed' : 'status-pending'; ?>">
                                                    <?php echo htmlspecialchars(ucfirst($st['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <form action="admin_management_action.php" method="POST" style="display:inline;">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="toggle_staff_status">
                                                    <input type="hidden" name="id" value="<?php echo (int) $st['id']; ?>">
                                                    <button type="submit" class="btn btn-secondary" style="padding: 0.3rem 0.65rem; font-size: 0.78rem;">Toggle Status</button>
                                                </form>
                                                <form action="admin_management_action.php" method="POST" style="display:inline;" onsubmit="return confirm('Remove this staff member?');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="delete_staff">
                                                    <input type="hidden" name="id" value="<?php echo (int) $st['id']; ?>">
                                                    <button type="submit" class="btn btn-danger" style="padding: 0.3rem 0.65rem; font-size: 0.78rem;">Remove</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <!-- Assigned Duties Table -->
                    <h4 style="margin-bottom: 0.75rem; color: var(--primary-dark);">Assigned Duties &amp; Operational Performance</h4>
                    <?php if (empty($staff_duties)): ?>
                        <p style="color: var(--text-muted);">No duties assigned yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Duty &amp; Responsible Staff</th>
                                        <th>Deadline</th>
                                        <th>Status</th>
                                        <th>Operational Problems / Notes</th>
                                        <th>Performance</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($staff_duties as $duty): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight: 700; color: var(--text-dark);"><?php echo htmlspecialchars($duty['duty_title']); ?></div>
                                                <div style="font-size: 0.8rem; color: var(--primary-dark);">Assigned to: <?php echo htmlspecialchars($duty['assigned_to_name']); ?></div>
                                                <div style="font-size: 0.75rem; color: var(--text-muted);">Supervisor: <?php echo htmlspecialchars($duty['supervised_by']); ?></div>
                                            </td>
                                            <td style="font-weight: 600; white-space: nowrap;"><?php echo date('M d, Y', strtotime($duty['due_date'])); ?></td>
                                            <td colspan="4">
                                                <form action="admin_management_action.php" method="POST" style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="update_duty">
                                                    <input type="hidden" name="id" value="<?php echo (int) $duty['id']; ?>">
                                                    <select name="status" class="form-control" style="width: 145px; padding: 0.35rem 0.5rem; font-size: 0.82rem;">
                                                        <option value="Pending" <?php echo $duty['status'] === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                                        <option value="Completed" <?php echo $duty['status'] === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                                                        <option value="Needs Attention" <?php echo $duty['status'] === 'Needs Attention' ? 'selected' : ''; ?>>Needs Attention</option>
                                                    </select>
                                                    <input type="text" name="operational_notes" value="<?php echo htmlspecialchars($duty['operational_notes'] ?? ''); ?>" class="form-control" style="flex: 1; min-width: 150px; padding: 0.35rem 0.5rem; font-size: 0.82rem;" placeholder="Operational notes/issues">
                                                    <select name="performance_rating" class="form-control" style="width: 135px; padding: 0.35rem 0.5rem; font-size: 0.82rem;">
                                                        <option value="">-- Rating --</option>
                                                        <option value="Excellent" <?php echo ($duty['performance_rating'] ?? '') === 'Excellent' ? 'selected' : ''; ?>>Excellent</option>
                                                        <option value="Satisfactory" <?php echo ($duty['performance_rating'] ?? '') === 'Satisfactory' ? 'selected' : ''; ?>>Satisfactory</option>
                                                        <option value="Needs Improvement" <?php echo ($duty['performance_rating'] ?? '') === 'Needs Improvement' ? 'selected' : ''; ?>>Needs Improvement</option>
                                                    </select>
                                                    <button type="submit" class="btn btn-primary" style="padding: 0.35rem 0.7rem; font-size: 0.8rem;">Update</button>
                                                </form>
                                                <form action="admin_management_action.php" method="POST" style="margin-top: 0.35rem;" onsubmit="return confirm('Delete this duty record?');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="delete_duty">
                                                    <input type="hidden" name="id" value="<?php echo (int) $duty['id']; ?>">
                                                    <button type="submit" class="btn btn-danger" style="padding: 0.25rem 0.6rem; font-size: 0.75rem;">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                <?php elseif ($view === 'rules'): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
                        <h3 class="panel-title" style="margin-bottom: 0; border-bottom: none; padding-bottom: 0;">Official Staff Rules &amp; Regulations</h3>
                        <a href="management.php#rules" target="_blank" class="btn btn-secondary" style="padding: 0.45rem 0.9rem; font-size: 0.85rem;">🌐 Preview Public Rules</a>
                    </div>
                    <div style="display: grid; gap: 1.25rem;">
                        <?php foreach ($staff_rules as $rule): ?>
                            <form action="admin_management_action.php" method="POST" style="border: 1px solid var(--border); border-top: 3px solid var(--primary); border-radius: var(--radius-sm); padding: 1.25rem; background: var(--bg-light);">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="update_rule">
                                <input type="hidden" name="id" value="<?php echo (int) $rule['id']; ?>">
                                <div style="display: flex; gap: 0.75rem; align-items: center; margin-bottom: 0.75rem;">
                                    <span class="rule-badge"><?php echo htmlspecialchars($rule['section_code']); ?></span>
                                    <input type="text" name="section_title" class="form-control" required value="<?php echo htmlspecialchars($rule['section_title']); ?>" style="max-width: 320px; font-weight: 700;">
                                </div>
                                <textarea name="rules_text" rows="5" class="form-control" required style="margin-bottom: 0.75rem;"><?php echo htmlspecialchars($rule['rules_text']); ?></textarea>
                                <button type="submit" class="btn btn-primary" style="padding: 0.45rem 1.1rem; font-size: 0.85rem;">Save Section <?php echo htmlspecialchars($rule['section_code']); ?></button>
                            </form>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($view === 'calendar'): ?>
                    <div class="mgmt-section-head" style="margin-bottom: 1.25rem; padding-bottom: 0.75rem;">
                        <div>
                            <span class="mgmt-section-eyebrow">Schedule Overview</span>
                            <h3 class="mgmt-section-title" style="font-size: 1.32rem;">Visual Booking Calendar</h3>
                        </div>
                        <div class="cal-legend">
                            <span class="cal-legend-item"><i class="dot-approved"></i> Approved</span>
                            <span class="cal-legend-item"><i class="dot-pending"></i> Pending</span>
                            <span class="cal-legend-item"><i class="dot-today"></i> Today</span>
                        </div>
                    </div>

                    <!-- Calendar Toolbar -->
                    <div class="cal-toolbar">
                        <div class="cal-nav-group">
                            <button type="button" id="prevMonthBtn" class="cal-nav-btn">&larr; Prev</button>
                            <button type="button" id="todayMonthBtn" class="cal-nav-btn cal-today-btn">Today</button>
                            <button type="button" id="nextMonthBtn" class="cal-nav-btn">Next &rarr;</button>
                        </div>
                        <h4 id="calendarMonthYear" class="cal-month-title"></h4>
                        <div class="cal-hint-text">Click any highlighted day to inspect or approve slots</div>
                    </div>

                    <!-- Custom Grid Table -->
                    <div class="table-responsive">
                        <table class="cal-grid-table">
                            <thead>
                                <tr>
                                    <th>Sun</th>
                                    <th>Mon</th>
                                    <th>Tue</th>
                                    <th>Wed</th>
                                    <th>Thu</th>
                                    <th>Fri</th>
                                    <th>Sat</th>
                                </tr>
                            </thead>
                            <tbody id="calendarGridBody">
                                <!-- Generated cells -->
                            </tbody>
                        </table>
                    </div>

                    <!-- Day Details Panel -->
                    <div id="dayDetailsPanel" class="cal-details-panel" style="display: none;">
                        <div class="cal-details-head">
                            <h4 id="dayDetailsTitle"></h4>
                            <span id="dayDetailsCount" class="cal-details-count"></span>
                        </div>
                        <div id="dayDetailsContent"></div>
                    </div>

                <?php else: ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
                        <h3 class="panel-title" style="margin-bottom: 0; border-bottom: none; padding-bottom: 0;">Bookings Management</h3>
                        <?php if (!empty($bookings)): ?>
                            <div style="display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center;">
                                <input type="text" id="adminBookingSearch" class="form-control" placeholder="Search player or phone..." style="width: 210px; padding: 0.4rem 0.75rem; font-size: 0.84rem;">
                                <div class="history-filter-pills" id="adminBookingFilter">
                                    <button type="button" class="history-pill active" data-filter="all">All</button>
                                    <button type="button" class="history-pill" data-filter="pending">Pending</button>
                                    <button type="button" class="history-pill" data-filter="approved">Approved</button>
                                    <button type="button" class="history-pill" data-filter="rejected">Rejected</button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if (empty($bookings)): ?>
                        <p style="color: var(--text-muted); text-align: center; padding: 2rem;">No bookings found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table id="adminBookingsTable">
                                <thead>
                                    <tr>
                                        <th>User Details</th>
                                        <th>Booking Date</th>
                                        <th>Time Slot</th>
                                        <th>Payment Proof</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bookings as $booking): ?>
                                        <tr data-status="<?php echo htmlspecialchars($booking['status']); ?>" data-search="<?php echo htmlspecialchars(strtolower($booking['user_name'] . ' ' . $booking['user_phone'] . ' ' . $booking['time_slot'])); ?>">
                                            <td>
                                                <div style="font-weight: 600; color: var(--primary-dark);"><?php echo htmlspecialchars($booking['user_name']); ?></div>
                                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?php echo htmlspecialchars($booking['user_phone']); ?></div>
                                            </td>
                                            <td style="font-weight: 600;"><?php echo date('M d, Y', strtotime($booking['booking_date'])); ?></td>
                                            <td><?php echo htmlspecialchars($booking['time_slot']); ?></td>
                                            <td>
                                                 <button type="button" class="btn btn-secondary zoomable-img" data-src="<?php echo htmlspecialchars($booking['payment_proof']); ?>" style="padding: 0.35rem 0.75rem; font-size: 0.8rem; white-space: nowrap;">🖼️ View Receipt</button>
                                            </td>
                                            <td>
                                                <span class="badge badge-<?php echo $booking['status']; ?>">
                                                    <?php echo htmlspecialchars($booking['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($booking['status'] === 'pending'): ?>
                                                    <form action="admin_action.php" method="POST" style="display:inline;">
                                                        <?php echo csrf_field(); ?>
                                                        <input type="hidden" name="id" value="<?php echo $booking['id']; ?>">
                                                        <input type="hidden" name="action" value="approve">
                                                        <button type="submit" class="btn btn-primary" style="padding: 0.4rem 0.8rem; font-size: 0.85rem; border-radius: var(--radius-sm); margin-right: 5px;">Approve</button>
                                                    </form>
                                                    <form action="admin_action.php" method="POST" style="display:inline;">
                                                        <?php echo csrf_field(); ?>
                                                        <input type="hidden" name="id" value="<?php echo $booking['id']; ?>">
                                                        <input type="hidden" name="action" value="reject">
                                                        <button type="submit" class="btn btn-danger" style="padding: 0.4rem 0.8rem; font-size: 0.85rem; border-radius: var(--radius-sm);">Reject</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span style="color: var(--text-muted); font-size: 0.85rem; font-style: italic;">No actions</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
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
        // Set raw bookings array for Javascript
        <?php if ($view === 'calendar'): ?>
        const rawBookings = <?php echo json_encode($calendar_bookings); ?>;
        <?php else: ?>
        const rawBookings = [];
        <?php endif; ?>

        document.addEventListener('DOMContentLoaded', function() {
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

            // Visual Calendar Logic
            if (document.getElementById('calendarGridBody')) {
                let today = new Date();
                let currentMonth = today.getMonth();
                let currentYear = today.getFullYear();

                const months = [
                    "January", "February", "March", "April", "May", "June",
                    "July", "August", "September", "October", "November", "December"
                ];

                const calendarMonthYear = document.getElementById('calendarMonthYear');
                const calendarGridBody = document.getElementById('calendarGridBody');
                const prevMonthBtn = document.getElementById('prevMonthBtn');
                const todayMonthBtn = document.getElementById('todayMonthBtn');
                const nextMonthBtn = document.getElementById('nextMonthBtn');
                const dayDetailsPanel = document.getElementById('dayDetailsPanel');
                const dayDetailsTitle = document.getElementById('dayDetailsTitle');
                const dayDetailsCount = document.getElementById('dayDetailsCount');
                const dayDetailsContent = document.getElementById('dayDetailsContent');

                function renderCalendar(month, year) {
                    calendarGridBody.innerHTML = '';
                    calendarMonthYear.textContent = `${months[month]} ${year}`;

                    let firstDay = new Date(year, month, 1).getDay();
                    let daysInMonth = new Date(year, month + 1, 0).getDate();

                    let date = 1;
                    for (let i = 0; i < 6; i++) {
                        let row = document.createElement('tr');
                        let rowHasContent = false;

                        for (let j = 0; j < 7; j++) {
                            let cell = document.createElement('td');

                            if ((i === 0 && j < firstDay) || date > daysInMonth) {
                                cell.className = 'cal-cell cal-cell-empty';
                            } else {
                                rowHasContent = true;
                                cell.className = 'cal-cell';
                                let cellDateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(date).padStart(2, '0')}`;
                                let todayDateStr = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
                                let dayBookings = rawBookings.filter(b => b.booking_date === cellDateStr);

                                let topRow = document.createElement('div');
                                topRow.className = 'cal-cell-top';

                                let dayNumLabel = document.createElement('span');
                                dayNumLabel.className = 'cal-day-num' + (cellDateStr === todayDateStr ? ' is-today' : '');
                                dayNumLabel.textContent = date;
                                topRow.appendChild(dayNumLabel);

                                if (dayBookings.length > 0) {
                                    let countBadge = document.createElement('span');
                                    countBadge.className = 'cal-day-count';
                                    countBadge.textContent = `${dayBookings.length} slot${dayBookings.length > 1 ? 's' : ''}`;
                                    topRow.appendChild(countBadge);
                                }
                                cell.appendChild(topRow);

                                if (dayBookings.length > 0) {
                                    cell.classList.add('has-bookings');
                                    let targetDateStr = cellDateStr;
                                    let bookingsList = dayBookings;
                                    cell.addEventListener('click', () => {
                                        document.querySelectorAll('.cal-cell.is-selected').forEach(el => el.classList.remove('is-selected'));
                                        cell.classList.add('is-selected');
                                        showDayDetails(targetDateStr, bookingsList);
                                    });

                                    dayBookings.slice(0, 3).forEach(b => {
                                        let badge = document.createElement('div');
                                        badge.className = 'cal-slot-pill ' + (b.status === 'approved' ? 'cal-pill-approved' : 'cal-pill-pending');
                                        badge.textContent = (b.status === 'approved' ? '✔ ' : '⏳ ') + `${b.time_slot} • ${b.user_name}`;
                                        cell.appendChild(badge);
                                    });
                                    if (dayBookings.length > 3) {
                                        let more = document.createElement('div');
                                        more.className = 'cal-more-label';
                                        more.textContent = `+${dayBookings.length - 3} more`;
                                        cell.appendChild(more);
                                    }
                                }
                                date++;
                            }
                            row.appendChild(cell);
                        }
                        if (rowHasContent) {
                            calendarGridBody.appendChild(row);
                        }
                    }
                }

                function showDayDetails(dateStr, bookings) {
                    let formatted = new Date(dateStr + 'T00:00:00').toLocaleDateString('en-US', {
                        weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
                    });
                    dayDetailsTitle.textContent = `Reservations on ${formatted}`;
                    if (dayDetailsCount) {
                        dayDetailsCount.textContent = `${bookings.length} reservation${bookings.length > 1 ? 's' : ''}`;
                    }
                    dayDetailsContent.innerHTML = '';
                    dayDetailsPanel.style.display = 'block';

                    let listTable = document.createElement('div');
                    listTable.className = 'table-responsive';

                    let html = `
                        <table>
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Phone</th>
                                    <th>Slot</th>
                                    <th>Proof</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                    `;

                    bookings.forEach(b => {
                        let actionHtml = '';
                        if (b.status === 'pending') {
                            const csrfToken = '<?php echo htmlspecialchars(generate_csrf_token()); ?>';
                            actionHtml = `
                                <form action="admin_action.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="${csrfToken}">
                                    <input type="hidden" name="id" value="${b.id}">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" class="btn btn-primary" style="padding: 0.4rem 0.8rem; font-size: 0.85rem; border-radius: var(--radius-sm); margin-right: 5px;">Approve</button>
                                </form>
                                <form action="admin_action.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="${csrfToken}">
                                    <input type="hidden" name="id" value="${b.id}">
                                    <input type="hidden" name="action" value="reject">
                                    <button type="submit" class="btn btn-danger" style="padding: 0.4rem 0.8rem; font-size: 0.85rem; border-radius: var(--radius-sm);">Reject</button>
                                </form>
                            `;
                        } else {
                            actionHtml = `<span style="color: var(--text-muted); font-size: 0.85rem; font-style: italic;">No actions</span>`;
                        }

                        html += `
                            <tr>
                                <td style="font-weight: 600; color: var(--primary-dark);">${escapeHtml(b.user_name)}</td>
                                <td>${escapeHtml(b.user_phone)}</td>
                                <td style="font-weight: 600;">${escapeHtml(b.time_slot)}</td>
                                <td>
                                    <button type="button" class="btn btn-secondary zoomable-img-dynamic" data-src="${escapeHtml(b.payment_proof)}" style="padding: 0.3rem 0.6rem; font-size: 0.78rem; white-space: nowrap;">🖼️ View</button>
                                </td>
                                <td>
                                    <span class="badge badge-${b.status}">${b.status}</span>
                                </td>
                                <td>${actionHtml}</td>
                            </tr>
                        `;
                    });

                    html += `
                            </tbody>
                        </table>
                    `;

                    listTable.innerHTML = html;
                    dayDetailsContent.appendChild(listTable);

                    // Add zoomable listener to dynamic buttons
                    const dynamicImgs = listTable.querySelectorAll('.zoomable-img-dynamic');
                    dynamicImgs.forEach(el => {
                        el.addEventListener('click', function() {
                            modal.style.display = "block";
                            modalImg.src = this.dataset.src || this.src;
                        });
                    });
                }

                function escapeHtml(str) {
                    return str
                        .replace(/&/g, "&amp;")
                        .replace(/</g, "&lt;")
                        .replace(/>/g, "&gt;")
                        .replace(/"/g, "&quot;")
                        .replace(/'/g, "&#039;");
                }

                prevMonthBtn.addEventListener('click', function() {
                    currentMonth--;
                    if (currentMonth < 0) {
                        currentMonth = 11;
                        currentYear--;
                    }
                    renderCalendar(currentMonth, currentYear);
                    dayDetailsPanel.style.display = 'none';
                });

                if (todayMonthBtn) {
                    todayMonthBtn.addEventListener('click', function() {
                        currentMonth = today.getMonth();
                        currentYear = today.getFullYear();
                        renderCalendar(currentMonth, currentYear);
                        dayDetailsPanel.style.display = 'none';
                    });
                }

                nextMonthBtn.addEventListener('click', function() {
                    currentMonth++;
                    if (currentMonth > 11) {
                        currentMonth = 0;
                        currentYear++;
                    }
                    renderCalendar(currentMonth, currentYear);
                    dayDetailsPanel.style.display = 'none';
                });

                // Render on init
                renderCalendar(currentMonth, currentYear);
            }

            // Bookings Management search & status filter
            const adminSearch = document.getElementById('adminBookingSearch');
            const adminFilterPills = document.querySelectorAll('#adminBookingFilter .history-pill');
            const adminRows = document.querySelectorAll('#adminBookingsTable tbody tr');
            if (adminRows.length > 0) {
                let activeStatus = 'all';
                function applyAdminFilter() {
                    const q = adminSearch ? adminSearch.value.trim().toLowerCase() : '';
                    adminRows.forEach(row => {
                        const matchStatus = (activeStatus === 'all' || row.dataset.status === activeStatus);
                        const matchSearch = (q === '' || (row.dataset.search || '').includes(q));
                        row.style.display = (matchStatus && matchSearch) ? '' : 'none';
                    });
                }
                if (adminSearch) {
                    adminSearch.addEventListener('input', applyAdminFilter);
                }
                adminFilterPills.forEach(pill => {
                    pill.addEventListener('click', function() {
                        adminFilterPills.forEach(p => p.classList.remove('active'));
                        this.classList.add('active');
                        activeStatus = this.dataset.filter;
                        applyAdminFilter();
                    });
                });
            }

            // Live polling for new booking notifications (every 30s)
            setInterval(function() {
                fetch('admin_notifications.php', { credentials: 'same-origin' })
                    .then(res => res.ok ? res.json() : null)
                    .then(data => {
                        if (!data) return;
                        const countEl = document.getElementById('adminNotifCount');
                        const banner = document.getElementById('liveNotifBanner');
                        const bannerCount = document.getElementById('liveNotifBannerCount');
                        const listEl = document.getElementById('liveNotifList');
                        if (countEl) countEl.textContent = data.unread_count;
                        if (bannerCount) bannerCount.textContent = data.unread_count;
                        if (banner && listEl) {
                            const unread = (data.notifications || []).filter(n => parseInt(n.is_read, 10) === 0);
                            if (data.unread_count > 0) {
                                banner.style.display = '';
                                listEl.innerHTML = unread.map(n => {
                                    const safeTitle = String(n.title || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
                                    const safeMsg = String(n.message || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
                                    return `<div class="admin-notif-item"><span><strong>${safeTitle}:</strong> ${safeMsg}</span><small>${n.created_at || ''}</small></div>`;
                                }).join('');
                            } else {
                                banner.style.display = 'none';
                            }
                        }
                    })
                    .catch(() => {});
            }, 30000);
        });
    </script>
    <script src="assets/nav.js?v=<?php echo filemtime(__DIR__ . '/assets/nav.js'); ?>"></script>
</body>
</html>
