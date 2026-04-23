<?php
// admin/create_event.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/Event.php';

$message = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $required = ['title', 'event_date', 'start_time', 'late_threshold_time'];
    $valid = true;
    foreach ($required as $f) {
        if (empty($_POST[$f])) { $valid = false; break; }
    }
    if (!$valid) {
        $error = 'Please fill in all required fields.';
    } else {
        $event  = new Event();
        // Auto-calculate timeout_deadline from end_time + buffer if not manually set
        $endTime         = $_POST['end_time']         ?? '';
        $timeoutDeadline = $_POST['timeout_deadline'] ?? '';
        $bufferMin       = (int)($_POST['timeout_buffer'] ?? 30);
        if ($endTime && !$timeoutDeadline) {
            $timeoutDeadline = date('H:i:s', strtotime($endTime) + $bufferMin * 60);
        }

        $result = $event->create([
            'title'               => trim($_POST['title']),
            'description'         => trim($_POST['description'] ?? ''),
            'event_date'          => $_POST['event_date'],
            'start_time'          => $_POST['start_time'],
            'late_threshold_time' => $_POST['late_threshold_time'],
            'end_time'            => $endTime ?: null,
            'timeout_deadline'    => $timeoutDeadline ?: null,
            'is_mandatory'        => isset($_POST['is_mandatory']) ? 1 : 0,
            'created_by'          => $_SESSION['user']['id'],
        ]);
        if ($result) {
            $message = 'Event created successfully.';
        } else {
            $error = 'Failed to create event. Please try again.';
        }
    }
}

$pageTitle = 'Create Event';
$baseUrl   = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Event — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Create Event</h1>
            <a href="manage_events.php" class="btn btn-outline dark">← Back to Events</a>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="card" style="max-width:620px;">
            <form method="POST" class="settings-form">
                <div class="form-group">
                    <label>Event Title <span class="req">*</span></label>
                    <input type="text" name="title" value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" placeholder="e.g. General Assembly" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3" placeholder="Optional event description..."><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Event Date <span class="req">*</span></label>
                        <input type="date" name="event_date" value="<?= htmlspecialchars($_POST['event_date'] ?? date('Y-m-d')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Start Time <span class="req">*</span></label>
                        <input type="time" name="start_time" value="<?= htmlspecialchars($_POST['start_time'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Late Threshold <span class="req">*</span></label>
                        <input type="time" name="late_threshold_time" value="<?= htmlspecialchars($_POST['late_threshold_time'] ?? '') ?>" required>
                        <small>Check-ins after this time are marked late</small>
                    </div>
                </div>

                <!-- Time-Out system fields -->
                <div class="form-row">
                    <div class="form-group">
                        <label>Event End Time</label>
                        <input type="time" name="end_time" value="<?= htmlspecialchars($_POST['end_time'] ?? '') ?>">
                        <small style="color:var(--text-muted);font-size:11px;">When the event finishes</small>
                    </div>
                    <div class="form-group">
                        <label>Time-Out Deadline</label>
                        <input type="time" name="timeout_deadline" value="<?= htmlspecialchars($_POST['timeout_deadline'] ?? '') ?>">
                        <small style="color:var(--text-muted);font-size:11px;">Leave blank → auto = End Time + buffer</small>
                    </div>
                    <div class="form-group">
                        <label>Grace Buffer (min)</label>
                        <input type="number" name="timeout_buffer" value="<?= (int)($_POST['timeout_buffer'] ?? 30) ?>" min="0" max="120" style="max-width:90px;">
                        <small style="color:var(--text-muted);font-size:11px;">Added to End Time if no deadline set</small>
                    </div>
                </div>

                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_mandatory" <?= (!isset($_POST['is_mandatory']) || isset($_POST['is_mandatory'])) ? 'checked' : '' ?>>
                        Mark as Mandatory Event
                    </label>
                </div>
                <div style="display:flex;gap:8px;margin-top:8px;">
                    <button type="submit" class="btn btn-primary">✅ Create Event</button>
                    <a href="manage_events.php" class="btn btn-outline dark">Cancel</a>
                </div>
            </form>
        </div>
    </main>
</div>
<?php include '../views/footer.php'; ?>
