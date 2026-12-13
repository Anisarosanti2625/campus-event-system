<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Small file-backed fixed-window rate limiter.
 *
 * Used for registration endpoints where a database-backed limiter would add
 * unnecessary coupling. Each key is hashed before it touches the filesystem so
 * raw IP addresses / NIMs are not written to disk. Storage errors fail open so
 * a broken cache directory cannot take the whole registration flow down.
 */
final class RateLimiter
{
    /**
     * Records one attempt and reports whether it is allowed.
     *
     * @return array{allowed: bool, retry_after: int, remaining: int}
     */
    public static function attempt(
        string $key,
        int $maxAttempts,
        int $windowSeconds,
        ?string $storageDir = null
    ): array {
        $maxAttempts = max(1, $maxAttempts);
        $windowSeconds = max(1, $windowSeconds);

        $directory = $storageDir ?? dirname(__DIR__) . DIRECTORY_SEPARATOR
            . 'Storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'ratelimit';

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return self::failOpen($maxAttempts);
        }

        $path = $directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
        $handle = @fopen($path, 'c+');

        if ($handle === false) {
            return self::failOpen($maxAttempts);
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return self::failOpen($maxAttempts);
            }

            $contents = stream_get_contents($handle);
            $now = time();
            $data = is_string($contents) && $contents !== ''
                ? json_decode($contents, true)
                : null;

            if (
                !is_array($data)
                || !isset($data['count'], $data['reset_at'])
                || (int) $data['reset_at'] <= $now
            ) {
                $data = ['count' => 0, 'reset_at' => $now + $windowSeconds];
            }

            $count = (int) $data['count'];
            $resetAt = (int) $data['reset_at'];

            if ($count >= $maxAttempts) {
                return [
                    'allowed' => false,
                    'retry_after' => max(1, $resetAt - $now),
                    'remaining' => 0,
                ];
            }

            $count++;
            $payload = (string) json_encode(['count' => $count, 'reset_at' => $resetAt]);

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, $payload);
            fflush($handle);

            return [
                'allowed' => true,
                'retry_after' => 0,
                'remaining' => max(0, $maxAttempts - $count),
            ];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Clears a single bucket, for example after a successful login.
     */
    public static function reset(string $key, ?string $storageDir = null): void
    {
        $directory = $storageDir ?? dirname(__DIR__) . DIRECTORY_SEPARATOR
            . 'Storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'ratelimit';
        $path = $directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return array{allowed: bool, retry_after: int, remaining: int}
     */
    private static function failOpen(int $maxAttempts): array
    {
        return [
            'allowed' => true,
            'retry_after' => 0,
            'remaining' => $maxAttempts,
        ];
    }
}
