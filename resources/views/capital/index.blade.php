<x-layouts.app :title="__('Capital')">
@php $p = $position; $partnerOpts = $partners->where('is_active', true)->pluck('name', 'id'); $acctOpts = $accounts->mapWithKeys(fn ($a) => [$a->id => $a->displayName().' — '.inr($a->balance())]); @endphp
<x-page-header :title="__('पूंजी') . ' · ' . __('Capital & Partner Equity')" :subtitle="__('All figures are computed from the ledger.')"/>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
  <x-stat-card label="Starting capital" hi="शुरुआती पूंजी" :value="inr($p['starting_capital'])" tone="navy" icon="building"/>
  <x-stat-card label="Capital added" hi="जोड़ी गई पूंजी" :value="inr($p['capital_added'])" tone="blue" :sub="__('Excludes reinvested profit').': '.inr($p['reinvested'])"/>
  <x-stat-card label="Capital withdrawn" hi="निकाली पूंजी" :value="inr($p['capital_withdrawn'])" tone="slate" icon="out"/>
  <x-stat-card label="Net capital" hi="शुद्ध पूंजी" :value="inr($p['net_capital'])" tone="emerald" icon="wallet"/>
  <x-stat-card label="Realized net profit" hi="वास्तविक शुद्ध लाभ" :value="inr($p['realized_net_profit'])" tone="emerald" icon="trend"/>
  <x-stat-card label="Distributed profit" hi="बांटा गया लाभ" :value="inr($p['distributed_profit'])" tone="slate"/>
  <x-stat-card label="Undistributed profit" hi="बिना बंटा लाभ" :value="inr($undistributed)" tone="amber"/>
  <x-stat-card label="Profit withdrawn" hi="निकाला लाभ" :value="inr($p['profit_withdrawn'])" tone="slate"/>
</div>

<div class="table-wrap mb-4">
  <h3 class="card-title px-4 pt-3">{{ __('Partners') }}</h3>
  <table class="table">
    <thead><tr><th>{{ __('Partner') }}</th><th class="text-right">{{ __('Original') }}</th><th class="text-right">{{ __('Additional') }}</th><th class="text-right">{{ __('Reinvested') }}</th><th class="text-right">{{ __('Capital returned') }}</th><th class="text-right">{{ __('Profit allocated') }}</th><th class="text-right">{{ __('Profit withdrawn') }}</th><th class="text-right">{{ __('Balance') }}</th><th class="text-right">{{ __('Ownership') }}</th><th class="text-right">{{ __('Profit share') }}</th></tr></thead>
    <tbody>@foreach($partners as $pt) @php $s = $summaries[$pt->id]; @endphp
      <tr><td><a href="{{ route('partners.show', $pt) }}" class="font-semibold text-emerald-700">{{ $pt->name }}</a> <span class="text-xs text-slate-500">{{ $pt->partner_code }}</span></td>
        <td class="num text-right">{{ inr($s['original_investment']) }}</td><td class="num text-right">{{ inr($s['additional_contribution']) }}</td><td class="num text-right">{{ inr($s['reinvested']) }}</td><td class="num text-right">{{ inr($s['capital_returned']) }}</td>
        <td class="num text-right">{{ inr($s['profit_allocated']) }}</td><td class="num text-right">{{ inr($s['profit_withdrawn']) }}</td><td class="num text-right font-bold">{{ inr($s['remaining_balance']) }}</td>
        <td class="num text-right">{{ $ownership[$pt->id] ?? '0.00' }}%</td><td class="num text-right">{{ rtrim(rtrim($pt->profit_share_percent, '0'), '.') }}%</td></tr>
    @endforeach</tbody>
  </table>
</div>

