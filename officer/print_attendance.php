<?php
// admin/print_attendance.php
session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../models/Attendance.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Duty.php';

// Auto-update statuses
(new Attendance())->autoMarkEventAbsent();
(new Attendance())->autoMarkEventLate();
(new Duty())->autoMarkAbsent();

$type    = $_GET['type'] ?? 'event'; // 'event' or 'oic'
$filters = [
    'search'   => trim($_GET['search']   ?? ''),
    'day'      => $_GET['day']           ?? '',
    'week'     => $_GET['week']          ?? '',
    'month'    => $_GET['month']         ?? '',
    'year'     => $_GET['year']          ?? '',
    'event_id' => $_GET['event_id']      ?? '',
    'status'   => $_GET['status']        ?? '',
];

$attendanceModel = new Attendance();
$eventModel      = new Event();
$dutyModel       = new Duty();

$records    = ($type === 'oic')
    ? $attendanceModel->getOicPrintData($filters)
    : $attendanceModel->getPrintData($filters);

$events     = $eventModel->getAll();
$eventTitle = 'All Events';
if (!empty($filters['event_id'])) {
    $ev = $eventModel->findById((int)$filters['event_id']);
    if ($ev) $eventTitle = $ev['title'] . ' (' . date('M d, Y', strtotime($ev['event_date'])) . ')';
}

