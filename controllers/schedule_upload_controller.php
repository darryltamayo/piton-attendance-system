<?php
// controllers/schedule_upload_controller.php
// Schedule upload controller - Manual entry mode
ob_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Duty.php';

header('Content-Type: application/json');

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$db     = getDB();
$userM  = new User();

// ── Upload schedule image ─────────────────────────────────────────────────────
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

    // Save to DB as pending (empty slots - admin will set manually)
    $stmt = $db->prepare(
        "INSERT INTO schedule_uploads (user_id, image_path, extracted_data, status)
         VALUES (?, ?, ?, 'pending')"
    );
    $stmt->execute([$user['id'], $filename, json_encode([])]);
    $uploadId = $db->lastInsertId();

    ob_end_clean();
    echo json_encode([
        'success'   => true,
        'message'   => 'Schedule uploaded successfully. Waiting for admin approval.',
        'upload_id' => $uploadId,
        'slots'     => [],
        'name'      => $user['first_name'],
    ]);
    exit;
}

// ── Upload schedule image (logged-in user) ────────────────────────────────────
if ($action === 'upload_schedule_logged_in') {
    session_start();
    if (!isset($_SESSION['user'])) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Not logged in.']);
        exit;
    }

    $user = $_SESSION['user'];
    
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

    // Save to DB as pending
    $stmt = $db->prepare(
        "INSERT INTO schedule_uploads (user_id, image_path, extracted_data, status)
         VALUES (?, ?, ?, 'pending')"
    );
    $stmt->execute([$user['id'], $filename, json_encode([])]);
    $uploadId = $db->lastInsertId();

    ob_end_clean();
    echo json_encode([
        'success'   => true,
        'message'   => 'Schedule uploaded successfully. Waiting for officer approval.',
        'upload_id' => $uploadId,
    ]);
    exit;
}

// ── Admin: approve with manual entry ──────────────────────────────────────────
if ($action === 'approve_schedule_manual') {
    session_start();
    if (!isset($_SESSION['user']) || !in_array($_SESSION['user']['role'], ['admin','officer'])) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Not authorized.']);
        exit;
    }

    $uploadId  = (int)($_POST['upload_id'] ?? 0);
    $slotsJson = $_POST['slots'] ?? '[]';
    $reviewerId = $_SESSION['user']['id'];

    $upStmt = $db->prepare("SELECT * FROM schedule_uploads WHERE id=?");
    $upStmt->execute([$uploadId]);
    $upload = $upStmt->fetch();

    if (!$upload) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Upload not found.']);
        exit;
    }

    $slots = json_decode($slotsJson, true) ?? [];
    $duty  = new Duty();
    $saved = $duty->saveAvailability($upload['user_id'], $slots);

    // Mark reviewed and save manually entered slots
    $db->prepare(
        "UPDATE schedule_uploads SET status='approved', reviewed_by=?, reviewed_at=NOW(), extracted_data=? WHERE id=?"
    )->execute([$reviewerId, $slotsJson, $uploadId]);

    ob_end_clean();
    echo json_encode([
        'success' => $saved['success'],
        'message' => $saved['success'] ? 'Availability set and schedule approved successfully!' : $saved['message'],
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
