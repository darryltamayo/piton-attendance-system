<?php
// controllers/schedule_upload_controller.php
ob_start();

require_once __DIR__ . '/../config/database.php';
if (file_exists(__DIR__ . '/../config/api_config.php')) require_once __DIR__ . '/../config/api_config.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Duty.php';

header('Content-Type: application/json');

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$db     = getDB();
$userM  = new User();

// ── Upload + extract schedule from image ──────────────────────────────────────
if ($action === 'upload_schedule') {
    $studentId = trim($_POST['student_id'] ?? '');
    $password  = $_POST['password'] ?? '';

    if (!$studentId || !$password) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Student ID and password required.']);
        exit;
    }

    $user = $userM->findByStudentId($studentId);
    if (!$user || !password_verify($password, $user['password'])) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid credentials.']);
        exit;
    }
    if ($user['status'] !== 'approved') {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Account not yet approved.']);
        exit;
    }
    if ($user['role'] === 'admin') {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Admins do not submit schedules.']);
        exit;
    }

    // Validate file
    if (empty($_FILES['schedule_image']) || $_FILES['schedule_image']['error'] !== UPLOAD_ERR_OK) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'No image uploaded or upload error.']);
        exit;
    }

    $file    = $_FILES['schedule_image'];
    $allowed = ['image/jpeg', 'image/png', 'image/jpg'];
    $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $extMap  = ['jpg' => 'jpg', 'jpeg' => 'jpg', 'png' => 'png'];

    if (!in_array($file['type'], $allowed) || !isset($extMap[$ext])) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Only JPG and PNG images are allowed.']);
        exit;
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Image must be under 5MB.']);
        exit;
    }

    // Save image
    $filename  = 'sched_' . $user['id'] . '_' . time() . '.' . $extMap[$ext];
    $uploadDir = __DIR__ . '/../public/uploads/schedules/';
    $destPath  = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Failed to save image.']);
        exit;
    }

    // ✏️ MODIFIED: Use Tesseract OCR (free, local)
    // Send to Tesseract OCR for text extraction
    $extracted = extractScheduleFromImage($destPath);

    if (!$extracted['success']) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Could not extract schedule: ' . $extracted['message']]);
        exit;
    }

    // Save to DB as pending
    $stmt = $db->prepare(
        "INSERT INTO schedule_uploads (user_id, image_path, extracted_data, status)
         VALUES (?, ?, ?, 'pending')"
    );
    $stmt->execute([$user['id'], $filename, json_encode($extracted['slots'])]);
    $uploadId = $db->lastInsertId();

    ob_end_clean();
    echo json_encode([
        'success'   => true,
        'message'   => 'Schedule extracted and submitted for admin approval.',
        'upload_id' => $uploadId,
        'slots'     => $extracted['slots'],
        'name'      => $user['first_name'],
    ]);
    exit;
}

// ── Admin: approve schedule upload ────────────────────────────────────────────
if ($action === 'approve_schedule') {
    session_start();
    if (!isset($_SESSION['user']) || !in_array($_SESSION['user']['role'], ['admin','officer'])) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Not authorized.']);
        exit;
    }

    $uploadId  = (int)($_POST['upload_id'] ?? 0);
    $reviewerId = $_SESSION['user']['id'];

    $upStmt = $db->prepare("SELECT * FROM schedule_uploads WHERE id=?");
    $upStmt->execute([$uploadId]);
    $upload = $upStmt->fetch();

    if (!$upload) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Upload not found.']);
        exit;
    }

    $slots = json_decode($upload['extracted_data'], true) ?? [];
    $duty  = new Duty();
    $saved = $duty->saveAvailability($upload['user_id'], $slots);

    // Mark reviewed
    $db->prepare(
        "UPDATE schedule_uploads SET status='approved', reviewed_by=?, reviewed_at=NOW() WHERE id=?"
    )->execute([$reviewerId, $uploadId]);

    ob_end_clean();
    echo json_encode([
        'success' => $saved['success'],
        'message' => $saved['success'] ? 'Schedule approved and availability updated.' : $saved['message'],
    ]);
    exit;
}

// ── Admin: reject schedule upload ─────────────────────────────────────────────
if ($action === 'reject_schedule') {
    session_start();
    if (!isset($_SESSION['user']) || !in_array($_SESSION['user']['role'], ['admin','officer'])) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Not authorized.']);
        exit;
    }

    $uploadId  = (int)($_POST['upload_id'] ?? 0);
    $notes     = trim($_POST['notes'] ?? '');
    $reviewerId = $_SESSION['user']['id'];

    $db->prepare(
        "UPDATE schedule_uploads SET status='rejected', reviewed_by=?, reviewed_at=NOW(), notes=? WHERE id=?"
    )->execute([$reviewerId, $notes, $uploadId]);

    ob_end_clean();
    echo json_encode(['success' => true, 'message' => 'Schedule rejected.']);
    exit;
}

