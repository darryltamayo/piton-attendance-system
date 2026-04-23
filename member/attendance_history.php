<?php
// member/attendance_history.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('member');

require_once __DIR__ . '/../models/Attendance.php';
require_once __DIR__ . '/../models/Duty.php';

$attendanceModel = new Attendance();
$dutyModel       = new Duty();
$userId          = $_SESSION['user']['id'];

// Auto-update statuses on page load
$attendanceModel->autoMarkEventAbsent();
$attendanceModel->autoMarkEventLate();
$dutyModel->autoMarkAbsent();

$tab    = $_GET['tab'] ?? 'events';
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page - 1) * $limit;

// Filters for event attendance tab
$eventFilters = [
    'event_id'  => $_GET['event_id']  ?? '',
    'status'    => $_GET['status']    ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to'   => $_GET['date_to']   ?? '',
];
$hasEventFilter = array_filter($eventFilters);

// Filters for fines tab (handled in fine_history.php, not here)

if ($tab === 'oic') {
    $records = $dutyModel->getDutyHistory($userId, $offset, $limit);
    $total   = count($dutyModel->getDutyHistory($userId, 0, 9999));
} else {
    if ($hasEventFilter) {
        $records = $attendanceModel->getUserHistoryFiltered($userId, $eventFilters, $offset, $limit);
        $total   = $attendanceModel->countUserHistoryFiltered($userId, $eventFilters);
    } else {
        $records = $attendanceModel->getUserHistory($userId, $offset, $limit);
        $total   = $attendanceModel->countUserHistory($userId);
    }
}
$pages = max(1, (int)ceil($total / $limit));

// Fetch event list for dropdown (only events this user has records for)
require_once __DIR__ . '/../models/Event.php';
$allEvents = (new Event())->getAll();

$pageTitle = 'Attendance History';
$baseUrl   = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance History — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <style>
.hist-tabs{display:flex;gap:8px;margin-bottom:16px;}
.hist-tab{padding:7px 18px;border-radius:6px;font-size:13px;font-weight:600;text-decoration:none;border:1.5px solid var(--primary);color:var(--primary);background:#fff;}
.hist-tab.active{background:var(--primary);color:#fff;}
</style>
<div class="hist-tabs">
    <a href="?tab=events" class="hist-tab <?= $tab==='events'?'active':'' ?>">📅 Event Attendance</a>
    <a href="?tab=oic"    class="hist-tab <?= $tab==='oic'   ?'active':'' ?>">🎖️ OIC Duty</a>
</div>
<div class="page-header">
            <h1>My Attendance History</h1>
            <p><?= $total ?> record(s)</p>
        </div>
        <?php if ($tab === 'events'): ?>
        <form method="GET" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;align-items:flex-end;">
            <input type="hidden" name="tab" value="events">
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">Event</label>
                <select name="event_id" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
                    <option value="">All Events</option>
                    <?php foreach ($allEvents as $ev): ?>
                        <option value="<?= $ev['id'] ?>" <?= $eventFilters['event_id'] == $ev['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ev['title']) ?> (<?= date('M d, Y', strtotime($ev['event_date'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">Status</label>
                <select name="status" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
                    <option value="">All</option>
                    <?php foreach (['present','late','absent','excused','no_timeout'] as $st): ?>
                        <option value="<?= $st ?>" <?= $eventFilters['status'] === $st ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">From Date</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($eventFilters['date_from']) ?>" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
            </div>
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">To Date</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($eventFilters['date_to']) ?>" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
            </div>
            <div style="display:flex;gap:6px;align-items:flex-end;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="?tab=events" class="btn btn-outline dark">Clear</a>
            </div>
        </form>
        <?php endif; ?>

        <div class="card">
            <table class="data-table">
                <thead>
                <?php if ($tab === 'oic'): ?>
                    <tr><th>Day</th><th>Week</th><th>Duty Time</th><th>Time In</th><th>Time Out</th><th>Status</th></tr>
                <?php else: ?>
                    <tr><th>Event</th><th>Date</th><th>Time In</th><th>Time Out</th><th>Status</th><th>Fine</th></tr>
                <?php endif; ?>
                </thead>
                <tbody>
                <?php foreach ($records as $r): ?>
                    <tr>
                    <?php if ($tab === 'oic'): ?>
                        <td><?= htmlspecialchars($r['day_of_week'] ?? '—') ?></td>
                        <td style="font-size:12px;"><?= !empty($r['week_start']) ? date('M j', strtotime($r['week_start'])).' – '.date('M j, Y', strtotime($r['week_start'].' +6 days')) : '—' ?></td>
                        <td style="font-size:12px;"><?= !empty($r['start_time']) ? date('g:i A', strtotime($r['start_time'])).' – '.date('g:i A', strtotime($r['end_time'])) : '—' ?></td>
                        <td><?= !empty($r['time_in'])  ? date('g:i A', strtotime($r['time_in']))  : '—' ?></td>
                        <td><?= !empty($r['time_out']) ? date('g:i A', strtotime($r['time_out'])) : '—' ?></td>
                        <td>
                            <?php
                                $badgeMap = ['present'=>'present','late'=>'late','absent'=>'absent','no_timeout'=>'absent'];
                                $badge    = $badgeMap[$r['status']] ?? 'absent';
                                $label    = ucfirst(str_replace('_', ' ', $r['status']));
                            ?>
                            <span class="badge badge-<?= $badge ?>"><?= $label ?></span>
                        </td>
                    <?php else: ?>
                        <td><?= htmlspecialchars($r['event_title'] ?? '—') ?></td>
                        <td><?= !empty($r['event_date']) ? date('M d, Y', strtotime($r['event_date'])) : '—' ?></td>
                        <td><?= !empty($r['check_in_time'])  ? date('g:i A', strtotime($r['check_in_time']))  : '—' ?></td>
                        <td>
                            <?php if (!empty($r['check_out_time'])): ?>
                                <?= date('g:i A', strtotime($r['check_out_time'])) ?>
                            <?php elseif ($r['status'] === 'no_timeout'): ?>
                                <span style="color:#dc2626;font-size:11px;font-weight:600;">⚠ No Timeout</span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td>
                            <?php
                                $badgeMap = ['present'=>'present','late'=>'late','absent'=>'absent','excused'=>'excused','no_timeout'=>'absent'];
                                $badge    = $badgeMap[$r['status']] ?? 'absent';
                                $label    = ucfirst(str_replace('_', ' ', $r['status']));
                            ?>
                            <span class="badge badge-<?= $badge ?>"><?= $label ?></span>
                        </td>
                        <td>
                            <?php if (!empty($r['fine_amount'])): ?>
                                <span class="badge badge-<?= $r['fine_status'] ?? 'unpaid' ?>">₱<?= number_format($r['fine_amount'],2) ?> (<?= $r['fine_status'] ?? 'unpaid' ?>)</span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                    <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($pages > 1): ?>
            <div class="pagination">
                <?php
                $pqs = http_build_query(array_merge(['tab'=>$tab], $tab==='events' ? $eventFilters : []));
                if ($page > 1): ?>
                    <a href="?<?= $pqs ?>&page=<?= $page-1 ?>" class="btn btn-outline">← Previous</a>
                <?php endif; ?>
                <span>Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="?<?= $pqs ?>&page=<?= $page+1 ?>" class="btn btn-outline">Next →</a>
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
