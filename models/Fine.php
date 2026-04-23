<?php
// models/Fine.php
require_once __DIR__ . '/../config/database.php';

class Fine {
    private PDO $db;
    public function __construct() { $this->db = getDB(); }

    /**
     * Generate a fine for an event attendance record.
     * Deduplicates by (event_attendance_id, reason).
     */
    public function generate(int $userId, ?int $eventAttendanceId, string $reason): bool {
        // Deduplicate — never create the same fine twice for the same record
        if ($eventAttendanceId) {
            $chk = $this->db->prepare(
                "SELECT id FROM fines WHERE event_attendance_id=? AND reason=?"
            );
            $chk->execute([$eventAttendanceId, $reason]);
            if ($chk->fetch()) return false; // already exists
        }

        $amount = $this->getAmount($reason);
        if ($amount <= 0) return false;

        try {
            $s = $this->db->prepare(
                "INSERT INTO fines (user_id, event_attendance_id, reason, fine_type, amount, status)
                 VALUES (?, ?, ?, 'event', ?, 'unpaid')"
            );
            $ok = $s->execute([$userId, $eventAttendanceId, $reason, $amount]);

            if ($ok && $eventAttendanceId) {
                $this->db->prepare(
                    "UPDATE event_attendance SET fine_generated=1 WHERE id=?"
                )->execute([$eventAttendanceId]);
            }
            return $ok;
        } catch (PDOException $e) {
            error_log("Fine::generate failed reason=$reason userId=$userId: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Generate a fine for an OIC duty attendance record.
     * Deduplicates by (duty_attendance_id, reason) OR (user_id + reason + duty_date) as fallback.
     */
    public function generateOicFine(int $userId, ?int $dutyAttendanceId, string $reason): bool {
        if ($dutyAttendanceId) {
            $chk = $this->db->prepare(
                "SELECT id FROM fines WHERE duty_attendance_id=? AND reason=?"
            );
            $chk->execute([$dutyAttendanceId, $reason]);
            if ($chk->fetch()) return false;
        } else {
            // Fallback dedup — same user, same reason, same day
            $chk = $this->db->prepare(
                "SELECT id FROM fines
                 WHERE user_id=? AND reason=? AND fine_type='oic'
                   AND DATE(created_at)=CURDATE()"
            );
            $chk->execute([$userId, $reason]);
            if ($chk->fetch()) return false;
        }

        $amount = $this->getAmount($reason);
        if ($amount <= 0) return false;

        $s = $this->db->prepare(
            "INSERT INTO fines (user_id, duty_attendance_id, reason, fine_type, amount, status)
             VALUES (?, ?, ?, 'oic', ?, 'unpaid')"
        );
        $ok = $s->execute([$userId, $dutyAttendanceId, $reason, $amount]);

        if ($ok && $dutyAttendanceId) {
            $this->db->prepare(
                "UPDATE duty_attendance SET fine_generated=1 WHERE id=?"
            )->execute([$dutyAttendanceId]);
        }
        return $ok;
    }

    public function getAmount(string $reason): float {
        $s = $this->db->prepare("SELECT amount FROM fine_settings WHERE reason=?");
        $s->execute([$reason]);
        $r = $s->fetch();
        if (!$r) {
            error_log("Fine::getAmount — no fine_settings row for reason='$reason'. Check fine_settings table.");
            return 0.0;
        }
        return (float)$r['amount'];
    }

    public function getSettings(): array {
        $s = $this->db->prepare("SELECT * FROM fine_settings ORDER BY reason");
        $s->execute();
        return $s->fetchAll();
    }

    public function updateSettings(string $reason, float $amount, int $updatedBy): bool {
        $s = $this->db->prepare(
            "INSERT INTO fine_settings (reason, amount, updated_by) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE amount=?, updated_by=?"
        );
        return $s->execute([$reason, $amount, $updatedBy, $amount, $updatedBy]);
    }

    public function getUserFines(int $userId, int $offset, int $limit): array {
        $s = $this->db->prepare(
            "SELECT f.*, e.title AS event_title, e.event_date,
                    ds.day_of_week AS duty_day, ds.week_start, ds.start_time AS duty_start
             FROM fines f
             LEFT JOIN event_attendance ea ON f.event_attendance_id=ea.id
             LEFT JOIN events e  ON ea.event_id=e.id
             LEFT JOIN duty_attendance da ON f.duty_attendance_id=da.id
             LEFT JOIN duty_schedule ds   ON da.schedule_id=ds.id
             WHERE f.user_id=?
             ORDER BY f.created_at DESC LIMIT ? OFFSET ?"
        );
        $s->execute([$userId, $limit, $offset]);
        return $s->fetchAll();
    }

    public function countUserFines(int $userId): int {
        $s = $this->db->prepare("SELECT COUNT(*) FROM fines WHERE user_id=?");
        $s->execute([$userId]);
        return (int)$s->fetchColumn();
    }

    /**
     * Get member fines with optional filters.
     * Filters: reason (e.g. event_late, event_absent), date_from, date_to, fine_type
     */
    public function getUserFinesFiltered(int $userId, array $filters, int $offset, int $limit): array {
        $conditions = ["f.user_id = ?"];
        $params     = [$userId];

        if (!empty($filters['reason'])) {
            $conditions[] = "f.reason = ?";
            $params[] = $filters['reason'];
        }
        if (!empty($filters['fine_type'])) {
            $conditions[] = "f.fine_type = ?";
            $params[] = $filters['fine_type'];
        }
        if (!empty($filters['date_from'])) {
            $conditions[] = "DATE(f.created_at) >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $conditions[] = "DATE(f.created_at) <= ?";
            $params[] = $filters['date_to'];
        }

        $where = "WHERE " . implode(" AND ", $conditions);
        $params[] = $limit;
        $params[] = $offset;

        $s = $this->db->prepare(
            "SELECT f.*, e.title AS event_title, e.event_date,
                    ds.day_of_week AS duty_day, ds.week_start, ds.start_time AS duty_start
             FROM fines f
             LEFT JOIN event_attendance ea ON f.event_attendance_id = ea.id
             LEFT JOIN events e            ON ea.event_id = e.id
             LEFT JOIN duty_attendance da  ON f.duty_attendance_id = da.id
             LEFT JOIN duty_schedule ds    ON da.schedule_id = ds.id
             $where
             ORDER BY f.created_at DESC LIMIT ? OFFSET ?"
        );
        $s->execute($params);
        return $s->fetchAll();
    }

    public function countUserFinesFiltered(int $userId, array $filters): int {
        $conditions = ["f.user_id = ?"];
        $params     = [$userId];

        if (!empty($filters['reason'])) {
            $conditions[] = "f.reason = ?";
            $params[] = $filters['reason'];
        }
        if (!empty($filters['fine_type'])) {
            $conditions[] = "f.fine_type = ?";
            $params[] = $filters['fine_type'];
        }
        if (!empty($filters['date_from'])) {
            $conditions[] = "DATE(f.created_at) >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $conditions[] = "DATE(f.created_at) <= ?";
            $params[] = $filters['date_to'];
        }

        $where = "WHERE " . implode(" AND ", $conditions);

        $s = $this->db->prepare(
            "SELECT COUNT(*) FROM fines f
             LEFT JOIN event_attendance ea ON f.event_attendance_id = ea.id
             LEFT JOIN events e            ON ea.event_id = e.id
             $where"
        );
        $s->execute($params);
        return (int)$s->fetchColumn();
    }

    public function getTotalUnpaid(int $userId): float {
        $s = $this->db->prepare(
            "SELECT COALESCE(SUM(amount),0) FROM fines WHERE user_id=? AND status='unpaid'"
        );
        $s->execute([$userId]);
        return (float)$s->fetchColumn();
    }

    public function markPaid(int $id): bool {
        $s = $this->db->prepare(
            "UPDATE fines SET status='paid', paid_at=NOW() WHERE id=?"
        );
        return $s->execute([$id]);
    }

    public function getAllFines(int $offset, int $limit): array {
        $s = $this->db->prepare(
            "SELECT f.*, u.student_id, u.first_name, u.last_name,
                    e.title AS event_title, ds.day_of_week AS duty_day, ds.week_start
             FROM fines f
             JOIN users u ON f.user_id=u.id
             LEFT JOIN event_attendance ea  ON f.event_attendance_id=ea.id
             LEFT JOIN events e             ON ea.event_id=e.id
             LEFT JOIN duty_attendance da   ON f.duty_attendance_id=da.id
             LEFT JOIN duty_schedule ds     ON da.schedule_id=ds.id
             ORDER BY f.created_at DESC LIMIT ? OFFSET ?"
        );
        $s->execute([$limit, $offset]);
        return $s->fetchAll();
    }

    public function countAll(): int {
        $s = $this->db->prepare("SELECT COUNT(*) FROM fines");
        $s->execute();
        return (int)$s->fetchColumn();
    }

    /**
     * Get fines with filters: search, status, fine_type, date range, user_id.
     */
    public function getFilteredFines(array $f, int $offset, int $limit): array {
        [$where, $params] = $this->buildFineFilters($f);
        $params[] = $limit;
        $params[] = $offset;
        $stmt = $this->db->prepare(
            "SELECT f.*, u.student_id, u.first_name, u.last_name,
                    e.title AS event_title, e.event_date,
                    ds.day_of_week AS duty_day, ds.week_start
             FROM fines f
             JOIN users u ON f.user_id = u.id
             LEFT JOIN event_attendance ea ON f.event_attendance_id = ea.id
             LEFT JOIN events e            ON ea.event_id = e.id
             LEFT JOIN duty_attendance da  ON f.duty_attendance_id = da.id
             LEFT JOIN duty_schedule ds    ON da.schedule_id = ds.id
             $where
             ORDER BY f.created_at DESC LIMIT ? OFFSET ?"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countFilteredFines(array $f): int {
        [$where, $params] = $this->buildFineFilters($f);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM fines f
             JOIN users u ON f.user_id = u.id
             LEFT JOIN event_attendance ea ON f.event_attendance_id = ea.id
             LEFT JOIN events e            ON ea.event_id = e.id
             LEFT JOIN duty_attendance da  ON f.duty_attendance_id = da.id
             LEFT JOIN duty_schedule ds    ON da.schedule_id = ds.id
             $where"
        );
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Summary totals — total fines, paid, unpaid, amounts.
     */
    public function getSummary(array $f): array {
        [$where, $params] = $this->buildFineFilters($f);
        $stmt = $this->db->prepare(
            "SELECT
                COUNT(*)                                    AS total_count,
                SUM(f.amount)                               AS total_amount,
                SUM(CASE WHEN f.status='unpaid' THEN 1 ELSE 0 END) AS unpaid_count,
                SUM(CASE WHEN f.status='paid'   THEN 1 ELSE 0 END) AS paid_count,
                SUM(CASE WHEN f.status='unpaid' THEN f.amount ELSE 0 END) AS unpaid_amount,
                SUM(CASE WHEN f.status='paid'   THEN f.amount ELSE 0 END) AS paid_amount
             FROM fines f
             JOIN users u ON f.user_id = u.id
             LEFT JOIN event_attendance ea ON f.event_attendance_id = ea.id
             LEFT JOIN events e            ON ea.event_id = e.id
             LEFT JOIN duty_attendance da  ON f.duty_attendance_id = da.id
             LEFT JOIN duty_schedule ds    ON da.schedule_id = ds.id
             $where"
        );
        $stmt->execute($params);
        return $stmt->fetch() ?: [];
    }

    /**
     * Per-user summary (for the summary panel).
     */
    public function getPerUserSummary(array $f, int $limit = 50): array {
        [$where, $params] = $this->buildFineFilters($f);
        $params[] = $limit;
        $stmt = $this->db->prepare(
            "SELECT u.student_id, u.first_name, u.last_name,
                    COUNT(f.id)                                              AS total_count,
                    SUM(f.amount)                                            AS total_amount,
                    SUM(CASE WHEN f.status='unpaid' THEN f.amount ELSE 0 END) AS unpaid_amount,
                    SUM(CASE WHEN f.status='paid'   THEN f.amount ELSE 0 END) AS paid_amount
             FROM fines f
             JOIN users u ON f.user_id = u.id
             LEFT JOIN event_attendance ea ON f.event_attendance_id = ea.id
             LEFT JOIN events e            ON ea.event_id = e.id
             LEFT JOIN duty_attendance da  ON f.duty_attendance_id = da.id
             LEFT JOIN duty_schedule ds    ON da.schedule_id = ds.id
             $where
             GROUP BY f.user_id
             ORDER BY unpaid_amount DESC, total_amount DESC
             LIMIT ?"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private function buildFineFilters(array $f): array {
        $conditions = ['1=1'];
        $params     = [];

        if (!empty($f['search'])) {
            $like = '%' . $f['search'] . '%';
            $conditions[] = '(u.student_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if (!empty($f['status']) && in_array($f['status'], ['paid','unpaid'])) {
            $conditions[] = 'f.status = ?';
            $params[] = $f['status'];
        }
        if (!empty($f['fine_type']) && in_array($f['fine_type'], ['event','oic'])) {
            $conditions[] = 'f.fine_type = ?';
            $params[] = $f['fine_type'];
        }
        if (!empty($f['user_id'])) {
            $conditions[] = 'f.user_id = ?';
            $params[] = (int)$f['user_id'];
        }
        if (!empty($f['date_from'])) {
            $conditions[] = 'DATE(f.created_at) >= ?';
            $params[] = $f['date_from'];
        }
        if (!empty($f['date_to'])) {
            $conditions[] = 'DATE(f.created_at) <= ?';
            $params[] = $f['date_to'];
        }

        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

}