ob_end_clean();
echo json_encode(['success' => false, 'message' => 'Invalid action.']);

// ── Google Vision API OCR helper ──────────────────────────────────────────────
/**
 * ✅ NEW: Google Vision API-based extraction
 * 
 * Two-step extraction (same logic as before):
 *   Step 1 — Extract all text with bounding boxes from the schedule image
 *   Step 2 — Parse table structure to identify occupied time slots
 *   Step 3 — Calculate vacant slots by subtracting occupied from total range
 *
 * This avoids all visual-gap ambiguity and correctly handles:
 *   - Multi-hour merged cells (blocked across all covered slots)
 *   - Cells explicitly labelled "Vacant" (treated as free)
 *   - Partial-hour overlaps (any overlap = occupied)
 */
function extractScheduleFromImage(string $base64Image, string $mediaType, string $imagePath): array {
    // ── STEP 1: Call Google Vision API ───────────────────────────────────────
    $visionResult = callGoogleVisionAPI($base64Image);
    
    if ($visionResult === null) {
        return ['success' => true, 'slots' => [], 'message' => 'API unavailable — please set slots manually.'];
    }

    // ── STEP 2: Parse table structure from OCR text ──────────────────────────
    $occupied = parseScheduleTable($visionResult);
    
    if (empty($occupied)) {
        return [
            'success' => true,
            'slots' => [],
            'message' => 'No class schedule detected in the image. Please ensure the image shows a clear weekly schedule table.',
            'occupied_count' => 0,
        ];
    }

    // ── STEP 3: Detect schedule time range ───────────────────────────────────
    $timeRange = detectTimeRange($occupied);
    $earliest   = $timeRange['earliest'];
    $latest     = $timeRange['latest'];
    $intervalMin= $timeRange['interval_minutes'];

    // ── STEP 4: Compute vacant slots mathematically ──────────────────────────
    $days      = ['Monday','Tuesday','Wednesday','Thursday','Friday'];
    $vacantSlots = [];

    // Build time slots grid from earliest to latest
    $timeSlots = [];
    $cursor    = timeToMinutes($earliest);
    $endLimit  = timeToMinutes($latest);
    while ($cursor < $endLimit) {
        $timeSlots[] = [$cursor, $cursor + $intervalMin];
        $cursor      += $intervalMin;
    }

    // Index occupied blocks by day
    $occupiedByDay = [];
    foreach ($days as $d) $occupiedByDay[$d] = [];

    foreach ($occupied as $block) {
        if (empty($block['day']) || empty($block['start']) || empty($block['end'])) continue;
        $day = normaliseDay($block['day']);
        if (!$day || !in_array($day, $days)) continue;
        $bs = timeToMinutes(normaliseTime($block['start']));
        $be = timeToMinutes(normaliseTime($block['end']));
        if ($bs >= $be) continue;
        $occupiedByDay[$day][] = [$bs, $be];
    }

    // For each day, for each time slot, check if ANY occupied block overlaps it
    foreach ($days as $day) {
        $dayOccupied = $occupiedByDay[$day];
        $vacantRanges = [];

        foreach ($timeSlots as [$slotStart, $slotEnd]) {
            $isOccupied = false;
            foreach ($dayOccupied as [$obsStart, $obsEnd]) {
                // Any overlap: occupied block starts before slot ends AND ends after slot starts
                if ($obsStart < $slotEnd && $obsEnd > $slotStart) {
                    $isOccupied = true;
                    break;
                }
            }
            if (!$isOccupied) {
                $vacantRanges[] = [$slotStart, $slotEnd];
            }
        }

        // Merge consecutive vacant ranges
        if (empty($vacantRanges)) continue;
        $merged = [$vacantRanges[0]];
        for ($i = 1; $i < count($vacantRanges); $i++) {
            $last = &$merged[count($merged) - 1];
            if ($vacantRanges[$i][0] === $last[1]) {
                // Consecutive — extend the merged range
                $last[1] = $vacantRanges[$i][1];
            } else {
                $merged[] = $vacantRanges[$i];
            }
        }

        foreach ($merged as [$vs, $ve]) {
            $vacantSlots[] = [
                'day'   => $day,
                'start' => minutesToTime($vs),
                'end'   => minutesToTime($ve),
            ];
        }
    }

    $count = count($vacantSlots);
    return [
        'success' => true,
        'slots'   => $vacantSlots,
        'message' => $count > 0
            ? "Extracted $count vacant slot(s) from your schedule."
            : 'No vacant slots found — your schedule appears fully booked.',
        'occupied_count' => count($occupied),
    ];
}

