<x-layouts.app :title="__('Expenses')">
  <x-page-header :title="__('खर्च') . ' · ' . __('Expenses')" :subtitle="__('Business operating expenses. Pending expenses do not affect any balance until approved.')">
    @can('expenses.create')<a href="{{ route('expenses.create') }}" class="btn-primary"><x-icon name="plus" class="size-4"/>{{ __('खर्च जोड़ें') }}</a>@endcan
  </x-page-header>
  @if($pendingCount)<div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ $pendingCount }} {{ __('expenses waiting for approval.') }} <a href="{{ route('expenses.index', ['status' => 'pending', 'preset' => 'all']) }}" class="font-semibold underline">{{ __('Show') }}</a></div>@endif
  <form class="card mb-4 grid gap-3 p-3 sm:grid-cols-3 lg:grid-cols-7">
    <input name="q" value="{{ request('q') }}" class="input sm:col-span-2" placeholder="{{ __('Search…') }}">
    <select name="preset" class="input">@foreach(['today' => 'Today', 'last7' => 'Last 7 days', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_fy' => 'This financial year', 'all' => 'All time', 'custom' => 'Custom'] as $k => $l)<option value="{{ $k }}" @selected(request('preset', 'this_month') === $k)>{{ __($l) }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ request('from') }}" class="input"><input type="date" name="to" value="{{ request('to') }}" class="input">
    <select name="category" class="input"><option value="">{{ __('All categories') }}</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->displayName() }}</option>@endforeach</select>
    <div class="flex gap-2"><select name="status" class="input"><option value="">{{ __('All') }}</option>@foreach(['posted' => 'Posted', 'pending' => 'Pending', 'rejected' => 'Rejected', 'reversed' => 'Reversed'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($l) }}</option>@endforeach</select><button class="btn-navy"><x-icon name="search" class="size-4"/></button></div>
  </form>
  <div class="mb-4 flex flex-wrap gap-2">
    <span class="badge-slate">{{ __('Total posted') }}: {{ inr((int) $byCategory->sum()) }}</span>
    @foreach($categories as $c) @if($byCategory[$c->id] ?? 0)<span class="badge-blue">{{ $c->displayName() }}: {{ inr((int) $byCategory[$c->id]) }}</span>@endif @endforeach
  </div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('No.') }}</th><th>{{ __('Category') }}</th><th>{{ __('Description') }}</th><th>{{ __('Paid from') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
    <tbody>@forelse($expenses as $e)
      <tr class="{{ in_array($e->status, ['rejected', 'reversed'], true) ? 'opacity-50' : '' }}"><td>{{ dmy($e->expense_date) }}</td><td class="text-xs">{{ $e->expense_number }}</td><td class="text-xs">{{ $e->category->displayName() }}</td>
        <td>{{ $e->description }}<div class="text-xs text-slate-500">{{ $e->paid_by_name ?? $e->paidBy?->name }} · {{ $e->creator?->name }}</div></td><td class="text-xs">{{ $e->cashAccount->name }}</td>
        <td class="num text-right font-semibold">{{ inr($e->amount) }}</td><td><x-status :status="$e->status"/></td>
        <td class="whitespace-nowrap">@if($e->bill_path)<a href="{{ route('expenses.bill', $e) }}" target="_blank" class="btn-secondary btn-sm"><x-icon name="eye" class="size-4"/></a>@endif
          @if($e->status === 'pending')@can('expenses.approve')
            <form method="POST" action="{{ route('expenses.approve', $e) }}" class="inline" onsubmit="return confirm('{{ __('Approve and post this expense? Available cash will decrease by :a.', ['a' => inr($e->amount)]) }}')">@csrf<button class="btn-primary btn-sm">{{ __('Approve') }}</button></form>
            <form method="POST" action="{{ route('expenses.reject', $e) }}" class="inline" onsubmit="this.reason.value = prompt('{{ __('Reason for rejection') }}') || ''; return this.reason.value.length >= 3">@csrf<input type="hidden" name="reason"><button class="btn-secondary btn-sm">{{ __('Reject') }}</button></form>
          @endcan @endif
          @if($e->status === 'posted' && $e->journal_entry_id)@can('transactions.reverse')<a href="{{ route('transactions.show', $e->journal_entry_id) }}" class="btn-secondary btn-sm">{{ __('Entry') }}</a>@endcan @endif</td></tr>
    @empty <tr><td colspan="8"><x-empty/></td></tr> @endforelse</tbody>
  </table></div>
  {{ $expenses->links() }}
  @can('settings.manage')
    <details class="card card-pad mt-4"><summary class="cursor-pointer font-semibold">+ {{ __('Add expense category') }}</summary>
      <form method="POST" action="{{ route('expense-categories.store') }}" class="mt-3 flex flex-wrap gap-2">@csrf<input name="name" required class="input w-auto" placeholder="{{ __('Name') }}"><input name="name_hi" class="input w-auto" placeholder="{{ __('Name (Hindi)') }}"><button class="btn-primary">{{ __('Add') }}</button></form></details>
  @endcan
</x-layouts.app>
