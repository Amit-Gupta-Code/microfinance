<x-layouts.app :title="__($report['title'])">
@php
  $f = $report['filters'];
  $cols = $report['columns'];
  $sortUrl = fn ($k) => request()->fullUrlWithQuery(['sort' => $k, 'dir' => request('sort') === $k && request('dir') !== 'desc' ? 'desc' : 'asc', 'page' => null]);
  $exportQuery = request()->except(['page', 'sort', 'dir', 'search']);
@endphp
<x-page-header :title="$report['title_hi'].' · '.__($report['title'])" :back="route('reports.index')">
  @can('reports.export')
    <div class="flex flex-wrap gap-1">
      <a href="{{ route('reports.export', array_merge(['report' => $key, 'format' => 'pdf'], $exportQuery)) }}" class="btn-secondary btn-sm" target="_blank">PDF</a>
      <a href="{{ route('reports.export', array_merge(['report' => $key, 'format' => 'xlsx'], $exportQuery)) }}" class="btn-secondary btn-sm">Excel</a>
      <a href="{{ route('reports.export', array_merge(['report' => $key, 'format' => 'csv'], $exportQuery)) }}" class="btn-secondary btn-sm">CSV</a>
      <a href="{{ route('reports.export', array_merge(['report' => $key, 'format' => 'print'], $exportQuery)) }}" class="btn-secondary btn-sm" target="_blank"><x-icon name="printer" class="size-4"/>{{ __('Print') }}</a>
    </div>
  @endcan
</x-page-header>

<form class="card mb-4 grid gap-3 p-3 sm:grid-cols-3 lg:grid-cols-6">
  @if(in_array('range', $needs, true))
    <div><label class="label">{{ __('Period') }}</label><select name="preset" class="input">@foreach(['today' => 'Today', 'yesterday' => 'Yesterday', 'last7' => 'Last 7 days', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_fy' => 'This financial year', 'all' => 'All time', 'custom' => 'Custom'] as $k => $l)<option value="{{ $k }}" @selected(request('preset', 'custom') === $k)>{{ __($l) }}</option>@endforeach</select></div>
    <x-field :label="__('From')" name="from" type="date" :value="$f['from']"/>
    <x-field :label="__('To')" name="to" type="date" :value="$f['to']"/>
  @endif
  @if(in_array('as_of', $needs, true))<x-field :label="__('As of date')" name="as_of" type="date" :value="$f['as_of']"/>@endif
  @if(in_array('date', $needs, true))<x-field :label="__('Date')" name="date" type="date" :value="$f['date']"/>@endif
  @php $labels = ['fy' => 'Financial year', 'cash_account_id' => 'Cash account', 'account_id' => 'Account', 'partner_id' => 'Partner', 'borrower_id' => 'Borrower', 'loan_id' => 'Loan', 'staff_id' => 'Staff', 'village' => 'Village', 'district' => 'District', 'status' => 'Status']; @endphp
  @foreach($options as $name => $opts)
    <x-field :label="__($labels[$name] ?? $name)" :name="$name" type="select" :options="$opts" :value="$f[$name] ?? null" :placeholder="'— '.__('All').' —'"/>
  @endforeach
  <div class="flex items-end gap-2"><button class="btn-navy w-full">{{ __('Apply') }}</button></div>
  <input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="dir" value="{{ request('dir') }}">
</form>

@if($report['summary'])
  <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach($report['summary'] as $label => $value)<div class="card p-3"><div class="text-xs text-slate-500">{{ $label }}</div><div class="num text-lg font-bold">{{ $value }}</div></div>@endforeach
  </div>
@endif

<div class="table-wrap">
  <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-3">
    <span class="text-sm text-slate-500">{{ $rows->total() }} {{ __('rows') }}</span>
    <form class="flex gap-2">@foreach(request()->except(['search', 'page']) as $k => $v)@if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
      <input name="search" value="{{ request('search') }}" class="input py-1.5" placeholder="{{ __('Search in results…') }}"><button class="btn-secondary btn-sm"><x-icon name="search" class="size-4"/></button></form>
  </div>
  <table class="table">
    <thead><tr>@foreach($cols as $k => $c)<th class="{{ in_array($c['type'], ['money', 'number', 'percent'], true) ? 'text-right' : '' }}"><a href="{{ $sortUrl($k) }}" class="hover:underline">{{ __($c['label']) }}{{ request('sort') === $k ? (request('dir') === 'desc' ? ' ↓' : ' ↑') : '' }}</a></th>@endforeach</tr></thead>
    <tbody>
      @forelse($rows as $r)
        <tr class="{{ ! empty($r['_bold']) ? 'bg-slate-50 font-bold dark:bg-navy-950' : '' }} {{ ! empty($r['_url']) ? 'cursor-pointer' : '' }}" @if(! empty($r['_url'])) onclick="location.href='{{ $r['_url'] }}'" @endif>
          @foreach($cols as $k => $c)<td class="{{ in_array($c['type'], ['money', 'number', 'percent'], true) ? 'num text-right' : '' }} {{ $c['type'] === 'money' && is_numeric($r[$k] ?? null) && $r[$k] < 0 ? 'text-red-600' : '' }}">{{ \App\Support\ReportFormat::display($r[$k] ?? null, $c['type']) }}</td>@endforeach
        </tr>
      @empty <tr><td colspan="{{ count($cols) }}"><x-empty/></td></tr> @endforelse
    </tbody>
    @if($report['totals'])
      <tfoot><tr>@foreach($cols as $k => $c)<td class="{{ in_array($c['type'], ['money', 'number', 'percent'], true) ? 'num text-right' : '' }}">{{ array_key_exists($k, $report['totals']) ? \App\Support\ReportFormat::display($report['totals'][$k], $c['type']) : ($loop->first ? __('Total') : '') }}</td>@endforeach</tr></tfoot>
    @endif
  </table>
</div>
{{ $rows->links() }}
@if($report['notes'])<div class="mt-4 space-y-1">@foreach($report['notes'] as $n)<p class="text-xs text-slate-500">ℹ {{ $n }}</p>@endforeach</div>@endif
</x-layouts.app>
