<?php
// reset_admin.php
// ─────────────────────────────────────────────────────────────────────────────
// Run this ONCE if you cannot log in as admin.
// Open: http://localhost/attendance-system/reset_admin.php
// Then DELETE this file immediately after use.
// ─────────────────────────────────────────────────────────────────────────────

require_once __DIR__ . '/config/database.php';

$newPassword = 'Admin@1234';
$hash        = password_hash($newPassword, PASSWORD_DEFAULT);

$db   = getDB();
$stmt = $db->prepare("UPDATE users SET password = ? WHERE student_id = 'ADMIN001'");
$ok   = $stmt->execute([$hash]);

if ($ok && $stmt->rowCount() > 0) {
    echo "<h2 style='color:green;font-family:sans-serif;'>✅ Admin password reset!</h2>";
    echo "<p style='font-family:sans-serif;'>Student ID: <strong>ADMIN001</strong><br>New password: <strong>$newPassword</strong></p>";
    echo "<p style='font-family:sans-serif;color:red;'><strong>⚠ Delete this file (reset_admin.php) immediately after logging in!</strong></p>";
    echo "<p style='font-family:sans-serif;'><a href='auth/login.php'>→ Go to Login</a></p>";
} else {
    echo "<h2 style='color:red;font-family:sans-serif;'>❌ Failed — ADMIN001 not found in database.</h2>";
    echo "<p style='font-family:sans-serif;'>Make sure you have imported schema.sql first.</p>";
}
?>
