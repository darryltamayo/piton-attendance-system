<?php
// officer/assign_duty.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer'); // officers + admins

require_once __DIR__ . '/../models/Duty.php';
require_once __DIR__ . '/../models/User.php';

$dutyModel = new Duty();
$userModel = new User();
$role      = $_SESSION['user']['role'];

$message = '';
$error   = '';

// Which week are we viewing/editing? Default = this week's Monday
$weekStart = $_GET['week'] ?? date('Y-m-d', strtotime('monday this week'));
// Ensure it's always a Monday
$weekStart = date('Y-m-d', strtotime('monday this week', strtotime($weekStart)));
$weekEnd   = date('Y-m-d', strtotime($weekStart . ' +6 days'));

// ── Handle actions ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Delete a single slot
    if (isset($_POST['delete_id'])) {
        $dutyModel->delete((int)$_POST['delete_id']);
        $message = 'Duty slot removed.';

    // Auto-assign full week
    } elseif (isset($_POST['auto_assign'])) {
        $ws         = $_POST['week_start'];
        $allMembers  = array_values(array_filter($userModel->getAllApproved(), fn($u) => $u['role'] !== 'admin'));
        $startTime   = ($_POST['auto_start'] ?? '08:00') . ':00';
        $endTime     = ($_POST['auto_end']   ?? '17:00') . ':00';
        $suggestions = $dutyModel->autoSuggest($ws, $allMembers, $startTime, $endTime);
        if (empty($suggestions)) {
            $error = 'No unassigned days this week, or no available members.';
        } else {
            $result  = $dutyModel->bulkAssign($suggestions, $ws, $_SESSION['user']['id']);
            $message = "Auto-assigned {$result['assigned']} slot(s).";
            if ($result['skipped']) $message .= " {$result['skipped']} skipped (conflict).";
            $weekStart = $ws;
        }

    // Manual single assignment
    } elseif (isset($_POST['user_id'])) {
        $ws = $_POST['week_start'] ?? $weekStart;
        if (empty($_POST['user_id']) || empty($_POST['day_of_week']) || empty($_POST['start_time']) || empty($_POST['end_time'])) {
            $error = 'Please fill in all fields.';
        } elseif ($_POST['start_time'] >= $_POST['end_time']) {
            $error = 'End time must be after start time.';
        } else {
            $result = $dutyModel->assign([
                'user_id'     => (int)$_POST['user_id'],
                'day_of_week' => $_POST['day_of_week'],
                'week_start'  => $ws,
                'start_time'  => $_POST['start_time'] . ':00',
                'end_time'    => $_POST['end_time']   . ':00',
                'notes'       => trim($_POST['notes'] ?? ''),
                'created_by'  => $_SESSION['user']['id'],
            ]);
            $message = $result['message'];
            if (!$result['success']) $error = $result['message'];
            $weekStart = $ws;
        }
    }
}

$schedules  = $dutyModel->getWeekSchedule($weekStart);
$loadSummary = $dutyModel->getWeekLoadSummary($weekStart);
// Admins are excluded from OIC duty assignment
$allMembers  = array_values(array_filter($userModel->getAllApproved(), fn($u) => $u['role'] !== 'admin'));
$maxPerWeek  = $dutyModel->getMaxPerWeek();
$dutyStartTime = $dutyModel->getDutyStartTime();
$dutyEndTime = $dutyModel->getDutyEndTime();
$availability = $dutyModel->getAllMemberAvailability();
$days       = ['Monday','Tuesday','Wednesday','Thursday','Friday']; // Mon-Fri only for OIC

// Map schedule by day for calendar view
$byDay = [];
foreach ($schedules as $s) {
    $byDay[$s['day_of_week']][] = $s;
}

// Previous / next week
$prevWeek = date('Y-m-d', strtotime($weekStart . ' -7 days'));
$nextWeek = date('Y-m-d', strtotime($weekStart . ' +7 days'));
$isThisWeek = ($weekStart === date('Y-m-d', strtotime('monday this week')));

