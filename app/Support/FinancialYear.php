<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Indian financial year: 1 April – 31 March. */
final class FinancialYear
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function bounds(?\DateTimeInterface $date = null): array
    {
        $d = CarbonImmutable::parse($date ?? now());
        $startYear = $d->month >= 4 ? $d->year : $d->year - 1;

        return [CarbonImmutable::create($startYear, 4, 1)->startOfDay(), CarbonImmutable::create($startYear + 1, 3, 31)->endOfDay()];
    }

    public static function label(?\DateTimeInterface $date = null): string
    {
        [$s, $e] = self::bounds($date);

        return 'FY '.$s->year.'-'.substr((string) $e->year, -2);
    }

    /**
     * Resolve dashboard/report period presets into [from, to] dates (Y-m-d).
     * Presets: today, yesterday, last7, this_month, last_month, this_fy, custom, all
     */
    public static function range(?string $preset, ?string $from = null, ?string $to = null): array
    {
        $today = CarbonImmutable::today();

        return match ($preset) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'last7' => [$today->subDays(6), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'this_fy' => self::bounds($today),
            'custom' => [
                $from ? CarbonImmutable::parse($from) : $today->startOfMonth(),
                $to ? CarbonImmutable::parse($to) : $today,
            ],
            'all' => [CarbonImmutable::create(2000, 1, 1), $today],
            default => [$today->startOfMonth(), $today], // this_month
        };
    }
}
