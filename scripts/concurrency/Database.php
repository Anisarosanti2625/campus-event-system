<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Read/write access for the application database used by the CLI.
 *
 * The CLI is intentionally allowed to write only the temporary seed rows it
 * creates itself (users/events) and tickets issued by the real HTTP claim
 * endpoint. All cleanup is scoped to a session manifest.
 */
final class Database
{
    private PDO $pdo;

    /** @var array<string, mixed> */
    private array $config;

    public function __construct(array $config)
    {
        foreach (['host', 'port', 'database', 'username'] as $key) {
            if (!array_key_exists($key, $config)) {
                throw new RuntimeException('Konfigurasi database tidak lengkap: ' . $key);
            }
        }

        $driver = (string) ($config['driver'] ?? 'mysql');

        if (!in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Driver database tidak didukung: ' . $driver);
        }

        $name = (string) $config['database'];

        if ($name === '' || in_array($name, ['information_schema', 'mysql', 'performance_schema', 'sys'], true)) {
            throw new RuntimeException('Nama database tidak valid untuk pengujian: ' . $name);
        }

        $this->config = $config;
        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=%s',
            $driver,
            (string) $config['host'],
            (int) $config['port'],
            $name,
            (string) ($config['charset'] ?? 'utf8mb4')
        );

        $this->pdo = new PDO(
            $dsn,
            (string) $config['username'],
            (string) ($config['password'] ?? ''),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::ATTR_TIMEOUT => 10,
            ]
        );
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function name(): string
    {
        return (string) $this->config['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        $tables = $this->tableNames();
        $counts = [];

        foreach (['users', 'events', 'tickets', 'students', 'student_activations', 'registration_otps'] as $table) {
            if (!in_array($table, $tables, true)) {
                continue;
            }

            $counts[$table] = (int) $this->pdo
                ->query('SELECT COUNT(*) FROM `' . $table . '`')
                ->fetchColumn();
        }

        return $counts;
    }

    /**
     * @return array<int, string>
     */
    public function tableNames(): array
    {
        $tables = [];
        $stmt = $this->pdo->query('SHOW TABLES');

        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
            $tables[] = (string) $row[0];
        }

        sort($tables);

        return $tables;
    }

    public function tableExists(string $table): bool
    {
        return in_array($table, $this->tableNames(), true);
    }

    public function requireTables(array $tables): void
    {
        $existing = $this->tableNames();
        $missing = array_values(array_diff($tables, $existing));

        if ($missing !== []) {
            throw new RuntimeException('Tabel database tidak lengkap: ' . implode(', ', $missing));
        }
    }

    public function scalar(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function transaction(callable $callback): array
    {
        $this->pdo->beginTransaction();

        try {
            $result = $callback($this->pdo);
            $this->pdo->commit();

            return is_array($result) ? $result : [];
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }

    public function version(): string
    {
        return (string) $this->pdo->query('SELECT VERSION()')->fetchColumn();
    }

    public function maxConnections(): int
    {
        $row = $this->pdo->query("SHOW VARIABLES LIKE 'max_connections'")->fetch();

        return is_array($row) ? (int) ($row['Value'] ?? 0) : 0;
    }

    /**
     * @param array<string, mixed> $baseline
     * @param array<string, int> $after
     * @return array{restored: bool, differences: array<string, array{before: int, after: int}>}
     */
    public static function compareCounts(array $baseline, array $after): array
    {
        $differences = [];

        foreach ($baseline as $table => $before) {
            if (!is_int($before)) {
                continue;
            }

            $actual = (int) ($after[$table] ?? 0);

            if ($actual !== $before) {
                $differences[$table] = ['before' => $before, 'after' => $actual];
            }
        }

        return [
            'restored' => $differences === [],
            'differences' => $differences,
        ];
    }
}
