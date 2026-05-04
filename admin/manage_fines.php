<?php
// admin/manage_fines.php
session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer'); // admins + officers

require_once __DIR__ . '/../models/Fine.php';
require_once __DIR__ . '/../models/User.php';

$fineModel = new Fine();
$userModel = new User();
$message   = '';

// Mark paid
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fine_id'])) {
    $fineModel->markPaid((int)$_POST['fine_id']);
    $message = 'Fine marked as paid.';
}

// Filters
$filters = [
    'search'    => trim($_GET['search']    ?? ''),
    'status'    => $_GET['status']         ?? '',
    'fine_type' => $_GET['fine_type']      ?? '',
    'date_from' => $_GET['date_from']      ?? '',
    'date_to'   => $_GET['date_to']        ?? '',
    'user_id'   => (int)($_GET['user_id']  ?? 0),
];

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 25;
$offset = ($page - 1) * $limit;

// ── CSV Download ─────────────────────────────────────────────────────────────
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    $allFines = $fineModel->getFilteredFines($filters, 0, 999999); // Get all matching records
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fines_report_' . date('Y-m-d_His') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV Headers
    fputcsv($output, ['Date Issued', 'Student ID', 'Name', 'Year & Section', 'Fine Type', 'Reason', 'Amount', 'Status', 'Paid Date']);
    
    // CSV Data
    foreach ($allFines as $f) {
        fputcsv($output, [
            date('M d, Y', strtotime($f['created_at'])),
            $f['student_id'],
            $f['first_name'] . ' ' . $f['last_name'],
            $f['year_level'] . ' - ' . $f['section'],
            ucfirst(str_replace('_', ' ', $f['fine_type'])),
            $f['reason'],
            '₱' . number_format($f['amount'], 2),
            ucfirst($f['status']),
            $f['paid_at'] ? date('M d, Y', strtotime($f['paid_at'])) : '—'
        ]);
    }
    
    fclose($output);
    exit;
}

$fines   = $fineModel->getFilteredFines($filters, $offset, $limit);
$total   = $fineModel->countFilteredFines($filters);
$pages   = max(1, (int)ceil($total / $limit));
$summary = $fineModel->getSummary($filters);
$perUser = $fineModel->getPerUserSummary($filters);

// All approved users for the user dropdown
$allUsers = $userModel->getAllApproved();

$pageTitle = 'Manage Fines';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>Manage Fines</h1>
            <div style="display:flex;align-items:center;gap:12px;">
                <p style="margin:0;"><?= number_format($total) ?> record(s) · ₱<?= number_format($summary['total_amount'] ?? 0, 2) ?> total</p>
                <a href="?<?= http_build_query(array_merge($_GET, ['download' => 'csv'])) ?>" class="btn btn-success btn-sm">📥 Download CSV</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

