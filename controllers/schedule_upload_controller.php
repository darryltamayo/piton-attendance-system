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

    // Read image and encode to base64
    $imageData  = base64_encode(file_get_contents($destPath));
    $mediaType  = ($extMap[$ext] === 'png') ? 'image/png' : 'image/jpeg';

    // Send to Claude API for OCR extraction
    $extracted = extractScheduleFromImage($imageData, $mediaType);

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

// ── Claude API OCR helper ─────────────────────────────────────────────────────
/**
 * Two-step extraction:
 *   Step 1 — Ask Claude to list every OCCUPIED block (subjects, classes, labs).
 *             Explicitly-labeled "Vacant" cells are NOT occupied.
 *   Step 2 — Subtract occupied blocks from the schedule's time range
 *             to produce true vacant slots mathematically.
 *
 * This avoids all visual-gap ambiguity and correctly handles:
 *   - Multi-hour merged cells (blocked across all covered slots)
 *   - Cells explicitly labelled "Vacant" (treated as free)
 *   - Partial-hour overlaps (any overlap = occupied)
 */
function extractScheduleFromImage(string $base64Image, string $mediaType): array {
    // ── STEP 1: Extract occupied blocks ──────────────────────────────────────
    $step1Prompt = <<<PROMPT
You are a schedule parser. Look at this class schedule image carefully.

Your ONLY job right now is to list every OCCUPIED time slot — meaning every cell that contains a subject name, course code, room number, instructor name, or any class-related text.

CRITICAL RULES:
1. A cell labeled "Vacant", "FREE", "No Class", or left completely blank = NOT occupied. Do NOT include it.
2. A subject that spans multiple hours (merged cell, e.g., 3:00–6:00 PM) must be listed with its FULL start and end time covering ALL hours it spans.
3. Do NOT guess. Only report what you can clearly read.
4. Include ONLY Monday through Friday. Ignore Saturday and Sunday.

Output ONLY a JSON array of occupied blocks. No explanation, no markdown:
[
  {"day": "Monday",    "start": "07:30", "end": "09:00", "subject": "Mathematics"},
  {"day": "Monday",    "start": "10:30", "end": "12:00", "subject": "Physics Lab"},
  {"day": "Wednesday", "start": "13:00", "end": "16:00", "subject": "Engineering Drawing"}
]

Format rules:
- day: exactly one of Monday, Tuesday, Wednesday, Thursday, Friday
- start/end: HH:MM in 24-hour format
- subject: brief description of what is in the cell
- If no classes found at all, return: []
PROMPT;

    $apiKey = defined('ANTHROPIC_API_KEY') ? ANTHROPIC_API_KEY : (getenv('ANTHROPIC_API_KEY') ?: '');

    $payload1 = [
        'model'      => 'claude-sonnet-4-20250514',
        'max_tokens' => 2000,
        'messages'   => [[
            'role'    => 'user',
            'content' => [
                [
                    'type'   => 'image',
                    'source' => [
                        'type'       => 'base64',
                        'media_type' => $mediaType,
                        'data'       => $base64Image,
                    ],
                ],
                ['type' => 'text', 'text' => $step1Prompt],
            ],
        ]],
    ];

    $occupiedRaw = callClaudeApi($payload1, $apiKey);
    if ($occupiedRaw === null) {
        return ['success' => true, 'slots' => [], 'message' => 'API unavailable — please set slots manually.'];
    }

    // Parse occupied blocks
    $occupied = json_decode($occupiedRaw, true);
    if (!is_array($occupied)) {
        $occupied = [];
    }

    // ── STEP 2: Ask Claude to identify the schedule's time range ─────────────
    $step2Prompt = <<<PROMPT
Look at this class schedule image again.

What is the earliest start time and latest end time shown in the schedule?
Also, does the schedule use specific hourly time slots (like 7:30, 8:30, 9:30...) or standard hours (8:00, 9:00, 10:00...)?

Output ONLY this JSON, nothing else:
{"earliest": "07:30", "latest": "17:30", "interval_minutes": 60}

- earliest: the first time slot shown (HH:MM 24-hour)
- latest: the last time slot end time shown (HH:MM 24-hour)
- interval_minutes: the duration of each time slot in minutes (usually 60 or 90)
PROMPT;

    $payload2 = [
        'model'      => 'claude-sonnet-4-20250514',
        'max_tokens' => 200,
        'messages'   => [[
            'role'    => 'user',
            'content' => [
                [
                    'type'   => 'image',
                    'source' => [
                        'type'       => 'base64',
                        'media_type' => $mediaType,
                        'data'       => $base64Image,
                    ],
                ],
                ['type' => 'text', 'text' => $step2Prompt],
            ],
        ]],
    ];

    $rangeRaw   = callClaudeApi($payload2, $apiKey);
    $rangeData  = $rangeRaw ? (json_decode($rangeRaw, true) ?? []) : [];
    $earliest   = $rangeData['earliest']        ?? '07:30';
    $latest     = $rangeData['latest']          ?? '17:30';
    $intervalMin= (int)($rangeData['interval_minutes'] ?? 60);
    if ($intervalMin < 30 || $intervalMin > 180) $intervalMin = 60;

    // ── STEP 3: Compute vacant slots mathematically ───────────────────────────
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

function callClaudeApi(array $payload, string $apiKey): ?string {
    if (!$apiKey) return null;

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-api-key: ' . $apiKey,
            'anthropic-version: 2023-06-01',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT    => 45,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$response || $httpCode !== 200) return null;

    $data = json_decode($response, true);
    $text = $data['content'][0]['text'] ?? '';

    // Strip markdown fences if present
    $text = preg_replace('/```[a-zA-Z]*\s*/', '', $text);
    $text = trim($text);

    return $text ?: null;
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
