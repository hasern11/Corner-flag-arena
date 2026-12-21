<?php
require_once 'config/security.php';
session_start();
send_security_headers();

require_once 'config/db.php';
require_once 'config/settings.php';
require_once 'config/management_helper.php';

$officials = $pdo->query("SELECT * FROM management_officials ORDER BY rank_order ASC")->fetchAll();
$slot_prices = get_all_slot_prices();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Corner Flag Arena - Football Field Booking</title>
    <link rel="icon" href="assets/logo.png" type="image/png">
    <link rel="stylesheet" href="css/style.css?v=<?php echo filemtime(__DIR__ . '/css/style.css'); ?>">
</head>
<body>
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
                <li><a href="index.php" class="active">Home</a></li>
                <li><a href="management.php">Management &amp; Rules</a></li>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="profile.php">Profile</a></li>
                    <li><a href="logout.php">Logout (<?php echo htmlspecialchars($_SESSION['user_name']); ?>)</a></li>
                <?php else: ?>
                    <li><a href="login.php">Login</a></li>
                    <li><a href="register.php" class="btn-accent">Register</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </header>

    <main class="container">
        <!-- Professional Hero Section -->
        <section class="hero-pro">
            <div class="hero-pro-content">
                <div class="hero-pro-badge">
                    <img src="assets/logo.png" alt="Corner Flag Arena Crest">
                    <span>Badawa Layout, Kano &bull; Open 2:00 PM â€“ 11:00 PM</span>
                </div>
                <h1>Welcome to <span>Corner Flag Arena</span></h1>
                <p>
                    Experience football on our state-of-the-art artificial turf with professional floodlights, disciplined management, and instant online slot reservations.
                </p>
                <div class="hero-pro-actions">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <a href="dashboard.php" class="btn btn-yellow">Go to Dashboard</a>
                        <a href="management.php" class="btn hero-btn-outline">Management &amp; Rules</a>
                    <?php else: ?>
                        <a href="register.php" class="btn btn-yellow">Register Now</a>
                        <a href="login.php" class="btn btn-primary">Book a Field</a>
                        <a href="management.php" class="btn hero-btn-outline">Management &amp; Rules</a>
                    <?php endif; ?>
                </div>
                <div class="hero-pro-stats">
                    <div class="hero-stat">
                        <strong>2PM â€“ 11PM</strong>
                        <span>Daily Match Hours</span>
                    </div>
                    <div class="hero-stat">
                        <strong>Pro LED</strong>
                        <span>Night Floodlights</span>
                    </div>
                    <div class="hero-stat">
                        <strong>Live Check</strong>
                        <span>Instant Slot Status</span>
                    </div>
                </div>
            </div>

            <div class="hero-pro-visual">
                <div class="hero-media-frame">
                    <img src="assets/stadium-hero.jpg" alt="Corner Flag Arena Pitch">
                    <div class="hero-media-overlay">
                        <span class="hero-media-tag">ðŸŸï¸ Official Matchday Turf</span>
                        <strong>Corner Flag Arena</strong>
                        <small>Leadership, Discipline, Excellence &amp; Teamwork</small>
                    </div>
                </div>
            </div>
        </section>

        <!-- Features Section -->
        <section class="panel" style="border-top-color: var(--accent-yellow)">
            <h2 class="panel-title" style="border-bottom: none; text-align: center; display: block; margin-bottom: 2.5rem;">
                Why Choose Corner Flag Arena?
            </h2>
            <div class="dashboard-grid">
                <div class="kpi-card" style="border-left-color: var(--primary)">
                    <div class="kpi-info">
                        <h3 style="color: var(--primary)">Premium Turf</h3>
                        <p style="font-size: 0.9rem; color: var(--text-muted); margin-top: 5px;">High-grade artificial grass designed for optimal ball control and player safety.</p>
                    </div>
                    <div class="kpi-icon" style="color: var(--primary)">ðŸŸï¸</div>
                </div>
                <div class="kpi-card" style="border-left-color: var(--accent-yellow)">
                    <div class="kpi-info">
                        <h3 style="color: var(--primary-dark)">Top Floodlights</h3>
                        <p style="font-size: 0.9rem; color: var(--text-muted); margin-top: 5px;">Bright, professional-grade LED lighting for perfect visibility during night matches.</p>
                    </div>
                    <div class="kpi-icon" style="color: var(--accent-yellow)">ðŸ’¡</div>
                </div>
                <div class="kpi-card" style="border-left-color: var(--accent-red)">
                    <div class="kpi-info">
                        <h3 style="color: var(--accent-red)">Easy Booking</h3>
                        <p style="font-size: 0.9rem; color: var(--text-muted); margin-top: 5px;">Reserve your slot online, upload proof of payment, and get immediate verification.</p>
                    </div>
                    <div class="kpi-icon" style="color: var(--accent-red)">ðŸ“…</div>
                </div>
            </div>
        </section>

        <!-- Booking Hours & Live Pricing -->
        <?php
            $slotCatalog = [
                '2PM-3PM'   => ['time' => '2:00 PM â€“ 3:00 PM',  'session' => 'Early Afternoon',   'period' => 'â˜€ï¸ Afternoon',      'prime' => false],
                '3PM-4PM'   => ['time' => '3:00 PM â€“ 4:00 PM',  'session' => 'Mid Afternoon',     'period' => 'â˜€ï¸ Afternoon',      'prime' => false],
                '4PM-5PM'   => ['time' => '4:00 PM â€“ 5:00 PM',  'session' => 'Afternoon Kick-off','period' => 'â˜€ï¸ Afternoon',      'prime' => false],
                '5PM-6PM'   => ['time' => '5:00 PM â€“ 6:00 PM',  'session' => 'Golden Hour',       'period' => 'ðŸŒ… Sunset',         'prime' => false],
                '6PM-7PM'   => ['time' => '6:00 PM â€“ 7:00 PM',  'session' => 'Twilight Clash',    'period' => 'ðŸŒ™ Floodlights',    'prime' => true],
                '7PM-8PM'   => ['time' => '7:00 PM â€“ 8:00 PM',  'session' => 'Prime Time Lights', 'period' => 'ðŸŒ™ Floodlights',    'prime' => true],
                '8PM-9PM'   => ['time' => '8:00 PM â€“ 9:00 PM',  'session' => 'Evening Showdown',  'period' => 'ðŸŒ™ Floodlights',    'prime' => true],
                '9PM-10PM'  => ['time' => '9:00 PM â€“ 10:00 PM', 'session' => 'Night Lights',      'period' => 'ðŸŒ™ Night Session',  'prime' => false],
                '10PM-11PM' => ['time' => '10:00 PM â€“ 11:00 PM','session' => 'Closing Clash',     'period' => 'ðŸŒ™ Night Session',  'prime' => false],
            ];
            $bookHref = isset($_SESSION['user_id']) ? 'dashboard.php' : 'login.php';
        ?>
        <section class="mgmt-section" id="slots-pricing">
            <div class="mgmt-section-head">
                <div>
                    <span class="mgmt-section-eyebrow">Matchday Schedule &amp; Rates</span>
                    <h2 class="mgmt-section-title">Available Slots &amp; Pricing</h2>
                    <p style="color: var(--ref-slate); font-size: 0.94rem; margin-top: 0.25rem;">
                        Full 1-hour pitch reservations available daily from 2:00 PM to 11:00 PM. Select a session to book online.
                    </p>
                </div>
                <a href="<?php echo $bookHref; ?>" class="btn btn-primary" style="padding: 0.6rem 1.25rem; font-size: 0.9rem;">
                    Reserve a Slot &rarr;
                </a>
            </div>

            <div class="pricing-slots-grid">
                <?php foreach ($slotCatalog as $slotKey => $meta): ?>
                    <?php $price = (int) ($slot_prices[$slotKey] ?? 15000); ?>
                    <article class="pricing-slot-card <?php echo $meta['prime'] ? 'is-prime' : ''; ?>">
                        <div class="pricing-slot-top">
                            <span class="pricing-period"><?php echo $meta['period']; ?></span>
                            <?php if ($meta['prime']): ?>
                                <span class="pricing-prime-tag">Prime Time</span>
                            <?php endif; ?>
                        </div>
                        <div class="pricing-slot-time"><?php echo htmlspecialchars($meta['time']); ?></div>
                        <div class="pricing-slot-session"><?php echo htmlspecialchars($meta['session']); ?></div>
                        <div class="pricing-slot-footer">
                            <div class="pricing-amount">
                                &#8358;<?php echo number_format($price); ?>
                                <small>/ hr</small>
                            </div>
                            <a href="<?php echo $bookHref; ?>" class="pricing-book-link">Book &rarr;</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- About & Official Leadership Section -->
        <?php
            $homeFounder = null;
            $homeExecs = [];
            foreach ($officials as $off) {
                if ((int) $off['rank_order'] === 1) {
                    $homeFounder = $off;
                } else {
                    $homeExecs[] = $off;
                }
            }
            $homeRankIcons = [1 => 'ðŸ‘‘', 2 => 'ðŸ…', 3 => 'ðŸŽ–ï¸', 4 => 'âš™ï¸', 5 => 'ðŸ›¡ï¸'];
        ?>
        <section class="mgmt-section" id="about-leadership">
            <div class="mgmt-section-head">
                <div>
                    <span class="mgmt-section-eyebrow">Management &amp; Leadership</span>
                    <h2 class="mgmt-section-title">About &amp; Official Management Team</h2>
                    <p style="color: var(--ref-slate); font-size: 0.94rem; margin-top: 0.25rem; font-style: italic;">
                        Leadership, Discipline, Excellence and Teamwork.
                    </p>
                </div>
                <a href="management.php" class="btn btn-primary" style="padding: 0.6rem 1.25rem; font-size: 0.9rem;">
                    Full Hierarchy &amp; Staff Rules &rarr;
                </a>
            </div>

            <?php if ($homeFounder): ?>
                <?php
                    $fTitle = str_replace(' and ', ' & ', preg_replace('/,\s*Corner Flag Arena$/i', '', rtrim($homeFounder['position_title'], '.')));
                    $fLines = split_lines($homeFounder['responsibilities']);
                    $fSummary = implode(' ', array_slice($fLines, 0, 2));
                ?>
                <article class="ref-founder-card">
                    <div class="ref-founder-photo-box">
                        <?php echo render_official_portrait($homeFounder['photo_path'], $homeFounder['full_name']); ?>
                    </div>
                    <div class="ref-card-info">
                        <span class="ref-rank-badge">ðŸ‘‘ RANK 01</span>
                        <h3 class="ref-official-name"><?php echo htmlspecialchars($homeFounder['full_name']); ?></h3>
                        <?php if (!empty($homeFounder['nickname'])): ?>
                            <div class="ref-official-nickname">â€œ<?php echo htmlspecialchars($homeFounder['nickname']); ?>â€</div>
                        <?php endif; ?>
                        <span class="ref-position-pill"><?php echo htmlspecialchars($fTitle); ?></span>
                        <p class="ref-official-summary"><?php echo htmlspecialchars($fSummary); ?></p>
                    </div>
                </article>
            <?php endif; ?>

            <div class="ref-exec-grid">
                <?php foreach ($homeExecs as $official): ?>
                    <?php
                        $rank = (int) $official['rank_order'];
                        $rankBadge = 'RANK ' . str_pad((string) $rank, 2, '0', STR_PAD_LEFT);
                        $icon = $homeRankIcons[$rank] ?? 'â­';
                        $shortTitle = preg_replace('/,\s*Corner Flag Arena$/i', '', rtrim($official['position_title'], '.'));
                        $oLines = split_lines($official['responsibilities']);
                        $oSummary = implode(' ', array_slice($oLines, 0, 2));
                    ?>
                    <article class="ref-exec-card">
                        <div class="ref-exec-photo-box">
                            <?php echo render_official_portrait($official['photo_path'], $official['full_name']); ?>
                        </div>
                        <div class="ref-card-info">
                            <span class="ref-rank-badge"><?php echo $icon; ?> <?php echo htmlspecialchars($rankBadge); ?></span>
                            <h3 class="ref-official-name"><?php echo htmlspecialchars($official['full_name']); ?></h3>
                            <?php if (!empty($official['nickname'])): ?>
                                <div class="ref-official-nickname">â€œ<?php echo htmlspecialchars($official['nickname']); ?>â€</div>
                            <?php endif; ?>
                            <span class="ref-position-pill"><?php echo htmlspecialchars($shortTitle); ?></span>
                            <p class="ref-official-summary"><?php echo htmlspecialchars($oSummary); ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Location Section -->
        <section class="panel" style="border-top-color: var(--primary)">
            <h2 class="panel-title">Location & Contact</h2>
            <div class="dashboard-layout" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));">
                <div>
                    <h3 style="color: var(--primary-dark); font-size: 1.25rem; margin-bottom: 0.5rem;">Where to Find Us</h3>
                    <p style="font-size: 1.05rem; font-weight: 600; color: var(--text-dark); margin-bottom: 1rem;">
                        ðŸ“ Corner Flag Arena, Badawa Layout, Kano
                    </p>
                    <p style="color: var(--text-muted); margin-bottom: 1.5rem;">
                        Our arena is conveniently located in Badawa Layout, Kano. We provide high-quality artificial turf, floodlights for night matches, and a secure environment.
                    </p>
                    <div style="display: flex; gap: 0.5rem; flex-direction: column;">
                        <div><span style="font-weight: 700; color: var(--primary-dark);">ðŸ“ž Support:</span> <span style="color: var(--text-dark);">08060398252 / 08148774505</span></div>
                        <div><span style="font-weight: 700; color: var(--primary-dark);">â° Hours:</span> <span style="color: var(--text-dark);">2:00 PM â€“ 11:00 PM Daily</span></div>
                    </div>
                </div>
                <div>
                    <div class="map-container">
                        <iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3902.9734187211153!2d8.552945275060155!3d11.976378487339175!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x11ae79efab5e7b4b%3A0x2f6460fae24fb142!2sBadawa%20Layout%2C%20Kano!5e0!3m2!1sen!2sng!4v1718500000000!5m2!1sen!2sng" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Corner Flag Arena. All rights reserved.</p>
            <p style="margin-top: 10px; font-size: 0.8rem;">
                <a href="admin_login.php" style="color: var(--accent-yellow); text-decoration: underline;">Admin Portal</a>
            </p>
        </div>
    </footer>
    <script src="assets/nav.js?v=<?php echo filemtime(__DIR__ . '/assets/nav.js'); ?>"></script>
</body>
</html>
