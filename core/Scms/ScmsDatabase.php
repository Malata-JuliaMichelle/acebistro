<?php

declare(strict_types=1);

namespace Gfh\Core\Scms;

use Gfh\Core\App;
use Gfh\Core\Config\Config;
use Gfh\Core\Database\ConnectionString;
use Gfh\Core\Database\Database;
use Gfh\Core\Database\MigrationSet;
use Gfh\Core\Http\HttpException;

/**
 * Manages the PostgreSQL PDO connection for the Ace Bistro SCMS module.
 * Uses the GFH platform's ConnectionString and Database classes exclusively.
 * Web requests never run DDL or seed data; schema changes run via bin/migrate.php.
 * Never falls back to SQLite, MySQL, or any local file; connection failures raise HTTP 503.
 */
final class ScmsDatabase
{
    private static ?\PDO $testPdo = null;

    private readonly Config $config;
    private ?\PDO $pdo = null;
    private ?\PDO $migratorPdo = null;

    public function __construct(
        App|Config $context,
        private readonly ?\PDO $overridePdo = null,
    ) {
        $this->config = $context instanceof App ? $context->config() : $context;

        if ($this->overridePdo !== null) {
            self::assertPostgresPdo($this->overridePdo);
        }
    }

    public static function migrationSet(string $rootPath): MigrationSet
    {
        return new MigrationSet('scms', rtrim($rootPath, '/\\') . '/database/scms/migrations');
    }

    /** Binds all ScmsDatabase instances (such as inside App::handle) to an active test transaction PDO. */
    public static function useTestPdo(?\PDO $pdo): void
    {
        if ($pdo !== null) {
            self::assertPostgresPdo($pdo);
        }
        self::$testPdo = $pdo;
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function pdo(): \PDO
    {
        if ($this->overridePdo !== null) {
            return $this->overridePdo;
        }

        if (self::$testPdo !== null) {
            return self::$testPdo;
        }

        return $this->pdo ??= $this->connect(false);
    }

    /** Dedicated connection using migrator credentials for bin/migrate.php, bin/seed.php, and bin/create-user.php. */
    public function migratorPdo(): \PDO
    {
        if ($this->overridePdo !== null) {
            return $this->overridePdo;
        }

        if (self::$testPdo !== null) {
            return self::$testPdo;
        }

        return $this->migratorPdo ??= $this->connect(true);
    }

    /**
     * Executes $work in a database transaction (or savepoint when nested), retrying up to $maxRetries times
     * on PostgreSQL serialization failures (SQLSTATE 40001) or deadlocks (SQLSTATE 40P01).
     *
     * @template T
     * @param callable(\PDO): T $work
     * @return T
     */
    public function transaction(callable $work, int $maxRetries = 3): mixed
    {
        $pdo = $this->pdo();
        $retries = 0;

        while (true) {
            try {
                return Database::transaction($pdo, $work);
            } catch (\PDOException $exception) {
                if ($retries >= $maxRetries || !self::isRetryableConcurrencyError($exception)) {
                    throw $exception;
                }
                $retries++;
                usleep(random_int(5000, 20000) * $retries);
            }
        }
    }

    public static function isRetryableConcurrencyError(\PDOException $exception): bool
    {
        $sqlState = is_array($exception->errorInfo) && isset($exception->errorInfo[0])
            ? (string) $exception->errorInfo[0]
            : (string) $exception->getCode();

        return in_array($sqlState, ['40001', '40P01'], true);
    }

    public function connectionString(bool $migrator = false): ConnectionString
    {
        if ($migrator) {
            $migUrl = trim($this->config->string('SCMS_DB_MIGRATOR_URL'));
            if ($migUrl !== '') {
                return ConnectionString::parse($migUrl);
            }
        }

        $url = trim($this->config->string('SCMS_DB_URL'));
        if ($url !== '') {
            return ConnectionString::parse($url);
        }

        $host = $this->config->string('SCMS_DB_HOST', $this->config->string('CORE_DB_HOST', '127.0.0.1'));
        $port = $this->config->int('SCMS_DB_PORT', $this->config->int('CORE_DB_PORT', 5432));
        $database = $this->config->string('SCMS_DB_NAME', 'ace_bistro_scms');
        $sslMode = $this->config->string('SCMS_DB_SSLMODE', $this->config->string('CORE_DB_SSLMODE', 'prefer'));

        $user = '';
        $password = '';
        if ($migrator) {
            $user = $this->config->string('SCMS_DB_MIGRATOR_USER', $this->config->string('CORE_DB_MIGRATOR_USER'));
            $password = $this->config->string('SCMS_DB_MIGRATOR_PASSWORD', $this->config->string('CORE_DB_MIGRATOR_PASSWORD'));
        }

        if ($user === '') {
            $user = $this->config->string('SCMS_DB_USER', $this->config->string('CORE_DB_USER'));
            $password = $this->config->string('SCMS_DB_PASSWORD', $this->config->string('CORE_DB_PASSWORD'));
        }

        return ConnectionString::fromParts($host, $port, $database, $user, $password, $sslMode);
    }

    private function connect(bool $migrator): \PDO
    {
        try {
            $connection = $this->connectionString($migrator);
            return Database::connect($connection, 'public', false, $migrator ? 'scms-migrator' : 'scms-web');
        } catch (\Throwable $exception) {
            throw new HttpException(
                503,
                'service_unavailable',
                'The database is temporarily unavailable. Please try again in a moment.',
                [],
                ['Retry-After' => '30'],
                $exception,
            );
        }
    }

    private static function assertPostgresPdo(\PDO $pdo): void
    {
        $driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver !== 'pgsql') {
            throw new \InvalidArgumentException(sprintf('PostgreSQL is the only supported database; got "%s".', $driver));
        }
    }
}
