<?php
// officer/my_availability.php
session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../models/Duty.php';
require_once __DIR__ . '/../models/User.php';

$dutyModel = new Duty();
$user = $_SESSION['user'];
$message = '';
$error = '';

// Get current availability
$currentAvailability = $dutyModel->getMemberAvailability($user['id']);
$availByDay = [];
foreach ($currentAvailability as $av) {
    $availByDay[$av['day_of_week']][] = $av;
}

// Get schedule uploads
$db = getDB();
$uploads = $db->prepare(
    "SELECT * FROM schedule_uploads WHERE user_id=? ORDER BY created_at DESC LIMIT 5"
);
$uploads->execute([$user['id']]);
$scheduleUploads = $uploads->fetchAll();

$pageTitle = 'My Availability';
$baseUrl   = '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Availability — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body>
<?php include '../views/header.php'; ?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>📅 My Availability</h1>
            <p>Set your free time or upload your class schedule for OIC duty assignment.</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="alert alert-info" style="background:var(--info-bg);border-color:#93c5fd;color:var(--info);">
            <strong>👮 Officer Availability</strong><br>
            As an attendance officer, you can also be assigned OIC duty. Set your free time schedule here so you can be included in auto-assignment rotation.
        </div>

        <div class="tab-nav" style="margin-bottom:20px;">
            <button class="tab-btn active" onclick="switchTab('set')">🕐 Set Free Time</button>
            <button class="tab-btn" onclick="switchTab('upload')">📷 Upload Schedule</button>
            <button class="tab-btn" onclick="switchTab('history')">📋 Upload History</button>
        </div>

        <!-- Tab 1: Set Free Time -->
        <div id="tab-set" class="tab-content-panel">
            <div class="card">
                <div class="card-header"><h3>Set Your Weekly Free Time</h3></div>
                
                <div class="alert" style="background:var(--primary-pale);border:1.5px solid var(--primary);color:var(--primary);">
                    <strong>📌 How it works:</strong><br>
                    Set your free time slots for each day of the week. This is your fixed schedule that applies every week.
                    You can be included in OIC duty auto-assignment. You can update it anytime if your schedule changes.
                </div>

                <div class="alert" id="availAlert" style="display:none;"></div>

                <!-- Day availability grid -->
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--text-muted);margin-bottom:10px;">
                    Tick the days you are free — add multiple time slots per day:
                </div>
                <div id="availGrid" style="margin-bottom:18px;">
                <?php
                $avDays = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
                foreach ($avDays as $avDay):
                    $daySlots = $availByDay[$avDay] ?? [];
                    $hasSlots = !empty($daySlots);
                ?>
                <div class="avail-row <?= $hasSlots ? 'active' : '' ?>" id="row_<?= $avDay ?>" style="border:1px solid var(--border);border-radius:var(--radius);padding:10px 12px;margin-bottom:8px;transition:.15s;">
                    <!-- Day header row -->
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                        <input type="checkbox" id="chk_<?= $avDay ?>" class="day-chk"
                               data-day="<?= $avDay ?>" onchange="toggleDay('<?= $avDay ?>')"
                               <?= $hasSlots ? 'checked' : '' ?>
                               style="width:16px;height:16px;cursor:pointer;accent-color:var(--primary);">
                        <label for="chk_<?= $avDay ?>" style="font-weight:700;min-width:95px;cursor:pointer;margin:0;font-size:14px;">
                            <?= $avDay ?>
                        </label>
                        <span id="notime_<?= $avDay ?>" style="font-size:12px;color:var(--text-muted);font-style:italic;<?= $hasSlots ? 'display:none;' : '' ?>">Not available</span>
                    </div>
                    <!-- Slot fields container -->
                    <div id="slots_<?= $avDay ?>" class="<?= $hasSlots ? 'show-times' : 'hidden-times' ?>" style="padding-left:26px;">
                        <div id="slotContainer_<?= $avDay ?>">
                            <?php if (!empty($daySlots)): ?>
                                <?php foreach ($daySlots as $idx => $slot): ?>
                                <div class="time-slot" style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:13px;">
                                    <span style="color:var(--text-muted);font-size:11px;min-width:44px;">Slot <?= $idx + 1 ?></span>
                                    <input type="time" value="<?= substr($slot['start_time'],0,5) ?>" style="flex:1;">
                                    <span style="color:var(--text-muted);font-size:12px;">to</span>
                                    <input type="time" value="<?= substr($slot['end_time'],0,5) ?>" style="flex:1;">
                                    <?php if ($idx > 0): ?>
                                    <button type="button" class="btn-remove-slot" onclick="removeSlot(this)" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:16px;padding:0 4px;" title="Remove slot">✕</button>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="time-slot" style="display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:13px;">
                                    <span style="color:var(--text-muted);font-size:11px;min-width:44px;">Slot 1</span>
                                    <input type="time" value="08:00" style="flex:1;">
                                    <span style="color:var(--text-muted);font-size:12px;">to</span>
                                    <input type="time" value="10:00" style="flex:1;">
                                </div>
                            <?php endif; ?>
                        </div>
                        <!-- Add slot button -->
                        <button type="button" class="btn btn-sm btn-outline dark" onclick="addSlot('<?= $avDay ?>')" style="margin-top:6px;font-size:12px;">
                            + Add Another Time Slot
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
                </div>

                <button class="btn btn-primary btn-full" onclick="submitAvailability()">
                    💾 Save Weekly Schedule
                </button>
                <p style="font-size:11px;color:var(--text-muted);margin-top:10px;text-align:center;">
                    This replaces your previous schedule. You can re-submit whenever your free time changes.
                </p>
            </div>
        </div>

        <!-- Tab 2: Upload Schedule -->
        <div id="tab-upload" class="tab-content-panel" style="display:none;">
            <div class="card">
                <div class="card-header"><h3>Upload Your Class Schedule</h3></div>

                <div class="alert" style="background:var(--primary-pale);border:1.5px solid var(--primary);color:var(--primary);">
                    <strong>📷 How it works:</strong><br>
                    Take a photo of your printed class schedule or upload a screenshot.
                    An admin will review your schedule and set your available time slots for OIC duty assignment.
                </div>

                <div class="alert" id="uploadAlert" style="display:none;"></div>

                <!-- Image upload area -->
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

                <button class="btn btn-primary btn-full" id="uploadBtn" onclick="submitScheduleUpload()">
                    📤 Upload Schedule
                </button>
                <p style="font-size:11px;color:var(--text-muted);margin-top:10px;text-align:center;">
                    An admin will review and approve your schedule before it takes effect.
                </p>
            </div>
        </div>

        <!-- Tab 3: Upload History -->
        <div id="tab-history" class="tab-content-panel" style="display:none;">
            <div class="card">
                <div class="card-header"><h3>Schedule Upload History</h3></div>
                
                <?php if (empty($scheduleUploads)): ?>
                    <div style="padding:40px 20px;text-align:center;color:var(--text-muted);">
                        <div style="font-size:48px;margin-bottom:12px;">📭</div>
                        <p>No schedule uploads yet.</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Uploaded</th>
                                    <th>Image</th>
                                    <th>Status</th>
                                    <th>Reviewed</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($scheduleUploads as $upload): ?>
                                <tr>
                                    <td><?= date('M j, Y g:i A', strtotime($upload['created_at'])) ?></td>
                                    <td>
                                        <a href="../public/uploads/schedules/<?= htmlspecialchars($upload['image_path']) ?>" target="_blank" class="btn btn-sm btn-outline dark">
                                            🖼️ View
                                        </a>
                                    </td>
                                    <td>
                                        <?php if ($upload['status'] === 'approved'): ?>
                                            <span class="badge badge-present">✓ Approved</span>
                                        <?php elseif ($upload['status'] === 'rejected'): ?>
                                            <span class="badge badge-absent">✗ Rejected</span>
                                        <?php else: ?>
                                            <span class="badge" style="background:#fef9c3;color:#854d0e;">⏳ Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size:12px;color:var(--text-muted);">
                                        <?= $upload['reviewed_at'] ? date('M j, Y', strtotime($upload['reviewed_at'])) : '—' ?>
                                    </td>
                                    <td style="font-size:12px;color:var(--text-muted);">
                                        <?= $upload['notes'] ? htmlspecialchars($upload['notes']) : '—' ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<style>
