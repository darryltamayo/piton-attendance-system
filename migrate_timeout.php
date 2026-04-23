<?php
// migrate_timeout.php — Run ONCE to add Time-In/Time-Out columns
// Open: http://localhost/attendance-system/migrate_timeout.php
// DELETE this file immediately after running.

require_once __DIR__ . '/config/database.php';
$db = getDB();
$results = [];

$migrations = [
    "ALTER TABLE events ADD COLUMN IF NOT EXISTS end_time TIME NULL AFTER late_threshold_time"
        => "events.end_time",
    "ALTER TABLE events ADD COLUMN IF NOT EXISTS timeout_deadline TIME NULL AFTER end_time"
        => "events.timeout_deadline",
    "ALTER TABLE event_attendance ADD COLUMN IF NOT EXISTS check_out_time TIMESTAMP NULL AFTER check_in_time"
        => "event_attendance.check_out_time",
    "ALTER TABLE event_attendance MODIFY COLUMN status ENUM('present','late','absent','excused','no_timeout') DEFAULT 'absent'"
        => "event_attendance.status ENUM (added no_timeout)",
    "ALTER TABLE duty_attendance MODIFY COLUMN status ENUM('present','late','absent','no_timeout') DEFAULT 'absent'"
        => "duty_attendance.status ENUM (added no_timeout)",
    "INSERT INTO fine_settings (reason, amount) VALUES ('event_no_timeout', 25.00), ('oic_no_timeout', 35.00) ON DUPLICATE KEY UPDATE amount = VALUES(amount)"
        => "fine_settings: event_no_timeout + oic_no_timeout",
];

foreach ($migrations as $sql => $label) {
    try {
        $db->exec($sql);
        $results[] = ['ok', "✅ $label"];
    } catch (PDOException $e) {
        $results[] = ['err', "❌ $label — " . $e->getMessage()];
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>Timeout Migration</title>
<style>body{font-family:sans-serif;max-width:700px;margin:40px auto;padding:0 20px;}
.ok{color:#166534;background:#dcfce7;padding:10px 14px;border-radius:6px;margin:6px 0;}
.err{color:#991b1b;background:#fee2e2;padding:10px 14px;border-radius:6px;margin:6px 0;}
h2{color:#0C2F63;}</style>
</head>
<body>
<h2>⏱ Time-Out System Migration</h2>
<?php foreach ($results as [$type, $msg]): ?>
    <div class="<?= $type ?>"><?= htmlspecialchars($msg) ?></div>
<?php endforeach; ?>
<p style="margin-top:20px;color:red;font-weight:bold;">⚠️ Delete migrate_timeout.php now!</p>
<p><a href="admin/dashboard.php">← Back to Admin</a></p>
</body>
</html>
