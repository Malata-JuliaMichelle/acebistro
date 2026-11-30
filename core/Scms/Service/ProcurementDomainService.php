<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Service;

use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;

/**
 * Suppliers, purchase order creation/cancellation, and delivery receiving for Ace Bistro SCMS.
 * Uses exact integer Decimal math via ScmsMoneyQty and SELECT ... FOR UPDATE row locking.
 */
final class ProcurementDomainService
{
    public function __construct(private readonly ScmsRepositorySupport $support)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function saveSupplier(array $input, bool $isUpdate): array
    {
        $supId = $isUpdate ? trim((string) ($input['supplier_id'] ?? '')) : $this->support->nextSequenceId('scms_supplier_id_seq', 'SUP-', 2);
        $name = trim((string) ($input['name'] ?? ''));
        $contact = trim((string) ($input['contact'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $leadRaw = trim((string) ($input['lead_time_days'] ?? '1'));
        $address = trim((string) ($input['address'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            return ['ok' => false, 'message' => 'Enter the supplier name (up to 120 characters).'];
        }
        if ($phone !== '' && preg_match('/^[0-9 +()\-]{7,30}$/', $phone) !== 1) {
            return ['ok' => false, 'message' => 'Enter a valid phone number (7 to 30 digits or symbols).'];
        }
        if ($email !== '' && (mb_strlen($email) > 100 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            return ['ok' => false, 'message' => 'Enter a valid email address.'];
        }
        if ($leadRaw === '' || !ctype_digit($leadRaw) || (int) $leadRaw < 0 || (int) $leadRaw > 60) {
            return ['ok' => false, 'message' => 'Lead time must be a whole number from 0 to 60 days.'];
        }
        if (mb_strlen($notes) > 300) {
            return ['ok' => false, 'message' => 'Notes cannot exceed 300 characters.'];
        }

        if ($isUpdate) {
            $chk = $this->support->pdo()->prepare('SELECT supplier_id FROM supplier WHERE supplier_id = :id');
            $chk->execute(['id' => $supId]);
            if ($chk->fetchColumn() === false) {
                return ['ok' => false, 'message' => 'Supplier not found.'];
            }

            $this->support->pdo()->prepare(
                'UPDATE supplier SET name = :n, contact = :c, phone = :p, email = :e, lead_time_days = :l, address = :a, notes = :no WHERE supplier_id = :id',
            )->execute([
                'n' => $name,
                'c' => $contact,
                'p' => $phone,
                'e' => $email,
                'l' => (int) $leadRaw,
                'a' => $address,
                'no' => $notes,
                'id' => $supId,
            ]);

            return ['ok' => true, 'message' => "Updated supplier {$name}."];
        }

        $this->support->pdo()->prepare(
            'INSERT INTO supplier (supplier_id, name, contact, phone, email, address, lead_time_days, notes, is_active)
             VALUES (:id, :n, :c, :p, :e, :a, :l, :no, true)',
        )->execute([
            'id' => $supId,
            'n' => $name,
            'c' => $contact,
            'p' => $phone,
            'e' => $email,
            'a' => $address,
            'l' => (int) $leadRaw,
            'no' => $notes,
        ]);

        return ['ok' => true, 'message' => "Added supplier {$name}."];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function deleteSupplier(array $input): array
    {
        $supId = trim((string) ($input['supplier_id'] ?? ''));
        $stmt = $this->support->pdo()->prepare('SELECT * FROM supplier WHERE supplier_id = :id');
        $stmt->execute(['id' => $supId]);
        $sup = $stmt->fetch();
        if (!is_array($sup)) {
            return ['ok' => false, 'message' => 'Supplier not found.'];
        }

        $linked = $this->support->countWhere('purchase_order', 'supplier_id = :id', ['id' => $supId]) > 0
            || $this->support->countWhere('supplier_item', 'supplier_id = :id', ['id' => $supId]) > 0
            || $this->support->countWhere('ingredient', 'preferred_supplier_id = :id', ['id' => $supId]) > 0
            || $this->support->countWhere('supplier_price_history', 'supplier_id = :id', ['id' => $supId]) > 0;

        if ($linked || ($input['action'] ?? '') === 'archive') {
            $this->support->pdo()->prepare('UPDATE supplier SET is_active = false WHERE supplier_id = :id')->execute(['id' => $supId]);

            return ['ok' => true, 'message' => "{$sup['name']} was archived."];
        }

        $this->support->pdo()->prepare('DELETE FROM supplier WHERE supplier_id = :id')->execute(['id' => $supId]);

        return ['ok' => true, 'message' => "{$sup['name']} was deleted."];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function createPurchaseOrder(array $actor, array $input): array
    {
        $ingIds = is_array($input['ingredient_id'] ?? null) ? $input['ingredient_id'] : [];
        $qtys = is_array($input['quantity'] ?? null) ? $input['quantity'] : [];
        $costs = is_array($input['unit_cost'] ?? null) ? $input['unit_cost'] : [];
        $supId = trim((string) ($input['supplier_id'] ?? ''));
        $orderDate = trim((string) ($input['order_date'] ?? ScmsService::TODAY));
        $expectedDate = trim((string) ($input['expected_date'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));
        $rawStatus = (string) ($input['status'] ?? 'draft');
        $status = in_array($rawStatus, ['draft', 'sent'], true) ? $rawStatus : 'draft';

        if (!ScmsRepositorySupport::isValidDate($orderDate)) {
            return ['ok' => false, 'message' => 'Enter a valid order date.'];
        }
        if ($expectedDate !== '' && (!ScmsRepositorySupport::isValidDate($expectedDate) || $expectedDate < $orderDate)) {
            return ['ok' => false, 'message' => 'Expected delivery date must be on or after the order date.'];
        }
        $expectedDateDb = $expectedDate !== '' ? $expectedDate : null;

        return $this->support->db()->transaction(function (\PDO $pdo) use ($ingIds, $qtys, $costs, $supId, $orderDate, $expectedDateDb, $notes, $status, $actor): array {
            if ($supId !== '') {
                $supCheck = $pdo->prepare('SELECT supplier_id FROM supplier WHERE supplier_id = :id');
                $supCheck->execute(['id' => $supId]);
                if ($supCheck->fetchColumn() === false) {
                    return ['ok' => false, 'message' => 'Supplier not found.'];
                }

                $poId = $this->support->nextSequenceId('scms_purchase_order_id_seq', 'PO-2026-', 4);
                $totalCents = 0;
                $lines = [];
                foreach ($ingIds as $idx => $rawIngId) {
                    $iId = trim((string) $rawIngId);
                    $qMilli = isset($qtys[$idx]) ? ScmsMoneyQty::parseQty($qtys[$idx]) : null;
                    $cCents = isset($costs[$idx]) ? ScmsMoneyQty::parseMoney($costs[$idx]) : null;
                    if ($iId !== '' && $qMilli !== null && $qMilli > 0 && $cCents !== null && $cCents >= 0) {
                        $totalCents += ScmsMoneyQty::lineCostFromMilli($qMilli, $cCents);
                        $lines[] = [$iId, ScmsMoneyQty::formatQtyDb($qMilli), ScmsMoneyQty::formatMoneyDb($cCents)];
                    }
                }

                $pdo->prepare(
                    'INSERT INTO purchase_order (po_id, supplier_id, order_date, expected_date, status, notes, created_by, total_ordered, total_received)
                     VALUES (:id, :sup, :od, :ed, :st, :no, :by, :tot, 0)',
                )->execute([
                    'id' => $poId,
                    'sup' => $supId,
                    'od' => $orderDate,
                    'ed' => $expectedDateDb,
                    'st' => $status,
                    'no' => $notes,
                    'by' => $actor['user_id'] ?? 'USR-06',
                    'tot' => ScmsMoneyQty::formatMoneyDb($totalCents),
                ]);

                if ($lines !== []) {
                    $insLine = $pdo->prepare(
                        'INSERT INTO purchase_order_line (po_id, ingredient_id, quantity_ordered, quantity_received, unit_cost, price_paid)
                         VALUES (:po, :iid, :q, 0, :c, NULL)',
                    );
                    foreach ($lines as [$iId, $qStr, $cStr]) {
                        $insLine->execute(['po' => $poId, 'iid' => $iId, 'q' => $qStr, 'c' => $cStr]);
                    }
                }

                return ['ok' => true, 'message' => "Created purchase order {$poId}."];
            }

            $bySupplier = [];
            $ingStmt = $pdo->prepare('SELECT preferred_supplier_id, unit_cost FROM ingredient WHERE ingredient_id = :id');
            foreach ($ingIds as $idx => $rawIngId) {
                $iId = trim((string) $rawIngId);
                $qMilli = isset($qtys[$idx]) ? ScmsMoneyQty::parseQty($qtys[$idx]) : null;
                if ($iId === '' || $qMilli === null || $qMilli <= 0) {
                    continue;
                }
                $ingStmt->execute(['id' => $iId]);
                $ingRow = $ingStmt->fetch();
                if (!is_array($ingRow)) {
                    continue;
                }
                $sId = (string) ($ingRow['preferred_supplier_id'] ?: 'SUP-01');
                $cCents = isset($costs[$idx]) ? ScmsMoneyQty::parseMoney($costs[$idx]) : null;
                if ($cCents === null || $cCents < 0) {
                    $cCents = ScmsMoneyQty::dbMoneyToCents($ingRow['unit_cost']);
                }
                $bySupplier[$sId][] = [$iId, $qMilli, $cCents];
            }

            if ($bySupplier === []) {
                return ['ok' => false, 'message' => 'Tick at least one ingredient with a quantity greater than 0.'];
            }

            $created = [];
            foreach ($bySupplier as $sId => $lines) {
                $poId = $this->support->nextSequenceId('scms_purchase_order_id_seq', 'PO-2026-', 4);
                $totalCents = 0;
                foreach ($lines as [, $qMilli, $cCents]) {
                    $totalCents += ScmsMoneyQty::lineCostFromMilli($qMilli, $cCents);
                }
                $pdo->prepare(
                    'INSERT INTO purchase_order (po_id, supplier_id, order_date, expected_date, status, notes, created_by, total_ordered, total_received)
                     VALUES (:id, :sup, :od, :ed, :st, :no, :by, :tot, 0)',
                )->execute([
                    'id' => $poId,
                    'sup' => $sId,
                    'od' => $orderDate,
                    'ed' => $expectedDateDb,
                    'st' => 'draft',
                    'no' => $notes,
                    'by' => $actor['user_id'] ?? 'USR-06',
                    'tot' => ScmsMoneyQty::formatMoneyDb($totalCents),
                ]);

                $insLine = $pdo->prepare(
                    'INSERT INTO purchase_order_line (po_id, ingredient_id, quantity_ordered, quantity_received, unit_cost, price_paid)
                     VALUES (:po, :iid, :q, 0, :c, NULL)',
                );
                foreach ($lines as [$iId, $qMilli, $cCents]) {
                    $insLine->execute([
                        'po' => $poId,
                        'iid' => $iId,
                        'q' => ScmsMoneyQty::formatQtyDb($qMilli),
                        'c' => ScmsMoneyQty::formatMoneyDb($cCents),
                    ]);
                }
                $created[] = $poId;
            }

            return ['ok' => true, 'message' => 'Created draft purchase order(s): ' . implode(', ', $created) . '.'];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, redirect?: string}
     */
    public function cancelPurchaseOrder(array $input): array
    {
        $poId = trim((string) ($input['po_id'] ?? ''));

        return $this->support->db()->transaction(static function (\PDO $pdo) use ($poId): array {
            $stmt = $pdo->prepare('SELECT * FROM purchase_order WHERE po_id = :id FOR UPDATE');
            $stmt->execute(['id' => $poId]);
            $po = $stmt->fetch();
            if (!is_array($po)) {
                return ['ok' => false, 'message' => 'Purchase order not found.'];
            }

            $lineStmt = $pdo->prepare('SELECT quantity_received FROM purchase_order_line WHERE po_id = :id ORDER BY ingredient_id ASC FOR UPDATE');
            $lineStmt->execute(['id' => $poId]);
            $anyLineReceived = false;
            foreach ($lineStmt->fetchAll() as $ln) {
                if (ScmsMoneyQty::dbQtyToMilli($ln['quantity_received']) > 0) {
                    $anyLineReceived = true;
                    break;
                }
            }

            $totalRecCents = ScmsMoneyQty::dbMoneyToCents($po['total_received']);
            if (!in_array((string) $po['status'], ['draft', 'sent'], true) || $totalRecCents > 0 || $anyLineReceived) {
                return [
                    'ok' => false,
                    'message' => "{$poId} cannot be cancelled because goods have already been received or it is no longer draft/sent.",
                    'redirect' => 'purchase-order-detail.html?id=' . urlencode($poId),
                ];
            }

            $pdo->prepare("UPDATE purchase_order SET status = 'cancelled' WHERE po_id = :id")->execute(['id' => $poId]);

            return [
                'ok' => true,
                'message' => "Purchase order {$poId} was cancelled.",
                'redirect' => 'purchase-order-detail.html?id=' . urlencode($poId),
            ];
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function receivePurchaseOrder(array $actor, array $input): array
    {
        $poId = trim((string) ($input['po_id'] ?? ''));
        $ingIds = is_array($input['ingredient_id'] ?? null) ? $input['ingredient_id'] : [];
        $qtys = is_array($input['quantity'] ?? null) ? $input['quantity'] : [];
        $costs = is_array($input['unit_cost'] ?? null) ? $input['unit_cost'] : [];
        $recDates = is_array($input['received_date'] ?? null) ? $input['received_date'] : [];
        $expDates = is_array($input['expiry_date'] ?? null) ? $input['expiry_date'] : [];

        return $this->support->db()->transaction(function (\PDO $pdo) use ($poId, $ingIds, $qtys, $costs, $recDates, $expDates, $actor): array {
            $poStmt = $pdo->prepare('SELECT * FROM purchase_order WHERE po_id = :id FOR UPDATE');
            $poStmt->execute(['id' => $poId]);
            $po = $poStmt->fetch();
            if (!is_array($po)) {
                return ['ok' => false, 'message' => 'Purchase order not found.'];
            }
            if (!in_array((string) $po['status'], ['draft', 'sent', 'partial'], true)) {
                return ['ok' => false, 'message' => "Purchase order {$poId} cannot receive goods in status {$po['status']}."];
            }

            $lineLock = $pdo->prepare('SELECT ingredient_id FROM purchase_order_line WHERE po_id = :po ORDER BY ingredient_id ASC FOR UPDATE');
            $lineLock->execute(['po' => $poId]);

            $uniqueIngs = [];
            foreach ($ingIds as $idx => $rawIngId) {
                $iId = trim((string) $rawIngId);
                $qMilli = isset($qtys[$idx]) ? ScmsMoneyQty::parseQty($qtys[$idx]) : null;
                if ($iId !== '' && $qMilli !== null && $qMilli > 0) {
                    $uniqueIngs[$iId] = true;
                }
            }
            $sortedIngIds = array_keys($uniqueIngs);
            sort($sortedIngIds, SORT_STRING);
            $ingLock = $pdo->prepare('SELECT ingredient_id FROM ingredient WHERE ingredient_id = :id FOR UPDATE');
            foreach ($sortedIngIds as $lockIngId) {
                $ingLock->execute(['id' => $lockIngId]);
            }

            $addedCents = 0;
            $receivedLines = 0;

            foreach ($ingIds as $idx => $rawIngId) {
                $iId = trim((string) $rawIngId);
                $qMilli = isset($qtys[$idx]) ? ScmsMoneyQty::parseQty($qtys[$idx]) : null;
                $cCents = isset($costs[$idx]) ? ScmsMoneyQty::parseMoney($costs[$idx]) : null;
                $rDate = trim((string) ($recDates[$idx] ?? ScmsService::TODAY));
                $eDate = trim((string) ($expDates[$idx] ?? ''));

                if ($iId === '' || $qMilli === null || $qMilli <= 0) {
                    continue;
                }
                if ($cCents === null || $cCents < 0 || !ScmsRepositorySupport::isValidDate($rDate) || !ScmsRepositorySupport::isValidDate($eDate) || $eDate < $rDate) {
                    return ['ok' => false, 'message' => 'Check unit cost, received date and expiry date (expiry must be on or after received date) for each received line.'];
                }

                $qStr = ScmsMoneyQty::formatQtyDb($qMilli);
                $cStr = ScmsMoneyQty::formatMoneyDb($cCents);

                $batchId = $this->support->nextSequenceId('scms_batch_id_seq', 'B-', 4);
                $pdo->prepare(
                    'INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date, po_id)
                     VALUES (:bid, :iid, :qty, :cost, :rec, :exp, :po)',
                )->execute([
                    'bid' => $batchId,
                    'iid' => $iId,
                    'qty' => $qStr,
                    'cost' => $cStr,
                    'rec' => $rDate,
                    'exp' => $eDate,
                    'po' => $poId,
                ]);

                $pdo->prepare(
                    'UPDATE purchase_order_line SET quantity_received = quantity_received + :q, price_paid = :cost WHERE po_id = :po AND ingredient_id = :iid',
                )->execute([
                    'q' => $qStr,
                    'cost' => $cStr,
                    'po' => $poId,
                    'iid' => $iId,
                ]);

                $pdo->prepare('UPDATE ingredient SET unit_cost = :cost WHERE ingredient_id = :iid')->execute([
                    'cost' => $cStr,
                    'iid' => $iId,
                ]);

                $txnId = $this->support->nextSequenceId('scms_transaction_id_seq', 'TXN-', 4);
                $pdo->prepare(
                    "INSERT INTO inventory_transaction (transaction_id, occurred_at, ingredient_id, type, quantity, unit_cost, reason, note, po_id, user_id)
                     VALUES (:tid, :now, :iid, 'stock_in', :qty, :cost, :reason, '', :po, :uid)",
                )->execute([
                    'tid' => $txnId,
                    'now' => $rDate . 'T11:30:00+08:00',
                    'iid' => $iId,
                    'qty' => $qStr,
                    'cost' => $cStr,
                    'reason' => "Delivery received {$poId}",
                    'po' => $poId,
                    'uid' => $actor['user_id'] ?? 'USR-05',
                ]);

                $addedCents += ScmsMoneyQty::lineCostFromMilli($qMilli, $cCents);
                $receivedLines++;
            }

            if ($receivedLines === 0) {
                return ['ok' => false, 'message' => 'Enter a received quantity greater than 0 for at least one line.'];
            }

            $remStmt = $pdo->prepare('SELECT COUNT(*) FROM purchase_order_line WHERE po_id = :po AND quantity_received < quantity_ordered');
            $remStmt->execute(['po' => $poId]);
            $newStatus = ((int) $remStmt->fetchColumn() === 0) ? 'received' : 'partial';

            $pdo->prepare(
                'UPDATE purchase_order SET status = :st, total_received = total_received + :add WHERE po_id = :po',
            )->execute([
                'st' => $newStatus,
                'add' => ScmsMoneyQty::formatMoneyDb($addedCents),
                'po' => $poId,
            ]);

            return ['ok' => true, 'message' => "Recorded delivery for {$poId} and added batches to stock."];
        });
    }
}
