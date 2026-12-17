<x-layouts.app :title="__('Integrity check')">
  <x-page-header :title="__('Integrity check')" :subtitle="__('Automatic self-checks of the ledger and the dashboard figures')" :back="route('transactions.index')"/>
  <div class="card card-pad mb-4 space-y-2">
    @foreach($checks as $c)
      <div class="flex items-center justify-between gap-3 rounded-xl p-3 {{ $c['ok'] ? 'bg-emerald-50 dark:bg-emerald-900/20' : 'bg-red-50 dark:bg-red-900/20' }}">
        <div class="flex items-center gap-2"><span class="grid size-7 place-items-center rounded-full {{ $c['ok'] ? 'bg-emerald-600' : 'bg-red-600' }} text-white">{{ $c['ok'] ? '✓' : '✗' }}</span><span class="font-medium">{{ $c['label'] }}</span></div>
        <span class="num text-right text-sm">{{ $c['detail'] }}</span>
      </div>
    @endforeach
  </div>
  <div class="table-wrap"><h3 class="card-title px-4 pt-3">{{ __('Trial balance') }} ({{ dmy(now()) }})</h3>
    <table class="table"><thead><tr><th>{{ __('Code') }}</th><th>{{ __('Account') }}</th><th class="text-right">{{ __('Debit') }}</th><th class="text-right">{{ __('Credit') }}</th></tr></thead>
      <tbody>@foreach($tb['rows'] as $r)<tr><td class="text-xs">{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td class="num text-right">{{ $r['debit'] ? inr($r['debit']) : '' }}</td><td class="num text-right">{{ $r['credit'] ? inr($r['credit']) : '' }}</td></tr>@endforeach</tbody>
      <tfoot><tr><td colspan="2">{{ __('Total') }}</td><td class="num text-right">{{ inr($tb['total_debit']) }}</td><td class="num text-right">{{ inr($tb['total_credit']) }}</td></tr></tfoot></table>
  </div>
</x-layouts.app>
