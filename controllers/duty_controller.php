<?php
// controllers/duty_controller.php
ob_start();

require_once __DIR__ . '/../models/Duty.php';
require_once __DIR__ . '/../models/User.php';

header('Content-Type: application/json');

$action = $_POST['action'] ?? '';
$duty   = new Duty();
$userM  = new User();

// ── OIC Check-in ──────────────────────────────────────────────────────────────
if ($action === 'oic_checkin') {
    $studentId  = trim($_POST['student_id'] ?? '');
    $password   = $_POST['password']        ?? '';
    $scheduleId = (int)($_POST['schedule_id'] ?? 0);

    if (!$studentId || !$password || !$scheduleId) {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'All fields are required.']); exit;
    }

    $user = $userM->findByStudentId($studentId);
    if (!$user || !password_verify($password, $user['password'])) {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'Invalid Student ID or password.']); exit;
    }
    if ($user['status'] !== 'approved') {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'Account not yet approved.']); exit;
    }

    // Auto-mark absent for overdue slots first
    $duty->autoMarkAbsent();

    $today    = $duty->getTodayScheduleByDay();
    $allToday = $duty->getTodayAllSchedules();

    // Find matching schedule
    $matchedSchedule = null;
    foreach ($allToday as $s) {
        if ($s['id'] == $scheduleId && $s['user_id'] == $user['id']) {
            $matchedSchedule = $s; break;
        }
    }

    if (!$matchedSchedule) {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'You are not the assigned OIC for this slot.']); exit;
    }

    $result = $duty->checkInDuty($scheduleId, $user['id']);
    ob_end_clean(); echo json_encode($result); exit;
}

// ── OIC Check-out ─────────────────────────────────────────────────────────────
if ($action === 'oic_checkout') {
    $studentId  = trim($_POST['student_id'] ?? '');
    $password   = $_POST['password']        ?? '';
    $scheduleId = (int)($_POST['schedule_id'] ?? 0);

    if (!$studentId || !$password || !$scheduleId) {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'All fields are required.']); exit;
    }

    $user = $userM->findByStudentId($studentId);
    if (!$user || !password_verify($password, $user['password'])) {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'Invalid credentials.']); exit;
    }

    $result = $duty->checkOutDuty($scheduleId, $user['id']);
    ob_end_clean(); echo json_encode($result); exit;
}

// ── Save Availability ─────────────────────────────────────────────────────────
if ($action === 'save_availability') {
    $studentId = trim($_POST['student_id'] ?? '');
    $password  = $_POST['password']        ?? '';
    $slots     = $_POST['slots']           ?? [];

    if (!$studentId || !$password) {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'Student ID and password are required.']); exit;
    }

    $user = $userM->findByStudentId($studentId);
    if (!$user || !password_verify($password, $user['password'])) {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'Invalid Student ID or password.']); exit;
    }
    if ($user['status'] !== 'approved') {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'Account not yet approved.']); exit;
    }
    if ($user['role'] === 'admin') {
        ob_end_clean(); echo json_encode(['success'=>false,'message'=>'Admins do not set OIC availability.']); exit;
    }

    if (is_string($slots)) $slots = json_decode($slots, true) ?? [];

    $result = $duty->saveAvailability($user['id'], $slots);
    ob_end_clean(); echo json_encode(array_merge($result, ['name'=>$user['first_name']])); exit;
}

ob_end_clean();
echo json_encode(['success'=>false,'message'=>'Invalid action.']);
