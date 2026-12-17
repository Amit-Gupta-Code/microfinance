<x-layouts.app :title="$account->name">
  <x-page-header :title="__('Cashbook').' — '.$account->displayName()" :subtitle="$account->typeLabel()" :back="route('cash.index')"/>
  <form class="card mb-4 flex flex-wrap items-end gap-2 p-3"><x-field :label="__('From')" name="from" type="date" :value="$from"/><x-field :label="__('To')" name="to" type="date" :value="$to"/><button class="btn-navy">{{ __('Show') }}</button></form>
  <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <x-stat-card label="Opening balance" hi="प्रारंभिक शेष" :value="inr($opening)" tone="slate"/>
    <x-stat-card label="Cash in" hi="आया" :value="inr((int) $in)" tone="emerald" icon="in"/>
    <x-stat-card label="Cash out" hi="गया" :value="inr((int) $out)" tone="red" icon="out"/>
    <x-stat-card label="Closing balance" hi="अंतिम शेष" :value="inr($closing)" tone="navy"/>
  </div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Entry') }}</th><th>{{ __('Description') }}</th><th class="text-right">{{ __('In') }}</th><th class="text-right">{{ __('Out') }}</th><th class="text-right">{{ __('Balance') }}</th></tr></thead>
    <tbody><tr class="bg-slate-50 dark:bg-navy-950"><td colspan="5">{{ __('Opening balance') }}</td><td class="num text-right font-semibold">{{ inr($opening) }}</td></tr>
      @forelse($rows as $r)<tr><td>{{ dmy($r['line']->entry->entry_date) }}</td><td class="text-xs">@can('transactions.view')<a href="{{ route('transactions.show', $r['line']->entry) }}" class="text-emerald-700">{{ $r['line']->entry->entry_number }}</a>@else{{ $r['line']->entry->entry_number }}@endcan</td><td class="text-xs">{{ $r['line']->entry->description }}</td>
        <td class="num text-right text-emerald-700">{{ $r['line']->debit ? inr($r['line']->debit) : '' }}</td><td class="num text-right text-red-600">{{ $r['line']->credit ? inr($r['line']->credit) : '' }}</td><td class="num text-right font-semibold">{{ inr($r['balance']) }}</td></tr>
      @empty <tr><td colspan="6"><x-empty/></td></tr> @endforelse</tbody>
  </table></div>
</x-layouts.app>
