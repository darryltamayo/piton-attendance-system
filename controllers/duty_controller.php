<?php
// controllers/duty_controller.php
ob_start();

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Duty.php';

header('Content-Type: application/json');

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$dutyModel = new Duty();

// ── Save availability (logged-in user) ────────────────────────────────────────
if ($action === 'save_availability_logged_in') {
    if (!isset($_SESSION['user'])) {
        ob_end_clean();
        echo json_encode(['success' => false, 'message' => 'Not logged in.']);
        exit;
    }

    $userId = $_SESSION['user']['id'];
    $slotsJson = $_POST['slots'] ?? '[]';
    $slots = json_decode($slotsJson, true) ?? [];

    $result = $dutyModel->saveAvailability($userId, $slots);

    ob_end_clean();
    echo json_encode($result);
    exit;
}

ob_end_clean();
echo json_encode(['success' => false, 'message' => 'Invalid action.']);
