<?php
// admin/manage_events.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/Event.php';

$eventModel = new Event();
$message    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $eventModel->delete((int)$_POST['delete_id']);
    $message = 'Event deleted successfully.';
}

$events    = $eventModel->getAll();
$pageTitle = 'Manage Events';
$baseUrl   = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Events — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Manage Events</h1>
            <a href="create_event.php" class="btn btn-primary">+ Create Event</a>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="card">
            <?php if (empty($events)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📭</div>
                    <p>No events created yet.</p>
                    <a href="create_event.php" class="btn btn-primary" style="margin-top:12px;">Create First Event</a>
                </div>
            <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Date</th>
                        <th>Start / End</th><th>Time-Out By</th>
                        <th>Late After</th>
                        <th>Mandatory</th>
                        <th>Created By</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($events as $ev): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($ev['title']) ?></strong></td>
                        <td><?= date('M d, Y', strtotime($ev['event_date'])) ?></td>
                        <td><?= date('g:i A', strtotime($ev['start_time'])) ?><?= !empty($ev['end_time']) ? '–'.date('g:i A', strtotime($ev['end_time'])) : '' ?></td>
                        <td><?= date('g:i A', strtotime($ev['late_threshold_time'])) ?></td>
                        <td>
                            <?php if ($ev['is_mandatory']): ?>
                                <span class="badge badge-danger">Mandatory</span>
                            <?php else: ?>
                                <span class="badge">Optional</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($ev['first_name'] . ' ' . $ev['last_name']) ?></td>
                        <td class="action-cell">
                            <a href="attendance_sheet.php?event_id=<?= $ev['id'] ?>" class="btn btn-sm btn-outline dark">📋 Attendance</a>
                            <a href="print_attendance.php?event_id=<?= $ev['id'] ?>" class="btn btn-sm btn-outline dark" target="_blank">🖨️ Print</a>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="delete_id" value="<?= $ev['id'] ?>">
                                <button class="btn btn-sm btn-danger" onclick="return confirm('Delete this event and all its attendance records?')">🗑️</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </main>
</div>
<?php include '../views/footer.php'; ?>