.tab-content-panel { display: none; }
.tab-content-panel:first-of-type { display: block; }
.hidden-times { display:none !important; }
.show-times   { display:flex !important; }
.avail-row.active { border-color:var(--primary); background:var(--primary-pale); }
.avail-row.active label { color:var(--primary); }
#dropZone:hover { background: var(--primary-pale); }

/* Custom tab styling for availability page */
.tab-nav { 
    display: flex; 
    gap: 8px;
    padding: 8px;
    background: var(--bg);
    border-radius: var(--radius);
    margin-bottom: 20px;
}
.tab-btn {
    flex: 1; 
    text-align: center;
    padding: 10px 16px;
    font-size: 13px; 
    font-weight: 500;
    color: var(--text-muted);
    text-decoration: none;
    border: 1px solid transparent;
    border-radius: 6px;
    transition: all .15s;
    cursor: pointer;
    background: transparent;
}
.tab-btn:hover  { 
    background: var(--white); 
    color: var(--primary);
    border-color: var(--border);
}
.tab-btn.active { 
    color: var(--primary); 
    background: var(--white);
    border-color: var(--border);
    box-shadow: 0 1px 3px rgba(12,47,99,.1);
    font-weight: 600;
}
</style>

<?php include '../views/footer.php'; ?>

<script>
// Tab switching
function switchTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content-panel').forEach(panel => panel.style.display = 'none');
    
    event.target.classList.add('active');
    document.getElementById('tab-' + tab).style.display = 'block';
}

