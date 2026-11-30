<?php

declare(strict_types=1);

namespace Gfh\Tests\Database\Scms;

use Gfh\Tests\Support\ScmsDatabaseTestCase;

final class OrderAndArchiveRulesTest extends ScmsDatabaseTestCase
{
    public function testPosOrderRecordingRecipeStockDeductionAndCancel(): void
    {
        $invActor = ['user_id' => 'USR-05', 'role' => 'inventory'];
        $cashierActor = ['user_id' => 'USR-02', 'role' => 'cashier'];

        // Fails when recipe ingredient is out of stock
        $noStockOrd = $this->service->recordOrder($cashierActor, [
            'order_type' => 'dine-in',
            'payment_method' => 'Cash',
            'item_id' => ['MNU-13'],
            'quantity' => ['2'],
        ]);
        $this->assertFalse($noStockOrd['ok']);

        $this->service->stockIn($invActor, [
            'ingredient_id' => 'ING-24',
            'quantity_received' => '10',
            'unit_cost' => '18',
            'received_on' => '2026-11-06',
            'expiry_date' => '2027-05-01',
        ]);

        $ordRes = $this->service->recordOrder($cashierActor, [
            'order_type' => 'take-out',
            'payment_method' => 'E-wallet',
            'item_id' => ['MNU-13'],
            'quantity' => ['3'],
        ]);
        $this->assertTrue($ordRes['ok']);
        $this->assertSame('ORD-00001', $ordRes['order_id'] ?? '');
        $this->assertSame('7.000', (string) $this->pdo->query("SELECT SUM(current_quantity) FROM inventory_batch WHERE ingredient_id = 'ING-24'")->fetchColumn());

        $cancelRes = $this->service->cancelOrder(['order_id' => 'ORD-00001']);
        $this->assertTrue($cancelRes['ok']);
        $this->assertSame('cancelled', $this->pdo->query("SELECT status FROM customer_order WHERE order_id = 'ORD-00001'")->fetchColumn());

        // Cancelling an already cancelled order is refused
        $this->assertFalse($this->service->cancelOrder(['order_id' => 'ORD-00001'])['ok']);
    }

    public function testArchiveVersusDeleteRulesAcrossIngredientsMenuSuppliersAndUsers(): void
    {
        $admin = ['user_id' => 'USR-01', 'role' => 'admin'];
        $inv = ['user_id' => 'USR-05', 'role' => 'inventory'];
        $cashier = ['user_id' => 'USR-02', 'role' => 'cashier'];

        // 1. INGREDIENT: unused ingredient is deleted; recipe-linked ingredient is archived instead
        $this->assertTrue($this->service->createIngredient($inv, [
            'name' => 'Temp Herb',
            'category' => 'Produce',
            'unit' => 'kg',
            'reorder_level' => '1',
            'near_expiry_days' => '3',
        ])['ok']);
        $newIngId = (string) $this->pdo->query("SELECT ingredient_id FROM ingredient WHERE name = 'Temp Herb'")->fetchColumn();
        $delUnusedIng = $this->service->archiveOrStatusIngredient(['ingredient_id' => $newIngId, 'action' => 'delete']);
        $this->assertTrue($delUnusedIng['ok']);
        $this->assertFalse((bool) $this->pdo->query("SELECT COUNT(*) FROM ingredient WHERE ingredient_id = '{$newIngId}'")->fetchColumn());

        // ING-01 is used in recipes -> action=delete archives (is_active = false) instead of deleting
        $delLinkedIng = $this->service->archiveOrStatusIngredient(['ingredient_id' => 'ING-01', 'action' => 'delete']);
        $this->assertTrue($delLinkedIng['ok']);
        $ing01 = $this->pdo->query("SELECT is_active FROM ingredient WHERE ingredient_id = 'ING-01'")->fetch();
        $this->assertIsArray($ing01);
        $this->assertFalse((bool) $ing01['is_active']);

        // 2. MENU ITEM: unused dish with action=delete is deleted; ordered dish is archived instead
        $this->assertTrue($this->service->saveMenuItem([
            'name' => 'Unused Seasonal Soup',
            'category' => 'Snacks & Noodles',
            'price' => '99',
            'prep_minutes' => '10',
            'availability' => '1',
        ], [], false)['ok']);
        $unusedMenuId = (string) $this->pdo->query("SELECT item_id FROM menu_item WHERE name = 'Unused Seasonal Soup'")->fetchColumn();
        $this->assertTrue($this->service->deleteMenuItem(['item_id' => $unusedMenuId, 'action' => 'delete'])['ok']);
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM menu_item WHERE item_id = '{$unusedMenuId}'")->fetchColumn());

        // Order MNU-14 (Bottled Water), then attempt action=delete -> archived instead of deleted
        $this->service->stockIn($inv, [
            'ingredient_id' => 'ING-25',
            'quantity_received' => '5',
            'unit_cost' => '9',
            'received_on' => '2026-11-06',
            'expiry_date' => '2027-06-01',
        ]);
        $this->assertTrue($this->service->recordOrder($cashier, [
            'order_type' => 'dine-in',
            'payment_method' => 'Cash',
            'item_id' => ['MNU-14'],
            'quantity' => ['1'],
        ])['ok']);
        $this->assertTrue($this->service->deleteMenuItem(['item_id' => 'MNU-14', 'action' => 'delete'])['ok']);
        $mnu14 = $this->pdo->query("SELECT is_active FROM menu_item WHERE item_id = 'MNU-14'")->fetch();
        $this->assertIsArray($mnu14);
        $this->assertFalse((bool) $mnu14['is_active']);

        // 3. SUPPLIER: unlinked supplier is deleted; linked supplier (SUP-01) is archived instead
        $this->assertTrue($this->service->saveSupplier([
            'name' => 'Unlinked Local Farm',
            'contact' => 'Ana',
            'phone' => '0917 000 1111',
            'email' => 'ana@farm.example',
            'lead_time_days' => '2',
            'address' => 'Bacolod',
            'notes' => '',
        ], false)['ok']);
        $newSupId = (string) $this->pdo->query("SELECT supplier_id FROM supplier WHERE name = 'Unlinked Local Farm'")->fetchColumn();
        $this->assertTrue($this->service->deleteSupplier(['supplier_id' => $newSupId])['ok']);
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM supplier WHERE supplier_id = '{$newSupId}'")->fetchColumn());

        $this->assertTrue($this->service->deleteSupplier(['supplier_id' => 'SUP-01'])['ok']);
        $sup01 = $this->pdo->query("SELECT is_active FROM supplier WHERE supplier_id = 'SUP-01'")->fetch();
        $this->assertIsArray($sup01);
        $this->assertFalse((bool) $sup01['is_active']);

        // 4. USER ACCOUNT: user with no history (USR-03) is permanently deleted; user with history (USR-02) is deactivated instead; self-delete refused
        $this->assertFalse($this->service->deleteUser($admin, ['user_id' => 'USR-01'])['ok']);

        $this->assertTrue($this->service->deleteUser($admin, ['user_id' => 'USR-03'])['ok']);
        $this->assertNull($this->service->findUserById('USR-03'));

        // USR-02 recorded the Bottled Water order above -> deactivated instead of deleted
        $delWithHist = $this->service->deleteUser($admin, ['user_id' => 'USR-02']);
        $this->assertTrue($delWithHist['ok']);
        $usr02 = $this->service->findUserById('USR-02');
        $this->assertIsArray($usr02);
        $this->assertFalse((bool) $usr02['is_active']);
    }
}
