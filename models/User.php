<?php
// models/User.php

require_once __DIR__ . '/../config/database.php';

class User {
    private PDO $db;

    public function __construct() {
        $this->db = getDB();
    }

    public function findByStudentId(string $studentId): ?array {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE student_id = ?");
        $stmt->execute([$studentId]);
        return $stmt->fetch() ?: null;
    }

    public function findByEmail(string $email): ?array {
        try {
            $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([trim($email)]);
            return $stmt->fetch() ?: null;
        } catch (PDOException $e) {
            return null;
        }
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function create(array $data): bool {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO users (student_id, first_name, middle_name, last_name, email, year_level, section, birthday, age, gender, sex, address, password, role, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'member', 'pending')"
            );
            return $stmt->execute([
                $data['student_id'],
                $data['first_name'],
                $data['middle_name'] ?? null,
                $data['last_name'],
                $data['email'],
                $data['year_level'],
                $data['section'],
                $data['birthday']   ?? null,
                $data['age']        ?? null,
                $data['gender']     ?? null,
                $data['sex']        ?? null,
                $data['address']    ?? null,
                password_hash($data['password'], PASSWORD_DEFAULT)
            ]);
        } catch (PDOException $e) {
            error_log('User::create PDOException: ' . $e->getMessage());
            return false;
        }
    }

    public function getPendingUsers(): array {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE status = 'pending' ORDER BY created_at DESC");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function approve(int $id): bool {
        $stmt = $this->db->prepare("UPDATE users SET status = 'approved' WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function reject(int $id): bool {
        $stmt = $this->db->prepare("UPDATE users SET status = 'rejected' WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function deleteById(int $id): bool {
        try {
            // Nullify foreign key references first so the delete doesn't fail
            $db = $this->db;
            $db->prepare("UPDATE event_attendance   SET user_id=NULL WHERE user_id=?")->execute([$id]);
            $db->prepare("UPDATE duty_attendance     SET user_id=NULL WHERE user_id=?")->execute([$id]);
            $db->prepare("UPDATE fines               SET user_id=NULL WHERE user_id=?")->execute([$id]);
            $db->prepare("UPDATE duty_schedule       SET user_id=NULL WHERE user_id=?")->execute([$id]);
            $db->prepare("UPDATE profile_update_requests SET user_id=NULL WHERE user_id=?")->execute([$id]);

            $stmt = $db->prepare("DELETE FROM users WHERE id=?");
            return $stmt->execute([$id]);
        } catch (PDOException $e) {
            error_log('User::deleteById PDOException: ' . $e->getMessage());
            return false;
        }
    }

    public function getAllApproved(): array {
        try {
            $stmt = $this->db->prepare("SELECT * FROM users WHERE status = 'approved' AND (member_status IS NULL OR member_status = 'active') ORDER BY last_name, first_name");
            $stmt->execute();
        } catch (PDOException $e) {
            // member_status column doesn't exist yet — fall back to query without it
            if (strpos($e->getMessage(), 'member_status') !== false) {
                $stmt = $this->db->prepare("SELECT * FROM users WHERE status = 'approved' ORDER BY last_name, first_name");
                $stmt->execute();
            } else {
                throw $e; // re-throw unrelated errors
            }
        }
        return $stmt->fetchAll();
    }

    public function searchPaginated(string $search, string $role, int $offset, int $limit): array {
        $search = "%$search%";
        $params = [$search, $search, $search];
        $roleClause = '';
        if ($role !== '') {
            $roleClause = "AND role = ?";
            $params[] = $role;
        }
        $params[] = $limit;
        $params[] = $offset;
        $stmt = $this->db->prepare(
            "SELECT * FROM users WHERE (student_id LIKE ? OR first_name LIKE ? OR last_name LIKE ?) $roleClause
             AND status = 'approved' AND (member_status IS NULL OR member_status = 'active') ORDER BY last_name, first_name LIMIT ? OFFSET ?"
        );
        try {
            $stmt->execute($params);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'member_status') !== false) {
                $stmt = $this->db->prepare(
                    "SELECT * FROM users WHERE (student_id LIKE ? OR first_name LIKE ? OR last_name LIKE ?) $roleClause
                     AND status = 'approved' ORDER BY last_name, first_name LIMIT ? OFFSET ?"
                );
                $stmt->execute($params);
            } else { throw $e; }
        }
        return $stmt->fetchAll();
    }

    public function countSearch(string $search, string $role): int {
        $search = "%$search%";
        $params = [$search, $search, $search];
        $roleClause = '';
        if ($role !== '') {
            $roleClause = "AND role = ?";
            $params[] = $role;
        }
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM users WHERE (student_id LIKE ? OR first_name LIKE ? OR last_name LIKE ?) $roleClause
             AND status = 'approved' AND (member_status IS NULL OR member_status = 'active')"
        );
        try {
            $stmt->execute($params);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'member_status') !== false) {
                $stmt = $this->db->prepare(
                    "SELECT COUNT(*) FROM users WHERE (student_id LIKE ? OR first_name LIKE ? OR last_name LIKE ?) $roleClause
                     AND status = 'approved'"
                );
                $stmt->execute($params);
            } else { throw $e; }
        }
        return (int)$stmt->fetchColumn();
    }

    public function updateRole(int $id, string $role): bool {
        $stmt = $this->db->prepare("UPDATE users SET role = ? WHERE id = ?");
        return $stmt->execute([$role, $id]);
    }

    public function verifyLogin(string $studentId, string $password): ?array {
        $user = $this->findByStudentId($studentId);
        if ($user && password_verify($password, $user['password']) && $user['status'] === 'approved') {
            return $user;
        }
        return null;
    }

    public function submitUpdateRequest(int $userId, array $data): bool {
        // Block if there is already a pending request from this user
        $check = $this->db->prepare(
            "SELECT COUNT(*) FROM profile_update_requests WHERE user_id = ? AND status = 'pending'"
        );
        $check->execute([$userId]);
        if ((int)$check->fetchColumn() > 0) {
            return false; // Signal "already pending"
        }

        $stmt = $this->db->prepare(
            "INSERT INTO profile_update_requests
             (user_id, new_first_name, new_middle_name, new_last_name, new_email, new_year_level, new_section,
              new_birthday, new_age, new_gender, new_sex, new_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        return $stmt->execute([
            $userId,
            $data['first_name']  ?: null,
            $data['middle_name'] ?? null,
            $data['last_name']   ?: null,
            $data['email']       ?: null,
            $data['year_level']  ?: null,
            $data['section']     ?: null,
            $data['birthday']    ?? null,
            $data['age']         ?? null,
            $data['gender']      ?? null,
            $data['sex']         ?? null,
            $data['address']     ?? null,
        ]);
    }

    public function hasPendingRequest(int $userId): bool {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM profile_update_requests WHERE user_id = ? AND status = 'pending'"
        );
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function getLatestRequest(int $userId): ?array {
        $stmt = $this->db->prepare(
            "SELECT * FROM profile_update_requests WHERE user_id = ? ORDER BY requested_at DESC LIMIT 1"
        );
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public function getPendingUpdateRequests(): array {
        $stmt = $this->db->prepare(
            "SELECT pur.*,
                    u.student_id,
                    u.first_name   AS current_first_name,
                    u.middle_name  AS current_middle_name,
                    u.last_name    AS current_last_name,
                    u.email        AS current_email,
                    u.year_level   AS current_year_level,
                    u.section      AS current_section,
                    u.birthday     AS current_birthday,
                    u.age          AS current_age,
                    u.gender       AS current_gender,
                    u.sex          AS current_sex,
                    u.address      AS current_address
             FROM profile_update_requests pur
             JOIN users u ON pur.user_id = u.id
             WHERE pur.status = 'pending'
             ORDER BY pur.requested_at DESC"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getAllUpdateRequests(int $offset, int $limit): array {
        $stmt = $this->db->prepare(
            "SELECT pur.*,
                    u.student_id,
                    u.first_name   AS current_first_name,
                    u.middle_name  AS current_middle_name,
                    u.last_name    AS current_last_name,
                    u.email        AS current_email,
                    u.year_level   AS current_year_level,
                    u.section      AS current_section,
                    u.birthday     AS current_birthday,
                    u.age          AS current_age,
                    u.gender       AS current_gender,
                    u.sex          AS current_sex,
                    u.address      AS current_address
             FROM profile_update_requests pur
             JOIN users u ON pur.user_id = u.id
             ORDER BY pur.requested_at DESC
             LIMIT ? OFFSET ?"
        );
        $stmt->execute([$limit, $offset]);
        return $stmt->fetchAll();
    }

    public function countAllUpdateRequests(): int {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM profile_update_requests");
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    public function approveUpdateRequest(int $requestId, int $reviewerId): bool {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT * FROM profile_update_requests WHERE id = ?");
            $stmt->execute([$requestId]);
            $req = $stmt->fetch();
            if (!$req) { $this->db->rollBack(); return false; }

            // Only overwrite fields that were actually submitted (not null)
            $stmt2 = $this->db->prepare(
                "UPDATE users SET
                    first_name  = COALESCE(?, first_name),
                    middle_name = COALESCE(?, middle_name),
                    last_name   = COALESCE(?, last_name),
                    email       = COALESCE(?, email),
                    year_level  = COALESCE(?, year_level),
                    section     = COALESCE(?, section),
                    birthday    = COALESCE(?, birthday),
                    age         = COALESCE(?, age),
                    gender      = COALESCE(?, gender),
                    sex         = COALESCE(?, sex),
                    address     = COALESCE(?, address)
                 WHERE id = ?"
            );
            $stmt2->execute([
                $req['new_first_name'],
                $req['new_middle_name'],
                $req['new_last_name'],
                $req['new_email'],
                $req['new_year_level'],
                $req['new_section'],
                $req['new_birthday'] ?? null,
                $req['new_age']      ?? null,
                $req['new_gender']   ?? null,
                $req['new_sex']      ?? null,
                $req['new_address']  ?? null,
                $req['user_id'],
            ]);

            $stmt3 = $this->db->prepare(
                "UPDATE profile_update_requests SET status = 'approved', reviewed_at = NOW(), reviewed_by = ? WHERE id = ?"
            );
            $stmt3->execute([$reviewerId, $requestId]);
            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            return false;
        }
    }

    public function rejectUpdateRequest(int $requestId, int $reviewerId): bool {
        $stmt = $this->db->prepare(
            "UPDATE profile_update_requests SET status = 'rejected', reviewed_at = NOW(), reviewed_by = ? WHERE id = ?"
        );
        return $stmt->execute([$reviewerId, $requestId]);
    }
    // ── Password management ─────────────────────────────────────────────────

    /**
     * Member/officer changes their own password — requires current password verification.
     */
    public function changeOwnPassword(int $userId, string $currentPassword, string $newPassword): array {
        $user = $this->findById($userId);
        if (!$user) {
            return ['success' => false, 'message' => 'User not found.'];
        }
        if (!password_verify($currentPassword, $user['password'])) {
            return ['success' => false, 'message' => 'Current password is incorrect.'];
        }
        if (strlen($newPassword) < 8) {
            return ['success' => false, 'message' => 'New password must be at least 8 characters.'];
        }
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare("UPDATE users SET password = ? WHERE id = ?");
        $ok   = $stmt->execute([$hash, $userId]);
        return ['success' => $ok, 'message' => $ok ? 'Password changed successfully.' : 'Failed to update password.'];
    }

    /**
     * Admin resets any user's password without needing the current password.
     */
    public function adminResetPassword(int $targetUserId, string $newPassword): array {
        if (strlen($newPassword) < 8) {
            return ['success' => false, 'message' => 'New password must be at least 8 characters.'];
        }
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare("UPDATE users SET password = ? WHERE id = ?");
        $ok   = $stmt->execute([$hash, $targetUserId]);
        return ['success' => $ok, 'message' => $ok ? 'Password reset successfully.' : 'Failed to reset password.'];
    }

    // ── User Status Management (Kickout / Restore) ───────────────────────────

    public function kickout(int $id): bool {
        $stmt = $this->db->prepare("UPDATE users SET member_status='kickout' WHERE id=? AND role != 'admin'");
        return $stmt->execute([$id]);
    }

    public function restore(int $id): bool {
        $stmt = $this->db->prepare("UPDATE users SET member_status='active' WHERE id=?");
        return $stmt->execute([$id]);
    }

    /**
     * Get kickout list — users who have been soft-removed.
     */
    public function getKickoutList(string $search, int $offset, int $limit): array {
        $like = "%$search%";
        $stmt = $this->db->prepare(
            "SELECT * FROM users
             WHERE member_status = 'kickout'
               AND (student_id LIKE ? OR first_name LIKE ? OR last_name LIKE ?)
             ORDER BY last_name, first_name LIMIT ? OFFSET ?"
        );
        $stmt->execute([$like, $like, $like, $limit, $offset]);
        return $stmt->fetchAll();
    }

    public function countKickout(string $search = ''): int {
        $like = "%$search%";
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM users
             WHERE member_status = 'kickout'
               AND (student_id LIKE ? OR first_name LIKE ? OR last_name LIKE ?)"
        );
        $stmt->execute([$like, $like, $like]);
        return (int)$stmt->fetchColumn();
    }

}
