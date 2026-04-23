<?php
// models/Event.php
require_once __DIR__ . '/../config/database.php';

class Event {
    private PDO $db;
    public function __construct() { $this->db = getDB(); }

    public function create(array $data): bool {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO events (title, description, event_date, start_time, late_threshold_time,
                                     end_time, timeout_deadline, is_mandatory, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            return $stmt->execute([
                $data['title'],
                $data['description'] ?? '',
                $data['event_date'],
                $data['start_time'],
                $data['late_threshold_time'],
                $data['end_time']         ?? null,
                $data['timeout_deadline'] ?? null,
                isset($data['is_mandatory']) ? (int)$data['is_mandatory'] : 1,
                $data['created_by'],
            ]);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'end_time') !== false || strpos($e->getMessage(), 'timeout_deadline') !== false) {
                $stmt = $this->db->prepare(
                    "INSERT INTO events (title, description, event_date, start_time, late_threshold_time,
                                         is_mandatory, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                return $stmt->execute([
                    $data['title'],
                    $data['description'] ?? '',
                    $data['event_date'],
                    $data['start_time'],
                    $data['late_threshold_time'],
                    isset($data['is_mandatory']) ? (int)$data['is_mandatory'] : 1,
                    $data['created_by'],
                ]);
            }
            throw $e;
        }
    }

    public function update(int $id, array $data): bool {
        try {
            $stmt = $this->db->prepare(
                "UPDATE events SET title=?, description=?, event_date=?, start_time=?,
                 late_threshold_time=?, end_time=?, timeout_deadline=?, is_mandatory=?
                 WHERE id=?"
            );
            return $stmt->execute([
                $data['title'],
                $data['description'] ?? '',
                $data['event_date'],
                $data['start_time'],
                $data['late_threshold_time'],
                $data['end_time']         ?? null,
                $data['timeout_deadline'] ?? null,
                isset($data['is_mandatory']) ? (int)$data['is_mandatory'] : 1,
                $id,
            ]);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'end_time') !== false || strpos($e->getMessage(), 'timeout_deadline') !== false) {
                $stmt = $this->db->prepare(
                    "UPDATE events SET title=?, description=?, event_date=?, start_time=?,
                     late_threshold_time=?, is_mandatory=?
                     WHERE id=?"
                );
                return $stmt->execute([
                    $data['title'],
                    $data['description'] ?? '',
                    $data['event_date'],
                    $data['start_time'],
                    $data['late_threshold_time'],
                    isset($data['is_mandatory']) ? (int)$data['is_mandatory'] : 1,
                    $id,
                ]);
            }
            throw $e;
        }
    }

    /**
     * Set or update the timeout_deadline for an event by adding $bufferMinutes to its end_time.
     */
    public function setTimeoutDeadline(int $eventId, int $bufferMinutes): bool {
        $ev = $this->findById($eventId);
        if (!$ev || !$ev['end_time']) return false;
        $deadline = date('H:i:s', strtotime($ev['end_time']) + $bufferMinutes * 60);
        $stmt = $this->db->prepare("UPDATE events SET timeout_deadline=? WHERE id=?");
        return $stmt->execute([$deadline, $eventId]);
    }

    public function getAll(): array {
        $stmt = $this->db->prepare(
            "SELECT e.*, u.first_name, u.last_name FROM events e
             JOIN users u ON e.created_by = u.id ORDER BY e.event_date DESC, e.start_time DESC"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM events WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function getTodayEvents(): array {
        $stmt = $this->db->prepare(
            "SELECT * FROM events WHERE event_date = CURDATE() ORDER BY start_time"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function delete(int $id): bool {
        $stmt = $this->db->prepare("DELETE FROM events WHERE id = ?");
        return $stmt->execute([$id]);
    }
}
