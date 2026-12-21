<?php
require_once 'config/security.php';
session_start();
send_security_headers();

require_once 'config/db.php';
require_once 'config/management_helper.php';

$officials = $pdo->query("SELECT * FROM management_officials ORDER BY rank_order ASC")->fetchAll();
$rules     = $pdo->query("SELECT * FROM staff_rules ORDER BY sort_order ASC")->fetchAll();

$founder = null;
$executives = [];
$byRank = [];
foreach ($officials as $off) {
    $rank = (int) $off['rank_order'];
    $byRank[$rank] = $off;
    if ($rank === 1) {
        $founder = $off;
    } else {
        $executives[] = $off;
    }
}

$rankIcons = [
    1 => 'ðŸ‘‘',
    2 => 'ðŸ…',
    3 => 'ðŸŽ–ï¸',
    4 => 'âš™ï¸',
    5 => 'ðŸ›¡ï¸',
];

$ruleIcons = [
    'A' => 'ðŸ§¹',
    'B' => 'âš–ï¸',
    'C' => 'â±ï¸',
    'D' => 'ðŸ¤',
    'E' => 'ðŸ›¡ï¸',
    'F' => 'ðŸ“‹',
];

function format_short_title(string $title): string {
    $clean = rtrim($title, '.');
    return preg_replace('/,\s*Corner Flag Arena$/i', '', $clean);
}

