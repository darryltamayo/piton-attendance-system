<?php
// controllers/user_controller.php

// Prevent ANY output before JSON response
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

// Global last-resort handler — if anything throws uncaught, return valid JSON
set_exception_handler(function(Throwable $e) {
    ob_end_clean();
    header('Content-Type: application/json');
    error_log('user_controller uncaught: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    echo json_encode(['success' => false, 'message' => 'A server error occurred. Please try again.']);
    exit;
});

// Catch fatal errors too
register_shutdown_function(function() {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'A server error occurred. Please try again.']);
    }
});

require_once __DIR__ . '/../models/User.php';

// No-cache headers — prevent browser from serving stale responses
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');

$action = $_POST['action'] ?? '';

// ── Registration ─────────────────────────────────────────────────────────────
if ($action === 'register') {
    try {
        $required = ['student_id','first_name','last_name','email','birthday','sex','address','year_level','section','password','confirm_password'];
        foreach ($required as $field) {
            if (empty(trim($_POST[$field] ?? ''))) {
                ob_end_clean();
                echo json_encode(['success' => false, 'message' => 'All required fields must be filled.']);
                exit;
            }
        }

        if ($_POST['password'] !== $_POST['confirm_password']) {
            ob_end_clean();
            echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
            exit;
        }

        if (!filter_var(trim($_POST['email']), FILTER_VALIDATE_EMAIL)) {
            ob_end_clean();
            echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
            exit;
        }

        $studentId = trim($_POST['student_id']);
        $email     = trim($_POST['email']);
        $userModel = new User();

        // ── Duplicate Student ID check ────────────────────────────────────
        $existing = $userModel->findByStudentId($studentId);
        if ($existing) {
            if ($existing['status'] === 'pending') {
                ob_end_clean();
                echo json_encode(['success' => false, 'message' => 'This Student ID already has a pending registration awaiting admin approval.']);
                exit;
            }
            if ($existing['status'] === 'approved') {
                ob_end_clean();
                echo json_encode(['success' => false, 'message' => 'This Student ID is already registered and active.']);
                exit;
            }
            // Status is 'rejected' — remove old record so the student can re-register
            $deleted = $userModel->deleteById($existing['id']);
            if (!$deleted) {
                ob_end_clean();
                echo json_encode(['success' => false, 'message' => 'Could not remove rejected record. Please contact the admin.']);
                exit;
            }
        }

        // ── Duplicate email check ─────────────────────────────────────────
        $existingEmail = $userModel->findByEmail($email);
        if ($existingEmail) {
            ob_end_clean();
            echo json_encode(['success' => false, 'message' => 'This email address is already registered.']);
            exit;
        }

        $birthday = trim($_POST['birthday'] ?? '');
        $age      = $birthday ? (int)date_diff(date_create($birthday), date_create('today'))->y : null;

        $result = $userModel->create([
            'student_id'  => $studentId,
            'first_name'  => trim($_POST['first_name']),
            'middle_name' => trim($_POST['middle_name'] ?? ''),
            'last_name'   => trim($_POST['last_name']),
            'email'       => $email,
            'birthday'    => $birthday ?: null,
            'age'         => $age,
            'gender'      => trim($_POST['gender'] ?? '') ?: null,
            'sex'         => trim($_POST['sex']    ?? '') ?: null,
            'address'     => trim($_POST['address'] ?? '') ?: null,
            'year_level'  => trim($_POST['year_level']),
            'section'     => trim($_POST['section']),
            'password'    => $_POST['password'],
        ]);

        ob_end_clean();
        echo json_encode([
            'success' => $result,
            'message' => $result
                ? 'Registration submitted successfully. Please wait for admin approval.'
                : 'Registration failed. The Student ID or email may already be taken.',
        ]);
        exit;

    } catch (Throwable $e) {
        // Catch ANY uncaught exception — always return valid JSON
        error_log('Registration error: ' . $e->getMessage());
        ob_end_clean();
        echo json_encode([
            'success' => false,
            'message' => 'A server error occurred. Please try again.',
        ]);
        exit;
    }
}

