<?php
// admin/fine_settings.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/Fine.php';

$fineModel = new Fine();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fineModel->updateSettings('late', (float)$_POST['late_amount'], $_SESSION['user']['id']);
    $fineModel->updateSettings('absent', (float)$_POST['absent_amount'], $_SESSION['user']['id']);
    $message = 'Fine settings updated.';
}

$settings = [];
foreach ($fineModel->getSettings() as $s) {
    $settings[$s['reason']] = $s['amount'];
}

$pageTitle = 'Fine Settings';
$baseUrl = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Fine Settings — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Fine Settings</h1>
            <p>Set fine amounts for attendance violations</p>
        </div>
        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <div class="card" style="max-width:400px;">
            <form method="POST" class="settings-form">
                <div class="form-group">
                    <label>Late Fine Amount (₱)</label>
                    <input type="number" name="late_amount" step="0.01" min="0" value="<?= htmlspecialchars($settings['late'] ?? 20) ?>" required>
                </div>
                <div class="form-group">
                    <label>Absent Fine Amount (₱)</label>
                    <input type="number" name="absent_amount" step="0.01" min="0" value="<?= htmlspecialchars($settings['absent'] ?? 50) ?>" required>
                </div>
                <button type="submit" class="btn btn-primary">Save Settings</button>
            </form>
        </div>
    </main>
</div>
<?php include '../views/footer.php'; ?>