$pageTitle = 'Assign OIC Duty';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>OIC Duty Assignment</h1>
            <p>Assign duty schedules to any approved member. Use auto-assign or set manually per day.</p>
        </div>

        <?php if ($message && !$error): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <style>
        /* Week nav */
        .week-nav { display:flex; align-items:center; gap:12px; margin-bottom:20px; flex-wrap:wrap; }
        .week-label { font-size:15px; font-weight:700; color:var(--primary); }
        .week-sub   { font-size:12px; color:var(--text-muted); }

        /* Calendar grid */
        .duty-calendar { display:grid; grid-template-columns:repeat(7,1fr); gap:8px; margin-bottom:24px; }
        @media(max-width:900px){ .duty-calendar { grid-template-columns:repeat(4,1fr); } }
        @media(max-width:600px){ .duty-calendar { grid-template-columns:repeat(2,1fr); } }

        .day-col { border:1px solid var(--border); border-radius:var(--radius); overflow:hidden; min-height:120px; }
        .day-col.today { border-color:var(--primary); box-shadow:0 0 0 2px rgba(12,47,99,.15); }
        .day-col.today .day-head { background:var(--primary); color:#fff; }

        .day-head { padding:6px 8px; font-size:11px; font-weight:700; text-transform:uppercase;
                    letter-spacing:.4px; background:var(--table-header); color:var(--text-muted);
                    display:flex; justify-content:space-between; align-items:center; }
        .day-date  { font-size:10px; font-weight:400; opacity:.8; }
        .day-body  { padding:6px; min-height:80px; }

        .duty-slot { background:var(--primary-pale); border:1px solid var(--primary); border-radius:4px;
                     padding:5px 7px; margin-bottom:5px; font-size:11px; }
        .duty-slot .slot-name  { font-weight:700; color:var(--primary); }
        .duty-slot .slot-time  { color:var(--text-muted); font-size:10px; }
        .duty-slot .slot-note  { color:var(--text-muted); font-style:italic; font-size:10px; }
        .duty-slot .slot-del   { float:right; cursor:pointer; color:var(--danger); font-size:13px;
                                  background:none; border:none; padding:0; line-height:1; }

        .empty-day { color:var(--text-muted); font-size:11px; font-style:italic; padding:4px 2px; }

        /* Load table */
        .load-bar-wrap { width:100px; background:var(--border); border-radius:3px; height:6px; display:inline-block; vertical-align:middle; }
        .load-bar-fill { height:100%; border-radius:3px; background:var(--primary); }

        .assign-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; align-items:start; }
        @media(max-width:800px){ .assign-grid { grid-template-columns:1fr; } }
        </style>

        <!-- ── Week Navigation ── -->
        <div class="week-nav">
            <a href="?week=<?= $prevWeek ?>" class="btn btn-sm btn-outline dark">← Prev</a>
            <div>
                <div class="week-label">
                    Week of <?= date('F j', strtotime($weekStart)) ?> – <?= date('F j, Y', strtotime($weekEnd)) ?>
                    <?php if ($isThisWeek): ?>
                        <span class="badge badge-present" style="margin-left:6px;font-size:10px;">Current Week</span>
                    <?php endif; ?>
                </div>
                <div class="week-sub"><?= count($schedules) ?> slot(s) assigned this week</div>
            </div>
            <a href="?week=<?= $nextWeek ?>" class="btn btn-sm btn-outline dark">Next →</a>
            <a href="?week=<?= date('Y-m-d', strtotime('monday this week')) ?>" class="btn btn-sm btn-primary">Today</a>
        </div>

        <!-- ── Weekly Calendar ── -->
        <div class="duty-calendar">
        <?php foreach ($days as $d):
            $date    = date('Y-m-d', strtotime($weekStart . ' +' . array_search($d, $days) . ' days'));
            $isToday = (date('l') === $d && $isThisWeek);
            $slots   = $byDay[$d] ?? [];
        ?>
            <div class="day-col <?= $isToday ? 'today' : '' ?>">
                <div class="day-head">
                    <span><?= substr($d,0,3) ?></span>
                    <span class="day-date"><?= date('M j', strtotime($date)) ?></span>
                </div>
                <div class="day-body">
                    <?php if (empty($slots)): ?>
                        <div class="empty-day">No duty</div>
                    <?php else: ?>
                        <?php foreach ($slots as $slot): ?>
                        <div class="duty-slot">
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="delete_id" value="<?= $slot['id'] ?>">
                                <input type="hidden" name="week" value="<?= $weekStart ?>">
                                <button class="slot-del" title="Remove" onclick="return confirm('Remove this duty?')">✕</button>
                            </form>
                            <div class="slot-name"><?= htmlspecialchars($slot['first_name'].' '.$slot['last_name']) ?></div>
                            <div class="slot-time"><?= date('g:i A', strtotime($slot['start_time'])) ?> – <?= date('g:i A', strtotime($slot['end_time'])) ?></div>
                            <?php if ($slot['notes']): ?>
                            <div class="slot-note"><?= htmlspecialchars($slot['notes']) ?></div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>

        <div class="assign-grid">

            <!-- ── Manual Assignment ── -->
            <div class="card">
                <div class="card-header"><h3>✏️ Manual Assignment</h3></div>
                <form method="POST" class="settings-form">
                    <input type="hidden" name="week_start" value="<?= $weekStart ?>">
                    <div class="form-group">
                        <label>Member <span class="req">*</span></label>
                        <select name="user_id" required>
                            <option value="">— Select member —</option>
                            <?php
                            // Group by role
                            $grouped = ['admin'=>[], 'officer'=>[], 'member'=>[]];
                            foreach ($allMembers as $m) {
                                $grouped[$m['role']][] = $m;
                            }
                            $labels = ['officer'=>'Officers','member'=>'Members'];
                            foreach ($grouped as $grpRole => $grpMembers):
                                if (empty($grpMembers)) continue;
                            ?>
                                <optgroup label="── <?= $labels[$grpRole] ?> ──">
                                <?php foreach ($grpMembers as $m): ?>
                                    <option value="<?= $m['id'] ?>">
                                        <?= htmlspecialchars($m['last_name'].', '.$m['first_name']) ?>
                                        (<?= htmlspecialchars($m['student_id']) ?>)
                                    </option>
                                <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="memberAvailHint" style="display:none;font-size:12px;color:#166534;background:#dcfce7;border-radius:4px;padding:7px 10px;margin-bottom:10px;"></div>
                    <div class="form-group">
                        <label>Day <span class="req">*</span></label>
                        <select name="day_of_week" required>
                            <option value="">— Select day —</option>
                            <?php foreach ($days as $d):
                                $date    = date('M j', strtotime($weekStart.' +'.array_search($d,$days).' days'));
                                $taken   = !empty($byDay[$d]);
                            ?>
                                <option value="<?= $d ?>" <?= $taken ? 'style="color:var(--text-muted);"' : '' ?>>
                                    <?= $d ?> (<?= $date ?>)<?= $taken ? ' ⚠ assigned' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Start Time <span class="req">*</span></label>
                            <input type="time" name="start_time" value="08:00" required>
                        </div>
                        <div class="form-group">
                            <label>End Time <span class="req">*</span></label>
                            <input type="time" name="end_time" value="17:00" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Notes <small>(optional)</small></label>
                        <input type="text" name="notes" placeholder="e.g. Event duty, substitute…">
                    </div>
                    <button type="submit" class="btn btn-primary">Assign Duty</button>
                </form>
            </div>

            <!-- ── OIC Schedule Grid link ── -->
            <div style="margin-bottom:16px;">
                <a href="oic_schedule.php?week=<?= $weekStart ?>" class="btn btn-outline dark btn-sm">📅 View Full OIC Grid</a>
                <span style="font-size:12px;color:var(--text-muted);margin-left:8px;">Max per week: <strong><?= $maxPerWeek ?></strong></span>
            </div>

            <!-- ── Auto-Assign ── -->
            <div class="card">
                <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                    <h3 style="margin:0;">⚡ Auto-Assign Week</h3>
                    <button type="button" onclick="openAutoAssignSettings()" class="btn btn-sm btn-outline dark" style="display:flex;align-items:center;gap:6px;">
                        ⚙️ Settings
                    </button>
                </div>
                <p style="font-size:13px;color:var(--text-muted);margin-bottom:14px;">
                    Automatically fills all unassigned <strong>1-hour time slots</strong> for this week. Members with the
                    <strong>fewest recent duties</strong> (past 4 weeks) are picked first.
                    Already-assigned slots are skipped.
                </p>

                <?php
                $preview = $dutyModel->autoSuggest($weekStart, $allMembers);
                ?>

                <?php if (empty($preview)): ?>
                    <div class="alert alert-success" style="margin-bottom:16px;">
                        ✅ All time slots this week are already assigned.
                    </div>
                <?php else: ?>
                    <!-- Suggested assignments table -->
                    <div style="margin-bottom:16px;">
                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-muted);margin-bottom:8px;">
                            <?= count($preview) ?> unassigned slot(s) — will be assigned to:
                        </div>
                        <?php foreach ($preview as $key => $sug): 
                            $parts = explode('_', $key);
                            $day = $parts[0];
                            $timeDisplay = date('g:i A', strtotime($sug['start_time'])) . ' - ' . date('g:i A', strtotime($sug['end_time']));
                        ?>
                        <div style="display:flex;align-items:center;gap:10px;padding:6px 0;border-bottom:1px solid var(--border);font-size:13px;">
                            <span style="font-weight:700;color:var(--primary);min-width:140px;"><?= $day ?> <?= $timeDisplay ?></span>
                            <span style="flex:1;"><?= htmlspecialchars($sug['name']) ?></span>
                            <span style="color:var(--text-muted);font-size:11px;white-space:nowrap;">
                                <?= $sug['duty_count'] ?> recent <?= $sug['duty_count'] === 1 ? 'duty' : 'duties' ?>
                                <?php if ($sug['has_availability']): ?>
                                    &nbsp;<span style="background:#dcfce7;color:#166534;padding:1px 5px;border-radius:3px;font-size:10px;">✓ Available</span>
                                <?php else: ?>
                                    &nbsp;<span style="background:#fef9c3;color:#854d0e;padding:1px 5px;border-radius:3px;font-size:10px;">No schedule</span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <form method="POST" class="settings-form">
                        <input type="hidden" name="week_start" value="<?= $weekStart ?>">
                        <input type="hidden" name="auto_assign" value="1">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Duty Start Time (slots begin here)</label>
                                <input type="time" name="auto_start" value="<?= $dutyStartTime ?>">
                            </div>
                            <div class="form-group">
                                <label>Duty End Time (slots end here)</label>
                                <input type="time" name="auto_end" value="<?= $dutyEndTime ?>">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-full" style="margin-top:4px;">
                            ⚡ Auto-Assign <?= count($preview) ?> Slot(s) Now
                        </button>
                        <p style="font-size:11px;color:var(--text-muted);margin-top:8px;text-align:center;">
                            Each member will be assigned 1-hour slots. Clicking this will immediately assign the members listed above.
                        </p>
                    </form>
                <?php endif; ?>

                <!-- Member load summary -->
                <div style="margin-top:20px;">
                    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-muted);margin-bottom:8px;">
                        Member Duty Load (this week)
                    </div>
                    <div style="max-height:220px;overflow-y:auto;">
                    <?php foreach ($loadSummary as $ls): ?>
                        <div style="display:flex;align-items:center;gap:8px;padding:4px 0;border-bottom:1px solid var(--border);font-size:12px;">
                            <span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                <?= htmlspecialchars($ls['first_name'].' '.$ls['last_name']) ?>
                            </span>
                            <span style="color:var(--text-muted);font-size:10px;min-width:90px;">
                                <?= $ls['days'] ? htmlspecialchars($ls['days']) : '—' ?>
                                <?php
                                $avDays = isset($availability[$ls['id']]) ? implode(', ', array_keys($availability[$ls['id']]['days'])) : '';
                                if ($avDays): ?>
                                    <br><span style="color:#166534;font-size:9px;">Available: <?= htmlspecialchars($avDays) ?></span>
                                <?php endif; ?>
                            </span>
                            <span style="font-weight:700;min-width:16px;text-align:right;color:<?= $ls['duty_count']>0?'var(--primary)':'var(--text-muted)' ?>">
                                <?= $ls['duty_count'] ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    </div>
                </div>
            </div>

        </div>

    </main>