// Stats
$counts = ['present'=>0,'late'=>0,'absent'=>0,'excused'=>0];
foreach ($records as $r) {
    $st = $r['status'] ?? 'absent';
    if (isset($counts[$st])) $counts[$st]++;
}
$totalFines = array_sum(array_column(array_filter($records, fn($r) => ($r['fine_status']??'') === 'unpaid'), 'fine_amount') ?? [0]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Report — PITON Attendance System</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family: Arial, sans-serif; font-size: 12px; color: #111; padding: 20px; background: #f5f7fb; }

.screen-only { margin-bottom: 16px; }
.type-tabs { display:flex; gap:8px; margin-bottom:14px; }
.type-tab { padding:7px 18px; border-radius:6px; font-size:13px; font-weight:600; text-decoration:none; border:1.5px solid #0C2F63; color:#0C2F63; background:#fff; cursor:pointer; }
.type-tab.active { background:#0C2F63; color:#fff; }
.filter-form { display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; background:#fff; padding:14px; border-radius:8px; border:1px solid #dde2ef; margin-bottom:12px; }
.filter-form label { font-size:11px; font-weight:600; color:#6b7594; text-transform:uppercase; letter-spacing:.4px; display:block; margin-bottom:3px; }
.filter-form input, .filter-form select { padding:7px 10px; border:1.5px solid #dde2ef; border-radius:6px; font-size:13px; color:#1a1f2e; background:#fff; }
.btn-print  { background:#0C2F63; color:white; border:none; padding:8px 20px; cursor:pointer; border-radius:6px; font-size:13px; font-weight:600; }
.btn-back   { background:transparent; color:#0C2F63; border:1.5px solid #0C2F63; padding:7px 16px; border-radius:6px; font-size:13px; text-decoration:none; font-weight:500; }
.btn-filter { background:#1d6fd4; color:white; border:none; padding:8px 16px; border-radius:6px; font-size:13px; cursor:pointer; }

.report-wrapper { background:#fff; border-radius:10px; border:1px solid #dde2ef; padding:24px; box-shadow:0 1px 4px rgba(12,47,99,.1); }
.report-header { text-align:center; margin-bottom:16px; border-bottom:2px solid #0C2F63; padding-bottom:12px; }
.report-header h1 { font-size:20px; color:#0C2F63; font-weight:700; }
.report-header p { font-size:12px; color:#555; margin-top:4px; }

.stats-bar { display:flex; gap:16px; flex-wrap:wrap; margin-bottom:14px; padding:10px 14px; background:#f5f7fb; border-radius:6px; font-size:12px; }
.stat-item { display:flex; align-items:center; gap:5px; }
.stat-dot  { width:10px; height:10px; border-radius:50%; flex-shrink:0; }

table { width:100%; border-collapse:collapse; }
th { background:#0C2F63; color:white; padding:8px 10px; text-align:left; font-size:11px; font-weight:600; letter-spacing:.3px; }
td { padding:7px 10px; border-bottom:1px solid #dde2ef; font-size:12px; }
tr:last-child td { border-bottom:none; }
tr:nth-child(even) td { background:#f9fafb; }

.status-present { color:#166534; font-weight:700; }
.status-late    { color:#92400e; font-weight:700; }
.status-absent  { color:#991b1b; font-weight:700; }
.status-excused { color:#1e40af; font-weight:700; }

@media print {
    body { background:white; padding:8px; }
    .screen-only { display:none !important; }
    .report-wrapper { border:none; box-shadow:none; padding:0; }
    .stats-bar { border:1px solid #ddd; }
}
</style>
</head>
<body>

<!-- Screen controls -->
<div class="screen-only">
    <div style="display:flex;gap:10px;align-items:center;margin-bottom:12px;flex-wrap:wrap;">
        <a href="dashboard.php" class="btn-back">← Back to Admin</a>
        <button class="btn-print" onclick="window.print()">🖨️ Print / Save PDF</button>
    </div>

    <!-- Type selector -->
    <div class="type-tabs">
        <a href="?<?= http_build_query(array_merge($_GET, ['type'=>'event'])) ?>"
           class="type-tab <?= $type==='event'?'active':'' ?>">📅 Event Attendance</a>
        <a href="?<?= http_build_query(array_merge($_GET, ['type'=>'oic'])) ?>"
           class="type-tab <?= $type==='oic'?'active':'' ?>">🎖️ OIC Duty Attendance</a>
    </div>

    <form method="GET" class="filter-form">
        <input type="hidden" name="type" value="<?= htmlspecialchars($type) ?>">

        <?php if ($type === 'event'): ?>
        <div>
            <label>Event</label>
            <select name="event_id" style="min-width:200px;">
                <option value="">All Events</option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= $ev['id'] ?>" <?= $filters['event_id']==$ev['id']?'selected':'' ?>>
                        <?= htmlspecialchars($ev['title']) ?> (<?= date('M d, Y', strtotime($ev['event_date'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>

        <?php if ($type === 'oic'): ?>
        <div>
            <label>Week Start</label>
            <input type="date" name="week" value="<?= htmlspecialchars($filters['week']) ?>" placeholder="YYYY-MM-DD">
        </div>
        <?php endif; ?>

        <div>
            <label>Search Name / ID</label>
            <input type="text" name="search" value="<?= htmlspecialchars($filters['search']) ?>" placeholder="Name or Student ID" style="min-width:160px;">
        </div>
        <div>
            <label>Status</label>
            <select name="status">
                <option value="">All</option>
                <option value="present" <?= $filters['status']==='present'?'selected':'' ?>>Present</option>
                <option value="late"    <?= $filters['status']==='late'   ?'selected':'' ?>>Late</option>
                <option value="absent"  <?= $filters['status']==='absent' ?'selected':'' ?>>Absent</option>
                <?php if ($type === 'event'): ?>
                <option value="excused" <?= $filters['status']==='excused'?'selected':'' ?>>Excused</option>
                <?php endif; ?>
            </select>
        </div>
        <div>
            <label>Specific Day</label>
            <input type="date" name="day" value="<?= htmlspecialchars($filters['day']) ?>">
        </div>
        <div>
            <label>Month</label>
            <input type="month" name="month" value="<?= htmlspecialchars($filters['month']) ?>">
        </div>
        <div style="display:flex;gap:8px;align-items:flex-end;">
            <button type="submit" class="btn-filter">Filter</button>
            <a href="print_attendance.php?type=<?= $type ?>" class="btn-back" style="font-size:12px;">Clear</a>
        </div>
    </form>
</div>

<!-- Printable report -->
<div class="report-wrapper">
    <div class="report-header">
        <h1>PITON — <?= $type === 'oic' ? 'OIC Duty' : 'Event' ?> Attendance Report</h1>
        <p><?= $type === 'event' ? 'Event: '.htmlspecialchars($eventTitle) : 'OIC Duty Records' ?></p>
        <p>Generated: <?= date('F d, Y g:i A') ?></p>
        <?php if (!empty(array_filter($filters))): ?>
        <p style="font-size:11px;color:#777;margin-top:4px;">
            Filters: <?= implode(' | ', array_map(fn($k,$v) => $v ? "$k: $v" : '', array_keys($filters), $filters)) ?>
        </p>
        <?php endif; ?>
    </div>

    <!-- Summary stats -->
    <div class="stats-bar">
        <strong>Total: <?= count($records) ?></strong>
        <div class="stat-item"><div class="stat-dot" style="background:#22c55e;"></div>Present: <strong><?= $counts['present'] ?></strong></div>
        <div class="stat-item"><div class="stat-dot" style="background:#f59e0b;"></div>Late: <strong><?= $counts['late'] ?></strong></div>
        <div class="stat-item"><div class="stat-dot" style="background:#ef4444;"></div>Absent: <strong><?= $counts['absent'] ?></strong></div>
        <?php if ($type === 'event'): ?>
        <div class="stat-item"><div class="stat-dot" style="background:#6366f1;"></div>Excused: <strong><?= $counts['excused'] ?></strong></div>
        <?php endif; ?>
        <div class="stat-item" style="margin-left:auto;color:#991b1b;">Unpaid Fines: <strong>₱<?= number_format($totalFines, 2) ?></strong></div>
    </div>

    <?php if ($type === 'event'): ?>
    <!-- EVENT ATTENDANCE TABLE -->
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Student ID</th>
                <th>Name</th>
                <th>Year / Section</th>
                <th>Event</th>
                <th>Date</th>
                <th>Check-In</th>
                <th>Status</th>
                <th>Fine</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($records)): ?>
            <tr><td colspan="9" style="text-align:center;padding:24px;color:#6b7594;">No records found.</td></tr>
        <?php endif; ?>
        <?php foreach ($records as $i => $r): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= htmlspecialchars($r['student_id']) ?></td>
                <td><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></td>
                <td><?= htmlspecialchars($r['year_level'].' · '.$r['section']) ?></td>
                <td><?= htmlspecialchars($r['event_title']) ?></td>
                <td><?= date('M d, Y', strtotime($r['event_date'])) ?></td>
                <td><?= $r['check_in_time'] ? date('g:i A', strtotime($r['check_in_time'])) : '—' ?></td>
                <td class="status-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></td>
                <td><?= isset($r['fine_amount']) && $r['fine_amount'] > 0 ? '₱'.number_format($r['fine_amount'],2).' ('.ucfirst($r['fine_status'] ?? 'unpaid').')' : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php else: ?>
    <!-- OIC DUTY ATTENDANCE TABLE -->
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Student ID</th>
                <th>Name</th>
                <th>Year / Section</th>
                <th>Day</th>
                <th>Week</th>
                <th>Duty Time</th>
                <th>Time In</th>
                <th>Time Out</th>
                <th>Status</th>
                <th>Fine</th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($records)): ?>
            <tr><td colspan="11" style="text-align:center;padding:24px;color:#6b7594;">No OIC records found.</td></tr>
        <?php endif; ?>
        <?php foreach ($records as $i => $r): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= htmlspecialchars($r['student_id']) ?></td>
                <td><?= htmlspecialchars($r['first_name'].' '.$r['last_name']) ?></td>
                <td><?= htmlspecialchars($r['year_level'].' · '.$r['section']) ?></td>
                <td><?= htmlspecialchars($r['day_of_week']) ?></td>
                <td><?= $r['week_start'] ? date('M d', strtotime($r['week_start'])).' – '.date('M d, Y', strtotime($r['week_start'].' +6 days')) : '—' ?></td>
                <td><?= date('g:i A', strtotime($r['duty_start'])).' – '.date('g:i A', strtotime($r['duty_end'])) ?></td>
                <td><?= $r['time_in']  ? date('g:i A', strtotime($r['time_in']))  : '—' ?></td>
                <td><?= $r['time_out'] ? date('g:i A', strtotime($r['time_out'])) : '—' ?></td>
                <td class="status-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></td>
                <td><?= isset($r['fine_amount']) && $r['fine_amount'] > 0 ? '₱'.number_format($r['fine_amount'],2).' ('.ucfirst($r['fine_status']??'unpaid').')' : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

</body>
</html>
