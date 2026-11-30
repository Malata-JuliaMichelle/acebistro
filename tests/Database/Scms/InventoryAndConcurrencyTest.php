<?php

declare(strict_types=1);

namespace Gfh\Tests\Database\Scms;

use Gfh\Core\Database\ConnectionString;
use Gfh\Core\Database\Database;
use Gfh\Core\Scms\ScmsDatabase;
use Gfh\Core\Scms\ScmsService;
use Gfh\Tests\Support\ScmsDatabaseTestCase;

final class InventoryAndConcurrencyTest extends ScmsDatabaseTestCase
{
    public function testSchemaNativeTypesForeignKeysCheckConstraintsAndSequences(): void
    {
        $colStmt = $this->pdo->prepare(
            "SELECT data_type FROM information_schema.columns WHERE table_schema = 'public' AND table_name = :t AND column_name = :c",
        );
        $checkType = function (string $table, string $col, string $expected) use ($colStmt): void {
            $colStmt->execute(['t' => $table, 'c' => $col]);
            $this->assertSame($expected, $colStmt->fetchColumn(), "Expected {$table}.{$col} to be {$expected}");
        };

        $checkType('user_account', 'is_active', 'boolean');
        $checkType('category', 'is_archived', 'boolean');
        $checkType('payment_method', 'is_enabled', 'boolean');
        $checkType('supplier', 'is_active', 'boolean');
        $checkType('ingredient', 'is_active', 'boolean');
        $checkType('menu_item', 'availability', 'boolean');
        $checkType('menu_item', 'is_active', 'boolean');
        $checkType('user_account', 'locked_until', 'timestamp with time zone');
        $checkType('user_account', 'last_login_at', 'timestamp with time zone');
        $checkType('user_account', 'created_at', 'timestamp with time zone');
        $checkType('inventory_batch', 'received_on', 'date');
        $checkType('inventory_batch', 'expiry_date', 'date');
        $checkType('inventory_transaction', 'occurred_at', 'timestamp with time zone');
        $checkType('purchase_order', 'order_date', 'date');
        $checkType('purchase_order', 'expected_date', 'date');
        $checkType('customer_order', 'ordered_at', 'timestamp with time zone');
        $checkType('customer_order', 'order_date', 'date');
        $checkType('sales_summary', 'summary_date', 'date');

        $fks = $this->pdo->query(
            "SELECT constraint_name FROM information_schema.table_constraints WHERE table_schema = 'public' AND constraint_type = 'FOREIGN KEY'",
        )->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['fk_inventory_batch_po', 'fk_inventory_transaction_po', 'fk_inventory_transaction_user', 'fk_purchase_order_created_by', 'fk_customer_order_user'] as $fk) {
            $this->assertContains($fk, $fks);
        }

        $this->assertFalse(method_exists(ScmsService::class, 'nextId'));

