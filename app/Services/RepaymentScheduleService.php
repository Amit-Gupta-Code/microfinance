<?php

namespace App\Services;

use App\Exceptions\FinancialException;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Builds installment schedules. Rounding policy:
 *  - Regular installments are rounded to the nearest whole rupee (easy cash collection).
 *  - The FINAL installment absorbs every rounding difference so that
 *    Σ principal = principal and Σ interest = total interest exactly (to the paisa).
 */
class RepaymentScheduleService
{
    public function installmentCount(string $freq, int $dv, string $unit, int $termDays, ?int $override, ?array $custom): int
    {
        if ($freq === 'custom') {
            if (! $custom) {
                throw new FinancialException(__('Add at least one row to the custom schedule.'));
            }

            return count($custom);
        }
        if ($freq === 'single') {
            return 1;
        }
        if ($override && $override > 0) {
            return min($override, 1000);
        }
        $n = match ($freq) {
            'daily' => $termDays,
            'weekly' => intdiv($termDays, 7),
            'fortnightly' => intdiv($termDays, 14),
            'monthly' => $unit === 'months' ? $dv : intdiv($termDays, 30),
            default => throw new FinancialException('Invalid repayment frequency.'),
        };

        return max(1, min($n, 1000));
    }

    public function defaultFirstDue(string $freq, CarbonImmutable $start, CarbonImmutable $termEnd): CarbonImmutable
    {
        return match ($freq) {
            'daily' => $start->addDay(),
            'weekly' => $start->addWeek(),
            'fortnightly' => $start->addWeeks(2),
            'monthly' => $start->addMonthNoOverflow(),
            default => $termEnd, // single / custom
        };
    }

    /** @return CarbonImmutable[] */
    public function dueDates(string $freq, CarbonImmutable $first, int $n): array
    {
        $dates = [];
        for ($i = 0; $i < $n; $i++) {
            $dates[] = match ($freq) {
                'daily' => $first->addDays($i),
                'weekly' => $first->addWeeks($i),
                'fortnightly' => $first->addWeeks(2 * $i),
                'monthly' => $first->addMonthsNoOverflow($i),
                default => $first,
            };
        }

        return $dates;
    }

    /** Equal installments (fixed / flat / simple interest). */
    public function equalRows(int $P, int $I, array $dates): array
    {
        $n = count($dates);
        $T = $P + $I;
        if ($n === 1) {
            return [$this->row(1, $dates[0], $P, $I, 0)];
        }
        $regular = Money::roundToRupee(intdiv(2 * $T + $n, 2 * $n));
        $interestPer = intdiv(2 * $I + $n, 2 * $n);
        $principalPer = $regular - $interestPer;
        $finalP = $P - $principalPer * ($n - 1);
        $finalI = $I - $interestPer * ($n - 1);

        if ($principalPer < 0 || $finalP < 0 || $finalI < 0) {
            // Fallback: exact split without rupee rounding (tiny loans / many installments).
            $principalPer = intdiv($P, $n);
            $interestPer = intdiv($I, $n);
            $finalP = $P - $principalPer * ($n - 1);
            $finalI = $I - $interestPer * ($n - 1);
        }

        $rows = [];
        $balance = $P;
        foreach ($dates as $i => $d) {
            $last = $i === $n - 1;
            $p = $last ? $finalP : $principalPer;
            $int = $last ? $finalI : $interestPer;
            $balance -= $p;
            $rows[] = $this->row($i + 1, $d, $p, $int, $balance);
        }

        return $rows;
    }

    /** Custom rows: user-entered dates and amounts; interest split proportionally. */
    public function customRows(int $P, int $I, array $custom): array
    {
        $T = $P + $I;
        $amounts = array_map(fn ($r) => (int) $r['amount'], $custom);
        $sum = array_sum($amounts);
        if ($sum !== $T) {
            throw new FinancialException(__('Custom schedule total :s must equal the total repayment :t.', ['s' => inr($sum), 't' => inr($T)]));
        }
        $prev = null;
        foreach ($custom as $r) {
            if ($prev && $r['due_date'] < $prev) {
                throw new FinancialException(__('Custom schedule dates must be in increasing order.'));
            }
            $prev = $r['due_date'];
        }
        $rows = [];
        $allocI = 0;
        $balance = $P;
        $n = count($custom);
        foreach ($custom as $i => $r) {
            $amt = (int) $r['amount'];
            $int = $i === $n - 1 ? $I - $allocI : min($amt, intdiv($amt * $I * 2 + $T, 2 * $T));
            $allocI += $int;
            $p = $amt - $int;
            $balance -= $p;
            $rows[] = $this->row($i + 1, CarbonImmutable::parse($r['due_date']), $p, $int, $balance);
        }
        if ($rows[$n - 1]['principal'] < 0) {
            throw new FinancialException(__('The custom schedule could not be split cleanly into principal and interest. Adjust the amounts.'));
        }

        return $rows;
    }

    /** Reducing balance EMI. $r is the periodic rate as a decimal string. */
    public function emiRows(int $P, string $r, array $dates, int $scale): array
    {
        $n = count($dates);
        if (bccomp($r, '0', $scale) === 0) {
            return $this->equalRows($P, 0, $dates);
        }
        $pow = bcpow(bcadd('1', $r, $scale), (string) $n, $scale);
        $emi = bcdiv(bcmul(bcmul((string) $P, $r, $scale), $pow, $scale), bcsub($pow, '1', $scale), $scale);
        $emiPaise = Money::roundToRupee(Money::roundPaise($emi));

        $rows = [];
        $balance = $P;
        foreach ($dates as $i => $d) {
            $interest = Money::roundPaise(bcmul((string) $balance, $r, $scale));
            $last = $i === $n - 1;
            $principal = $last ? $balance : min($balance, max(0, $emiPaise - $interest));
            $balance -= $principal;
            $rows[] = $this->row($i + 1, $d, $principal, $interest, $balance);
        }

        return $rows;
    }

    private function row(int $no, CarbonImmutable $date, int $p, int $i, int $balance): array
    {
        return ['no' => $no, 'due_date' => $date->toDateString(), 'principal' => $p, 'interest' => $i, 'total' => $p + $i, 'balance' => $balance];
    }
}
