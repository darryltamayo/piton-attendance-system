<?php
// controllers/auto_update_controller.php
// Called on page load to auto-mark absent/late and generate fines.
// Safe to call multiple times — all operations are idempotent.

ob_start();
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/../models/Attendance.php';
require_once __DIR__ . '/../models/Duty.php';
require_once __DIR__ . '/../models/Fine.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

try {
    $attendance = new Attendance();
    $duty       = new Duty();

    $absentWindow = $duty->getAbsentWindow(); // from system_settings

    $eventAbsent  = $attendance->autoMarkEventAbsent($absentWindow);
    $eventLate    = $attendance->autoMarkEventLate();
    $oicAbsent    = $duty->autoMarkAbsent();
    $noTimeout    = $attendance->autoMarkNoTimeout(); // detect missed time-outs

    ob_end_clean();
    echo json_encode([
        'success'      => true,
        'event_absent' => $eventAbsent,
        'event_late'   => $eventLate,
        'oic_absent'   => $oicAbsent,
        'no_timeout'   => $noTimeout,
    ]);
} catch (Throwable $e) {
    ob_end_clean();
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
}
