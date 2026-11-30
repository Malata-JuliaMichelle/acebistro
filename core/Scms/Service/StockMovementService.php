<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Service;

use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;

/**
 * Stock movements (stock in, FIFO stock out, wastage, physical stock count/adjustment).
 * Uses exact integer Decimal math via ScmsMoneyQty and SELECT ... FOR UPDATE row locking.
 */
final class StockMovementService
{
    public function __construct(private readonly ScmsRepositorySupport $support)
    {
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string>}
     */
    public function stockIn(array $actor, array $input): array
    {
        $ingId = trim((string) ($input['ingredient_id'] ?? ''));
        $qtyMilli = ScmsMoneyQty::parseQty($input['quantity_received'] ?? '');
        $costCents = ScmsMoneyQty::parseMoney($input['unit_cost'] ?? '');
        $receivedOn = trim((string) ($input['received_on'] ?? ScmsService::TODAY));
        $expiryDate = trim((string) ($input['expiry_date'] ?? ''));
        $poId = trim((string) ($input['po_id'] ?? ''));
        $note = trim((string) ($input['note'] ?? ''));

        $errors = [];
        if ($ingId === '') {
            $errors['in-ingredient'] = 'Choose an ingredient.';
        }
        if ($qtyMilli === null || $qtyMilli <= 0) {
            $errors['in-qty'] = 'Enter a quantity received greater than 0.';
        }
        if ($costCents === null || $costCents < 0) {
            $errors['in-cost'] = 'Enter the unit cost in pesos (0 or more).';
        }
        if (!ScmsRepositorySupport::isValidDate($receivedOn)) {
            $errors['in-received'] = 'Enter the date received.';
        }
        if (!ScmsRepositorySupport::isValidDate($expiryDate)) {
            $errors['in-expiry'] = 'Enter the expiry date.';
        } elseif (ScmsRepositorySupport::isValidDate($receivedOn) && $expiryDate < $receivedOn) {
            $errors['in-expiry'] = 'Expiry date must be on or after the received date.';
        }
        if (mb_strlen($note) > 200) {
            $errors['in-note'] = 'The note is too long (200 characters at most).';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Could not record stock in. Check the highlighted fields.', 'errors' => $errors];
        }

        $qtyStr = ScmsMoneyQty::formatQtyDb($qtyMilli ?? 0);
        $costStr = ScmsMoneyQty::formatMoneyDb($costCents ?? 0);

        return $this->support->db()->transaction(function (\PDO $pdo) use ($ingId, $qtyStr, $costStr, $receivedOn, $expiryDate, $poId, $note, $actor): array {
            $ingLock = $pdo->prepare('SELECT ingredient_id FROM ingredient WHERE ingredient_id = :id FOR UPDATE');
            $ingLock->execute(['id' => $ingId]);
            if ($ingLock->fetchColumn() === false) {
                return ['ok' => false, 'message' => 'Ingredient not found.'];
            }

            $batchId = $this->support->nextSequenceId('scms_batch_id_seq', 'B-', 4);
            $pdo->prepare(
                'INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date, po_id)
                 VALUES (:bid, :iid, :qty, :cost, :rec, :exp, :po)',
            )->execute([
                'bid' => $batchId,
                'iid' => $ingId,
                'qty' => $qtyStr,
                'cost' => $costStr,
                'rec' => $receivedOn,
                'exp' => $expiryDate,
                'po' => $poId !== '' ? $poId : null,
            ]);

            $pdo->prepare('UPDATE ingredient SET unit_cost = :cost WHERE ingredient_id = :iid')->execute([
                'cost' => $costStr,
                'iid' => $ingId,
            ]);

            $txnId = $this->support->nextSequenceId('scms_transaction_id_seq', 'TXN-', 4);
            $reason = $poId !== '' ? "Delivery received {$poId}" : 'Walk-in stock in';
            $pdo->prepare(
                "INSERT INTO inventory_transaction (transaction_id, occurred_at, ingredient_id, type, quantity, unit_cost, reason, note, po_id, user_id)
                 VALUES (:tid, :now, :iid, 'stock_in', :qty, :cost, :reason, :note, :po, :uid)",
            )->execute([
                'tid' => $txnId,
                'now' => $receivedOn . 'T11:30:00+08:00',
                'iid' => $ingId,
                'qty' => $qtyStr,
                'cost' => $costStr,
                'reason' => $reason,
                'note' => $note,
                'po' => $poId !== '' ? $poId : null,
                'uid' => $actor['user_id'] ?? 'USR-05',
            ]);

            return ['ok' => true, 'message' => 'Stock in recorded and new batch added.'];
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function stockDeduction(array $actor, array $input, bool $isWastage): array
    {
        $ingId = trim((string) ($input['ingredient_id'] ?? ''));
        $qtyField = $isWastage ? 'quantity_wasted' : 'quantity_used';
        $deductMilli = ScmsMoneyQty::parseQty($input[$qtyField] ?? '');
        $reason = trim((string) ($input['reason'] ?? ''));
        $note = trim((string) ($input['note'] ?? ''));

        if ($ingId === '' || $deductMilli === null || $deductMilli <= 0) {
            return ['ok' => false, 'message' => 'Enter a valid ingredient and quantity greater than 0.'];
        }
        if ($reason === '' || mb_strlen($note) > 200) {
            return ['ok' => false, 'message' => 'Enter a reason and a note of at most 200 characters.'];
        }

        return $this->support->db()->transaction(function (\PDO $pdo) use ($ingId, $deductMilli, $reason, $note, $isWastage, $actor): array {
            $ingLock = $pdo->prepare('SELECT ingredient_id FROM ingredient WHERE ingredient_id = :id FOR UPDATE');
            $ingLock->execute(['id' => $ingId]);
            if ($ingLock->fetchColumn() === false) {
                return ['ok' => false, 'message' => 'Ingredient not found.'];
            }

            $stmt = $pdo->prepare(
                'SELECT * FROM inventory_batch WHERE ingredient_id = :id AND current_quantity > 0 AND expiry_date >= :today ORDER BY expiry_date ASC, batch_id ASC FOR UPDATE',
            );
            $stmt->execute(['id' => $ingId, 'today' => ScmsService::TODAY]);
            $batches = $stmt->fetchAll();

            $totalUsableMilli = 0;
            foreach ($batches as $b) {
                $totalUsableMilli += ScmsMoneyQty::dbQtyToMilli($b['current_quantity']);
            }

            if ($deductMilli > $totalUsableMilli) {
                return [
                    'ok' => false,
                    'message' => sprintf(
                        'Cannot deduct %s: only %s is available in usable stock.',
                        ScmsMoneyQty::formatQtyTrimmed($deductMilli),
                        ScmsMoneyQty::formatQtyTrimmed($totalUsableMilli),
                    ),
                ];
            }

            $remainingMilli = $deductMilli;
            $latestCostCents = 0;
            foreach ($batches as $b) {
                if ($remainingMilli <= 0) {
                    break;
                }
                $availMilli = ScmsMoneyQty::dbQtyToMilli($b['current_quantity']);
                $latestCostCents = ScmsMoneyQty::dbMoneyToCents($b['unit_cost']);
                $takeMilli = min($availMilli, $remainingMilli);
                $newMilli = $availMilli - $takeMilli;
                if ($newMilli < 0) {
                    throw new \RuntimeException('Stock cannot become negative.');
                }
                $pdo->prepare('UPDATE inventory_batch SET current_quantity = :q WHERE batch_id = :bid')->execute([
                    'q' => ScmsMoneyQty::formatQtyDb($newMilli),
                    'bid' => $b['batch_id'],
                ]);
                $remainingMilli -= $takeMilli;
            }

            $txnId = $this->support->nextSequenceId('scms_transaction_id_seq', 'TXN-', 4);
            $pdo->prepare(
                'INSERT INTO inventory_transaction (transaction_id, occurred_at, ingredient_id, type, quantity, unit_cost, reason, note, user_id)
                 VALUES (:tid, :now, :iid, :type, :qty, :cost, :reason, :note, :uid)',
            )->execute([
                'tid' => $txnId,
                'now' => ScmsService::TODAY . 'T11:30:00+08:00',
                'iid' => $ingId,
                'type' => $isWastage ? 'wastage' : 'stock_out',
                'qty' => ScmsMoneyQty::formatQtyDb(-$deductMilli),
                'cost' => $isWastage ? ScmsMoneyQty::formatMoneyDb($latestCostCents) : null,
                'reason' => $reason,
                'note' => $note,
                'uid' => $actor['user_id'] ?? 'USR-05',
            ]);

            return [
                'ok' => true,
                'message' => $isWastage ? 'Wastage recorded and deducted from stock.' : 'Stock out recorded.',
            ];
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function stockCount(array $actor, array $input): array
    {
        $ingId = trim((string) ($input['ingredient_id'] ?? ''));
        $countedMilli = ScmsMoneyQty::parseQty($input['counted_quantity'] ?? '');
        $adjType = trim((string) ($input['adjustment_type'] ?? 'count'));
        $reason = trim((string) ($input['reason'] ?? 'Stock count'));

        if ($ingId === '' || $countedMilli === null || $countedMilli < 0) {
            return ['ok' => false, 'message' => 'Enter a counted quantity of 0 or more.'];
        }
        if (!in_array($adjType, ['count', 'adjustment'], true)) {
            $adjType = 'count';
        }
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Enter a reason for the stock count or adjustment.'];
        }

        return $this->support->db()->transaction(function (\PDO $pdo) use ($ingId, $countedMilli, $adjType, $reason, $actor): array {
            $ingLock = $pdo->prepare('SELECT ingredient_id FROM ingredient WHERE ingredient_id = :id FOR UPDATE');
            $ingLock->execute(['id' => $ingId]);
            if ($ingLock->fetchColumn() === false) {
                return ['ok' => false, 'message' => 'Ingredient not found.'];
            }

            $stmt = $pdo->prepare(
                'SELECT * FROM inventory_batch WHERE ingredient_id = :id AND current_quantity > 0 AND expiry_date >= :today ORDER BY expiry_date ASC, batch_id ASC FOR UPDATE',
            );
            $stmt->execute(['id' => $ingId, 'today' => ScmsService::TODAY]);
            $batches = $stmt->fetchAll();

            $systemMilli = 0;
            foreach ($batches as $b) {
                $systemMilli += ScmsMoneyQty::dbQtyToMilli($b['current_quantity']);
            }
            $deltaMilli = $countedMilli - $systemMilli;

            if ($deltaMilli < 0) {
                $toRemove = abs($deltaMilli);
                foreach ($batches as $b) {
                    if ($toRemove <= 0) {
                        break;
                    }
                    $avail = ScmsMoneyQty::dbQtyToMilli($b['current_quantity']);
                    $take = min($avail, $toRemove);
                    $pdo->prepare('UPDATE inventory_batch SET current_quantity = :q WHERE batch_id = :bid')->execute([
                        'q' => ScmsMoneyQty::formatQtyDb($avail - $take),
                        'bid' => $b['batch_id'],
                    ]);
                    $toRemove -= $take;
                }
            } elseif ($deltaMilli > 0) {
                if ($batches !== []) {
                    $last = $batches[count($batches) - 1];
                    $lastQty = ScmsMoneyQty::dbQtyToMilli($last['current_quantity']);
                    $pdo->prepare('UPDATE inventory_batch SET current_quantity = :q WHERE batch_id = :bid')->execute([
                        'q' => ScmsMoneyQty::formatQtyDb($lastQty + $deltaMilli),
                        'bid' => $last['batch_id'],
                    ]);
                } else {
                    $batchId = $this->support->nextSequenceId('scms_batch_id_seq', 'B-', 4);
                    $pdo->prepare(
                        'INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date)
                         VALUES (:bid, :iid, :qty, 0, :rec, :exp)',
                    )->execute([
                        'bid' => $batchId,
                        'iid' => $ingId,
                        'qty' => ScmsMoneyQty::formatQtyDb($deltaMilli),
                        'rec' => ScmsService::TODAY,
                        'exp' => '2026-12-06',
                    ]);
                }
            }

            $txnId = $this->support->nextSequenceId('scms_transaction_id_seq', 'TXN-', 4);
            $pdo->prepare(
                'INSERT INTO inventory_transaction (transaction_id, occurred_at, ingredient_id, type, quantity, unit_cost, reason, note, user_id)
                 VALUES (:tid, :now, :iid, :type, :qty, NULL, :reason, :note, :uid)',
            )->execute([
                'tid' => $txnId,
                'now' => ScmsService::TODAY . 'T11:30:00+08:00',
                'iid' => $ingId,
                'type' => $adjType,
                'qty' => ScmsMoneyQty::formatQtyDb($deltaMilli),
                'reason' => $reason,
                'note' => '',
                'uid' => $actor['user_id'] ?? 'USR-05',
            ]);

            return ['ok' => true, 'message' => 'Stock count saved.'];
        });
    }
}
