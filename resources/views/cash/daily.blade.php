<x-layouts.app :title="__('Daily cash report')">
  <x-page-header :title="__('Daily cash report')" :subtitle="dmy($date)" :back="route('cash.index')"><button onclick="window.print()" class="btn-secondary"><x-icon name="printer" class="size-4"/>{{ __('Print') }}</button></x-page-header>
  <form class="no-print card mb-4 flex items-end gap-2 p-3"><x-field :label="__('Date')" name="date" type="date" :value="$date"/><button class="btn-navy">{{ __('Show') }}</button></form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Account') }}</th><th class="text-right">{{ __('Opening') }}</th><th class="text-right">{{ __('Received') }}</th><th class="text-right">{{ __('Paid out') }}</th><th class="text-right">{{ __('Closing') }}</th></tr></thead>
    <tbody>@foreach($report['accounts'] as $r)<tr><td class="font-semibold">{{ $r['account']->displayName() }}</td><td class="num text-right">{{ inr($r['opening']) }}</td><td class="num text-right text-emerald-700">{{ inr($r['receipts']) }}</td><td class="num text-right text-red-600">{{ inr($r['payments']) }}</td><td class="num text-right font-bold">{{ inr($r['closing']) }}</td></tr>@endforeach</tbody>
    <tfoot><tr><td>{{ __('Total') }}</td><td class="num text-right">{{ inr(collect($report['accounts'])->sum('opening')) }}</td><td class="num text-right">{{ inr(collect($report['accounts'])->sum('receipts')) }}</td><td class="num text-right">{{ inr(collect($report['accounts'])->sum('payments')) }}</td><td class="num text-right">{{ inr(collect($report['accounts'])->sum('closing')) }}</td></tr></tfoot>
  </table></div>
  <p class="help mt-2">{{ __('Received/paid out include transfers between accounts; transfers cancel out in the total.') }}</p>
</x-layouts.app>
