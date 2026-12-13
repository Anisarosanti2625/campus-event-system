<?php

declare(strict_types=1);

namespace App\Core;

/**
 * REST API response with JSON encoding and header handling.
 */
final class Response
{
    /** @var array<string, string> */
    private array $headers = [];

    private function __construct(
        private string $body,
        private int $status = 200
    ) {
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $response = new self(
            (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $status
        );

        $response->header('Content-Type', 'application/json; charset=UTF-8');

        foreach ($headers as $name => $value) {
            $response->header((string) $name, (string) $value);
        }

        return $response;
    }

    /**
     * @param array<string, string> $errors
     */
    public static function error(
        string $message,
        int $status,
        array $errors = [],
        string $code = ''
    ): self {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($code !== '') {
            $payload['code'] = $code;
        }

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return self::json($payload, $status);
    }

    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        $response = new self($html, $status);
        $response->header('Content-Type', 'text/html; charset=UTF-8');

        foreach ($headers as $name => $value) {
            $response->header((string) $name, (string) $value);
        }

        return $response;
    }

    public static function noContent(int $status = 204): self
    {
        return new self('', $status);
    }

    /**
     * Raw body (for example an SVG or other file download).
     *
     * @param array<string, string> $headers
     */
    public static function raw(string $body, int $status = 200, array $headers = []): self
    {
        $response = new self($body, $status);

        foreach ($headers as $name => $value) {
            $response->header((string) $name, (string) $value);
        }

        return $response;
    }

    /**
     * Redirect response used by browser-facing (web) routes.
     */
    public static function redirect(string $url, int $status = 302): self
    {
        return (new self('', $status))->header('Location', $url);
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        if ($this->body !== '') {
            echo $this->body;
        }
    }
}
