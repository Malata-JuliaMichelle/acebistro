<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Service;

use Gfh\Core\Scms\Support\ScmsMoneyQty;

/**
 * Business settings, inventory thresholds, payment methods, categories, and units for Ace Bistro SCMS.
 */
final class SettingsDomainService
{
    public function __construct(private readonly ScmsRepositorySupport $support)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function updateBusinessSettings(array $input): array
    {
        $name = trim((string) ($input['business_name'] ?? ''));
        $phone = trim((string) ($input['contact_number'] ?? ''));
        $addr = trim((string) ($input['address'] ?? ''));

        if ($name === '' || mb_strlen($name) > 80) {
            return ['ok' => false, 'message' => 'Enter a business name (up to 80 characters).'];
        }
        if (preg_match('/^[0-9 +()\-]{7,20}$/', $phone) !== 1) {
            return ['ok' => false, 'message' => 'Enter a valid contact number (7 to 20 digits or symbols).'];
        }
        if ($addr === '' || mb_strlen($addr) > 160) {
            return ['ok' => false, 'message' => 'Enter an address (up to 160 characters).'];
        }

        $this->support->saveSetting('business_name', $name);
        $this->support->saveSetting('contact_number', $phone);
        $this->support->saveSetting('address', $addr);

        return ['ok' => true, 'message' => 'Business details saved.'];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function updateInventorySettings(array $input): array
    {
        $nearDays = trim((string) ($input['default_near_expiry_days'] ?? ''));
        $safetyRaw = trim((string) ($input['safety_stock_days'] ?? ''));
        $crit = trim((string) ($input['critical_threshold_pct'] ?? ''));
        $wellRaw = trim((string) ($input['well_stocked_multiple'] ?? ''));

        if (!ctype_digit($nearDays) || (int) $nearDays < 1 || (int) $nearDays > 365) {
            return ['ok' => false, 'message' => 'Default near-expiry days must be 1 to 365.'];
        }

        $safetyMilli = ScmsMoneyQty::parseQty($safetyRaw);
        if ($safetyMilli === null || $safetyMilli < 0 || $safetyMilli > 14000) {
            return ['ok' => false, 'message' => 'Safety stock days must be 0 to 14.'];
        }

        if (!ctype_digit($crit) || (int) $crit < 1 || (int) $crit > 100) {
            return ['ok' => false, 'message' => 'Critical threshold must be 1 to 100%.'];
        }

        $wellMilli = ScmsMoneyQty::parseQty($wellRaw);
        if ($wellMilli === null || $wellMilli < 1500 || $wellMilli > 5000) {
            return ['ok' => false, 'message' => 'Well-stocked multiple must be between 1.5 and 5.'];
        }

        $this->support->saveSetting('default_near_expiry_days', (string) (int) $nearDays);
        $this->support->saveSetting('safety_stock_days', ScmsMoneyQty::formatQtyTrimmed($safetyMilli));
        $this->support->saveSetting('critical_threshold_pct', (string) (int) $crit);
        $this->support->saveSetting('well_stocked_multiple', ScmsMoneyQty::formatQtyTrimmed($wellMilli));

        return ['ok' => true, 'message' => 'Inventory defaults saved.'];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function updatePaymentSettings(array $input): array
    {
        $labels = is_array($input['payment_label'] ?? null) ? $input['payment_label'] : [];
        $enabled = is_array($input['payment_enabled'] ?? null) ? $input['payment_enabled'] : [];

        foreach (['PAY-1', 'PAY-2'] as $payId) {
            $lbl = trim((string) ($labels[$payId] ?? ($payId === 'PAY-1' ? 'Cash' : 'E-wallet')));
            if ($lbl === '' || mb_strlen($lbl) > 30) {
                return ['ok' => false, 'message' => 'Payment method label must be 1 to 30 characters.'];
            }
            $en = $payId === 'PAY-1' ? true : isset($enabled[$payId]);
            $this->support->pdo()->prepare('UPDATE payment_method SET label = :l, is_enabled = :e WHERE payment_id = :id')->execute([
                'l' => $lbl,
                'e' => ScmsRepositorySupport::pgBool($en),
                'id' => $payId,
            ]);
        }

        return ['ok' => true, 'message' => 'Payment methods saved.'];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function manageCategory(string $action, array $input): array
    {
        if ($action === 'create') {
            $kind = trim((string) ($input['kind'] ?? 'ingredient'));
            $name = trim((string) ($input['name'] ?? ''));
            if (!in_array($kind, ['ingredient', 'menu'], true) || $name === '' || mb_strlen($name) > 60) {
                return ['ok' => false, 'message' => 'Enter a category name (up to 60 characters).'];
            }
            $prefix = $kind === 'menu' ? 'CAT-M' : 'CAT-I';
            $seq = $kind === 'menu' ? 'scms_category_menu_seq' : 'scms_category_ing_seq';
            $catId = $this->support->nextSequenceId($seq, $prefix, 1);
            $this->support->pdo()->prepare('INSERT INTO category (category_id, kind, name, is_archived) VALUES (:id, :k, :n, false)')->execute([
                'id' => $catId,
                'k' => $kind,
                'n' => $name,
            ]);

            return ['ok' => true, 'message' => "Added category {$name}."];
        }

        $catId = trim((string) ($input['category_id'] ?? ''));
        $stmt = $this->support->pdo()->prepare('SELECT * FROM category WHERE category_id = :id');
        $stmt->execute(['id' => $catId]);
        $cat = $stmt->fetch();
        if (!is_array($cat)) {
            return ['ok' => false, 'message' => 'Category not found.'];
        }

        if ($action === 'update') {
            $name = trim((string) ($input['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 60) {
                return ['ok' => false, 'message' => 'Enter a category name (up to 60 characters).'];
            }
            $this->support->db()->transaction(static function (\PDO $pdo) use ($catId, $cat, $name): void {
                $pdo->prepare('UPDATE category SET name = :n WHERE category_id = :id')->execute(['n' => $name, 'id' => $catId]);
                if ($cat['kind'] === 'ingredient') {
                    $pdo->prepare('UPDATE ingredient SET category = :new WHERE category = :old')->execute(['new' => $name, 'old' => $cat['name']]);
                } else {
                    $pdo->prepare('UPDATE menu_item SET category = :new WHERE category = :old')->execute(['new' => $name, 'old' => $cat['name']]);
                }
            });

            return ['ok' => true, 'message' => "Renamed category to {$name}."];
        }

        $this->support->pdo()->prepare('UPDATE category SET is_archived = true WHERE category_id = :id')->execute(['id' => $catId]);

        return ['ok' => true, 'message' => "Archived category {$cat['name']}."];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function manageUnit(bool $isUpdate, array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $desc = trim((string) ($input['description'] ?? ''));
        if ($name === '' || mb_strlen($name) > 60) {
            return ['ok' => false, 'message' => 'Enter a unit name (up to 60 characters).'];
        }

        if ($isUpdate) {
            $unitId = trim((string) ($input['unit_id'] ?? ''));
            $stmt = $this->support->pdo()->prepare('SELECT * FROM unit WHERE unit_id = :id');
            $stmt->execute(['id' => $unitId]);
            $u = $stmt->fetch();
            if (!is_array($u)) {
                return ['ok' => false, 'message' => 'Unit not found.'];
            }
            $this->support->db()->transaction(static function (\PDO $pdo) use ($unitId, $u, $name, $desc): void {
                $pdo->prepare('UPDATE unit SET name = :n, description = :d WHERE unit_id = :id')->execute([
                    'n' => $name,
                    'd' => $desc,
                    'id' => $unitId,
                ]);
                $pdo->prepare('UPDATE ingredient SET unit = :new WHERE unit = :old')->execute([
                    'new' => $name,
                    'old' => $u['name'],
                ]);
            });

            return ['ok' => true, 'message' => "Updated unit {$name}."];
        }

        $unitId = $this->support->nextSequenceId('scms_unit_id_seq', 'UNT-', 1);
        $this->support->pdo()->prepare('INSERT INTO unit (unit_id, name, description) VALUES (:id, :n, :d)')->execute([
            'id' => $unitId,
            'n' => $name,
            'd' => $desc,
        ]);

        return ['ok' => true, 'message' => "Added unit {$name}."];
    }
}
