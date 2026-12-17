<x-layouts.app :title="$loan->loan_number">
@php
  $u = auth()->user();
  $b = $loan->borrower;
  $ag = $loan->agreement;
  $agv = $ag?->currentVersion;
  $paidPct = $loan->total_payable ? min(100, round((($s['principal_recovered'] + $s['interest_recovered']) / $loan->total_payable) * 100)) : 0;
@endphp
<div class="card mb-4 p-4">
  <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
    <div>
      <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-bold">{{ $loan->loan_number }}</h1><x-status :status="$loan->status"/>@if($loan->is_restructured)<span class="badge-amber">{{ __('Restructured') }} v{{ $loan->schedule_version }}</span>@endif @if($loan->is_demo)<span class="badge-amber">DEMO</span>@endif</div>
      <a href="{{ route('borrowers.show', $b) }}" class="mt-1 block text-sm font-semibold text-emerald-700">{{ $b->full_name }} · {{ $b->borrower_code }}</a>
      <div class="text-sm text-slate-500">{{ $b->address?->village }} · {{ __('Staff') }}: {{ $loan->staff?->name ?? '—' }}</div>
    </div>
    <div class="flex flex-wrap gap-2">
      @if($loan->isRunning())
        @can('collect', $loan)<a href="{{ route('payments.receive', ['loan' => $loan->id]) }}" class="btn-primary"><x-icon name="in" class="size-4"/>{{ __('पैसा प्राप्त करें') }}</a>@endcan
      @endif
      <a href="{{ route('loans.schedule.print', $loan) }}" target="_blank" class="btn-secondary"><x-icon name="printer" class="size-4"/>{{ __('Schedule') }}</a>
      @can('reports.view')<a href="{{ route('reports.show', ['report' => 'loan_statement', 'loan_id' => $loan->id]) }}" class="btn-secondary"><x-icon name="document" class="size-4"/>{{ __('Statement') }}</a>@endcan
    </div>
  </div>
</div>

{{-- Lifecycle actions (before disbursement) --}}
@if($loan->isPreDisbursement())
  <div class="card card-pad mb-4">
    <h3 class="card-title mb-3">{{ __('Next steps') }} · अगला कदम</h3>
    <ol class="mb-4 grid gap-2 text-xs sm:grid-cols-5">
      @foreach(['draft' => 'Draft', 'pending_review' => 'Review', 'approved' => 'Approved', 'agreement_acknowledged' => 'Agreement signed', 'active' => 'Disbursed'] as $k => $l)
        @php $order = array_keys(\App\Models\Loan::STATUSES); $done = array_search($loan->status, $order) >= array_search($k, $order); @endphp
        <li class="rounded-lg p-2 text-center {{ $done ? 'bg-emerald-50 font-semibold text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200' : 'bg-slate-50 text-slate-500 dark:bg-navy-950' }}">{{ __($l) }}</li>
      @endforeach
    </ol>
    <div class="flex flex-wrap gap-2">
      @if(in_array($loan->status, ['draft', 'pending_review', 'approved', 'agreement_pending'], true))
        @can('update', $loan)<a href="{{ route('loans.edit', $loan) }}" class="btn-secondary"><x-icon name="pencil" class="size-4"/>{{ __('Edit terms') }}</a>@endcan
      @endif
      @if($loan->status === 'draft')
        @can('update', $loan)<form method="POST" action="{{ route('loans.submit', $loan) }}">@csrf<button class="btn-navy">{{ __('Submit for review') }}</button></form>@endcan
      @endif
      @if(in_array($loan->status, ['draft', 'pending_review'], true))
        @can('loans.approve')<form method="POST" action="{{ route('loans.approve', $loan) }}">@csrf<button class="btn-primary"><x-icon name="check" class="size-4"/>{{ __('Approve') }}</button></form>@endcan
      @endif
      @if(in_array($loan->status, ['approved', 'agreement_pending', 'agreement_acknowledged'], true))
        @can('agreements.manage')
          @if(! $agv || $agv->status === 'superseded')
            <form method="POST" action="{{ route('loans.agreement.generate', $loan) }}" class="flex gap-2">@csrf
              <select name="language" class="input w-auto"><option value="hi">हिंदी</option><option value="en">English</option></select>
              <button class="btn-navy"><x-icon name="document" class="size-4"/>{{ __('Generate agreement') }}</button></form>
          @elseif($agv->status === 'draft')
            <a href="{{ route('agreements.sign', $agv) }}" class="btn-navy"><x-icon name="pencil" class="size-4"/>{{ __('Capture signature acknowledgements') }}</a>
            <a href="{{ route('agreements.pdf', $agv) }}" target="_blank" class="btn-secondary">{{ __('Draft PDF') }}</a>
          @endif
        @endcan
        @if($ag)<a href="{{ route('agreements.show', $ag) }}" class="btn-secondary">{{ __('Agreement') }} {{ $ag->agreement_number }} <x-status :status="$agv?->status ?? $ag->status"/></a>@endif
      @endif
      @if($loan->status === 'agreement_acknowledged' || ($loan->status === 'approved' && ! \App\Support\Settings::bool('loans.require_signed_agreement')))
        @can('loans.disburse')<a href="{{ route('loans.disburse', $loan) }}" class="btn-primary"><x-icon name="out" class="size-4"/>{{ __('Record disbursement') }}</a>@endcan
      @endif
      @can('loans.approve')
        <details class="w-full"><summary class="cursor-pointer text-sm text-red-600">{{ __('Cancel this loan') }}</summary>
          <form method="POST" action="{{ route('loans.cancel', $loan) }}" class="mt-2 flex gap-2">@csrf<input name="reason" required minlength="5" class="input" placeholder="{{ __('Reason') }}"><button class="btn-danger">{{ __('Cancel loan') }}</button></form></details>
      @endcan
    </div>
  </div>
