-- ═══════════════════════════════════════════════════════════════════════════════
-- PITON Attendance Monitoring System — Complete Database Schema
-- ─────────────────────────────────────────────────────────────
-- HOW TO IMPORT (fresh install):
--   1. Open phpMyAdmin
--   2. Click the 'attendance_system' database → Operations → Drop Database → confirm
--   3. Go back to phpMyAdmin home → New → create database named: attendance_system
--   4. Select it → Import tab → choose this file → Go
--
-- Default admin login after import:
--   Student ID : ADMIN001
--   Password   : password   (change this immediately after login)
-- ═══════════════════════════════════════════════════════════════════════════════

CREATE DATABASE IF NOT EXISTS attendance_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE attendance_system;

-- ── Users ─────────────────────────────────────────────────────────────────────
CREATE TABLE users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    student_id      VARCHAR(20) UNIQUE NOT NULL,
    first_name      VARCHAR(50) NOT NULL,
    middle_name     VARCHAR(50) NULL,
    last_name       VARCHAR(50) NOT NULL,
    email           VARCHAR(100) UNIQUE NOT NULL,
    year_level      VARCHAR(20) NOT NULL,
    section         VARCHAR(50) NOT NULL,
    birthday        DATE NULL,
    age             TINYINT UNSIGNED NULL,
    gender          VARCHAR(20) NULL,
    sex             ENUM('Male','Female','Other') NULL,
    address         TEXT NULL,
    profile_picture VARCHAR(255) NULL,
    password        VARCHAR(255) NOT NULL,
    role            ENUM('admin','officer','member') DEFAULT 'member',
    member_status   ENUM('active','kickout') DEFAULT 'active' COMMENT 'active=normal, kickout=soft-removed',
    status          ENUM('pending','approved','rejected') DEFAULT 'pending',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ── System settings ───────────────────────────────────────────────────────────
