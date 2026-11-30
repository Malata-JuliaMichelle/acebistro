<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Service;

use Gfh\Core\Scms\ScmsDatabase;

/**
 * Shared database helpers for Ace Bistro SCMS domain services.
 */
final class ScmsRepositorySupport
{
    public function __construct(private readonly ScmsDatabase $db)
    {
    }

    public function db(): ScmsDatabase
    {
        return $this->db;
    }

    public function pdo(): \PDO
    {
        return $this->db->pdo();
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        $rows = $this->pdo()->query('SELECT setting_key, setting_value FROM setting')->fetchAll();
        $out = [
            'business_name' => 'Ace Bistro',
            'contact_number' => '0917 555 0142',
            'address' => '12 Rizal Street, Talisay City, Negros Occidental',
            'default_near_expiry_days' => '3',
            'safety_stock_days' => '1',
            'critical_threshold_pct' => '50',
            'well_stocked_multiple' => '2',
        ];
        foreach ($rows as $r) {
            $out[(string) $r['setting_key']] = (string) $r['setting_value'];
        }

        return $out;
    }

    public function saveSetting(string $key, string $value): void
    {
        $stmt = $this->pdo()->prepare(
            'INSERT INTO setting (setting_key, setting_value) VALUES (:k, :v) '
            . 'ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value',
        );
        $stmt->execute(['k' => $key, 'v' => $value]);
    }

    /** @param array<string, mixed> $params */
    public function countWhere(string $table, string $where, array $params): int
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $table) !== 1) {
            throw new \InvalidArgumentException('Invalid table identifier.');
        }

        $stmt = $this->pdo()->prepare("SELECT COUNT(*) FROM {$table} WHERE {$where}");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function nextSequenceId(string $sequence, string $prefix, int $pad): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $sequence) !== 1) {
            throw new \InvalidArgumentException('Invalid sequence identifier.');
        }

        $stmt = $this->pdo()->prepare('SELECT nextval(:seq)');
        $stmt->execute(['seq' => $sequence]);
        $next = (int) $stmt->fetchColumn();

        return $prefix . str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
    }

    public static function pgBool(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    public static function isValidDate(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return checkdate($m, $d, $y);
    }
}
