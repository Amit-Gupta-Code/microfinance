<x-layouts.app :title="__('Cash')">
  <x-page-header :title="__('नकद') . ' · ' . __('Cash & Accounts')" :subtitle="__('Where the money is physically held. Transfers move cash between holders; they are not income.')">
    <a href="{{ route('cash.daily') }}" class="btn-secondary"><x-icon name="calendar" class="size-4"/>{{ __('Daily cash report') }}</a>
    @can('cash.reconcile')<a href="{{ route('cash.reconcile') }}" class="btn-secondary"><x-icon name="check" class="size-4"/>{{ __('Cash count') }}</a>@endcan
    @can('cash.manage')<a href="{{ route('cash.transfer') }}" class="btn-primary"><x-icon name="arrows" class="size-4"/>{{ __('Transfer') }}</a>@endcan
  </x-page-header>
  <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-6">
    <x-stat-card label="Total available cash" hi="कुल उपलब्ध नकद" :value="inr($holdings['total'])" tone="emerald" icon="wallet"/>
    @foreach(\App\Models\CashAccount::TYPES as $k => $l)<x-stat-card :label="$l" :value="inr($holdings['by_type'][$k] ?? 0)" tone="slate"/>@endforeach
  </div>
  <div class="table-wrap mb-4">
    <table class="table"><thead><tr><th>{{ __('Account') }}</th><th>{{ __('Type') }}</th><th>{{ __('Holder') }}</th><th class="text-right">{{ __('Balance') }}</th><th></th></tr></thead>
      <tbody>@foreach($holdings['accounts'] as $a)
        <tr class="{{ $a['account']->is_active ? '' : 'opacity-50' }}"><td class="font-semibold"><a href="{{ route('cash.show', $a['account']) }}" class="text-emerald-700">{{ $a['account']->displayName() }}</a><div class="text-xs font-normal text-slate-500">{{ $a['account']->bank_details }}</div></td>
          <td>{{ $a['account']->typeLabel() }}</td><td class="text-xs">{{ $a['account']->partner?->name ?? $a['account']->user?->name ?? '—' }}</td>
          <td class="num text-right font-bold {{ $a['balance'] < 0 ? 'text-red-600' : '' }}">{{ inr($a['balance']) }}</td><td><a href="{{ route('cash.show', $a['account']) }}" class="btn-secondary btn-sm">{{ __('Cashbook') }}</a></td></tr>
      @endforeach</tbody></table>
  </div>
  <div class="grid gap-4 lg:grid-cols-2">
    <div class="table-wrap"><h3 class="card-title px-4 pt-3">{{ __('Recent transfers') }}</h3>
      <table class="table"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('From → To') }}</th><th class="text-right">{{ __('Amount') }}</th></tr></thead>
        <tbody>@forelse($transfers as $t)<tr class="{{ $t->status !== 'posted' ? 'opacity-50 line-through' : '' }}"><td>{{ dmy($t->transfer_date) }}<div class="text-xs text-slate-500">{{ $t->transfer_number }}</div></td><td class="text-xs">{{ $t->from->name }} → {{ $t->to->name }}<div class="text-slate-500">{{ $t->notes }}</div></td><td class="num text-right font-semibold">{{ inr($t->amount) }}</td></tr>
        @empty <tr><td colspan="3"><x-empty/></td></tr> @endforelse</tbody></table></div>
    <div class="table-wrap"><h3 class="card-title px-4 pt-3">{{ __('Cash counts') }}</h3>
      <table class="table"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('Account') }}</th><th class="text-right">{{ __('Recorded') }}</th><th class="text-right">{{ __('Physical') }}</th><th class="text-right">{{ __('Difference') }}</th><th>{{ __('Status') }}</th></tr></thead>
        <tbody>@forelse($reconciliations as $r)<tr><td>{{ dmy($r->reconciliation_date) }}</td><td class="text-xs">{{ $r->cashAccount->name }}</td><td class="num text-right">{{ inr($r->recorded_balance) }}</td><td class="num text-right">{{ inr($r->physical_balance) }}</td><td class="num text-right {{ $r->difference ? 'font-bold text-red-600' : '' }}">{{ $r->difference < 0 ? '−' : '' }}{{ inr(abs($r->difference)) }}</td><td><x-status :status="$r->status"/></td></tr>
        @empty <tr><td colspan="6"><x-empty/></td></tr> @endforelse</tbody></table></div>
  </div>
  @can('cash.manage')
    <details class="card card-pad mt-4"><summary class="cursor-pointer font-semibold">+ {{ __('Add cash account') }}</summary>
      <form method="POST" action="{{ route('cash.store') }}" class="mt-3 grid gap-3 sm:grid-cols-3">@csrf
        <x-field :label="__('Name')" name="name" required/><x-field :label="__('Name (Hindi)')" name="name_hi"/>
        <x-field :label="__('Type')" name="type" type="select" :placeholder="false" :options="collect(\App\Models\CashAccount::TYPES)->map(fn ($l) => __($l))"/>
        <x-field :label="__('Partner (if partner cash)')" name="partner_id" type="select" :options="$partners"/>
        <x-field :label="__('User (if staff/owner cash)')" name="user_id" type="select" :options="$users"/>
        <x-field :label="__('Bank details (record only)')" name="bank_details"/>
        <div class="sm:col-span-3 flex justify-end"><button class="btn-primary">{{ __('Save') }}</button></div>
        <p class="help sm:col-span-3">{{ __('A bank account here is only a manual record. This app never connects to any bank.') }}</p>
      </form></details>
  @endcan
</x-layouts.app>
