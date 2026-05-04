<?php
// admin/attendance_sheet.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/Attendance.php';

// Auto-update handled via JS in footer (auto_update_controller.php)
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../config/database.php';

$attendanceModel = new Attendance();
$eventModel      = new Event();
$db              = getDB();

// ── Handle inline status update ──────────────────────────────────────────────
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['attendance_id'])) {
    $id      = (int)$_POST['attendance_id'];
    $status  = $_POST['status'] ?? '';
    $allowed = ['present', 'late', 'absent', 'excused', 'no_timeout'];
    if (in_array($status, $allowed)) {
        $rec = $attendanceModel->findById($id);
        if ($rec) {
            $attendanceModel->updateStatus($id, $status, $_SESSION['user']['id']);
            // Excused → delete any existing fine
            if ($status === 'excused') {
                $db->prepare("DELETE FROM fines WHERE event_attendance_id = ?")->execute([$id]);
            }
            // Late / absent and fine not yet generated → generate fine
            if (in_array($status, ['late', 'absent']) && !$rec['fine_generated']) {
                require_once __DIR__ . '/../models/Fine.php';
                $fineModel = new Fine();
                $fineModel->generate($rec['user_id'], $id, 'event_'.$status);
                $attendanceModel->markFineGenerated($id);
            } elseif ($status === 'no_timeout' && !$rec['fine_generated']) {
                require_once __DIR__ . '/../models/Fine.php';
                $fineModel = new Fine();
                $fineModel->generate($rec['user_id'], $id, 'event_no_timeout');
                $attendanceModel->markFineGenerated($id);
            }
        }
        $message = 'Attendance status updated.';
    }
}

// ── Filters: default "day" to yesterday if nothing set ───────────────────────
$yesterday = date('Y-m-d', strtotime('-1 day'));

$filters = [
    'search'   => trim($_GET['search'] ?? ''),
    'event_id' => $_GET['event_id'] ?? '',
    'status'   => $_GET['status'] ?? '',
    'day'      => $_GET['day']   ?? '',
    'week'     => $_GET['week']  ?? '',
    'month'    => $_GET['month'] ?? '',
    'year'     => $_GET['year']  ?? '',
];

// Apply default only when no filter is explicitly set at all
$noFilterSet = ($filters['day'] === '' && $filters['month'] === '' && $filters['year'] === ''
             && $filters['event_id'] === '' && $filters['search'] === '' && $filters['status'] === '');
if ($noFilterSet) {
    $filters['day'] = $yesterday;
}

// ── Pagination ───────────────────────────────────────────────────────────────
$limit  = 20;
$page   = max(1, (int)($_GET['page'] ?? 1));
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
$pages   = max(1, (int)ceil($total / $limit));

// Clamp page
if ($page > $pages) { $page = $pages; $offset = ($page - 1) * $limit; }

$events   = $eventModel->getAll();
$statuses = ['present', 'late', 'absent', 'excused', 'no_timeout'];

$pageTitle = 'Attendance Sheet';
$baseUrl   = '../';

