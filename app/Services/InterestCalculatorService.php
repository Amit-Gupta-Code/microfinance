<?php

namespace App\Services;

use App\Exceptions\FinancialException;
use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonImmutable;

/**
 * Interest calculation. All money is integer paise; rates use bcmath decimal strings.
 * Rate periods are NEVER converted silently: every conversion is written into `notes`
 * and shown to the user (calculator, agreement).
 *
 * Methods:
 *  fixed_amount  — a fixed rupee interest for the whole loan.
 *  flat_rate     — rate% per {term|month|year} applied to the ORIGINAL principal.
 *  simple_annual — annual rate% × actual days / 365 on the original principal.
 *  reducing_emi  — equal instalments, interest on the reducing balance.
 */
class InterestCalculatorService
{
    private const SCALE = 20;

    public function __construct(private RepaymentScheduleService $schedule) {}

    /**
     * @param  array{principal:int, interest_method:string, interest_rate?:?string, rate_period?:?string,
     *              fixed_interest_amount?:?int, duration_value:int, duration_unit:string, frequency:string,
     *              installments_count?:?int, start_date:string, first_due_date?:?string, custom_schedule?:?array}  $t
     */
    public function calculate(array $t): array
    {
        $P = (int) $t['principal'];
        $method = $t['interest_method'];
        $rate = isset($t['interest_rate']) && $t['interest_rate'] !== '' && $t['interest_rate'] !== null ? (string) $t['interest_rate'] : null;
        $period = $t['rate_period'] ?? null;
        $freq = $t['frequency'];
        $durationValue = (int) $t['duration_value'];
        $unit = $t['duration_unit'];
        $notes = [];

        if ($P <= 0) {
            throw new FinancialException(__('Principal must be greater than zero.'));
        }
        if ($durationValue <= 0) {
            throw new FinancialException(__('Loan duration must be greater than zero.'));
        }
        if ($rate !== null && bccomp($rate, '0', 6) < 0) {
            throw new FinancialException(__('Interest rate cannot be negative.'));
        }

        $start = CarbonImmutable::parse($t['start_date']);
        $termEnd = match ($unit) {
            'days' => $start->addDays($durationValue),
            'weeks' => $start->addWeeks($durationValue),
            'months' => $start->addMonthsNoOverflow($durationValue),
            default => throw new FinancialException('Invalid duration unit.'),
        };
        $termDays = (int) $start->diffInDays($termEnd);

        // ---- schedule shape
        $custom = $freq === 'custom' ? array_values($t['custom_schedule'] ?? []) : null;
        $n = $this->schedule->installmentCount($freq, $durationValue, $unit, $termDays, $t['installments_count'] ?? null, $custom);
        $firstDue = ! empty($t['first_due_date']) ? CarbonImmutable::parse($t['first_due_date'])
            : $this->schedule->defaultFirstDue($freq, $start, $termEnd);
        if ($firstDue->lt($start)) {
            throw new FinancialException(__('First repayment date cannot be before the loan start date.'));
        }
        $dates = $custom
            ? array_map(fn ($r) => CarbonImmutable::parse($r['due_date']), $custom)
            : $this->schedule->dueDates($freq, $firstDue, $n);

        // ---- interest
        if ($method === 'reducing_emi') {
            if ($rate === null || ! in_array($period, ['monthly', 'annual'], true)) {
                throw new FinancialException(__('Reducing balance EMI needs an interest rate per month or per year.'));
            }
            if ($freq === 'custom') {
                throw new FinancialException(__('Custom schedules are not available for reducing balance EMI.'));
            }
            [$r, $rateNote] = $this->periodicRate($rate, $period, $freq, $termDays);
            $notes[] = $rateNote;
            $rows = $this->schedule->emiRows($P, $r, $dates, self::SCALE);
            $I = array_sum(array_column($rows, 'interest'));
            $notes[] = __('Interest is charged on the reducing (unpaid) principal each period.');
        } else {
            $I = match ($method) {
                'fixed_amount' => $this->fixed($t, $notes),
                'flat_rate' => $this->flat($P, $rate, $period, $durationValue, $unit, $termDays, $notes),
                'simple_annual' => $this->simpleAnnual($P, $rate, $period, $termDays, $notes),
                default => throw new FinancialException('Unknown interest method.'),
            };
            $rows = $custom
                ? $this->schedule->customRows($P, $I, $custom)
                : $this->schedule->equalRows($P, $I, $dates);
        }

        $maturity = CarbonImmutable::parse(end($rows)['due_date']);
        $disclosureDays = max(1, (int) $start->diffInDays($maturity));
        $annualized = bcdiv(bcmul(bcmul((string) $I, '100', self::SCALE), '365', self::SCALE), bcmul((string) $P, (string) $disclosureDays, self::SCALE), 4);

        $notes[] = __('Annualized cost (simple) = Total interest ÷ Principal × 365 ÷ :d days = :r per year.', ['d' => $disclosureDays, 'r' => Money::percent($annualized)]);

        // On a reducing balance the simple measure understates the cost (principal falls each period),
        // so disclose and check against the nominal annual rate when it is higher.
        if ($t['interest_method'] === 'reducing_emi') {
            $nominal = bcadd(($t['rate_period'] ?? 'annual') === 'annual' ? (string) $t['interest_rate'] : bcmul((string) $t['interest_rate'], '12', self::SCALE), '0', 4);
            if (bccomp($nominal, $annualized, 4) > 0) {
                $annualized = $nominal;
                $notes[] = __('Reducing balance: the nominal annual rate :r is disclosed and used for the compliance check.', ['r' => Money::percent($nominal)]);
            }
        }

        $monthlyEquivalent = bcdiv($annualized, '12', 4);

        return [
            'principal' => $P,
            'total_interest' => (int) $I,
            'total_payable' => $P + (int) $I,
            'installments_count' => count($rows),
            'installment_amount' => (int) $rows[0]['total'],
            'first_due_date' => $rows[0]['due_date'],
            'maturity_date' => $maturity->toDateString(),
            'term_days' => $termDays,
            'disclosure_days' => $disclosureDays,
            'annualized_rate' => $annualized,
            'monthly_equivalent_rate' => $monthlyEquivalent,
            'interest_for_term' => (int) $I,
            'schedule' => $rows,
            'notes' => $notes,
            'compliance' => $this->compliance($P, $annualized),
        ];
    }

