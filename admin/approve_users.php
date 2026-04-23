<?php
// admin/approve_users.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/User.php';

$userModel = new User();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($action === 'approve') {
        $userModel->approve($id);
        $message = 'User approved successfully.';
    } elseif ($action === 'reject') {
        $userModel->reject($id);
        $message = 'User rejected.';
    }
}

$pending = $userModel->getPendingUsers();
$pageTitle = 'Approve Users';
$baseUrl = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Approve Users — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Pending User Registrations</h1>
            <p><?= count($pending) ?> pending approval(s)</p>
        </div>
        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if (empty($pending)): ?>
            <div class="empty-state"><div class="empty-icon">✅</div><p>All registrations have been reviewed.</p></div>
        <?php else: ?>
        <div class="card">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student ID</th><th>Name</th><th>Email</th>
                        <th>Year Level</th><th>Section</th><th>Date</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($pending as $u): ?>
                    <tr>
                        <td><code style="font-size:12px;"><?= htmlspecialchars($u['student_id']) ?></code></td>
                        <td style="white-space:nowrap;"><?= htmlspecialchars($u['first_name'] . ' ' . ($u['middle_name'] ? $u['middle_name'].' ' : '') . $u['last_name']) ?><br><small style="color:var(--text-muted);"><?= htmlspecialchars($u['email']) ?></small></td>
                        <td style="font-size:12px;"><?= htmlspecialchars($u['email']) ?></td>
                        <td style="font-size:12px;white-space:nowrap;"><?= $u['birthday'] ? date('M d, Y', strtotime($u['birthday'])) : '—' ?><br><?= $u['age'] ? $u['age'].' yrs' : '' ?></td>
                        <td style="font-size:12px;"><?= htmlspecialchars($u['sex'] ?? '—') ?></td>
                        <td style="font-size:12px;white-space:nowrap;"><?= htmlspecialchars($u['year_level']) ?><br><?= htmlspecialchars($u['section']) ?></td>
                        <td style="font-size:12px;max-width:160px;word-break:break-word;"><?= htmlspecialchars($u['address'] ?? '—') ?></td>
                        <td><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                        <td class="action-cell">
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <button name="action" value="approve" class="btn btn-sm btn-success">✅ Approve</button>
                                <button name="action" value="reject" class="btn btn-sm btn-danger" onclick="return confirm('Reject this user?')">❌ Reject</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </main>
</div>
<?php include '../views/footer.php'; ?>