CREATE TABLE system_settings (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    value       VARCHAR(255) NOT NULL,
    description VARCHAR(255) NULL,
    updated_by  INT NULL,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO system_settings (setting_key, value, description) VALUES
('oic_max_per_week',  '2',  'Maximum OIC duty assignments per student per week'),
('oic_grace_minutes', '10', 'Grace period in minutes before marking OIC as late'),
('oic_absent_window', '30', 'Minutes after duty start before auto-marking absent');

-- ── Profile update requests ───────────────────────────────────────────────────
CREATE TABLE profile_update_requests (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    new_email       VARCHAR(100) NULL,
    new_year_level  VARCHAR(20) NULL,
    new_first_name  VARCHAR(50) NULL,
    new_middle_name VARCHAR(50) NULL,
    new_last_name   VARCHAR(50) NULL,
    new_section     VARCHAR(50) NULL,
    new_birthday    DATE NULL,
    new_age         TINYINT UNSIGNED NULL,
    new_gender      VARCHAR(20) NULL,
    new_sex         ENUM('Male','Female','Other') NULL,
    new_address     TEXT NULL,
    status          ENUM('pending','approved','rejected') DEFAULT 'pending',
    requested_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at     TIMESTAMP NULL,
    reviewed_by     INT NULL,
    FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ── Events ────────────────────────────────────────────────────────────────────
CREATE TABLE events (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    title               VARCHAR(150) NOT NULL,
    description         TEXT NULL,
    event_date          DATE NOT NULL,
    start_time          TIME NOT NULL,
    late_threshold_time TIME NOT NULL,
    end_time            TIME NULL     COMMENT 'When the event finishes',
    timeout_deadline    TIME NULL     COMMENT 'Time-out allowed until this time (same day)',
    is_mandatory        TINYINT(1) DEFAULT 1,
    created_by          INT NOT NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- ── Event attendance ──────────────────────────────────────────────────────────
CREATE TABLE event_attendance (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    event_id       INT NOT NULL,
    user_id        INT NOT NULL,
    check_in_time  TIMESTAMP NULL,
    check_out_time TIMESTAMP NULL,
    status         ENUM('present','late','absent','excused','no_timeout') DEFAULT 'absent',
    marked_by      INT NULL,
    fine_generated TINYINT(1) DEFAULT 0,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id)  REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)   REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_event_user (event_id, user_id)
);

-- ── OIC Duty schedule ─────────────────────────────────────────────────────────
CREATE TABLE duty_schedule (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    day_of_week ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
    week_start  DATE NOT NULL COMMENT 'Monday of the assigned week',
    start_time  TIME NOT NULL,
    end_time    TIME NOT NULL,
    notes       VARCHAR(255) NULL,
    created_by  INT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_day_week (user_id, day_of_week, week_start)
);

-- ── OIC Duty attendance ───────────────────────────────────────────────────────
CREATE TABLE duty_attendance (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id    INT NOT NULL,
    user_id        INT NOT NULL,
    duty_date      DATE NOT NULL,
    time_in        TIMESTAMP NULL,
    time_out       TIMESTAMP NULL,
    status         ENUM('present','late','absent','no_timeout') DEFAULT 'absent',
    fine_generated TINYINT(1) DEFAULT 0,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (schedule_id) REFERENCES duty_schedule(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_duty_date (schedule_id, duty_date)
);

-- ── Fines ─────────────────────────────────────────────────────────────────────
CREATE TABLE fines (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    user_id             INT NOT NULL,
    event_attendance_id INT NULL,
    duty_attendance_id  INT NULL,
    reason              VARCHAR(200) NOT NULL,
    fine_type           ENUM('event','oic') DEFAULT 'event',
    amount              DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status              ENUM('unpaid','paid') DEFAULT 'unpaid',
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    paid_at             TIMESTAMP NULL,
    FOREIGN KEY (user_id)             REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (event_attendance_id) REFERENCES event_attendance(id) ON DELETE SET NULL,
    FOREIGN KEY (duty_attendance_id)  REFERENCES duty_attendance(id) ON DELETE SET NULL
);

-- ── Fine settings ─────────────────────────────────────────────────────────────
CREATE TABLE fine_settings (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    reason     VARCHAR(100) NOT NULL UNIQUE,
    amount     DECIMAL(10,2) NOT NULL,
    updated_by INT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO fine_settings (reason, amount) VALUES
('event_late',      20.00),
('event_absent',    50.00),
('event_no_timeout',25.00),
('oic_late',        30.00),
('oic_absent',      75.00),
('oic_no_timeout',  35.00)
ON DUPLICATE KEY UPDATE amount = VALUES(amount);

-- ── Member availability (recurring weekly schedule) ───────────────────────────
CREATE TABLE member_availability (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    day_of_week ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
    slot_number TINYINT NOT NULL DEFAULT 1 COMMENT '1=first free slot, 2=second free slot',
    start_time  TIME NOT NULL,
    end_time    TIME NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_availability (user_id, day_of_week, slot_number),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ── Schedule upload requests (OCR feature) ────────────────────────────────────
CREATE TABLE schedule_uploads (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    user_id        INT NOT NULL,
    image_path     VARCHAR(255) NOT NULL,
    extracted_data JSON NULL COMMENT 'OCR-extracted slots as JSON',
    status         ENUM('pending','approved','rejected') DEFAULT 'pending',
    reviewed_by    INT NULL,
    reviewed_at    TIMESTAMP NULL,
    notes          VARCHAR(255) NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);

-- ── Default admin account ─────────────────────────────────────────────────────
-- After importing, run reset_admin.php once to set the password.
-- Then delete reset_admin.php immediately.
-- Student ID: ADMIN001
-- Password will be set to: Admin@1234  (via reset_admin.php)
INSERT INTO users (student_id, first_name, middle_name, last_name, email, year_level, section, password, role, status)
VALUES (
    'ADMIN001', 'System', '', 'Administrator',
    'admin@organization.edu', '4th Year', 'N/A',
    'PLACEHOLDER_RUN_RESET_ADMIN_PHP',
    'admin', 'approved'
);

-- ── Migration: add member_status for kickout feature ─────────────────────────
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS member_status ENUM('active','kickout') DEFAULT 'active'
    COMMENT 'active=normal user, kickout=soft-removed, history preserved'
    AFTER role;

-- ── Migration: Time-In/Time-Out system ───────────────────────────────────────
ALTER TABLE events
    ADD COLUMN IF NOT EXISTS end_time         TIME NULL AFTER late_threshold_time,
    ADD COLUMN IF NOT EXISTS timeout_deadline TIME NULL AFTER end_time;

ALTER TABLE event_attendance
    ADD COLUMN IF NOT EXISTS check_out_time TIMESTAMP NULL AFTER check_in_time;

-- Extend status enums
ALTER TABLE event_attendance
    MODIFY COLUMN status ENUM('present','late','absent','excused','no_timeout') DEFAULT 'absent';

ALTER TABLE duty_attendance
    MODIFY COLUMN status ENUM('present','late','absent','no_timeout') DEFAULT 'absent';

-- Add no_timeout fine settings
INSERT INTO fine_settings (reason, amount) VALUES
('event_no_timeout', 25.00),
('oic_no_timeout',   35.00)
ON DUPLICATE KEY UPDATE amount = VALUES(amount);
