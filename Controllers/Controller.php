<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Base controller helpers shared by Web/API controllers.
 */
abstract class Controller
{
    protected function success(mixed $data = null, string $message = '', int $status = 200): Response
    {
        $payload = ['success' => true];

        if ($message !== '') {
            $payload['message'] = $message;
        }

        if ($data !== null) {
            $payload['data'] = $data;
        }

        return Response::json($payload, $status);
    }

    /**
     * @param array<string, string> $errors
     */
    protected function fail(
        string $message,
        int $status,
        array $errors = [],
        string $code = ''
    ): Response {
        return Response::error($message, $status, $errors, $code);
    }

    /**
     * Render a Client Application view inside the main layout.
     *
     * @param array<string, mixed> $data
     */
    protected function view(string $view, array $data = [], int $status = 200): Response
    {
        $viewPath = dirname(__DIR__) . '/Views/pages/' . str_replace(['..', '\\'], ['', '/'], $view) . '.php';
        $layoutPath = dirname(__DIR__) . '/Views/layouts/main.php';

        if (!is_file($viewPath)) {
            return Response::error('Halaman tidak ditemukan.', 404, [], 'VIEW_NOT_FOUND');
        }

        $data['appName'] = $data['appName'] ?? 'Campus Event System';
        $data['baseUrl'] = $data['baseUrl'] ?? $this->baseUrl();
        $data['currentPath'] = $data['currentPath'] ?? '/';
        $data['currentUser'] = $data['currentUser'] ?? Auth::user();

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewPath;
        $content = (string) ob_get_clean();

        ob_start();
        require $layoutPath;
        $html = (string) ob_get_clean();

        return Response::html($html, $status);
    }

    protected function baseUrl(): string
    {
        $config = require dirname(__DIR__) . '/Config/app.php';
        $baseUrl = (string) ($config['base_url'] ?? '');

        return rtrim($baseUrl, '/');
    }

    /**
     * @param array<string, mixed> $user
     */
    protected function dashboardUrlFor(array $user): string
    {
        $role = strtolower((string) ($user['role'] ?? ''));

        return $this->baseUrl() . ($role === 'panitia' ? '/panitia/dashboard' : '/mahasiswa/dashboard');
    }
}
