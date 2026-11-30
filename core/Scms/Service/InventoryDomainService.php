<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Service;

use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;
use Gfh\Core\Support\Decimal;

/**
 * Ingredient catalog, stock status computation, and reorder thresholds for Ace Bistro SCMS.
 * Uses exact integer Decimal math via ScmsMoneyQty.
 */
final class InventoryDomainService
{
    public function __construct(private readonly ScmsRepositorySupport $support)
    {
    }

    /**
     * @return array{
     *   low_count: int,
     *   near_count: int,
     *   po_count: int,
     *   low_items: list<array<string, mixed>>,
     *   near_items: list<array<string, mixed>>,
     *   po_items: list<array<string, mixed>>
     * }
     */
    public function alertCounts(): array
    {
        $ings = $this->ingredientsWithStock();
        $low = 0;
        $near = 0;
        $lowItems = [];
        $nearItems = [];
        foreach ($ings as $ing) {
            if (in_array($ing['status_key'], ['out', 'critical', 'low'], true)) {
                $low++;
                $lowItems[] = $ing;
            } elseif ($ing['status_key'] === 'near') {
                $near++;
                $nearItems[] = $ing;
            }
        }
        $poItems = $this->support->pdo()->query(
            "SELECT po.*, s.name AS supplier_name FROM purchase_order po JOIN supplier s ON s.supplier_id = po.supplier_id WHERE po.status IN ('draft', 'sent', 'partial') ORDER BY po.po_id DESC",
        )->fetchAll();

        return [
            'low_count' => $low,
            'near_count' => $near,
            'po_count' => count($poItems),
            'low_items' => $lowItems,
            'near_items' => $nearItems,
            'po_items' => $poItems,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function ingredientsWithStock(bool $includeInactive = false): array
    {
        $settings = $this->support->settings();
        $critPctInt = max(1, min(100, (int) ($settings['critical_threshold_pct'] ?? 50)));
        $wellMilli = ScmsMoneyQty::parseQty($settings['well_stocked_multiple'] ?? '2') ?? 2000;
        if ($wellMilli <= 0) {
            $wellMilli = 2000;
        }

        $where = $includeInactive ? '' : 'WHERE i.is_active = true';
        $ings = $this->support->pdo()->query(
            "SELECT i.*, s.name AS supplier_name FROM ingredient i LEFT JOIN supplier s ON s.supplier_id = i.preferred_supplier_id {$where} ORDER BY i.name ASC",
        )->fetchAll();

        $batchStmt = $this->support->pdo()->prepare(
            'SELECT * FROM inventory_batch WHERE ingredient_id = :id AND current_quantity > 0 AND expiry_date >= :today ORDER BY expiry_date ASC, batch_id ASC',
        );
        $incStmt = $this->support->pdo()->prepare(
            "SELECT pol.po_id, (pol.quantity_ordered - pol.quantity_received) AS incoming_qty, po.expected_date, po.status
             FROM purchase_order_line pol
             JOIN purchase_order po ON po.po_id = pol.po_id
             WHERE pol.ingredient_id = :id AND po.status IN ('sent', 'partial') AND (pol.quantity_ordered - pol.quantity_received) > 0
             ORDER BY po.expected_date ASC LIMIT 1",
        );

        $todayTs = (int) strtotime(ScmsService::TODAY);
        $result = [];

        foreach ($ings as $ing) {
            $id = (string) $ing['ingredient_id'];
            $batchStmt->execute(['id' => $id, 'today' => ScmsService::TODAY]);
            $batches = $batchStmt->fetchAll();

            $usableMilli = 0;
            $nearestExpiry = null;
            $nearBatch = null;
            $nearWindow = (int) $ing['near_expiry_days'];

            foreach ($batches as $b) {
                $usableMilli += ScmsMoneyQty::dbQtyToMilli($b['current_quantity']);
                $exp = (string) $b['expiry_date'];
                if ($nearestExpiry === null || $exp < $nearestExpiry) {
                    $nearestExpiry = $exp;
                }
                $daysLeft = intdiv((int) strtotime($exp) - $todayTs, 86400);
                if ($daysLeft >= 0 && $daysLeft <= $nearWindow && $nearBatch === null) {
                    $nearBatch = $b + ['days_left' => $daysLeft];
                }
            }

            $reorderMilli = ScmsMoneyQty::dbQtyToMilli($ing['reorder_level']);
            $critMilli = Decimal::mulDiv($reorderMilli, $critPctInt, 100);

            if ($usableMilli <= 0) {
                $usableMilli = 0;
                $statusKey = 'out';
                $statusLabel = 'Out of Stock';
                $priorityOrder = 1;
            } elseif ($usableMilli <= $critMilli) {
                $statusKey = 'critical';
                $statusLabel = 'Critical';
                $priorityOrder = 2;
            } elseif ($usableMilli <= $reorderMilli) {
                $statusKey = 'low';
                $statusLabel = 'Low stock';
                $priorityOrder = 3;
            } elseif ($nearBatch !== null) {
                $statusKey = 'near';
                $statusLabel = 'Near-Expiry';
                $priorityOrder = 4;
            } else {
                $statusKey = 'ok';
                $statusLabel = 'OK';
                $priorityOrder = 5;
            }

            $wellTargetMilli = Decimal::mulDiv($reorderMilli, $wellMilli, 1000);
            $denomMilli = $wellTargetMilli > 0 ? $wellTargetMilli : 1000;
            $barTenths = min(1000, Decimal::mulDiv($usableMilli, 1000, $denomMilli));
            $wellStocked = $reorderMilli > 0 && $usableMilli >= $wellTargetMilli;

            $incStmt->execute(['id' => $id]);
            $incoming = $incStmt->fetch();

            $ing['usable_milli'] = $usableMilli;
            $ing['usable_stock'] = ScmsMoneyQty::formatQtyDb($usableMilli);
            $ing['nearest_expiry'] = $nearestExpiry;
            $ing['near_batch'] = $nearBatch;
            $ing['status_key'] = $statusKey;
            $ing['status_label'] = $statusLabel;
            $ing['priority_order'] = $priorityOrder;
            $ing['bar_pct'] = Decimal::format($barTenths, 1);
            $ing['well_stocked'] = $wellStocked;
            $ing['incoming'] = is_array($incoming) ? $incoming : null;
            $ing['batches'] = $batches;

            $result[] = $ing;
        }

        usort($result, static function (array $a, array $b): int {
            if ($a['priority_order'] !== $b['priority_order']) {
                return $a['priority_order'] <=> $b['priority_order'];
            }

            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $result;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string>}
     */
    public function createIngredient(array $actor, array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $unit = trim((string) ($input['unit'] ?? ''));
        $reorderRaw = trim((string) ($input['reorder_level'] ?? ''));
        $nearRaw = trim((string) ($input['near_expiry_days'] ?? '3'));
        $supId = trim((string) ($input['preferred_supplier_id'] ?? ''));
        $openQtyRaw = trim((string) ($input['opening_quantity'] ?? ''));
        $expiryDate = trim((string) ($input['expiry_date'] ?? ''));

        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a value for ingredient name (100 characters at most).';
        }
        if ($category === '') {
            $errors['category'] = 'Choose one.';
        }
        if ($unit === '') {
            $errors['unit'] = 'Choose one.';
        }
        $reorderMilli = ScmsMoneyQty::parseQty($reorderRaw);
        if ($reorderMilli === null || $reorderMilli < 0 || $reorderMilli > 9999000) {
            $errors['reorder_level'] = 'Enter 0 or more (up to 3 decimals).';
        }
        if ($nearRaw === '' || !ctype_digit($nearRaw) || (int) $nearRaw < 1 || (int) $nearRaw > 365) {
            $errors['near_expiry_days'] = 'Enter a whole number from 1 to 365.';
        }

        $openMilli = 0;
        if ($openQtyRaw !== '') {
            $parsedOpen = ScmsMoneyQty::parseQty($openQtyRaw);
            if ($parsedOpen === null || $parsedOpen < 0 || $parsedOpen > 99999000) {
                $errors['opening_quantity'] = 'Enter 0 or more (up to 3 decimals).';
            } else {
                $openMilli = $parsedOpen;
                if ($openMilli > 0 && (!ScmsRepositorySupport::isValidDate($expiryDate) || $expiryDate < ScmsService::TODAY)) {
                    $errors['expiry_date'] = 'Enter an expiry date on or after the received date.';
                }
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Some fields need your attention.', 'errors' => $errors];
        }

        $ingId = $this->support->nextSequenceId('scms_ingredient_id_seq', 'ING-', 2);
        $reorderStr = ScmsMoneyQty::formatQtyDb($reorderMilli ?? 0);

        $this->support->db()->transaction(function (\PDO $pdo) use ($ingId, $name, $category, $unit, $reorderStr, $nearRaw, $supId, $openMilli, $expiryDate, $actor): void {
            $pdo->prepare(
                'INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost, is_active)
                 VALUES (:id, :n, :c, :u, :r, :ne, :sup, 0, true)',
            )->execute([
                'id' => $ingId,
                'n' => $name,
                'c' => $category,
                'u' => $unit,
                'r' => $reorderStr,
                'ne' => (int) $nearRaw,
                'sup' => $supId !== '' ? $supId : null,
            ]);

            if ($openMilli > 0) {
                $qtyStr = ScmsMoneyQty::formatQtyDb($openMilli);
                $batchId = $this->support->nextSequenceId('scms_batch_id_seq', 'B-', 4);
                $pdo->prepare(
                    'INSERT INTO inventory_batch (batch_id, ingredient_id, current_quantity, unit_cost, received_on, expiry_date)
                     VALUES (:bid, :iid, :qty, 0, :rec, :exp)',
                )->execute([
                    'bid' => $batchId,
                    'iid' => $ingId,
                    'qty' => $qtyStr,
                    'rec' => ScmsService::TODAY,
                    'exp' => $expiryDate,
                ]);

                $txnId = $this->support->nextSequenceId('scms_transaction_id_seq', 'TXN-', 4);
                $pdo->prepare(
                    "INSERT INTO inventory_transaction (transaction_id, occurred_at, ingredient_id, type, quantity, unit_cost, reason, note, user_id)
                     VALUES (:tid, :now, :iid, 'stock_in', :qty, 0, 'Opening stock', '', :uid)",
                )->execute([
                    'tid' => $txnId,
                    'now' => ScmsService::TODAY . 'T11:30:00+08:00',
                    'iid' => $ingId,
                    'qty' => $qtyStr,
                    'uid' => $actor['user_id'] ?? 'USR-01',
                ]);
            }
        });

        return ['ok' => true, 'message' => "Added ingredient {$name}."];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, redirect?: string, errors?: array<string, string>}
     */
    public function updateIngredient(array $input): array
    {
        $ingId = trim((string) ($input['ingredient_id'] ?? ''));
        $stmt = $this->support->pdo()->prepare('SELECT * FROM ingredient WHERE ingredient_id = :id');
        $stmt->execute(['id' => $ingId]);
        if (!is_array($stmt->fetch())) {
            return ['ok' => false, 'message' => 'Ingredient not found.'];
        }

        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $unit = trim((string) ($input['unit'] ?? ''));
        $reorderRaw = trim((string) ($input['reorder_level'] ?? ''));
        $nearRaw = trim((string) ($input['near_expiry_days'] ?? '3'));
        $supId = trim((string) ($input['preferred_supplier_id'] ?? ''));
        $isActive = isset($input['is_active']) && ((string) $input['is_active'] === '1');

        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a value for ingredient name.';
        }
        if ($category === '') {
            $errors['category'] = 'Choose one.';
        }
        if ($unit === '') {
            $errors['unit'] = 'Choose one.';
        }
        $reorderMilli = ScmsMoneyQty::parseQty($reorderRaw);
        if ($reorderMilli === null || $reorderMilli < 0 || $reorderMilli > 9999000) {
            $errors['reorder_level'] = 'Enter 0 or more (up to 3 decimals).';
        }
        if ($nearRaw === '' || !ctype_digit($nearRaw) || (int) $nearRaw < 1 || (int) $nearRaw > 365) {
            $errors['near_expiry_days'] = 'Enter a whole number from 1 to 365.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Some fields need your attention.', 'errors' => $errors];
        }

        $this->support->pdo()->prepare(
            'UPDATE ingredient SET name = :n, category = :c, unit = :u, reorder_level = :r, near_expiry_days = :ne, preferred_supplier_id = :sup, is_active = :act WHERE ingredient_id = :id',
        )->execute([
            'n' => $name,
            'c' => $category,
            'u' => $unit,
            'r' => ScmsMoneyQty::formatQtyDb($reorderMilli ?? 0),
            'ne' => (int) $nearRaw,
            'sup' => $supId !== '' ? $supId : null,
            'act' => ScmsRepositorySupport::pgBool($isActive),
            'id' => $ingId,
        ]);

        return [
            'ok' => true,
            'message' => "Updated {$name}.",
            'redirect' => 'inventory-item.html?id=' . urlencode($ingId),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function archiveOrStatusIngredient(array $input): array
    {
        $ingId = trim((string) ($input['ingredient_id'] ?? ''));
        $stmt = $this->support->pdo()->prepare('SELECT * FROM ingredient WHERE ingredient_id = :id');
        $stmt->execute(['id' => $ingId]);
        $existing = $stmt->fetch();
        if (!is_array($existing)) {
            return ['ok' => false, 'message' => 'Ingredient not found.'];
        }

        if (trim((string) ($input['action'] ?? '')) === 'delete') {
            $linked = $this->support->countWhere('recipe_item', 'ingredient_id = :id', ['id' => $ingId]) > 0
                || $this->support->countWhere('inventory_transaction', 'ingredient_id = :id', ['id' => $ingId]) > 0
                || $this->support->countWhere('purchase_order_line', 'ingredient_id = :id', ['id' => $ingId]) > 0
                || $this->support->countWhere('supplier_price_history', 'ingredient_id = :id', ['id' => $ingId]) > 0;
            if (!$linked) {
                $this->support->pdo()->prepare('DELETE FROM inventory_batch WHERE ingredient_id = :id')->execute(['id' => $ingId]);
                $this->support->pdo()->prepare('DELETE FROM supplier_item WHERE ingredient_id = :id')->execute(['id' => $ingId]);
                $this->support->pdo()->prepare('DELETE FROM ingredient WHERE ingredient_id = :id')->execute(['id' => $ingId]);

                return ['ok' => true, 'message' => "{$existing['name']} was deleted."];
            }
        }

        $isActive = isset($input['is_active']) && ((string) $input['is_active'] === '1');
        $this->support->pdo()->prepare('UPDATE ingredient SET is_active = :a WHERE ingredient_id = :id')->execute([
            'a' => ScmsRepositorySupport::pgBool($isActive),
            'id' => $ingId,
        ]);

        return [
            'ok' => true,
            'message' => $isActive ? "{$existing['name']} was restored." : "{$existing['name']} was archived.",
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, redirect?: string}
     */
    public function updateReorderLevel(array $input): array
    {
        $ingId = trim((string) ($input['ingredient_id'] ?? ''));
        $reorderMilli = ScmsMoneyQty::parseQty($input['reorder_level'] ?? '');
        if ($ingId === '' || $reorderMilli === null || $reorderMilli < 0 || $reorderMilli > 9999000) {
            return ['ok' => false, 'message' => 'Enter a valid reorder level (0 to 9,999).'];
        }

        $stmt = $this->support->pdo()->prepare('UPDATE ingredient SET reorder_level = :r WHERE ingredient_id = :id');
        $stmt->execute(['r' => ScmsMoneyQty::formatQtyDb($reorderMilli), 'id' => $ingId]);

        return [
            'ok' => true,
            'message' => 'Reorder level updated.',
            'redirect' => 'inventory-item.html?id=' . urlencode($ingId),
        ];
    }
}
