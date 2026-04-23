<?php
// admin/reset_password.php

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/User.php';

$userModel = new User();
$result    = null;
$target    = null;

// Step 1: find user to reset
if (isset($_GET['user_id'])) {
    $target = $userModel->findById((int)$_GET['user_id']);
}

// Step 2: admin changes own password (current password required)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['self_change'])) {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password']     ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$current || !$new || !$confirm) {
        $result = ['success' => false, 'message' => 'All fields are required.'];
    } elseif ($new !== $confirm) {
        $result = ['success' => false, 'message' => 'New passwords do not match.'];
    } else {
        $result = $userModel->changeOwnPassword($_SESSION['user']['id'], $current, $new);
    }
}

// Step 3: admin resets another user's password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['target_user_id'])) {
    $tid     = (int)$_POST['target_user_id'];
    $new     = $_POST['new_password']    ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $target  = $userModel->findById($tid);

    if (!$target) {
        $result = ['success' => false, 'message' => 'User not found.'];
    } elseif ($new !== $confirm) {
        $result = ['success' => false, 'message' => 'Passwords do not match.'];
    } else {
        $result = $userModel->adminResetPassword($tid, $new);
        if ($result['success']) { $target = $userModel->findById($tid); }
    }
}

// Search users
$search  = trim($_GET['search'] ?? '');
$users   = [];
if ($search !== '') {
    $users = $userModel->searchPaginated($search, '', 0, 30);
}

