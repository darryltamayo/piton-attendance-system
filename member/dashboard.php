<?php
// member/dashboard.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('member');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Fine.php';

$db   = getDB();
$user = $_SESSION['user'];
$fineModel = new Fine();

$totalPresent = $db->prepare("SELECT COUNT(*) FROM event_attendance WHERE user_id = ? AND status = 'present'");
$totalPresent->execute([$user['id']]);
$present = $totalPresent->fetchColumn();

$totalLate = $db->prepare("SELECT COUNT(*) FROM event_attendance WHERE user_id = ? AND status = 'late'");
$totalLate->execute([$user['id']]);
$late = $totalLate->fetchColumn();

$totalAbsent = $db->prepare("SELECT COUNT(*) FROM event_attendance WHERE user_id = ? AND status = 'absent'");
$totalAbsent->execute([$user['id']]);
$absent = $totalAbsent->fetchColumn();

$unpaidFines = $fineModel->getTotalUnpaid($user['id']);

$pageTitle = 'My Dashboard';
$baseUrl   = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Member Dashboard — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>My Dashboard</h1>
            <p>Welcome, <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>!</p>
        </div>
        <div class="stats-grid">
            <div class="stat-card stat-success">
                <div class="stat-icon">✅</div>
                <div class="stat-value"><?= $present ?></div>
                <div class="stat-label">Present</div>
            </div>
            <div class="stat-card stat-warning">
                <div class="stat-icon">⏰</div>
                <div class="stat-value"><?= $late ?></div>
                <div class="stat-label">Late</div>
            </div>
            <div class="stat-card stat-danger">
                <div class="stat-icon">❌</div>
                <div class="stat-value"><?= $absent ?></div>
                <div class="stat-label">Absent</div>
            </div>
            <div class="stat-card stat-danger">
                <div class="stat-icon">💰</div>
                <div class="stat-value">₱<?= number_format($unpaidFines, 2) ?></div>
                <div class="stat-label">Unpaid Fines</div>
            </div>
        </div>
        <div class="content-grid">
            <div class="card">
                <div class="card-header"><h3>Quick Links</h3></div>
                <div class="quick-links">
                    <a href="my_availability.php" class="quick-link">📅 Set My Availability</a>
                    <a href="attendance_history.php" class="quick-link">📋 View Attendance History</a>
                    <a href="fine_history.php" class="quick-link">💰 View My Fines</a>
                    <a href="update_profile.php" class="quick-link">✏️ Request Profile Update</a>
                    <a href="../index.php" class="quick-link">🖥️ Attendance Terminal</a>
                </div>
            </div>
        </div>
    </main>
</div>
<script>
// Background auto-update: marks absent/late, generates fines
fetch('../controllers/auto_update_controller.php', {method:'POST',cache:'no-store'}).catch(()=>{});
</script>
<?php include '../views/footer.php'; ?>