    public function compliance(int $principal, string $annualized): array
    {
        $issues = [];
        $maxRate = Settings::get('compliance.max_annualized_rate');
        if ($maxRate !== null && $maxRate !== '' && bccomp($annualized, (string) $maxRate, 4) > 0) {
            $issues[] = __('Annualized cost :r exceeds the configured limit of :m% per year.', ['r' => Money::percent($annualized), 'm' => $maxRate]);
        }
        $maxPrincipal = Settings::get('compliance.max_principal');
        if ($maxPrincipal !== null && $maxPrincipal !== '' && $principal > (int) $maxPrincipal) {
            $issues[] = __('Principal exceeds the configured maximum of :m.', ['m' => inr((int) $maxPrincipal)]);
        }

        return ['ok' => ! $issues, 'issues' => $issues];
    }

    private function fixed(array $t, array &$notes): int
    {
        if (! isset($t['fixed_interest_amount']) || $t['fixed_interest_amount'] === null || (int) $t['fixed_interest_amount'] < 0) {
            throw new FinancialException(__('Enter the fixed total interest amount.'));
        }
        $notes[] = __('Fixed total interest of :a for the entire loan term (not per month, not per year).', ['a' => inr((int) $t['fixed_interest_amount'])]);

        return (int) $t['fixed_interest_amount'];
    }

    private function flat(int $P, ?string $rate, ?string $period, int $dv, string $unit, int $days, array &$notes): int
    {
        if ($rate === null || ! in_array($period, ['term', 'monthly', 'annual'], true)) {
            throw new FinancialException(__('Flat interest needs a rate and a rate period (entire term, per month or per year).'));
        }
        [$factor, $explain] = match ($period) {
            'term' => ['1', __(':r for the entire loan term (applied once).', ['r' => Money::percent($rate, 4)])],
            'monthly' => $unit === 'months'
                ? [(string) $dv, __(':r per month × :m months.', ['r' => Money::percent($rate, 4), 'm' => $dv])]
                : [bcdiv((string) $days, '30', self::SCALE), __(':r per month × :d days ÷ 30 (30-day month convention) = :m months.', ['r' => Money::percent($rate, 4), 'd' => $days, 'm' => bcdiv((string) $days, '30', 4)])],
            'annual' => $unit === 'months'
                ? [bcdiv((string) $dv, '12', self::SCALE), __(':r per year × :m ÷ 12 years.', ['r' => Money::percent($rate, 4), 'm' => $dv])]
                : [bcdiv((string) $days, '365', self::SCALE), __(':r per year × :d days ÷ 365.', ['r' => Money::percent($rate, 4), 'd' => $days])],
        };
        $notes[] = $explain.' '.__('Flat interest is calculated on the original principal.');
        $interest = bcmul(bcmul((string) $P, bcdiv($rate, '100', self::SCALE), self::SCALE), $factor, self::SCALE);

        return Money::roundPaise($interest);
    }

    private function simpleAnnual(int $P, ?string $rate, ?string $period, int $days, array &$notes): int
    {
        if ($rate === null) {
            throw new FinancialException(__('Simple annual interest needs an annual rate.'));
        }
        if ($period !== null && $period !== 'annual') {
            throw new FinancialException(__('Simple annual interest uses a rate PER YEAR. Choose "per year" or use the flat method for monthly rates.'));
        }
        $notes[] = __(':r per year × :d actual days ÷ 365 on the original principal.', ['r' => Money::percent($rate, 4), 'd' => $days]);
        $interest = bcdiv(bcmul(bcmul((string) $P, bcdiv($rate, '100', self::SCALE), self::SCALE), (string) $days, self::SCALE), '365', self::SCALE);

        return Money::roundPaise($interest);
    }

    /** Periodic rate for EMI with explicit explanation. @return array{0:string,1:string} */
    private function periodicRate(string $rate, string $period, string $freq, int $termDays): array
    {
        $ppy = match ($freq) {
            'daily' => '365', 'weekly' => '52', 'fortnightly' => '26', 'monthly' => '12',
            'single' => bcdiv('365', (string) max(1, $termDays), self::SCALE),
            default => throw new FinancialException('Unsupported frequency for EMI.'),
        };
        $annual = $period === 'annual' ? $rate : bcmul($rate, '12', self::SCALE);
        $r = bcdiv(bcdiv($annual, '100', self::SCALE), $ppy, self::SCALE);
        $explain = $period === 'annual'
            ? __(':r per year ÷ :p periods per year = :x% per installment period.', ['r' => Money::percent($rate, 4), 'p' => rtrim(rtrim($ppy, '0'), '.'), 'x' => bcmul($r, '100', 4)])
            : __(':r per month × 12 = :a% per year ÷ :p periods per year = :x% per installment period.', ['r' => Money::percent($rate, 4), 'a' => bcadd($annual, '0', 4), 'p' => rtrim(rtrim($ppy, '0'), '.'), 'x' => bcmul($r, '100', 4)]);

        return [$r, str_replace('%%', '%', $explain)];
    }
}