// Toggle day availability
function toggleDay(day) {
    const chk = document.getElementById('chk_' + day);
    const row = document.getElementById('row_' + day);
    const slots = document.getElementById('slots_' + day);
    const notime = document.getElementById('notime_' + day);
    
    if (chk.checked) {
        row.classList.add('active');
        slots.classList.remove('hidden-times');
        slots.classList.add('show-times');
        notime.style.display = 'none';
    } else {
        row.classList.remove('active');
        slots.classList.remove('show-times');
        slots.classList.add('hidden-times');
        notime.style.display = 'inline';
    }
}

// Add a new time slot
function addSlot(day) {
    const container = document.getElementById('slotContainer_' + day);
    const slots = container.querySelectorAll('.time-slot');
    const slotNumber = slots.length + 1;
    
    const newSlot = document.createElement('div');
    newSlot.className = 'time-slot';
    newSlot.style.cssText = 'display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:13px;';
    newSlot.innerHTML = `
        <span style="color:var(--text-muted);font-size:11px;min-width:44px;">Slot ${slotNumber}</span>
        <input type="time" value="08:00" style="flex:1;">
        <span style="color:var(--text-muted);font-size:12px;">to</span>
        <input type="time" value="10:00" style="flex:1;">
        <button type="button" class="btn-remove-slot" onclick="removeSlot(this)" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:16px;padding:0 4px;" title="Remove slot">✕</button>
    `;
    
    container.appendChild(newSlot);
}

// Remove a time slot
function removeSlot(button) {
    const slot = button.closest('.time-slot');
    const container = slot.parentElement;
    slot.remove();
    
    // Renumber remaining slots
    const slots = container.querySelectorAll('.time-slot');
    slots.forEach((slot, index) => {
        const label = slot.querySelector('span:first-child');
        label.textContent = 'Slot ' + (index + 1);
    });
}

// Submit availability
function submitAvailability() {
    const days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    const slots = [];
    
    days.forEach(day => {
        const chk = document.getElementById('chk_' + day);
        if (!chk.checked) return;
        
        const container = document.getElementById('slotContainer_' + day);
        const timeSlots = container.querySelectorAll('.time-slot');
        
        timeSlots.forEach(slotDiv => {
            const inputs = slotDiv.querySelectorAll('input[type="time"]');
            const start = inputs[0].value;
            const end = inputs[1].value;
            
            if (start && end && start < end) {
                slots.push({day, start, end});
            }
        });
    });
    
    if (slots.length === 0) {
        showAvailAlert('Please select at least one day and add time slots.', false);
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'save_availability_logged_in');
    formData.append('slots', JSON.stringify(slots));
    
    fetch('../controllers/duty_controller.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        showAvailAlert(data.message, data.success);
        if (data.success) {
            setTimeout(() => location.reload(), 1500);
        }
    })
    .catch(err => {
        showAvailAlert('Error: ' + err.message, false);
    });
}

function showAvailAlert(message, success) {
    const alert = document.getElementById('availAlert');
    alert.style.display = 'block';
    alert.className = 'alert ' + (success ? 'alert-success' : 'alert-error');
    alert.textContent = message;
    window.scrollTo({top: 0, behavior: 'smooth'});
}

// Schedule upload functions
function previewScheduleImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('previewImg').src = e.target.result;
            document.getElementById('imagePreview').style.display = 'block';
            document.getElementById('dropZone').style.display = 'none';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function clearScheduleImage() {
    document.getElementById('scheduleFile').value = '';
    document.getElementById('imagePreview').style.display = 'none';
    document.getElementById('dropZone').style.display = 'block';
}

function handleDrop(e) {
    e.preventDefault();
    e.target.style.background = '';
    const files = e.dataTransfer.files;
    if (files.length > 0) {
        document.getElementById('scheduleFile').files = files;
        previewScheduleImage(document.getElementById('scheduleFile'));
    }
}

function submitScheduleUpload() {
    const fileInput = document.getElementById('scheduleFile');
    if (!fileInput.files || !fileInput.files[0]) {
        showUploadAlert('Please select an image first.', false);
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'upload_schedule_logged_in');
    formData.append('schedule_image', fileInput.files[0]);
    
    const btn = document.getElementById('uploadBtn');
    btn.disabled = true;
    btn.textContent = '⏳ Uploading...';
    
    fetch('../controllers/schedule_upload_controller.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        showUploadAlert(data.message, data.success);
        if (data.success) {
            clearScheduleImage();
            setTimeout(() => location.reload(), 1500);
        }
    })
    .catch(err => {
        showUploadAlert('Error: ' + err.message, false);
    })
    .finally(() => {
        btn.disabled = false;
        btn.textContent = '📤 Upload Schedule';
    });
}

function showUploadAlert(message, success) {
    const alert = document.getElementById('uploadAlert');
    alert.style.display = 'block';
    alert.className = 'alert ' + (success ? 'alert-success' : 'alert-error');
    alert.textContent = message;
    window.scrollTo({top: 0, behavior: 'smooth'});
}
</script>
