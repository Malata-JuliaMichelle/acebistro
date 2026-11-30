<?php

declare(strict_types=1);

// Front controller. Every request that is not a real file inside public/ ends up here.
// When running under PHP's built-in development server (cli-server) with a router script,
// return false for existing static files inside public/ so PHP serves CSS, JS, fonts and images directly.
if (PHP_SAPI === 'cli-server') {
    $urlPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($urlPath) && $urlPath !== '/' && $urlPath !== '/index.php') {
        $file = __DIR__ . $urlPath;
        if (is_file($file)) {
            return false;
        }
    }
}

// Keep this file free of PHP 8 syntax so the version check below can run on older PHP.

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "GFH needs PHP 8.2 or newer.\n";
    exit(1);
}

$app = require dirname(__DIR__) . '/core/bootstrap.php';
$app->run();