// Build base query string for pagination links (preserve all GET params except page)
function buildQS(array $filters, int $page): string {
    return http_build_query(array_merge($filters, ['page' => $page]));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Sheet — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
<style>
.sheet-toolbar {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 16px 20px;
    margin-bottom: 18px;
    box-shadow: var(--shadow);
}
.sheet-toolbar form {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: flex-end;
}
.sheet-toolbar .field { display: flex; flex-direction: column; gap: 4px; }
.sheet-toolbar label  { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; color: var(--text-muted); }
.sheet-toolbar input, .sheet-toolbar select { padding: 7px 10px; border: 1.5px solid var(--border); border-radius: var(--radius); font-size: 13px; background: #fff; color: var(--text); }
.sheet-toolbar input:focus, .sheet-toolbar select:focus { border-color: var(--accent); outline: none; }
.sheet-toolbar .actions { display: flex; gap: 8px; align-items: flex-end; margin-left: auto; }

.result-bar {
    display: flex; align-items: center; justify-content: space-between;
    margin-bottom: 10px; font-size: 13px; color: var(--text-muted);
}
.result-bar strong { color: var(--text); }

.status-inline { display: flex; gap: 6px; align-items: center; }
.status-inline select { padding: 4px 8px; font-size: 12px; border: 1.5px solid var(--border); border-radius: 6px; }
.status-inline button { padding: 4px 10px; font-size: 12px; }

.page-jump { display: flex; align-items: center; gap: 8px; font-size: 13px; }
.page-jump input[type=number] { width: 60px; padding: 5px 8px; }

.filter-tags { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 14px; }
.filter-tag {
    display: inline-flex; align-items: center; gap: 5px;
    background: var(--primary-pale); color: var(--primary);
    border: 1px solid #c5d3ee; border-radius: 100px;
    padding: 3px 10px; font-size: 12px; font-weight: 500;
}
.filter-tag a { color: var(--danger); text-decoration: none; font-size: 14px; line-height: 1; }
</style>
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>Attendance Sheet</h1>
            <div style="display:flex;gap:8px;">
                <a href="print_attendance.php?<?= htmlspecialchars(http_build_query($filters)) ?>" class="btn btn-print-view" target="_blank">🖨️ Print View</a>
                <a href="?<?= htmlspecialchars(http_build_query(array_merge($filters, ['download' => 'csv']))) ?>" class="btn btn-success">📥 Download CSV</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <!-- ── Filter Toolbar ── -->
        <div class="sheet-toolbar">
            <form method="GET">
                <div class="field" style="flex:2;min-width:180px;">
                    <label>Search</label>
                    <input type="text" name="search" value="<?= htmlspecialchars($filters['search']) ?>" placeholder="Student ID, first or last name…">
                </div>
                <div class="field" style="flex:2;min-width:180px;">
                    <label>Event</label>
                    <select name="event_id">
                        <option value="">All Events</option>
                        <?php foreach ($events as $ev): ?>
                            <option value="<?= $ev['id'] ?>" <?= $filters['event_id'] == $ev['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ev['title']) ?> (<?= date('M d, Y', strtotime($ev['event_date'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Status</label>
                    <select name="status">
                        <option value="">All Statuses</option>
                        <?php foreach ($statuses as $s): ?>
                            <option value="<?= $s ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Specific Day</label>
                    <input type="date" name="day" value="<?= htmlspecialchars($filters['day']) ?>">
                </div>
                <div class="field">
                    <label>Month</label>
                    <input type="month" name="month" value="<?= htmlspecialchars($filters['month']) ?>">
                </div>
                <div class="field" style="width:90px;">
                    <label>Year</label>
                    <input type="number" name="year" min="2020" max="2099" placeholder="Year" value="<?= htmlspecialchars($filters['year']) ?>">
                </div>
                <div class="actions">
                    <button type="submit" class="btn btn-primary">🔍 Filter</button>
                    <a href="attendance_sheet.php" class="btn btn-outline dark">✕ Clear</a>
                </div>
            </form>
        </div>

        <!-- ── Active Filter Tags ── -->
        <?php
        $hasFilters = array_filter($filters);
        if ($hasFilters):
        ?>
        <div class="filter-tags">
            <?php if ($filters['search']): ?>
                <span class="filter-tag">🔍 "<?= htmlspecialchars($filters['search']) ?>"
                    <a href="?<?= buildQS(array_merge($filters, ['search'=>'']), 1) ?>" title="Remove">×</a>
                </span>
            <?php endif; ?>
            <?php if ($filters['event_id']): ?>
                <?php $ev = $eventModel->findById((int)$filters['event_id']); ?>
                <span class="filter-tag">📅 <?= htmlspecialchars($ev['title'] ?? 'Event #'.$filters['event_id']) ?>
                    <a href="?<?= buildQS(array_merge($filters, ['event_id'=>'']), 1) ?>">×</a>
                </span>
            <?php endif; ?>
            <?php if ($filters['status']): ?>
                <span class="filter-tag">🏷️ <?= ucfirst($filters['status']) ?>
                    <a href="?<?= buildQS(array_merge($filters, ['status'=>'']), 1) ?>">×</a>
                </span>
            <?php endif; ?>
            <?php if ($filters['day']): ?>
                <span class="filter-tag">📆 <?= date('M d, Y', strtotime($filters['day'])) ?>
                    <?php if ($filters['day'] === $yesterday): ?><em style="font-size:10px;">(yesterday)</em><?php endif; ?>
                    <a href="?<?= buildQS(array_merge($filters, ['day'=>'']), 1) ?>">×</a>
                </span>
            <?php endif; ?>
            <?php if ($filters['month']): ?>
                <span class="filter-tag">🗓️ <?= date('F Y', strtotime($filters['month'].'-01')) ?>
                    <a href="?<?= buildQS(array_merge($filters, ['month'=>'']), 1) ?>">×</a>
                </span>
            <?php endif; ?>
            <?php if ($filters['year']): ?>
                <span class="filter-tag">📅 <?= htmlspecialchars($filters['year']) ?>
                    <a href="?<?= buildQS(array_merge($filters, ['year'=>'']), 1) ?>">×</a>
                </span>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- ── Result summary ── -->
        <div class="result-bar">
            <span>Showing <strong><?= number_format(min($offset + 1, $total)) ?>–<?= number_format(min($offset + $limit, $total)) ?></strong> of <strong><?= number_format($total) ?></strong> record(s)</span>
            <span style="font-size:12px;">Page <?= $page ?> of <?= $pages ?></span>
        </div>

        <!-- ── Table ── -->
        <div class="card" style="padding:0;overflow:hidden;">
            <?php if (empty($records)): ?>
                <div class="empty-state" style="padding:48px;">
                    <div class="empty-icon">📭</div>
                    <p>No attendance records match your filters.</p>
                    <a href="attendance_sheet.php" class="btn btn-outline dark" style="margin-top:12px;">Clear Filters</a>
                </div>
            <?php else: ?>
            <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Event</th>
                        <th>Date</th>
                        <th>Student ID</th>
                        <th>Name</th>
                        <th>Year</th>
                        <th>Section</th>
                        <th>Time In</th><th>Time Out</th>
                        <th>Status</th>
                        <th>Fine</th>
                        <th>Change Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($records as $i => $r): ?>
                    <tr>
                        <td style="color:var(--text-muted);font-size:12px;"><?= $offset + $i + 1 ?></td>
                        <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= htmlspecialchars($r['event_title']) ?>">
                            <?= htmlspecialchars($r['event_title']) ?>
                        </td>
                        <td style="white-space:nowrap;"><?= date('M d, Y', strtotime($r['event_date'])) ?></td>
                        <td><code style="font-size:12px;"><?= htmlspecialchars($r['student_id']) ?></code></td>
                        <td style="white-space:nowrap;"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                        <td><?= htmlspecialchars($r['year_level']) ?></td>
                        <td><?= htmlspecialchars($r['section']) ?></td>
                        <td style="white-space:nowrap;">
                            <?= $r['check_in_time'] ? date('g:i A', strtotime($r['check_in_time'])) : '<span style="color:var(--text-muted)">—</span>' ?>
                        </td>
                        <td style="white-space:nowrap;">
                            <?php if (!empty($r['check_out_time'])): ?>
                                <?= date('g:i A', strtotime($r['check_out_time'])) ?>
                            <?php elseif ($r['status'] === 'no_timeout'): ?>
                                <span style="color:#dc2626;font-size:11px;font-weight:600;">⚠ No Timeout</span>
                            <?php else: ?>
                                <span style="color:var(--text-muted)">—</span>
                            <?php endif; ?>
                            <?php if (!empty($r['timeout_deadline'])): ?>
                                <div style="font-size:10px;color:var(--text-muted);">
                                    Deadline: <?= date('g:i A', strtotime($r['event_date'].' '.$r['timeout_deadline'])) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $statusColors = [
                                'present'    => 'present',
                                'late'       => 'late',
                                'absent'     => 'absent',
                                'excused'    => 'excused',
                                'no_timeout' => 'absent',
                            ];
                            $statusLabels = [
                                'present'    => '✓ Present',
                                'late'       => '⚠ Late',
                                'absent'     => '✗ Absent',
                                'excused'    => '◎ Excused',
                                'no_timeout' => '⛔ No Timeout',
                            ];
                            $sc = $statusColors[$r['status']] ?? 'absent';
                            $sl = $statusLabels[$r['status']] ?? ucfirst($r['status']);
                            ?>
                            <span class="badge badge-<?= $sc ?>"><?= $sl ?></span>
                        </td>
                        <td style="white-space:nowrap;">
                            <?php if ($r['fine_amount']): ?>
                                <span class="badge badge-<?= $r['fine_status'] ?>">
                                    ₱<?= number_format($r['fine_amount'], 2) ?>
                                </span>
                            <?php else: ?>
                                <span style="color:var(--text-muted);">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" class="status-inline">
                                <input type="hidden" name="attendance_id" value="<?= $r['id'] ?>">
                                <?php /* preserve all current filters + page on redirect */ ?>
                                <input type="hidden" name="_qs" value="<?= htmlspecialchars(buildQS($filters, $page)) ?>">
                                <select name="status">
                                    <?php foreach ($statuses as $s): ?>
                                        <option value="<?= $s ?>" <?= $r['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-sm btn-primary">Save</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- ── Pagination ── -->
        <?php if ($pages > 1): ?>
        <div class="pagination">
            <!-- First -->
            <?php if ($page > 1): ?>
                <a href="?<?= buildQS($filters, 1) ?>" class="btn btn-sm btn-outline dark" title="First page">« First</a>
                <a href="?<?= buildQS($filters, $page - 1) ?>" class="btn btn-sm btn-outline dark">← Prev</a>
            <?php else: ?>
                <span class="btn btn-sm btn-outline dark" style="opacity:.35;cursor:not-allowed;">« First</span>
                <span class="btn btn-sm btn-outline dark" style="opacity:.35;cursor:not-allowed;">← Prev</span>
            <?php endif; ?>

            <!-- Page number bubbles (show up to 7 around current) -->
            <?php
            $start = max(1, $page - 3);
            $end   = min($pages, $page + 3);
            if ($start > 1) echo '<span style="color:var(--text-muted);">…</span>';
            for ($p = $start; $p <= $end; $p++):
            ?>
                <?php if ($p === $page): ?>
                    <span style="padding:5px 11px;background:var(--primary);color:#fff;border-radius:6px;font-size:13px;font-weight:600;"><?= $p ?></span>
                <?php else: ?>
                    <a href="?<?= buildQS($filters, $p) ?>" style="padding:5px 11px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;color:var(--text);text-decoration:none;"><?= $p ?></a>
                <?php endif; ?>
            <?php endfor; ?>
            <?php if ($end < $pages) echo '<span style="color:var(--text-muted);">…</span>'; ?>

            <?php if ($page < $pages): ?>
                <a href="?<?= buildQS($filters, $page + 1) ?>" class="btn btn-sm btn-outline dark">Next →</a>
                <a href="?<?= buildQS($filters, $pages) ?>" class="btn btn-sm btn-outline dark" title="Last page">Last »</a>
            <?php else: ?>
                <span class="btn btn-sm btn-outline dark" style="opacity:.35;cursor:not-allowed;">Next →</span>
                <span class="btn btn-sm btn-outline dark" style="opacity:.35;cursor:not-allowed;">Last »</span>
            <?php endif; ?>

            <!-- Jump to page -->
            <form method="GET" class="page-jump" style="margin-left:12px;">
                <?php foreach ($filters as $k => $v): if ($v !== ''): ?>
                    <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($v) ?>">
                <?php endif; endforeach; ?>
                <label for="jumpPage" style="font-size:12px;color:var(--text-muted);">Go to:</label>
                <input type="number" id="jumpPage" name="page" min="1" max="<?= $pages ?>" value="<?= $page ?>" style="width:60px;">
                <button type="submit" class="btn btn-sm btn-outline dark">Go</button>
            </form>
        </div>
        <?php endif; ?>

    </main>
</div>
<script>
// Background auto-update: marks absent/late, generates fines
fetch('../controllers/auto_update_controller.php', {method:'POST',cache:'no-store'}).catch(()=>{});
</script>
<?php include '../views/footer.php'; ?>
