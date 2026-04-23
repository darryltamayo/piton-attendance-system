<?php
// config/auth_guard.php
// Include this at the top of every protected page AFTER session_start().
// Usage: require_once __DIR__ . '/../config/auth_guard.php';
//        auth_require('admin');           — admin only
//        auth_require('officer');         — officer only (admin also allowed)
//        auth_require('member');          — any logged-in user
//
// The function resolves the correct dashboard for the user's actual role
// and redirects there (instead of login) when they try to access a page
// above their permission level.

function auth_require(string $minRole): void {
    // Not logged in at all → send to login
    if (!isset($_SESSION['user'])) {
        $root = _auth_root();
        header('Location: ' . $root . 'auth/login.php');
        exit;
    }

    $role = $_SESSION['user']['role'];

    // Role hierarchy: admin > officer > member
    $hierarchy = ['member' => 1, 'officer' => 2, 'admin' => 3];

    $userLevel = $hierarchy[$role]        ?? 0;
    $needLevel = $hierarchy[$minRole]     ?? 99;

    // User has sufficient privileges — allow through
    if ($userLevel >= $needLevel) {
        return;
    }

    // Insufficient role → redirect to THEIR own dashboard, not login
    $root = _auth_root();
    $dashboard = match($role) {
        'admin'   => $root . 'admin/dashboard.php',
        'officer' => $root . 'officer/dashboard.php',
        default   => $root . 'member/dashboard.php',
    };

    header('Location: ' . $dashboard);
    exit;
}

// Work out the path back to the project root from the current file's directory.
// Handles pages sitting 1 level deep (admin/, officer/, member/, auth/).
function _auth_root(): string {
    $dir = dirname($_SERVER['SCRIPT_FILENAME']);
    // If we're inside a sub-folder the root is one level up
    $sub = basename($dir);
    if (in_array($sub, ['admin', 'officer', 'member', 'auth', 'controllers'])) {
        return '../';
    }
    return '';
}
