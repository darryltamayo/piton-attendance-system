<?php
// officer/oic_schedule.php — OIC Schedule Grid + Admin Controls
session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../models/Duty.php';
require_once __DIR__ . '/../models/User.php';

$dutyModel = new Duty();
$userModel = new User();
$role      = $_SESSION['user']['role'];
$message   = '';
$error     = '';

// Update system settings (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings']) && $role === 'admin') {
    $dutyModel->updateSetting('oic_max_per_week',  (string)(int)$_POST['oic_max_per_week'],  $_SESSION['user']['id']);
    $dutyModel->updateSetting('oic_grace_minutes', (string)(int)$_POST['oic_grace_minutes'], $_SESSION['user']['id']);
    $dutyModel->updateSetting('oic_absent_window', (string)(int)$_POST['oic_absent_window'], $_SESSION['user']['id']);
    $message = 'Settings updated.';
}

// Delete a slot
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $dutyModel->delete((int)$_POST['delete_id']);
    $message = 'Duty slot removed.';
}

// Auto-mark absent on page load
$dutyModel->autoMarkAbsent();

// Week navigation
$weekStart = $_GET['week'] ?? date('Y-m-d', strtotime('monday this week'));
$weekStart = date('Y-m-d', strtotime('monday this week', strtotime($weekStart)));
$weekEnd   = date('Y-m-d', strtotime($weekStart.' +6 days'));
$prevWeek  = date('Y-m-d', strtotime($weekStart.' -7 days'));
$nextWeek  = date('Y-m-d', strtotime($weekStart.' +7 days'));
$isThisWeek= ($weekStart === date('Y-m-d', strtotime('monday this week')));

$schedules   = $dutyModel->getWeekSchedule($weekStart);
$loadSummary = $dutyModel->getWeekLoadSummary($weekStart);
$allMembers  = array_filter($userModel->getAllApproved(), fn($u) => $u['role'] !== 'admin');
$availability= $dutyModel->getAllMemberAvailability();
$maxPerWeek  = $dutyModel->getMaxPerWeek();
$grace       = $dutyModel->getGraceMinutes();
$absentWin   = $dutyModel->getAbsentWindow();

// Build day → schedules map
$byDay = [];
$days  = ['Monday','Tuesday','Wednesday','Thursday','Friday']; // OIC Mon-Fri only
foreach ($schedules as $s) $byDay[$s['day_of_week']][] = $s;

// Time slots for grid (8AM–5PM hourly)
$timeSlots = [];
for ($h = 8; $h < 17; $h++) {
    $timeSlots[] = sprintf('%02d:00:00', $h);
}

$pageTitle = 'OIC Schedule';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>OIC Schedule</h1>
            <p>Weekly Officer-In-Charge grid. Auto-marks absent after the configured window.</p>
        </div>

        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<style>
/* Week nav */
.week-nav{display:flex;align-items:center;gap:12px;margin-bottom:16px;flex-wrap:wrap;}
.week-label{font-size:15px;font-weight:700;color:var(--primary);}

