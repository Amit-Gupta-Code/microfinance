<?php

namespace App\Services;

use App\Exceptions\FinancialException;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * DOCUMENTED ALLOCATION POLICY (also printed on every agreement):
 *
 *  1. Payments are applied to installments in order of due date (oldest first).
 *  2. Within each installment, INTEREST due is settled first, then PRINCIPAL.
 *  3. Any amount beyond the installments currently due is applied to the next
 *     future installments in order (advance payment). No interest is added for this.
 *  4. Overpayment beyond the total outstanding is refused.
 *  5. Principal-only / interest-only payments are allowed only when enabled in settings
 *     and apply oldest-first to that component only.
 *  6. Manual allocation (authorized users) states the principal and interest parts
 *     explicitly; each part is then applied oldest-first.
 *  7. No penalty, late fee or compound interest is ever created by an allocation.
 */
class PaymentAllocationService
{
    public const MODES = ['auto', 'principal_only', 'interest_only', 'manual'];

    /**
     * @return array{principal:int, interest:int, lines: array<int, array{installment: LoanInstallment, principal:int, interest:int}>}
     */
    public function allocate(Loan $loan, int $amount, string $mode = 'auto', ?int $principalPart = null, ?int $interestPart = null, ?Collection $installments = null): array
    {
        if ($amount <= 0) {
            throw new FinancialException(__('Amount must be greater than zero.'));
        }
        $installments ??= $loan->installments()->get();
        $open = $installments->filter(fn ($i) => $i->remaining() > 0 && ! in_array($i->status, ['superseded', 'written_off'], true))->values();

        $remP = $open->sum(fn ($i) => $i->remainingPrincipal());
        $remI = $open->sum(fn ($i) => $i->remainingInterest());

        if ($amount > $remP + $remI) {
            throw new FinancialException(__('Amount :a is more than the total outstanding :o. Overpayment is not allowed.', ['a' => inr($amount), 'o' => inr($remP + $remI)]));
        }

        switch ($mode) {
            case 'principal_only':
                if (! Settings::bool('compliance.allow_principal_only')) {
                    throw new FinancialException(__('Principal-only payments are disabled in settings.'));
                }
                if ($amount > $remP) {
                    throw new FinancialException(__('Principal-only amount cannot exceed remaining principal :p.', ['p' => inr($remP)]));
                }
                $p = $amount;
                $i = 0;
                break;
            case 'interest_only':
                if (! Settings::bool('compliance.allow_interest_only')) {
                    throw new FinancialException(__('Interest-only payments are disabled in settings.'));
                }
                if ($amount > $remI) {
                    throw new FinancialException(__('Interest-only amount cannot exceed remaining interest :i.', ['i' => inr($remI)]));
                }
                $p = 0;
                $i = $amount;
                break;
            case 'manual':
                $p = (int) $principalPart;
                $i = (int) $interestPart;
                if ($p < 0 || $i < 0 || $p + $i !== $amount) {
                    throw new FinancialException(__('Principal part + interest part must equal the amount received.'));
                }
                if ($p > $remP || $i > $remI) {
                    throw new FinancialException(__('Allocation exceeds remaining principal (:p) or remaining interest (:i).', ['p' => inr($remP), 'i' => inr($remI)]));
                }
                break;
            case 'auto':
                return $this->auto($open, $amount);
            default:
                throw new FinancialException('Unknown allocation mode.');
        }

        // Component-wise oldest-first allocation
        $lines = [];
        $leftP = $p;
        $leftI = $i;
        foreach ($open as $inst) {
            $ai = min($leftI, $inst->remainingInterest());
            $ap = min($leftP, $inst->remainingPrincipal());
            if ($ai + $ap > 0) {
                $lines[] = ['installment' => $inst, 'principal' => $ap, 'interest' => $ai];
            }
            $leftI -= $ai;
            $leftP -= $ap;
            if ($leftI === 0 && $leftP === 0) {
                break;
            }
        }

        return ['principal' => $p, 'interest' => $i, 'lines' => $lines];
    }

    private function auto(Collection $open, int $amount): array
    {
        $left = $amount;
        $lines = [];
        $tp = 0;
        $ti = 0;
        foreach ($open as $inst) {
            if ($left <= 0) {
                break;
            }
            $ai = min($left, $inst->remainingInterest());
            $left -= $ai;
            $ap = min($left, $inst->remainingPrincipal());
            $left -= $ap;
            if ($ai + $ap > 0) {
                $lines[] = ['installment' => $inst, 'principal' => $ap, 'interest' => $ai];
                $tp += $ap;
                $ti += $ai;
            }
        }

        return ['principal' => $tp, 'interest' => $ti, 'lines' => $lines];
    }
}
