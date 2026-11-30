<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Service;

use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;
use Gfh\Core\Support\Decimal;

/**
 * Menu & recipe CRUD and POS customer order recording / cancellation with FIFO stock deduction.
 */
final class MenuAndOrderService
{
    public function __construct(
        private readonly ScmsRepositorySupport $support,
        private readonly StockMovementService $stockMovements,
        private readonly string $publicDishDir = '',
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $files
     * @return array{ok: bool, message: string}
     */
    public function saveMenuItem(array $input, array $files, bool $isUpdate): array
    {
        $itemId = $isUpdate ? trim((string) ($input['item_id'] ?? '')) : $this->support->nextSequenceId('scms_menu_item_id_seq', 'MNU-', 2);
        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $priceCents = ScmsMoneyQty::parseMoney($input['price'] ?? '');
        $prepRaw = trim((string) ($input['prep_minutes'] ?? ''));
        $avail = isset($input['availability']) && ((string) $input['availability'] === '1');
        $removeImage = ((string) ($input['remove_image'] ?? '')) === '1';

        if ($name === '' || mb_strlen($name) > 100) {
            return ['ok' => false, 'message' => 'Enter a dish name (up to 100 characters).'];
        }
        if ($category === '') {
            return ['ok' => false, 'message' => 'Choose a dish category.'];
        }
        if ($priceCents === null || $priceCents < 0 || $priceCents > 9999999) {
            return ['ok' => false, 'message' => 'Enter a valid dish price (0 to 99,999.99).'];
        }
        if ($prepRaw === '' || !ctype_digit($prepRaw) || (int) $prepRaw < 1 || (int) $prepRaw > 240) {
            return ['ok' => false, 'message' => 'Enter preparation time in minutes (1 to 240).'];
        }

        $imagePath = 'assets/img/dishes/placeholder.svg';
        if ($isUpdate) {
            $stmt = $this->support->pdo()->prepare('SELECT * FROM menu_item WHERE item_id = :id');
            $stmt->execute(['id' => $itemId]);
            $existing = $stmt->fetch();
            if (!is_array($existing)) {
                return ['ok' => false, 'message' => 'Menu item not found.'];
            }
            $imagePath = $removeImage ? 'assets/img/dishes/placeholder.svg' : (string) $existing['image_path'];
        }

        if (isset($files['image']) && is_array($files['image']) && (($files['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)) {
            $file = $files['image'];
            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
                return ['ok' => false, 'message' => 'Dish image must be up to 2 MB.'];
            }
            $tmp = (string) ($file['tmp_name'] ?? '');
            $info = $tmp !== '' && is_file($tmp) ? @getimagesize($tmp) : false;
            $mime = is_array($info) ? ($info['mime'] ?? '') : '';
            $ext = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => '',
            };
            if ($ext === '') {
                return ['ok' => false, 'message' => 'Dish picture must be a real JPEG, PNG or WebP image.'];
            }
            $fileName = strtolower($itemId) . '.' . $ext;
            if ($this->publicDishDir !== '') {
                if (!is_dir($this->publicDishDir)) {
                    @mkdir($this->publicDishDir, 0775, true);
                }
                @copy($tmp, $this->publicDishDir . '/' . $fileName);
            }
            $imagePath = 'assets/img/dishes/' . $fileName;
        }

        $ingIds = is_array($input['ingredient_id'] ?? null) ? $input['ingredient_id'] : [];
        $qtys = is_array($input['quantity_used'] ?? null) ? $input['quantity_used'] : [];
        $priceStr = ScmsMoneyQty::formatMoneyDb($priceCents);

        $this->support->db()->transaction(static function (\PDO $pdo) use ($isUpdate, $itemId, $name, $category, $priceStr, $prepRaw, $avail, $imagePath, $ingIds, $qtys): void {
            if ($isUpdate) {
                $pdo->prepare(
                    'UPDATE menu_item SET name = :n, category = :c, price = :p, prep_minutes = :prep, availability = :av, image_path = :img WHERE item_id = :id',
                )->execute([
                    'n' => $name,
                    'c' => $category,
                    'p' => $priceStr,
                    'prep' => (int) $prepRaw,
                    'av' => ScmsRepositorySupport::pgBool($avail),
                    'img' => $imagePath,
                    'id' => $itemId,
                ]);
            } else {
                $pdo->prepare(
                    'INSERT INTO menu_item (item_id, name, category, price, prep_minutes, availability, image_path, is_active)
                     VALUES (:id, :n, :c, :p, :prep, :av, :img, true)',
                )->execute([
                    'id' => $itemId,
                    'n' => $name,
                    'c' => $category,
                    'p' => $priceStr,
                    'prep' => (int) $prepRaw,
                    'av' => ScmsRepositorySupport::pgBool($avail),
                    'img' => $imagePath,
                ]);
            }

            if ($ingIds !== []) {
                $pdo->prepare('DELETE FROM recipe_item WHERE item_id = :id')->execute(['id' => $itemId]);
                $ins = $pdo->prepare('INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES (:mid, :iid, :q, :note)');
                foreach ($ingIds as $idx => $rawIngId) {
                    $iId = trim((string) $rawIngId);
                    $qTenThou = isset($qtys[$idx]) ? ScmsMoneyQty::parseRecipeQty($qtys[$idx]) : null;
                    if ($iId !== '' && $qTenThou !== null && $qTenThou > 0) {
                        $ins->execute(['mid' => $itemId, 'iid' => $iId, 'q' => ScmsMoneyQty::formatRecipeDb($qTenThou), 'note' => '']);
                    }
                }
            }
        });

        return ['ok' => true, 'message' => $isUpdate ? "Updated {$name}." : "Added {$name} to the menu."];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function deleteMenuItem(array $input): array
    {
        $itemId = trim((string) ($input['item_id'] ?? ''));
        $stmt = $this->support->pdo()->prepare('SELECT * FROM menu_item WHERE item_id = :id');
        $stmt->execute(['id' => $itemId]);
        $dish = $stmt->fetch();
        if (!is_array($dish)) {
            return ['ok' => false, 'message' => 'Dish not found.'];
        }

        $action = trim((string) ($input['action'] ?? 'archive'));
        $dishName = (string) $dish['name'];
        $orderedBefore = $this->support->countWhere('customer_order', 'lines_data LIKE :pat', ['pat' => '%|' . $dishName . '|%']) > 0;

        if ($action === 'archive' || $orderedBefore) {
            $this->support->pdo()->prepare('UPDATE menu_item SET is_active = false, availability = false WHERE item_id = :id')->execute(['id' => $itemId]);

            return ['ok' => true, 'message' => "{$dishName} was archived."];
        }

        $this->support->pdo()->prepare('DELETE FROM recipe_item WHERE item_id = :id')->execute(['id' => $itemId]);
        $this->support->pdo()->prepare('DELETE FROM menu_item WHERE item_id = :id')->execute(['id' => $itemId]);

        return ['ok' => true, 'message' => "{$dishName} was deleted."];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, order_id?: string}
     */
    public function recordOrder(array $actor, array $input): array
    {
        $rawOrderType = (string) ($input['order_type'] ?? 'dine-in');
        $orderType = in_array($rawOrderType, ['dine-in', 'take-out'], true) ? $rawOrderType : 'dine-in';
        $paymentMethod = trim((string) ($input['payment_method'] ?? 'Cash'));
        if ($paymentMethod === '') {
            $paymentMethod = 'Cash';
        }
        $itemIds = is_array($input['item_id'] ?? null) ? $input['item_id'] : [];
        $qtys = is_array($input['quantity'] ?? null) ? $input['quantity'] : [];

        if ($itemIds === []) {
            return ['ok' => false, 'message' => 'Select at least one menu item for the order.'];
        }

        try {
            return $this->support->db()->transaction(function (\PDO $pdo) use ($actor, $orderType, $paymentMethod, $itemIds, $qtys): array {
                $dishStmt = $pdo->prepare('SELECT * FROM menu_item WHERE item_id = :id AND is_active = true');
                $recStmt = $pdo->prepare('SELECT * FROM recipe_item WHERE item_id = :id');

                $orderLines = [];
                $summaryParts = [];
                $dataParts = [];
                $totalCents = 0;
                /** @var array<string, int> $requiredTenThou */
                $requiredTenThou = [];

                foreach ($itemIds as $idx => $rawItemId) {
                    $mId = trim((string) $rawItemId);
                    $qtyRaw = isset($qtys[$idx]) ? trim((string) $qtys[$idx]) : '';
                    $qty = ctype_digit($qtyRaw) ? (int) $qtyRaw : 0;
                    if ($mId === '' || $qty <= 0) {
                        continue;
                    }
                    $dishStmt->execute(['id' => $mId]);
                    $dish = $dishStmt->fetch();
                    if (!is_array($dish)) {
                        return ['ok' => false, 'message' => "Menu item {$mId} was not found."];
                    }
                    $dName = (string) $dish['name'];
                    $dPriceCents = ScmsMoneyQty::dbMoneyToCents($dish['price']);
                    $totalCents += Decimal::mul($qty, $dPriceCents);
                    $orderLines[] = ['item_id' => $mId, 'name' => $dName, 'qty' => $qty, 'price_cents' => $dPriceCents];
                    $summaryParts[] = "{$qty}× {$dName}";
                    $dataParts[] = "{$qty}|{$dName}|" . ScmsMoneyQty::formatMoneyTrimmed($dPriceCents);

                    $recStmt->execute(['id' => $mId]);
                    foreach ($recStmt->fetchAll() as $rec) {
                        $ingId = (string) $rec['ingredient_id'];
                        $needTenThou = Decimal::mul(ScmsMoneyQty::dbRecipeToTenThou($rec['quantity_used']), $qty);
                        $requiredTenThou[$ingId] = ($requiredTenThou[$ingId] ?? 0) + $needTenThou;
                    }
                }

                if ($orderLines === []) {
                    return ['ok' => false, 'message' => 'Enter a quantity of 1 or more for at least one dish.'];
                }

                ksort($requiredTenThou, SORT_STRING);
                $ingLock = $pdo->prepare('SELECT ingredient_id FROM ingredient WHERE ingredient_id = :id FOR UPDATE');
                foreach (array_keys($requiredTenThou) as $ingId) {
                    $ingLock->execute(['id' => $ingId]);
                }

                foreach ($requiredTenThou as $ingId => $needTenThou) {
                    $needMilli = Decimal::mulDiv($needTenThou, 1, 10);
                    if ($needMilli <= 0) {
                        continue;
                    }
                    $deduct = $this->stockMovements->stockDeduction($actor, [
                        'ingredient_id' => $ingId,
                        'quantity_used' => ScmsMoneyQty::formatQtyDb($needMilli),
                        'reason' => 'Used in completed orders today',
                        'note' => '',
                    ], false);
                    if (!$deduct['ok']) {
                        throw new \RuntimeException($deduct['message']);
                    }
                }

                $orderId = $this->support->nextSequenceId('scms_customer_order_id_seq', 'ORD-', 5);
                $orderedAt = ScmsService::TODAY . 'T11:30:00+08:00';

                $pdo->prepare(
                    'INSERT INTO customer_order (order_id, ordered_at, order_date, order_type, status, payment_method, total, user_id, lines_summary, lines_data)
                     VALUES (:id, :at, :dt, :tp, :st, :pm, :tot, :uid, :sum, :dat)',
                )->execute([
                    'id' => $orderId,
                    'at' => $orderedAt,
                    'dt' => ScmsService::TODAY,
                    'tp' => $orderType,
                    'st' => 'completed',
                    'pm' => $paymentMethod,
                    'tot' => ScmsMoneyQty::formatMoneyDb($totalCents),
                    'uid' => $actor['user_id'] ?? 'USR-02',
                    'sum' => implode(', ', $summaryParts),
                    'dat' => implode(';', $dataParts),
                ]);

                return [
                    'ok' => true,
                    'order_id' => $orderId,
                    'message' => "Recorded order {$orderId} (₱" . ScmsMoneyQty::formatPesosWithCents($totalCents) . ').',
                ];
            });
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function cancelOrder(array $input): array
    {
        $orderId = trim((string) ($input['order_id'] ?? ''));

        return $this->support->db()->transaction(static function (\PDO $pdo) use ($orderId): array {
            $stmt = $pdo->prepare('SELECT * FROM customer_order WHERE order_id = :id FOR UPDATE');
            $stmt->execute(['id' => $orderId]);
            $ord = $stmt->fetch();
            if (!is_array($ord)) {
                return ['ok' => false, 'message' => 'Order not found.'];
            }
            if ((string) $ord['status'] === 'cancelled') {
                return ['ok' => false, 'message' => "Order {$orderId} is already cancelled."];
            }
            $pdo->prepare("UPDATE customer_order SET status = 'cancelled' WHERE order_id = :id")->execute(['id' => $orderId]);

            return ['ok' => true, 'message' => "Order {$orderId} marked as cancelled."];
        });
    }
}
