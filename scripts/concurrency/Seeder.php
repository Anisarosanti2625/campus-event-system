<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Creates the temporary identities and event used by one test session.
 *
 * This is the only place that writes setup rows. Tickets are never inserted
 * here; they can only be created by the real HTTP claim endpoint.
 */
final class Seeder
{
    public function __construct(
        private readonly Database $database,
        private readonly TestSession $session,
        private readonly ?\Closure $logger = null
    ) {
    }

    /**
     * @param array{requests:int, quota:int} $config
     * @return array<string, mixed>
     */
    public function seed(array $config): array
    {
        $requests = (int) $config['requests'];
        $quota = (int) $config['quota'];

        if ($requests < 1 || $requests > TestSession::MAX_REQUESTS) {
            throw new RuntimeException(sprintf(
                'Jumlah permintaan harus antara 1 dan %d.',
                TestSession::MAX_REQUESTS
            ));
        }

        if ($quota < 1) {
            throw new RuntimeException('Kuota harus lebih besar dari 0.');
        }

        $passwordHash = password_hash($this->session->testPassword(), PASSWORD_DEFAULT);

        if (!is_string($passwordHash) || $passwordHash === '') {
            throw new RuntimeException('Hash password uji gagal dibuat.');
        }

        $this->assertNoCollisions($requests);

        $eventName = $this->session->eventName();
        $panitiaEmail = $this->session->panitiaEmail();
        $panitiaName = $this->session->panitiaName();
        $description = $this->session->eventDescription();
        $location = $this->session->eventLocation();

        $startsAt = (new DateTimeImmutable('tomorrow 09:00'))->setTime(9, 0);
        $endsAt = $startsAt->modify('+3 hours');

        $seeded = $this->database->transaction(function (PDO $pdo) use (
            $requests,
            $quota,
            $passwordHash,
            $eventName,
            $panitiaEmail,
            $panitiaName,
            $description,
            $location,
            $startsAt,
            $endsAt
        ): array {
            $insertPanitia = $pdo->prepare(
                "INSERT INTO users (nim, name, email, password_hash, role)
                 VALUES (NULL, :name, :email, :password_hash, 'panitia')"
            );
            $insertPanitia->execute([
                'name' => $panitiaName,
                'email' => $panitiaEmail,
                'password_hash' => $passwordHash,
            ]);
            $panitiaId = (int) $pdo->lastInsertId();

            $insertStudent = $pdo->prepare(
                "INSERT INTO users (nim, name, email, password_hash, role)
                 VALUES (:nim, :name, :email, :password_hash, 'mahasiswa')"
            );
            $students = [];

            for ($sequence = 1; $sequence <= $requests; $sequence++) {
                $nim = $this->session->studentNim($sequence);
                $email = $this->session->studentEmail($sequence);
                $name = $this->session->studentName($sequence);

                $insertStudent->execute([
                    'nim' => $nim,
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => $passwordHash,
                ]);

                $students[] = [
                    'id' => (int) $pdo->lastInsertId(),
                    'nim' => $nim,
                    'name' => $name,
                    'email' => $email,
                    'role' => 'mahasiswa',
                    'sequence' => $sequence,
                ];
            }

            $insertEvent = $pdo->prepare(
                'INSERT INTO events (created_by, name, description, location, starts_at, ends_at, quota, tickets_issued)
                 VALUES (:created_by, :name, :description, :location, :starts_at, :ends_at, :quota, 0)'
            );
            $insertEvent->execute([
                'created_by' => $panitiaId,
                'name' => $eventName,
                'description' => $description,
                'location' => $location,
                'starts_at' => $startsAt->format('Y-m-d H:i:s'),
                'ends_at' => $endsAt->format('Y-m-d H:i:s'),
                'quota' => $quota,
            ]);
            $eventId = (int) $pdo->lastInsertId();

            return [
                'panitia_id' => $panitiaId,
                'event_id' => $eventId,
                'students' => $students,
            ];
        });

        $manifest = [
            'status' => 'seeded',
            'seeded_at' => gmdate('c'),
            'config' => [
                'requests' => $requests,
                'quota' => $quota,
            ],
            'password_policy' => 'Password uji acak per sesi dan tidak disimpan di manifest/evidence.',
            'panitia' => [
                'id' => (int) $seeded['panitia_id'],
                'name' => $panitiaName,
                'email' => $panitiaEmail,
                'role' => 'panitia',
            ],
            'event' => [
                'id' => (int) $seeded['event_id'],
                'name' => $eventName,
                'description' => $description,
                'location' => $location,
                'starts_at' => $startsAt->format('Y-m-d H:i:s'),
                'ends_at' => $endsAt->format('Y-m-d H:i:s'),
                'quota' => $quota,
                'created_by' => (int) $seeded['panitia_id'],
            ],
            'students' => $seeded['students'],
        ];

        $this->session->put($manifest);
        $this->log(sprintf(
            'Seed selesai: %d mahasiswa, 1 panitia, event #%d (kuota %d).',
            count($seeded['students']),
            (int) $seeded['event_id'],
            $quota
        ));

        return $manifest;
    }

    private function assertNoCollisions(int $requests): void
    {
        $emailPrefix = $this->session->emailPrefix() . '%';
        $nimPrefix = $this->session->studentNimPrefix() . '%';

        $existingUsers = (int) $this->database->scalar(
            'SELECT COUNT(*) FROM users WHERE email LIKE :email_prefix OR nim LIKE :nim_prefix',
            ['email_prefix' => $emailPrefix, 'nim_prefix' => $nimPrefix]
        );

        $existingEvents = (int) $this->database->scalar(
            'SELECT COUNT(*) FROM events WHERE name = :name',
            ['name' => $this->session->eventName()]
        );

        if ($existingUsers > 0 || $existingEvents > 0) {
            throw new RuntimeException(sprintf(
                'Marker sesi sudah dipakai di database (users=%d, events=%d). Bersihkan sesi lama atau gunakan sesi baru.',
                $existingUsers,
                $existingEvents
            ));
        }

        $this->database->requireTables(['users', 'events', 'tickets']);
    }

    private function log(string $message): void
    {
        if ($this->logger instanceof \Closure) {
            ($this->logger)($message);
        }
    }
}
