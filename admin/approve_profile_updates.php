<?php
// admin/approve_profile_updates.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/User.php';

$userModel = new User();
$message   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($action === 'approve') {
        $userModel->approveUpdateRequest($id, $_SESSION['user']['id']);
        $message = 'Profile update approved and applied.';
    } elseif ($action === 'reject') {
        $userModel->rejectUpdateRequest($id, $_SESSION['user']['id']);
        $message = 'Profile update request rejected.';
    }
}

// Paginate all requests (pending first, then by date)
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page - 1) * $limit;

$pending  = $userModel->getPendingUpdateRequests();
$all      = $userModel->getAllUpdateRequests($offset, $limit);
$total    = $userModel->countAllUpdateRequests();
$pages    = max(1, (int)ceil($total / $limit));

$pageTitle = 'Profile Update Requests';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>Profile Update Requests</h1>
            <p><?= count($pending) ?> pending &nbsp;·&nbsp; <?= $total ?> total</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <style>
        /* Compact diff display inside table cell */
        .change-list { list-style:none; padding:0; margin:0; font-size:12px; }
        .change-list li { padding:2px 0; display:flex; gap:6px; align-items:baseline; }
        .change-field { font-weight:700; color:var(--text-muted); min-width:70px; font-size:11px; text-transform:uppercase; }
        .change-old   { color:var(--text-muted); text-decoration:line-through; }
        .change-arrow { color:var(--text-muted); }
        .change-new   { color:var(--primary); font-weight:600; }
        </style>

        <!-- ── Pending requests first ── -->
        <?php if (empty($pending)): ?>
            <div class="card">
                <div class="empty-state" style="padding:32px;">
                    <div class="empty-icon">✅</div>
                    <p>No pending profile update requests.</p>
                </div>
            </div>
        <?php else: ?>
        <div class="card">
            <div class="card-header">
                <h3>⏳ Pending Review (<?= count($pending) ?>)</h3>
            </div>
            <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student ID</th>
                        <th>Name</th>
                        <th>Requested Changes</th>
                        <th>Submitted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($pending as $r):
                    // Build diff list — only show fields that have a new value
                    $fields = [
                        'First'    => [$r['current_first_name'],  $r['new_first_name']  ?? null],
                        'Middle'   => [$r['current_middle_name'], $r['new_middle_name'] ?? null],
                        'Last'     => [$r['current_last_name'],   $r['new_last_name']   ?? null],
                        'Email'    => [$r['current_email'],        $r['new_email']       ?? null],
                        'Year'     => [$r['current_year_level'],   $r['new_year_level']  ?? null],
                        'Section'  => [$r['current_section'],      $r['new_section']     ?? null],
                        'Birthday' => [$r['current_birthday'] ? date('M d, Y', strtotime($r['current_birthday'])) : null, $r['new_birthday'] ? date('M d, Y', strtotime($r['new_birthday'])) : null],
                        'Sex'      => [$r['current_sex'],          $r['new_sex']         ?? null],
                        'Gender'   => [$r['current_gender'],       $r['new_gender']      ?? null],
                        'Address'  => [$r['current_address'],      $r['new_address']     ?? null],
                    ];
                ?>
                <tr>
                    <td><code style="font-size:12px;"><?= htmlspecialchars($r['student_id']) ?></code></td>
                    <td style="white-space:nowrap;">
                        <?= htmlspecialchars($r['current_first_name'] . ' ' . $r['current_last_name']) ?>
                    </td>
                    <td>
                        <ul class="change-list">
                        <?php foreach ($fields as $label => [$old, $new]):
                            if ($new === null) continue;
                            $isDiff = ($new !== $old);
                        ?>
                            <li>
                                <span class="change-field"><?= $label ?></span>
                                <?php if ($isDiff): ?>
                                    <span class="change-old"><?= htmlspecialchars($old ?: '—') ?></span>
                                    <span class="change-arrow">→</span>
                                    <span class="change-new"><?= htmlspecialchars($new) ?></span>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);font-size:12px;"><?= htmlspecialchars($new) ?> (unchanged)</span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                    </td>
                    <td style="white-space:nowrap;color:var(--text-muted);font-size:12px;">
                        <?= date('M d, Y', strtotime($r['requested_at'])) ?><br>
                        <?= date('g:i A', strtotime($r['requested_at'])) ?>
                    </td>
                    <td class="action-cell" style="white-space:nowrap;">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button name="action" value="approve"
                                    class="btn btn-sm btn-success"
                                    onclick="return confirm('Approve this profile update?')">
                                ✅ Approve
                            </button>
                            <button name="action" value="reject"
                                    class="btn btn-sm btn-danger"
                                    onclick="return confirm('Reject this update request?')">
                                ❌ Reject
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- ── All requests history ── -->
        <div class="card" style="margin-top:20px;">
            <div class="card-header">
                <h3>📋 All Requests History</h3>
                <span style="font-size:12px;color:var(--text-muted);">
                    <?= number_format($total) ?> total &nbsp;·&nbsp; Page <?= $page ?> of <?= $pages ?>
                </span>
            </div>
            <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student ID</th>
                        <th>Name</th>
                        <th>Changes Requested</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th>Reviewed</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($all as $r):
                    $fields = [
                        'First'    => [$r['current_first_name'],  $r['new_first_name']  ?? null],
                        'Middle'   => [$r['current_middle_name'], $r['new_middle_name'] ?? null],
                        'Last'     => [$r['current_last_name'],   $r['new_last_name']   ?? null],
                        'Email'    => [$r['current_email'],        $r['new_email']       ?? null],
                        'Year'     => [$r['current_year_level'],   $r['new_year_level']  ?? null],
                        'Section'  => [$r['current_section'],      $r['new_section']     ?? null],
                        'Birthday' => [$r['current_birthday'] ? date('M d, Y', strtotime($r['current_birthday'])) : null, $r['new_birthday'] ? date('M d, Y', strtotime($r['new_birthday'])) : null],
                        'Sex'      => [$r['current_sex'],          $r['new_sex']         ?? null],
                        'Gender'   => [$r['current_gender'],       $r['new_gender']      ?? null],
                        'Address'  => [$r['current_address'],      $r['new_address']     ?? null],
                    ];
                ?>
                <tr>
                    <td><code style="font-size:12px;"><?= htmlspecialchars($r['student_id']) ?></code></td>
                    <td style="white-space:nowrap;">
                        <?= htmlspecialchars($r['current_first_name'] . ' ' . $r['current_last_name']) ?>
                    </td>
                    <td>
                        <ul class="change-list">
                        <?php foreach ($fields as $label => [$old, $new]):
                            if ($new === null) continue;
                            $isDiff = ($new !== $old);
                        ?>
                            <li>
                                <span class="change-field"><?= $label ?></span>
                                <?php if ($isDiff): ?>
                                    <span class="change-old"><?= htmlspecialchars($old ?: '—') ?></span>
                                    <span class="change-arrow">→</span>
                                    <span class="change-new"><?= htmlspecialchars($new) ?></span>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);font-size:11px;"><?= htmlspecialchars($new) ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                    </td>
                    <td>
                        <span class="badge badge-<?= $r['status'] === 'pending' ? 'late' : ($r['status'] === 'approved' ? 'present' : 'absent') ?>">
                            <?= ucfirst($r['status']) ?>
                        </span>
                    </td>
                    <td style="white-space:nowrap;font-size:12px;color:var(--text-muted);">
                        <?= date('M d, Y', strtotime($r['requested_at'])) ?>
                    </td>
                    <td style="white-space:nowrap;font-size:12px;color:var(--text-muted);">
                        <?= $r['reviewed_at'] ? date('M d, Y', strtotime($r['reviewed_at'])) : '—' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <!-- Pagination -->
            <?php if ($pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?>" class="btn btn-sm btn-outline dark">← Previous</a>
                <?php endif; ?>
                <span>Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="?page=<?= $page + 1 ?>" class="btn btn-sm btn-outline dark">Next →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

    </main>
</div>

<?php include '../views/footer.php'; ?>
