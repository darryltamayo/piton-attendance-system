<?php
// controllers/attendance_controller.php
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../models/Attendance.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Fine.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$action = $_POST['action'] ?? '';

// ── Event check-in ────────────────────────────────────────────────────────────
if ($action === 'checkin') {
    $studentId = trim($_POST['student_id'] ?? '');
    $password  = $_POST['password']        ?? '';
    $eventId   = (int)($_POST['event_id']  ?? 0);

    if (!$studentId || !$password || !$eventId) {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'All fields are required.']);
        exit;
    }

    $userModel = new User();
    $user      = $userModel->findByStudentId($studentId);

    if (!$user || !password_verify($password, $user['password'])) {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Invalid Student ID or password.']);
        exit;
    }
    if ($user['status'] !== 'approved') {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Account not yet approved.']);
        exit;
    }
    if ($user['role'] === 'admin') {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Admins are not included in attendance records.']);
        exit;
    }

    $attendance = new Attendance();

    // Auto-correct any existing late statuses before recording new check-in
    $attendance->autoMarkEventLate();

    // checkIn handles status detection AND fine generation internally
    $result = $attendance->checkIn($eventId, $user['id']);

    ob_end_clean();
    echo json_encode($result);
    exit;
}

// ── Update attendance status (officer/admin) ──────────────────────────────────
if ($action === 'update_status') {
    session_start();
    if (!isset($_SESSION['user']) || !in_array($_SESSION['user']['role'], ['admin','officer'])) {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Unauthorized.']);
        exit;
    }

    $attendanceId = (int)($_POST['attendance_id'] ?? 0);
    $status       = $_POST['status'] ?? '';
    $allowed      = ['present','late','absent','excused'];

    if (!in_array($status, $allowed)) {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Invalid status.']);
        exit;
    }

    $attendance = new Attendance();
    $record     = $attendance->findById($attendanceId);
    if (!$record) {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Record not found.']);
        exit;
    }

    $attendance->updateStatus($attendanceId, $status, $_SESSION['user']['id']);

    $fine = new Fine();
    if ($status === 'excused') {
        // Remove any existing fine for this record
        $db = getDB();
        $db->prepare("DELETE FROM fines WHERE event_attendance_id=?")->execute([$attendanceId]);
        $attendance->markFineGenerated($attendanceId);
    } elseif (in_array($status, ['late','absent']) && !$record['fine_generated']) {
        $fine->generate($record['user_id'], $attendanceId, 'event_'.$status);
        $attendance->markFineGenerated($attendanceId);
    } elseif ($status === 'present') {
        // Remove any fine if manually corrected to present
        $db = getDB();
        $db->prepare("DELETE FROM fines WHERE event_attendance_id=?")->execute([$attendanceId]);
        $attendance->markFineGenerated($attendanceId);
    }

    ob_end_clean();
    echo json_encode(['success'=>true]);
    exit;
}


// ── Event Time-Out ────────────────────────────────────────────────────────────
if ($action === 'checkout') {
    $studentId = trim($_POST['student_id'] ?? '');
    $password  = $_POST['password']        ?? '';
    $eventId   = (int)($_POST['event_id']  ?? 0);

    if (!$studentId || !$password || !$eventId) {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'All fields are required.']);
        exit;
    }

    $userModel = new User();
    $user      = $userModel->findByStudentId($studentId);

    if (!$user || !password_verify($password, $user['password'])) {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Invalid Student ID or password.']);
        exit;
    }
    if ($user['status'] !== 'approved') {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Account not yet approved.']);
        exit;
    }
    if ($user['role'] === 'admin') {
        ob_end_clean();
        echo json_encode(['success'=>false,'message'=>'Admins are not included in attendance records.']);
        exit;
    }

    $attendance = new Attendance();
    $result     = $attendance->checkOut($eventId, $user['id']);

    ob_end_clean();
    echo json_encode($result);
    exit;
}

ob_end_clean();
echo json_encode(['success'=>false,'message'=>'Invalid action.']);
