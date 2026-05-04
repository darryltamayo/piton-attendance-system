<?php
// models/Duty.php
require_once __DIR__ . '/../config/database.php';

class Duty {
    private PDO $db;

    public function __construct() { $this->db = getDB(); }

    // ── Settings ─────────────────────────────────────────────────────────────

    public function getSetting(string $key, $default = null) {
        $s = $this->db->prepare("SELECT value FROM system_settings WHERE setting_key=?");
        $s->execute([$key]);
        $r = $s->fetchColumn();
        return $r !== false ? $r : $default;
    }

    public function getMaxPerWeek(): int {
        return (int)$this->getSetting('oic_max_per_week', 2);
    }

    public function getMaxTimesPerDay(): int {
        return (int)$this->getSetting('oic_max_times_per_day', 1);
    }

    public function getMaxHoursPerDay(): int {
        return (int)$this->getSetting('oic_max_hours_per_day', 1);
    }

    public function getDutyStartTime(): string {
        return $this->getSetting('oic_duty_start_time', '08:00');
    }

    public function getDutyEndTime(): string {
        return $this->getSetting('oic_duty_end_time', '17:00');
    }

    public function getGraceMinutes(): int {
        return (int)$this->getSetting('oic_grace_minutes', 10);
    }

    public function getAbsentWindow(): int {
        return (int)$this->getSetting('oic_absent_window', 30);
    }

    public function updateSetting(string $key, string $value, int $updatedBy): bool {
        $s = $this->db->prepare(
            "INSERT INTO system_settings (setting_key, value, updated_by)
             VALUES (?,?,?) ON DUPLICATE KEY UPDATE value=?, updated_by=?"
        );
        return $s->execute([$key, $value, $updatedBy, $value, $updatedBy]);
    }

    // ── Terminal helpers ──────────────────────────────────────────────────────

    public function getTodayScheduleByDay(): ?array {
        $day       = date('l');
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $s = $this->db->prepare(
            "SELECT ds.*, u.first_name, u.last_name, u.student_id, u.role, u.profile_picture
             FROM duty_schedule ds JOIN users u ON ds.user_id=u.id
             WHERE ds.day_of_week=? AND ds.week_start=?
             ORDER BY ds.start_time LIMIT 1"
        );
        $s->execute([$day, $weekStart]);
        return $s->fetch() ?: null;
    }

    public function getTodayAllSchedules(): array {
        $day       = date('l');
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $s = $this->db->prepare(
            "SELECT ds.*, u.first_name, u.last_name, u.student_id, u.role, u.profile_picture,
                    da.status AS checkin_status, da.time_in, da.time_out
             FROM duty_schedule ds JOIN users u ON ds.user_id=u.id
             LEFT JOIN duty_attendance da ON da.schedule_id=ds.id AND da.duty_date=CURDATE()
             WHERE ds.day_of_week=? AND ds.week_start=?
             ORDER BY ds.start_time"
        );
        $s->execute([$day, $weekStart]);
        return $s->fetchAll();
    }

    // ── Schedule CRUD ─────────────────────────────────────────────────────────

