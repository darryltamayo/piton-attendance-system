<?php
// views/header.php
// Expects: $pageTitle, $currentUser (optional)
$currentUser = $currentUser ?? ($_SESSION['user'] ?? null);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle ?? 'PITON') ?> — PITON Attendance System</title>
<link rel="stylesheet" href="<?= $baseUrl ?? '../' ?>public/css/style.css?v=<?= time() ?>">
</head>
<body>
<header class="site-header">
    <div class="header-left">
        <div class="site-logo">
            <img src="<?= $baseUrl ?? '../' ?>public/piton-logo.png" alt="PITON" class="site-logo-img" style="height:32px;width:32px;object-fit:contain;display:block;flex-shrink:0;">
            <div>
                <span class="site-name">PITON</span>
                <span class="page-title-small"><?= htmlspecialchars($pageTitle ?? '') ?></span>
            </div>
        </div>
    </div>
    <div class="header-right">
        <?php if ($currentUser): ?>
            <span class="user-badge">
                <?= htmlspecialchars($currentUser['first_name'] . ' ' . $currentUser['last_name']) ?>
                <em>(<?= ucfirst($currentUser['role']) ?>)</em>
            </span>
            <a href="<?= $baseUrl ?? '../' ?>auth/logout.php" class="btn btn-outline">Logout</a>
        <?php else: ?>
            <a href="<?= $baseUrl ?? '../' ?>auth/login.php" class="btn btn-primary">Login</a>
            <a href="<?= $baseUrl ?? '../' ?>auth/register.php" class="btn btn-outline">Register</a>
        <?php endif; ?>
    </div>
</header>
