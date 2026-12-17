<?php

namespace App\Http\Controllers;

use App\Models\CashAccount;
use App\Models\Repayment;
use App\Models\User;
use App\Services\DocumentVault;
use App\Services\PdfService;
use App\Support\FinancialYear;
use Illuminate\Http\Request;

class RepaymentController extends Controller
{
    public function receive(Request $request)
    {
        return view('repayments.receive', ['loanId' => $request->integer('loan') ?: null]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        [$from, $to] = FinancialYear::range($request->input('preset', 'this_month'), $request->input('from'), $request->input('to'));
        $base = Repayment::query()
            ->whereHas('loan', fn ($q) => $q->visibleTo($user))
            ->when(! $user->can('loans.view_all'), fn ($q) => $q->where('collected_by', $user->id))
            ->when($from, fn ($q) => $q->whereDate('received_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('received_on', '<=', $to))
            ->when($request->input('status', 'posted') !== 'all', fn ($q) => $q->where('status', $request->input('status', 'posted')))
            ->when($request->input('method'), fn ($q, $v) => $q->where('payment_method', $v))
            ->when($request->input('cash_account_id'), fn ($q, $v) => $q->where('cash_account_id', $v))
            ->when($request->input('collected_by'), fn ($q, $v) => $q->where('collected_by', $v))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('receipt_number', 'like', "%{$t}%")
                ->orWhereHas('loan', fn ($l) => $l->where('loan_number', 'like', "%{$t}%"))
                ->orWhereHas('borrower', fn ($b) => $b->search($t))));

        $totals = (clone $base)->selectRaw('COUNT(*) c, COALESCE(SUM(amount),0) a, COALESCE(SUM(principal_amount),0) p, COALESCE(SUM(interest_amount),0) i')->first();
        $repayments = $base->with(['loan', 'borrower', 'collector', 'cashAccount'])->latest('received_on')->latest('id')->paginate(25)->withQueryString();

        return view('repayments.index', [
            'repayments' => $repayments, 'totals' => $totals, 'from' => $from, 'to' => $to,
            'accounts' => CashAccount::orderBy('id')->get(),
            'collectors' => $user->can('loans.view_all') ? User::orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function receipt(Repayment $repayment)
    {
        $this->authorize('view', $repayment);

        return view('repayments.receipt', $this->receiptData($repayment) + ['standalone' => true]);
    }

    public function receiptPdf(Repayment $repayment, PdfService $pdf)
    {
        $this->authorize('view', $repayment);
        $html = view('repayments.receipt-document', $this->receiptData($repayment))->render();
        $bytes = $pdf->render($html, $repayment->status !== 'posted' ? 'REVERSED' : ($repayment->borrower->is_demo ? 'DEMO' : null), 'P', $repayment->receipt_number);

        return $pdf->download($bytes, $repayment->receipt_number.'.pdf');
    }

    public function proof(Repayment $repayment, DocumentVault $vault)
    {
        $this->authorize('view', $repayment);
        abort_unless($repayment->proof_path && $vault->exists($repayment->proof_path), 404);

        return $vault->response($repayment->proof_path, null, $repayment->receipt_number.'-proof');
    }

    private function receiptData(Repayment $repayment): array
    {
        $repayment->load(['loan.borrower.address', 'allocations.installment', 'collector', 'cashAccount']);
        $loan = $repayment->loan;
        $after = $loan->summary();

        return ['r' => $repayment, 'loan' => $loan, 'after' => $after];
    }
}
