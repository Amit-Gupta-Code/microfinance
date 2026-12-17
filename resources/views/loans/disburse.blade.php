<x-layouts.app :title="__('Record disbursement')">
  <x-page-header :title="__('Record disbursement').' — '.$loan->loan_number" :subtitle="$loan->borrower->full_name" :back="route('loans.show', $loan)"/>
  @if($requireAgreement && $loan->status !== 'agreement_acknowledged')
    <div class="mb-4 rounded-xl border border-red-300 bg-red-50 p-4 text-sm text-red-800">{{ __('The loan agreement must be signed (acknowledged) before disbursement can be recorded.') }} <a href="{{ route('loans.show', $loan) }}" class="font-semibold underline">{{ __('Go to loan') }}</a></div>
  @endif
  <div class="grid gap-4 lg:grid-cols-3">
    <form method="POST" action="{{ route('loans.disburse.store', $loan) }}" class="card card-pad space-y-4 lg:col-span-2" x-data="confirmForm('{{ __('Confirm disbursement') }}')" @submit.prevent="ask()">
      @csrf
      <input type="hidden" name="idempotency_key" value="{{ $key }}">
      <input type="hidden" name="confirm" value="1">
      <input type="hidden" data-preview="{{ __('Borrower') }}" value="{{ $loan->borrower->full_name }} ({{ $loan->loan_number }})">
      <input type="hidden" data-preview="{{ __('Principal disbursed') }}" data-money value="{{ \App\Support\Money::toRupeesString($loan->principal) }}">
      <div class="rounded-xl bg-slate-50 p-4 dark:bg-navy-950"><div class="text-sm text-slate-500">{{ __('Principal to be disbursed') }}</div><div class="num text-3xl font-bold">{{ inr($loan->principal) }}</div><div class="text-xs text-slate-500">{{ \App\Support\AmountInWords::inr($loan->principal, app()->getLocale()) }}</div></div>
      <div class="grid gap-4 sm:grid-cols-2">
        <x-field :label="__('Disbursement date')" name="disbursed_on" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}" max="{{ today()->toDateString() }}"/>
        <div>
          <label class="label">{{ __('Paid from (cash account)') }} *</label>
          <select name="cash_account_id" class="input" required data-preview="{{ __('Paid from') }}">
            @foreach($accounts as $a)<option value="{{ $a['account']->id }}" @selected($a['account']->id === $loan->funding_cash_account_id) @disabled($a['balance'] < $loan->principal)>{{ $a['account']->displayName() }} — {{ inr($a['balance']) }}{{ $a['balance'] < $loan->principal ? ' ('.__('insufficient').')' : '' }}</option>@endforeach
          </select>
        </div>
        <x-field :label="__('Method')" name="payment_method" type="select" :placeholder="false" :options="collect(\App\Models\Repayment::METHODS)->map(fn ($l) => __($l))" preview="{{ __('Method') }}"/>
        <x-field :label="__('Reference (optional)')" name="external_reference" :help="__('e.g. UPI/bank reference of the transfer you made outside this app')" preview="{{ __('Reference') }}"/>
        <x-field :label="__('Processing fee collected (₹)')" name="processing_fee_collected" money :value="\App\Support\Money::toRupeesString($loan->processing_fee)" preview="{{ __('Processing fee') }}"/>
        <x-field :label="__('Notes')" name="notes"/>
      </div>
      <div class="notice"><x-icon name="info" class="size-4 shrink-0"/>{{ __('After saving: available cash decreases by the principal, outstanding principal increases by the same amount, and the loan becomes Active. Total business value does not change. Expected interest is NOT income.') }}</div>
      <button class="btn-primary w-full" @disabled($requireAgreement && $loan->status !== 'agreement_acknowledged')><x-icon name="out" class="size-4"/>{{ __('Review & record disbursement') }}</button>
      <x-confirm-modal/>
    </form>
    <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Loan') }}</h3>
      <dl class="dl"><dt>{{ __('Total interest') }}</dt><dd class="num">{{ inr($loan->total_interest) }}</dd><dt>{{ __('Total payable') }}</dt><dd class="num">{{ inr($loan->total_payable) }}</dd><dt>{{ __('Installments') }}</dt><dd>{{ $loan->installments_count }} × {{ inr($loan->installment_amount) }}</dd><dt>{{ __('First due') }}</dt><dd>{{ dmy($loan->first_due_date) }}</dd><dt>{{ __('Agreement') }}</dt><dd>{{ $loan->agreement?->agreement_number ?? '—' }} <x-status :status="$loan->agreement?->status ?? 'pending'"/></dd></dl>
    </div>
  </div>
</x-layouts.app>
