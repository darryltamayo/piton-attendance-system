<?php
// admin/manage_users.php
session_start();
require_once __DIR__ . '/../config/auth_guard.php';
auth_require('admin');

require_once __DIR__ . '/../models/User.php';

$userModel = new User();
$message   = '';
$error     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($action === 'change_role') {
        $role = $_POST['role'] ?? '';
        if (in_array($role, ['admin','officer','member'])) {
            $userModel->updateRole($id, $role);
            $message = 'Role updated successfully.';
        }
    } elseif ($action === 'kickout') {
        // Safety: cannot kick out admin
        $target = $userModel->findById($id);
        if ($target && $target['role'] === 'admin') {
            $error = 'Admin accounts cannot be kicked out.';
        } else {
            $userModel->kickout($id);
            $message = 'User has been moved to the Kickout list. All their history is preserved.';
        }
    } elseif ($action === 'restore') {
        $userModel->restore($id);
        $message = 'User restored to Active list.';
    }
}

$tab    = $_GET['tab'] ?? 'active';
$search = trim($_GET['search'] ?? '');
$role   = $_GET['role']   ?? '';
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = 20;
$offset = ($page - 1) * $limit;

if ($tab === 'kickout') {
    $users = $userModel->getKickoutList($search, $offset, $limit);
    $total = $userModel->countKickout($search);
} else {
    $users = $userModel->searchPaginated($search, $role, $offset, $limit);
    $total = $userModel->countSearch($search, $role);
}
$pages        = max(1, (int)ceil($total / $limit));
$kickoutCount = $userModel->countKickout();

$pageTitle = 'Manage Users';
$baseUrl   = '../';
include '../views/header.php';
?>
<div class="layout">
    <?php include '_sidebar.php'; ?>
    <main class="main-content">

        <div class="page-header">
            <h1>Manage Users</h1>
            <p><?= number_format($total) ?> user(s) in current view</p>
        </div>

        <?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<style>