$pageTitle = 'Reset Password';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>Password Management</h1>
            <p>Change your own password or reset another user's password.</p>
        </div>

        <?php if ($result !== null): ?>
            <div class="alert alert-<?= $result['success'] ? 'success' : 'error' ?>">
                <?= htmlspecialchars($result['message']) ?>
            </div>
        <?php endif; ?>

        <style>
        .pw-toggle {
            position:absolute; right:10px; top:50%; transform:translateY(-50%);
            background:none; border:none; cursor:pointer; font-size:16px; color:var(--text-muted); padding:0;
        }
        .pw-grid { display:grid; grid-template-columns:1fr 1fr; gap:24px; align-items:start; }
        @media(max-width:900px){ .pw-grid { grid-template-columns:1fr; } }
        </style>

        <div class="pw-grid">

            <!-- ── Left: Admin changes own password ── -->
            <div class="card">
                <div class="card-header">
                    <h3>🔑 Change My Password</h3>
                </div>
                <form method="POST" class="settings-form" autocomplete="off">
                    <input type="hidden" name="self_change" value="1">
                    <div class="form-group">
                        <label>Current Password <span class="req">*</span></label>
                        <div style="position:relative;">
                            <input type="password" name="current_password" id="a_cur"
                                   placeholder="Your current password" required autocomplete="current-password">
                            <button type="button" class="pw-toggle" onclick="togglePw('a_cur',this)" tabindex="-1">👁</button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>New Password <span class="req">*</span></label>
                        <div style="position:relative;">
                            <input type="password" name="new_password" id="a_new"
                                   placeholder="At least 8 characters" required autocomplete="new-password"
                                   oninput="checkStrength(this.value,'a_bar','a_label')">
                            <button type="button" class="pw-toggle" onclick="togglePw('a_new',this)" tabindex="-1">👁</button>
                        </div>
                        <div style="height:4px;border-radius:2px;margin-top:6px;background:var(--border);">
                            <div id="a_bar" style="height:100%;border-radius:2px;width:0;transition:.3s;"></div>
                        </div>
                        <small id="a_label" style="color:var(--text-muted);">Enter a password</small>
                    </div>
                    <div class="form-group">
                        <label>Confirm New Password <span class="req">*</span></label>
                        <div style="position:relative;">
                            <input type="password" name="confirm_password" id="a_conf"
                                   placeholder="Repeat new password" required autocomplete="new-password">
                            <button type="button" class="pw-toggle" onclick="togglePw('a_conf',this)" tabindex="-1">👁</button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-top:4px;">🔒 Update My Password</button>
                </form>
            </div>

            <!-- ── Right: Reset another user's password ── -->
            <div class="card">
                <div class="card-header">
                    <h3>🔧 Reset a User's Password</h3>
                </div>

                <!-- Search -->
                <form method="GET" class="filter-bar" style="margin-bottom:16px;">
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                           placeholder="Search by Student ID or name..." style="flex:1;">
                    <button type="submit" class="btn btn-primary">Search</button>
                </form>

                <?php if ($search !== '' && empty($users)): ?>
                    <p class="empty-text">No users found matching "<?= htmlspecialchars($search) ?>".</p>
                <?php endif; ?>

                <?php if (!empty($users)): ?>
                <div style="overflow-x:auto;margin-bottom:16px;">
                <table class="data-table">
                    <thead>
                        <tr><th>Student ID</th><th>Name</th><th>Role</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr <?= ($target && $target['id'] === $u['id']) ? 'style="background:var(--primary-pale);"' : '' ?>>
                            <td><code style="font-size:12px;"><?= htmlspecialchars($u['student_id']) ?></code></td>
                            <td><?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?></td>
                            <td><span class="badge badge-<?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>
                            <td>
                                <a href="?search=<?= urlencode($search) ?>&user_id=<?= $u['id'] ?>"
                                   class="btn btn-sm btn-outline dark">Select</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>

                <!-- Reset form — shown only after a user is selected -->
                <?php if ($target): ?>
                <div style="background:var(--primary-pale);border:1px solid var(--border);border-radius:var(--radius);padding:12px 14px;margin-bottom:16px;font-size:13px;">
                    Resetting password for:
                    <strong><?= htmlspecialchars($target['first_name'] . ' ' . $target['last_name']) ?></strong>
                    — <code><?= htmlspecialchars($target['student_id']) ?></code>
                    <span class="badge badge-<?= $target['role'] ?>" style="margin-left:4px;"><?= ucfirst($target['role']) ?></span>
                </div>
                <form method="POST" class="settings-form" autocomplete="off">
                    <input type="hidden" name="target_user_id" value="<?= $target['id'] ?>">
                    <div class="form-group">
                        <label>New Password <span class="req">*</span></label>
                        <div style="position:relative;">
                            <input type="password" name="new_password" id="r_new"
                                   placeholder="At least 8 characters" required autocomplete="new-password"
                                   oninput="checkStrength(this.value,'r_bar','r_label')">
                            <button type="button" class="pw-toggle" onclick="togglePw('r_new',this)" tabindex="-1">👁</button>
                        </div>
                        <div style="height:4px;border-radius:2px;margin-top:6px;background:var(--border);">
                            <div id="r_bar" style="height:100%;border-radius:2px;width:0;transition:.3s;"></div>
                        </div>
                        <small id="r_label" style="color:var(--text-muted);">Enter a password</small>
                    </div>
                    <div class="form-group">
                        <label>Confirm Password <span class="req">*</span></label>
                        <div style="position:relative;">
                            <input type="password" name="confirm_password" id="r_conf"
                                   placeholder="Repeat new password" required autocomplete="new-password">
                            <button type="button" class="pw-toggle" onclick="togglePw('r_conf',this)" tabindex="-1">👁</button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-danger"
                            onclick="return confirm('Reset password for <?= htmlspecialchars(addslashes($target['first_name'])) ?>?')"
                            style="margin-top:4px;">
                        🔧 Reset Password
                    </button>
                </form>
                <?php elseif ($search === ''): ?>
                    <p style="font-size:13px;color:var(--text-muted);">Search for a user above, then click <strong>Select</strong> to reset their password.</p>
                <?php endif; ?>
            </div>

        </div>

    </main>
</div>

<?php include '../views/footer.php'; ?>
<script>
function togglePw(id, btn) {
    const el = document.getElementById(id);
    el.type  = el.type === 'password' ? 'text' : 'password';
    btn.textContent = el.type === 'password' ? '👁' : '🙈';
}
function checkStrength(pw, barId, labelId) {
    let score = 0;
    if (pw.length >= 8)           score++;
    if (pw.length >= 12)          score++;
    if (/[A-Z]/.test(pw))         score++;
    if (/[0-9]/.test(pw))         score++;
    if (/[^A-Za-z0-9]/.test(pw))  score++;
    const map = [
        { w:'0%',   c:'#ef4444', t:'Too short' },
        { w:'25%',  c:'#ef4444', t:'Weak' },
        { w:'50%',  c:'#f59e0b', t:'Fair' },
        { w:'75%',  c:'#3b82f6', t:'Good' },
        { w:'100%', c:'#22c55e', t:'Strong' },
    ];
    const s = map[Math.min(score, 4)];
    const fill  = document.getElementById(barId);
    const label = document.getElementById(labelId);
    fill.style.width      = s.w;
    fill.style.background = s.c;
    label.textContent     = s.t;
    label.style.color     = s.c;
}
</script>
