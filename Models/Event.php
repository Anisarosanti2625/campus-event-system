<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Data access for the events table.
 */
final class Event extends Model
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function allForMahasiswa(string $search = ''): array
    {
        $sql = 'SELECT e.id, e.name, e.description, e.location, e.starts_at, e.ends_at,
                       e.quota,
                       COALESCE(tc.total, 0) AS tickets_issued,
                       (e.quota - COALESCE(tc.total, 0)) AS remaining,
                       u.name AS organizer_name
                FROM events e
                INNER JOIN users u ON u.id = e.created_by
                LEFT JOIN (
                    SELECT event_id, COUNT(*) AS total
                    FROM tickets
                    GROUP BY event_id
                ) tc ON tc.event_id = e.id';

        $params = [];

        if ($search !== '') {
            $sql .= ' WHERE e.name LIKE :search_name OR e.description LIKE :search_description OR e.location LIKE :search_location';
            $pattern = '%' . $search . '%';
            $params['search_name'] = $pattern;
            $params['search_description'] = $pattern;
            $params['search_location'] = $pattern;
        }

        $sql .= ' ORDER BY e.starts_at ASC, e.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForMahasiswa(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT e.id, e.name, e.description, e.location, e.starts_at, e.ends_at,
                    e.quota,
                    COALESCE(tc.total, 0) AS tickets_issued,
                    (e.quota - COALESCE(tc.total, 0)) AS remaining,
                    u.name AS organizer_name
             FROM events e
             INNER JOIN users u ON u.id = e.created_by
             LEFT JOIN (
                 SELECT event_id, COUNT(*) AS total
                 FROM tickets
                 GROUP BY event_id
             ) tc ON tc.event_id = e.id
             WHERE e.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allForPanitia(int $panitiaId, string $search = ''): array
    {
        $sql = 'SELECT e.id, e.created_by, e.name, e.description, e.location, e.starts_at, e.ends_at,
                       e.quota,
                       COALESCE(tc.total, 0) AS tickets_issued,
                       (e.quota - COALESCE(tc.total, 0)) AS remaining,
                       COALESCE(tc.checked_in, 0) AS checked_in_count
                FROM events e
                LEFT JOIN (
                    SELECT event_id,
                           COUNT(*) AS total,
                           SUM(CASE WHEN status = \'checked_in\' THEN 1 ELSE 0 END) AS checked_in
                    FROM tickets
                    GROUP BY event_id
                ) tc ON tc.event_id = e.id
                WHERE e.created_by = :created_by';

        $params = ['created_by' => $panitiaId];

        if ($search !== '') {
            $sql .= ' AND (e.name LIKE :search_name OR e.description LIKE :search_description OR e.location LIKE :search_location)';
            $pattern = '%' . $search . '%';
            $params['search_name'] = $pattern;
            $params['search_description'] = $pattern;
            $params['search_location'] = $pattern;
        }

        $sql .= ' ORDER BY e.starts_at DESC, e.id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForPanitia(int $eventId, int $panitiaId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT e.id, e.created_by, e.name, e.description, e.location, e.starts_at, e.ends_at,
                    e.quota,
                    COALESCE(tc.total, 0) AS tickets_issued,
                    (e.quota - COALESCE(tc.total, 0)) AS remaining,
                    COALESCE(tc.checked_in, 0) AS checked_in_count
             FROM events e
             LEFT JOIN (
                 SELECT event_id,
                        COUNT(*) AS total,
                        SUM(CASE WHEN status = \'checked_in\' THEN 1 ELSE 0 END) AS checked_in
                 FROM tickets
                 GROUP BY event_id
             ) tc ON tc.event_id = e.id
             WHERE e.id = :id AND e.created_by = :created_by
             LIMIT 1'
        );
        $stmt->execute(['id' => $eventId, 'created_by' => $panitiaId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function ticketCount(int $eventId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM tickets WHERE event_id = :event_id');
        $stmt->execute(['event_id' => $eventId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data, int $panitiaId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO events (created_by, name, description, location, starts_at, ends_at, quota, tickets_issued)
             VALUES (:created_by, :name, :description, :location, :starts_at, :ends_at, :quota, 0)'
        );

        $stmt->execute([
            'created_by' => $panitiaId,
            'name' => $data['name'],
            'description' => $data['description'],
            'location' => $data['location'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'quota' => $data['quota'],
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $eventId, int $panitiaId, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE events
             SET name = :name,
                 description = :description,
                 location = :location,
                 starts_at = :starts_at,
                 ends_at = :ends_at,
                 quota = :quota,
                 tickets_issued = (SELECT COUNT(*) FROM tickets WHERE event_id = :count_event_id)
             WHERE id = :id AND created_by = :created_by'
        );

        $stmt->execute([
            'name' => $data['name'],
            'description' => $data['description'],
            'location' => $data['location'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'quota' => $data['quota'],
            'count_event_id' => $eventId,
            'id' => $eventId,
            'created_by' => $panitiaId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @return array{deleted:bool,reason:string}
     */
    public function deleteForPanitia(int $eventId, int $panitiaId): array
    {
        $event = $this->findForPanitia($eventId, $panitiaId);
        if ($event === null) {
            return ['deleted' => false, 'reason' => 'NOT_FOUND'];
        }

        $issued = $this->ticketCount($eventId);
        if ($issued > 0) {
            return ['deleted' => false, 'reason' => 'HAS_TICKETS'];
        }

        $stmt = $this->db->prepare('DELETE FROM events WHERE id = :id AND created_by = :created_by');
        $stmt->execute(['id' => $eventId, 'created_by' => $panitiaId]);

        return ['deleted' => $stmt->rowCount() > 0, 'reason' => $stmt->rowCount() > 0 ? 'DELETED' : 'NOT_FOUND'];
    }

    /**
     * @return array<string, int>
     */
    public function dashboardStats(int $panitiaId): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_events,
                COALESCE(SUM(COALESCE(tc.total, 0)), 0) AS total_tickets,
                COALESCE(SUM(COALESCE(tc.checked_in, 0)), 0) AS total_checked_in,
                COALESCE(SUM(e.quota - COALESCE(tc.total, 0)), 0) AS remaining_quota
             FROM events e
             LEFT JOIN (
                 SELECT event_id,
                        COUNT(*) AS total,
                        SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END) AS checked_in
                 FROM tickets
                 GROUP BY event_id
             ) tc ON tc.event_id = e.id
             WHERE e.created_by = :created_by"
        );
        $stmt->execute(['created_by' => $panitiaId]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return ['total_events' => 0, 'total_tickets' => 0, 'total_checked_in' => 0, 'remaining_quota' => 0];
        }

        return [
            'total_events' => (int) ($row['total_events'] ?? 0),
            'total_tickets' => (int) ($row['total_tickets'] ?? 0),
            'total_checked_in' => (int) ($row['total_checked_in'] ?? 0),
            'remaining_quota' => (int) ($row['remaining_quota'] ?? 0),
        ];
    }
}
