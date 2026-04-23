<?php
// models/Attendance.php

require_once __DIR__ . '/../config/database.php';

class Attendance {
    private PDO $db;

    public function __construct() {
        $this->db = getDB();
    }

    public function checkIn(int $eventId, int $userId): array {
        try {
            // Block admins
            $adminChk = $this->db->prepare("SELECT role FROM users WHERE id=?");
            $adminChk->execute([$userId]);
            $uRow = $adminChk->fetch();
            if ($uRow && $uRow['role'] === 'admin') {
                return ['success' => false, 'message' => 'Admins are not included in attendance records.'];
            }

            $event = $this->db->prepare("SELECT * FROM events WHERE id = ?");
            $event->execute([$eventId]);
            $ev = $event->fetch();
            if (!$ev) return ['success' => false, 'message' => 'Event not found.'];

            // Check if already checked in
            $existChk = $this->db->prepare("SELECT * FROM event_attendance WHERE event_id = ? AND user_id = ?");
            $existChk->execute([$eventId, $userId]);
            if ($existChk->fetch()) return ['success' => false, 'message' => 'Already checked in for this event.'];

            // Determine status: late if checked in after start_time
            $now    = date('H:i:s');
            $status = ($now > $ev['start_time']) ? 'late' : 'present';

            $stmt = $this->db->prepare(
                "INSERT INTO event_attendance (event_id, user_id, check_in_time, status, fine_generated)
                 VALUES (?, ?, NOW(), ?, 0)"
            );
            $ok = $stmt->execute([$eventId, $userId, $status]);

            if (!$ok) {
                error_log("Attendance::checkIn INSERT failed eventId=$eventId userId=$userId");
                return ['success' => false, 'message' => 'Failed to record attendance. Please try again.'];
            }

            $attendanceId = (int)$this->db->lastInsertId();
            if (!$attendanceId) {
                error_log("Attendance::checkIn lastInsertId=0 eventId=$eventId userId=$userId");
                return ['success' => false, 'message' => 'Attendance saved but could not retrieve record ID.'];
            }

            // Generate fine immediately if late
            if ($status === 'late') {
                require_once __DIR__ . '/Fine.php';
                (new Fine())->generate($userId, $attendanceId, 'event_late');
            }

            return ['success' => true, 'status' => $status, 'attendance_id' => $attendanceId];

        } catch (PDOException $e) {
            error_log("Attendance::checkIn PDOException eventId=$eventId userId=$userId: " . $e->getMessage());
            return ['success' => false, 'message' => 'A database error occurred. Please try again.'];
        }
    }

    public function getByEvent(int $eventId): array {
        $stmt = $this->db->prepare(
            "SELECT ea.*, u.student_id, u.first_name, u.last_name, u.year_level, u.section,
                    f.amount AS fine_amount, f.status AS fine_status
             FROM event_attendance ea
             JOIN users u ON ea.user_id = u.id
             LEFT JOIN fines f ON f.event_attendance_id = ea.id
             WHERE ea.event_id = ?
             ORDER BY u.last_name, u.first_name"
        );
        $stmt->execute([$eventId]);
        return $stmt->fetchAll();
    }