        $assertSqlFails = function (string $sql): void {
            $this->pdo->exec('SAVEPOINT sp_chk');
            try {
                $this->pdo->exec($sql);
                $this->fail('Expected constraint violation: ' . $sql);
            } catch (\PDOException) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_chk');
                $this->addToAssertionCount(1);
            }
        };

        $assertSqlFails("INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date) VALUES ('B-9991', 'ING-01', -1, 100, '2026-11-06', '2026-11-10')");
        $assertSqlFails("INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date) VALUES ('B-9992', 'ING-01', 5, 100, '2026-11-10', '2026-11-06')");
        $assertSqlFails("INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date, po_id) VALUES ('B-9993', 'ING-01', 5, 100, '2026-11-06', '2026-11-10', 'PO-NONEXISTENT')");
        $assertSqlFails("UPDATE menu_item SET price = -10 WHERE item_id = 'MNU-01'");
    }

    public function testFifoStockMovementsWastageCountAndNegativeStockPrevention(): void
    {
        $actor = ['user_id' => 'USR-05', 'role' => 'inventory'];

        $this->assertTrue($this->service->stockIn($actor, [
            'ingredient_id' => 'ING-05',
            'quantity_received' => '3',
            'unit_cost' => '400',
            'received_on' => '2026-11-05',
            'expiry_date' => '2026-11-10',
            'note' => 'Older batch',
        ])['ok']);

        $this->assertTrue($this->service->stockIn($actor, [
            'ingredient_id' => 'ING-05',
            'quantity_received' => '5',
            'unit_cost' => '420',
            'received_on' => '2026-11-06',
            'expiry_date' => '2026-11-20',
            'note' => 'Newer batch',
        ])['ok']);

        // Deduct 4 kg -> 3 kg from B-0001 + 1 kg from B-0002
        $out = $this->service->stockDeduction($actor, [
            'ingredient_id' => 'ING-05',
            'quantity_used' => '4',
            'reason' => 'Staff meal',
            'note' => '',
        ], false);
        $this->assertTrue($out['ok']);
        $this->assertSame('0.000', (string) $this->pdo->query("SELECT current_quantity FROM inventory_batch WHERE batch_id = 'B-0001'")->fetchColumn());
        $this->assertSame('4.000', (string) $this->pdo->query("SELECT current_quantity FROM inventory_batch WHERE batch_id = 'B-0002'")->fetchColumn());

        // Wastage 0.5 kg -> 3.5 kg left
        $this->assertTrue($this->service->stockDeduction($actor, [
            'ingredient_id' => 'ING-05',
            'quantity_wasted' => '0.5',
            'reason' => 'Spoilage',
            'note' => 'Trimmed',
        ], true)['ok']);

        // Physical count 3.2 kg -> delta -0.3 kg
        $this->assertTrue($this->service->stockCount($actor, [
            'ingredient_id' => 'ING-05',
            'counted_quantity' => '3.2',
            'adjustment_type' => 'count',
            'reason' => 'Weekly physical count',
        ])['ok']);

        $this->assertSame('3.200', (string) $this->pdo->query("SELECT SUM(current_quantity) FROM inventory_batch WHERE ingredient_id = 'ING-05'")->fetchColumn());

        // Refuses taking stock below zero
        $tooMuch = $this->service->stockDeduction($actor, [
            'ingredient_id' => 'ING-05',
            'quantity_used' => '10',
            'reason' => 'Staff meal',
            'note' => '',
        ], false);
        $this->assertFalse($tooMuch['ok']);
    }

    public function testTransactionRetriesUpToThreeTimesOnSqlState40001And40P01(): void
    {
        $db = new ScmsDatabase($this->app, $this->pdo);

        $attempts = 0;
        $value = $db->transaction(static function () use (&$attempts): string {
            $attempts++;
            if ($attempts <= 3) {
                $ex = new \PDOException('Simulated concurrency conflict');
                $ex->errorInfo = [$attempts === 2 ? '40P01' : '40001', 1, 'conflict'];
                throw $ex;
            }
            return 'recovered';
        });
        $this->assertSame('recovered', $value);
        $this->assertSame(4, $attempts);

        $exhaustAttempts = 0;
        try {
            $db->transaction(static function () use (&$exhaustAttempts): void {
                $exhaustAttempts++;
                $ex = new \PDOException('Persistent deadlock');
                $ex->errorInfo = ['40P01', 1, 'deadlock'];
                throw $ex;
            });
            $this->fail('Expected PDOException after exhausting 3 retries');
        } catch (\PDOException) {
            $this->assertSame(4, $exhaustAttempts);
        }
    }

    public function testTwoSimultaneousConnectionsDeductingSharedStockGiveOneSuccessAndOneCleanError(): void
    {
        $scmsUrl = (string) getenv('GFH_TEST_SCMS_URL');
        $conn = ConnectionString::parse($scmsUrl);
        $setupPdo = Database::connect($conn, 'public', false, 'scms-concurrency-setup');

        $ingId = 'ING-CONC';
        $batchId = 'B-CONC';

        $setupPdo->exec("DELETE FROM inventory_transaction WHERE ingredient_id = '{$ingId}'");
        $setupPdo->exec("DELETE FROM inventory_batch WHERE ingredient_id = '{$ingId}'");
        $setupPdo->exec("DELETE FROM ingredient WHERE ingredient_id = '{$ingId}'");

        $setupPdo->exec(
            "INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, unit_cost, is_active) "
            . "VALUES ('{$ingId}', 'Concurrent Test Beef', 'Meat & Seafood', 'kg', 1.000, 3, 350.00, true)",
        );
        $setupPdo->exec(
            "INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date) "
            . "VALUES ('{$batchId}', '{$ingId}', 3.000, 350.00, '2026-11-06', '2026-11-30')",
        );

        try {
            $workerScript = $this->app->path('tests/Support/scms_concurrent_deduct_worker.php');
            $startAt = sprintf('%.6f', microtime(true) + 0.12);
            $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

            $cmd = [PHP_BINARY, $workerScript, $scmsUrl, $ingId, '2.000', $startAt];
            $procA = proc_open($cmd, $descriptors, $pipesA, $this->app->path());
            $procB = proc_open($cmd, $descriptors, $pipesB, $this->app->path());
            $this->assertIsResource($procA);
            $this->assertIsResource($procB);

            fclose($pipesA[0]);
            fclose($pipesB[0]);

            $outA = (string) stream_get_contents($pipesA[1]);
            $errA = (string) stream_get_contents($pipesA[2]);
            fclose($pipesA[1]);
            fclose($pipesA[2]);
            $codeA = proc_close($procA);

            $outB = (string) stream_get_contents($pipesB[1]);
            $errB = (string) stream_get_contents($pipesB[2]);
            fclose($pipesB[1]);
            fclose($pipesB[2]);
            $codeB = proc_close($procB);

            $this->assertSame(0, $codeA, 'Worker A failed: ' . $errA);
            $this->assertSame(0, $codeB, 'Worker B failed: ' . $errB);

            /** @var array{backend_pid: int, ok: bool, message: string} $resA */
            $resA = json_decode(trim($outA), true, 512, JSON_THROW_ON_ERROR);
            /** @var array{backend_pid: int, ok: bool, message: string} $resB */
            $resB = json_decode(trim($outB), true, 512, JSON_THROW_ON_ERROR);

            $this->assertNotSame($resA['backend_pid'], $resB['backend_pid']);
            $this->assertSame(1, ($resA['ok'] ? 1 : 0) + ($resB['ok'] ? 1 : 0));
            $this->assertSame(1, (!$resA['ok'] ? 1 : 0) + (!$resB['ok'] ? 1 : 0));
            $this->assertSame('1.000', (string) $setupPdo->query("SELECT current_quantity FROM inventory_batch WHERE batch_id = '{$batchId}'")->fetchColumn());
        } finally {
            $setupPdo->exec("DELETE FROM inventory_transaction WHERE ingredient_id = '{$ingId}'");
            $setupPdo->exec("DELETE FROM inventory_batch WHERE ingredient_id = '{$ingId}'");
            $setupPdo->exec("DELETE FROM ingredient WHERE ingredient_id = '{$ingId}'");
        }
    }
}
