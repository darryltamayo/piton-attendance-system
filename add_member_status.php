<?php
// add_member_status.php
// Run ONCE to add the member_status column to your existing database.
// Open: http://localhost/attendance-system/add_member_status.php
// DELETE this file immediately after running it.

require_once __DIR__ . '/config/database.php';
$db = getDB();

$results = [];

try {
    // Check if column already exists
    $check = $db->query("SHOW COLUMNS FROM users LIKE 'member_status'");
    if ($check->rowCount() > 0) {
        $results[] = ['ok', "Column 'member_status' already exists — nothing to do."];
    } else {
        $db->exec(
            "ALTER TABLE users
             ADD COLUMN member_status ENUM('active','kickout') DEFAULT 'active'
             COMMENT 'active=normal, kickout=soft-removed history preserved'
             AFTER role"
        );
        $results[] = ['ok', "Column 'member_status' added successfully."];
    }

    // Set all existing approved users to active
    $updated = $db->exec("UPDATE users SET member_status = 'active' WHERE member_status IS NULL");
    $results[] = ['ok', "Set $updated existing user(s) to 'active'."];

    $results[] = ['ok', "Done! You can now delete this file."];

} catch (PDOException $e) {
    $results[] = ['err', "Error: " . $e->getMessage()];
}
?>
<!DOCTYPE html>
<html>
<head>
<title>Add member_status column</title>
<style>
body{font-family:sans-serif;max-width:600px;margin:40px auto;padding:0 20px;}
.ok {color:#166534;background:#dcfce7;padding:10px 14px;border-radius:6px;margin:8px 0;}
.err{color:#991b1b;background:#fee2e2;padding:10px 14px;border-radius:6px;margin:8px 0;}
</style>
</head>
<body>
<h2>Database Migration: member_status</h2>
<?php foreach ($results as [$type, $msg]): ?>
    <div class="<?= $type ?>"><?= htmlspecialchars($msg) ?></div>
<?php endforeach; ?>
<p style="color:red;font-weight:bold;margin-top:20px;">
    ⚠️ DELETE this file (add_member_status.php) now!
</p>
<p><a href="admin/dashboard.php">← Back to Admin</a></p>
</body>
</html>
