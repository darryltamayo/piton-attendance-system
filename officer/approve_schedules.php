<?php
// officer/approve_schedules.php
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
                            <span style="color:var(--text-muted);font-size:12px;font-style:italic;">No vacant slots extracted</span>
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
                            <button class="btn btn-sm btn-success"
                                    onclick="approveSchedule(<?= $up['id'] ?>, this)">
                                ✅ Approve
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

<?php include '../views/footer.php'; ?>
<script>
function openModal(src) {
    document.getElementById('modalImg').src = src;
    document.getElementById('imgModal').classList.add('open');
}
function closeModal() {
    document.getElementById('imgModal').classList.remove('open');
}

async function approveSchedule(uploadId, btn) {
    if (!confirm('Approve this schedule? The extracted availability will be saved for this member.')) return;
    btn.disabled = true; btn.textContent = 'Approving...';
    const fd = new FormData();
    fd.append('action', 'approve_schedule');
    fd.append('upload_id', uploadId);
    const res  = await fetch('../controllers/schedule_upload_controller.php', {method:'POST', body:fd});
    const data = await res.json();
    alert(data.message);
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
    else { alert(data.message); btn.disabled = false; btn.textContent = '❌ Reject'; }
}
</script>
