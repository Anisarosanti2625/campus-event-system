<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

use JsonException;
use RuntimeException;

/**
 * One isolated concurrency-test session and its on-disk manifest.
 *
 * The manifest is deliberately stored before any seed rows are inserted so a
 * failed/interrupted run can still be cleaned up safely.
 */
final class TestSession
{
    public const MAX_REQUESTS = 100;
    public const ID_PATTERN = '/^ct-\d{8}-\d{6}-[a-f0-9]{6}$/';

    private string $root;
    private string $id;
    private string $manifestPath;
    private ?string $testPassword;

    /** @var array<string, mixed> */
    private array $manifest;

    /**
     * @param array<string, mixed> $manifest
     */
    private function __construct(string $root, string $id, array $manifest, ?string $testPassword = null)
    {
        $this->root = $root;
        $this->id = $id;
        $this->manifestPath = self::evidenceDirectory($root) . DIRECTORY_SEPARATOR . $id . '.json';
        $this->manifest = $manifest;
        $this->testPassword = $testPassword;
    }

    public static function evidenceDirectory(string $root): string
    {
        return rtrim($root, '\\/') . DIRECTORY_SEPARATOR . 'Storage' . DIRECTORY_SEPARATOR . 'concurrency-tests';
    }

    public static function ensureEvidenceDirectory(string $root): string
    {
        $directory = self::evidenceDirectory($root);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder evidence tidak dapat dibuat: ' . $directory);
        }

        if (!is_writable($directory)) {
            throw new RuntimeException('Folder evidence tidak dapat ditulis: ' . $directory);
        }