    public function getPaginatedFiltered(array $filters, int $offset, int $limit): array {
        [$where, $params] = $this->buildFilters($filters);
        $params[] = $limit;
        $params[] = $offset;
        // Try with optional timeout columns first; fall back if they don't exist yet
        try {
            $stmt = $this->db->prepare(
                "SELECT ea.*, e.title AS event_title, e.event_date,
                        e.end_time, e.timeout_deadline,
                        u.student_id, u.first_name, u.last_name, u.year_level, u.section,
                        f.amount AS fine_amount, f.status AS fine_status
                 FROM event_attendance ea
                 JOIN events e ON ea.event_id = e.id
                 JOIN users u ON ea.user_id = u.id AND u.role != 'admin'
                 LEFT JOIN fines f ON f.event_attendance_id = ea.id
                 $where ORDER BY e.event_date DESC, u.last_name LIMIT ? OFFSET ?"
            );
            $stmt->execute($params);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'end_time') !== false || strpos($e->getMessage(), 'timeout_deadline') !== false) {
                $stmt = $this->db->prepare(
                    "SELECT ea.*, e.title AS event_title, e.event_date,
                            u.student_id, u.first_name, u.last_name, u.year_level, u.section,
                            f.amount AS fine_amount, f.status AS fine_status
                     FROM event_attendance ea
                     JOIN events e ON ea.event_id = e.id
                     JOIN users u ON ea.user_id = u.id AND u.role != 'admin'
                     LEFT JOIN fines f ON f.event_attendance_id = ea.id
                     $where ORDER BY e.event_date DESC, u.last_name LIMIT ? OFFSET ?"
                );
                $stmt->execute($params);
            } else {
                throw $e;
            }
        }
        return $stmt->fetchAll();
    }

    public function countFiltered(array $filters): int {
        [$where, $params] = $this->buildFilters($filters);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM event_attendance ea
             JOIN events e ON ea.event_id = e.id
             JOIN users u ON ea.user_id = u.id
             LEFT JOIN fines f ON f.event_attendance_id = ea.id
             $where"
        );
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    private function buildFilters(array $filters): array {
        $conditions = ['1=1'];
        $params = [];

        if (!empty($filters['search'])) {
            $s = '%' . $filters['search'] . '%';
            $conditions[] = "(u.student_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $params[] = $s; $params[] = $s; $params[] = $s;
        }
        if (!empty($filters['day'])) {
            $conditions[] = "DATE(e.event_date) = ?";
            $params[] = $filters['day'];
        }
        if (!empty($filters['week'])) {
            $conditions[] = "YEARWEEK(e.event_date, 1) = YEARWEEK(?, 1)";
            $params[] = $filters['week'];
        }
        if (!empty($filters['month'])) {
            $conditions[] = "DATE_FORMAT(e.event_date, '%Y-%m') = ?";
            $params[] = $filters['month'];
        }
        if (!empty($filters['year'])) {
            $conditions[] = "YEAR(e.event_date) = ?";
            $params[] = $filters['year'];
        }
        if (!empty($filters['event_id'])) {
            $conditions[] = "ea.event_id = ?";
            $params[] = $filters['event_id'];
        }
        if (!empty($filters['user_id'])) {
            $conditions[] = "ea.user_id = ?";
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['status'])) {
            $allowed = ['present','late','absent','excused','no_timeout'];
            if (in_array($filters['status'], $allowed)) {
                $conditions[] = "ea.status = ?";
                $params[] = $filters['status'];
            }
        }

        return ["WHERE " . implode(' AND ', $conditions), $params];
    }

    public function getUserHistory(int $userId, int $offset, int $limit): array {
        try {
            $stmt = $this->db->prepare(
                "SELECT ea.*, e.title AS event_title, e.event_date, e.end_time, e.timeout_deadline,
                        f.amount AS fine_amount, f.status AS fine_status
                 FROM event_attendance ea
                 JOIN events e ON ea.event_id = e.id
                 LEFT JOIN fines f ON f.event_attendance_id = ea.id
                 WHERE ea.user_id = ?
                 ORDER BY e.event_date DESC LIMIT ? OFFSET ?"
            );
            $stmt->execute([$userId, $limit, $offset]);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'end_time') !== false || strpos($e->getMessage(), 'timeout_deadline') !== false) {
                $stmt = $this->db->prepare(
                    "SELECT ea.*, e.title AS event_title, e.event_date,
                            f.amount AS fine_amount, f.status AS fine_status
                     FROM event_attendance ea
                     JOIN events e ON ea.event_id = e.id
                     LEFT JOIN fines f ON f.event_attendance_id = ea.id
                     WHERE ea.user_id = ?
                     ORDER BY e.event_date DESC LIMIT ? OFFSET ?"
                );
                $stmt->execute([$userId, $limit, $offset]);
            } else { throw $e; }
        }
        return $stmt->fetchAll();
    }

    public function countUserHistory(int $userId): int {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM event_attendance WHERE user_id = ?");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get member attendance history with optional filters.
     * Filters: event_id, status, date_from, date_to
     */
    public function getUserHistoryFiltered(int $userId, array $filters, int $offset, int $limit): array {
        $conditions = ["ea.user_id = ?"];
        $params     = [$userId];

        if (!empty($filters['event_id'])) {
            $conditions[] = "ea.event_id = ?";
            $params[] = (int)$filters['event_id'];
        }
        if (!empty($filters['status'])) {
            $conditions[] = "ea.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['date_from'])) {
            $conditions[] = "e.event_date >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $conditions[] = "e.event_date <= ?";
            $params[] = $filters['date_to'];
        }

        $where = "WHERE " . implode(" AND ", $conditions);
        $params[] = $limit;
        $params[] = $offset;

        try {
            $stmt = $this->db->prepare(
                "SELECT ea.*, e.title AS event_title, e.event_date, e.end_time, e.timeout_deadline,
                        f.amount AS fine_amount, f.status AS fine_status
                 FROM event_attendance ea
                 JOIN events e ON ea.event_id = e.id
                 LEFT JOIN fines f ON f.event_attendance_id = ea.id
                 $where
                 ORDER BY e.event_date DESC LIMIT ? OFFSET ?"
            );
            $stmt->execute($params);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'end_time') !== false || strpos($e->getMessage(), 'timeout_deadline') !== false) {
                $stmt = $this->db->prepare(
                    "SELECT ea.*, e.title AS event_title, e.event_date,
                            f.amount AS fine_amount, f.status AS fine_status
                     FROM event_attendance ea
                     JOIN events e ON ea.event_id = e.id
                     LEFT JOIN fines f ON f.event_attendance_id = ea.id
                     $where
                     ORDER BY e.event_date DESC LIMIT ? OFFSET ?"
                );
                $stmt->execute($params);
            } else { throw $e; }
        }
        return $stmt->fetchAll();
    }

    public function countUserHistoryFiltered(int $userId, array $filters): int {
        $conditions = ["ea.user_id = ?"];
        $params     = [$userId];

        if (!empty($filters['event_id'])) {
            $conditions[] = "ea.event_id = ?";
            $params[] = (int)$filters['event_id'];
        }
        if (!empty($filters['status'])) {
            $conditions[] = "ea.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['date_from'])) {
            $conditions[] = "e.event_date >= ?";
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $conditions[] = "e.event_date <= ?";
            $params[] = $filters['date_to'];
        }

        $where = "WHERE " . implode(" AND ", $conditions);

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM event_attendance ea
             JOIN events e ON ea.event_id = e.id
             LEFT JOIN fines f ON f.event_attendance_id = ea.id
             $where"
        );
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public function updateStatus(int $id, string $status, int $markedBy): bool {
        // no_timeout is a valid status
        $stmt = $this->db->prepare(
            "UPDATE event_attendance SET status = ?, marked_by = ? WHERE id = ?"
        );
        return $stmt->execute([$status, $markedBy, $id]);
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM event_attendance WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function markFineGenerated(int $id): bool {
        $stmt = $this->db->prepare("UPDATE event_attendance SET fine_generated = 1 WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function getPrintData(array $filters): array {
        [$where, $params] = $this->buildFilters($filters);
        // Try with optional timeout columns first; fall back if they don't exist yet
        try {
            $stmt = $this->db->prepare(
                "SELECT ea.*, e.title AS event_title, e.event_date,
                        e.end_time, e.timeout_deadline,
                        u.student_id, u.first_name, u.last_name, u.year_level, u.section,
                        f.amount AS fine_amount, f.status AS fine_status
                 FROM event_attendance ea
                 JOIN events e ON ea.event_id = e.id
                 JOIN users u ON ea.user_id = u.id AND u.role != 'admin'
                 LEFT JOIN fines f ON f.event_attendance_id = ea.id
                 $where ORDER BY e.event_date DESC, u.last_name"
            );
            $stmt->execute($params);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'end_time') !== false || strpos($e->getMessage(), 'timeout_deadline') !== false) {
                $stmt = $this->db->prepare(
                    "SELECT ea.*, e.title AS event_title, e.event_date,
                            u.student_id, u.first_name, u.last_name, u.year_level, u.section,
                            f.amount AS fine_amount, f.status AS fine_status
                     FROM event_attendance ea
                     JOIN events e ON ea.event_id = e.id
                     JOIN users u ON ea.user_id = u.id AND u.role != 'admin'
                     LEFT JOIN fines f ON f.event_attendance_id = ea.id
                     $where ORDER BY e.event_date DESC, u.last_name"
                );
                $stmt->execute($params);
            } else {
                throw $e;
            }
        }
        return $stmt->fetchAll();
    }

    /**
     * Get all members with their attendance status for a specific event.
     * Includes profile picture for card display.
     */
    public function getEventAttendanceCards(int $eventId): array {
        $stmt = $this->db->prepare(
            "SELECT u.id, u.student_id, u.first_name, u.middle_name, u.last_name,
                    u.year_level, u.section, u.role, u.profile_picture,
                    ea.status, ea.check_in_time
             FROM users u
             LEFT JOIN event_attendance ea ON ea.user_id = u.id AND ea.event_id = ?
             WHERE u.status = 'approved' AND u.role != 'admin'
               AND (u.member_status IS NULL OR u.member_status = 'active')
             ORDER BY
                CASE COALESCE(ea.status,'absent')
                    WHEN 'present' THEN 1
                    WHEN 'late'    THEN 2
                    WHEN 'excused' THEN 3
                    ELSE 4
                END,
                u.last_name, u.first_name"
        );
        try {
            $stmt->execute([$eventId]);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'member_status') !== false) {
                // Re-run without member_status filter
                $stmt = $this->db->prepare(
                    "SELECT u.id, u.student_id, u.first_name, u.middle_name, u.last_name,
                            u.year_level, u.section, u.role, u.profile_picture,
                            ea.status, ea.check_in_time
                     FROM users u
                     LEFT JOIN event_attendance ea ON ea.user_id = u.id AND ea.event_id = ?
                     WHERE u.status = 'approved' AND u.role != 'admin'"
                );
                $stmt->execute([$eventId]);
            } else { throw $e; }
        }
        return $stmt->fetchAll();
    }

    /**
     * Auto-mark absent for all approved non-admin members who did not check in
     * to events that started more than $windowMinutes ago today.
     * Also generates fines immediately.
     */
    public function autoMarkEventAbsent(int $windowMinutes = 30): int {
        $today  = date('Y-m-d');
        $now    = date('H:i:s');
        $marked = 0;

        // Get all past events + today's events whose window has passed
        // Past dates always qualify; today only after start_time + window
        $events = $this->db->prepare(
            "SELECT id, start_time, late_threshold_time, event_date FROM events
             WHERE (event_date < ? OR (event_date = ? AND ADDTIME(start_time, SEC_TO_TIME(? * 60)) <= ?))"
        );
        $events->execute([$today, $today, $windowMinutes, $now]);

        require_once __DIR__ . '/Fine.php';

        foreach ($events->fetchAll() as $event) {
            // Quick check: does any active approved non-admin user lack a record?
            // If zero missing users, skip this event entirely (already fully processed)
            $quickCheck = null;
            try {
                $quickCheck = $this->db->prepare(
                    "SELECT COUNT(*) FROM users u
                     WHERE u.status='approved' AND u.role != 'admin'
                       AND (u.member_status IS NULL OR u.member_status = 'active')
                       AND u.id NOT IN (
                           SELECT ea.user_id FROM event_attendance ea WHERE ea.event_id=?
                       )"
                );
                $quickCheck->execute([$event['id']]);
            } catch (PDOException $ex) {
                if (strpos($ex->getMessage(), 'member_status') !== false) {
                    $quickCheck = $this->db->prepare(
                        "SELECT COUNT(*) FROM users u
                         WHERE u.status='approved' AND u.role != 'admin'
                           AND u.id NOT IN (
                               SELECT ea.user_id FROM event_attendance ea WHERE ea.event_id=?
                           )"
                    );
                    $quickCheck->execute([$event['id']]);
                } else { continue; }
            }
            if ($quickCheck && (int)$quickCheck->fetchColumn() === 0) continue;

            // All approved non-admin members not yet recorded for this event
            $missing = $this->db->prepare(
                "SELECT u.id FROM users u
                 WHERE u.status='approved' AND u.role != 'admin'
                   AND (u.member_status IS NULL OR u.member_status = 'active')
                   AND u.id NOT IN (
                       SELECT ea.user_id FROM event_attendance ea WHERE ea.event_id=?
                   )"
            );
            try {
                $missing->execute([$event['id']]);
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'member_status') !== false) {
                    $missing = $this->db->prepare(
                        "SELECT u.id FROM users u
                         WHERE u.status='approved' AND u.role != 'admin'
                           AND u.id NOT IN (
                               SELECT ea.user_id FROM event_attendance ea WHERE ea.event_id=?
                           )"
                    );
                    $missing->execute([$event['id']]);
                } else { throw $e; }
            }

            foreach ($missing->fetchAll() as $m) {
                try {
                    // Check first — reliable ID retrieval (ON DUPLICATE KEY lastInsertId unreliable)
                    $chk = $this->db->prepare(
                        "SELECT id, fine_generated FROM event_attendance WHERE event_id=? AND user_id=?"
                    );
                    $chk->execute([$event['id'], $m['id']]);
                    $existing = $chk->fetch();

                    if ($existing) {
                        $eaId = (int)$existing['id'];
                        // Already exists — generate fine if not done
                        if (!$existing['fine_generated'] && $eaId) {
                            (new Fine())->generate($m['id'], $eaId, 'event_absent');
                        }
                    } else {
                        $ins = $this->db->prepare(
                            "INSERT INTO event_attendance (event_id, user_id, status, fine_generated)
                             VALUES (?, ?, 'absent', 0)"
                        );
                        $ins->execute([$event['id'], $m['id']]);
                        $eaId = (int)$this->db->lastInsertId();

                        if ($eaId) {
                            (new Fine())->generate($m['id'], $eaId, 'event_absent');
                            $marked++;
                        }
                    }
                } catch (Throwable $e) {
                    error_log('autoMarkEventAbsent error user=' . $m['id'] . ': ' . $e->getMessage());
                }
            }
        }
        return $marked;
    }

    /**
     * Auto-mark late for members who checked in after the late threshold.
     * Called when an event is ongoing. Generates fines for newly late members.
     */
    public function autoMarkEventLate(): int {
        $today  = date('Y-m-d');
        $marked = 0;

        // Find 'present' records where check_in > late_threshold — correct them to 'late'
        // Covers all past events (not just today) so backlog is caught
        $stmt = $this->db->prepare(
            "SELECT ea.id, ea.user_id, ea.fine_generated
             FROM event_attendance ea
             JOIN events e ON ea.event_id=e.id
             WHERE e.event_date <= ?
               AND ea.status='present'
               AND ea.check_in_time IS NOT NULL
               AND TIME(ea.check_in_time) > e.late_threshold_time"
        );
        $stmt->execute([$today]);
        $rows = $stmt->fetchAll();
        if (empty($rows)) return 0;

        require_once __DIR__ . '/Fine.php';

        foreach ($rows as $r) {
            try {
                $this->db->prepare("UPDATE event_attendance SET status='late' WHERE id=?")->execute([$r['id']]);

                if (!$r['fine_generated']) {
                    (new Fine())->generate($r['user_id'], $r['id'], 'event_late');
                    $this->db->prepare("UPDATE event_attendance SET fine_generated=1 WHERE id=?")->execute([$r['id']]);
                }
                $marked++;
            } catch (Throwable $e) {
                error_log('autoMarkEventLate error id=' . $r['id'] . ': ' . $e->getMessage());
            }
        }
        return $marked;
    }

    /**
     * Get OIC duty attendance print data.
     */
    public function getOicPrintData(array $filters): array {
        $where  = "WHERE u.role != 'admin' AND u.status = 'approved'";
        $params = [];

        if (!empty($filters['search'])) {
            $like    = '%' . $filters['search'] . '%';
            $where  .= " AND (u.student_id LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $params  = array_merge($params, [$like, $like, $like]);
        }
        if (!empty($filters['week'])) {
            $where  .= " AND ds.week_start = ?";
            $params[] = $filters['week'];
        }
        if (!empty($filters['month'])) {
            $where  .= " AND DATE_FORMAT(da.duty_date, '%Y-%m') = ?";
            $params[] = $filters['month'];
        }
        if (!empty($filters['day'])) {
            $where  .= " AND da.duty_date = ?";
            $params[] = $filters['day'];
        }
        if (!empty($filters['status'])) {
            $where  .= " AND da.status = ?";
            $params[] = $filters['status'];
        }

        $stmt = $this->db->prepare(
            "SELECT da.*, ds.day_of_week, ds.week_start, ds.start_time AS duty_start,
                    ds.end_time AS duty_end, ds.notes AS duty_notes,
                    u.student_id, u.first_name, u.last_name, u.year_level, u.section,
                    f.amount AS fine_amount, f.status AS fine_status
             FROM duty_attendance da
             JOIN duty_schedule ds ON da.schedule_id = ds.id
             JOIN users u ON da.user_id = u.id
             LEFT JOIN fines f ON f.duty_attendance_id = da.id
             $where
             ORDER BY da.duty_date DESC, u.last_name"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }


    /**
     * Record a Time-Out for an event attendance record.
     * Validates against the event's timeout_deadline.
     */
    public function checkOut(int $eventId, int $userId): array {
        try {
            // Find the attendance record
            $rec = $this->db->prepare(
                "SELECT ea.*, e.timeout_deadline, e.end_time, e.event_date
                 FROM event_attendance ea
                 JOIN events e ON ea.event_id = e.id
                 WHERE ea.event_id=? AND ea.user_id=?"
            );
            $rec->execute([$eventId, $userId]);
            $row = $rec->fetch();

            if (!$row) {
                return ['success'=>false,'message'=>'No check-in record found. Please check in first.'];
            }
            if (!$row['check_in_time']) {
                return ['success'=>false,'message'=>'You have not checked in to this event yet.'];
            }
            if ($row['check_out_time']) {
                return ['success'=>false,'message'=>'You have already checked out of this event.'];
            }
            if (in_array($row['status'], ['absent','no_timeout'])) {
                return ['success'=>false,'message'=>'Cannot check out — attendance status is '.$row['status'].'.'];
            }

            // Deadline check
            if ($row['timeout_deadline'] && $row['event_date']) {
                $deadlineTs = strtotime($row['event_date'] . ' ' . $row['timeout_deadline']);
                if (time() > $deadlineTs) {
                    // Past deadline — mark as no_timeout
                    $this->db->prepare(
                        "UPDATE event_attendance SET status='no_timeout' WHERE event_id=? AND user_id=?"
                    )->execute([$eventId, $userId]);

                    // Generate no_timeout fine
                    require_once __DIR__ . '/Fine.php';
                    $eaId = (int)$row['id'];
                    (new Fine())->generate($userId, $eaId, 'event_no_timeout');
                    $this->db->prepare("UPDATE event_attendance SET fine_generated=1 WHERE id=?")->execute([$eaId]);

                    return [
                        'success' => false,
                        'message' => 'Time-Out window has expired (deadline was ' . date('g:i A', $deadlineTs) . '). Marked as No Time-Out.',
                        'status'  => 'no_timeout',
                    ];
                }
            }

            // Save check-out time
            $this->db->prepare(
                "UPDATE event_attendance SET check_out_time=NOW() WHERE event_id=? AND user_id=?"
            )->execute([$eventId, $userId]);

            return ['success'=>true,'message'=>'Time-Out recorded successfully.','time_out'=>date('g:i A')];

        } catch (PDOException $e) {
            error_log("Attendance::checkOut error: " . $e->getMessage());
            return ['success'=>false,'message'=>'A database error occurred.'];
        }
    }

    /**
     * Auto-detect users who have time_in but no time_out after the timeout_deadline.
     * Marks them as "no_timeout" and optionally generates fines.
     */
    public function autoMarkNoTimeout(): int {
        $today   = date('Y-m-d');
        $now     = date('H:i:s');
        $marked  = 0;

        // Get today's events where timeout_deadline has passed
        $events = $this->db->prepare(
            "SELECT id, timeout_deadline FROM events
             WHERE event_date = ? AND timeout_deadline IS NOT NULL AND timeout_deadline < ?"
        );
        $events->execute([$today, $now]);

        require_once __DIR__ . '/Fine.php';

        foreach ($events->fetchAll() as $ev) {
            // Find records with check_in but no check_out and not already no_timeout/absent
            $rows = $this->db->prepare(
                "SELECT ea.id, ea.user_id, ea.fine_generated
                 FROM event_attendance ea
                 WHERE ea.event_id = ?
                   AND ea.check_in_time IS NOT NULL
                   AND ea.check_out_time IS NULL
                   AND ea.status NOT IN ('absent','no_timeout','excused')"
            );
            $rows->execute([$ev['id']]);

            foreach ($rows->fetchAll() as $r) {
                try {
                    $this->db->prepare(
                        "UPDATE event_attendance SET status='no_timeout' WHERE id=?"
                    )->execute([$r['id']]);

                    if (!$r['fine_generated']) {
                        (new Fine())->generate($r['user_id'], $r['id'], 'event_no_timeout');
                        $this->db->prepare("UPDATE event_attendance SET fine_generated=1 WHERE id=?")->execute([$r['id']]);
                    }
                    $marked++;
                } catch (Throwable $e) {
                    error_log("autoMarkNoTimeout row=".$r['id'].": ".$e->getMessage());
                }
            }
        }
        return $marked;
    }

    /**
     * Get attendance record for a specific event+user (for Time-Out button state).
     */
    public function getUserEventRecord(int $eventId, int $userId): ?array {
        $stmt = $this->db->prepare(
            "SELECT ea.*, e.timeout_deadline, e.end_time, e.event_date
             FROM event_attendance ea
             JOIN events e ON ea.event_id = e.id
             WHERE ea.event_id=? AND ea.user_id=?"
        );
        $stmt->execute([$eventId, $userId]);
        return $stmt->fetch() ?: null;
    }
}