@endif

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
  <x-stat-card label="Principal" hi="मूलधन" :value="inr($s['principal'])" tone="navy" icon="banknotes"/>
  <x-stat-card label="Total payable" hi="कुल देय" :value="inr($s['total_payable'])" tone="slate" :sub="__('Interest').': '.inr($s['total_interest'])"/>
  <x-stat-card label="Recovered" hi="वसूल" :value="inr($s['principal_recovered'] + $s['interest_recovered'])" tone="emerald" icon="in" :sub="__('P').' '.inr($s['principal_recovered']).' · '.__('I').' '.inr($s['interest_recovered'])"/>
  <x-stat-card label="Outstanding" hi="बाकी" :value="inr($s['outstanding'])" :tone="$s['overdue_amount'] ? 'red' : 'blue'" :sub="__('P').' '.inr($s['remaining_principal']).' · '.__('I').' '.inr($s['remaining_interest'])"/>
</div>
<div class="mb-4 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-navy-800"><div class="h-full bg-emerald-500" style="width: {{ $paidPct }}%"></div></div>

<div class="grid gap-4 lg:grid-cols-3">
  <div class="space-y-4 lg:col-span-2">
    @if($s['overdue_amount'])
      <div class="rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:bg-red-900/20 dark:text-red-200">
        <b>{{ __('Overdue') }}: {{ inr($s['overdue_amount']) }}</b> — {{ $s['overdue_count'] }} {{ __('installments') }}, {{ $s['overdue_days'] }} {{ __('days') }}. {{ __('No automatic penalty is charged.') }}
      </div>
    @endif

    <div class="table-wrap">
      <div class="flex items-center justify-between px-4 pt-3"><h3 class="card-title">{{ __('Repayment schedule') }} (v{{ $loan->schedule_version }})</h3><span class="text-xs text-slate-500">{{ $s['paid_installments'] }}/{{ $s['installments'] }} {{ __('paid') }}</span></div>
      <table class="table">
        <thead><tr><th>#</th><th>{{ __('Due date') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Interest') }}</th><th class="text-right">{{ __('Total') }}</th><th class="text-right">{{ __('Paid') }}</th><th class="text-right">{{ __('Remaining') }}</th><th>{{ __('Status') }}</th></tr></thead>
        <tbody>
          @foreach($loan->installments as $i)
            @php $st = $i->calendarState(); @endphp
            <tr class="{{ $st === 'overdue' ? 'bg-red-50/60 dark:bg-red-900/10' : '' }}">
              <td>{{ $i->installment_no }}</td><td>{{ dmy($i->due_date) }}</td>
              <td class="num text-right">{{ inr($i->principal_due, false) }}</td><td class="num text-right">{{ inr($i->interest_due, false) }}</td>
              <td class="num text-right font-semibold">{{ inr($i->total_due, false) }}</td><td class="num text-right text-emerald-700">{{ inr($i->paidTotal(), false) }}</td>
              <td class="num text-right">{{ inr($i->remaining(), false) }}</td>
              <td><x-status :status="$st === 'upcoming' ? $i->status : $st" :label="__(ucfirst(str_replace('_', ' ', $st === 'upcoming' ? $i->status : $st)))"/></td>
            </tr>
          @endforeach
        </tbody>
        <tfoot><tr><td colspan="2">{{ __('Total') }}</td><td class="num text-right">{{ inr($loan->installments->sum('principal_due'), false) }}</td><td class="num text-right">{{ inr($loan->installments->sum('interest_due'), false) }}</td><td class="num text-right">{{ inr($loan->installments->sum('total_due'), false) }}</td><td class="num text-right">{{ inr($loan->installments->sum(fn ($i) => $i->paidTotal()), false) }}</td><td class="num text-right">{{ inr($loan->installments->sum(fn ($i) => $i->remaining()), false) }}</td><td></td></tr></tfoot>
      </table>
    </div>

    @foreach($oldSchedules as $ver => $rows)
      <details class="card p-3"><summary class="cursor-pointer text-sm font-semibold">{{ __('Original schedule') }} v{{ $ver }} ({{ __('superseded, kept for history') }})</summary>
        <table class="table mt-2 text-xs"><tbody>@foreach($rows as $i)<tr><td>{{ $i->installment_no }}</td><td>{{ dmy($i->due_date) }}</td><td class="num text-right">{{ inr($i->total_due) }}</td><td class="num text-right">{{ inr($i->paidTotal()) }}</td><td>{{ $i->status }}</td></tr>@endforeach</tbody></table></details>
    @endforeach

    <div class="table-wrap">
      <h3 class="card-title px-4 pt-3">{{ __('Repayments') }}</h3>
      <table class="table">
        <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Receipt') }}</th><th class="text-right">{{ __('Amount') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Interest') }}</th><th>{{ __('Method') }}</th><th>{{ __('By') }}</th><th></th></tr></thead>
        <tbody>@forelse($repayments as $r)
          <tr class="{{ $r->status !== 'posted' ? 'opacity-50 line-through' : '' }}"><td>{{ dmy($r->received_on) }}</td><td>{{ $r->receipt_number }}</td><td class="num text-right font-semibold">{{ inr($r->amount) }}</td><td class="num text-right">{{ inr($r->principal_amount) }}</td><td class="num text-right">{{ inr($r->interest_amount) }}</td><td class="text-xs">{{ $r->methodLabel() }}</td><td class="text-xs">{{ $r->collector?->name }}</td>
            <td><a href="{{ route('repayments.receipt', $r) }}" class="btn-secondary btn-sm"><x-icon name="printer" class="size-4"/></a></td></tr>
        @empty <tr><td colspan="8"><x-empty :message="__('No repayments recorded yet.')"/></td></tr> @endforelse</tbody>
      </table>
    </div>

    @if($loan->adjustments->isNotEmpty() || $loan->writeOffs->isNotEmpty() || $loan->restructures->isNotEmpty())
      <div class="card card-pad">
        <h3 class="card-title mb-2">{{ __('Adjustments, restructures and write-offs') }}</h3>
        @foreach($loan->adjustments as $a)
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0 dark:border-navy-800">
            <div><b>{{ $a->adjustment_number }}</b> · {{ __(ucfirst(str_replace('_', ' ', $a->type))) }} · {{ dmy($a->adjustment_date) }} · {{ $a->reason }} <x-status :status="$a->status"/></div>
            <div class="flex items-center gap-2"><span class="num font-semibold">{{ inr($a->amount) }}</span>
              @if($a->status === 'posted' && $u->can('transactions.reverse'))
                <form method="POST" action="{{ route('adjustments.reverse', $a) }}" class="flex gap-1" onsubmit="return confirm('{{ __('Reverse this adjustment?') }}')">@csrf<input name="reason" required minlength="5" class="input py-1 text-xs" placeholder="{{ __('Reason') }}"><button class="btn-secondary btn-sm">{{ __('Reverse') }}</button></form>
              @endif</div>
          </div>
        @endforeach
        @foreach($loan->restructures as $r)<div class="py-2 text-sm"><b>{{ $r->restructure_number }}</b> · {{ dmy($r->restructure_date) }} · v{{ $r->old_schedule_version }}→v{{ $r->new_schedule_version }} · {{ __('Principal') }} {{ inr($r->outstanding_principal) }} · {{ __('New interest') }} {{ inr($r->new_interest) }} · {{ $r->reason }}</div>@endforeach
        @foreach($loan->writeOffs as $w)<div class="py-2 text-sm text-red-700"><b>{{ $w->write_off_number }}</b> · {{ dmy($w->write_off_date) }} · {{ __('Principal loss') }} {{ inr($w->principal_amount) }} · {{ $w->reason }} <x-status :status="$w->status"/></div>@endforeach
      </div>
    @endif

    <div class="card card-pad">
      <h3 class="card-title mb-2">{{ __('Follow-ups') }} · फॉलो-अप</h3>
      <div class="mb-3 rounded-lg bg-slate-50 p-2 text-xs text-slate-600 dark:bg-navy-950">{{ __('Polite, respectful contact only. No harassment, shaming or contacting the borrower\'s contacts.') }}</div>
      @can('followups.create')
      <form method="POST" action="{{ route('loans.followups.store', $loan) }}" class="mb-4 grid gap-2 sm:grid-cols-6">@csrf
        <select name="contact_type" class="input">@foreach(\App\Models\CollectionFollowup::CONTACT_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
        <select name="outcome" class="input">@foreach(\App\Models\CollectionFollowup::OUTCOMES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
        <input type="date" name="promise_to_pay_date" class="input" title="{{ __('Promise to pay date') }}">
        <input type="date" name="next_followup_date" class="input" title="{{ __('Next follow-up') }}">
        <input name="notes" class="input" placeholder="{{ __('Notes') }}">
        <button class="btn-navy">{{ __('Save') }}</button>
      </form>
      @endcan
      @forelse($loan->followups->sortByDesc('id') as $f)
        <div class="border-b border-slate-100 py-2 text-sm last:border-0 dark:border-navy-800"><b>{{ __(\App\Models\CollectionFollowup::OUTCOMES[$f->outcome] ?? $f->outcome) }}</b> · {{ __(\App\Models\CollectionFollowup::CONTACT_TYPES[$f->contact_type] ?? '') }} · {{ dmy($f->followup_date) }} · {{ $f->user?->name }}
          @if($f->promise_to_pay_date)<span class="badge-amber">{{ __('Promise') }}: {{ dmy($f->promise_to_pay_date) }}</span>@endif @if($f->next_followup_date)<span class="badge-blue">{{ __('Next') }}: {{ dmy($f->next_followup_date) }}</span>@endif
          @if($f->notes)<div class="text-slate-500">{{ $f->notes }}</div>@endif</div>
      @empty <p class="text-sm text-slate-500">{{ __('No follow-ups yet.') }}</p> @endforelse
    </div>
  </div>

  <div class="space-y-4">
    <div class="card card-pad">
      <h3 class="card-title mb-2">{{ __('Loan terms') }}</h3>
      <dl class="dl">
        <dt>{{ __('Interest method') }}</dt><dd>{{ $loan->methodLabel() }}</dd>
        <dt>{{ __('Rate') }}</dt><dd>{{ $loan->rateLabel() }}</dd>
        <dt>{{ __('Duration') }}</dt><dd>{{ $loan->duration_value }} {{ __($loan->duration_unit) }} ({{ $loan->term_days }} {{ __('days') }})</dd>
        <dt>{{ __('Frequency') }}</dt><dd>{{ $loan->frequencyLabel() }} · {{ $loan->installments_count }} × {{ inr($loan->installment_amount) }}</dd>
        <dt>{{ __('Start date') }}</dt><dd>{{ dmy($loan->start_date) }}</dd>
        <dt>{{ __('First due') }}</dt><dd>{{ dmy($loan->first_due_date) }}</dd>
        <dt>{{ __('Maturity') }}</dt><dd>{{ dmy($loan->maturity_date) }}</dd>
        <dt>{{ __('Annualized rate (simple)') }}</dt><dd class="num">{{ $loan->annualized_rate }}%</dd>
        <dt>{{ __('Processing fee') }}</dt><dd class="num">{{ inr($loan->processing_fee) }}</dd>
        <dt>{{ __('Purpose') }}</dt><dd>{{ $loan->purpose ?: '—' }}</dd>
        <dt>{{ __('Funding source') }}</dt><dd>{{ $loan->fundingAccount?->displayName() }}</dd>
        <dt>{{ __('Responsible partner') }}</dt><dd>{{ $loan->partner?->name ?? '—' }}</dd>
        <dt>{{ __('Guarantor') }}</dt><dd>{{ $loan->guarantor?->name ?? '—' }}</dd>
        <dt>{{ __('Disbursed on') }}</dt><dd>{{ dmy($loan->disbursed_on) }}</dd>
        <dt>{{ __('Closed on') }}</dt><dd>{{ dmy($loan->closed_on) }}</dd>
        <dt>{{ __('Created by') }}</dt><dd>{{ $loan->creator?->name }} · {{ dmy($loan->created_at) }}</dd>
        <dt>{{ __('Approved by') }}</dt><dd>{{ $loan->approver?->name ?? '—' }} {{ $loan->approved_at ? '· '.dmy($loan->approved_at) : '' }}</dd>
      </dl>
      @if($loan->calculation_notes)<div class="mt-2 space-y-1">@foreach($loan->calculation_notes as $n)<p class="text-xs text-slate-500">ℹ {{ $n }}</p>@endforeach</div>@endif
      @if($loan->cancelled_reason)<p class="mt-2 text-sm text-red-700">{{ __('Cancelled') }}: {{ $loan->cancelled_reason }}</p>@endif
    </div>

    @foreach($loan->disbursements as $d)
      <div class="card card-pad text-sm"><h3 class="card-title mb-1">{{ __('Disbursement') }}</h3>
        <b>{{ $d->disbursement_number }}</b> · {{ dmy($d->disbursed_on) }} · <span class="num">{{ inr($d->amount) }}</span> · {{ $d->cashAccount?->name }} · {{ \App\Models\Repayment::METHODS[$d->payment_method] ?? $d->payment_method }} <x-status :status="$d->status"/>
        @if($d->processing_fee_collected)<div class="text-xs text-slate-500">{{ __('Processing fee collected') }}: {{ inr($d->processing_fee_collected) }}</div>@endif</div>
    @endforeach

    @can('loans.approve')
      <form method="POST" action="{{ route('loans.assign', $loan) }}" class="card card-pad">@csrf
        <label class="label">{{ __('Assigned collection staff') }}</label>
        <div class="flex gap-2"><select name="assigned_staff_id" class="input"><option value="">—</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected($loan->assigned_staff_id == $id)>{{ $n }}</option>@endforeach</select><button class="btn-secondary">{{ __('Save') }}</button></div>
      </form>
    @endcan

    @if($loan->isRunning())
      @can('loans.waive')
        <details class="card card-pad"><summary class="cursor-pointer font-semibold">{{ __('Approved waiver') }} · छूट</summary>
          <form method="POST" action="{{ route('loans.waive', $loan) }}" class="mt-3 space-y-3" x-data="confirmForm('{{ __('Confirm waiver') }}')" @submit.prevent="ask()">@csrf
            <x-field :label="__('Waiver type')" name="type" type="select" :placeholder="false" :options="['interest' => __('Interest waiver (memo; no income was booked)'), 'principal' => __('Principal waiver (recorded as credit loss)')]" preview="{{ __('Type') }}"/>
            <x-field :label="__('Amount')" name="amount" money required preview="{{ __('Amount') }}" :help="__('Remaining interest').': '.inr($s['remaining_interest']).' · '.__('Remaining principal').': '.inr($s['remaining_principal'])"/>
            <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
            <x-field :label="__('Reason')" name="reason" required minlength="5" preview="{{ __('Reason') }}"/>
            <button class="btn-secondary w-full">{{ __('Review waiver') }}</button>
            <x-confirm-modal/>
          </form>
        </details>
        @can('repayments.create')
        <details class="card card-pad"><summary class="cursor-pointer font-semibold">{{ __('Early settlement') }} · पूर्व भुगतान</summary>
          <form method="POST" action="{{ route('loans.settle', $loan) }}" class="mt-3 space-y-3" x-data="confirmForm('{{ __('Confirm early settlement') }}')" @submit.prevent="ask()">@csrf
            <input type="hidden" name="idempotency_key" value="{{ $key }}">
            <p class="text-xs text-slate-500">{{ __('Remaining principal must be collected in full. Any remaining interest not collected is recorded as an approved interest waiver.') }} {{ __('Remaining') }}: {{ __('P') }} {{ inr($s['remaining_principal']) }} + {{ __('I') }} {{ inr($s['remaining_interest']) }}</p>
            <x-field :label="__('Amount received')" name="amount" money required :value="\App\Support\Money::toRupeesString($s['outstanding'])" preview="{{ __('Amount received') }}"/>
            <x-field :label="__('Interest waiver')" name="waiver" money value="0" preview="{{ __('Interest waiver') }}"/>
            <x-field :label="__('Waiver reason')" name="waiver_reason" preview="{{ __('Waiver reason') }}"/>
            <x-field :label="__('Date received')" name="received_on" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
            <x-field :label="__('Received into')" name="cash_account_id" type="select" :placeholder="false" :options="$cashAccounts->mapWithKeys(fn ($c) => [$c->id => $c->displayName()])" preview="{{ __('Received into') }}"/>
            <x-field :label="__('Method')" name="payment_method" type="select" :placeholder="false" :options="collect(\App\Models\Repayment::METHODS)->map(fn ($l) => __($l))" preview="{{ __('Method') }}"/>
            <x-field :label="__('Reference (optional)')" name="external_reference"/>
            <button class="btn-secondary w-full">{{ __('Review settlement') }}</button>
            <x-confirm-modal/>
          </form>
        </details>
        @endcan
      @endcan
      @can('loans.restructure')<a href="{{ route('loans.restructure', $loan) }}" class="btn-secondary w-full">{{ __('Restructure loan') }}</a>@endcan
      @can('loans.write_off')
        <details class="card card-pad border-red-200"><summary class="cursor-pointer font-semibold text-red-700">{{ __('Write off') }} · बट्टे खाते</summary>
          <form method="POST" action="{{ route('loans.write-off', $loan) }}" class="mt-3 space-y-3" x-data="confirmForm('{{ __('Confirm write-off') }}')" @submit.prevent="ask()">@csrf
            <p class="text-xs text-red-700">{{ __('Remaining principal :p will be recorded as a credit loss. Uncollected interest is not income and is simply dropped.', ['p' => inr($s['remaining_principal'])]) }}</p>
            <input type="hidden" name="confirm" value="1">
            <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
            <x-field :label="__('Reason')" name="reason" type="textarea" rows="2" required minlength="5" preview="{{ __('Reason') }}"/>
            <button class="btn-danger w-full">{{ __('Review write-off') }}</button>
            <x-confirm-modal/>
          </form>
        </details>
      @endcan
    @endif

    <div class="card card-pad">
      <h3 class="card-title mb-2">{{ __('Notes') }}</h3>
      <form method="POST" action="{{ route('loans.notes.store', $loan) }}" class="mb-3 flex gap-2">@csrf<input name="body" required class="input" placeholder="{{ __('Add a note…') }}"><button class="btn-secondary">{{ __('Add') }}</button></form>
      @foreach($loan->notesList()->with('user')->get() as $n)<div class="border-b border-slate-100 py-1 text-sm last:border-0 dark:border-navy-800">{{ $n->body }} <div class="text-xs text-slate-500">{{ $n->user?->name }} · {{ dmy_time($n->created_at) }}</div></div>@endforeach
    </div>
  </div>
</div>
</x-layouts.app>
