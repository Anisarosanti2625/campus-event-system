<?php

declare(strict_types=1);

namespace App\Core;

/**
 * HTTP request abstraction for the REST API layer.
 */
final class Request
{
    /** @var array<string, mixed> */
    private array $attributes = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, mixed> $server
     */
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $body = [],
        private array $headers = [],
        private array $server = []
    ) {
        $this->method = strtoupper($this->method);
        $this->path = self::normalizePath($this->path);
        $this->headers = array_change_key_case($this->headers, CASE_LOWER);
    }

    public static function fromGlobals(): self
    {
        $server = $_SERVER;
        $method = (string) ($server['REQUEST_METHOD'] ?? 'GET');
        $path = self::resolvePath($server);
        $headers = self::collectHeaders($server);
        $query = $_GET;
        $body = $_POST;

        $contentType = strtolower(trim(explode(';', $headers['content-type'] ?? '')[0]));

        if ($contentType === 'application/json') {
            $raw = file_get_contents('php://input');
            $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        return new self($method, $path, $query, $body, $headers, $server);
    }

    public static function create(
        string $method,
        string $path,
        array $body = [],
        array $query = [],
        array $headers = []
    ): self {
        return new self($method, $path, $query, $body, $headers);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isSafeMethod(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->body)) {
            return $this->body[$key];
        }

        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }

        return $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->body) || array_key_exists($key, $this->query);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $value = $this->headers[strtolower($name)] ?? $default;

        return is_string($value) ? $value : $default;
    }

    public function ip(): string
    {
        $ip = $this->server['REMOTE_ADDR'] ?? '';

        return is_string($ip) ? $ip : '';
    }

    /**
     * Detects an HTTPS request, including reverse-proxy forwarding headers.
     */
    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? '';

        if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
            return true;
        }

        if ((string) ($this->server['SERVER_PORT'] ?? '') === '443') {
            return true;
        }

        $forwardedProto = $this->header('x-forwarded-proto');

        if (is_string($forwardedProto) && $forwardedProto !== '') {
            $first = strtolower(trim(explode(',', $forwardedProto)[0]));

            return $first === 'https';
        }

        return false;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    /**
     * @param array<string, mixed> $server
     */
    private static function resolvePath(array $server): string
    {
        $uri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';

        $scriptName = (string) ($server['SCRIPT_NAME'] ?? '');
        $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

        if ($basePath !== '' && $basePath !== '/' && $basePath !== '.') {
            $projectBase = rtrim(str_replace('/Public', '', $basePath), '/');
            $prefixes = array_values(array_unique(array_filter([$basePath, $projectBase])));

            foreach ($prefixes as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    $path = substr($path, strlen($prefix));
                    break;
                }
            }
        }

        return self::normalizePath($path);
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function collectHeaders(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (!is_string($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            }
        }

        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $key => $name) {
            if (isset($server[$key]) && is_string($server[$key])) {
                $headers[$name] = $server[$key];
            }
        }

        return $headers;
    }

    private static function normalizePath(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
