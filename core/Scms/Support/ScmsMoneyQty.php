<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Support;

use Gfh\Core\Support\Decimal;

/**
 * Exact fixed-point money and quantity helper for Ace Bistro SCMS, built on Gfh\Core\Support\Decimal.
 * Money is stored in centavos (scale 2), stock quantities in thousandths (scale 3),
 * and recipe quantities in ten-thousandths (scale 4). Zero float arithmetic is used.
 */
final class ScmsMoneyQty
{
    public const SCALE_MONEY = 2;
    public const SCALE_QTY = 3;
    public const SCALE_RECIPE = 4;

    public static function parseMoney(mixed $value): ?int
    {
        return Decimal::parse($value, self::SCALE_MONEY);
    }

    public static function parseQty(mixed $value): ?int
    {
        return Decimal::parse($value, self::SCALE_QTY);
    }

    public static function parseRecipeQty(mixed $value): ?int
    {
        return Decimal::parse($value, self::SCALE_RECIPE);
    }

    public static function dbMoneyToCents(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        return Decimal::parse((string) $value, self::SCALE_MONEY) ?? 0;
    }

    public static function dbQtyToMilli(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        return Decimal::parse((string) $value, self::SCALE_QTY) ?? 0;
    }

    public static function dbRecipeToTenThou(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        return Decimal::parse((string) $value, self::SCALE_RECIPE) ?? 0;
    }

    public static function formatMoneyDb(int $cents): string
    {
        return Decimal::format($cents, self::SCALE_MONEY);
    }

    public static function formatQtyDb(int $milli): string
    {
        return Decimal::format($milli, self::SCALE_QTY);
    }

    public static function formatRecipeDb(int $tenThou): string
    {
        return Decimal::format($tenThou, self::SCALE_RECIPE);
    }

    /** Formats a scale-3 quantity without trailing decimal zeros (e.g. 1500 -> "1.5", 3000 -> "3"). */
    public static function formatQtyTrimmed(int $milli): string
    {
        return self::trimZeros(Decimal::format($milli, self::SCALE_QTY));
    }

    /** Formats a scale-4 recipe quantity without trailing decimal zeros (e.g. 333 -> "0.0333"). */
    public static function formatRecipeTrimmed(int $tenThou): string
    {
        return self::trimZeros(Decimal::format($tenThou, self::SCALE_RECIPE));
    }

    /** Formats centavos without trailing decimal zeros (e.g. 12000 -> "120", 12050 -> "120.5"). */
    public static function formatMoneyTrimmed(int $cents): string
    {
        return self::trimZeros(Decimal::format($cents, self::SCALE_MONEY));
    }

    /** Formats centavos as whole pesos rounded half-away-from-zero with commas (e.g. 108000 -> "1,080"). */
    public static function formatWholePesos(int $cents): string
    {
        $pesos = Decimal::mulDiv($cents, 1, 100);
        return self::groupThousands($pesos);
    }

    /** Formats centavos with two decimals and commas (e.g. 12050 -> "120.50"). */
    public static function formatPesosWithCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $whole = intdiv($abs, 100);
        $rem = $abs % 100;

        return $sign . self::groupThousands($whole) . '.' . str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
    }

    /** Exact line cost in centavos: (qtyMilli * unitCostCents) / 1000 rounded half-away-from-zero. */
    public static function lineCostFromMilli(int $qtyMilli, int $unitCostCents): int
    {
        return Decimal::mulDiv($qtyMilli, $unitCostCents, 1000);
    }

    /** Exact recipe line cost in centavos: (recipeTenThou * unitCostCents) / 10000 rounded half-away-from-zero. */
    public static function lineCostFromRecipe(int $recipeTenThou, int $unitCostCents): int
    {
        return Decimal::mulDiv($recipeTenThou, $unitCostCents, 10000);
    }

    /** Exact suggested purchase quantity in scale-3 milli-units: max(1.000, ceil(2 * reorder - usable)). */
    public static function suggestedOrderQtyMilli(int $reorderMilli, int $usableMilli): int
    {
        $deficitMilli = Decimal::mul($reorderMilli, 2) - $usableMilli;
        if ($deficitMilli <= 1000) {
            return 1000;
        }
        $wholeUnits = intdiv($deficitMilli + 999, 1000);

        return Decimal::mul($wholeUnits, 1000);
    }

    private static function trimZeros(string $decimal): string
    {
        if (!str_contains($decimal, '.')) {
            return $decimal;
        }
        $trimmed = rtrim(rtrim($decimal, '0'), '.');

        return ($trimmed === '' || $trimmed === '-') ? '0' : $trimmed;
    }

    private static function groupThousands(int $value): string
    {
        $sign = $value < 0 ? '-' : '';
        $digits = (string) abs($value);
        $out = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $digits);

        return $sign . ($out ?? $digits);
    }
}