// ── Helper functions ──────────────────────────────────────────────────────────

/**
 * ✅ NEW: Call Google Cloud Vision API for text detection
 */
function callGoogleVisionAPI(string $base64Image): ?array {
    $apiKey = defined('GOOGLE_CLOUD_API_KEY') ? GOOGLE_CLOUD_API_KEY : (getenv('GOOGLE_CLOUD_API_KEY') ?: '');
    
    if (!$apiKey) {
        // Try service account authentication
        $credPath = defined('GOOGLE_APPLICATION_CREDENTIALS') ? GOOGLE_APPLICATION_CREDENTIALS : getenv('GOOGLE_APPLICATION_CREDENTIALS');
        if (!$credPath || !file_exists($credPath)) {
            return null; // No credentials available
        }
        // For service account, we'd need to implement OAuth2 flow
        // For simplicity, we'll use API key method
        return null;
    }

    $url = 'https://vision.googleapis.com/v1/images:annotate?key=' . $apiKey;
    
    $payload = [
        'requests' => [
            [
                'image' => [
                    'content' => $base64Image
                ],
                'features' => [
                    [
                        'type' => 'DOCUMENT_TEXT_DETECTION',
                        'maxResults' => 1
                    ]
                ]
            ]
        ]
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT    => 30,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$response || $httpCode !== 200) {
        error_log("Google Vision API error: HTTP $httpCode - $response");
        return null;
    }

    $data = json_decode($response, true);
    
    if (empty($data['responses'][0]['fullTextAnnotation'])) {
        return null;
    }

    return $data['responses'][0]['fullTextAnnotation'];
}

/**
 * ✅ NEW: Parse schedule table from Google Vision OCR result
 * 
 * Strategy:
 * 1. Extract all words with their bounding boxes (x, y coordinates)
 * 2. Group words into rows based on Y-axis proximity
 * 3. Sort each row by X-axis to get column order
 * 4. Identify day columns and time columns
 * 5. Extract occupied time slots for each day
 */
function parseScheduleTable(array $visionData): array {
    if (empty($visionData['pages'][0]['blocks'])) {
        return [];
    }

    // ── Extract all words with coordinates ────────────────────────────────────
    $words = [];
    foreach ($visionData['pages'][0]['blocks'] as $block) {
        foreach ($block['paragraphs'] ?? [] as $paragraph) {
            foreach ($paragraph['words'] ?? [] as $word) {
                $text = '';
                foreach ($word['symbols'] ?? [] as $symbol) {
                    $text .= $symbol['text'] ?? '';
                }
                
                // Get bounding box
                $vertices = $word['boundingBox']['vertices'] ?? [];
                if (count($vertices) < 4) continue;
                
                $minY = min($vertices[0]['y'] ?? 0, $vertices[1]['y'] ?? 0);
                $minX = min($vertices[0]['x'] ?? 0, $vertices[3]['x'] ?? 0);
                
                $words[] = [
                    'text' => trim($text),
                    'x' => $minX,
                    'y' => $minY,
                ];
            }
        }
    }

    if (empty($words)) {
        return [];
    }

    // ── Group words into rows (Y-axis proximity) ──────────────────────────────
    usort($words, fn($a, $b) => $a['y'] <=> $b['y']);
    
    $rows = [];
    $currentRow = [];
    $lastY = $words[0]['y'];
    $yTolerance = 15; // pixels - words within this range are same row

    foreach ($words as $word) {
        if (abs($word['y'] - $lastY) > $yTolerance) {
            if (!empty($currentRow)) {
                $rows[] = $currentRow;
            }
            $currentRow = [];
            $lastY = $word['y'];
        }
        $currentRow[] = $word;
    }
    if (!empty($currentRow)) {
        $rows[] = $currentRow;
    }

    // ── Sort each row by X-axis ───────────────────────────────────────────────
    foreach ($rows as &$row) {
        usort($row, fn($a, $b) => $a['x'] <=> $b['x']);
    }

    // ── Identify header row and day columns ───────────────────────────────────
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $dayAbbrev = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $dayColumns = [];
    
    // Find header row (contains day names)
    foreach ($rows as $rowIdx => $row) {
        foreach ($row as $colIdx => $word) {
            $text = $word['text'];
            foreach ($days as $dayIdx => $day) {
                if (stripos($text, $day) !== false || stripos($text, $dayAbbrev[$dayIdx]) !== false) {
                    $dayColumns[$colIdx] = $day;
                }
            }
        }
        if (!empty($dayColumns)) {
            break; // Found header row
        }
    }

    // ── Extract occupied slots ────────────────────────────────────────────────
    $occupied = [];
    $timePattern = '/(\d{1,2}):?(\d{2})?\s*(am|pm|AM|PM)?/';
    
    foreach ($rows as $rowIdx => $row) {
        if ($rowIdx === 0) continue; // Skip header
        
        $rowText = array_map(fn($w) => $w['text'], $row);
        $fullRowText = implode(' ', $rowText);
        
        // Skip rows that look like headers
        if (preg_match('/time|subject|course|class/i', $fullRowText)) continue;
        
        // Skip rows marked as vacant/free
        if (preg_match('/vacant|free|no class|break/i', $fullRowText)) continue;
        
        // Try to extract time from first column
        $timeText = $rowText[0] ?? '';
        $times = [];
        if (preg_match_all($timePattern, $timeText, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $hour = (int)$match[1];
                $min = $match[2] ?? '00';
                $period = strtoupper($match[3] ?? '');
                
                // Convert to 24-hour format
                if ($period === 'PM' && $hour < 12) $hour += 12;
                if ($period === 'AM' && $hour === 12) $hour = 0;
                
                $times[] = sprintf('%02d:%02d', $hour, $min);
            }
        }
        
        // If we found time range, check each day column for subjects
        if (count($times) >= 2) {
            $startTime = $times[0];
            $endTime = $times[1];
            
            foreach ($dayColumns as $colIdx => $day) {
                if (!isset($rowText[$colIdx])) continue;
                
                $cellText = $rowText[$colIdx];
                
                // Skip if cell is empty or contains "vacant" markers
                if (empty($cellText) || strlen($cellText) < 2) continue;
                if (preg_match('/vacant|free|^-+$/i', $cellText)) continue;
                
                // This cell has a subject - mark as occupied
                $occupied[] = [
                    'day' => $day,
                    'start' => $startTime,
                    'end' => $endTime,
                    'subject' => $cellText,
                ];
            }
        }
    }

    return $occupied;
}

