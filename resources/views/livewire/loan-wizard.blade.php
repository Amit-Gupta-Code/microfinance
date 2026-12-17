<div>
  @php $p = $preview; @endphp
  <ol class="mb-5 grid grid-cols-3 gap-1 text-center text-xs">
    @foreach([1 => ['Borrower', 'ग्राहक'], 2 => ['Loan terms', 'लोन की शर्तें'], 3 => ['Review', 'जाँच']] as $n => [$en, $hi])
      <li class="flex flex-col items-center gap-1">
        <span class="grid size-8 place-items-center rounded-full text-sm font-bold {{ $n < $step ? 'bg-emerald-600 text-white' : ($n === $step ? 'bg-navy-800 text-white' : 'bg-slate-200 text-slate-500 dark:bg-navy-800') }}">{{ $n < $step ? '✓' : $n }}</span>
        <span class="font-medium">{{ $hi }}</span><span class="text-slate-500">{{ $en }}</span>
      </li>
    @endforeach
  </ol>

  @if($step === 1)
    <div class="card card-pad">
      <h2 class="card-title mb-3">{{ __('Select borrower') }} · ग्राहक चुनें</h2>
      <input wire:model.live.debounce.300ms="search" class="input text-lg" placeholder="{{ __('Name, mobile, borrower ID or village…') }}" autofocus>
      <div class="mt-3 divide-y divide-slate-100 dark:divide-navy-800">
        @foreach($matches as $m)
          <button type="button" wire:click="selectBorrower({{ $m->id }})" class="flex w-full items-center justify-between py-3 text-left hover:bg-slate-50 dark:hover:bg-navy-950">
            <span><b>{{ $m->full_name }}</b> <span class="text-xs text-slate-500">{{ $m->borrower_code }} · {{ $m->relationLabel() }}: {{ $m->relation_name }} · {{ $m->address?->village }}</span></span>
            <x-icon name="chevron-right" class="size-4 text-slate-400"/>
          </button>
        @endforeach
        @if(mb_strlen($search) >= 2 && $matches->isEmpty())<p class="py-4 text-sm text-slate-500">{{ __('No borrower found.') }} @can('borrowers.create')<a href="{{ route('borrowers.create') }}" class="font-semibold text-emerald-700">{{ __('Add new borrower') }}</a>@endcan</p>@endif
      </div>
    </div>
  @else
    <div class="mb-4 card flex items-center justify-between p-3 text-sm">
      <div><span class="text-slate-500">{{ __('Borrower') }}:</span> <b>{{ $borrower?->full_name }}</b> <span class="text-slate-500">{{ $borrower?->borrower_code }} · {{ $borrower?->address?->village }}</span></div>
      @if(! $loanId && $step === 2)<button type="button" wire:click="$set('step', 1)" class="btn-secondary btn-sm">{{ __('Change') }}</button>@endif
    </div>
  @endif

  @if($step === 2)
    <div class="grid gap-4 lg:grid-cols-5">
      <div class="card card-pad space-y-4 lg:col-span-3">
        @error('calc')<div class="rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-800">{{ $message }}</div>@enderror
        <div class="grid gap-4 sm:grid-cols-2">
          <div><label class="label">{{ __('Loan product (optional)') }}</label>
            <select wire:model="loan_product_id" wire:change="applyProduct" class="input"><option value="">—</option>@foreach($products as $pr)<option value="{{ $pr->id }}">{{ $pr->name }}</option>@endforeach</select></div>
          <div><label class="label">{{ __('Principal amount') }} (₹) *</label>
            <div class="relative"><span class="absolute inset-y-0 left-3 flex items-center font-semibold text-slate-400">₹</span>
            <input wire:model.live.debounce.400ms="principal" inputmode="decimal" class="input num pl-7 text-lg font-semibold @error('principal') input-error @enderror" placeholder="20000"></div>
            @if($principal !== '' && is_numeric($principal))<p class="help">{{ \App\Support\AmountInWords::inr(\App\Support\Money::toPaise($principal), app()->getLocale()) }}</p>@endif
            @error('principal')<p class="error">{{ $message }}</p>@enderror</div>
          <div class="sm:col-span-2"><label class="label">{{ __('Interest method') }}</label>
            <select wire:model.live="interest_method" class="input">@foreach(\App\Models\Loan::METHODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
          @if($interest_method === 'fixed_amount')
            <div><label class="label">{{ __('Fixed total interest') }} (₹) *</label><input wire:model.live.debounce.400ms="fixed_interest_amount" inputmode="decimal" class="input num @error('fixed_interest_amount') input-error @enderror">@error('fixed_interest_amount')<p class="error">{{ $message }}</p>@enderror</div>
          @else
            <div><label class="label">{{ __('Interest rate (%)') }} *</label><input wire:model.live.debounce.400ms="interest_rate" inputmode="decimal" class="input num @error('interest_rate') input-error @enderror">@error('interest_rate')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="label">{{ __('Rate period') }}</label>
              <select wire:model.live="rate_period" class="input" @disabled($interest_method === 'simple_annual')>
                @foreach(\App\Models\Loan::RATE_PERIODS as $k => $l)
                  @if(!($interest_method === 'reducing_emi' && $k === 'term'))<option value="{{ $k }}">{{ __($l) }}</option>@endif
                @endforeach
              </select></div>
          @endif
          <div class="grid grid-cols-2 gap-2"><div><label class="label">{{ __('Duration') }} *</label><input type="number" min="1" wire:model.live.debounce.400ms="duration_value" class="input num"></div>
            <div><label class="label">&nbsp;</label><select wire:model.live="duration_unit" class="input"><option value="days">{{ __('Days') }}</option><option value="weeks">{{ __('Weeks') }}</option><option value="months">{{ __('Months') }}</option></select></div></div>
          <div><label class="label">{{ __('Repayment frequency') }}</label><select wire:model.live="frequency" class="input">@foreach(\App\Models\Loan::FREQUENCIES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
          @if(! in_array($frequency, ['single', 'custom'], true))
            <div><label class="label">{{ __('Number of installments (optional)') }}</label><input type="number" min="1" wire:model.live.debounce.400ms="installments_count" class="input num" placeholder="{{ __('Auto from duration') }}"></div>
          @endif
          <div><label class="label">{{ __('Loan start date') }}</label><input type="date" wire:model.live="start_date" class="input"></div>
          @if($frequency !== 'custom')<div><label class="label">{{ __('First due date (optional)') }}</label><input type="date" wire:model.live="first_due_date" class="input @error('first_due_date') input-error @enderror">@error('first_due_date')<p class="error">{{ $message }}</p>@enderror</div>@endif
        </div>
        @if($frequency === 'custom')
          <div class="rounded-xl border border-slate-200 p-3 dark:border-navy-800">
            <div class="mb-2 text-sm font-semibold">{{ __('Custom schedule — amounts must add up to the total payable') }}</div>
            @foreach($custom as $i => $row)
              <div class="mb-2 flex gap-2" wire:key="c{{ $i }}"><input type="date" wire:model.live="custom.{{ $i }}.due_date" class="input"><input wire:model.live.debounce.400ms="custom.{{ $i }}.amount" inputmode="decimal" class="input num" placeholder="₹"><button type="button" wire:click="removeCustomRow({{ $i }})" class="btn-secondary btn-sm">✕</button></div>
            @endforeach
            <button type="button" wire:click="addCustomRow" class="btn-secondary btn-sm">+ {{ __('Add row') }}</button>
          </div>
        @endif
        <div class="grid gap-4 sm:grid-cols-2">
          <div><label class="label">{{ __('Funding source (cash account)') }} *</label><select wire:model.live="funding_cash_account_id" class="input">@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->displayName() }}</option>@endforeach</select></div>
          <div><label class="label">{{ __('Responsible partner') }}</label><select wire:model="responsible_partner_id" class="input"><option value="">—</option>@foreach($partners as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
          <div><label class="label">{{ __('Assigned collection staff') }}</label><select wire:model="assigned_staff_id" class="input"><option value="">—</option>@foreach($staff as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
          <div><label class="label">{{ __('Guarantor') }}</label><select wire:model="guarantor_id" class="input"><option value="">—</option>@foreach($borrower?->guarantors ?? [] as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select></div>
          <div><label class="label">{{ __('Processing fee (₹, optional)') }}</label><input wire:model.live.debounce.400ms="processing_fee" inputmode="decimal" class="input num">@error('processing_fee')<p class="error">{{ $message }}</p>@enderror</div>
          <div><label class="label">{{ __('Loan purpose') }}</label><input wire:model="purpose" class="input" placeholder="{{ __('e.g. Dairy, shop stock, farming') }}"></div>
          <div class="sm:col-span-2"><label class="label">{{ __('Notes') }}</label><textarea wire:model="notes" rows="2" class="input"></textarea></div>
          @if($loanId)<div class="sm:col-span-2"><label class="label">{{ __('Reason for change') }}</label><input wire:model="change_reason" class="input"><p class="help">{{ __('Changing terms supersedes any unsigned/signed agreement; a fresh agreement and consent are required.') }}</p></div>@endif
        </div>
      </div>

      {{-- Live calculator --}}
      <div class="lg:col-span-2">
        <div class="card card-pad sticky top-20 space-y-3">
          <h3 class="card-title flex items-center gap-2"><x-icon name="chart" class="size-5"/>{{ __('Live calculation') }} <span wire:loading class="text-xs font-normal text-slate-400">…</span></h3>
          @if($calcError)<div class="rounded-lg bg-red-50 p-2 text-sm text-red-700">{{ $calcError }}</div>@endif
          @if($p)
            <dl class="dl">
              <dt>{{ __('Principal') }}</dt><dd class="num">{{ inr($p['principal']) }}</dd>
              <dt>{{ __('Total interest') }}</dt><dd class="num">{{ inr($p['total_interest']) }}</dd>
              <dt>{{ __('Total payable') }}</dt><dd class="num text-lg font-bold">{{ inr($p['total_payable']) }}</dd>
              <dt>{{ __('Installments') }}</dt><dd class="num">{{ $p['installments_count'] }} × {{ inr($p['installment_amount']) }}</dd>
              <dt>{{ __('First due') }}</dt><dd>{{ dmy($p['first_due_date']) }}</dd>
              <dt>{{ __('Maturity') }}</dt><dd>{{ dmy($p['maturity_date']) }} ({{ $p['term_days'] }} {{ __('days') }})</dd>
              <dt>{{ __('Effective monthly rate') }}</dt><dd class="num">{{ $p['monthly_equivalent_rate'] }}%</dd>
              <dt>{{ __('Annualized rate (simple)') }}</dt><dd class="num font-semibold {{ $p['compliance']['ok'] ? '' : 'text-red-600' }}">{{ $p['annualized_rate'] }}%</dd>
            </dl>
            @if($fund)
              <div class="rounded-lg bg-slate-50 p-2 text-sm dark:bg-navy-950">
                <div class="flex justify-between"><span>{{ __('Available in') }} {{ $fund->name }}</span><span class="num">{{ inr($fundBalance) }}</span></div>
                <div class="flex justify-between font-semibold {{ $fundBalance - $p['principal'] < 0 ? 'text-red-600' : 'text-emerald-700' }}"><span>{{ __('Available cash after disbursement') }}</span><span class="num">{{ inr($fundBalance - $p['principal']) }}</span></div>
              </div>
            @endif
            @foreach($p['compliance']['issues'] as $issue)<div class="rounded-lg border border-red-300 bg-red-50 p-2 text-xs text-red-800">⚠ {{ $issue }}</div>@endforeach
            @foreach($p['notes'] as $note)<p class="text-xs text-slate-500">ℹ {{ $note }}</p>@endforeach
            <details><summary class="cursor-pointer text-sm font-semibold text-emerald-700">{{ __('Repayment schedule') }} ({{ count($p['schedule']) }})</summary>
              <div class="mt-2 max-h-72 overflow-auto"><table class="table text-xs"><thead><tr><th>#</th><th>{{ __('Due') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Interest') }}</th><th class="text-right">{{ __('Total') }}</th></tr></thead>
                <tbody>@foreach($p['schedule'] as $r)<tr><td>{{ $r['no'] }}</td><td>{{ dmy($r['due_date']) }}</td><td class="num text-right">{{ inr($r['principal'], false) }}</td><td class="num text-right">{{ inr($r['interest'], false) }}</td><td class="num text-right">{{ inr($r['total'], false) }}</td></tr>@endforeach</tbody></table></div>
            </details>
          @elseif(! $calcError)
            <p class="text-sm text-slate-500">{{ __('Enter the principal and terms to see the calculation.') }}</p>
          @endif
          <button type="button" wire:click="review" class="btn-navy w-full" @disabled(! $p || ! $p['compliance']['ok'])>{{ __('Review') }} →</button>
        </div>
      </div>
    </div>
  @endif

  @if($step === 3 && $p)
    <div class="card card-pad">
      <h2 class="card-title mb-3">{{ __('Review loan terms') }} · शर्तें जाँचें</h2>
      <div class="notice mb-4"><x-icon name="info" class="size-4 shrink-0"/><div>{{ __('Saving creates a loan RECORD only. No money is transferred. Cash and outstanding change only when you record the disbursement after the agreement is acknowledged.') }}<br>यह केवल रिकॉर्ड है — कोई पैसा ट्रांसफर नहीं होता।</div></div>
      <div class="grid gap-4 md:grid-cols-2">
        <dl class="dl">
          <dt>{{ __('Borrower') }}</dt><dd>{{ $borrower?->full_name }} ({{ $borrower?->borrower_code }})</dd>
          <dt>{{ __('Principal') }}</dt><dd class="num font-bold">{{ inr($p['principal']) }}</dd>
          <dt>{{ __('Interest method') }}</dt><dd>{{ __(\App\Models\Loan::METHODS[$interest_method]) }}</dd>
          <dt>{{ __('Total interest') }}</dt><dd class="num">{{ inr($p['total_interest']) }}</dd>
          <dt>{{ __('Total payable') }}</dt><dd class="num font-bold">{{ inr($p['total_payable']) }}</dd>
          <dt>{{ __('Processing fee') }}</dt><dd class="num">{{ inr(\App\Support\Money::toPaise($processing_fee ?: '0')) }}</dd>
        </dl>
        <dl class="dl">
          <dt>{{ __('Installments') }}</dt><dd>{{ $p['installments_count'] }} × {{ inr($p['installment_amount']) }} ({{ __(\App\Models\Loan::FREQUENCIES[$frequency]) }})</dd>
          <dt>{{ __('Start / First due / Maturity') }}</dt><dd>{{ dmy($start_date) }} / {{ dmy($p['first_due_date']) }} / {{ dmy($p['maturity_date']) }}</dd>
          <dt>{{ __('Annualized rate (simple)') }}</dt><dd class="num">{{ $p['annualized_rate'] }}%</dd>
          <dt>{{ __('Funding source') }}</dt><dd>{{ $fund?->displayName() }}</dd>
          <dt>{{ __('Purpose') }}</dt><dd>{{ $purpose ?: '—' }}</dd>
        </dl>
      </div>
      <div class="mt-6 flex flex-wrap justify-between gap-2 border-t border-slate-100 pt-4 dark:border-navy-800">
        <button type="button" wire:click="$set('step', 2)" class="btn-secondary">← {{ __('Back') }}</button>
        <div class="flex gap-2">
          <button type="button" wire:click="save(false)" wire:loading.attr="disabled" class="btn-secondary">{{ __('Save as draft') }}</button>
          <button type="button" wire:click="save(true)" wire:loading.attr="disabled" class="btn-primary"><x-icon name="check" class="size-4"/>{{ __('Save and submit for review') }}</button>
        </div>
      </div>
    </div>
  @endif
</div>
