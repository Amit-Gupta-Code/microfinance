<?php

namespace App\Http\Controllers;

use App\Models\AccountingPeriod;
use App\Models\ExpenseCategory;
use App\Models\LoanProduct;
use App\Services\AuditLogger;
use App\Support\Settings;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    /** Keys editable on the settings page, with validation rules. */
    private const EDITABLE = [
        'business.name' => ['required', 'string', 'max:150'],
        'business.name_hi' => ['nullable', 'string', 'max:150'],
        'business.address' => ['nullable', 'string', 'max:300'],
        'business.place' => ['nullable', 'string', 'max:100'],
        'business.phone' => ['nullable', 'string', 'max:30'],
        'business.registration_details' => ['nullable', 'string', 'max:300'],
        'compliance.max_annualized_rate' => ['required', 'numeric', 'min:0', 'max:1000'],
        'compliance.max_principal_rupees' => ['required', 'integer', 'min:1', 'max:100000000'],
        'compliance.max_processing_fee_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        'compliance.allow_principal_only' => ['boolean'],
        'compliance.allow_interest_only' => ['boolean'],
        'compliance.early_repayment_terms' => ['required', 'string', 'max:1000'],
        'compliance.early_repayment_terms_hi' => ['required', 'string', 'max:1000'],
        'compliance.charges_text' => ['required', 'string', 'max:1000'],
        'compliance.charges_text_hi' => ['required', 'string', 'max:1000'],
        'compliance.reviewed_by' => ['nullable', 'string', 'max:200'],
        'compliance.real_lending_mode' => ['boolean'],
        'loans.require_signed_agreement' => ['boolean'],
        'borrowers.document_retention_years' => ['required', 'integer', 'min:1', 'max:30'],
    ];

    private const BOOLEANS = ['compliance.allow_principal_only', 'compliance.allow_interest_only', 'compliance.real_lending_mode', 'loans.require_signed_agreement'];

    public function index()
    {
        return view('settings.index', [
            's' => Settings::all(),
            'periods' => AccountingPeriod::with('locker')->orderByDesc('start_date')->get(),
            'categories' => ExpenseCategory::orderBy('name')->get(),
            'products' => LoanProduct::orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, AuditLogger $audit)
    {
        $input = [];
        foreach (array_keys(self::EDITABLE) as $k) {
            $input[$k] = in_array($k, self::BOOLEANS, true) ? $request->boolean(str_replace('.', '__', $k)) : $request->input(str_replace('.', '__', $k));
        }
        $v = validator($input, self::EDITABLE)->validate();

        if ($v['compliance.real_lending_mode'] && ! Settings::realLendingMode()) {
            $request->validate([
                'legal_review_confirmed' => ['accepted'],
                'compliance__reviewed_by' => ['required', 'string', 'min:3'],
            ], ['legal_review_confirmed.accepted' => __('Confirm that a lawyer has reviewed your agreement templates, rates and licensing before enabling real lending mode.')]);
        }

        $old = Settings::all();
        $v['compliance.max_principal'] = (string) ((int) $v['compliance.max_principal_rupees'] * 100);
        unset($v['compliance.max_principal_rupees']);
        $changed = [];
        foreach ($v as $k => $val) {
            $val = is_bool($val) ? ($val ? '1' : '0') : (string) ($val ?? '');
            if ((string) ($old[$k] ?? '') !== $val) {
                $changed[$k] = [$old[$k] ?? null, $val];
                Settings::set($k, $val);
            }
        }
        if ($changed) {
            $audit->log('settings.updated', null, array_map(fn ($c) => $c[0], $changed), array_map(fn ($c) => $c[1], $changed), null, 'security');
        }

        return back()->with('success', __('Settings saved.'));
    }

    public function storePeriod(Request $request, AuditLogger $audit)
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);
        $overlap = AccountingPeriod::where('start_date', '<=', $v['end_date'])->where('end_date', '>=', $v['start_date'])->exists();
        if ($overlap) {
            return back()->with('error', __('This period overlaps an existing period.'));
        }
        $p = AccountingPeriod::create($v + ['status' => 'open']);
        $audit->log('period.created', $p, [], $v, null, 'security');

        return back()->with('success', __('Accounting period created.'));
    }

    public function togglePeriod(Request $request, AccountingPeriod $period, AuditLogger $audit)
    {
        $v = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $lock = $period->status === 'open';
        $period->update($lock ? ['status' => 'locked', 'locked_by' => $request->user()->id, 'locked_at' => now()] : ['status' => 'open', 'locked_by' => null, 'locked_at' => null]);
        $audit->log($lock ? 'period.locked' : 'period.unlocked', $period, [], ['name' => $period->name], $v['reason'], 'security');

        return back()->with('success', $lock ? __('Period locked. No entries can be posted with dates inside it.') : __('Period reopened.'));
    }
}