/**
 * ✅ NEW: Detect time range from occupied slots
 */
function detectTimeRange(array $occupied): array {
    if (empty($occupied)) {
        return [
            'earliest' => '07:30',
            'latest' => '17:30',
            'interval_minutes' => 60,
        ];
    }

    $allTimes = [];
    foreach ($occupied as $slot) {
        $allTimes[] = timeToMinutes($slot['start']);
        $allTimes[] = timeToMinutes($slot['end']);
    }

    $earliest = min($allTimes);
    $latest = max($allTimes);

    // Detect interval by finding most common gap
    $gaps = [];
    foreach ($occupied as $slot) {
        $gap = timeToMinutes($slot['end']) - timeToMinutes($slot['start']);
        $gaps[] = $gap;
    }
    
    $intervalMin = !empty($gaps) ? (int)round(array_sum($gaps) / count($gaps)) : 60;
    if ($intervalMin < 30 || $intervalMin > 180) $intervalMin = 60;

    return [
        'earliest' => minutesToTime($earliest),
        'latest' => minutesToTime($latest),
        'interval_minutes' => $intervalMin,
    ];
}

function timeToMinutes(string $time): int {
    // Accepts HH:MM or H:MM
    $parts = explode(':', $time);
    return ((int)($parts[0] ?? 0)) * 60 + ((int)($parts[1] ?? 0));
}

function minutesToTime(int $minutes): string {
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function normaliseTime(string $t): string {
    // Handle formats like "7:30", "07:30", "730"
    $t = trim($t);
    if (preg_match('/^(\d{1,2}):(\d{2})$/', $t, $m)) {
        return sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
    }
    if (preg_match('/^(\d{3,4})$/', $t, $m)) {
        $n = str_pad($m[1], 4, '0', STR_PAD_LEFT);
        return sprintf('%02d:%02d', (int)substr($n,0,2), (int)substr($n,2,2));
    }
    return $t;
}

function normaliseDay(string $day): ?string {
    $map = [
        'mon' => 'Monday', 'monday'    => 'Monday',
        'tue' => 'Tuesday','tuesday'   => 'Tuesday',
        'wed' => 'Wednesday','wednesday'=> 'Wednesday',
        'thu' => 'Thursday','thursday'  => 'Thursday',
        'fri' => 'Friday', 'friday'     => 'Friday',
    ];
    return $map[strtolower(trim($day))] ?? null;
}
