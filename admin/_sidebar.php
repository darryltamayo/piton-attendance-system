<?php
// admin/_sidebar.php
$current = basename($_SERVER['PHP_SELF']);
?>
<nav class="sidebar">
    <div class="sidebar-section">Admin</div>
    <a href="dashboard.php" class="sidebar-link <?= $current==='dashboard.php'?'active':'' ?>">🏠 Dashboard</a>
    <a href="approve_users.php" class="sidebar-link <?= $current==='approve_users.php'?'active':'' ?>">👤 Approve Users</a>
    <a href="approve_schedules.php" class="sidebar-link <?= $current==='approve_schedules.php'?'active':'' ?>">📷 Schedule Approvals</a>
    <a href="approve_profile_updates.php" class="sidebar-link <?= $current==='approve_profile_updates.php'?'active':'' ?>">✏️ Profile Updates</a>
    <a href="manage_users.php" class="sidebar-link <?= $current==='manage_users.php'?'active':'' ?>">👥 Manage Users</a>
    <a href="manage_fines.php" class="sidebar-link <?= $current==='manage_fines.php'?'active':'' ?>">💰 Manage Fines</a>
    <a href="fine_settings.php" class="sidebar-link <?= $current==='fine_settings.php'?'active':'' ?>">⚙️ Fine Settings</a>
    <a href="reset_password.php" class="sidebar-link <?= $current==='reset_password.php'?'active':'' ?>">🔑 Password Management</a>

    <div class="sidebar-section">Events</div>
    <a href="create_event.php" class="sidebar-link <?= $current==='create_event.php'?'active':'' ?>">➕ Create Event</a>
    <a href="manage_events.php" class="sidebar-link <?= $current==='manage_events.php'?'active':'' ?>">📅 Manage Events</a>
    <a href="attendance_sheet.php" class="sidebar-link <?= $current==='attendance_sheet.php'?'active':'' ?>">📋 Attendance Sheet</a>
    <a href="oic_schedule.php" class="sidebar-link <?= $current==='oic_schedule.php'?'active':'' ?>">📊 OIC Schedule Grid</a>
    <a href="assign_duty.php" class="sidebar-link <?= $current==='assign_duty.php'?'active':'' ?>">🗓️ Assign OIC Duty</a>

    <div class="sidebar-section">Reports</div>
    <a href="print_attendance.php" class="sidebar-link <?= $current==='print_attendance.php'?'active':'' ?>">🖨️ Print Reports</a>

    <div class="sidebar-section">My Account</div>
    <a href="my_availability.php" class="sidebar-link <?= $current==='my_availability.php'?'active':'' ?>">📅 My Availability</a>

    <div class="sidebar-section">Navigation</div>
    <a href="../auth/logout_to_terminal.php" class="sidebar-link" onclick="return confirm('This will log you out and open the Attendance Terminal. Continue?')">🖥️ Attendance Terminal</a>
</nav>
