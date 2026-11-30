<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/core/Autoloader.php';

$autoloader = new Gfh\Core\Autoloader();
$autoloader->addNamespace('Gfh\\Core', dirname(__DIR__, 2) . '/core');
$autoloader->register();

date_default_timezone_set(Gfh\Core\Config\Config::TIMEZONE);

$scmsUrl = (string) ($argv[1] ?? '');
$ingredientId = (string) ($argv[2] ?? '');
$qtyUsed = (string) ($argv[3] ?? '');
$startAt = (float) ($argv[4] ?? 0.0);

$app = Gfh\Core\App::boot(dirname(__DIR__, 2));
$conn = Gfh\Core\Database\ConnectionString::parse($scmsUrl);
if (!str_ends_with($conn->database, '_test')) {
    fwrite(STDERR, "Refusing non-_test database.\n");
    exit(2);
}

$pdo = Gfh\Core\Database\Database::connect($conn, 'public', false, 'scms-concurrency-worker');
$backendPid = (int) $pdo->query('SELECT pg_backend_pid()')->fetchColumn();
$service = new Gfh\Core\Scms\ScmsService(new Gfh\Core\Scms\ScmsDatabase($app, $pdo));

while (microtime(true) < $startAt) {
    usleep(500);
}

$result = $service->stockDeduction(
    ['user_id' => 'USR-05', 'role' => 'inventory'],
    [
        'ingredient_id' => $ingredientId,
        'quantity_used' => $qtyUsed,
        'reason' => 'Concurrent deduction test',
        'note' => '',
    ],
    false,
);

echo json_encode([
    'backend_pid' => $backendPid,
    'ok' => $result['ok'],
    'message' => $result['message'],
], JSON_THROW_ON_ERROR) . PHP_EOL;