</div>

<!-- Auto-Assign Settings Modal -->
<div id="autoAssignSettingsModal" class="modal-overlay" style="display:none;">
    <div class="modal-content" style="max-width:700px;">
        <div class="modal-header">
            <h3 style="margin:0;">⚙️ Auto-Assign Settings</h3>
            <button onclick="closeAutoAssignSettings()" class="modal-close">✕</button>
        </div>
        <form method="POST" action="oic_schedule.php" class="settings-form">
            <input type="hidden" name="update_settings" value="1">
            
            <h4 style="margin:0 0 12px 0;font-size:14px;color:var(--primary);">Auto-Assign Limits</h4>
            <div class="settings-row" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:20px;">
                <div class="form-group">
                    <label>Max Assignments / Week</label>
                    <input type="number" name="oic_max_per_week" min="1" max="10" value="<?= $maxPerWeek ?>" required>
                    <small style="color:var(--text-muted);">Total times per week.</small>
                </div>
                <div class="form-group">
                    <label>Max Times / Day</label>
                    <input type="number" name="oic_max_times_per_day" min="1" max="5" value="<?= $dutyModel->getMaxTimesPerDay() ?>" required>
                    <small style="color:var(--text-muted);">Separate assignments per day.</small>
                </div>
                <div class="form-group">
                    <label>Max Hours / Day</label>
                    <input type="number" name="oic_max_hours_per_day" min="1" max="8" value="<?= $dutyModel->getMaxHoursPerDay() ?>" required>
                    <small style="color:var(--text-muted);">Total hours per day.</small>
                </div>
            </div>

            <h4 style="margin:0 0 12px 0;font-size:14px;color:var(--primary);">Attendance Rules</h4>
            <div class="settings-row" style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;">
                <div class="form-group">
                    <label>Grace Period (minutes)</label>
                    <input type="number" name="oic_grace_minutes" min="0" max="60" value="<?= $dutyModel->getGraceMinutes() ?>" required>
                    <small style="color:var(--text-muted);">Check-in window for Present.</small>
                </div>
                <div class="form-group">
                    <label>Absent Window (minutes)</label>
                    <input type="number" name="oic_absent_window" min="1" max="120" value="<?= $dutyModel->getAbsentWindow() ?>" required>
                    <small style="color:var(--text-muted);">Auto-mark Absent after this.</small>
                </div>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="closeAutoAssignSettings()" class="btn btn-outline dark">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Settings</button>
            </div>
        </form>
    </div>
