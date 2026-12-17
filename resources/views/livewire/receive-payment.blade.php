<div class="grid gap-4 lg:grid-cols-5">
  <div class="space-y-4 lg:col-span-3">
    @if(! $loan)
      <div class="card card-pad">
        <h2 class="card-title mb-3">{{ __('Find borrower or loan') }} · ग्राहक खोजें</h2>
        <input wire:model.live.debounce.300ms="search" class="input text-lg" placeholder="{{ __('Name, mobile, borrower ID, village or loan number…') }}" autofocus>
        <div class="mt-3 divide-y divide-slate-100 dark:divide-navy-800">
          @foreach($matches as $m)
            <button type="button" wire:click="selectLoan({{ $m->id }})" class="flex w-full items-center justify-between py-3 text-left hover:bg-slate-50 dark:hover:bg-navy-950">
              <span><b>{{ $m->borrower->full_name }}</b> <span class="text-xs text-slate-500">{{ $m->loan_number }} · {{ $m->borrower->address?->village }}</span></span>
              <x-status :status="$m->status"/>
            </button>
          @endforeach
          @if(mb_strlen($search) >= 2 && $matches->isEmpty())<p class="py-4 text-sm text-slate-500">{{ __('No running loan found.') }}</p>@endif
        </div>
      </div>
    @else
      <div class="card p-4">
        <div class="flex items-start justify-between gap-2">
          <div><div class="text-lg font-bold">{{ $loan->borrower->full_name }}</div><div class="text-sm text-slate-500">{{ $loan->loan_number }} · {{ $loan->borrower->borrower_code }} · {{ $loan->borrower->address?->village }}</div></div>
          <button type="button" wire:click="clearLoan" class="btn-secondary btn-sm">{{ __('Change') }}</button>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
          <div class="rounded-lg bg-slate-50 p-2 dark:bg-navy-950"><div class="text-xs text-slate-500">{{ __('Outstanding') }}</div><div class="num font-bold">{{ inr($s['outstanding']) }}</div></div>
          <div class="rounded-lg bg-slate-50 p-2 dark:bg-navy-950"><div class="text-xs text-slate-500">{{ __('Principal') }}</div><div class="num font-semibold">{{ inr($s['remaining_principal']) }}</div></div>
          <div class="rounded-lg bg-slate-50 p-2 dark:bg-navy-950"><div class="text-xs text-slate-500">{{ __('Interest') }}</div><div class="num font-semibold">{{ inr($s['remaining_interest']) }}</div></div>
          <div class="rounded-lg p-2 {{ $s['overdue_amount'] ? 'bg-red-50 text-red-700 dark:bg-red-900/20' : 'bg-slate-50 dark:bg-navy-950' }}"><div class="text-xs opacity-70">{{ __('Overdue') }}</div><div class="num font-semibold">{{ inr($s['overdue_amount']) }}</div></div>
        </div>
        @if($s['next_installment'])<p class="mt-2 text-sm">{{ __('Next installment') }}: <b>{{ dmy($s['next_installment']->due_date) }}</b> — <span class="num">{{ inr($s['next_installment']->remaining()) }}</span></p>@endif
      </div>

      <div class="card card-pad space-y-4">
        <div>
          <label class="label">{{ __('Amount received') }} (₹) *</label>
          <div class="relative"><span class="absolute inset-y-0 left-3 flex items-center text-xl font-semibold text-slate-400">₹</span>
            <input wire:model.live.debounce.400ms="amount" inputmode="decimal" class="input num pl-8 text-2xl font-bold @error('amount') input-error @enderror" autocomplete="off"></div>
          @error('amount')<p class="error">{{ $message }}</p>@enderror
          @if($amount !== '' && is_numeric($amount))<p class="help">{{ \App\Support\AmountInWords::inr(\App\Support\Money::toPaise($amount), app()->getLocale()) }}</p>@endif
          <div class="mt-2 flex flex-wrap gap-2">
            @if($s['next_installment'])<button type="button" wire:click="$set('amount', '{{ \App\Support\Money::toRupeesString($s['next_installment']->remaining()) }}')" class="btn-secondary btn-sm">{{ __('Next installment') }}</button>@endif
            @if($s['overdue_amount'])<button type="button" wire:click="$set('amount', '{{ \App\Support\Money::toRupeesString($s['overdue_amount']) }}')" class="btn-secondary btn-sm">{{ __('All overdue') }}</button>@endif
            <button type="button" wire:click="$set('amount', '{{ \App\Support\Money::toRupeesString($s['outstanding']) }}')" class="btn-secondary btn-sm">{{ __('Full outstanding') }}</button>
          </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <div><label class="label">{{ __('Allocation') }}</label>
            <select wire:model.live="mode" class="input">
              <option value="auto">{{ __('Automatic (oldest due first, interest then principal)') }}</option>
              @if(\App\Support\Settings::bool('compliance.allow_principal_only'))<option value="principal_only">{{ __('Principal only') }}</option>@endif
              @if(\App\Support\Settings::bool('compliance.allow_interest_only'))<option value="interest_only">{{ __('Interest only') }}</option>@endif
              @can('repayments.manual_allocation')<option value="manual">{{ __('Manual split (owner)') }}</option>@endcan
            </select>@error('mode')<p class="error">{{ $message }}</p>@enderror</div>
          <div><label class="label">{{ __('Date received') }} *</label><input type="date" wire:model.live="received_on" max="{{ today()->toDateString() }}" class="input @error('received_on') input-error @enderror">@error('received_on')<p class="error">{{ $message }}</p>@enderror</div>
          @if($mode === 'manual')
            <div><label class="label">{{ __('Principal part') }} (₹)</label><input wire:model.live.debounce.400ms="principal_part" inputmode="decimal" class="input num">@error('principal_part')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="label">{{ __('Interest part') }} (₹)</label><input wire:model.live.debounce.400ms="interest_part" inputmode="decimal" class="input num">@error('interest_part')<p class="error">{{ $message }}</p>@enderror</div>
          @endif
          <div><label class="label">{{ __('Received into') }} *</label><select wire:model.live="cash_account_id" class="input">@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->displayName() }}</option>@endforeach</select></div>
          <div><label class="label">{{ __('Method') }}</label><select wire:model.live="payment_method" class="input">@foreach(\App\Models\Repayment::METHODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
          <div><label class="label">{{ __('Reference (optional)') }}</label><input wire:model.blur="external_reference" class="input" placeholder="{{ __('UPI / bank reference') }}"></div>
          <div><label class="label">{{ __('Proof (optional)') }}</label><input type="file" wire:model="proof" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">@error('proof')<p class="error">{{ $message }}</p>@enderror</div>
          <div class="sm:col-span-2"><label class="label">{{ __('Notes') }}</label><input wire:model.blur="notes" class="input"></div>
        </div>
        <button type="button" wire:click="review" wire:loading.attr="disabled" class="btn-primary w-full text-base"><x-icon name="check" class="size-5"/>{{ __('Review payment') }}</button>
      </div>
    @endif
  </div>

  <div class="lg:col-span-2">
    @if($loan)
      <div class="card card-pad sticky top-20">
        <h3 class="card-title mb-3">{{ __('Allocation preview') }} · बंटवारा <span wire:loading class="text-xs font-normal text-slate-400">…</span></h3>
        @if($previewError)<div class="rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ $previewError }}</div>@endif
        @if($preview)
          <dl class="dl">
            <dt>{{ __('Principal') }}</dt><dd class="num font-semibold">{{ inr($preview['principal']) }}</dd>
            <dt>{{ __('Interest') }}</dt><dd class="num font-semibold">{{ inr($preview['interest']) }}</dd>
            <dt>{{ __('Remaining principal after') }}</dt><dd class="num">{{ inr($preview['remaining_principal_after']) }}</dd>
            <dt>{{ __('Remaining interest after') }}</dt><dd class="num">{{ inr($preview['remaining_interest_after']) }}</dd>
            <dt>{{ __('Outstanding after') }}</dt><dd class="num font-bold">{{ inr($preview['outstanding_after']) }}</dd>
          </dl>
          @if($preview['closes_loan'])<div class="mt-2 rounded-lg bg-emerald-50 p-2 text-sm font-semibold text-emerald-800">{{ __('This payment closes the loan.') }}</div>@endif
          <table class="table mt-3 text-xs"><thead><tr><th>#</th><th>{{ __('Due') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Interest') }}</th></tr></thead>
            <tbody>@foreach($preview['lines'] as $l)<tr><td>{{ $l['no'] }}</td><td>{{ dmy($l['due_date']) }}</td><td class="num text-right">{{ inr($l['principal'], false) }}</td><td class="num text-right">{{ inr($l['interest'], false) }}</td></tr>@endforeach</tbody></table>
        @elseif(! $previewError)
          <p class="text-sm text-slate-500">{{ __('Enter the amount to see how it will be applied.') }}</p>
        @endif
      </div>
    @endif
  </div>

  @if($confirming && $preview)
    <div class="fixed inset-0 z-[70] flex items-end justify-center bg-navy-950/60 sm:items-center sm:p-4">
      <div class="card w-full max-w-lg rounded-b-none p-5 sm:rounded-2xl">
        <div class="mb-3 flex items-center gap-2"><span class="grid size-9 place-items-center rounded-xl bg-amber-100 text-amber-700"><x-icon name="shield"/></span><h3 class="text-lg font-bold">{{ __('Confirm payment entry') }}</h3></div>
        <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-navy-800 dark:border-navy-800">
          @foreach([__('Borrower') => $loan->borrower->full_name.' ('.$loan->loan_number.')', __('Amount') => inr($preview['amount']), __('Principal') => inr($preview['principal']), __('Interest') => inr($preview['interest']),
            __('Date') => dmy($received_on), __('Received into') => $accounts->firstWhere('id', $cash_account_id)?->displayName(), __('Method') => __(\App\Models\Repayment::METHODS[$payment_method]), __('Outstanding after') => inr($preview['outstanding_after'])] as $k => $v)
            <div class="flex justify-between gap-3 px-3 py-2"><dt class="text-slate-500">{{ $k }}</dt><dd class="num text-right font-semibold">{{ $v }}</dd></div>
          @endforeach
        </dl>
        <p class="notice mt-3"><x-icon name="info" class="size-4 shrink-0"/><span>{{ __('This only RECORDS a transaction that already happened outside this app. No money will be transferred or collected.') }}<br><span class="text-xs opacity-80">यह केवल रिकॉर्ड है — इस ऐप से कोई पैसा भेजा या लिया नहीं जाता।</span></span></p>
        <div class="mt-4 flex justify-end gap-2">
          <button type="button" class="btn-secondary" wire:click="$set('confirming', false)">{{ __('Cancel') }}</button>
          <button type="button" class="btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save">{{ __('Confirm & Save') }}</button>
        </div>
      </div>
    </div>
  @endif
</div>
