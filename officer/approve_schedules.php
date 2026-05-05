<?php
// admin/approve_schedules.php
session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/User.php';

$db   = getDB();
$role = $_SESSION['user']['role'];

// Paginate
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page - 1) * $limit;
$filter = $_GET['status'] ?? 'pending';

$validFilters = ['pending','approved','rejected','all'];
if (!in_array($filter, $validFilters)) $filter = 'pending';

$where  = $filter !== 'all' ? "WHERE su.status = '$filter'" : '';
$total  = (int)$db->query("SELECT COUNT(*) FROM schedule_uploads su $where")->fetchColumn();
$pages  = max(1, (int)ceil($total / $limit));

$stmt = $db->prepare(
    "SELECT su.*, u.first_name, u.last_name, u.student_id, u.role AS user_role,
            r.first_name AS reviewer_first, r.last_name AS reviewer_last
     FROM schedule_uploads su
     JOIN users u ON su.user_id = u.id
     LEFT JOIN users r ON su.reviewed_by = r.id
     $where
     ORDER BY su.created_at DESC
     LIMIT ? OFFSET ?"
);
$stmt->execute([$limit, $offset]);
$uploads = $stmt->fetchAll();

$pendingCount = (int)$db->query("SELECT COUNT(*) FROM schedule_uploads WHERE status='pending'")->fetchColumn();