@can('capital.manage')
<div class="mb-4 grid gap-4 md:grid-cols-2" x-data="{ tab: 'contribute' }">
  <div class="card card-pad md:col-span-2">
    <div class="mb-4 flex flex-wrap gap-1">
      @foreach(['contribute' => 'Add capital', 'withdraw' => 'Withdrawal', 'reinvest' => 'Reinvest profit', 'distribute' => 'Distribute profit'] as $k => $l)
        <button type="button" @click="tab = '{{ $k }}'" class="tab" :class="tab === '{{ $k }}' && 'active'">{{ __($l) }}</button>
      @endforeach
    </div>

    <form x-show="tab === 'contribute'" method="POST" action="{{ route('capital.contribute') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-3" x-data="confirmForm('{{ __('Confirm capital entry') }}')" @submit.prevent="ask()">@csrf
      <input type="hidden" name="idempotency_key" value="{{ $key }}">
      <x-field :label="__('Partner')" name="partner_id" type="select" :options="$partnerOpts" required preview="{{ __('Partner') }}"/>
      <x-field :label="__('Type')" name="type" type="select" :placeholder="false" :options="['opening' => __('Opening capital (once per partner)'), 'additional' => __('Additional investment')]" preview="{{ __('Type') }}"/>
      <x-field :label="__('Amount')" name="amount" money required preview="{{ __('Amount') }}"/>
      <x-field :label="__('Received into')" name="cash_account_id" type="select" :options="$acctOpts" required preview="{{ __('Cash account') }}"/>
      <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
      <x-field :label="__('Supporting document (optional)')" name="document" type="file"/>
      <x-field :label="__('Notes')" name="notes" class="sm:col-span-2" preview="{{ __('Notes') }}"/>
      <div class="flex items-end"><button class="btn-primary w-full">{{ __('Review') }}</button></div>
      <p class="help sm:col-span-3">{{ __('Effect: available cash ↑ and partner capital ↑. Not income, not profit.') }}</p>
      <x-confirm-modal/>
    </form>

    <form x-show="tab === 'withdraw'" x-cloak method="POST" action="{{ route('capital.withdraw') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-3" x-data="confirmForm('{{ __('Confirm withdrawal') }}')" @submit.prevent="ask()">@csrf
      <input type="hidden" name="idempotency_key" value="{{ $key }}">
      <x-field :label="__('Partner')" name="partner_id" type="select" :options="$partnerOpts" required preview="{{ __('Partner') }}"/>
      <x-field :label="__('Type')" name="type" type="select" :placeholder="false" :options="['profit' => __('Profit withdrawal'), 'capital' => __('Capital withdrawal')]" preview="{{ __('Type') }}"/>
      <x-field :label="__('Amount')" name="amount" money required preview="{{ __('Amount') }}"/>
      <x-field :label="__('Paid from')" name="cash_account_id" type="select" :options="$acctOpts" required preview="{{ __('Cash account') }}"/>
      <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
      <x-field :label="__('Supporting document (optional)')" name="document" type="file"/>
      <x-field :label="__('Notes')" name="notes" class="sm:col-span-2" preview="{{ __('Notes') }}"/>
      <div class="flex items-end"><button class="btn-primary w-full">{{ __('Review') }}</button></div>
      <p class="help sm:col-span-3">{{ __('Profit withdrawal is limited to the partner\'s profit balance (distributed profit). Undistributed expected interest can never be withdrawn.') }}</p>
      <x-confirm-modal/>
    </form>

    <form x-show="tab === 'reinvest'" x-cloak method="POST" action="{{ route('capital.reinvest') }}" class="grid gap-3 sm:grid-cols-3" x-data="confirmForm('{{ __('Confirm reinvestment') }}')" @submit.prevent="ask()">@csrf
      <x-field :label="__('Partner')" name="partner_id" type="select" :options="$partnerOpts" required preview="{{ __('Partner') }}"/>
      <x-field :label="__('Amount')" name="amount" money required preview="{{ __('Amount') }}"/>
      <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
      <x-field :label="__('Notes')" name="notes" class="sm:col-span-2"/>
      <div class="flex items-end"><button class="btn-primary w-full">{{ __('Review') }}</button></div>
      <p class="help sm:col-span-3">{{ __('Moves distributed profit into capital. No cash moves, and it is not counted again as new capital added.') }}</p>
      <x-confirm-modal :action="__('Confirm & Save')"/>
    </form>

    <form x-show="tab === 'distribute'" x-cloak method="POST" action="{{ route('capital.distribute') }}" class="grid gap-3 sm:grid-cols-3" x-data="confirmForm('{{ __('Confirm profit distribution') }}')" @submit.prevent="ask()">@csrf
      <x-field :label="__('Amount to distribute')" name="amount" money required :value="\App\Support\Money::toRupeesString(max(0, $undistributed))" :help="__('Maximum (realized, undistributed)').': '.inr(max(0, $undistributed))" preview="{{ __('Amount') }}"/>
      <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
      <div class="grid grid-cols-2 gap-2"><x-field :label="__('Period from')" name="period_from" type="date"/><x-field :label="__('Period to')" name="period_to" type="date"/></div>
      <x-field :label="__('Notes')" name="notes" class="sm:col-span-2"/>
      <div class="flex items-end"><button class="btn-primary w-full">{{ __('Review') }}</button></div>
      <p class="help sm:col-span-3">{{ __('Splits REALIZED net profit by profit-sharing ratio into each partner\'s profit balance. No cash moves until a profit withdrawal is recorded.') }}</p>
      <x-confirm-modal/>
    </form>
  </div>
