<x-layouts.app :title="__('Transactions')">
  <x-page-header :title="__('लेन-देन') . ' · ' . __('Journal / Transactions')" :subtitle="__('Immutable double-entry ledger. Corrections are made only through reversal entries.')">
    <a href="{{ route('transactions.integrity') }}" class="btn-secondary"><x-icon name="shield" class="size-4"/>{{ __('Integrity check') }}</a>
  </x-page-header>
  <form class="card mb-4 grid gap-3 p-3 sm:grid-cols-4 lg:grid-cols-8">
    <input name="q" value="{{ request('q') }}" class="input sm:col-span-2" placeholder="{{ __('Entry number or description…') }}">
    <select name="preset" class="input">@foreach(['today' => 'Today', 'last7' => 'Last 7 days', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_fy' => 'This financial year', 'all' => 'All time', 'custom' => 'Custom'] as $k => $l)<option value="{{ $k }}" @selected(request('preset', 'this_month') === $k)>{{ __($l) }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ request('from') }}" class="input"><input type="date" name="to" value="{{ request('to') }}" class="input">
    <select name="type" class="input"><option value="">{{ __('All types') }}</option>@foreach(\App\Models\JournalEntry::TYPES as $k => $l)<option value="{{ $k }}" @selected(request('type') === $k)>{{ __($l) }}</option>@endforeach</select>
    <select name="account_id" class="input"><option value="">{{ __('All accounts') }}</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(request('account_id') == $a->id)>{{ $a->code }} {{ $a->displayName() }}</option>@endforeach</select>
    <button class="btn-navy"><x-icon name="search" class="size-4"/></button>
  </form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Entry') }}</th><th>{{ __('Type') }}</th><th>{{ __('Description') }}</th><th>{{ __('Lines') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>@forelse($entries as $e)
      <tr class="cursor-pointer {{ $e->status !== 'posted' ? 'opacity-60' : '' }}" onclick="location.href='{{ route('transactions.show', $e) }}'">
        <td class="whitespace-nowrap">{{ dmy($e->entry_date) }}</td><td class="font-semibold">{{ $e->entry_number }}</td><td class="text-xs">{{ $e->typeLabel() }}</td><td class="text-xs">{{ \Illuminate\Support\Str::limit($e->description, 80) }}</td>
        <td class="text-[11px] leading-tight">@foreach($e->lines as $l)<div>{{ $l->debit ? 'Dr' : 'Cr' }} {{ $l->account->displayName() }} <span class="num">{{ inr($l->debit ?: $l->credit, false) }}</span></div>@endforeach</td>
        <td class="num text-right font-semibold">{{ inr($e->total_amount) }}</td><td><x-status :status="$e->status"/></td></tr>
    @empty <tr><td colspan="7"><x-empty/></td></tr> @endforelse</tbody>
  </table></div>
  {{ $entries->links() }}
</x-layouts.app>