        return $directory;
    }

    /**
     * @param array<string, mixed> $initial
     */
    public static function create(string $root, array $initial = []): self
    {
        self::ensureEvidenceDirectory($root);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $id = 'ct-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));

            $manifestPath = self::evidenceDirectory($root) . DIRECTORY_SEPARATOR . $id . '.json';
            if (!is_file($manifestPath) && !is_file($manifestPath . '.bak')) {
                $now = gmdate('c');
                $manifest = array_merge([
                    'schema_version' => 1,
                    'session_id' => $id,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'status' => 'created',
                    'root' => $root,
                    'evidence_directory' => self::evidenceDirectory($root),
                ], $initial);

                $testPassword = 'Ct9!' . bin2hex(random_bytes(16));
                $session = new self($root, $id, $manifest, $testPassword);
                $session->save();

                return $session;
            }
        }

        throw new RuntimeException('Gagal membuat ID sesi pengujian yang unik.');
    }

    public static function load(string $root, string $id): self
    {
        self::assertValidId($id);
        $path = self::evidenceDirectory($root) . DIRECTORY_SEPARATOR . $id . '.json';

        $decoded = self::readManifest($path);
        if (!self::manifestMatchesId($decoded, $id)) {
            $backupPath = $path . '.bak';
            $backup = self::readManifest($backupPath);

            if (!self::manifestMatchesId($backup, $id)) {
                throw new RuntimeException('Manifest sesi tidak ditemukan atau rusak: ' . $id);
            }

            if (!@copy($backupPath, $path)) {
                throw new RuntimeException('Manifest sesi cadangan tidak dapat dipulihkan: ' . $id);
            }

            $decoded = $backup;
        }

        /** @var array<string, mixed> $decoded */
        return new self($root, $id, $decoded);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(string $root): array
    {
        $directory = self::evidenceDirectory($root);

        if (!is_dir($directory)) {
            return [];
        }

        $sessions = [];
        $files = array_merge(
            glob($directory . DIRECTORY_SEPARATOR . 'ct-*.json') ?: [],
            glob($directory . DIRECTORY_SEPARATOR . 'ct-*.json.bak') ?: []
        );
        $manifests = [];

        foreach ($files as $file) {
            $base = basename($file);

            if (preg_match('/^(ct-\d{8}-\d{6}-[a-f0-9]{6})\.json(?:\.bak)?$/', $base, $matches) !== 1) {
                continue;
            }

            $id = $matches[1];
            $isBackup = str_ends_with($base, '.json.bak');
            if (!isset($manifests[$id]) || !$isBackup) {
                $manifests[$id] = $file;
            }
        }

        foreach ($manifests as $id => $file) {
            $decoded = self::readManifest($file);
            if (self::manifestMatchesId($decoded, $id)) {
                $sessions[] = $decoded;
            }
        }

        usort($sessions, static function (array $left, array $right): int {
            return strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
        });

        return $sessions;
    }

    public static function assertValidId(string $id): void
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new RuntimeException('ID sesi tidak valid: ' . $id);
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function manifestPath(): string
    {
        return $this->manifestPath;
    }

    /**
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        return $this->manifest;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->manifest[$key] ?? $default;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function put(array $values): array
    {
        $this->manifest = array_merge($this->manifest, $values);
        $this->save();

        return $this->manifest;
    }

    public function save(): void
    {
        $this->manifest['updated_at'] = gmdate('c');
        $json = json_encode(
            $this->manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        $temporary = $this->manifestPath . '.tmp';
        $written = file_put_contents($temporary, $json . "\n", LOCK_EX);

        if ($written === false) {
            throw new RuntimeException('Manifest sesi tidak dapat ditulis: ' . $this->manifestPath);
        }

        $backup = $this->manifestPath . '.bak';
        if (is_file($backup)) {
            if (!is_file($this->manifestPath)) {
                if (!@copy($backup, $this->manifestPath)) {
                    throw new RuntimeException('Manifest sesi cadangan tidak dapat dipulihkan: ' . $this->manifestPath);
                }
            }

            if (!@unlink($backup)) {
                throw new RuntimeException('Manifest sesi cadangan tidak dapat dibersihkan: ' . $backup);
            }
        }

        if (!@rename($temporary, $this->manifestPath)) {
            if (!is_file($this->manifestPath) || !@copy($this->manifestPath, $backup)) {
                throw new RuntimeException('Manifest baru gagal dipindahkan; manifest lama tetap dipertahankan.');
            }

            if (!@unlink($this->manifestPath)) {
                throw new RuntimeException('Manifest lama tidak dapat diganti; salinan cadangan tetap tersedia.');
            }

            if (!@rename($temporary, $this->manifestPath)) {
                if (!@copy($backup, $this->manifestPath)) {
                    throw new RuntimeException('Manifest baru gagal dan pemulihan gagal; gunakan file cadangan: ' . $backup);
                }

                @unlink($temporary);
                throw new RuntimeException('Manifest baru gagal dipindahkan; manifest sebelumnya dipulihkan.');
            }

            @unlink($backup);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function writeJsonEvidence(string $suffix, array $payload): string
    {
        $path = $this->evidencePath($suffix);
        $json = json_encode(
            $payload,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        if (file_put_contents($path, $json . "\n", LOCK_EX) === false) {
            throw new RuntimeException('Evidence tidak dapat ditulis: ' . $path);
        }

        return $path;
    }

    public function writeTextEvidence(string $suffix, string $contents): string
    {
        $path = $this->evidencePath($suffix);

        if (file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Evidence tidak dapat ditulis: ' . $path);
        }

        return $path;
    }

    public function evidencePath(string $suffix): string
    {
        if ($suffix === '' || str_contains($suffix, '..') || str_contains($suffix, '/') || str_contains($suffix, '\\')) {
            throw new RuntimeException('Nama file evidence tidak valid.');
        }

        return self::evidenceDirectory($this->root) . DIRECTORY_SEPARATOR . $this->id . '-' . $suffix;
    }

    public function testPassword(): string
    {
        if ($this->testPassword === null) {
            throw new RuntimeException('Password hanya tersedia selama proses yang membuat sesi.');
        }

        return $this->testPassword;
    }

    public function marker(): string
    {
        return '[CT:' . $this->id . ']';
    }

    public function eventName(): string
    {
        return $this->marker() . ' Event Uji Konkurensi';
    }

    public function eventDescription(): string
    {
        return 'Event khusus pengujian konkurensi sesi ' . $this->id
            . '. Data ini dibuat otomatis oleh CLI dan aman dibersihkan per sesi.';
    }

    public function eventLocation(): string
    {
        return 'Lab Uji Konkurensi ' . $this->id;
    }

    public function emailPrefix(): string
    {
        return 'ct+' . $this->id . '.';
    }

    public function panitiaEmail(): string
    {
        return $this->emailPrefix() . 'panitia@example.test';
    }

    public function panitiaName(): string
    {
        return 'Panitia Uji ' . $this->id;
    }

    public function studentEmail(int $sequence): string
    {
        return $this->emailPrefix() . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT) . '@example.test';
    }

    public function studentName(int $sequence): string
    {
        return 'Mahasiswa Uji ' . $this->id . ' #' . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    public function studentNim(int $sequence): string
    {
        return $this->studentNimPrefix() . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    public function studentNimPrefix(): string
    {
        return 'CT' . strtoupper(substr(hash('sha256', $this->id), 0, 6));
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function readManifest(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed>|null $manifest
     */
    private static function manifestMatchesId(?array $manifest, string $id): bool
    {
        return is_array($manifest) && ($manifest['session_id'] ?? '') === $id;
    }
}