// ── Profile Update Request ────────────────────────────────────────────────────
if ($action === 'update_profile') {
    session_start();
    if (!isset($_SESSION['user'])) {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
        exit;
    }

    $userModel = new User();
    $userId    = $_SESSION['user']['id'];

    // Block duplicate pending requests
    if ($userModel->hasPendingRequest($userId)) {
        ob_end_clean(); echo json_encode([
            'success' => false,
            'pending' => true,
            'message' => 'You already have a pending update request. Please wait for admin review.',
        ]);
        exit;
    }

    // Validate submitted values
    $firstName  = trim($_POST['first_name']  ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $lastName   = trim($_POST['last_name']   ?? '');
    $email      = trim($_POST['email']       ?? '');
    $yearLevel  = trim($_POST['year_level']  ?? '');
    $section    = trim($_POST['section']     ?? '');
    $birthday   = trim($_POST['birthday']    ?? '');
    $gender     = trim($_POST['gender']      ?? '');
    $sex        = trim($_POST['sex']         ?? '');
    $address    = trim($_POST['address']     ?? '');
    $age        = $birthday ? (int)date_diff(date_create($birthday), date_create('today'))->y : null;

    if ($firstName === '' || $lastName === '') {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'First name and last name are required.']);
        exit;
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
        exit;
    }

    $result = $userModel->submitUpdateRequest($userId, [
        'first_name'  => $firstName  ?: null,
        'middle_name' => $middleName !== '' ? $middleName : null,
        'last_name'   => $lastName   ?: null,
        'email'       => $email      ?: null,
        'year_level'  => $yearLevel  ?: null,
        'section'     => $section    ?: null,
        'birthday'    => $birthday   ?: null,
        'age'         => $age,
        'gender'      => $gender     ?: null,
        'sex'         => $sex        ?: null,
        'address'     => $address    ?: null,
    ]);

    echo json_encode([
        'success' => $result,
        'message' => $result
            ? 'Profile update request submitted. You will be notified once approved.'
            : 'Failed to submit request. You may already have a pending request.',
    ]);
    exit;
}


// ── Profile Picture Upload ────────────────────────────────────────────────────
if ($action === 'upload_avatar') {
    session_start();
    if (!isset($_SESSION['user'])) {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
        exit;
    }

    if (empty($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'No file uploaded or upload error.']);
        exit;
    }

    $file     = $_FILES['avatar'];
    $maxSize  = 2 * 1024 * 1024; // 2MB
    $allowed  = ['image/jpeg','image/png','image/gif','image/webp'];
    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $extMap   = ['jpg'=>'jpg','jpeg'=>'jpg','png'=>'png','gif'=>'gif','webp'=>'webp'];

    if ($file['size'] > $maxSize) {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Image must be under 2MB.']);
        exit;
    }
    if (!in_array($file['type'], $allowed) || !isset($extMap[$ext])) {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Only JPG, PNG, GIF, WEBP allowed.']);
        exit;
    }

    $userId   = $_SESSION['user']['id'];
    $filename = 'avatar_' . $userId . '_' . time() . '.' . $extMap[$ext];
    $uploadDir = __DIR__ . '/../public/uploads/avatars/';
    $destPath  = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Failed to save file.']);
        exit;
    }

    // Delete old avatar
    $userModel = new User();
    $existing  = $userModel->findById($userId);
    if (!empty($existing['profile_picture'])) {
        $oldPath = $uploadDir . basename($existing['profile_picture']);
        if (file_exists($oldPath)) @unlink($oldPath);
    }

    // Save to DB
    $stmt = getDB()->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
    $stmt->execute([$filename, $userId]);

    echo json_encode(['success' => true, 'message' => 'Profile picture updated.', 'filename' => $filename]);
    exit;
}

ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Invalid action.']);
