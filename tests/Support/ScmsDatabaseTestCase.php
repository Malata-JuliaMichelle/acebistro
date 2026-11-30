<?php

declare(strict_types=1);

namespace Gfh\Tests\Support;

use Gfh\Core\App;
use Gfh\Core\Auth\Csrf;
use Gfh\Core\Auth\Session;
use Gfh\Core\Config\Config;
use Gfh\Core\Database\ConnectionString;
use Gfh\Core\Database\Database;
use Gfh\Core\Database\Migrator;
use Gfh\Core\Http\Request;
use Gfh\Core\Http\Response;
use Gfh\Core\Scms\ScmsDatabase;
use Gfh\Core\Scms\ScmsDemoSeeder;
use Gfh\Core\Scms\ScmsService;
use PHPUnit\Framework\TestCase;

/**
 * Base test case for Ace Bistro SCMS PostgreSQL integration tests.
 * Migrates and seeds ace_bistro_scms_test once, and wraps every test in a rolled-back transaction.
 */
abstract class ScmsDatabaseTestCase extends TestCase
{
    private static ?\PDO $sharedPdo = null;

    /** @var array<string, array{user_id: string, name: string, role: string, active: bool, password: string}> */
    protected static array $demoCredentials = [];

    protected App $app;
    protected \PDO $pdo;
    protected ScmsService $service;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        $this->app = App::boot($root);

        if (self::$sharedPdo === null) {
            $scmsUrl = getenv('GFH_TEST_SCMS_URL');
            if (!is_string($scmsUrl) || $scmsUrl === '') {
                $this->markTestSkipped('Set GFH_TEST_SCMS_URL to a *_test PostgreSQL database to run SCMS database tests.');
            }

            $connection = ConnectionString::parse($scmsUrl);
            if (!str_ends_with($connection->database, '_test')) {
                throw new \RuntimeException(sprintf(
                    'Refusing to run SCMS tests against "%s": test database name must end in _test.',
                    $connection->database,
                ));
            }

            $pdo = Database::connect($connection, 'public', false, 'scms-tests');
            $pdo->exec(<<<'SQL'
                DO $$
                DECLARE r RECORD;
                BEGIN
                    FOR r IN (SELECT tablename FROM pg_tables WHERE schemaname = 'public') LOOP
                        EXECUTE 'DROP TABLE IF EXISTS public.' || quote_ident(r.tablename) || ' CASCADE';
                    END LOOP;
                    FOR r IN (SELECT sequencename FROM pg_sequences WHERE schemaname = 'public') LOOP
                        EXECUTE 'DROP SEQUENCE IF EXISTS public.' || quote_ident(r.sequencename) || ' CASCADE';
                    END LOOP;
                END $$;
                SQL);

            (new Migrator())->migrate($pdo, ScmsDatabase::migrationSet($root));
            self::$demoCredentials = (new ScmsDemoSeeder($this->app))->seed($pdo);
            self::$sharedPdo = $pdo;
        }

        $this->pdo = self::$sharedPdo;
        $this->pdo->exec(<<<'SQL'
            SELECT setval('scms_batch_id_seq', 1, false);
            SELECT setval('scms_transaction_id_seq', 1, false);
            SELECT setval('scms_purchase_order_id_seq', 1, false);
            SELECT setval('scms_customer_order_id_seq', 1, false);
            SQL);
        $this->pdo->beginTransaction();
        ScmsDatabase::useTestPdo($this->pdo);
        $this->service = new ScmsService(new ScmsDatabase($this->app, $this->pdo));
    }

    protected function tearDown(): void
    {
        ScmsDatabase::useTestPdo(null);
        if (isset($this->pdo) && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        $_SESSION = [];
        restore_error_handler();
        restore_exception_handler();
    }

    protected function makeSession(?string $userId = null): Session
    {
        $_SESSION = [];
        $session = new Session('staff', new Config([]), sys_get_temp_dir(), false);
        if ($userId !== null) {
            $session->put('scms_user_id', $userId);
        }

        return $session;
    }

    protected function getPage(string $path, Session $session, array $query = []): Response
    {
        return $this->app->handle((new Request('GET', $path, $query))->withAttribute('session', $session));
    }

    /** @param array<string, mixed> $body */
    protected function postForm(string $path, array $body, Session $session, bool $withCsrf = true): Response
    {
        if ($withCsrf) {
            $body['_csrf'] = (new Csrf($session))->token();
        }

        return $this->app->handle((new Request('POST', $path, [], $body))->withAttribute('session', $session));
    }
}
