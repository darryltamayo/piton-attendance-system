<?php
// officer/change_password.php — works for members AND officers

session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('officer');

require_once __DIR__ . '/../models/User.php';

$userModel = new User();
$userId    = $_SESSION['user']['id'];
$role      = $_SESSION['user']['role'];

// Officers also use this page; route sidebar accordingly
$sidebarFile = ($role === 'officer') ? '../officer/_sidebar.php' : '_sidebar.php';

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password']     ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$current || !$new || !$confirm) {
        $result = ['success' => false, 'message' => 'All fields are required.'];
    } elseif ($new !== $confirm) {
        $result = ['success' => false, 'message' => 'New passwords do not match.'];
    } elseif (strlen($new) < 8) {
        $result = ['success' => false, 'message' => 'New password must be at least 8 characters.'];
    } else {
        $result = $userModel->changeOwnPassword($userId, $current, $new);
    }
}

$pageTitle = 'Change Password';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include $sidebarFile; ?>
    <main class="main-content">
        <div class="page-header">
            <h1>Change Password</h1>
            <p>Enter your current password, then choose a new one.</p>
        </div>

        <div class="card" style="max-width:420px;">
            <?php if ($result !== null): ?>
                <div class="alert alert-<?= $result['success'] ? 'success' : 'error' ?>">
                    <?= htmlspecialchars($result['message']) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="settings-form" autocomplete="off">
                <div class="form-group">
                    <label>Current Password <span class="req">*</span></label>
                    <div style="position:relative;">
                        <input type="password" name="current_password" id="cur_pw"
                               placeholder="Your current password" required autocomplete="current-password">
                        <button type="button" class="pw-toggle" onclick="togglePw('cur_pw',this)" tabindex="-1">👁</button>
                    </div>
                </div>
                <div class="form-group">
                    <label>New Password <span class="req">*</span></label>
                    <div style="position:relative;">
                        <input type="password" name="new_password" id="new_pw"
                               placeholder="At least 8 characters" required autocomplete="new-password"
                               oninput="checkStrength(this.value)">
                        <button type="button" class="pw-toggle" onclick="togglePw('new_pw',this)" tabindex="-1">👁</button>
                    </div>
                    <div id="strengthBar" style="height:4px;border-radius:2px;margin-top:6px;background:var(--border);transition:.3s;">
                        <div id="strengthFill" style="height:100%;border-radius:2px;width:0;transition:.3s;"></div>
                    </div>
                    <small id="strengthLabel" style="color:var(--text-muted);">Enter a password</small>
                </div>
                <div class="form-group">
                    <label>Confirm New Password <span class="req">*</span></label>
                    <div style="position:relative;">
                        <input type="password" name="confirm_password" id="conf_pw"
                               placeholder="Repeat new password" required autocomplete="new-password">
                        <button type="button" class="pw-toggle" onclick="togglePw('conf_pw',this)" tabindex="-1">👁</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top:4px;">
                    🔒 Change Password
                </button>
            </form>
        </div>
    </main>
</div>

<style>
.pw-toggle {
    position:absolute; right:10px; top:50%; transform:translateY(-50%);
    background:none; border:none; cursor:pointer; font-size:16px; color:var(--text-muted); padding:0;
}
</style>

<?php include '../views/footer.php'; ?>
<script>
function togglePw(id, btn) {
    const el = document.getElementById(id);
    el.type  = el.type === 'password' ? 'text' : 'password';
    btn.textContent = el.type === 'password' ? '👁' : '🙈';
}

function checkStrength(pw) {
    let score = 0;
    if (pw.length >= 8)  score++;
    if (pw.length >= 12) score++;
    if (/[A-Z]/.test(pw))       score++;
    if (/[0-9]/.test(pw))       score++;
    if (/[^A-Za-z0-9]/.test(pw)) score++;

    const fill  = document.getElementById('strengthFill');
    const label = document.getElementById('strengthLabel');
    const map   = [
        { w:'0%',   c:'#ef4444', t:'Too short' },
        { w:'25%',  c:'#ef4444', t:'Weak' },
        { w:'50%',  c:'#f59e0b', t:'Fair' },
        { w:'75%',  c:'#3b82f6', t:'Good' },
        { w:'100%', c:'#22c55e', t:'Strong' },
    ];
    const s = map[Math.min(score, 4)];
    fill.style.width      = s.w;
    fill.style.background = s.c;
    label.textContent     = s.t;
    label.style.color     = s.c;
}
</script>