$pageTitle = 'Schedule Upload Approvals';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>Schedule Upload Approvals</h1>
            <p><?= $pendingCount ?> pending · <?= $total ?> total</p>
        </div>

        <style>
        .slot-pill { display:inline-block; background:var(--primary-pale); color:var(--primary);
                     border:1px solid var(--primary); border-radius:12px; padding:2px 8px;
                     font-size:11px; font-weight:600; margin:2px; }
        .upload-img { max-width:120px; max-height:90px; object-fit:cover; border-radius:6px;
                      border:1px solid var(--border); cursor:pointer; transition:.2s; }
        .upload-img:hover { transform:scale(1.05); }
        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.7);
                         z-index:9999; align-items:center; justify-content:center; }
        .modal-overlay.open { display:flex; }
        .modal-img { max-width:90vw; max-height:90vh; border-radius:8px; object-fit:contain; }
        </style>

        <!-- Filter tabs -->
        <div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap;">
            <?php foreach (['pending'=>'⏳ Pending','approved'=>'✅ Approved','rejected'=>'❌ Rejected','all'=>'All'] as $f => $label): ?>
            <a href="?status=<?= $f ?>&page=1"
               class="btn btn-sm <?= $filter===$f ? 'btn-primary' : 'btn-outline dark' ?>">
                <?= $label ?>
                <?php if ($f === 'pending' && $pendingCount): ?>
                    <span style="background:#ef4444;color:#fff;border-radius:10px;padding:1px 6px;font-size:10px;margin-left:4px;"><?= $pendingCount ?></span>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>

        <?php if (empty($uploads)): ?>
            <div class="card">
                <div class="empty-state" style="padding:40px;">
                    <div class="empty-icon">📭</div>
                    <p>No <?= $filter === 'all' ? '' : $filter ?> schedule uploads.</p>
                </div>
            </div>
        <?php else: ?>
        <div class="card">
            <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Image</th>
                        <th>Extracted Slots</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th>Reviewed By</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($uploads as $up):
                    $slots = json_decode($up['extracted_data'] ?? '[]', true) ?: [];
                ?>
                <tr>
                    <td>
                        <div style="font-weight:600;"><?= htmlspecialchars($up['first_name'].' '.$up['last_name']) ?></div>
                        <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($up['student_id']) ?></div>
                    </td>
                    <td>
                        <?php if ($up['image_path']): ?>
                        <img src="../public/uploads/schedules/<?= htmlspecialchars($up['image_path']) ?>"
                             class="upload-img" alt="Schedule"
                             onclick="openModal('../public/uploads/schedules/<?= htmlspecialchars($up['image_path']) ?>')">
                        <?php else: ?>
                            <span style="color:var(--text-muted);font-size:12px;">No image</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (empty($slots)): ?>
                            <span style="color:var(--text-muted);font-size:12px;font-style:italic;">No slots - requires manual entry</span>
                        <?php else:
                            // Group by day
                            $slotsByDay = [];
                            foreach ($slots as $sl) {
                                $slotsByDay[$sl['day']][] = $sl;
                            }
                            $dayOrder = ['Monday','Tuesday','Wednesday','Thursday','Friday'];
                            foreach ($dayOrder as $d):
                                if (empty($slotsByDay[$d])) continue;
                        ?>
                            <div style="margin-bottom:3px;font-size:12px;">
                                <span style="font-weight:700;color:var(--primary);min-width:72px;display:inline-block;"><?= substr($d,0,3) ?></span>
                                <?php foreach ($slotsByDay[$d] as $sl): ?>
                                    <span class="slot-pill"><?= htmlspecialchars($sl['start']) ?>–<?= htmlspecialchars($sl['end']) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; endif; ?>
                    </td>
                    <td>
                        <span class="badge badge-<?= $up['status']==='pending'?'late':($up['status']==='approved'?'present':'absent') ?>">
                            <?= ucfirst($up['status']) ?>
                        </span>
                        <?php if ($up['notes']): ?>
                            <div style="font-size:11px;color:var(--text-muted);margin-top:4px;"><?= htmlspecialchars($up['notes']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12px;color:var(--text-muted);white-space:nowrap;">
                        <?= date('M j, Y', strtotime($up['created_at'])) ?><br>
                        <?= date('g:i A', strtotime($up['created_at'])) ?>
                    </td>
                    <td style="font-size:12px;color:var(--text-muted);">
                        <?= $up['reviewer_first'] ? htmlspecialchars($up['reviewer_first'].' '.$up['reviewer_last']) : '—' ?>
                    </td>
                    <td>
                        <?php if ($up['status'] === 'pending'): ?>
                        <div style="display:flex;gap:6px;flex-direction:column;">
                            <button class="btn btn-sm btn-primary"
                                    onclick="openManualEntry(<?= $up['id'] ?>, '<?= htmlspecialchars($up['first_name'].' '.$up['last_name']) ?>', '../public/uploads/schedules/<?= htmlspecialchars($up['image_path']) ?>')">
                                ✏️ Set Availability
                            </button>
                            <button class="btn btn-sm btn-danger"
                                    onclick="rejectSchedule(<?= $up['id'] ?>, this)">
                                ❌ Reject
                            </button>
                        </div>
                        <?php else: ?>
                            <span style="font-size:12px;color:var(--text-muted);">
                                <?= $up['reviewed_at'] ? date('M j', strtotime($up['reviewed_at'])) : '—' ?>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <?php if ($pages > 1): ?>
            <div class="pagination" style="padding:16px;">
                <?php if ($page > 1): ?>
                    <a href="?status=<?= $filter ?>&page=<?= $page-1 ?>" class="btn btn-sm btn-outline dark">← Prev</a>
                <?php endif; ?>
                <span style="font-size:13px;">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="?status=<?= $filter ?>&page=<?= $page+1 ?>" class="btn btn-sm btn-outline dark">Next →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </main>
</div>

<!-- Image modal -->
<div class="modal-overlay" id="imgModal" onclick="closeModal()">
    <img id="modalImg" class="modal-img" src="" alt="Schedule">
</div>

<!-- ✅ NEW: Manual Entry Modal -->
<div class="modal-overlay" id="manualEntryModal" onclick="if(event.target===this) closeManualEntry()">
    <div style="background:white;border-radius:12px;max-width:1200px;width:95%;max-height:90vh;overflow:auto;padding:0;" onclick="event.stopPropagation()">
        <div style="position:sticky;top:0;background:var(--primary);color:white;padding:20px;border-radius:12px 12px 0 0;z-index:10;">
            <h2 style="margin:0;font-size:20px;">Set Availability - <span id="studentName"></span></h2>
            <button onclick="closeManualEntry()" style="position:absolute;top:20px;right:20px;background:none;border:none;color:white;font-size:24px;cursor:pointer;line-height:1;">×</button>
        </div>
        
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;padding:20px;">
            <!-- Left: Schedule Image -->
            <div>
                <h3 style="margin-bottom:10px;">Uploaded Schedule</h3>
                <img id="schedulePreview" src="" style="width:100%;border:2px solid var(--border);border-radius:8px;">
            </div>
            
            <!-- Right: Time Slot Selector -->
            <div>
                <h3 style="margin-bottom:10px;">Select Vacant Time Slots</h3>
                <p style="font-size:13px;color:var(--text-muted);margin-bottom:15px;">
                    Click on time slots when the student is FREE (no classes). Selected slots will be marked as available for OIC duty.
                </p>
                
                <div id="timeSlotGrid" style="display:grid;gap:10px;">
                    <!-- Will be populated by JavaScript -->
                </div>
                
                <div style="margin-top:20px;padding-top:20px;border-top:1px solid var(--border);">
                    <button onclick="saveAvailability()" class="btn btn-primary" style="width:100%;">
                        ✅ Save Availability & Approve
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.time-slot-btn {
    padding: 12px;
    border: 2px solid var(--border);
    border-radius: 6px;
    background: white;
    cursor: pointer;
    transition: all 0.2s;
    font-size: 13px;
    text-align: left;
}
.time-slot-btn:hover {
    border-color: var(--primary);
    background: var(--primary-pale);
}
.time-slot-btn.selected {
    background: var(--primary);
    color: white;
    border-color: var(--primary);
}
.day-section {
    margin-bottom: 15px;
}
.day-header {
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 8px;
    font-size: 14px;
}
</style>

<?php include '../views/footer.php'; ?>
<script>
let currentUploadId = null;
let selectedSlots = [];

function openModal(src) {
    document.getElementById('modalImg').src = src;
    document.getElementById('imgModal').classList.add('open');
}
function closeModal() {
    document.getElementById('imgModal').classList.remove('open');
}

// ✅ Convert 24-hour time to 12-hour format
function formatTime12Hour(time24) {
    const [h, m] = time24.split(':');
    const hour = parseInt(h);
    const ampm = hour >= 12 ? 'PM' : 'AM';
    const hour12 = hour % 12 || 12;
    return `${hour12}:${m} ${ampm}`;
}

// ✅ NEW: Manual Entry Functions
function openManualEntry(uploadId, studentName, imagePath) {
    currentUploadId = uploadId;
    selectedSlots = [];
    
    document.getElementById('studentName').textContent = studentName;
    document.getElementById('schedulePreview').src = imagePath;
    document.getElementById('manualEntryModal').classList.add('open');
    
    // Build time slot grid
    buildTimeSlotGrid();
}

function closeManualEntry() {
    document.getElementById('manualEntryModal').classList.remove('open');
    currentUploadId = null;
    selectedSlots = [];
}

function buildTimeSlotGrid() {
    const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    const morningTimes = [
        {start: '07:00', end: '08:00'},
        {start: '08:00', end: '09:00'},
        {start: '09:00', end: '10:00'},
        {start: '10:00', end: '11:00'},
        {start: '11:00', end: '12:00'}
    ];
    const afternoonTimes = [
        {start: '13:00', end: '14:00'},
        {start: '14:00', end: '15:00'},
        {start: '15:00', end: '16:00'},
        {start: '16:00', end: '17:00'}
    ];
    
    const grid = document.getElementById('timeSlotGrid');
    grid.innerHTML = '';
    
    days.forEach(day => {
        const daySection = document.createElement('div');
        daySection.className = 'day-section';
        
        const dayHeader = document.createElement('div');
        dayHeader.className = 'day-header';
        dayHeader.textContent = day;
        daySection.appendChild(dayHeader);
        
        // Morning section
        const morningLabel = document.createElement('div');
        morningLabel.style.cssText = 'font-size:11px;font-weight:600;color:var(--text-muted);margin:8px 0 6px 0;text-transform:uppercase;letter-spacing:0.5px;';
        morningLabel.textContent = '🌅 Morning';
        daySection.appendChild(morningLabel);
        
        const morningGrid = document.createElement('div');
        morningGrid.style.cssText = 'display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:6px;margin-bottom:12px;';
        
        morningTimes.forEach(time => {
            const btn = document.createElement('button');
            btn.className = 'time-slot-btn';
            btn.textContent = `${formatTime12Hour(time.start)} - ${formatTime12Hour(time.end)}`;
            btn.dataset.day = day;
            btn.dataset.start = time.start;
            btn.dataset.end = time.end;
            
            btn.onclick = function() {
                this.classList.toggle('selected');
                updateSelectedSlots();
            };
            
            morningGrid.appendChild(btn);
        });
        daySection.appendChild(morningGrid);
        
        // Afternoon section
        const afternoonLabel = document.createElement('div');
        afternoonLabel.style.cssText = 'font-size:11px;font-weight:600;color:var(--text-muted);margin:8px 0 6px 0;text-transform:uppercase;letter-spacing:0.5px;';
        afternoonLabel.textContent = '🌤️ Afternoon';
        daySection.appendChild(afternoonLabel);
        
        const afternoonGrid = document.createElement('div');
        afternoonGrid.style.cssText = 'display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:6px;';
        
        afternoonTimes.forEach(time => {
            const btn = document.createElement('button');
            btn.className = 'time-slot-btn';
            btn.textContent = `${formatTime12Hour(time.start)} - ${formatTime12Hour(time.end)}`;
            btn.dataset.day = day;
            btn.dataset.start = time.start;
            btn.dataset.end = time.end;
            
            btn.onclick = function() {
                this.classList.toggle('selected');
                updateSelectedSlots();
            };
            
            afternoonGrid.appendChild(btn);
        });
        daySection.appendChild(afternoonGrid);
        
        grid.appendChild(daySection);
    });
}

function updateSelectedSlots() {
    selectedSlots = [];
    document.querySelectorAll('.time-slot-btn.selected').forEach(btn => {
        selectedSlots.push({
            day: btn.dataset.day,
            start: btn.dataset.start,
            end: btn.dataset.end
        });
    });
}

async function saveAvailability() {
    if (selectedSlots.length === 0) {
        if (!confirm('No time slots selected. This means the student has NO vacant time. Continue?')) {
            return;
        }
    }
    
    const fd = new FormData();
    fd.append('action', 'approve_schedule_manual');
    fd.append('upload_id', currentUploadId);
    fd.append('slots', JSON.stringify(selectedSlots));
    
    try {
        const res = await fetch('../controllers/schedule_upload_controller.php', {method:'POST', body:fd});
        const data = await res.json();
        showToast(data.message, data.success ? 'success' : 'error');
        if (data.success) {
            closeManualEntry();
            location.reload();
        }
    } catch (error) {
        showToast('Error: ' + error.message, 'error');
    }
}

async function approveSchedule(uploadId, btn) {
    if (!confirm('Approve this schedule? The manually set availability will be saved for this member.')) return;
    btn.disabled = true; btn.textContent = 'Approving...';
    const fd = new FormData();
    fd.append('action', 'approve_schedule');
    fd.append('upload_id', uploadId);
    const res  = await fetch('../controllers/schedule_upload_controller.php', {method:'POST', body:fd});
    const data = await res.json();
    showToast(data.message, data.success ? 'success' : 'error');
    if (data.success) location.reload();
    else { btn.disabled = false; btn.textContent = '✅ Approve'; }
}

async function rejectSchedule(uploadId, btn) {
    const notes = prompt('Reason for rejection (optional):') ?? '';
    btn.disabled = true; btn.textContent = 'Rejecting...';
    const fd = new FormData();
    fd.append('action', 'reject_schedule');
    fd.append('upload_id', uploadId);
    fd.append('notes', notes);
    const res  = await fetch('../controllers/schedule_upload_controller.php', {method:'POST', body:fd});
    const data = await res.json();
    if (data.success) location.reload();
    else { showToast(data.message, 'error'); btn.disabled = false; btn.textContent = '❌ Reject'; }
}
</script>
