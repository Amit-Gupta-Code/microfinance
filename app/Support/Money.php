<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money helpers. All persisted amounts are integer PAISE.
 * No floating-point arithmetic is ever used for money: parsing is string-based
 * and calculations use integers or bcmath.
 */
final class Money
{
    /** Parse a rupee string/int ("5,00,000.50", "20000", 1500) into integer paise. */
    public static function toPaise(string|int|null $rupees): int
    {
        if ($rupees === null || $rupees === '') {
            return 0;
        }
        if (is_int($rupees)) {
            return $rupees * 100;
        }
        $clean = str_replace([',', ' ', '₹'], '', trim($rupees));
        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $clean, $m)) {
            throw new InvalidArgumentException("Invalid money amount: {$rupees}");
        }
        $paise = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return ($m[1] ?? '') === '-' ? -$paise : $paise;
    }

    /** Plain decimal rupee string for form inputs: 50000050 → "500000.50" */
    public static function toRupeesString(?int $paise): string
    {
        if ($paise === null) {
            return '';
        }
        $sign = $paise < 0 ? '-' : '';
        $abs = abs($paise);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Indian grouping: 50000000 paise → "₹5,00,000.00" */
    public static function format(?int $paise, bool $symbol = true, bool $decimals = true): string
    {
        $paise ??= 0;
        $negative = $paise < 0;
        $abs = abs($paise);
        $rupees = (string) intdiv($abs, 100);
        $fraction = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        $grouped = self::indianGroup($rupees);
        $out = ($symbol ? '₹' : '').$grouped.($decimals ? '.'.$fraction : '');

        return $negative ? '-'.$out : $out;
    }

    /** Compact display for cards/charts: ₹5.05 L, ₹1.20 Cr, ₹25,000 */
    public static function short(?int $paise): string
    {
        $paise ??= 0;
        $abs = abs($paise);
        $sign = $paise < 0 ? '-' : '';
        if ($abs >= 1_00_00_000_00) {
            return $sign.'₹'.bcdiv((string) $abs, '1000000000', 2).' Cr';
        }
        if ($abs >= 1_00_000_00) {
            return $sign.'₹'.bcdiv((string) $abs, '10000000', 2).' L';
        }

        return $sign.self::format($abs, true, false);
    }

    public static function indianGroup(string $digits): string
    {
        if (strlen($digits) <= 3) {
            return $digits;
        }
        $last3 = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);

        return $rest.','.$last3;
    }

    /** Round a bcmath decimal string (paise, possibly fractional) to integer paise, half-up. */
    public static function roundPaise(string $value): int
    {
        $neg = str_starts_with($value, '-');
        $abs = ltrim($value, '-');
        $rounded = bcadd($abs, '0.5', 0);

        return (int) ($neg ? '-'.$rounded : $rounded);
    }

    /** Round integer paise to nearest whole rupee (half-up). */
    public static function roundToRupee(int $paise): int
    {
        return intdiv($paise + 50, 100) * 100;
    }

    /** Percentage formatting for rates (string decimals). */
    public static function percent(string|float|int|null $rate, int $scale = 2): string
    {
        if ($rate === null || $rate === '') {
            return '—';
        }

        return rtrim(rtrim(bcadd((string) $rate, '0', $scale), '0'), '.').'%';
    }
}