    public function getWeekSchedule(string $weekStart): array {
        $s = $this->db->prepare(
            "SELECT ds.*, u.first_name, u.last_name, u.student_id, u.role, u.profile_picture,
                    da.status AS checkin_status, da.time_in, da.time_out
             FROM duty_schedule ds JOIN users u ON ds.user_id=u.id
             LEFT JOIN duty_attendance da ON da.schedule_id=ds.id
                 AND da.duty_date = DATE_ADD(?, INTERVAL
                     FIELD(ds.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')-1 DAY)
             WHERE ds.week_start=?
             ORDER BY FIELD(ds.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'),
                      ds.start_time"
        );
        $s->execute([$weekStart, $weekStart]);
        return $s->fetchAll();
    }

    public function getWeekScheduleWithProfiles(string $weekStart): array {
        return $this->getWeekSchedule($weekStart);
    }

    /**
     * Assign a duty slot with full constraint validation.
     */
    public function assign(array $data): array {
        $userId     = (int)$data['user_id'];
        $day        = $data['day_of_week'];
        $weekStart  = $data['week_start'];
        $startTime  = $data['start_time'];
        $endTime    = $data['end_time'];
        $createdBy  = (int)$data['created_by'];
        $notes      = $data['notes'] ?? null;

        // 1. Admins cannot be assigned
        $userRow = $this->db->prepare("SELECT role FROM users WHERE id=?");
        $userRow->execute([$userId]);
        $user = $userRow->fetch();
        if ($user && $user['role'] === 'admin') {
            return ['success'=>false,'message'=>'Admins cannot be assigned as OIC.'];
        }

        // 2. Max per week check
        $maxPerWeek = $this->getMaxPerWeek();
        $weekCount  = $this->db->prepare(
            "SELECT COUNT(*) FROM duty_schedule WHERE user_id=? AND week_start=?"
        );
        $weekCount->execute([$userId, $weekStart]);
        if ((int)$weekCount->fetchColumn() >= $maxPerWeek) {
            return ['success'=>false,'message'=>"This member already has $maxPerWeek OIC assignment(s) this week (max allowed)."];
        }

        // 3. One per day per week
        $dayCheck = $this->db->prepare(
            "SELECT id FROM duty_schedule WHERE user_id=? AND day_of_week=? AND week_start=?"
        );
        $dayCheck->execute([$userId, $day, $weekStart]);
        if ($dayCheck->fetch()) {
            return ['success'=>false,'message'=>'This member is already assigned on this day this week.'];
        }

        // 4. No consecutive slots (check other assignments this week for adjacency)
        $otherSlots = $this->db->prepare(
            "SELECT start_time, end_time, day_of_week FROM duty_schedule
             WHERE user_id=? AND week_start=?"
        );
        $otherSlots->execute([$userId, $weekStart]);
        foreach ($otherSlots->fetchAll() as $slot) {
            if ($slot['day_of_week'] !== $day) continue; // different day — OK
            // Same day: check adjacency (end of one == start of other)
            if ($slot['end_time'] === $startTime || $slot['start_time'] === $endTime) {
                return ['success'=>false,'message'=>'Consecutive time slots are not allowed. There must be a gap between OIC slots.'];
            }
            // Also check overlap
            if ($startTime < $slot['end_time'] && $endTime > $slot['start_time']) {
                return ['success'=>false,'message'=>'This slot overlaps with an existing assignment for this member.'];
            }
        }

        // 5. Check slot not already taken by someone else
        $taken = $this->db->prepare(
            "SELECT u.first_name, u.last_name FROM duty_schedule ds
             JOIN users u ON ds.user_id=u.id
             WHERE ds.day_of_week=? AND ds.week_start=?
               AND ds.start_time < ? AND ds.end_time > ?"
        );
        $taken->execute([$day, $weekStart, $endTime, $startTime]);
        $takenBy = $taken->fetch();
        if ($takenBy) {
            return ['success'=>false,'message'=>htmlspecialchars($takenBy['first_name'].' '.$takenBy['last_name']).' is already assigned to an overlapping slot.'];
        }

        $ins = $this->db->prepare(
            "INSERT INTO duty_schedule (user_id, day_of_week, week_start, start_time, end_time, notes, created_by)
             VALUES (?,?,?,?,?,?,?)"
        );
        $ok = $ins->execute([$userId, $day, $weekStart, $startTime, $endTime, $notes, $createdBy]);
        return ['success'=>$ok,'message'=>$ok ? 'Duty assigned successfully.' : 'Failed to assign duty.'];
    }

    public function delete(int $id): bool {
        $s = $this->db->prepare("DELETE FROM duty_schedule WHERE id=?");
        return $s->execute([$id]);
    }

    // ── Auto-suggest with full constraint awareness ───────────────────────────

    public function autoSuggest(string $weekStart, array $allMembers, string $startTime='08:00:00', string $endTime='17:00:00'): array {
        $days       = ['Monday','Tuesday','Wednesday','Thursday','Friday']; // OIC Mon-Fri only
        $assigned   = $this->getWeekSchedule($weekStart);
        $maxPerWeek = $this->getMaxPerWeek();
        $maxTimesPerDay = $this->getMaxTimesPerDay();
        $maxHoursPerDay = $this->getMaxHoursPerDay();

        // Build map of already assigned slots: day => [time_slots]
        $assignedSlots = [];
        foreach ($assigned as $a) {
            $key = $a['day_of_week'] . '|' . $a['start_time'] . '-' . $a['end_time'];
            $assignedSlots[$key] = true;
        }

        // Duty load per member this week
        $weekLoad = $this->db->prepare("SELECT user_id, COUNT(*) as cnt FROM duty_schedule WHERE week_start=? GROUP BY user_id");
        $weekLoad->execute([$weekStart]);
        $loads = [];
        foreach ($weekLoad->fetchAll() as $r) $loads[$r['user_id']] = (int)$r['cnt'];

        // Past 4-week load for fairness
        $pastLoad = $this->db->prepare(
            "SELECT user_id, COUNT(*) as cnt FROM duty_schedule
             WHERE week_start >= DATE_SUB(?, INTERVAL 4 WEEK) AND week_start < ? GROUP BY user_id"
        );
        $pastLoad->execute([$weekStart, $weekStart]);
        $pastLoads = [];
        foreach ($pastLoad->fetchAll() as $r) $pastLoads[$r['user_id']] = (int)$r['cnt'];

        // Availability
        $availability = $this->getAllMemberAvailability();

        // Generate 1-hour time slots from startTime to endTime
        $timeSlots = [];
        $start = new DateTime($startTime);
        $end = new DateTime($endTime);
        while ($start < $end) {
            $slotStart = $start->format('H:i:s');
            $start->modify('+1 hour');
            $slotEnd = $start->format('H:i:s');
            if ($slotEnd <= $endTime) {
                $timeSlots[] = ['start' => $slotStart, 'end' => $slotEnd];
            }
        }

        $suggestions  = [];
        $usedThisWeek = []; // track how many times used this suggestion run
        $usedTimesPerDay = []; // track times (assignments) per user per day: [user_id][day] => count
        $usedHoursPerDay = []; // track hours per user per day: [user_id][day] => hours

        // For each day and each 1-hour slot
        foreach ($days as $day) {
            foreach ($timeSlots as $slot) {
                $slotKey = $day . '|' . $slot['start'] . '-' . $slot['end'];
                
                // Skip if this slot is already assigned
                if (isset($assignedSlots[$slotKey])) continue;

                $candidates = [];
                foreach ($allMembers as $member) {
                    $uid = $member['id'];

                    // Skip admins
                    if ($member['role'] === 'admin') continue;

                    // Skip if at weekly max
                    $currentLoad = ($loads[$uid] ?? 0) + ($usedThisWeek[$uid] ?? 0);
                    if ($currentLoad >= $maxPerWeek) continue;

                    // Check max times per day limit (number of separate assignments)
                    $timesToday = $usedTimesPerDay[$uid][$day] ?? 0;
                    if ($timesToday >= $maxTimesPerDay) continue;

                    // Check max hours per day limit (total hours)
                    $hoursToday = $usedHoursPerDay[$uid][$day] ?? 0;
                    if ($hoursToday >= $maxHoursPerDay) continue;

                    // REQUIRED: User must have availability set
                    $daySlots = $availability[$uid]['days'][$day] ?? [];
                    $hasAvailability = !empty($daySlots);
                    
                    // Skip if no availability set - user must upload/set their free time
                    if (!$hasAvailability) continue;

                    // Check if user is available during this time slot
                    $isAvailable = false;
                    foreach ($daySlots as $availSlot) {
                        // Check if the 1-hour slot falls within user's availability
                        if ($slot['start'] >= $availSlot['start_time'] && $slot['end'] <= $availSlot['end_time']) {
                            $isAvailable = true;
                            break;
                        }
                    }

                    // Skip if not available during this specific time
                    if (!$isAvailable) continue;

                    // Check if already assigned to this day/time this week
                    $conflictChk = $this->db->prepare(
                        "SELECT id FROM duty_schedule 
                         WHERE user_id=? AND day_of_week=? AND week_start=? 
                         AND start_time=? AND end_time=?"
                    );
                    $conflictChk->execute([$uid, $day, $weekStart, $slot['start'], $slot['end']]);
                    if ($conflictChk->fetch()) continue;

                    $candidates[] = [
                        'user_id'         => $uid,
                        'name'            => $member['first_name'].' '.$member['last_name'],
                        'student_id'      => $member['student_id'],
                        'role'            => $member['role'],
                        'duty_count'      => $pastLoads[$uid] ?? 0,
                        'week_count'      => $currentLoad,
                        'has_availability'=> $hasAvailability,
                        'start_time'      => $slot['start'],
                        'end_time'        => $slot['end'],
                        'last_name'       => $member['last_name'],
                    ];
                }

                if (empty($candidates)) continue;

                // Sort: available first → fewest this week → fewest past 4 weeks → alphabetical
                usort($candidates, function($a,$b) {
                    if ($a['has_availability'] !== $b['has_availability'])
                        return $b['has_availability'] <=> $a['has_availability'];
                    if ($a['week_count'] !== $b['week_count'])
                        return $a['week_count'] <=> $b['week_count'];
                    if ($a['duty_count'] !== $b['duty_count'])
                        return $a['duty_count'] <=> $b['duty_count'];
                    return strcmp($a['last_name'], $b['last_name']);
                });

                $pick = $candidates[0];
                $suggestions[$day . '_' . $slot['start']] = $pick;
                $usedThisWeek[$pick['user_id']] = ($usedThisWeek[$pick['user_id']] ?? 0) + 1;
                
                // Track times per day (number of assignments)
                if (!isset($usedTimesPerDay[$pick['user_id']])) {
                    $usedTimesPerDay[$pick['user_id']] = [];
                }
                $usedTimesPerDay[$pick['user_id']][$day] = ($usedTimesPerDay[$pick['user_id']][$day] ?? 0) + 1;
                
                // Track hours per day (1 hour per slot)
                if (!isset($usedHoursPerDay[$pick['user_id']])) {
                    $usedHoursPerDay[$pick['user_id']] = [];
                }
                $usedHoursPerDay[$pick['user_id']][$day] = ($usedHoursPerDay[$pick['user_id']][$day] ?? 0) + 1;
            }
        }
        return $suggestions;
    }

    public function bulkAssign(array $suggestions, string $weekStart, int $createdBy): array {
        $assigned = 0; $skipped = 0; $errors = [];
        foreach ($suggestions as $key => $s) {
            // Extract day from key (format: "Monday_08:00:00")
            $parts = explode('_', $key);
            $day = $parts[0];
            
            $r = $this->assign([
                'user_id'     => $s['user_id'],
                'day_of_week' => $day,
                'week_start'  => $weekStart,
                'start_time'  => $s['start_time'],
                'end_time'    => $s['end_time'],
                'notes'       => 'Auto-assigned',
                'created_by'  => $createdBy,
            ]);
            if ($r['success']) { $assigned++; }
            else { $skipped++; $errors[] = "$day {$s['start_time']}-{$s['end_time']}: ".$r['message']; }
        }
        return ['assigned'=>$assigned,'skipped'=>$skipped,'errors'=>$errors];
    }

    // ── Check-in / Check-out ──────────────────────────────────────────────────

    public function checkInDuty(int $scheduleId, int $userId): array {
        $today = date('Y-m-d');

        // Block admins
        $uChk = $this->db->prepare("SELECT role FROM users WHERE id=?");
        $uChk->execute([$userId]);
        $uRow = $uChk->fetch();
        if ($uRow && $uRow['role'] === 'admin') {
            return ['success'=>false,'message'=>'Admins cannot check in for OIC duty.'];
        }

        $ex = $this->db->prepare("SELECT * FROM duty_attendance WHERE schedule_id=? AND duty_date=?");
        $ex->execute([$scheduleId, $today]);
        $existing = $ex->fetch();
        if ($existing && $existing['time_in']) {
            return ['success'=>false,'message'=>'Already checked in for this duty slot.'];
        }

        $sc = $this->db->prepare("SELECT * FROM duty_schedule WHERE id=?");
        $sc->execute([$scheduleId]);
        $schedule = $sc->fetch();
        if (!$schedule) return ['success'=>false,'message'=>'Schedule not found.'];

        // Verify this user is assigned to this slot
        if ((int)$schedule['user_id'] !== $userId) {
            return ['success'=>false,'message'=>'You are not assigned to this OIC slot.'];
        }

        $now         = date('H:i:s');
        $grace       = $this->getGraceMinutes();
        $cutoff      = date('H:i:s', strtotime($schedule['start_time']) + $grace * 60);
        $status      = ($now <= $cutoff) ? 'present' : 'late';

        if ($existing) {
            // Was auto-marked absent — update with actual check-in
            $upd = $this->db->prepare(
                "UPDATE duty_attendance SET time_in=NOW(), status=?, fine_generated=0
                 WHERE id=?"
            );
            $upd->execute([$status, $existing['id']]);
            $daId = (int)$existing['id'];

            // Remove the absent fine that was auto-generated, now re-apply correct one
            $this->db->prepare("DELETE FROM fines WHERE duty_attendance_id=? AND reason='oic_absent'")->execute([$daId]);
        } else {
            $ins = $this->db->prepare(
                "INSERT INTO duty_attendance (schedule_id, user_id, duty_date, time_in, status, fine_generated)
                 VALUES (?,?,?,NOW(),?,0)"
            );
            $ins->execute([$scheduleId, $userId, $today, $status]);
            $daId = (int)$this->db->lastInsertId();
        }

        // Generate fine immediately if late
        if ($status === 'late' && $daId) {
            require_once __DIR__ . '/Fine.php';
            (new Fine())->generateOicFine($userId, $daId, 'oic_late');
        }

        return ['success'=>true,'status'=>$status,'duty_attendance_id'=>$daId];
    }

    public function checkOutDuty(int $scheduleId, int $userId): array {
        $today = date('Y-m-d');
        $ex    = $this->db->prepare("SELECT * FROM duty_attendance WHERE schedule_id=? AND duty_date=? AND user_id=?");
        $ex->execute([$scheduleId, $today, $userId]);
        $existing = $ex->fetch();

        if (!$existing) {
            return ['success'=>false,'message'=>'No check-in record found for today.'];
        }
        if (!$existing['time_in']) {
            return ['success'=>false,'message'=>'You must check in before checking out.'];
        }
        if ($existing['time_out']) {
            return ['success'=>false,'message'=>'Already checked out.'];
        }

        $this->db->prepare(
            "UPDATE duty_attendance SET time_out=NOW() WHERE id=?"
        )->execute([$existing['id']]);

        return ['success'=>true,'message'=>'Checked out successfully.','time_out'=>date('g:i A')];
    }

    public function generateDutyFine(int $userId, int $dutyAttendanceId, string $reason): bool {
        require_once __DIR__ . '/Fine.php';
        return (new Fine())->generateOicFine($userId, $dutyAttendanceId ?: null, $reason);
    }

    /**
     * Auto-mark absent for overdue OIC slots (called by cron or on page load).
     */
    public function autoMarkAbsent(): int {
        $today      = date('Y-m-d');
        $day        = date('l');
        $weekStart  = date('Y-m-d', strtotime('monday this week'));
        $window     = $this->getAbsentWindow();
        $nowMinutes = (int)date('H') * 60 + (int)date('i');

        // Get unattended slots for today where window has passed
        // JOIN users for role check — exclude admins
        $slots = $this->db->prepare(
            "SELECT ds.id AS schedule_id, ds.user_id, ds.start_time
             FROM duty_schedule ds
             JOIN users u ON ds.user_id = u.id
             LEFT JOIN duty_attendance da ON da.schedule_id = ds.id AND da.duty_date = ?
             WHERE ds.day_of_week = ?
               AND ds.week_start = ?
               AND u.role != 'admin'
               AND u.status = 'approved'
               AND (u.member_status IS NULL OR u.member_status = 'active')
               AND da.id IS NULL"
        );
        try {
            $slots->execute([$today, $day, $weekStart]);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'member_status') !== false) {
                $slots = $this->db->prepare(
                    "SELECT ds.id AS schedule_id, ds.user_id, ds.start_time
                     FROM duty_schedule ds
                     JOIN users u ON ds.user_id = u.id
                     LEFT JOIN duty_attendance da ON da.schedule_id = ds.id AND da.duty_date = ?
                     WHERE ds.day_of_week = ?
                       AND ds.week_start = ?
                       AND u.role != 'admin'
                       AND u.status = 'approved'
                       AND da.id IS NULL"
                );
                $slots->execute([$today, $day, $weekStart]);
            } else { throw $e; }
        }
        $marked = 0;

        require_once __DIR__ . '/Fine.php';

        foreach ($slots->fetchAll() as $slot) {
          try {
            $slotStart = (int)substr($slot['start_time'],0,2)*60 + (int)substr($slot['start_time'],3,2);
            if ($nowMinutes < $slotStart + $window) continue;

            // Check if a record already exists first (reliable alternative to ON DUPLICATE KEY)
            $chk = $this->db->prepare(
                "SELECT id, fine_generated FROM duty_attendance
                 WHERE schedule_id=? AND duty_date=?"
            );
            $chk->execute([$slot['schedule_id'], $today]);
            $existing = $chk->fetch();

            if ($existing) {
                $daId = (int)$existing['id'];
                // Already exists — only generate fine if not yet done
                if (!$existing['fine_generated'] && $daId) {
                    (new Fine())->generateOicFine($slot['user_id'], $daId, 'oic_absent');
                }
            } else {
                $ins = $this->db->prepare(
                    "INSERT INTO duty_attendance (schedule_id, user_id, duty_date, status, fine_generated)
                     VALUES (?, ?, ?, 'absent', 0)"
                );
                $ins->execute([$slot['schedule_id'], $slot['user_id'], $today]);
                $daId = (int)$this->db->lastInsertId();

                if ($daId) {
                    (new Fine())->generateOicFine($slot['user_id'], $daId, 'oic_absent');
                    $marked++;
                }
            }
          } catch (Throwable $e) {
              error_log('autoMarkAbsent slot error: ' . $e->getMessage());
          }
        }
        return $marked;
    }

    // ── Stats / summary ───────────────────────────────────────────────────────

    public function getWeekLoadSummary(string $weekStart): array {
        $s = $this->db->prepare(
            "SELECT u.id, u.first_name, u.last_name, u.student_id, u.role,
                    COUNT(ds.id) as duty_count,
                    GROUP_CONCAT(ds.day_of_week ORDER BY
                        FIELD(ds.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')
                        SEPARATOR ', ') as days
             FROM users u
             LEFT JOIN duty_schedule ds ON u.id=ds.user_id AND ds.week_start=?
             WHERE u.status='approved' AND u.role != 'admin'
             GROUP BY u.id ORDER BY duty_count DESC, u.last_name"
        );
        $s->execute([$weekStart]);
        return $s->fetchAll();
    }

    public function getDutyHistory(int $userId, int $offset, int $limit): array {
        $s = $this->db->prepare(
            "SELECT da.*, ds.day_of_week, ds.start_time, ds.end_time, ds.week_start
             FROM duty_attendance da JOIN duty_schedule ds ON da.schedule_id=ds.id
             WHERE da.user_id=? ORDER BY da.duty_date DESC LIMIT ? OFFSET ?"
        );
        $s->execute([$userId, $limit, $offset]);
        return $s->fetchAll();
    }

    // ── Availability ──────────────────────────────────────────────────────────

    public function saveAvailability(int $userId, array $slots): array {
        $del = $this->db->prepare("DELETE FROM member_availability WHERE user_id=?");
        $del->execute([$userId]);
        if (empty($slots)) return ['success'=>true,'message'=>'Availability cleared.'];

        // Group and validate
        $byDay = [];
        foreach ($slots as $slot) {
            if (empty($slot['day']) || empty($slot['start']) || empty($slot['end'])) continue;
            $s = strlen($slot['start']) === 5 ? $slot['start'].':00' : $slot['start'];
            $e = strlen($slot['end'])   === 5 ? $slot['end'].':00'   : $slot['end'];
            if ($s >= $e) return ['success'=>false,'message'=>"On {$slot['day']}: end must be after start."];
            $byDay[$slot['day']][] = ['start'=>$s,'end'=>$e];
        }

        foreach ($byDay as $day => $daySlots) {
            if (count($daySlots) > 2) return ['success'=>false,'message'=>"Max 2 slots per day (got more for $day)."];
            if (count($daySlots) === 2) {
                usort($daySlots, fn($a,$b) => strcmp($a['start'],$b['start']));
                if ($daySlots[0]['end'] >= $daySlots[1]['start'])
                    return ['success'=>false,'message'=>"On $day: slots must have a gap between them."];
            }
        }

        $ins = $this->db->prepare(
            "INSERT INTO member_availability (user_id, day_of_week, slot_number, start_time, end_time)
             VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE start_time=VALUES(start_time), end_time=VALUES(end_time)"
        );
        foreach ($byDay as $day => $daySlots) {
            usort($daySlots, fn($a,$b) => strcmp($a['start'],$b['start']));
            foreach ($daySlots as $i => $sl) {
                $ins->execute([$userId, $day, $i+1, $sl['start'], $sl['end']]);
            }
        }
        return ['success'=>true,'message'=>'Weekly availability saved successfully.'];
    }

    public function getMemberAvailability(int $userId): array {
        $s = $this->db->prepare(
            "SELECT * FROM member_availability WHERE user_id=?
             ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), slot_number"
        );
        $s->execute([$userId]);
        return $s->fetchAll();
    }

    public function getAllMemberAvailability(): array {
        $s = $this->db->prepare(
            "SELECT ma.*, u.first_name, u.last_name, u.student_id, u.role
             FROM member_availability ma JOIN users u ON ma.user_id=u.id
             WHERE u.role != 'admin'
             ORDER BY u.last_name, u.first_name,
                      FIELD(ma.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'),
                      ma.slot_number"
        );
        $s->execute();
        $result = [];
        foreach ($s->fetchAll() as $row) {
            $uid = $row['user_id'];
            if (!isset($result[$uid])) {
                $result[$uid] = ['user_id'=>$uid,'name'=>$row['first_name'].' '.$row['last_name'],
                                 'student_id'=>$row['student_id'],'role'=>$row['role'],'days'=>[]];
            }
            $result[$uid]['days'][$row['day_of_week']][] = [
                'start_time'=>$row['start_time'],'end_time'=>$row['end_time'],'slot_number'=>$row['slot_number']
            ];
        }
        return $result;
    }
}
