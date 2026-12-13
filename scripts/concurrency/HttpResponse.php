<?php

declare(strict_types=1);

namespace CampusEvent\Concurrency;

/**
 * Immutable HTTP response used by the concurrency CLI.
 */
final class HttpResponse
{
    /**
     * @param array<string, array<int, string>> $headers
     * @param array<int, string> $cookies
     * @param array<string, mixed>|null $json
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers,
        public readonly array $cookies,
        public readonly ?array $json,
        public readonly string $error = '',
        public readonly float $elapsedMs = 0.0
    ) {
    }

    public function header(string $name): ?string
    {
        $values = $this->headers[strtolower($name)] ?? [];
        $value = $values[0] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Returns a "name=value" cookie pair from Set-Cookie, if present.
     */
    public function cookie(string $name): ?string
    {
        foreach (array_reverse($this->cookies) as $raw) {
            if (preg_match('/^' . preg_quote($name, '/') . '=([^;]*)/i', trim($raw), $matches) === 1) {
                if ($matches[1] !== '') {
                    return $name . '=' . $matches[1];
                }
            }
        }

        return null;
    }

    public function isJson(): bool
    {
        return $this->json !== null;
    }

    public function success(): bool
    {
        return $this->status === 200
            && is_array($this->json)
            && ($this->json['success'] ?? false) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $data = $this->json['data'] ?? null;

        return is_array($data) ? $data : [];
    }

    public function code(): string
    {
        $code = $this->json['code'] ?? '';

        return is_string($code) ? $code : '';
    }
}