/* Schedule grid */
.schedule-grid{overflow-x:auto;margin-bottom:24px;}
.sg-table{border-collapse:collapse;min-width:700px;width:100%;font-size:12px;}
.sg-table th,.sg-table td{border:1px solid var(--border);padding:6px 8px;text-align:center;vertical-align:middle;}
.sg-table thead th{background:var(--primary);color:#fff;font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.3px;}
.sg-table tbody td:first-child{font-weight:700;color:var(--text-muted);background:var(--table-header);white-space:nowrap;font-size:11px;}
.sg-table tbody tr:hover td{background:rgba(12,47,99,.04);}

/* Cell cards */
.cell-card{display:inline-flex;align-items:center;gap:6px;padding:5px 8px;border-radius:6px;font-size:11px;font-weight:600;width:100%;justify-content:center;}
.cc-present{background:#dcfce7;color:#166534;border:1px solid #86efac;}
.cc-late   {background:#fef9c3;color:#854d0e;border:1px solid #fcd34d;}
.cc-absent {background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;}
.cc-none   {background:#f8fafc;color:#94a3b8;border:1px dashed #cbd5e1;font-style:italic;}
.cc-sched  {background:var(--primary-pale);color:var(--primary);border:1px solid var(--primary);}
.cell-mini-avatar{width:22px;height:22px;border-radius:50%;object-fit:cover;flex-shrink:0;}
.cell-initials{width:22px;height:22px;border-radius:50%;background:currentColor;display:inline-flex;align-items:center;justify-content:center;font-size:9px;font-weight:700;flex-shrink:0;}
.del-btn{background:none;border:none;cursor:pointer;color:var(--danger);font-size:11px;margin-left:4px;padding:0;line-height:1;}

/* Today column highlight */
.today-col{background:rgba(12,47,99,.03);}

/* Settings card */
.settings-row{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;}
@media(max-width:700px){.settings-row{grid-template-columns:1fr;}}
</style>

        <!-- Week Navigation -->
        <div class="week-nav">
            <a href="?week=<?= $prevWeek ?>" class="btn btn-sm btn-outline dark">← Prev</a>
            <div>
                <div class="week-label">
                    <?= date('M j', strtotime($weekStart)) ?> – <?= date('M j, Y', strtotime($weekEnd)) ?>
                    <?php if ($isThisWeek): ?>
                        <span class="badge badge-present" style="font-size:10px;margin-left:6px;">Current Week</span>
                    <?php endif; ?>
                </div>
            </div>
            <a href="?week=<?= $nextWeek ?>" class="btn btn-sm btn-outline dark">Next →</a>
            <a href="?week=<?= date('Y-m-d', strtotime('monday this week')) ?>" class="btn btn-sm btn-primary">Today</a>
            <span style="font-size:12px;color:var(--text-muted);margin-left:8px;">
                Limit: <strong><?= $maxPerWeek ?></strong>/week · Grace: <strong><?= $grace ?>min</strong> · Absent window: <strong><?= $absentWin ?>min</strong>
            </span>
        </div>

        <!-- OIC Grid Table (Mon–Sun × time slots) -->
        <div class="card schedule-grid">
            <div class="card-header"><h3>📅 Weekly OIC Grid</h3></div>
            <table class="sg-table">
                <thead>
                    <tr>
                        <th style="width:90px;">Time</th>
                        <?php foreach ($days as $di => $d):
                            $dayDate = date('Y-m-d', strtotime($weekStart.' +'.$di.' days'));
                            $isToday = ($dayDate === date('Y-m-d'));
                        ?>
                        <th class="<?= $isToday ? 'today-col' : '' ?>">
                            <?= substr($d,0,3) ?>
                            <div style="font-weight:400;font-size:10px;opacity:.8;"><?= date('M j', strtotime($dayDate)) ?></div>
                            <?php if ($isToday): ?><div style="font-size:9px;background:#fff3;border-radius:3px;padding:1px 4px;margin-top:2px;">Today</div><?php endif; ?>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($timeSlots as $tIdx => $slotStart):
                    $slotEnd   = $timeSlots[$tIdx+1] ?? sprintf('%02d:00:00', 17);
                    $slotLabel = date('g:i A', strtotime($slotStart)).' – '.date('g:i A', strtotime($slotEnd));
                ?>
                <tr>
                    <td><?= $slotLabel ?></td>
                    <?php foreach ($days as $di => $d):
                        $dayDate = date('Y-m-d', strtotime($weekStart.' +'.$di.' days'));
                        $isToday = ($dayDate === date('Y-m-d'));

                        // Find schedule that covers this slot
                        $match = null;
                        foreach ($byDay[$d] ?? [] as $sched) {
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
                            $ccClass  = match($cstatus) {
                                'present' => 'cc-present',
                                'late'    => 'cc-late',
                                'absent'  => 'cc-absent',
                                default   => $isToday ? 'cc-sched' : 'cc-sched',
                            };
                            $statusIcon = match($cstatus) {
                                'present' => '✓',
                                'late'    => '⚠',
                                'absent'  => '✗',
                                default   => '•',
                            };
                            ?>
                            <div class="cell-card <?= $ccClass ?>">
                                <?php if (!empty($match['profile_picture'])): ?>
                                    <img src="../public/uploads/avatars/<?= htmlspecialchars($match['profile_picture']) ?>"
                                         class="cell-mini-avatar">
                                <?php else: ?>
                                    <span style="width:22px;height:22px;border-radius:50%;background:rgba(12,47,99,.15);display:inline-flex;align-items:center;justify-content:center;font-size:9px;font-weight:700;flex-shrink:0;">
                                        <?= $initials ?>
                                    </span>
                                <?php endif; ?>
                                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;">
                                    <?= $statusIcon ?> <?= htmlspecialchars($match['first_name'].' '.$match['last_name']) ?>
                                </span>
                                <?php if ($role === 'admin' || $role === 'officer'): ?>
                                <form method="POST" style="display:inline;" action="?week=<?= $weekStart ?>">
                                    <input type="hidden" name="delete_id" value="<?= $match['id'] ?>">
                                    <button class="del-btn" title="Remove" onclick="return confirm('Remove this duty?')">✕</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="cell-card cc-none">Whoever is free</div>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Legend -->
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px;font-size:12px;">
            <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#dcfce7;border:1px solid #86efac;border-radius:3px;"></span>Present</span>
            <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#fef9c3;border:1px solid #fcd34d;border-radius:3px;"></span>Late</span>
            <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#fee2e2;border:1px solid #fca5a5;border-radius:3px;"></span>Absent</span>
            <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:var(--primary-pale);border:1px solid var(--primary);border-radius:3px;"></span>Scheduled (not yet)</span>
            <span style="display:flex;align-items:center;gap:5px;"><span style="width:12px;height:12px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:3px;"></span>Whoever is free</span>
        </div>

        <!-- Member load summary -->
        <div class="card" style="margin-bottom:20px;">
            <div class="card-header">
                <h3>👥 Member Load This Week</h3>
                <span style="font-size:12px;color:var(--text-muted);">Max <?= $maxPerWeek ?>/week</span>
            </div>
            <div style="overflow-x:auto;">
            <table class="data-table">
                <thead><tr><th>Name</th><th>Role</th><th>Assignments</th><th>Days Assigned</th><th>Availability</th></tr></thead>
                <tbody>
                <?php foreach ($loadSummary as $ls):
                    $avDays = isset($availability[$ls['id']]) ? implode(', ', array_keys($availability[$ls['id']]['days'])) : '—';
                    $pct    = $maxPerWeek > 0 ? min(100, round($ls['duty_count']/$maxPerWeek*100)) : 0;
                ?>
                <tr>
                    <td><?= htmlspecialchars($ls['first_name'].' '.$ls['last_name']) ?></td>
                    <td><span class="badge badge-<?= $ls['role'] ?>"><?= ucfirst($ls['role']) ?></span></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:8px;">
                            <div style="width:80px;height:6px;background:var(--border);border-radius:3px;">
                                <div style="width:<?= $pct ?>%;height:100%;background:<?= $pct>=100?'#ef4444':'var(--primary)' ?>;border-radius:3px;"></div>
                            </div>
                            <span style="font-size:12px;font-weight:700;color:<?= $ls['duty_count']>=$maxPerWeek?'var(--danger)':'var(--primary)' ?>">
                                <?= $ls['duty_count'] ?>/<?= $maxPerWeek ?>
                            </span>
                        </div>
                    </td>
                    <td style="font-size:12px;color:var(--text-muted);"><?= htmlspecialchars($ls['days'] ?? '—') ?></td>
                    <td style="font-size:11px;color:#166534;"><?= htmlspecialchars($avDays) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <?php if ($role === 'admin'): ?>
        <!-- Admin Settings -->
        <div class="card">
            <div class="card-header"><h3>⚙️ OIC System Settings</h3></div>
            <form method="POST" class="settings-form">
                <input type="hidden" name="update_settings" value="1">
                <div class="settings-row">
                    <div class="form-group">
                        <label>Max OIC Assignments / Week</label>
                        <input type="number" name="oic_max_per_week" min="1" max="7" value="<?= $maxPerWeek ?>" required>
                        <small style="color:var(--text-muted);">How many times one member can be OIC in a week.</small>
                    </div>
                    <div class="form-group">
                        <label>Grace Period (minutes)</label>
                        <input type="number" name="oic_grace_minutes" min="0" max="60" value="<?= $grace ?>" required>
                        <small style="color:var(--text-muted);">Check-in within this window counts as Present.</small>
                    </div>
                    <div class="form-group">
                        <label>Absent Window (minutes)</label>
                        <input type="number" name="oic_absent_window" min="1" max="120" value="<?= $absentWin ?>" required>
                        <small style="color:var(--text-muted);">After this many minutes past start time, auto-mark Absent.</small>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Save Settings</button>
            </form>
        </div>
        <?php endif; ?>

    </main>
</div>
<?php include '../views/footer.php'; ?>
