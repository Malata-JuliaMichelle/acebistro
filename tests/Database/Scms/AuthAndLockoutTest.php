<?php

declare(strict_types=1);

namespace Gfh\Tests\Database\Scms;

use Gfh\Core\Scms\ScmsDemoSeeder;
use Gfh\Tests\Support\ScmsDatabaseTestCase;

final class AuthAndLockoutTest extends ScmsDatabaseTestCase
{
    public function testRoleLandingPagesAndDefaultDemoPassword(): void
    {
        $hashes = $this->pdo->query('SELECT password_hash FROM user_account')->fetchAll(\PDO::FETCH_COLUMN);
        $this->assertCount(7, $hashes);
        foreach ($hashes as $hash) {
            $this->assertStringStartsWith('$2y$', (string) $hash, 'Demo password must be hashed with PASSWORD_BCRYPT at runtime');
        }
        $this->assertCount(7, array_unique($hashes), 'Each runtime password_hash(PASSWORD_BCRYPT) call generates a unique salt');

        $seedSql = (string) file_get_contents($this->app->path('database/scms/seeds/0001_scms_seed.sql'));
        $this->assertStringNotContainsString('$2y$', $seedSql, 'No bcrypt hash may be committed in seed SQL');

        $expectedLanding = [
            'carljohn' => 'dashboard.html',
            'jsantos' => 'orders.html',
            'lramos' => 'orders.html',
            'mdelacruz' => 'inventory.html',
            'cmendoza' => 'inventory.html',
            'pgarcia' => 'procurement.html',
        ];

        foreach ($expectedLanding as $username => $landingPage) {
            $res = $this->service->authenticate($username, ScmsDemoSeeder::DEFAULT_DEMO_PASSWORD);
            $this->assertTrue($res['ok'], "Expected {$username} login with default password123 to succeed");
            $this->assertSame($landingPage, $res['redirect']);
        }

        $this->assertSame('locked', $this->service->authenticate('tvillanueva', ScmsDemoSeeder::DEFAULT_DEMO_PASSWORD)['alert'] ?? null);
    }

    public function testLoginLockoutAfterMaxFailedAttemptsAndUnlockByAdmin(): void
    {
        $session = $this->makeSession();
        $correctPassword = 'password123';

        // Attempts 1..4 show 'invalid' (422)
        for ($i = 1; $i <= 4; $i++) {
            $res = $this->postForm('/login', ['username' => 'jsantos', 'password' => 'wrong-pass-' . $i], $session);
            $this->assertSame(422, $res->status());
            $this->assertStringContainsString('data-login-alert="invalid"', $res->body());
        }

        // 5th failed attempt locks the account and sets locked_until
        $fifth = $this->postForm('/login', ['username' => 'jsantos', 'password' => 'wrong-pass-5'], $session);
        $this->assertSame(422, $fifth->status());
        $this->assertStringContainsString('data-login-alert="locked"', $fifth->body());

        $userRow = $this->service->findUserById('USR-02');
        $this->assertIsArray($userRow);
        $this->assertSame(5, (int) $userRow['failed_attempts']);
        $this->assertNotEmpty($userRow['locked_until']);

        // Even the right password is now refused while locked
        $whileLocked = $this->postForm('/login', ['username' => 'jsantos', 'password' => $correctPassword], $session);
        $this->assertSame(422, $whileLocked->status());
        $this->assertStringContainsString('data-login-alert="locked"', $whileLocked->body());

        // Admin reactivation clears failed_attempts and locked_until
        $unlock = $this->service->setUserStatus(['user_id' => 'USR-01', 'role' => 'admin'], [
            'user_id' => 'USR-02',
            'is_active' => '1',
        ]);
        $this->assertTrue($unlock['ok']);

        $afterUnlock = $this->postForm('/login', ['username' => 'jsantos', 'password' => $correctPassword], $session);
        $this->assertSame(302, $afterUnlock->status());
    }

    public function testDemoSeedCliPasswordOverrideNoticeAndProductionGuards(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }

        try {
            // 1. Production without --force must be refused
            [$code1, , $err1] = $this->runSeedCli([], ['APP_ENV' => 'production', 'SCMS_DEMO_PASSWORD' => '']);
            $this->assertSame(1, $code1);
            $this->assertStringContainsString('--force', $err1);

            // 2. Production with --force and unset SCMS_DEMO_PASSWORD must be refused
            [$code2, , $err2] = $this->runSeedCli(['--force'], ['APP_ENV' => 'production', 'SCMS_DEMO_PASSWORD' => '']);
            $this->assertSame(1, $code2);
            $this->assertStringContainsString('SCMS_DEMO_PASSWORD', $err2);

            // 3. Production with --force and SCMS_DEMO_PASSWORD="password123" must be refused
            [$code3, , $err3] = $this->runSeedCli(['--force'], ['APP_ENV' => 'production', 'SCMS_DEMO_PASSWORD' => 'password123']);
            $this->assertSame(1, $code3);
            $this->assertStringContainsString('password123', $err3);

            // 4. Production with --force and custom SCMS_DEMO_PASSWORD succeeds and prints the one-line notice
            [$code4, $out4] = $this->runSeedCli(['--force'], ['APP_ENV' => 'production', 'SCMS_DEMO_PASSWORD' => 'CustomProdSeed99!']);
            $this->assertSame(0, $code4);
            $this->assertSame('Demo users seeded with the shared demo password. Do not use in production.', trim($out4));
            $this->assertTrue($this->service->authenticate('carljohn', 'CustomProdSeed99!')['ok']);
            $this->assertFalse($this->service->authenticate('carljohn', 'password123')['ok']);

            // 5. Re-seed in testing mode without SCMS_DEMO_PASSWORD restores default "password123"
            [$code5, $out5] = $this->runSeedCli([], ['APP_ENV' => 'testing', 'SCMS_DEMO_PASSWORD' => '']);
            $this->assertSame(0, $code5);
            $this->assertSame('Demo users seeded with the shared demo password. Do not use in production.', trim($out5));
            $this->assertTrue($this->service->authenticate('carljohn', 'password123')['ok']);
        } finally {
            $this->pdo->beginTransaction();
        }

        // Real admin creation still chooses its own password
        $created = $this->service->createUser([
            'username' => 'bootstrap_admin',
            'name' => 'Bootstrap Admin',
            'role' => 'admin',
            'password' => 'AdminSecret99!',
        ]);
        $this->assertTrue($created['ok']);
        $auth = $this->service->authenticate('bootstrap_admin', 'AdminSecret99!');
        $this->assertTrue($auth['ok']);
        $this->assertSame('admin', $auth['user']['role'] ?? null);
    }

    /**
     * @param list<string> $extraArgs
     * @param array<string, string> $envOverrides
     * @return array{0: int, 1: string, 2: string}
     */
    private function runSeedCli(array $extraArgs, array $envOverrides): array
    {
        $scmsUrl = (string) getenv('GFH_TEST_SCMS_URL');
        $cmd = array_merge([PHP_BINARY, $this->app->path('bin/seed.php'), 'scms-demo'], $extraArgs);
        $env = array_merge(getenv(), [
            'SCMS_DB_URL' => $scmsUrl,
            'SCMS_DB_MIGRATOR_URL' => $scmsUrl,
        ], $envOverrides);

        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->app->path(), $env);
        $this->assertIsResource($proc);
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        return [$exitCode, $stdout, $stderr];
    }
}
