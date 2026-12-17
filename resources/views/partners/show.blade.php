<x-layouts.app :title="$partner->name">
  <x-page-header :title="$partner->name.' — '.$partner->partner_code" :subtitle="__('Partner statement')" :back="route('partners.index')"/>
  <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
    <x-stat-card label="Original investment" hi="मूल निवेश" :value="inr($s['original_investment'])" tone="navy"/>
    <x-stat-card label="Additional" hi="अतिरिक्त" :value="inr($s['additional_contribution'])" tone="blue"/>
    <x-stat-card label="Reinvested" hi="पुनर्निवेश" :value="inr($s['reinvested'])" tone="slate"/>
    <x-stat-card label="Capital returned" hi="लौटाई पूंजी" :value="inr($s['capital_returned'])" tone="slate"/>
    <x-stat-card label="Capital balance" hi="पूंजी शेष" :value="inr($s['capital_balance'])" tone="emerald" :sub="__('Ownership').': '.$ownership.'%'"/>
    <x-stat-card label="Profit allocated" hi="आवंटित लाभ" :value="inr($s['profit_allocated'])" tone="emerald"/>
    <x-stat-card label="Profit withdrawn" hi="निकाला लाभ" :value="inr($s['profit_withdrawn'])" tone="slate"/>
    <x-stat-card label="Profit balance" hi="लाभ शेष" :value="inr($s['profit_balance'])" tone="amber"/>
    <x-stat-card label="Undistributed share" hi="बिना बंटा हिस्सा" :value="inr($s['undistributed_share'])" tone="slate" :estimate="true"/>
    <x-stat-card label="Total balance" hi="कुल शेष" :value="inr($s['remaining_balance'])" tone="navy" :big="true"/>
  </div>
  <div class="grid gap-4 lg:grid-cols-3">
    <div class="table-wrap lg:col-span-2">
      <h3 class="card-title px-4 pt-3">{{ __('Ledger statement') }}</h3>
      <table class="table"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('Entry') }}</th><th>{{ __('Account') }}</th><th>{{ __('Description') }}</th><th class="text-right">{{ __('Amount') }}</th><th class="text-right">{{ __('Balance') }}</th></tr></thead>
        <tbody>@forelse($statement as $r)<tr><td>{{ dmy($r['line']->entry->entry_date) }}</td><td class="text-xs">@can('transactions.view')<a href="{{ route('transactions.show', $r['line']->entry) }}" class="text-emerald-700">{{ $r['line']->entry->entry_number }}</a>@else{{ $r['line']->entry->entry_number }}@endcan</td><td class="text-xs">{{ $r['account'] }}</td><td class="text-xs">{{ $r['line']->entry->description }}</td>
          <td class="num text-right {{ $r['delta'] < 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ $r['delta'] < 0 ? '−' : '+' }}{{ inr(abs($r['delta'])) }}</td><td class="num text-right font-semibold">{{ inr($r['balance']) }}</td></tr>
        @empty <tr><td colspan="6"><x-empty/></td></tr> @endforelse</tbody></table>
    </div>
    <div class="space-y-4">
      <div class="card card-pad"><dl class="dl">
        <dt>{{ __('Type') }}</dt><dd>{{ $partner->type === 'owner' ? __('Owner') : __('Partner') }}</dd>
        <dt>{{ __('Profit share') }}</dt><dd>{{ rtrim(rtrim($partner->profit_share_percent, '0'), '.') }}%</dd>
        <dt>{{ __('Login') }}</dt><dd>{{ $partner->user?->email ?? '—' }}</dd>
        <dt>{{ __('Joined on') }}</dt><dd>{{ dmy($partner->joined_on) }}</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ $partner->is_active ? __('Active') : __('Inactive') }}</dd>
      </dl></div>
      @can('partners.manage')
        <form method="POST" action="{{ route('partners.update', $partner) }}" class="card card-pad space-y-3">@csrf @method('PUT')
          <x-field :label="__('Name')" name="name" :value="$partner->name" required/>
          <x-field :label="__('Mobile')" name="mobile" :value="$partner->mobile"/>
          <x-field :label="__('Email')" name="email" type="email" :value="$partner->email"/>
          <x-field :label="__('Notes')" name="notes" type="textarea" rows="2" :value="$partner->notes"/>
          <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($partner->is_active) class="rounded"> {{ __('Active') }}</label>
          <button class="btn-secondary w-full">{{ __('Save') }}</button>
        </form>
      @endcan
    </div>
  </div>
</x-layouts.app>
