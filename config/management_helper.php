<?php
/**
 * management_helper.php — Shared helpers for Management, Rules, Duties, and Daily Inspections.
 */

/**
 * Returns the 10 official daily cleanliness & facility inspection items.
 */
function get_daily_inspection_template(): array {
    return [
        ['order' => 1,  'key' => 'pitch_cleanliness',         'label' => 'Football pitch cleanliness'],
        ['order' => 2,  'key' => 'toilet_cleanliness',        'label' => 'Toilet cleanliness'],
        ['order' => 3,  'key' => 'changing_room_cleanliness', 'label' => 'Changing-room cleanliness'],
        ['order' => 4,  'key' => 'waste_disposal',            'label' => 'Waste disposal'],
        ['order' => 5,  'key' => 'seating_area_cleanliness',  'label' => 'Seating-area cleanliness'],
        ['order' => 6,  'key' => 'equipment_arrangement',     'label' => 'Football equipment arrangement'],
        ['order' => 7,  'key' => 'environmental_condition',   'label' => 'General environmental condition'],
        ['order' => 8,  'key' => 'staff_attendance',          'label' => 'Staff attendance'],
        ['order' => 9,  'key' => 'facility_maintenance',      'label' => 'Facility maintenance'],
        ['order' => 10, 'key' => 'end_of_day_inspection',     'label' => 'End-of-day inspection'],
    ];
}

/**
 * Ensures all 10 daily inspection rows exist for a given YYYY-MM-DD date and returns them ordered.
 */
function ensure_daily_inspection_rows(PDO $pdo, string $date): array {
    $template = get_daily_inspection_template();
    $insertStmt = $pdo->prepare(
        "INSERT IGNORE INTO daily_inspections (inspection_date, item_key, item_order, item_label, status)
         VALUES (?, ?, ?, ?, 'Pending')"
    );
    foreach ($template as $item) {
        $insertStmt->execute([$date, $item['key'], $item['order'], $item['label']]);
    }

    $selectStmt = $pdo->prepare(
        "SELECT * FROM daily_inspections WHERE inspection_date = ? ORDER BY item_order ASC"
    );
    $selectStmt->execute([$date]);
    return $selectStmt->fetchAll();
}

/**
 * Splits newline-separated text into clean trimmed bullet items.
 */
function split_lines(?string $text): array {
    if ($text === null || trim($text) === '') {
        return [];
    }
    $lines = preg_split('/\r\n|\r|\n/', $text);
    $clean = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed !== '') {
            $clean[] = $trimmed;
        }
    }
    return $clean;
}

/**
 * Renders an official portrait img or an elegant neutral SVG placeholder portrait.
 */
function render_official_portrait(?string $photoPath, string $fullName): string {
    $safeName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
    if (!empty($photoPath) && file_exists(__DIR__ . '/../' . $photoPath)) {
        $safePath = htmlspecialchars($photoPath, ENT_QUOTES, 'UTF-8');
        return '<img src="' . $safePath . '" alt="' . $safeName . '" class="official-photo">';
    }

    // Neutral silhouette placeholder portrait (no invented real-person faces)
    return '<div class="official-photo-placeholder" role="img" aria-label="Portrait placeholder for ' . $safeName . '">'
         . '<svg viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
         . '<circle cx="60" cy="44" r="22" fill="currentColor" opacity="0.28"/>'
         . '<path d="M22 106c0-20.987 17.013-34 38-34s38 13.013 38 34" fill="currentColor" opacity="0.22"/>'
         . '</svg>'
         . '<span class="placeholder-caption">Official Portrait Pending</span>'
         . '</div>';
}
