<?php
// auth/register.php
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register — PITON Attendance System</title>
<link rel="stylesheet" href="../public/css/style.css">
<style>
.form-section-label {
    font-size: 11px; font-weight: 700; text-transform: uppercase;
    letter-spacing: .6px; color: var(--text-muted);
    margin: 18px 0 8px; padding-bottom: 6px;
    border-bottom: 1px solid var(--border);
}
</style>
</head>
<body class="auth-page">
<div class="auth-card auth-card-wide">
    <div class="auth-logo">
        <img src="../public/piton-logo-lg.png" alt="PITON" class="auth-logo-img">
        <h1>PITON</h1>
        <p>Create your account</p>
    </div>
    <div id="reg-alert" class="alert" style="display:none;"></div>
    <form id="reg-form" class="auth-form">

        <div class="form-section-label">Account Info</div>
        <div class="form-row">
            <div class="form-group">
                <label>Student ID <span class="req">*</span></label>
                <input type="text" name="student_id" placeholder="e.g. 2024-00001" required>
            </div>
            <div class="form-group">
                <label>Email <span class="req">*</span></label>
                <input type="email" name="email" placeholder="your@email.com" required>
            </div>
        </div>

        <div class="form-section-label">Personal Information</div>
        <div class="form-row">
            <div class="form-group">
                <label>First Name <span class="req">*</span></label>
                <input type="text" name="first_name" required>
            </div>
            <div class="form-group">
                <label>Middle Name</label>
                <input type="text" name="middle_name">
            </div>
            <div class="form-group">
                <label>Last Name <span class="req">*</span></label>
                <input type="text" name="last_name" required>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Birthday <span class="req">*</span></label>
                <input type="date" name="birthday" id="birthday" required onchange="calcAge(this.value)">
            </div>
            <div class="form-group">
                <label>Age</label>
                <input type="number" name="age" id="age" min="1" max="120" placeholder="Auto-calculated" readonly
                       style="background:var(--input-bg,#f8f9fa);color:var(--text-muted);">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label>Sex <span class="req">*</span></label>
                <select name="sex" required>
                    <option value="">Select...</option>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                </select>
            </div>
            <div class="form-group">
                <label>Gender Identity</label>
                <input type="text" name="gender" placeholder="e.g. Man, Woman, Non-binary…">
            </div>
        </div>
        <div class="form-group">
            <label>Home Address <span class="req">*</span></label>
            <input type="text" name="address" placeholder="Street, Barangay, City, Province" required>
        </div>

        <div class="form-section-label">Academic Info</div>
        <div class="form-row">
            <div class="form-group">
                <label>Year Level <span class="req">*</span></label>
                <select name="year_level" required>
                    <option value="">Select...</option>
                    <option>1st Year</option>
                    <option>2nd Year</option>
                    <option>3rd Year</option>
                    <option>4th Year</option>
                </select>
            </div>
            <div class="form-group">
                <label>Section <span class="req">*</span></label>
                <input type="text" name="section" placeholder="e.g. BSIT 1A" required>
            </div>
        </div>

        <div class="form-section-label">Password</div>
        <div class="form-row">
            <div class="form-group">
                <label>Password <span class="req">*</span></label>
                <input type="password" name="password" required minlength="8">
            </div>
            <div class="form-group">
                <label>Confirm Password <span class="req">*</span></label>
                <input type="password" name="confirm_password" required>
            </div>
        </div>

        <button type="submit" class="btn btn-primary btn-full" id="reg-btn">Submit Registration</button>
    </form>
    <div class="auth-links">
        <a href="../index.php">← Back to Terminal</a>
        <a href="login.php">Sign In</a>
    </div>
</div>
<script>
function calcAge(dob) {
    if (!dob) return;
    const today = new Date();
    const birth = new Date(dob);
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age--;
    document.getElementById('age').value = age >= 0 ? age : '';
}

document.getElementById('reg-form').addEventListener('submit', async e => {
    e.preventDefault();
    const btn     = document.getElementById('reg-btn');
    const alertEl = document.getElementById('reg-alert');

    // Reset state before every submission
    alertEl.style.display = 'none';
    alertEl.textContent   = '';
    btn.disabled          = true;
    btn.textContent       = 'Submitting...';

    try {
        const formData = new FormData(e.target);
        formData.append('action', 'register');

        // Cache-busting prevents stale responses
        const url = '../controllers/user_controller.php?_=' + Date.now();

        const res = await fetch(url, {
            method:  'POST',
            body:    formData,
            cache:   'no-store',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        // Read raw text first — never assume the response is valid JSON
        const raw = await res.text();

        // Strip any leading/trailing whitespace or BOM characters
        const cleaned = raw.trim().replace(/^\uFEFF/, '');

        let data;
        try {
            data = JSON.parse(cleaned);
        } catch (_parseErr) {
            // Server returned something that is not JSON (PHP error, blank page, etc.)
            // Log it for debugging but show a clean message to the user
            console.error('Non-JSON response from server:', cleaned.substring(0, 300));
            data = {
                success: false,
                message: 'The server returned an unexpected response. Please try again.'
            };
        }

        // Guard: ensure data has the expected shape
        if (typeof data !== 'object' || data === null) {
            data = { success: false, message: 'Unexpected server response format.' };
        }

        alertEl.style.display = 'block';
        alertEl.className     = 'alert ' + (data.success ? 'alert-success' : 'alert-error');
        alertEl.textContent   = data.message || (data.success ? 'Success.' : 'An error occurred.');

        if (data.success) {
            e.target.reset();
            const ageEl = document.getElementById('age');
            if (ageEl) ageEl.value = '';
        }
    } catch (networkErr) {
        // Only reaches here for actual network failures (offline, DNS, etc.)
        alertEl.style.display = 'block';
        alertEl.className     = 'alert alert-error';
        alertEl.textContent   = 'Network error — please check your connection and try again.';
        console.error('Fetch error:', networkErr);
    } finally {
        btn.disabled    = false;
        btn.textContent = 'Submit Registration';
    }
});
</script>
</body>
</html>
