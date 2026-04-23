<?php
// member/fine_history.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('member');

require_once __DIR__ . '/../models/Fine.php';

$fineModel = new Fine();
$userId    = $_SESSION['user']['id'];

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page - 1) * $limit;

// Fine filters
$fineFilters = [
    'reason'    => $_GET['reason']    ?? '',
    'fine_type' => $_GET['fine_type'] ?? '',
    'date_from' => $_GET['date_from'] ?? '',
    'date_to'   => $_GET['date_to']   ?? '',
];
$hasFineFilter = array_filter($fineFilters);

if ($hasFineFilter) {
    $fines = $fineModel->getUserFinesFiltered($userId, $fineFilters, $offset, $limit);
    $total = $fineModel->countUserFinesFiltered($userId, $fineFilters);
} else {
    $fines = $fineModel->getUserFines($userId, $offset, $limit);
    $total = $fineModel->countUserFines($userId);
}
$pages       = max(1, (int)ceil($total / $limit));
$totalUnpaid = $fineModel->getTotalUnpaid($userId);

$pageTitle = 'My Fines';
$baseUrl   = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Fines — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>My Fines</h1>
            <p>Total Unpaid: <strong>₱<?= number_format($totalUnpaid, 2) ?></strong></p>
        </div>
        <form method="GET" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;align-items:flex-end;">
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">Fine Type</label>
                <select name="reason" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
                    <option value="">All Reasons</option>
                    <option value="event_late"      <?= $fineFilters['reason']==='event_late'      ?'selected':'' ?>>Event Late</option>
                    <option value="event_absent"    <?= $fineFilters['reason']==='event_absent'    ?'selected':'' ?>>Event Absent</option>
                    <option value="event_no_timeout" <?= $fineFilters['reason']==='event_no_timeout'?'selected':'' ?>>No Timeout</option>
                    <option value="oic_late"        <?= $fineFilters['reason']==='oic_late'        ?'selected':'' ?>>OIC Late</option>
                    <option value="oic_absent"      <?= $fineFilters['reason']==='oic_absent'      ?'selected':'' ?>>OIC Absent</option>
                </select>
            </div>
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">Category</label>
                <select name="fine_type" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
                    <option value="">All</option>
                    <option value="event" <?= $fineFilters['fine_type']==='event'?'selected':'' ?>>Event</option>
                    <option value="oic"   <?= $fineFilters['fine_type']==='oic'  ?'selected':'' ?>>OIC Duty</option>
                </select>
            </div>
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">From Date</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($fineFilters['date_from']) ?>" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
            </div>
            <div>
                <label style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:3px;">To Date</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($fineFilters['date_to']) ?>" style="padding:6px 10px;border:1.5px solid var(--border);border-radius:6px;font-size:13px;">
            </div>
            <div style="display:flex;gap:6px;align-items:flex-end;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="fine_history.php" class="btn btn-outline dark">Clear</a>
            </div>
        </form>

        <div class="card">
            <table class="data-table">
                <thead>
                    <tr><th>Type</th><th>Event / Duty</th><th>Date</th><th>Reason</th><th>Amount</th><th>Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($fines as $f): ?>
                    <tr>
                        <td>
                    <?php if (($f['fine_type'] ?? 'event') === 'oic'): ?>
                        <span style="background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:700;">🎖️ OIC</span>
                    <?php else: ?>
                        <span style="background:#f0fdf4;color:#166534;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:700;">📅 Event</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (($f['fine_type'] ?? 'event') === 'oic'): ?>
                        <?= htmlspecialchars($f['duty_day'] ?? '—') ?>
                        <?php if (!empty($f['week_start'])): ?>
                            <span style="font-size:11px;color:var(--text-muted);">(w/o <?= date('M j', strtotime($f['week_start'])) ?>)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <?= htmlspecialchars($f['event_title'] ?? '—') ?>
                    <?php endif; ?>
                </td>
                        <td><?= $f['event_date'] ? date('M d, Y', strtotime($f['event_date'])) : '—' ?></td>
                        <td><?= ucfirst(htmlspecialchars($f['reason'])) ?></td>
                        <td>₱<?= number_format($f['amount'], 2) ?></td>
                        <td><span class="badge badge-<?= $f['status'] ?>"><?= ucfirst($f['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($pages > 1): ?>
            <div class="pagination">
                <?php $fpqs = http_build_query($fineFilters); ?>
                <?php if ($page > 1): ?>
                    <a href="?<?= $fpqs ?>&page=<?= $page-1 ?>" class="btn btn-outline">← Previous</a>
                <?php endif; ?>
                <span>Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="?<?= $fpqs ?>&page=<?= $page+1 ?>" class="btn btn-outline">Next →</a>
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
