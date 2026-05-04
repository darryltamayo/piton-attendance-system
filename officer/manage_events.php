<?php
// officer/manage_events.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../models/Event.php';

$eventModel = new Event();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $eventModel->delete((int)$_POST['delete_id']);
    $message = 'Event deleted.';
}

$events = $eventModel->getAll();
$pageTitle = 'Manage Events';
$baseUrl = '../';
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
        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <div class="card">
            <table class="data-table">
                <thead>
                    <tr><th>Title</th><th>Date</th><th>Start / End</th><th>Time-Out By</th><th>Late After</th><th>Mandatory</th><th>Created By</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($events as $ev): ?>
                    <tr>
                        <td><?= htmlspecialchars($ev['title']) ?></td>
                        <td><?= date('M d, Y', strtotime($ev['event_date'])) ?></td>
                        <td><?= date('g:i A', strtotime($ev['start_time'])) ?><?= !empty($ev['end_time']) ? '–'.date('g:i A', strtotime($ev['end_time'])) : '' ?></td>
                        <td><?= date('g:i A', strtotime($ev['late_threshold_time'])) ?></td>
                        <td style="font-size:12px;"><?= !empty($ev['timeout_deadline']) ? date('g:i A', strtotime($ev['timeout_deadline'])) : '<span style="color:var(--text-muted);">—</span>' ?></td>
                        <td><?= $ev['is_mandatory'] ? '<span class="badge badge-danger">Yes</span>' : '<span class="badge">No</span>' ?></td>
                        <td><?= htmlspecialchars($ev['first_name'] . ' ' . $ev['last_name']) ?></td>
                        <td class="action-cell">
                            <a href="attendance_sheet.php?event_id=<?= $ev['id'] ?>" class="btn btn-sm btn-attendance">📋 Attendance</a>
                            <a href="print_attendance.php?event_id=<?= $ev['id'] ?>" class="btn btn-sm btn-print">🖨️ Print</a>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="delete_id" value="<?= $ev['id'] ?>">
                                <button class="btn btn-sm btn-danger" onclick="return confirm('Delete this event?')">🗑️</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
<?php include '../views/footer.php'; ?>
