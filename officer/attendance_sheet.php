<?php
// officer/attendance_sheet.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../models/Attendance.php';

// Auto-update handled via JS in footer (auto_update_controller.php)
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../config/database.php';

$attendanceModel = new Attendance();
$eventModel = new Event();

// Handle status update
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['attendance_id'])) {
    $id      = (int)$_POST['attendance_id'];
    $status  = $_POST['status'] ?? '';
    $allowed = ['present','late','absent','excused','no_timeout'];
    if (in_array($status, $allowed)) {
        $db  = getDB();
        $rec = $attendanceModel->findById($id);
        if ($rec) {
            $attendanceModel->updateStatus($id, $status, $_SESSION['user']['id']);
            require_once __DIR__ . '/../models/Fine.php';
            $fineModel = new Fine();
            if ($status === 'excused') {
                $db->prepare("DELETE FROM fines WHERE event_attendance_id = ?")->execute([$id]);
                $attendanceModel->markFineGenerated($id);
            } elseif ($status === 'no_timeout' && !$rec['fine_generated']) {
                $fineModel->generate($rec['user_id'], $id, 'event_no_timeout');
                $attendanceModel->markFineGenerated($id);
            } elseif (in_array($status, ['late','absent']) && !$rec['fine_generated']) {
                $fineModel->generate($rec['user_id'], $id, 'event_' . $status);
                $attendanceModel->markFineGenerated($id);
            } elseif ($status === 'present') {
                $db->prepare("DELETE FROM fines WHERE event_attendance_id = ?")->execute([$id]);
            }
        }
        $message = 'Status updated.';
    }
}

$filters = [
    'search'   => trim($_GET['search'] ?? ''),
    'status'   => $_GET['status'] ?? '',
    'day'      => $_GET['day'] ?? '',
    'week'     => $_GET['week'] ?? '',
    'month'    => $_GET['month'] ?? '',
    'year'     => $_GET['year'] ?? '',
    'event_id' => $_GET['event_id'] ?? '',
];

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page - 1) * $limit;

// ── CSV Download ─────────────────────────────────────────────────────────────
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    $allRecords = $attendanceModel->getPaginatedFiltered($filters, 0, 999999); // Get all matching records
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_sheet_' . date('Y-m-d_His') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV Headers
    fputcsv($output, ['Date', 'Event', 'Student ID', 'Name', 'Year & Section', 'Check-in Time', 'Status', 'Fine Amount', 'Fine Status']);
    
    // CSV Data
    foreach ($allRecords as $r) {
        fputcsv($output, [
            date('M d, Y', strtotime($r['event_date'])),
            $r['event_title'],
            $r['student_id'],
            $r['first_name'] . ' ' . $r['last_name'],
            $r['year_level'] . ' - ' . $r['section'],
            $r['check_in_time'] ? date('g:i A', strtotime($r['check_in_time'])) : '—',
            ucfirst($r['status']),
            isset($r['fine_amount']) && $r['fine_amount'] > 0 ? '₱' . number_format($r['fine_amount'], 2) : '—',
            isset($r['fine_status']) ? ucfirst($r['fine_status']) : '—'
        ]);
    }
    
    fclose($output);
    exit;
}

$records = $attendanceModel->getPaginatedFiltered($filters, $offset, $limit);
$total   = $attendanceModel->countFiltered($filters);
$pages   = (int)ceil($total / $limit);

$events = $eventModel->getAll();

