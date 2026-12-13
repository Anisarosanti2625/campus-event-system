<?php

declare(strict_types=1);

$root = dirname(__DIR__);

require_once $root . DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR . 'autoload.php';

$vendorAutoload = $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}

spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'CampusEvent\\Concurrency\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = $root . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR
        . 'concurrency' . DIRECTORY_SEPARATOR
        . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

try {
    exit((new CampusEvent\Concurrency\Cli($root))->run(array_slice($argv, 1)));
} catch (Throwable $exception) {
    fwrite(STDERR, '[error] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