function format_card_summary(?string $responsibilities): string {
    $lines = split_lines($responsibilities);
    if (empty($lines)) {
        return '';
    }
    return implode(' ', array_slice($lines, 0, 2));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Management &amp; Leadership - Corner Flag Arena</title>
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
                <li><a href="management.php" class="active">Management</a></li>
                <li><a href="#rules">Rules</a></li>
                <?php if (isset($_SESSION['user_id'])): ?>
                    <li><a href="dashboard.php">Dashboard</a></li>
                    <li><a href="profile.php">Profile</a></li>
                    <li><a href="logout.php">Logout</a></li>
                <?php else: ?>
                    <li><a href="login.php">Login</a></li>
                    <li><a href="register.php" class="btn-accent">Register</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </header>

    <!-- Stadium Hero Banner -->
    <section class="mgmt-ref-hero">
        <div class="mgmt-ref-hero-inner">
            <h1>MANAGEMENT &amp; LEADERSHIP</h1>
            <div class="mgmt-ref-subtitle-wrap">
                <span class="mgmt-ref-subtitle-line"></span>
                <p class="mgmt-ref-subtitle">Leadership, Discipline, Excellence and Teamwork.</p>
                <span class="mgmt-ref-subtitle-line"></span>
            </div>
        </div>
        <svg class="mgmt-hero-wave" viewBox="0 0 1440 70" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M0,45 Q720,-15 1440,45 L1440,70 L0,70 Z" fill="#19c37d" opacity="0.85"/>
            <path d="M0,53 Q720,-5 1440,53 L1440,70 L0,70 Z" fill="#ffffff"/>
        </svg>
    </section>

    <main class="mgmt-ref-wrap">
        <!-- Prominent Founder Card (Rank 01) -->
        <?php if ($founder): ?>
            <?php
                $fTitle = str_replace(' and ', ' & ', format_short_title($founder['position_title']));
                $fSummary = format_card_summary($founder['responsibilities']);
            ?>
            <article class="ref-founder-card">
                <div class="ref-founder-photo-box">
                    <?php echo render_official_portrait($founder['photo_path'], $founder['full_name']); ?>
                </div>
                <div class="ref-card-info">
                    <span class="ref-rank-badge">ðŸ‘‘ RANK 01</span>
                    <h2 class="ref-official-name"><?php echo htmlspecialchars($founder['full_name']); ?></h2>
                    <?php if (!empty($founder['nickname'])): ?>
                        <div class="ref-official-nickname">â€œ<?php echo htmlspecialchars($founder['nickname']); ?>â€</div>
                    <?php endif; ?>
                    <span class="ref-position-pill"><?php echo htmlspecialchars($fTitle); ?></span>
                    <p class="ref-official-summary"><?php echo htmlspecialchars($fSummary); ?></p>
                </div>
            </article>
        <?php endif; ?>

        <!-- 2x2 Grid for Ranks 02 - 05 -->
        <div class="ref-exec-grid">
            <?php foreach ($executives as $official): ?>
                <?php
                    $rank = (int) $official['rank_order'];
                    $rankBadge = 'RANK ' . str_pad((string) $rank, 2, '0', STR_PAD_LEFT);
                    $icon = $rankIcons[$rank] ?? 'â­';
                    $shortTitle = format_short_title($official['position_title']);
                    $summary = format_card_summary($official['responsibilities']);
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
                        <p class="ref-official-summary"><?php echo htmlspecialchars($summary); ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <!-- Bottom Club Tagline Banner -->
        <div class="ref-arena-banner">
            <div class="ref-arena-banner-ball" aria-hidden="true">âš½</div>
            <div>
                <h3>CORNER FLAG ARENA</h3>
                <p>A Well Managed Arena for a Better Sporting Experience</p>
            </div>
        </div>

        <!-- Official Management Hierarchy -->
        <section class="mgmt-section">
            <div class="mgmt-section-head">
                <div>
                    <span class="mgmt-section-eyebrow">Chain of Command</span>
                    <h2 class="mgmt-section-title">Official Management Hierarchy</h2>
                </div>
            </div>

            <div class="org-chart">
                <?php if (isset($byRank[1])): $r = $byRank[1]; ?>
                    <div class="org-tier">
                        <div class="org-node founder-node">
                            <div class="org-rank-num">1</div>
                            <div class="org-node-info">
                                <strong><?php echo htmlspecialchars($r['full_name']); ?><?php echo !empty($r['nickname']) ? ' (' . htmlspecialchars($r['nickname']) . ')' : ''; ?></strong>
                                <span><?php echo htmlspecialchars(format_short_title($r['position_title'])); ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="org-connector-v"></div>
                <?php endif; ?>

                <?php if (isset($byRank[2])): $r = $byRank[2]; ?>
                    <div class="org-tier">
                        <div class="org-node">
                            <div class="org-rank-num">2</div>
                            <div class="org-node-info">
                                <strong><?php echo htmlspecialchars($r['full_name']); ?><?php echo !empty($r['nickname']) ? ' (' . htmlspecialchars($r['nickname']) . ')' : ''; ?></strong>
                                <span><?php echo htmlspecialchars(format_short_title($r['position_title'])); ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="org-connector-v"></div>
                <?php endif; ?>

                <?php if (isset($byRank[3])): $r = $byRank[3]; ?>
                    <div class="org-tier">
                        <div class="org-node">
                            <div class="org-rank-num">3</div>
                            <div class="org-node-info">
                                <strong><?php echo htmlspecialchars($r['full_name']); ?><?php echo !empty($r['nickname']) ? ' (' . htmlspecialchars($r['nickname']) . ')' : ''; ?></strong>
                                <span><?php echo htmlspecialchars(format_short_title($r['position_title'])); ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="org-connector-v"></div>
                <?php endif; ?>

                <div class="org-tier-split">
                    <?php if (isset($byRank[4])): $r = $byRank[4]; ?>
                        <div class="org-branch-node">
                            <div class="org-node">
                                <div class="org-rank-num">4</div>
                                <div class="org-node-info">
                                    <strong><?php echo htmlspecialchars($r['full_name']); ?><?php echo !empty($r['nickname']) ? ' (' . htmlspecialchars($r['nickname']) . ')' : ''; ?></strong>
                                    <span><?php echo htmlspecialchars(format_short_title($r['position_title'])); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($byRank[5])): $r = $byRank[5]; ?>
                        <div class="org-branch-node">
                            <div class="org-node">
                                <div class="org-rank-num">5</div>
                                <div class="org-node-info">
                                    <strong><?php echo htmlspecialchars($r['full_name']); ?><?php echo !empty($r['nickname']) ? ' (' . htmlspecialchars($r['nickname']) . ')' : ''; ?></strong>
                                    <span><?php echo htmlspecialchars(format_short_title($r['position_title'])); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="org-connector-v"></div>

                <div class="org-tier">
                    <div class="org-node staff-node">
                        <div class="org-rank-num">6</div>
                        <div class="org-node-info">
                            <strong>Arena Attendants and Other Staff</strong>
                            <span>Pitch Care, Facility Cleanliness &amp; Matchday Support</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Official Staff Rules and Regulations -->
        <section class="mgmt-section" id="rules">
            <div class="mgmt-section-head">
                <div>
                    <span class="mgmt-section-eyebrow">Standards &amp; Conduct</span>
                    <h2 class="mgmt-section-title">CORNER FLAG ARENA â€” OFFICIAL STAFF RULES AND REGULATIONS</h2>
                </div>
            </div>

            <div class="rules-grid">
                <?php foreach ($rules as $rule): ?>
                    <?php
                        $code = $rule['section_code'];
                        $icon = $ruleIcons[$code] ?? 'ðŸ“Œ';
                        $policyItems = split_lines($rule['rules_text']);
                    ?>
                    <article class="rule-card">
                        <div class="rule-card-head">
                            <div class="rule-icon-box" aria-hidden="true"><?php echo $icon; ?></div>
                            <div>
                                <span class="rule-code-tag">Section <?php echo htmlspecialchars($code); ?></span>
                                <h3><?php echo htmlspecialchars($rule['section_title']); ?></h3>
                            </div>
                        </div>
                        <ul class="responsibilities-list">
                            <?php foreach ($policyItems as $policy): ?>
                                <li><?php echo htmlspecialchars($policy); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <footer>
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Corner Flag Arena. All rights reserved.</p>
            <p style="margin-top: 10px; font-size: 0.8rem;">
                <a href="management.php" style="color: var(--primary-light); text-decoration: underline; margin-right: 12px;">Management &amp; Staff Rules</a>
                <a href="admin_login.php" style="color: var(--accent-yellow); text-decoration: underline;">Admin Portal</a>
            </p>
        </div>
    </footer>
    <script src="assets/nav.js?v=<?php echo filemtime(__DIR__ . '/assets/nav.js'); ?>"></script>
</body>
</html>