$pageTitle = 'Attendance Sheet';
$baseUrl = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Sheet — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Attendance Sheet</h1>
            <div style="display:flex;gap:8px;">
                <a href="print_attendance.php?<?= http_build_query($filters) ?>" class="btn btn-print-view" target="_blank">🖨️ Print View</a>
                <a href="?<?= http_build_query(array_merge($filters, ['download' => 'csv'])) ?>" class="btn btn-success">📥 Download CSV</a>
            </div>
        </div>
        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

        <form method="GET" class="filter-bar filter-bar-wrap">
            <input type="text" name="search" placeholder="Search by ID or name..." value="<?= htmlspecialchars($filters['search']) ?>">
            <select name="event_id">
                <option value="">All Events</option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= $ev['id'] ?>" <?= $filters['event_id'] == $ev['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($ev['title']) ?> (<?= date('M d', strtotime($ev['event_date'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="day" value="<?= htmlspecialchars($filters['day']) ?>" title="Filter by specific day">
            <input type="month" name="month" value="<?= htmlspecialchars($filters['month']) ?>" title="Filter by month">
            <input type="number" name="year" placeholder="Year" min="2020" max="2099" value="<?= htmlspecialchars($filters['year']) ?>">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="attendance_sheet.php" class="btn btn-outline">Clear</a>
        </form>

        <div class="card">
            <div class="table-info">Showing <?= count($records) ?> of <?= $total ?> record(s)</div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Event</th><th>Date</th><th>Student ID</th><th>Name</th>
                        <th>Year</th><th>Section</th><th>Time In</th><th>Time Out</th>
                        <th>Status</th><th>Fine</th><th>Change Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($records as $r): ?>
                    <tr>
                        <td><?= htmlspecialchars($r['event_title']) ?></td>
                        <td><?= date('M d, Y', strtotime($r['event_date'])) ?></td>
                        <td><?= htmlspecialchars($r['student_id']) ?></td>
                        <td><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                        <td><?= htmlspecialchars($r['year_level']) ?></td>
                        <td><?= htmlspecialchars($r['section']) ?></td>
                        <td><?= $r['check_in_time'] ? date('g:i A', strtotime($r['check_in_time'])) : '—' ?></td>
                        <td>
                            <?php if (!empty($r['check_out_time'])): ?>
                                <?= date('g:i A', strtotime($r['check_out_time'])) ?>
                            <?php elseif ($r['status'] === 'no_timeout'): ?>
                                <span style="color:#dc2626;font-size:11px;font-weight:600;">⛔ Missed</span>
                            <?php else: ?>
                                <span style="color:var(--text-muted);">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?= $r['status'] === 'no_timeout' ? 'absent' : $r['status'] ?>">
                                <?= $r['status'] === 'no_timeout' ? '⛔ No Timeout' : ucfirst($r['status']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($r['fine_amount']): ?>
                                <span class="badge badge-<?= $r['fine_status'] ?>">₱<?= number_format($r['fine_amount'],2) ?></span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" style="display:flex;gap:4px;">
                                <input type="hidden" name="attendance_id" value="<?= $r['id'] ?>">
                                <?php $qs = http_build_query(array_merge($filters, ['page'=>$page])); ?>
                                <input type="hidden" name="_redirect" value="attendance_sheet.php?<?= htmlspecialchars($qs) ?>">
                                <select name="status">
                                    <?php foreach (['present','late','absent','excused','no_timeout'] as $st): ?>
                                        <option value="<?= $st ?>" <?= $r['status']===$st?'selected':'' ?>>
                                            <?= $st === 'no_timeout' ? '⛔ No Timeout' : ucfirst($st) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-sm btn-primary">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($pages > 1): ?>
            <div class="pagination">
                <?php
                $qs = http_build_query(array_merge($filters, ['page' => $page - 1]));
                $qsNext = http_build_query(array_merge($filters, ['page' => $page + 1]));
                ?>
                <?php if ($page > 1): ?>
                    <a href="?<?= $qs ?>" class="btn btn-outline">← Previous</a>
                <?php endif; ?>
                <span>Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="?<?= $qsNext ?>" class="btn btn-outline">Next →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<script>
// Background auto-update: marks absent/late, generates fines
fetch('../controllers/auto_update_controller.php', {method:'POST',cache:'no-store'}).catch(()=>{});
</script>
<?php include '../views/footer.php'; ?>
