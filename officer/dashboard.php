<?php
// officer/dashboard.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../config/database.php';

$db = getDB();
$user = $_SESSION['user'];

$totalEvents = $db->query("SELECT COUNT(*) FROM events")->fetchColumn();
$todayEvents = $db->query("SELECT COUNT(*) FROM events WHERE event_date = CURDATE()")->fetchColumn();
$totalMembers = $db->query("SELECT COUNT(*) FROM users WHERE status='approved' AND role='member'")->fetchColumn();
$totalUnpaid = $db->query("SELECT SUM(amount) FROM fines WHERE status='unpaid'")->fetchColumn() ?? 0;

$recentEvents = $db->query("SELECT * FROM events ORDER BY event_date DESC LIMIT 5")->fetchAll();

$pageTitle = 'Officer Dashboard';
$baseUrl = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Officer Dashboard — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Officer Dashboard</h1>
            <p>Welcome, <?= htmlspecialchars($user['first_name']) ?>!</p>
        </div>
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">📅</div>
                <div class="stat-value"><?= $totalEvents ?></div>
                <div class="stat-label">Total Events</div>
            </div>
            <div class="stat-card stat-warning">
                <div class="stat-icon">📋</div>
                <div class="stat-value"><?= $todayEvents ?></div>
                <div class="stat-label">Today's Events</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">👥</div>
                <div class="stat-value"><?= $totalMembers ?></div>
                <div class="stat-label">Members</div>
            </div>
            <div class="stat-card stat-danger">
                <div class="stat-icon">💰</div>
                <div class="stat-value">₱<?= number_format($totalUnpaid, 2) ?></div>
                <div class="stat-label">Unpaid Fines</div>
            </div>
        </div>
        <div class="card">
            <div class="card-header">
                <h3>Recent Events</h3>
                <a href="create_event.php" class="btn btn-primary btn-sm">+ New Event</a>
            </div>
            <table class="data-table">
                <thead><tr><th>Title</th><th>Date</th><th>Start Time</th><th>Mandatory</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($recentEvents as $ev): ?>
                    <tr>
                        <td><?= htmlspecialchars($ev['title']) ?></td>
                        <td><?= date('M d, Y', strtotime($ev['event_date'])) ?></td>
                        <td><?= date('g:i A', strtotime($ev['start_time'])) ?></td>
                        <td><?= $ev['is_mandatory'] ? '<span class="badge badge-danger">Yes</span>' : '<span class="badge">No</span>' ?></td>
                        <td>
                            <a href="attendance_sheet.php?event_id=<?= $ev['id'] ?>" class="btn btn-sm btn-outline">View Attendance</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<script>
// Background auto-update: marks absent/late, generates fines
fetch('../controllers/auto_update_controller.php', {method:'POST',cache:'no-store'}).catch(()=>{});
</script>
<?php include '../views/footer.php'; ?>