</div>
@endcan

<div class="grid gap-4 lg:grid-cols-2">
  <div class="table-wrap"><h3 class="card-title px-4 pt-3">{{ __('Capital contributions') }}</h3>
    <table class="table"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('No.') }}</th><th>{{ __('Partner') }}</th><th>{{ __('Type') }}</th><th class="text-right">{{ __('Amount') }}</th></tr></thead>
      <tbody>@forelse($contributions as $c)<tr class="{{ $c->status !== 'posted' ? 'opacity-50 line-through' : '' }}"><td>{{ dmy($c->contribution_date) }}</td><td class="text-xs">{{ $c->contribution_number }}</td><td>{{ $c->partner->name }}</td><td class="text-xs">{{ __(\App\Models\PartnerContribution::TYPES[$c->type] ?? $c->type) }}</td><td class="num text-right font-semibold">{{ inr($c->amount) }}</td></tr>
      @empty <tr><td colspan="5"><x-empty/></td></tr> @endforelse</tbody></table></div>
  <div class="table-wrap"><h3 class="card-title px-4 pt-3">{{ __('Withdrawals') }}</h3>
    <table class="table"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('No.') }}</th><th>{{ __('Partner') }}</th><th>{{ __('Type') }}</th><th class="text-right">{{ __('Amount') }}</th></tr></thead>
      <tbody>@forelse($withdrawals as $w)<tr class="{{ $w->status !== 'posted' ? 'opacity-50 line-through' : '' }}"><td>{{ dmy($w->withdrawal_date) }}</td><td class="text-xs">{{ $w->withdrawal_number }}</td><td>{{ $w->partner->name }}</td><td class="text-xs">{{ $w->type === 'profit' ? __('Profit') : __('Capital') }}</td><td class="num text-right font-semibold">{{ inr($w->amount) }}</td></tr>
      @empty <tr><td colspan="5"><x-empty/></td></tr> @endforelse</tbody></table></div>
  <div class="table-wrap lg:col-span-2"><h3 class="card-title px-4 pt-3">{{ __('Profit distributions') }}</h3>
    <table class="table"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('No.') }}</th><th>{{ __('Period') }}</th><th>{{ __('Shares') }}</th><th class="text-right">{{ __('Total') }}</th></tr></thead>
      <tbody>@forelse($distributions as $d)<tr class="{{ $d->status !== 'posted' ? 'opacity-50 line-through' : '' }}"><td>{{ dmy($d->distribution_date) }}</td><td class="text-xs">{{ $d->distribution_number }}</td><td class="text-xs">{{ dmy($d->period_from) }} — {{ dmy($d->period_to) }}</td>
        <td class="text-xs">@foreach($d->shares as $sh){{ $sh->partner->name }}: {{ inr($sh->amount) }}@if(! $loop->last), @endif @endforeach</td><td class="num text-right font-semibold">{{ inr($d->total_amount) }}</td></tr>
      @empty <tr><td colspan="5"><x-empty/></td></tr> @endforelse</tbody></table></div>
</div>
</x-layouts.app>
