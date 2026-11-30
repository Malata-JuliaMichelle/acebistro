<?php

declare(strict_types=1);

namespace Gfh\Tests\Database\Scms;

use Gfh\Tests\Support\ScmsDatabaseTestCase;

final class ProcurementAndPoCancelTest extends ScmsDatabaseTestCase
{
    public function testPurchaseOrderCreationPartialAndFullReceiving(): void
    {
        $procActor = ['user_id' => 'USR-06', 'role' => 'procurement'];
        $invActor = ['user_id' => 'USR-05', 'role' => 'inventory'];

        $poRes = $this->service->createPurchaseOrder($procActor, [
            'supplier_id' => 'SUP-05',
            'order_date' => '2026-11-06',
            'expected_date' => '2026-11-08',
            'status' => 'sent',
            'notes' => 'Beverage restock',
            'ingredient_id' => ['ING-24', 'ING-25'],
            'quantity' => ['48', '24'],
            'unit_cost' => ['18', '9'],
        ]);
        $this->assertTrue($poRes['ok']);

        $po = $this->pdo->query("SELECT * FROM purchase_order WHERE po_id = 'PO-2026-0001'")->fetch();
        $this->assertIsArray($po);
        $this->assertSame('sent', $po['status']);
        $this->assertSame('1080.00', (string) $po['total_ordered']);

        // Partial receiving (24 of 48 ING-24) -> status 'partial'
        $rcv1 = $this->service->receivePurchaseOrder($invActor, [
            'po_id' => 'PO-2026-0001',
            'ingredient_id' => ['ING-24'],
            'quantity' => ['24'],
            'unit_cost' => ['18'],
            'received_date' => ['2026-11-06'],
            'expiry_date' => ['2027-06-01'],
        ]);
        $this->assertTrue($rcv1['ok']);
        $this->assertSame('partial', $this->pdo->query("SELECT status FROM purchase_order WHERE po_id = 'PO-2026-0001'")->fetchColumn());

        // Receive remaining lines -> status 'received'
        $rcv2 = $this->service->receivePurchaseOrder($invActor, [
            'po_id' => 'PO-2026-0001',
            'ingredient_id' => ['ING-24', 'ING-25'],
            'quantity' => ['24', '24'],
            'unit_cost' => ['18', '9'],
            'received_date' => ['2026-11-06', '2026-11-06'],
            'expiry_date' => ['2027-06-01', '2027-06-01'],
        ]);
        $this->assertTrue($rcv2['ok']);
        $this->assertSame('received', $this->pdo->query("SELECT status FROM purchase_order WHERE po_id = 'PO-2026-0001'")->fetchColumn());
        $this->assertSame('48.000', (string) $this->pdo->query("SELECT SUM(current_quantity) FROM inventory_batch WHERE ingredient_id = 'ING-24'")->fetchColumn());
        $this->assertSame('24.000', (string) $this->pdo->query("SELECT SUM(current_quantity) FROM inventory_batch WHERE ingredient_id = 'ING-25'")->fetchColumn());
    }

    public function testPurchaseOrderCancelRulesAcrossAllStatuses(): void
    {
        $procActor = ['user_id' => 'USR-06', 'role' => 'procurement'];
        $invActor = ['user_id' => 'USR-05', 'role' => 'inventory'];

        // 1. Draft PO with 0 received CAN be cancelled
        $this->assertTrue($this->service->createPurchaseOrder($procActor, [
            'supplier_id' => 'SUP-05',
            'order_date' => '2026-11-06',
            'status' => 'draft',
            'ingredient_id' => ['ING-24'],
            'quantity' => ['10'],
            'unit_cost' => ['18'],
        ])['ok']);
        $cancelDraft = $this->service->cancelPurchaseOrder(['po_id' => 'PO-2026-0001']);
        $this->assertTrue($cancelDraft['ok']);
        $this->assertSame('cancelled', $this->pdo->query("SELECT status FROM purchase_order WHERE po_id = 'PO-2026-0001'")->fetchColumn());

        // Already cancelled PO CANNOT be cancelled again, nor receive goods
        $this->assertFalse($this->service->cancelPurchaseOrder(['po_id' => 'PO-2026-0001'])['ok']);
        $this->assertFalse($this->service->receivePurchaseOrder($invActor, [
            'po_id' => 'PO-2026-0001',
            'ingredient_id' => ['ING-24'],
            'quantity' => ['5'],
            'unit_cost' => ['18'],
            'received_date' => ['2026-11-06'],
            'expiry_date' => ['2027-06-01'],
        ])['ok']);

        // 2. Sent PO with 0 received CAN be cancelled
        $this->assertTrue($this->service->createPurchaseOrder($procActor, [
            'supplier_id' => 'SUP-05',
            'order_date' => '2026-11-06',
            'status' => 'sent',
            'ingredient_id' => ['ING-24'],
            'quantity' => ['10'],
            'unit_cost' => ['18'],
        ])['ok']);
        $this->assertTrue($this->service->cancelPurchaseOrder(['po_id' => 'PO-2026-0002'])['ok']);
        $this->assertSame('cancelled', $this->pdo->query("SELECT status FROM purchase_order WHERE po_id = 'PO-2026-0002'")->fetchColumn());

        // 3. Partially received PO CANNOT be cancelled, and fully received PO CANNOT be cancelled
        $this->assertTrue($this->service->createPurchaseOrder($procActor, [
            'supplier_id' => 'SUP-05',
            'order_date' => '2026-11-06',
            'status' => 'sent',
            'ingredient_id' => ['ING-24'],
            'quantity' => ['10'],
            'unit_cost' => ['18'],
        ])['ok']);
        $this->assertTrue($this->service->receivePurchaseOrder($invActor, [
            'po_id' => 'PO-2026-0003',
            'ingredient_id' => ['ING-24'],
            'quantity' => ['4'],
            'unit_cost' => ['18'],
            'received_date' => ['2026-11-06'],
            'expiry_date' => ['2027-06-01'],
        ])['ok']);
        $this->assertFalse($this->service->cancelPurchaseOrder(['po_id' => 'PO-2026-0003'])['ok']);
        $this->assertSame('partial', $this->pdo->query("SELECT status FROM purchase_order WHERE po_id = 'PO-2026-0003'")->fetchColumn());

        $this->assertTrue($this->service->receivePurchaseOrder($invActor, [
            'po_id' => 'PO-2026-0003',
            'ingredient_id' => ['ING-24'],
            'quantity' => ['6'],
            'unit_cost' => ['18'],
            'received_date' => ['2026-11-06'],
            'expiry_date' => ['2027-06-01'],
        ])['ok']);
        $this->assertFalse($this->service->cancelPurchaseOrder(['po_id' => 'PO-2026-0003'])['ok']);
        $this->assertSame('received', $this->pdo->query("SELECT status FROM purchase_order WHERE po_id = 'PO-2026-0003'")->fetchColumn());
    }
}
