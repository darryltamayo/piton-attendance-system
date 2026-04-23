<?php
// officer/update_profile.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer'); // officers + admins can edit their own profile

require_once __DIR__ . '/../models/User.php';

$userModel     = new User();
$userId        = $_SESSION['user']['id'];
$user          = $userModel->findById($userId);
$hasPending    = $userModel->hasPendingRequest($userId);
$latestRequest = $userModel->getLatestRequest($userId);

$pageTitle = 'Update Profile';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; // officer sidebar ?>
    <main class="main-content">

        <div class="page-header">
            <h1>Update Profile</h1>
            <p>All changes require admin approval. Password changes are not available here.</p>
        </div>

        <style>
        .profile-grid { display:grid; grid-template-columns:300px 1fr; gap:24px; align-items:start; }
        @media(max-width:900px){ .profile-grid { grid-template-columns:1fr; } }
        .diff-row { display:grid; grid-template-columns:120px 1fr 1fr; gap:8px; padding:7px 0; border-bottom:1px solid var(--border); font-size:13px; align-items:center; }
        .diff-row:last-child { border-bottom:none; }
        .diff-label { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.4px; color:var(--text-muted); }
        .diff-new.changed { background:#e8f5e9; color:#166534; padding:2px 7px; border-radius:4px; font-weight:600; }
        .diff-new.same    { color:var(--text-muted); font-style:italic; font-size:12px; }
        .req-bar { display:flex; align-items:center; gap:8px; padding:11px 14px; border-radius:var(--radius); margin-bottom:14px; font-size:13px; font-weight:500; }
        .req-bar.pending  { background:var(--warning-bg); color:var(--warning); border:1.5px solid #fcd34d; }
        .req-bar.approved { background:var(--success-bg); color:var(--success); border:1.5px solid #86efac; }
        .req-bar.rejected { background:var(--danger-bg);  color:var(--danger);  border:1.5px solid #fca5a5; }
        .fsec { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.6px; color:var(--text-muted); margin:18px 0 8px; padding-bottom:6px; border-bottom:1px solid var(--border); }
        .fsec:first-of-type { margin-top:0; }
        </style>

        <div class="profile-grid">

            <!-- LEFT: current profile + request status -->
            <div>
                <div class="card">
                    <div class="card-header"><h3>Current Profile</h3></div>
                    <dl class="profile-dl">
                        <dt>Student ID</dt><dd><?= htmlspecialchars($user['student_id']) ?></dd>
                        <dt>First Name</dt><dd><?= htmlspecialchars($user['first_name']) ?></dd>
                        <dt>Middle Name</dt><dd><?= htmlspecialchars($user['middle_name'] ?: '—') ?></dd>
                        <dt>Last Name</dt><dd><?= htmlspecialchars($user['last_name']) ?></dd>
                        <dt>Email</dt><dd><?= htmlspecialchars($user['email']) ?></dd>
                        <dt>Year Level</dt><dd><?= htmlspecialchars($user['year_level']) ?></dd>
                        <dt>Section</dt><dd><?= htmlspecialchars($user['section']) ?></dd>
                        <dt>Role</dt><dd><span class="badge badge-<?= $user['role'] ?>"><?= ucfirst($user['role']) ?></span></dd>
                    </dl>
                </div>


                <!-- Avatar Upload -->
                <div class="card" style="margin-top:0;">
                    <div class="card-header"><h3>📷 Profile Picture</h3></div>
                    <div style="text-align:center;padding:8px 0 16px;">
                        <?php
                        $avatarSrc = !empty($user['profile_picture'])
                            ? '../public/uploads/avatars/' . htmlspecialchars($user['profile_picture'])
                            : null;
                        ?>
                        <div id="avatarPreview" style="width:96px;height:96px;border-radius:50%;margin:0 auto 12px;overflow:hidden;border:3px solid var(--primary);background:var(--primary);display:flex;align-items:center;justify-content:center;">
                            <?php if ($avatarSrc): ?>
                                <img src="<?= $avatarSrc ?>" id="avatarImg"
                                     style="width:100%;height:100%;object-fit:cover;">
                            <?php else: ?>
                                <span id="avatarInitials" style="font-size:32px;font-weight:700;color:#fff;letter-spacing:-1px;">
                                    <?= strtoupper(substr($user['first_name'],0,1) . substr($user['last_name'],0,1)) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div id="avatarMsg" class="alert" style="display:none;margin-bottom:10px;font-size:12px;"></div>
                        <label class="btn btn-outline dark" style="cursor:pointer;font-size:13px;">
                            📁 Choose Photo
                            <input type="file" id="avatarInput" accept="image/*" style="display:none;" onchange="previewAndUploadAvatar(this)">
                        </label>
                        <p style="font-size:11px;color:var(--text-muted);margin-top:8px;">JPG, PNG, GIF or WEBP · Max 2MB</p>
                    </div>
                </div>

                <?php if ($latestRequest): ?>
                <div class="card" style="margin-top:0;">
                    <div class="card-header"><h3>Latest Request</h3></div>
                    <div class="req-bar <?= $latestRequest['status'] ?>">
                        <?php if ($latestRequest['status'] === 'pending'): ?>
                            ⏳ Awaiting admin review
                        <?php elseif ($latestRequest['status'] === 'approved'): ?>
                            ✅ Approved on <?= date('M d, Y', strtotime($latestRequest['reviewed_at'])) ?>
                        <?php else: ?>
                            ❌ Rejected on <?= date('M d, Y', strtotime($latestRequest['reviewed_at'])) ?>
                        <?php endif; ?>
                    </div>

                    <?php
                    $fieldMap = [
                        'First Name'  => ['first_name',  'new_first_name'],
                        'Middle Name' => ['middle_name', 'new_middle_name'],
                        'Last Name'   => ['last_name',   'new_last_name'],
                        'Email'       => ['email',       'new_email'],
                        'Year Level'  => ['year_level',  'new_year_level'],
                        'Section'     => ['section',     'new_section'],
                        'Birthday'    => ['birthday',    'new_birthday'],
                        'Sex'         => ['sex',         'new_sex'],
                        'Gender'      => ['gender',      'new_gender'],
                        'Address'     => ['address',     'new_address'],
                    ];
                    $anyShown = false;
                    foreach ($fieldMap as $label => [$curKey, $newKey]):
                        $newVal = $latestRequest[$newKey] ?? null;
                        if ($newVal === null) continue;
                        $anyShown = true;
                        $changed  = ($newVal !== ($user[$curKey] ?? ''));
                    ?>
                        <div class="diff-row">
                            <span class="diff-label"><?= $label ?></span>
                            <span style="color:var(--text-muted);font-size:13px;"><?= htmlspecialchars($user[$curKey] ?: '—') ?></span>
                            <span class="diff-new <?= $changed ? 'changed' : 'same' ?>">
                                <?= $changed ? htmlspecialchars($newVal) : '(no change)' ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$anyShown): ?>
                        <p style="font-size:13px;color:var(--text-muted);">No field changes recorded.</p>
                    <?php endif; ?>

                    <p style="margin-top:10px;font-size:11px;color:var(--text-muted);">
                        Submitted: <?= date('M d, Y g:i A', strtotime($latestRequest['requested_at'])) ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>

            <!-- RIGHT: update form -->
            <div class="card">
                <div class="card-header"><h3>Submit Update Request</h3></div>

                <?php if ($hasPending): ?>
                    <div class="alert alert-warning">
                        ⏳ You already have a pending request. You cannot submit another until it is reviewed by the admin.
                    </div>
                <?php else: ?>

                <p style="font-size:13px;color:var(--text-muted);margin-bottom:16px;">
                    Edit the fields you want to change, then click <strong>Submit for Approval</strong>.
                    Fields unchanged from your current profile will be ignored.
                    <strong>Password changes are not available here.</strong>
                </p>

                <div id="formAlert" class="alert" style="display:none;"></div>

                <form id="updateForm">
                    <div class="fsec">Personal Information</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name <span class="req">*</span></label>
                            <input type="text" id="first_name" name="first_name"
                                   value="<?= htmlspecialchars($user['first_name']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Middle Name</label>
                            <input type="text" id="middle_name" name="middle_name"
                                   value="<?= htmlspecialchars($user['middle_name'] ?? '') ?>"
                                   placeholder="Optional">
                        </div>
                        <div class="form-group">
                            <label>Last Name <span class="req">*</span></label>
                            <input type="text" id="last_name" name="last_name"
                                   value="<?= htmlspecialchars($user['last_name']) ?>" required>
                        </div>
                    </div>

                    <div class="fsec">Contact &amp; Academic Info</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Email Address</label>
                            <input type="email" id="email" name="email"
                                   value="<?= htmlspecialchars($user['email']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Year Level</label>
                            <select id="year_level" name="year_level">
                                <?php foreach (['1st Year','2nd Year','3rd Year','4th Year'] as $y): ?>
                                    <option value="<?= $y ?>" <?= $user['year_level'] === $y ? 'selected' : '' ?>><?= $y ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Section</label>
                            <input type="text" id="section" name="section"
                                   value="<?= htmlspecialchars($user['section']) ?>"
                                   placeholder="e.g. BSIT 2A">
                        </div>
                    </div>

                    <div style="display:flex;gap:10px;margin-top:12px;">
                        <button type="submit" class="btn btn-primary" id="submitBtn">Submit for Approval</button>
                        <button type="button" class="btn btn-outline dark" id="resetBtn">Reset</button>
                    </div>

                    <p style="margin-top:12px;font-size:12px;color:var(--text-muted);">
                        Your profile will only change after an admin approves this request.
                    </p>
                </form>

                <?php endif; ?>
            </div>
        </div>

    </main>
</div>

<?php include '../views/footer.php'; ?>

<script>
const original = {
    first_name:  <?= json_encode($user['first_name']) ?>,
    middle_name: <?= json_encode($user['middle_name'] ?? '') ?>,
    last_name:   <?= json_encode($user['last_name']) ?>,
    email:       <?= json_encode($user['email']) ?>,
    year_level:  <?= json_encode($user['year_level']) ?>,
    section:     <?= json_encode($user['section']) ?>,
    birthday:    <?= json_encode($user['birthday'] ?? '') ?>,
    sex:         <?= json_encode($user['sex'] ?? '') ?>,
    gender:      <?= json_encode($user['gender'] ?? '') ?>,
    address:     <?= json_encode($user['address'] ?? '') ?>
};

document.getElementById('resetBtn')?.addEventListener('click', () => {
    for (const [k, v] of Object.entries(original)) {
        const el = document.getElementById(k);
        if (el) el.value = v;
    }
    const al = document.getElementById('formAlert');
    if (al) al.style.display = 'none';
});

document.getElementById('updateForm')?.addEventListener('submit', async e => {
    e.preventDefault();

    // Detect if anything changed
    let changed = false;
    for (const k of Object.keys(original)) {
        const el = document.getElementById(k);
        if (el && el.value.trim() !== String(original[k]).trim()) { changed = true; break; }
    }
    if (!changed) {
        showAlert('No changes detected. Please modify at least one field before submitting.', 'error');
        return;
    }

    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.textContent = 'Submitting...';

    const fd = new FormData(e.target);
    fd.append('action', 'update_profile');

    try {
        const res  = await fetch('../controllers/user_controller.php', { method: 'POST', body: fd });
        const data = await res.json();
        showAlert(data.message, data.success ? 'success' : 'error');
        if (data.success) {
            setTimeout(() => location.reload(), 1800);
        }
    } catch (err) {
        showAlert('Network error. Please try again.', 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Submit for Approval';
    }
});


function previewAndUploadAvatar(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    const msg  = document.getElementById('avatarMsg');

    // Preview immediately
    const reader = new FileReader();
    reader.onload = e => {
        const preview = document.getElementById('avatarPreview');
        preview.innerHTML = '<img src="' + e.target.result + '" style="width:100%;height:100%;object-fit:cover;">';
    };
    reader.readAsDataURL(file);

    // Upload
    const fd = new FormData();
    fd.append('action', 'upload_avatar');
    fd.append('avatar', file);

    msg.style.display = 'block';
    msg.className = 'alert';
    msg.textContent = 'Uploading...';

    fetch('../controllers/user_controller.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            msg.className = 'alert alert-' + (data.success ? 'success' : 'error');
            msg.textContent = data.message;
            setTimeout(() => { msg.style.display = 'none'; }, 4000);
        })
        .catch(() => {
            msg.className = 'alert alert-error';
            msg.textContent = 'Upload failed. Please try again.';
        });
}

function calcAge(dob, targetId) {
    if (!dob) return;
    const today = new Date();
    const birth = new Date(dob);
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age--;
    const el = document.getElementById(targetId);
    if (el) el.value = age >= 0 ? age : '';
}

function showAlert(msg, type) {
    const el = document.getElementById('formAlert');
    if (!el) return;
    el.style.display = 'block';
    el.className = 'alert alert-' + type;
    el.textContent = msg;
}
</script>
