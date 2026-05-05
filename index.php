<?php
// index.php — Attendance Terminal

session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/models/Event.php';
require_once __DIR__ . '/models/Duty.php';
require_once __DIR__ . '/models/Attendance.php';

$eventModel  = new Event();
$dutyModel   = new Duty();

$todayEvents = $eventModel->getTodayEvents();
$todayOic        = $dutyModel->getTodayScheduleByDay();
$todayAllOic     = $dutyModel->getTodayAllSchedules();
// Auto-mark is handled via JS background call to auto_update_controller.php
$activeTab        = $_GET['tab'] ?? 'meeting';
$thisWeekStart    = date('Y-m-d', strtotime('monday this week'));
$weekOicSchedule  = $dutyModel->getWeekScheduleWithProfiles($thisWeekStart);
// For attendance board — use first today event or selected
$selectedEventId  = (int)($_GET['event_id'] ?? ($todayEvents[0]['id'] ?? 0));
$attendanceCards  = $selectedEventId ? (new Attendance())->getEventAttendanceCards($selectedEventId) : [];
$selectedEvent    = null;
foreach ($todayEvents as $ev) { if ($ev['id'] == $selectedEventId) { $selectedEvent = $ev; break; } }

// Detect if a logged-in user reached this page without logging out
$loggedInUser = $_SESSION['user'] ?? null;
$dashboardUrl = null;
if ($loggedInUser) {
    $dashboardUrl = match($loggedInUser['role']) {
        'admin'   => 'admin/dashboard.php',
        'officer' => 'officer/dashboard.php',
        default   => 'member/dashboard.php',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Terminal — PITON Attendance System</title>
<link rel="stylesheet" href="public/css/style.css">
<style>
/* Warning banner for logged-in users who land on the terminal */
.session-warning {
    background: #fff3cd;
    border: 1.5px solid #f59e0b;
    color: #92400e;
    padding: 10px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
    flex-wrap: wrap;
}
.session-warning strong { font-weight: 700; }
.session-warning .sw-actions { display: flex; gap: 8px; }
</style>
</head>
<body>

<!-- ── Security warning banner: user is still logged in ── -->
<?php if ($loggedInUser): ?>
<div class="session-warning">
    <span>
        ⚠️ You are still logged in as
        <strong><?= htmlspecialchars($loggedInUser['first_name'] . ' ' . $loggedInUser['last_name']) ?></strong>
        (<?= ucfirst($loggedInUser['role']) ?>).
        The terminal is a public page — please log out or return to your dashboard.
    </span>
    <div class="sw-actions">
        <a href="<?= htmlspecialchars($dashboardUrl) ?>" class="btn btn-sm btn-primary">← Back to Dashboard</a>
        <a href="auth/logout_to_terminal.php" class="btn btn-sm btn-danger">🔒 Log Out</a>
    </div>
</div>
<?php endif; ?>

<header class="site-header">
    <div class="header-left">
        <div class="site-logo">
            <img src="public/piton-logo.png" alt="PITON" class="site-logo-img" style="height:32px;width:32px;object-fit:contain;display:block;flex-shrink:0;">
            <div>
                <span class="site-name">PITON</span>
                <span class="page-title-small">Attendance Terminal</span>
            </div>
        </div>
    </div>
    <div class="header-right">
        <?php if ($loggedInUser): ?>
            <a href="<?= htmlspecialchars($dashboardUrl) ?>" class="btn btn-outline">← Dashboard</a>
            <a href="auth/logout_to_terminal.php" class="btn btn-danger" style="font-size:13px;">🔒 Log Out</a>
        <?php else: ?>
            <a href="auth/login.php" class="btn btn-primary">Login</a>
            <a href="auth/register.php" class="btn btn-outline">Register</a>
        <?php endif; ?>
    </div>
</header>

<main class="terminal-main">
    <div class="terminal-container">
        <div class="terminal-header">
            <h2>📋 Attendance Check-In</h2>
            <div class="live-clock" id="liveClock"></div>
        </div>

        <!-- OIC Info Banner -->
        <?php if ($todayOic): ?>
        <div class="oic-banner">
            <div class="oic-label">Today's Officer In Charge</div>
            <div class="oic-name"><?= htmlspecialchars($todayOic['first_name'] . ' ' . $todayOic['last_name']) ?></div>
            <div class="oic-time"><?= date('g:i A', strtotime($todayOic['start_time'])) ?> – <?= date('g:i A', strtotime($todayOic['end_time'])) ?></div>
        </div>
        <?php endif; ?>

                <!-- Hello -->

        <!-- Tabs -->
        <div class="tab-nav">
            <a href="?tab=meeting" class="tab-btn <?= $activeTab === 'meeting' ? 'active' : '' ?>">📅 Meeting Attendance</a>
            <a href="?tab=oic" class="tab-btn <?= $activeTab === 'oic' ? 'active' : '' ?>">🎖️ OIC Duty Attendance</a>
            <a href="?tab=oic_schedule" class="tab-btn <?= $activeTab === 'oic_schedule' ? 'active' : '' ?>">📅 OIC Schedule</a>
            <a href="?tab=attendance_board" class="tab-btn <?= $activeTab === 'attendance_board' ? 'active' : '' ?>">📊 Attendance Board</a>
        </div>

        <!-- Meeting Tab -->
        <?php if ($activeTab === 'meeting'): ?>
        <div class="tab-content">
            <?php if (empty($todayEvents)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📭</div>
                    <p>No events scheduled for today.</p>
                </div>
            <?php else: ?>
                <div class="event-select-group">
                    <label>Select Event</label>
                    <select id="eventSelect" class="form-select" onchange="updateEventInfo(this.value)">
                        <option value="">— Choose an event —</option>
                        <?php foreach ($todayEvents as $ev): ?>
                            <option value="<?= $ev['id'] ?>"
                                data-timeout="<?= htmlspecialchars($ev['timeout_deadline'] ?? '') ?>"
                                data-endtime="<?= htmlspecialchars($ev['end_time'] ?? '') ?>"
                                data-date="<?= htmlspecialchars($ev['event_date']) ?>"
                                data-starttime="<?= htmlspecialchars($ev['start_time']) ?>">
                                <?= htmlspecialchars($ev['title']) ?>
                                (<?= date('g:i A', strtotime($ev['start_time'])) ?>
                                <?= $ev['end_time'] ? '–'.date('g:i A', strtotime($ev['end_time'])) : '' ?>)
                                <?= $ev['is_mandatory'] ? ' ★' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Timeout deadline info banner -->
                <div id="timeoutInfo" style="display:none;margin-bottom:12px;padding:8px 14px;border-radius:var(--radius);font-size:13px;background:#fff3cd;border:1px solid #f59e0b;color:#92400e;">
                    ⏰ Time-Out window closes at <strong id="timeoutDeadlineLabel"></strong>
                </div>

                <div class="checkin-form">
                    <div class="alert" id="meetingAlert" style="display:none;"></div>
                    <div class="form-group">
                        <label>Student ID</label>
                        <input type="text" id="meetingStudentId" placeholder="Enter your Student ID" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" id="meetingPassword" placeholder="Enter your password">
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <button class="btn btn-primary btn-lg" id="meetingBtn" onclick="submitMeeting()">
                            ✅ Time In
                        </button>
                        <button class="btn btn-outline dark btn-lg" id="checkoutBtn" onclick="submitCheckout()">
                            🚪 Time Out
                        </button>
                    </div>
                    <p style="font-size:11px;color:var(--text-muted);margin-top:8px;text-align:center;">
                        Enter your Student ID and password, then click the appropriate button.
                    </p>
                </div>
            <?php endif; ?>
        </div>

        <!-- OIC Tab -->

        <?php elseif ($activeTab === 'vacant'): ?>
        <div class="tab-content">
            <div class="checkin-form" style="max-width:580px;margin:0 auto;">

                <div style="background:var(--primary-pale);border:1.5px solid var(--primary);border-radius:var(--radius);padding:12px 14px;margin-bottom:18px;font-size:13px;line-height:1.6;">
                    <strong>📌 Permanent Weekly Schedule</strong><br>
                    Set your free time slots for each day of the week — this is your fixed class schedule
                    and applies every week for the whole school year. The attendance officer uses this
                    when assigning OIC duty. You can update it anytime if your schedule changes.
                </div>

                <div class="alert" id="vacantAlert" style="display:none;"></div>

                <!-- Login fields -->
                <div class="form-row" style="margin-bottom:16px;">
                    <div class="form-group">
                        <label>Student ID</label>
                        <input type="text" id="vacantStudentId" placeholder="Your Student ID" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" id="vacantPassword" placeholder="Your password">
                    </div>
                </div>

                <!-- Day availability grid -->
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-muted);margin-bottom:10px;">
                    Tick the days you are free — add up to 2 slots per day (must have a gap between them):
                </div>
                <div id="availGrid" style="margin-bottom:18px;">
                <?php
                $avDays = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
                foreach ($avDays as $avDay):
                ?>
                <div class="avail-row" id="row_<?= $avDay ?>" style="border:1px solid var(--border);border-radius:var(--radius);padding:10px 12px;margin-bottom:8px;transition:.15s;">
                    <!-- Day header row -->
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                        <input type="checkbox" id="chk_<?= $avDay ?>" class="day-chk"
                               data-day="<?= $avDay ?>" onchange="toggleDay('<?= $avDay ?>')"
                               style="width:16px;height:16px;cursor:pointer;accent-color:var(--primary);">
                        <label for="chk_<?= $avDay ?>" style="font-weight:700;min-width:95px;cursor:pointer;margin:0;font-size:14px;">
                            <?= $avDay ?>
                        </label>
                        <span id="notime_<?= $avDay ?>" style="font-size:12px;color:var(--text-muted);font-style:italic;">Not available</span>
                    </div>
                    <!-- Slot fields (hidden until checked) -->
                    <div id="slots_<?= $avDay ?>" class="hidden-times" style="padding-left:26px;">
                        <!-- Slot 1 -->
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:13px;">
                            <span style="color:var(--text-muted);font-size:11px;min-width:44px;">Slot 1</span>
                            <input type="time" id="start1_<?= $avDay ?>" value="08:00" style="flex:1;">
                            <span style="color:var(--text-muted);font-size:12px;">to</span>
                            <input type="time" id="end1_<?= $avDay ?>"   value="10:00" style="flex:1;">
                        </div>
                        <!-- Slot 2 toggle -->
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;font-size:12px;">
                            <input type="checkbox" id="chk2_<?= $avDay ?>" onchange="toggleSlot2('<?= $avDay ?>')"
                                   style="width:14px;height:14px;accent-color:var(--primary);">
                            <label for="chk2_<?= $avDay ?>" style="cursor:pointer;color:var(--text-muted);margin:0;">
                                + Add a second free slot (must have a gap between slots)
                            </label>
                        </div>
                        <!-- Slot 2 fields -->
                        <div id="slot2_<?= $avDay ?>" class="hidden-times" style="display:flex;align-items:center;gap:8px;font-size:13px;">
                            <span style="color:var(--text-muted);font-size:11px;min-width:44px;">Slot 2</span>
                            <input type="time" id="start2_<?= $avDay ?>" value="13:00" style="flex:1;">
                            <span style="color:var(--text-muted);font-size:12px;">to</span>
                            <input type="time" id="end2_<?= $avDay ?>"   value="15:00" style="flex:1;">
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                </div>

                <button class="btn btn-primary btn-full btn-lg" onclick="submitAvailability()">
                    💾 Save Weekly Schedule
                </button>
                <p style="font-size:11px;color:var(--text-muted);margin-top:10px;text-align:center;">
                    This replaces your previous schedule. You can re-submit whenever your free time changes.
                </p>
            </div>
        </div>

        <style>
        .hidden-times { display:none !important; }
        .show-times   { display:flex !important; }
        .avail-row.active { border-color:var(--primary); background:var(--primary-pale); }
        .avail-row.active label { color:var(--primary); }
        </style>

        <?php elseif ($activeTab === 'oic'): ?>
        <div class="tab-content">
            <?php if (empty($todayAllOic)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📭</div>
                    <p>No OIC duty assigned for today.</p>
                </div>
            <?php else: ?>
                <div class="alert" id="oicAlert" style="display:none;margin-bottom:12px;"></div>

                <?php foreach ($todayAllOic as $oicSlot): ?>
                <div style="border:1.5px solid var(--border);border-radius:var(--radius);padding:14px;margin-bottom:14px;">
                    <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px;">
                        <?php if (!empty($oicSlot['profile_picture'])): ?>
                            <img src="public/uploads/avatars/<?= htmlspecialchars($oicSlot['profile_picture']) ?>"
                                 style="width:44px;height:44px;border-radius:50%;object-fit:cover;border:2px solid var(--primary);">
                        <?php else: ?>
                            <div style="width:44px;height:44px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;flex-shrink:0;">
                                <?= strtoupper(substr($oicSlot['first_name'],0,1).substr($oicSlot['last_name'],0,1)) ?>
                            </div>
                        <?php endif; ?>
                        <div style="flex:1;">
                            <div style="font-weight:700;"><?= htmlspecialchars($oicSlot['first_name'].' '.$oicSlot['last_name']) ?></div>
                            <div style="font-size:12px;color:var(--text-muted);">
                                <?= htmlspecialchars($oicSlot['student_id']) ?> ·
                                <?= date('g:i A', strtotime($oicSlot['start_time'])) ?> – <?= date('g:i A', strtotime($oicSlot['end_time'])) ?>
                            </div>
                        </div>
                        <?php
                        $cStatus = $oicSlot['checkin_status'] ?? null;
                        if ($cStatus === 'present'): ?>
                            <span style="background:#dcfce7;color:#166534;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;">✓ Present</span>
                        <?php elseif ($cStatus === 'late'): ?>
                            <span style="background:#fef9c3;color:#854d0e;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;">⚠ Late</span>
                        <?php elseif ($cStatus === 'absent'): ?>
                            <span style="background:#fee2e2;color:#991b1b;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;">✗ Absent</span>
                        <?php else: ?>
                            <span style="background:#f1f5f9;color:#64748b;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:700;">– Pending</span>
                        <?php endif; ?>
                    </div>

                    <?php if (!$oicSlot['time_in'] && $cStatus !== 'absent'): ?>
                    <!-- Check-in form -->
                    <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end;">
                        <div class="form-group" style="margin:0;">
                            <label style="font-size:12px;">Student ID</label>
                            <input type="text" class="oic-sid" data-schedule="<?= $oicSlot['id'] ?>" placeholder="Student ID" autocomplete="off">
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label style="font-size:12px;">Password</label>
                            <input type="password" class="oic-pwd" data-schedule="<?= $oicSlot['id'] ?>" placeholder="Password">
                        </div>
                        <button class="btn btn-primary" onclick="submitOICAction('checkin', <?= $oicSlot['id'] ?>)">Check In</button>
                    </div>
                    <?php elseif ($oicSlot['time_in'] && !$oicSlot['time_out']): ?>
                    <!-- Check-out form -->
                    <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end;">
                        <div class="form-group" style="margin:0;">
                            <label style="font-size:12px;">Student ID</label>
                            <input type="text" class="oic-sid" data-schedule="<?= $oicSlot['id'] ?>" placeholder="Student ID" autocomplete="off">
                        </div>
                        <div class="form-group" style="margin:0;">
                            <label style="font-size:12px;">Password</label>
                            <input type="password" class="oic-pwd" data-schedule="<?= $oicSlot['id'] ?>" placeholder="Password">
                        </div>
                        <button class="btn btn-outline dark" onclick="submitOICAction('checkout', <?= $oicSlot['id'] ?>)">Check Out</button>
                    </div>
                    <div style="font-size:11px;color:var(--text-muted);margin-top:6px;">
                        Checked in at <?= $oicSlot['time_in'] ? date('g:i A', strtotime($oicSlot['time_in'])) : '—' ?>
                    </div>
                    <?php else: ?>
                    <div style="font-size:12px;color:var(--text-muted);">
                        <?= $oicSlot['time_in'] ? 'In: '.date('g:i A', strtotime($oicSlot['time_in'])) : '' ?>
                        <?= $oicSlot['time_out'] ? ' · Out: '.date('g:i A', strtotime($oicSlot['time_out'])) : '' ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>



        <?php elseif ($activeTab === 'upload_schedule'): ?>
        <!-- ═══════════════════════════════════════════════════════════════════
             UPLOAD SCHEDULE TAB — Upload image, officer reviews and approves
        ═══════════════════════════════════════════════════════════════════════ -->
        <div class="tab-content">
            <div class="checkin-form" style="max-width:560px;margin:0 auto;">

                <div style="background:var(--primary-pale);border:1.5px solid var(--primary);border-radius:var(--radius);padding:12px 14px;margin-bottom:18px;font-size:13px;line-height:1.6;">
                    <strong>📷 Upload Your Class Schedule</strong><br>
                    Take a photo of your printed class schedule or upload a screenshot.
                    The attendance officer will review your schedule and set your available time slots for OIC duty assignment.
                </div>

                <div class="alert" id="uploadAlert" style="display:none;"></div>

                <div class="form-row" style="margin-bottom:14px;">
                    <div class="form-group">
                        <label>Student ID</label>
                        <input type="text" id="uploadStudentId" placeholder="Your Student ID" autocomplete="off">
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" id="uploadPassword" placeholder="Your password">
                    </div>
                </div>

                <!-- Image upload area -->
                <div id="dropZone" style="border:2px dashed var(--primary);border-radius:var(--radius);padding:28px 16px;text-align:center;cursor:pointer;margin-bottom:14px;transition:.2s;"
                <div id="dropZone" style="border:2px dashed var(--primary);border-radius:var(--radius);padding:28px 16px;text-align:center;cursor:pointer;margin-bottom:14px;transition:.2s;"
                     onclick="document.getElementById('scheduleFile').click()"
                     ondragover="event.preventDefault();this.style.background='var(--primary-pale)'"
                     ondragleave="this.style.background=''"
                     ondrop="handleDrop(event)">
                    <div id="dropIcon" style="font-size:36px;margin-bottom:8px;">📸</div>
                    <div id="dropText" style="font-size:13px;color:var(--text-muted);">
                        Click to choose or drag & drop your schedule image<br>
                        <small>JPG or PNG · Max 5MB</small>
                    </div>
                    <input type="file" id="scheduleFile" accept="image/jpeg,image/png" style="display:none;"
                           onchange="previewScheduleImage(this)">
                </div>

                <!-- Image preview -->
                <div id="imagePreview" style="display:none;margin-bottom:14px;text-align:center;">
                    <img id="previewImg" style="max-width:100%;max-height:300px;border-radius:8px;border:1px solid var(--border);">
                    <div style="margin-top:8px;">
                        <button class="btn btn-sm btn-outline dark" onclick="clearScheduleImage()">✕ Remove</button>
                    </div>
                </div>

                <!-- Extracted slots preview (shown after upload) -->
                <div id="extractedPreview" style="display:none;margin-bottom:14px;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-muted);margin-bottom:8px;">
                        ✅ Extracted Free Slots (will be submitted for approval):
                    </div>
                    <div id="extractedSlots"></div>
                </div>

                <button class="btn btn-primary btn-full btn-lg" id="uploadBtn" onclick="submitScheduleUpload()">
                    📤 Upload Schedule
                </button>
                <p style="font-size:11px;color:var(--text-muted);margin-top:10px;text-align:center;">
                    An officer or admin will review and approve your schedule before it takes effect.
                </p>
            </div>
        </div>

        <style>
        #dropZone:hover { background: var(--primary-pale); }
        .extracted-pill {
            display:inline-block; background:#dcfce7; color:#166534;
            border:1px solid #86efac; border-radius:12px;
            padding:3px 10px; font-size:12px; font-weight:600; margin:3px;
        }
        </style>

        <?php elseif ($activeTab === 'oic_schedule'): ?>
        <!-- ═══════════════════════════════════════════════════════════════════
             OIC SCHEDULE TAB — Weekly grid of Officer In Charge assignments
        ═══════════════════════════════════════════════════════════════════════ -->
        <div class="tab-content">
            <style>
            /* OIC Grid Styles */
            .oic-grid-table { width:100%; border-collapse:collapse; font-size:11px; min-width:700px; }
            .oic-grid-table th, .oic-grid-table td { border:1px solid var(--border); padding:6px 8px; text-align:center; vertical-align:middle; }
            .oic-grid-table thead th { background:var(--primary); color:#fff; font-weight:700; font-size:10px; text-transform:uppercase; letter-spacing:.3px; }
            .oic-grid-table tbody td:first-child { font-weight:700; color:var(--text-muted); background:#f8fafc; white-space:nowrap; font-size:10px; }
            .oic-grid-table tbody tr:hover td { background:rgba(12,47,99,.04); }
            .today-col { background:rgba(12,47,99,.03); }
            
            /* Cell cards */
            .grid-cell-card { display:inline-flex; align-items:center; gap:5px; padding:4px 7px; border-radius:6px; font-size:10px; font-weight:600; width:100%; justify-content:center; }
            .gcc-present { background:#dcfce7; color:#166534; border:1px solid #86efac; }
            .gcc-late { background:#fef9c3; color:#854d0e; border:1px solid #fcd34d; }
            .gcc-absent { background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; }
            .gcc-none { background:#f8fafc; color:#94a3b8; border:1px dashed #cbd5e1; font-style:italic; }
            .gcc-sched { background:var(--primary-pale); color:var(--primary); border:1px solid var(--primary); }
            .grid-mini-avatar { width:20px; height:20px; border-radius:50%; object-fit:cover; flex-shrink:0; }
            .grid-initials { width:20px; height:20px; border-radius:50%; background:rgba(12,47,99,.15); display:inline-flex; align-items:center; justify-content:center; font-size:8px; font-weight:700; flex-shrink:0; }
            </style>

            <div style="font-size:14px;font-weight:700;color:var(--primary);margin-bottom:14px;">
                📅 OIC Schedule Grid — Week of <?= date('F j', strtotime($thisWeekStart)) ?> – <?= date('F j, Y', strtotime($thisWeekStart.' +6 days')) ?>
            </div>

            <?php
            // Build schedule grid data
            $gridDays = ['Monday','Tuesday','Wednesday','Thursday','Friday']; // Class days only
            $gridTimeSlots = [];
            for ($h = 8; $h < 17; $h++) {
                $gridTimeSlots[] = sprintf('%02d:00:00', $h);
            }
            
            // Organize schedules by day
            $gridByDay = [];
            foreach ($weekOicSchedule as $ws) {
                $gridByDay[$ws['day_of_week']][] = $ws;
            }
            ?>

            <div style="overflow-x:auto;">
            <table class="oic-grid-table">
                <thead>
                    <tr>
                        <th style="width:90px;">Time</th>
                        <?php foreach ($gridDays as $di => $d):
                            $dayDate = date('Y-m-d', strtotime($thisWeekStart.' +'.$di.' days'));
                            $isToday = ($dayDate === date('Y-m-d'));
                        ?>
                        <th class="<?= $isToday ? 'today-col' : '' ?>">
                            <?= substr($d,0,3) ?>
                            <div style="font-weight:400;font-size:9px;opacity:.8;"><?= date('M j', strtotime($dayDate)) ?></div>
                            <?php if ($isToday): ?><div style="font-size:8px;background:#fff3;border-radius:3px;padding:1px 4px;margin-top:2px;">Today</div><?php endif; ?>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($gridTimeSlots as $tIdx => $slotStart):
                    $slotEnd   = $gridTimeSlots[$tIdx+1] ?? sprintf('%02d:00:00', 17);
                    $slotLabel = date('g A', strtotime($slotStart));
                ?>
                <tr>
                    <td><?= $slotLabel ?></td>
                    <?php foreach ($gridDays as $di => $d):
                        $dayDate = date('Y-m-d', strtotime($thisWeekStart.' +'.$di.' days'));
                        $isToday = ($dayDate === date('Y-m-d'));

                        // Find schedule that covers this slot
                        $match = null;
                        foreach ($gridByDay[$d] ?? [] as $sched) {
                            if ($sched['start_time'] <= $slotStart && $sched['end_time'] > $slotStart) {
                                $match = $sched; break;
                            }
                        }
                    ?>
                    <td class="<?= $isToday ? 'today-col' : '' ?>">
                        <?php if ($match): ?>
                            <?php
                            $initials = strtoupper(substr($match['first_name'],0,1).substr($match['last_name'],0,1));
                            $cstatus  = $match['checkin_status'] ?? null;
                            $gccClass = match($cstatus) {
                                'present' => 'gcc-present',
                                'late'    => 'gcc-late',
                                'absent'  => 'gcc-absent',
                                default   => $isToday ? 'gcc-sched' : 'gcc-sched',
                            };
                            $statusIcon = match($cstatus) {
                                'present' => '✓',
                                'late'    => '⚠',
                                'absent'  => '✗',
                                default   => '•',
                            };
                            ?>
                            <div class="grid-cell-card <?= $gccClass ?>" title="<?= htmlspecialchars($match['first_name'].' '.$match['last_name']) ?> (<?= date('g:i A', strtotime($match['start_time'])) ?> – <?= date('g:i A', strtotime($match['end_time'])) ?>)">
                                <?php if (!empty($match['profile_picture'])): ?>
                                    <img src="public/uploads/avatars/<?= htmlspecialchars($match['profile_picture']) ?>"
                                         class="grid-mini-avatar">
                                <?php else: ?>
                                    <span class="grid-initials"><?= $initials ?></span>
                                <?php endif; ?>
                                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;">
                                    <?= $statusIcon ?> <?= htmlspecialchars($match['first_name']) ?>
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="grid-cell-card gcc-none">—</div>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <!-- Legend -->
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:16px;font-size:11px;">
                <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#dcfce7;border:1px solid #86efac;border-radius:3px;"></span>Present</span>
                <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#fef9c3;border:1px solid #fcd34d;border-radius:3px;"></span>Late</span>
                <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#fee2e2;border:1px solid #fca5a5;border-radius:3px;"></span>Absent</span>
                <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:var(--primary-pale);border:1px solid var(--primary);border-radius:3px;"></span>Scheduled</span>
                <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:3px;"></span>No assignment</span>
            </div>
        </div>

        <?php elseif ($activeTab === 'attendance_board'): ?>
        <!-- ═══════════════════════════════════════════════════════════════════
             ATTENDANCE BOARD TAB — Profile card grid for today's event
        ═══════════════════════════════════════════════════════════════════════ -->
        <div class="tab-content">
            <style>
            /* Event selector */
            .event-selector { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:20px; }
            .event-selector select { flex:1; min-width:200px; }

            /* Profile cards grid */
            .profile-card-grid {
                display:grid;
                grid-template-columns:repeat(auto-fill, minmax(150px, 1fr));
                gap:14px;
            }

            /* Individual profile card */
            .profile-card {
                background:#fff;
                border:2px solid var(--border);
                border-radius:12px;
                padding:16px 12px 14px;
                text-align:center;
                transition:box-shadow .2s, border-color .2s;
                position:relative;
                overflow:hidden;
            }
            .profile-card.status-present { border-color:#22c55e; }
            .profile-card.status-late    { border-color:#f59e0b; }
            .profile-card.status-absent  { border-color:#ef4444; }
            .profile-card.status-excused { border-color:#6366f1; }

            /* Status stripe at top */
            .profile-card::before {
                content:'';
                position:absolute; top:0; left:0; right:0; height:4px;
            }
            .profile-card.status-present::before { background:#22c55e; }
            .profile-card.status-late::before    { background:#f59e0b; }
            .profile-card.status-absent::before  { background:#ef4444; }
            .profile-card.status-excused::before { background:#6366f1; }

            /* Avatar in card */
            .card-avatar {
                width:72px; height:72px; border-radius:50%;
                margin:0 auto 10px;
                border:3px solid var(--border);
                overflow:hidden; display:flex; align-items:center; justify-content:center;
                font-size:24px; font-weight:700; color:#fff;
            }
            .profile-card.status-present .card-avatar { border-color:#22c55e; background:#22c55e; }
            .profile-card.status-late    .card-avatar { border-color:#f59e0b; background:#f59e0b; }
            .profile-card.status-absent  .card-avatar { border-color:#ef4444; background:#ef4444; }
            .profile-card.status-excused .card-avatar { border-color:#6366f1; background:#6366f1; }

            .card-avatar img { width:100%; height:100%; object-fit:cover; }

            .card-name { font-size:12px; font-weight:700; color:var(--text); line-height:1.3; margin-bottom:3px; }
            .card-sub  { font-size:10px; color:var(--text-muted); margin-bottom:8px; }
            .card-status-badge {
                display:inline-block; padding:3px 10px;
                border-radius:20px; font-size:10px; font-weight:700;
                text-transform:uppercase; letter-spacing:.4px;
            }
            .badge-present { background:#dcfce7; color:#166534; }
            .badge-late    { background:#fef9c3; color:#854d0e; }
            .badge-absent  { background:#fee2e2; color:#991b1b; }
            .badge-excused { background:#ede9fe; color:#4338ca; }

            .card-time { font-size:10px; color:var(--text-muted); margin-top:4px; }

            /* Summary bar */
            .attendance-summary {
                display:flex; gap:12px; flex-wrap:wrap;
                margin-bottom:16px; padding:12px 16px;
                background:var(--table-header); border-radius:var(--radius);
                font-size:13px;
            }
            .summary-item { display:flex; align-items:center; gap:6px; }
            .summary-dot  { width:10px; height:10px; border-radius:50%; flex-shrink:0; }

            /* Filter bar */
            .board-filters { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:14px; }
            .filter-chip { padding:4px 12px; border-radius:20px; font-size:12px; font-weight:600; cursor:pointer; border:1.5px solid var(--border); background:#fff; color:var(--text-muted); transition:.15s; }
            .filter-chip.active { border-color:var(--primary); background:var(--primary); color:#fff; }
            .filter-chip.f-present.active { background:#22c55e; border-color:#22c55e; }
            .filter-chip.f-late.active    { background:#f59e0b; border-color:#f59e0b; color:#000; }
            .filter-chip.f-absent.active  { background:#ef4444; border-color:#ef4444; }
            .filter-chip.f-excused.active { background:#6366f1; border-color:#6366f1; }
            </style>

            <?php if (empty($todayEvents)): ?>
                <div class="empty-state" style="padding:40px 20px;">
                    <div class="empty-icon">📭</div>
                    <p>No events scheduled for today.</p>
                </div>
            <?php else: ?>

            <!-- Event selector -->
            <div class="event-selector">
                <label style="font-weight:600;font-size:13px;white-space:nowrap;">Event:</label>
                <select onchange="location.href='?tab=attendance_board&event_id='+this.value">
                    <?php foreach ($todayEvents as $ev): ?>
                        <option value="<?= $ev['id'] ?>" <?= $ev['id']==$selectedEventId?'selected':'' ?>>
                            <?= htmlspecialchars($ev['title']) ?>
                            (<?= date('g:i A', strtotime($ev['start_time'])) ?>)
                            <?= $ev['is_mandatory'] ? ' ★' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($selectedEvent): ?>
                    <span style="font-size:12px;color:var(--text-muted);white-space:nowrap;">
                        Late after <?= date('g:i A', strtotime($selectedEvent['late_threshold_time'])) ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if (empty($attendanceCards) && $selectedEvent): ?>
                <div class="empty-state" style="padding:40px 20px;">
                    <div class="empty-icon">📋</div>
                    <p>No attendance records yet for this event.</p>
                </div>
            <?php elseif (!empty($attendanceCards)):
                // Count per status
                $counts = ['present'=>0,'late'=>0,'absent'=>0,'excused'=>0];
                foreach ($attendanceCards as $c) $counts[$c['status'] ?? 'absent']++;
                $total = count($attendanceCards);
            ?>

            <!-- Summary bar -->
            <div class="attendance-summary">
                <span style="font-weight:700;margin-right:4px;"><?= $total ?> Members</span>
                <div class="summary-item">
                    <div class="summary-dot" style="background:#22c55e;"></div>
                    <span>Present: <strong><?= $counts['present'] ?></strong></span>
                </div>
                <div class="summary-item">
                    <div class="summary-dot" style="background:#f59e0b;"></div>
                    <span>Late: <strong><?= $counts['late'] ?></strong></span>
                </div>
                <div class="summary-item">
                    <div class="summary-dot" style="background:#ef4444;"></div>
                    <span>Absent: <strong><?= $counts['absent'] ?></strong></span>
                </div>
                <div class="summary-item">
                    <div class="summary-dot" style="background:#6366f1;"></div>
                    <span>Excused: <strong><?= $counts['excused'] ?></strong></span>
                </div>
            </div>

            <!-- Filter chips -->
            <div class="board-filters">
                <button class="filter-chip active" onclick="filterCards('all', this)">All (<?= $total ?>)</button>
                <button class="filter-chip f-present" onclick="filterCards('present', this)">✓ Present (<?= $counts['present'] ?>)</button>
                <button class="filter-chip f-late"    onclick="filterCards('late', this)">⚠ Late (<?= $counts['late'] ?>)</button>
                <button class="filter-chip f-absent"  onclick="filterCards('absent', this)">✗ Absent (<?= $counts['absent'] ?>)</button>
                <button class="filter-chip f-excused" onclick="filterCards('excused', this)">◎ Excused (<?= $counts['excused'] ?>)</button>
            </div>

            <!-- Profile card grid -->
            <div class="profile-card-grid" id="profileCardGrid">
                <?php foreach ($attendanceCards as $card):
                    $status  = $card['status'] ?? 'absent';
                    $initials = strtoupper(substr($card['first_name'],0,1).substr($card['last_name'],0,1));
                    $checkin = $card['check_in_time'] ? date('g:i A', strtotime($card['check_in_time'])) : null;
                ?>
                <div class="profile-card status-<?= $status ?>" data-status="<?= $status ?>">
                    <div class="card-avatar">
                        <?php if (!empty($card['profile_picture'])): ?>
                            <img src="public/uploads/avatars/<?= htmlspecialchars($card['profile_picture']) ?>"
                                 alt="<?= htmlspecialchars($card['first_name']) ?>">
                        <?php else: ?>
                            <?= $initials ?>
                        <?php endif; ?>
                    </div>
                    <div class="card-name">
                        <?= htmlspecialchars($card['first_name']) ?><br>
                        <?= htmlspecialchars($card['last_name']) ?>
                    </div>
                    <div class="card-sub">
                        <?= htmlspecialchars($card['year_level']) ?> · <?= htmlspecialchars($card['section']) ?>
                    </div>
                    <span class="card-status-badge badge-<?= $status ?>">
                        <?= $status === 'present' ? '✓ Present'
                          : ($status === 'late'    ? '⚠ Late'
                          : ($status === 'excused' ? '◎ Excused'
                          : '✗ Absent')) ?>
                    </span>
                    <?php if ($checkin): ?>
                        <div class="card-time">Checked in <?= $checkin ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php endif; ?>

    </div>
</main>

<footer class="site-footer">
    <p>&copy; <?= date('Y') ?> PITON — PITON Attendance Monitoring System</p>
</footer>

<script src="public/js/script.js"></script>
<script>
function updateClock() {
    const now = new Date();
    document.getElementById('liveClock').textContent =
        now.toLocaleTimeString('en-PH', {hour:'2-digit', minute:'2-digit', second:'2-digit'});
}
setInterval(updateClock, 1000);
updateClock();

function updateEventInfo(eventId) {
    const sel     = document.getElementById('eventSelect');
    const opt     = sel.options[sel.selectedIndex];
    const info    = document.getElementById('timeoutInfo');
    const label   = document.getElementById('timeoutDeadlineLabel');
    const timeout = opt ? opt.dataset.timeout : '';
    const evDate  = opt ? opt.dataset.date   : '';

    if (timeout && evDate) {
        // Parse "HH:MM:SS" + date into a display label
        const [h, m] = timeout.split(':');
        const hr     = parseInt(h);
        const ampm   = hr >= 12 ? 'PM' : 'AM';
        const hr12   = hr > 12 ? hr - 12 : (hr === 0 ? 12 : hr);
        const padM   = m.padStart(2,'0');
        label.textContent = `${hr12}:${padM} ${ampm}`;
        info.style.display = 'block';

        // Check if window already expired
        const deadlineTs = new Date(`${evDate}T${timeout}`).getTime();
        if (Date.now() > deadlineTs) {
            info.style.background = '#fee2e2';
            info.style.borderColor = '#fca5a5';
            info.style.color = '#991b1b';
            info.innerHTML = '⛔ Time-Out window has <strong>expired</strong> (was ' + label.textContent + '). Late or absent members may be fined.';
            const cob = document.getElementById('checkoutBtn');
            if (cob) { cob.disabled = true; cob.textContent = '⛔ Time-Out Closed'; }
        }
    } else {
        info.style.display = 'none';
    }
}

async function submitMeeting() {
    const eventId   = document.getElementById('eventSelect').value;
    const studentId = document.getElementById('meetingStudentId').value.trim();
    const password  = document.getElementById('meetingPassword').value;
    const btn       = document.getElementById('meetingBtn');
    const alertEl   = document.getElementById('meetingAlert');

    if (!eventId)             { showAlert(alertEl, 'Please select an event.', 'error'); return; }
    if (!studentId||!password){ showAlert(alertEl, 'Please fill in all fields.', 'error'); return; }

    btn.disabled = true; btn.textContent = 'Recording...';
    const fd = new FormData();
    fd.append('action', 'checkin');
    fd.append('event_id', eventId);
    fd.append('student_id', studentId);
    fd.append('password', password);

    try {
        const raw  = await fetch('controllers/attendance_controller.php', {method:'POST', body:fd, cache:'no-store'});
        const text = await raw.text();
        const data = JSON.parse(text.trim());
        const msg  = data.success ? '✅ Time-In recorded: ' + (data.status||'').toUpperCase() : (data.message || 'Failed.');
        showAlert(alertEl, msg, data.success ? 'success' : 'error');
        if (data.success) {
            document.getElementById('meetingStudentId').value = '';
            document.getElementById('meetingPassword').value  = '';
        }
    } catch(e) {
        showAlert(alertEl, 'Network error. Please try again.', 'error');
    }
    btn.disabled = false; btn.textContent = '✅ Time In';
}

async function submitCheckout() {
    const eventId   = document.getElementById('eventSelect').value;
    const studentId = document.getElementById('meetingStudentId').value.trim();
    const password  = document.getElementById('meetingPassword').value;
    const btn       = document.getElementById('checkoutBtn');
    const alertEl   = document.getElementById('meetingAlert');

    if (!eventId)             { showAlert(alertEl, 'Please select an event.', 'error'); return; }
    if (!studentId||!password){ showAlert(alertEl, 'Please enter your Student ID and password.', 'error'); return; }

    btn.disabled = true; btn.textContent = 'Recording...';
    const fd = new FormData();
    fd.append('action', 'checkout');
    fd.append('event_id', eventId);
    fd.append('student_id', studentId);
    fd.append('password', password);

    try {
        const raw  = await fetch('controllers/attendance_controller.php', {method:'POST', body:fd, cache:'no-store'});
        const text = await raw.text();
        const data = JSON.parse(text.trim());
        const type = data.success ? 'success' : (data.status === 'no_timeout' ? 'error' : 'error');
        const msg  = data.success ? '🚪 Time-Out recorded at ' + (data.time_out||'') : (data.message || 'Failed.');
        showAlert(alertEl, msg, type);
        if (data.success) {
            document.getElementById('meetingStudentId').value = '';
            document.getElementById('meetingPassword').value  = '';
        }
    } catch(e) {
        showAlert(alertEl, 'Network error. Please try again.', 'error');
    }
    btn.disabled = false; btn.textContent = '🚪 Time Out';
}

async function submitOICAction(action, scheduleId) {
    const alertEl  = document.getElementById('oicAlert');
    const sidEl    = document.querySelector('.oic-sid[data-schedule="'+scheduleId+'"]');
    const pwdEl    = document.querySelector('.oic-pwd[data-schedule="'+scheduleId+'"]');
    if (!sidEl || !pwdEl) return;
    const studentId = sidEl.value.trim();
    const password  = pwdEl.value;

    if (!studentId || !password) {
        if (alertEl) { alertEl.style.display='block'; alertEl.className='alert alert-error'; alertEl.textContent='Please fill in Student ID and password.'; }
        return;
    }

    const endpoint = action === 'checkin' ? 'oic_checkin' : 'oic_checkout';
    const fd = new FormData();
    fd.append('action',      endpoint);
    fd.append('schedule_id', scheduleId);
    fd.append('student_id',  studentId);
    fd.append('password',    password);

    try {
        const res  = await fetch('controllers/duty_controller.php', {method:'POST', body:fd});
        const data = await res.json();
        const msg  = data.success
            ? (action==='checkin' ? 'Checked in — ' + (data.status||'').toUpperCase() : 'Checked out successfully.')
            : (data.message || 'Failed.');
        if (alertEl) {
            alertEl.style.display = 'block';
            alertEl.className     = 'alert alert-' + (data.success ? 'success' : 'error');
            alertEl.textContent   = msg;
        }
        if (data.success) { setTimeout(() => location.reload(), 1500); }
        pwdEl.value = '';
    } catch(err) {
        if (alertEl) { alertEl.style.display='block'; alertEl.className='alert alert-error'; alertEl.textContent='Network error. Try again.'; }
    }
}

// legacy alias
function submitOIC() { submitOICAction('checkin', document.getElementById('oicScheduleId')?.value); }

function showAlert(el, msg, type) {
    el.style.display = 'block';
    el.className = 'alert alert-' + type;
    el.textContent = msg;
    setTimeout(() => { el.style.display = 'none'; }, 6000);
}

// ── Availability Tab ─────────────────────────────────────────────────────────
function toggleDay(day) {
    const chk    = document.getElementById('chk_'    + day);
    const slots  = document.getElementById('slots_'  + day);
    const notime = document.getElementById('notime_' + day);
    const row    = document.getElementById('row_'    + day);
    if (chk.checked) {
        slots.classList.remove('hidden-times');
        slots.classList.add('show-times');
        if (notime) notime.style.display = 'none';
        row.classList.add('active');
    } else {
        slots.classList.add('hidden-times');
        slots.classList.remove('show-times');
        if (notime) notime.style.display = '';
        row.classList.remove('active');
        // Also uncheck slot 2
        const chk2 = document.getElementById('chk2_' + day);
        if (chk2) { chk2.checked = false; toggleSlot2(day); }
    }
}

function toggleSlot2(day) {
    const chk2  = document.getElementById('chk2_'   + day);
    const slot2 = document.getElementById('slot2_'  + day);
    if (!slot2) return;
    if (chk2.checked) {
        slot2.classList.remove('hidden-times');
        slot2.classList.add('show-times');
    } else {
        slot2.classList.add('hidden-times');
        slot2.classList.remove('show-times');
    }
}

async function submitAvailability() {
    const studentId = document.getElementById('vacantStudentId').value.trim();
    const password  = document.getElementById('vacantPassword').value;

    if (!studentId || !password) {
        showVacantAlert('Please enter your Student ID and password.', 'error');
        return;
    }

    const days  = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    const slots = [];

    for (const day of days) {
        const chk = document.getElementById('chk_' + day);
        if (!chk || !chk.checked) continue;

        // Slot 1
        const s1 = document.getElementById('start1_' + day).value;
        const e1 = document.getElementById('end1_'   + day).value;
        if (!s1 || !e1 || s1 >= e1) {
            showVacantAlert('Check Slot 1 times for ' + day + ' — end must be after start.', 'error');
            return;
        }
        slots.push({ day, slot: 1, start: s1, end: e1 });

        // Slot 2 (optional)
        const chk2 = document.getElementById('chk2_' + day);
        if (chk2 && chk2.checked) {
            const s2 = document.getElementById('start2_' + day).value;
            const e2 = document.getElementById('end2_'   + day).value;
            if (!s2 || !e2 || s2 >= e2) {
                showVacantAlert('Check Slot 2 times for ' + day + ' — end must be after start.', 'error');
                return;
            }
            // Client-side gap check: slot 2 must start after slot 1 ends
            if (s2 <= e1) {
                showVacantAlert('On ' + day + ': Slot 2 must start after Slot 1 ends (there must be a gap between them).', 'error');
                return;
            }
            slots.push({ day, slot: 2, start: s2, end: e2 });
        }
    }

    if (slots.length === 0) {
        showVacantAlert('Please tick at least one day you are available.', 'error');
        return;
    }

    const fd = new FormData();
    fd.append('action',     'save_availability');
    fd.append('student_id', studentId);
    fd.append('password',   password);
    fd.append('slots',      JSON.stringify(slots));

    try {
        const res  = await fetch('controllers/duty_controller.php', { method: 'POST', body: fd });
        const data = await res.json();
        showVacantAlert(data.message, data.success ? 'success' : 'error');
        if (data.success) {
            document.getElementById('vacantPassword').value = '';
        }
    } catch (err) {
        showVacantAlert('Network error. Please try again.', 'error');
    }
}



// ── Schedule Upload Tab ───────────────────────────────────────────────────────
function previewScheduleImage(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('previewImg').src = e.target.result;
        document.getElementById('imagePreview').style.display = 'block';
        document.getElementById('dropZone').style.display = 'none';
        document.getElementById('extractedPreview').style.display = 'none';
    };
    reader.readAsDataURL(input.files[0]);
}

function clearScheduleImage() {
    document.getElementById('scheduleFile').value = '';
    document.getElementById('imagePreview').style.display = 'none';
    document.getElementById('dropZone').style.display = 'block';
    document.getElementById('extractedPreview').style.display = 'none';
}

function handleDrop(e) {
    e.preventDefault();
    document.getElementById('dropZone').style.background = '';
    const file = e.dataTransfer.files[0];
    if (!file) return;
    const input = document.getElementById('scheduleFile');
    const dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    previewScheduleImage(input);
}

async function submitScheduleUpload() {
    const studentId = document.getElementById('uploadStudentId').value.trim();
    const password  = document.getElementById('uploadPassword').value;
    const fileInput = document.getElementById('scheduleFile');
    const alertEl   = document.getElementById('uploadAlert');
    const btn       = document.getElementById('uploadBtn');

    if (!studentId || !password) {
        showUploadAlert('Please enter your Student ID and password.', 'error'); return;
    }
    if (!fileInput.files || !fileInput.files[0]) {
        showUploadAlert('Please select a schedule image.', 'error'); return;
    }

    btn.disabled = true;
    btn.textContent = '⏳ Uploading...';
    showUploadAlert('Uploading your schedule for officer review...', 'success');

    const fd = new FormData();
    fd.append('action',          'upload_schedule');
    fd.append('student_id',      studentId);
    fd.append('password',        password);
    fd.append('schedule_image',  fileInput.files[0]);

    try {
        const res  = await fetch('controllers/schedule_upload_controller.php', {method:'POST', body:fd});
        const data = await res.json();

        if (data.success) {
            showUploadAlert('✅ ' + data.message, 'success');
            document.getElementById('uploadPassword').value = '';

            const container = document.getElementById('extractedSlots');

            if (data.slots && data.slots.length > 0) {
                // Group by day for cleaner display
                const byDay = {};
                data.slots.forEach(sl => {
                    if (!byDay[sl.day]) byDay[sl.day] = [];
                    byDay[sl.day].push(sl);
                });

                let html = '';
                if (data.occupied_count !== undefined) {
                    html += `<p style="font-size:12px;color:var(--text-muted);margin-bottom:8px;">
                        Detected <strong>${data.occupied_count}</strong> occupied block(s) in your schedule.
                        The following slots are confirmed vacant:
                    </p>`;
                }

                const dayOrder = ['Monday','Tuesday','Wednesday','Thursday','Friday'];
                dayOrder.forEach(day => {
                    if (!byDay[day]) return;
                    html += `<div style="margin-bottom:6px;">
                        <span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--primary);min-width:80px;display:inline-block;">${day}</span>`;
                    byDay[day].forEach(sl => {
                        html += `<span class="extracted-pill">${sl.start}–${sl.end}</span>`;
                    });
                    html += '</div>';
                });

                container.innerHTML = html;
            } else {
                container.innerHTML = `
                    <div style="padding:12px;background:#fff3cd;border:1px solid #fcd34d;border-radius:6px;font-size:13px;color:#92400e;">
                        ⚠️ No vacant slots were found — your schedule appears fully booked,
                        or the image could not be read clearly.<br>
                        <small>The officer will review the uploaded image and set your availability manually.</small>
                    </div>`;
            }
            document.getElementById('extractedPreview').style.display = 'block';
        } else {
            showUploadAlert('❌ ' + data.message, 'error');
        }
    } catch(err) {
        showUploadAlert('Network error. Please try again.', 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = '📤 Upload Schedule';
    }
}

// Auto-update attendance on every page load (non-blocking background call)
(function() {
    fetch('controllers/auto_update_controller.php', {
        method: 'POST',
        cache: 'no-store'
    }).catch(() => {}); // silent — don't disrupt the page if it fails
})();

function showUploadAlert(msg, type) {
    const el = document.getElementById('uploadAlert');
    if (!el) return;
    el.style.display = 'block';
    el.className = 'alert alert-' + type;
    el.textContent = msg;
}

function filterCards(status, btn) {
    // Update active chip
    document.querySelectorAll('.filter-chip').forEach(c => c.classList.remove('active'));
    btn.classList.add('active');

    // Show/hide cards
    document.querySelectorAll('.profile-card').forEach(card => {
        if (status === 'all' || card.dataset.status === status) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
}

function showVacantAlert(msg, type) {
    const el = document.getElementById('vacantAlert');
    if (!el) return;
    el.style.display = 'block';
    el.className = 'alert alert-' + type;
    el.textContent = msg;
    setTimeout(() => { el.style.display = 'none'; }, 6000);
}

</script>
</body>
</html>
