<?php
// admin/dashboard.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Fine.php';

$db = getDB();
$user = $_SESSION['user'];

// Stats
$totalUsers  = $db->query("SELECT COUNT(*) FROM users WHERE status='approved'")->fetchColumn();
$pendingUsers = $db->query("SELECT COUNT(*) FROM users WHERE status='pending'")->fetchColumn();
$totalEvents = $db->query("SELECT COUNT(*) FROM events")->fetchColumn();
$totalFines  = $db->query("SELECT SUM(amount) FROM fines WHERE status='unpaid'")->fetchColumn() ?? 0;
$pendingUpdates = $db->query("SELECT COUNT(*) FROM profile_update_requests WHERE status='pending'")->fetchColumn();

$pageTitle = 'Admin Dashboard';
$baseUrl = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>

<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Dashboard</h1>
            <p>Welcome back, <?= htmlspecialchars($user['first_name']) ?>!</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">👥</div>
                <div class="stat-value"><?= $totalUsers ?></div>
                <div class="stat-label">Approved Members</div>
            </div>
            <div class="stat-card stat-warning">
                <div class="stat-icon">⏳</div>
                <div class="stat-value"><?= $pendingUsers ?></div>
                <div class="stat-label">Pending Approvals</div>
                <?php if ($pendingUsers > 0): ?>
                    <a href="approve_users.php" class="stat-action">Review →</a>
                <?php endif; ?>
            </div>
            <div class="stat-card">
                <div class="stat-icon">📅</div>
                <div class="stat-value"><?= $totalEvents ?></div>
                <div class="stat-label">Total Events</div>
            </div>
            <div class="stat-card stat-danger">
                <div class="stat-icon">💰</div>
                <div class="stat-value">₱<?= number_format($totalFines, 2) ?></div>
                <div class="stat-label">Unpaid Fines</div>
            </div>
            <?php if ($pendingUpdates > 0): ?>
            <div class="stat-card stat-warning">
                <div class="stat-icon">✏️</div>
                <div class="stat-value"><?= $pendingUpdates ?></div>
                <div class="stat-label">Pending Profile Updates</div>
                <a href="approve_profile_updates.php" class="stat-action">Review →</a>
            </div>
            <?php endif; ?>
        </div>

        <div class="content-grid">
            <div class="card">
                <div class="card-header"><h3>Recent Registrations</h3></div>
                <?php
                $recent = $db->query("SELECT * FROM users WHERE status='pending' ORDER BY created_at DESC LIMIT 5")->fetchAll();
                ?>
                <?php if ($recent): ?>
                <table class="data-table">
                    <thead><tr><th>Student ID</th><th>Name</th><th>Section</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['student_id']) ?></td>
                            <td><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></td>
                            <td><?= htmlspecialchars($r['section']) ?></td>
                            <td><a href="approve_users.php" class="btn btn-sm btn-primary">Review</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <p class="empty-text">No pending registrations.</p>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<script>
// Background auto-update: marks absent/late, generates fines
fetch('../controllers/auto_update_controller.php', {method:'POST',cache:'no-store'}).catch(()=>{});
</script>
<?php include '../views/footer.php'; ?>
