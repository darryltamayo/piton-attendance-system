<?php
// auth/login.php

session_start();
if (isset($_SESSION['user'])) {
    header('Location: ../' . $_SESSION['user']['role'] . '/dashboard.php');
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/User.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId = trim($_POST['student_id'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($studentId && $password) {
        $userModel = new User();
        // Find user first to give specific error messages
        $found = $userModel->findByStudentId($studentId);
        if (!$found) {
            $error = 'No account found with that Student ID.';
        } elseif ($found['password'] === 'PLACEHOLDER_RUN_RESET_ADMIN_PHP') {
            $error = 'Admin password not set. Please run reset_admin.php first.';
        } elseif (!password_verify($password, $found['password'])) {
            $error = 'Incorrect password.';
        } elseif ($found['status'] === 'pending') {
            $error = 'Your account is pending admin approval.';
        } elseif ($found['status'] === 'rejected') {
            $error = 'Your account has been rejected. Contact the admin.';
        } else {
            $user = $found;
            $_SESSION['user'] = [
                'id'         => $user['id'],
                'student_id' => $user['student_id'],
                'first_name' => $user['first_name'],
                'last_name'  => $user['last_name'],
                'role'       => $user['role'],
            ];
            header('Location: ../' . $user['role'] . '/dashboard.php');
            exit;
        }
    } else {
        $error = 'Please fill in all fields.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
</head>
<body class="auth-page">
<div class="auth-card">
    <div class="auth-logo">
        <img src="../public/piton-logo-lg.png" alt="PITON" class="auth-logo-img">
        <h1>PITON</h1>
        <p>Attendance Monitoring System</p>
    </div>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST" class="auth-form">
        <div class="form-group">
            <label>Student ID</label>
            <input type="text" name="student_id" placeholder="e.g. 2024-00001" required>
        </div>
        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" placeholder="Enter your password" required>
        </div>
        <button type="submit" class="btn btn-primary btn-full">Sign In</button>
    </form>
    <div class="auth-links">
        <a href="../index.php">← Back to Terminal</a>
        <a href="register.php">Register</a>
    </div>
</div>
</body>
</html>
