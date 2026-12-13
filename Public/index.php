<?php

declare(strict_types=1);

/**
 * Campus Event System - Front Controller
 *
 * Entry point for the Client Application. Bootstraps configuration, error
 * handling, session, database and the REST API router.
 */

require_once __DIR__ . '/../Core/autoload.php';

use App\Core\App;
use App\Core\Env;
use App\Core\ErrorHandler;

$vendorAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}

Env::load(dirname(__DIR__) . '/.env');

$appConfig = require __DIR__ . '/../Config/app.php';
$databaseConfig = require __DIR__ . '/../Config/database.php';
$authConfig = require __DIR__ . '/../Config/auth.php';

ErrorHandler::register(
    (bool) ($appConfig['debug'] ?? false),
    __DIR__ . '/../Storage/logs/app.log'
);

$app = new App($appConfig, $databaseConfig, $authConfig);
$app->run();