<style>
/* Summary cards */
.summary-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:14px; margin-bottom:20px; }
.sum-card { background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:14px 16px; }
.sum-card .sc-label { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.4px; color:var(--text-muted); margin-bottom:4px; }
.sum-card .sc-value { font-size:22px; font-weight:800; color:var(--primary); }
.sum-card.danger .sc-value { color:#dc2626; }
.sum-card.success .sc-value { color:#16a34a; }

/* Filter bar */
.fine-filters { display:flex; gap:8px; flex-wrap:wrap; align-items:flex-end; background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:14px; margin-bottom:16px; }
.fine-filters label { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.4px; color:var(--text-muted); display:block; margin-bottom:3px; }
.fine-filters input, .fine-filters select { padding:7px 10px; border:1.5px solid var(--border); border-radius:6px; font-size:13px; background:#fff; }
.fine-filters input:focus, .fine-filters select:focus { border-color:var(--primary); outline:none; }

/* Per-user summary table */
.user-summary-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:10px; margin-bottom:20px; }
.usr-card { background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:12px 14px; display:flex; justify-content:space-between; align-items:center; gap:10px; }
.usr-card .uc-name { font-weight:600; font-size:13px; }
.usr-card .uc-id   { font-size:11px; color:var(--text-muted); }
.usr-card .uc-amount { text-align:right; }
.usr-card .uc-total { font-size:14px; font-weight:800; color:var(--primary); }
.usr-card .uc-unpaid { font-size:11px; color:#dc2626; font-weight:600; }

@media print {
    .no-print { display:none !important; }
    body { background:#fff; padding:0; }
    .layout { display:block; }
    .sidebar { display:none; }
    .main-content { padding:0; }
    .site-header, footer { display:none; }
    .card { box-shadow:none; border:1px solid #ddd; }
}
</style>

        <!-- ── Summary Cards ── -->
        <div class="summary-cards no-print">
            <div class="sum-card">
                <div class="sc-label">Total Fines</div>
                <div class="sc-value"><?= number_format($summary['total_count'] ?? 0) ?></div>
            </div>
            <div class="sum-card danger">
                <div class="sc-label">Unpaid</div>
                <div class="sc-value">₱<?= number_format($summary['unpaid_amount'] ?? 0, 2) ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= $summary['unpaid_count'] ?? 0 ?> records</div>
            </div>
            <div class="sum-card success">
                <div class="sc-label">Paid</div>
                <div class="sc-value">₱<?= number_format($summary['paid_amount'] ?? 0, 2) ?></div>
                <div style="font-size:11px;color:var(--text-muted);"><?= $summary['paid_count'] ?? 0 ?> records</div>
            </div>
            <div class="sum-card">
                <div class="sc-label">Total Amount</div>
                <div class="sc-value">₱<?= number_format($summary['total_amount'] ?? 0, 2) ?></div>
            </div>
        </div>

        <!-- ── Filters ── -->
        <form method="GET" class="fine-filters no-print">
            <div>
                <label>Search</label>
                <input type="text" name="search" value="<?= htmlspecialchars($filters['search']) ?>"
                       placeholder="Name or Student ID" style="min-width:180px;">
            </div>
            <div>
                <label>Student</label>
                <select name="user_id" style="min-width:160px;">
                    <option value="">All Students</option>
                    <?php foreach ($allUsers as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $filters['user_id']==$u['id']?'selected':'' ?>>
                            <?= htmlspecialchars($u['last_name'].', '.$u['first_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Status</label>
                <select name="status">
                    <option value="">All</option>
                    <option value="unpaid" <?= $filters['status']==='unpaid'?'selected':'' ?>>Unpaid</option>
                    <option value="paid"   <?= $filters['status']==='paid'  ?'selected':'' ?>>Paid</option>
                </select>
            </div>
            <div>
                <label>Type</label>
                <select name="fine_type">
                    <option value="">All Types</option>
                    <option value="event" <?= $filters['fine_type']==='event'?'selected':'' ?>>Event</option>
                    <option value="oic"   <?= $filters['fine_type']==='oic'  ?'selected':'' ?>>OIC Duty</option>
                </select>
            </div>
            <div>
                <label>From Date</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($filters['date_from']) ?>">
            </div>
            <div>
                <label>To Date</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($filters['date_to']) ?>">
            </div>
            <div style="display:flex;gap:6px;align-items:flex-end;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="manage_fines.php" class="btn btn-outline dark">Clear</a>
                <button type="button" class="btn btn-outline dark" onclick="window.print()">🖨️ Print</button>
            </div>
        </form>

        <!-- ── Per-User Summary (collapsible) ── -->
        <?php if (!empty($perUser)): ?>
        <details class="card no-print" style="margin-bottom:16px;padding:0;">
            <summary style="padding:14px 16px;cursor:pointer;font-weight:700;font-size:13px;list-style:none;display:flex;justify-content:space-between;align-items:center;">
                👥 Per-Student Summary (<?= count($perUser) ?> students)
                <span style="font-size:12px;color:var(--text-muted);font-weight:400;">Click to expand</span>
            </summary>
            <div style="padding:0 16px 16px;">
                <div class="user-summary-grid">
                <?php foreach ($perUser as $up): ?>
                    <div class="usr-card">
                        <div>
                            <div class="uc-name"><?= htmlspecialchars($up['first_name'].' '.$up['last_name']) ?></div>
                            <div class="uc-id"><?= htmlspecialchars($up['student_id']) ?></div>
                        </div>
                        <div class="uc-amount">
                            <div class="uc-total">₱<?= number_format($up['total_amount'], 2) ?></div>
                            <?php if ($up['unpaid_amount'] > 0): ?>
                                <div class="uc-unpaid">₱<?= number_format($up['unpaid_amount'], 2) ?> unpaid</div>
                            <?php else: ?>
                                <div style="font-size:11px;color:#16a34a;font-weight:600;">✓ All paid</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            </div>
        </details>
        <?php endif; ?>

        <!-- ── Fines Table (print-friendly) ── -->
        <div class="card">
            <!-- Print header (hidden on screen) -->
            <div style="display:none;" class="print-header">
                <h2 style="text-align:center;color:#0C2F63;margin-bottom:4px;">PITON — Fines Report</h2>
                <p style="text-align:center;font-size:12px;color:#555;margin-bottom:16px;">
                    Generated: <?= date('F d, Y g:i A') ?>
                    <?php if ($filters['search'] || $filters['status'] || $filters['fine_type']): ?>
                        · Filters: <?= implode(', ', array_filter([
                            $filters['search']    ? 'Search: '.$filters['search'] : '',
                            $filters['status']    ? 'Status: '.$filters['status'] : '',
                            $filters['fine_type'] ? 'Type: '.$filters['fine_type'] : '',
                            $filters['date_from'] ? 'From: '.$filters['date_from'] : '',
                            $filters['date_to']   ? 'To: '.$filters['date_to'] : '',
                        ])) ?>
                    <?php endif; ?>
                </p>
                <div style="display:flex;gap:24px;margin-bottom:12px;font-size:12px;">
                    <span>Total: <strong><?= number_format($summary['total_count'] ?? 0) ?></strong></span>
                    <span>Unpaid: <strong>₱<?= number_format($summary['unpaid_amount'] ?? 0, 2) ?></strong></span>
                    <span>Paid: <strong>₱<?= number_format($summary['paid_amount'] ?? 0, 2) ?></strong></span>
                </div>
            </div>

            <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student ID</th>
                        <th>Name</th>
                        <th>Type</th>
                        <th>Event / Duty</th>
                        <th>Reason</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="no-print">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($fines)): ?>
                    <tr><td colspan="10" style="text-align:center;padding:32px;color:var(--text-muted);">No fines found matching your filters.</td></tr>
                <?php endif; ?>
                <?php foreach ($fines as $i => $f): ?>
                    <tr>
                        <td style="color:var(--text-muted);font-size:12px;"><?= $offset + $i + 1 ?></td>
                        <td><code style="font-size:11px;"><?= htmlspecialchars($f['student_id']) ?></code></td>
                        <td style="font-weight:600;"><?= htmlspecialchars($f['first_name'].' '.$f['last_name']) ?></td>
                        <td>
                            <?php if ($f['fine_type'] === 'oic'): ?>
                                <span style="background:#e0f2fe;color:#0369a1;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700;">OIC</span>
                            <?php else: ?>
                                <span style="background:#f0fdf4;color:#166534;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700;">Event</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:12px;">
                            <?php if ($f['fine_type'] === 'oic'): ?>
                                <?= htmlspecialchars($f['duty_day'] ?? '—') ?>
                                <?= $f['week_start'] ? '<span style="color:var(--text-muted);font-size:11px;">(w/o '.date('M j', strtotime($f['week_start'])).')</span>' : '' ?>
                            <?php else: ?>
                                <?= htmlspecialchars($f['event_title'] ?? '—') ?>
                                <?= isset($f['event_date']) ? '<span style="color:var(--text-muted);font-size:11px;">('.date('M j', strtotime($f['event_date'])).')</span>' : '' ?>
                            <?php endif; ?>
                        </td>
                        <td style="font-size:12px;"><?= htmlspecialchars(ucwords(str_replace('_',' ',$f['reason']))) ?></td>
                        <td style="font-weight:700;color:<?= $f['status']==='unpaid'?'#dc2626':'#16a34a' ?>;">
                            ₱<?= number_format($f['amount'], 2) ?>
                        </td>
                        <td>
                            <span class="badge badge-<?= $f['status']==='paid'?'present':'absent' ?>">
                                <?= ucfirst($f['status']) ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:var(--text-muted);white-space:nowrap;">
                            <?= date('M d, Y', strtotime($f['created_at'])) ?>
                        </td>
                        <td class="no-print">
                            <?php if ($f['status'] === 'unpaid'): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Mark this fine as paid?')">
                                    <?php foreach ($_GET as $k => $v): ?>
                                        <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($v) ?>">
                                    <?php endforeach; ?>
                                    <input type="hidden" name="fine_id" value="<?= $f['id'] ?>">
                                    <button class="btn btn-sm btn-success">✓ Mark Paid</button>
                                </form>
                            <?php else: ?>
                                <span style="font-size:12px;color:#16a34a;font-weight:600;">✓ Paid</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <!-- Pagination -->
            <?php if ($pages > 1): ?>
            <div class="pagination no-print" style="padding:16px;">
                <?php
                $qs = http_build_query(array_filter(array_merge($filters, ['page' => null])));
                if ($page > 1): ?>
                    <a href="?<?= $qs ?>&page=<?= $page-1 ?>" class="btn btn-sm btn-outline dark">← Prev</a>
                <?php endif; ?>
                <span style="font-size:13px;">Page <?= $page ?> of <?= $pages ?> (<?= number_format($total) ?> records)</span>
                <?php if ($page < $pages): ?>
                    <a href="?<?= $qs ?>&page=<?= $page+1 ?>" class="btn btn-sm btn-outline dark">Next →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<style>
@media print {
    .print-header { display:block !important; }
}
</style>

<?php include '../views/footer.php'; ?>
