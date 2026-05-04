<?php
// member/_sidebar.php
$current = basename($_SERVER['PHP_SELF']);
?>
<nav class="sidebar">
    <div class="sidebar-section">My Account</div>
    <a href="dashboard.php" class="sidebar-link <?= $current==='dashboard.php'?'active':'' ?>">🏠 Dashboard</a>
    <a href="attendance_history.php" class="sidebar-link <?= $current==='attendance_history.php'?'active':'' ?>">📋 Attendance History</a>
    <a href="fine_history.php" class="sidebar-link <?= $current==='fine_history.php'?'active':'' ?>">💰 My Fines</a>
    <a href="my_availability.php" class="sidebar-link <?= $current==='my_availability.php'?'active':'' ?>">📅 My Availability</a>
    <a href="update_profile.php" class="sidebar-link <?= $current==='update_profile.php'?'active':'' ?>">✏️ Profile Update</a>
    <a href="change_password.php" class="sidebar-link <?= $current==='change_password.php'?'active':'' ?>">🔑 Change Password</a>
    <div class="sidebar-section">Navigation</div>
    <a href="../auth/logout_to_terminal.php" class="sidebar-link" onclick="return confirm('This will log you out and open the Attendance Terminal. Continue?')">🖥️ Attendance Terminal</a>
</nav>
