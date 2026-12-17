<x-layouts.app :title="__('Activity log')">
  <x-page-header :title="__('Activity log')" :subtitle="__('Tamper-resistant history of financial, security and general activity')"/>
  <form class="card mb-4 grid gap-3 p-3 sm:grid-cols-6">
    <input name="q" value="{{ request('q') }}" class="input sm:col-span-2" placeholder="{{ __('Action, reference or reason…') }}">
    <select name="category" class="input"><option value="">{{ __('All categories') }}</option>@foreach(['financial' => 'Financial', 'security' => 'Security', 'activity' => 'Activity'] as $k => $l)<option value="{{ $k }}" @selected(request('category') === $k)>{{ __($l) }}</option>@endforeach</select>
    <select name="user_id" class="input"><option value="">{{ __('All users') }}</option>@foreach($users as $id => $n)<option value="{{ $id }}" @selected(request('user_id') == $id)>{{ $n }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ request('from') }}" class="input"><div class="flex gap-2"><input type="date" name="to" value="{{ request('to') }}" class="input"><button class="btn-navy"><x-icon name="search" class="size-4"/></button></div>
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('When') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Reference') }}</th><th>{{ __('Changes') }}</th><th>{{ __('Reason') }}</th><th>IP</th></tr></thead>
    <tbody>@forelse($logs as $l)
      <tr><td class="whitespace-nowrap text-xs">{{ dmy_time($l->created_at) }}</td><td class="text-xs">{{ $l->user?->name ?? 'System' }}</td>
        <td><span class="{{ $l->category === 'financial' ? 'badge-green' : ($l->category === 'security' ? 'badge-red' : 'badge-slate') }}">{{ $l->action }}</span></td>
        <td class="text-xs">{{ $l->reference }} @if($l->loan_id)<a href="{{ route('loans.show', $l->loan_id) }}" class="text-emerald-700">#{{ $l->loan_id }}</a>@endif</td>
        <td class="max-w-md text-[11px]">@if($l->old_values || $l->new_values)<details><summary class="cursor-pointer text-slate-500">{{ __('Show') }}</summary>
          @foreach(array_unique(array_merge(array_keys($l->old_values ?? []), array_keys($l->new_values ?? []))) as $k)<div><b>{{ $k }}</b>: <span class="text-red-600">{{ is_scalar($l->old_values[$k] ?? null) ? $l->old_values[$k] : json_encode($l->old_values[$k] ?? null, JSON_UNESCAPED_UNICODE) }}</span> → <span class="text-emerald-700">{{ is_scalar($l->new_values[$k] ?? null) ? $l->new_values[$k] : json_encode($l->new_values[$k] ?? null, JSON_UNESCAPED_UNICODE) }}</span></div>@endforeach</details>@endif</td>
        <td class="text-xs">{{ $l->reason }}</td><td class="text-xs text-slate-500">{{ $l->ip_address }}</td></tr>
    @empty <tr><td colspan="7"><x-empty/></td></tr> @endforelse</tbody>
  </table></div>
  {{ $logs->links() }}
</x-layouts.app>
