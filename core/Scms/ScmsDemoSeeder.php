<?php

declare(strict_types=1);

namespace Gfh\Core\Scms;

use Gfh\Core\App;
use Gfh\Core\Database\Database;

/**
 * Explicit demo seeder for Ace Bistro SCMS (`php bin/seed.php scms-demo`).
 * Loads reference master records from database/scms/seeds/0001_scms_seed.sql, creates
 * the 7 demo staff accounts hashed at runtime with PASSWORD_BCRYPT (using SCMS_DEMO_PASSWORD
 * or defaulting to "password123"), and syncs sequences.
 */
final class ScmsDemoSeeder
{
    public const DEFAULT_DEMO_PASSWORD = 'password123';

    private const DEMO_USERS = [
        ['user_id' => 'USR-01', 'name' => 'Carl John', 'username' => 'carljohn', 'role' => 'admin', 'active' => true, 'last_login_at' => '2026-11-06T08:02:00+08:00'],
        ['user_id' => 'USR-02', 'name' => 'Jun Santos', 'username' => 'jsantos', 'role' => 'cashier', 'active' => true, 'last_login_at' => '2026-11-06T09:45:00+08:00'],
        ['user_id' => 'USR-03', 'name' => 'Liza Ramos', 'username' => 'lramos', 'role' => 'cashier', 'active' => true, 'last_login_at' => '2026-11-05T17:58:00+08:00'],
        ['user_id' => 'USR-04', 'name' => 'Mario Dela Cruz', 'username' => 'mdelacruz', 'role' => 'kitchen', 'active' => true, 'last_login_at' => '2026-11-06T08:15:00+08:00'],
        ['user_id' => 'USR-05', 'name' => 'Carla Mendoza', 'username' => 'cmendoza', 'role' => 'inventory', 'active' => true, 'last_login_at' => '2026-11-06T08:40:00+08:00'],
        ['user_id' => 'USR-06', 'name' => 'Paolo Garcia', 'username' => 'pgarcia', 'role' => 'procurement', 'active' => true, 'last_login_at' => '2026-11-05T15:20:00+08:00'],
        ['user_id' => 'USR-07', 'name' => 'Tessa Villanueva', 'username' => 'tvillanueva', 'role' => 'kitchen', 'active' => false, 'last_login_at' => '2026-10-12T16:05:00+08:00'],
    ];

    public function __construct(private readonly App $app)
    {
    }

    public function resolveDemoPassword(): string
    {
        $configured = $this->app->config()->get('SCMS_DEMO_PASSWORD');
        if ($configured === null || $configured === '') {
            return self::DEFAULT_DEMO_PASSWORD;
        }

        return $configured;
    }

    /**
     * Seeds SCMS demo data and returns seeded credentials keyed by username.
     *
     * @return array<string, array{user_id: string, name: string, role: string, active: bool, password: string}>
     */
    public function seed(\PDO $pdo, ?string $passwordOverride = null): array
    {
        $seedFile = $this->app->path('database/scms/seeds/0001_scms_seed.sql');
        if (!is_file($seedFile)) {
            throw new \RuntimeException('SCMS seed SQL file not found: ' . $seedFile);
        }

        $demoPassword = ($passwordOverride !== null && $passwordOverride !== '')
            ? $passwordOverride
            : $this->resolveDemoPassword();

        $sql = (string) file_get_contents($seedFile);

        return Database::transaction($pdo, static function (\PDO $db) use ($sql, $demoPassword): array {
            $db->exec($sql);

            $colType = (string) $db->query(
                "SELECT data_type FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'user_account' AND column_name = 'is_active'",
            )->fetchColumn();
            $useBoolean = ($colType === 'boolean');

            $upsert = $db->prepare(
                'INSERT INTO user_account (user_id, name, username, password_hash, role, is_active, last_login_at) '
                . 'VALUES (:id, :name, :username, :hash, :role, :active, :last_login) '
                . 'ON CONFLICT (user_id) DO UPDATE SET '
                . 'name = EXCLUDED.name, username = EXCLUDED.username, password_hash = EXCLUDED.password_hash, '
                . 'role = EXCLUDED.role, is_active = EXCLUDED.is_active, failed_attempts = 0, locked_until = NULL',
            );

            $credentials = [];
            foreach (self::DEMO_USERS as $user) {
                $hash = password_hash($demoPassword, PASSWORD_BCRYPT, ['cost' => 10]);

                $upsert->bindValue('id', $user['user_id']);
                $upsert->bindValue('name', $user['name']);
                $upsert->bindValue('username', $user['username']);
                $upsert->bindValue('hash', $hash);
                $upsert->bindValue('role', $user['role']);
                if ($useBoolean) {
                    $upsert->bindValue('active', $user['active'], \PDO::PARAM_BOOL);
                } else {
                    $upsert->bindValue('active', $user['active'] ? 1 : 0, \PDO::PARAM_INT);
                }
                $upsert->bindValue('last_login', $user['last_login_at']);
                $upsert->execute();

                $credentials[$user['username']] = [
                    'user_id' => $user['user_id'],
                    'name' => $user['name'],
                    'role' => $user['role'],
                    'active' => $user['active'],
                    'password' => $demoPassword,
                ];
            }

            // Sync sequences with seeded rows when Phase 3 sequences exist
            $hasSeq = (bool) $db->query("SELECT to_regclass('public.scms_user_id_seq') IS NOT NULL")->fetchColumn();
            if ($hasSeq) {
                $db->exec(<<<'SQL'
                    SELECT setval('scms_user_id_seq', COALESCE((SELECT MAX(substring(user_id FROM '[0-9]+$')::bigint) FROM user_account WHERE user_id ~ '^USR-[0-9]+$'), 0) + 1, false);
                    SELECT setval('scms_category_ing_seq', COALESCE((SELECT MAX(substring(category_id FROM '[0-9]+$')::bigint) FROM category WHERE category_id ~ '^CAT-I[0-9]+$'), 0) + 1, false);
                    SELECT setval('scms_category_menu_seq', COALESCE((SELECT MAX(substring(category_id FROM '[0-9]+$')::bigint) FROM category WHERE category_id ~ '^CAT-M[0-9]+$'), 0) + 1, false);
                    SELECT setval('scms_unit_id_seq', COALESCE((SELECT MAX(substring(unit_id FROM '[0-9]+$')::bigint) FROM unit WHERE unit_id ~ '^UNT-[0-9]+$'), 0) + 1, false);
                    SELECT setval('scms_payment_id_seq', COALESCE((SELECT MAX(substring(payment_id FROM '[0-9]+$')::bigint) FROM payment_method WHERE payment_id ~ '^PAY-[0-9]+$'), 0) + 1, false);
                    SELECT setval('scms_supplier_id_seq', COALESCE((SELECT MAX(substring(supplier_id FROM '[0-9]+$')::bigint) FROM supplier WHERE supplier_id ~ '^SUP-[0-9]+$'), 0) + 1, false);
                    SELECT setval('scms_ingredient_id_seq', COALESCE((SELECT MAX(substring(ingredient_id FROM '[0-9]+$')::bigint) FROM ingredient WHERE ingredient_id ~ '^ING-[0-9]+$'), 0) + 1, false);
                    SELECT setval('scms_menu_item_id_seq', COALESCE((SELECT MAX(substring(item_id FROM '[0-9]+$')::bigint) FROM menu_item WHERE item_id ~ '^MNU-[0-9]+$'), 0) + 1, false);
                    SQL);
            }

            return $credentials;
        });
    }
}