</div>

<style>
/* Modal styles */
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    padding: 20px;
}

.modal-content {
    background: white;
    border-radius: var(--radius);
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    max-height: 90vh;
    overflow-y: auto;
    width: 100%;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    border-bottom: 1px solid var(--border);
}

.modal-close {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: var(--text-muted);
    padding: 0;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 4px;
    transition: all 0.2s;
}

.modal-close:hover {
    background: var(--border);
    color: var(--text);
}

.modal-content .settings-form {
    padding: 24px;
}

@media(max-width:700px) {
    .modal-content .settings-row {
        grid-template-columns: 1fr !important;
    }
}
</style>

<?php include '../views/footer.php'; ?>
<script>
// Convert 24-hour time to 12-hour format
function formatTime12(time24) {
    const [h, m] = time24.split(':');
    const hour = parseInt(h);
    const ampm = hour >= 12 ? 'PM' : 'AM';
    const hour12 = hour % 12 || 12;
    return `${hour12}:${m} ${ampm}`;
}

// Build availability map for JS hint
const availMap = <?php
    $jsMap = [];
    foreach ($availability as $uid => $av) {
        $jsMap[$uid] = array_map(function($day, $times) {
            return ['day'=>$day,'start'=>$times['start_time'],'end'=>$times['end_time']];
        }, array_keys($av['days']), $av['days']);
    }
    echo json_encode($jsMap);
?>;

document.querySelector('select[name="user_id"]')?.addEventListener('change', function() {
    const uid   = this.value;
    const hint  = document.getElementById('memberAvailHint');
    const avail = availMap[uid];
    if (!hint) return;
    if (!avail || avail.length === 0) {
        hint.style.display = 'none';
        return;
    }
    const lines = avail.map(a => {
        const s = formatTime12(a.start.slice(0,5));
        const e = formatTime12(a.end.slice(0,5));
        return `<strong>${a.day}</strong>: ${s} – ${e}`;
    }).join('&nbsp;&nbsp;|&nbsp;&nbsp;');
    hint.innerHTML = '✓ Member availability this week: ' + lines;
    hint.style.display = 'block';
});

// Modal functions
function openAutoAssignSettings() {
    document.getElementById('autoAssignSettingsModal').style.display = 'flex';
}

function closeAutoAssignSettings() {
    document.getElementById('autoAssignSettingsModal').style.display = 'none';
}

// Close modal when clicking outside
document.getElementById('autoAssignSettingsModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeAutoAssignSettings();
    }
});

// Close modal on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeAutoAssignSettings();
    }
});
</script>