.user-tabs { display:flex; gap:8px; margin-bottom:16px; }
.user-tab  { padding:8px 18px; border-radius:6px; font-size:13px; font-weight:600; text-decoration:none; border:1.5px solid var(--primary); color:var(--primary); background:#fff; }
.user-tab.active { background:var(--primary); color:#fff; }
.kickout-badge { background:#fee2e2; color:#991b1b; padding:2px 8px; border-radius:10px; font-size:11px; font-weight:700; margin-left:4px; }
</style>

        <!-- Tabs -->
        <div class="user-tabs">
            <a href="?tab=active&search=<?= urlencode($search) ?>&role=<?= urlencode($role) ?>"
               class="user-tab <?= $tab==='active'?'active':'' ?>">
                ✅ Active Users
            </a>
            <a href="?tab=kickout&search=<?= urlencode($search) ?>"
               class="user-tab <?= $tab==='kickout'?'active':'' ?>">
                🚫 Kickout List
                <?php if ($kickoutCount > 0): ?>
                    <span class="kickout-badge"><?= $kickoutCount ?></span>
                <?php endif; ?>
            </a>
        </div>

        <div class="card">
            <!-- Search / Filter bar -->
            <form method="GET" class="filter-bar">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                       placeholder="Search by ID, name..." style="flex:1;">
                <?php if ($tab === 'active'): ?>
                <select name="role">
                    <option value="">All Roles</option>
                    <option value="admin"   <?= $role==='admin'  ?'selected':'' ?>>Admin</option>
                    <option value="officer" <?= $role==='officer'?'selected':'' ?>>Officer</option>
                    <option value="member"  <?= $role==='member' ?'selected':'' ?>>Member</option>
                </select>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Search</button>
                <a href="?tab=<?= $tab ?>" class="btn btn-outline dark">Clear</a>
            </form>

            <?php if ($tab === 'kickout' && empty($users)): ?>
                <div class="empty-state" style="padding:40px;">
                    <div class="empty-icon">✅</div>
                    <p>No users in the Kickout list<?= $search ? ' matching "'.$search.'"' : '' ?>.</p>
                </div>

            <?php else: ?>
            <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Student ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Year / Section</th>
                        <th>Role</th>
                        <?php if ($tab === 'active'): ?>
                            <th>Change Role</th>
                            <th>Kickout</th>
                        <?php else: ?>
                            <th>Kicked Out</th>
                            <th>Restore</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td><code style="font-size:12px;"><?= htmlspecialchars($u['student_id']) ?></code></td>
                    <td style="font-weight:600;">
                        <?= htmlspecialchars($u['first_name'].' '.($u['middle_name']?$u['middle_name'].' ':'').$u['last_name']) ?>
                    </td>
                    <td style="font-size:12px;color:var(--text-muted);"><?= htmlspecialchars($u['email']) ?></td>
                    <td style="font-size:12px;"><?= htmlspecialchars($u['year_level'].' · '.$u['section']) ?></td>
                    <td><span class="badge badge-<?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>

                    <?php if ($tab === 'active'): ?>
                    <!-- Change Role -->
                    <td>
                        <form method="POST" style="display:flex;gap:4px;">
                            <input type="hidden" name="action"  value="change_role">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <select name="role" style="font-size:12px;padding:4px 8px;">
                                <option value="admin"   <?= $u['role']==='admin'  ?'selected':'' ?>>Admin</option>
                                <option value="officer" <?= $u['role']==='officer'?'selected':'' ?>>Officer</option>
                                <option value="member"  <?= $u['role']==='member' ?'selected':'' ?>>Member</option>
                            </select>
                            <button class="btn btn-sm btn-primary">Save</button>
                        </form>
                    </td>
                    <!-- Kickout -->
                    <td>
                        <?php if ($u['role'] !== 'admin'): ?>
                        <form method="POST" onsubmit="return confirm('Move <?= htmlspecialchars(addslashes($u['first_name'])) ?> to the Kickout list?\n\nThis is reversible. All their history will be preserved.')">
                            <input type="hidden" name="action"  value="kickout">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button class="btn btn-sm btn-danger">🚫 Kickout</button>
                        </form>
                        <?php else: ?>
                            <span style="font-size:11px;color:var(--text-muted);">Protected</span>
                        <?php endif; ?>
                    </td>

                    <?php else: ?>
                    <!-- Show when kicked out -->
                    <td style="font-size:12px;color:var(--text-muted);">
                        <?= isset($u['updated_at']) ? date('M d, Y', strtotime($u['updated_at'])) : '—' ?>
                    </td>
                    <!-- Restore -->
                    <td>
                        <form method="POST" onsubmit="return confirm('Restore <?= htmlspecialchars(addslashes($u['first_name'])) ?> to the Active list?')">
                            <input type="hidden" name="action"  value="restore">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button class="btn btn-sm btn-success">↩ Restore</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <?php if ($pages > 1): ?>
            <div class="pagination" style="padding:16px;">
                <?php $qs = '?tab='.$tab.'&search='.urlencode($search).'&role='.urlencode($role); ?>
                <?php if ($page > 1): ?>
                    <a href="<?= $qs ?>&page=<?= $page-1 ?>" class="btn btn-sm btn-outline dark">← Prev</a>
                <?php endif; ?>
                <span style="font-size:13px;">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a href="<?= $qs ?>&page=<?= $page+1 ?>" class="btn btn-sm btn-outline dark">Next →</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Kickout info box -->
        <?php if ($tab === 'active'): ?>
        <div style="margin-top:12px;padding:12px 16px;background:var(--primary-pale);border:1px solid var(--primary);border-radius:var(--radius);font-size:13px;color:var(--primary);">
            ℹ️ <strong>Kickout</strong> is a soft removal — the user's attendance, fines, and profile are fully preserved.
            They will not appear in active lists or be assignable for OIC duty until restored.
        </div>
        <?php endif; ?>

    </main>
</div>
<?php include '../views/footer.php'; ?>
