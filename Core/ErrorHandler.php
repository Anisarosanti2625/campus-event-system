<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Converts PHP errors/exceptions into JSON responses and writes them to a log.
 */
final class ErrorHandler
{
    private static bool $debug = false;
    private static string $logFile = '';

    public static function register(bool $debug, string $logFile): void
    {
        self::$debug = $debug;
        self::$logFile = $logFile;

        ini_set('display_errors', '0');
        ini_set('log_errors', '0');
        error_reporting(E_ALL);

        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    public static function handleError(int $severity, string $message, string $file, int $line): bool
    {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    public static function handleException(Throwable $exception): void
    {
        self::render($exception);
    }

    public static function handleShutdown(): void
    {
        $error = error_get_last();

        if ($error === null) {
            return;
        }

        $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];

        if (!in_array($error['type'], $fatalTypes, true)) {
            return;
        }

        self::render(new ErrorException(
            $error['message'],
            0,
            $error['type'],
            $error['file'],
            $error['line']
        ));
    }

    public static function render(Throwable $exception): void
    {
        self::log($exception);

        if (headers_sent()) {
            return;
        }

        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');

        $payload = [
            'success' => false,
            'message' => 'Terjadi kesalahan pada server.',
            'code' => 'INTERNAL_SERVER_ERROR',
        ];

        if (self::$debug) {
            $payload['debug'] = [
                'type' => $exception::class,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ];
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function log(Throwable $exception): void
    {
        if (self::$logFile === '') {
            return;
        }

        $directory = dirname(self::$logFile);

        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }

        $entry = sprintf(
            "[%s] %s: %s in %s:%d\n%s\n\n",
            date('Y-m-d H:i:s'),
            $exception::class,
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        );

        @file_put_contents(self::$logFile, $entry, FILE_APPEND | LOCK_EX);
    }
}
