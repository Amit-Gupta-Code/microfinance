<x-layouts.app :title="__('Repayments')">
  <x-page-header :title="__('Repayments')" :subtitle="__('Recorded payments received from borrowers')">
    @can('repayments.create')<a href="{{ route('payments.receive') }}" class="btn-primary"><x-icon name="in" class="size-4"/>{{ __('पैसा प्राप्त करें') }}</a>@endcan
  </x-page-header>
  <form class="card mb-4 grid gap-3 p-3 sm:grid-cols-4 lg:grid-cols-8">
    <input name="q" value="{{ request('q') }}" class="input sm:col-span-2" placeholder="{{ __('Receipt, loan, borrower…') }}">
    <select name="preset" class="input" onchange="this.form.submit()">@foreach(['today' => 'Today', 'yesterday' => 'Yesterday', 'last7' => 'Last 7 days', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_fy' => 'This financial year', 'all' => 'All time', 'custom' => 'Custom'] as $k => $l)<option value="{{ $k }}" @selected(request('preset', 'this_month') === $k)>{{ __($l) }}</option>@endforeach</select>
    <input type="date" name="from" value="{{ request('from') }}" class="input"><input type="date" name="to" value="{{ request('to') }}" class="input">
    <select name="method" class="input"><option value="">{{ __('All methods') }}</option>@foreach(\App\Models\Repayment::METHODS as $k => $l)<option value="{{ $k }}" @selected(request('method') === $k)>{{ __($l) }}</option>@endforeach</select>
    @if($collectors->isNotEmpty())<select name="collected_by" class="input"><option value="">{{ __('All collectors') }}</option>@foreach($collectors as $id => $n)<option value="{{ $id }}" @selected(request('collected_by') == $id)>{{ $n }}</option>@endforeach</select>@endif
    <div class="flex gap-2"><select name="status" class="input"><option value="posted">{{ __('Posted') }}</option><option value="reversed" @selected(request('status') === 'reversed')>{{ __('Reversed') }}</option><option value="all" @selected(request('status') === 'all')>{{ __('All') }}</option></select><button class="btn-navy"><x-icon name="search" class="size-4"/></button></div>
  </form>
  <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <x-stat-card label="Payments" hi="भुगतान" :value="number_format($totals->c)" tone="slate"/>
    <x-stat-card label="Total collected" hi="कुल वसूली" :value="inr((int) $totals->a)" tone="emerald" icon="in"/>
    <x-stat-card label="Principal recovered" hi="मूलधन वापसी" :value="inr((int) $totals->p)" tone="navy"/>
    <x-stat-card label="Interest collected" hi="ब्याज" :value="inr((int) $totals->i)" tone="amber"/>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Receipt') }}</th><th>{{ __('Borrower') }}</th><th>{{ __('Loan') }}</th><th class="text-right">{{ __('Amount') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Interest') }}</th><th>{{ __('Method') }}</th><th>{{ __('Account') }}</th><th>{{ __('By') }}</th></tr></thead>
      <tbody>@forelse($repayments as $r)
        <tr class="cursor-pointer {{ $r->status !== 'posted' ? 'opacity-50' : '' }}" onclick="location.href='{{ route('repayments.receipt', $r) }}'">
          <td>{{ dmy($r->received_on) }}</td><td class="font-semibold">{{ $r->receipt_number }} @if($r->status !== 'posted')<x-status status="reversed"/>@endif</td>
          <td>{{ $r->borrower->full_name }}</td><td>{{ $r->loan->loan_number }}</td>
          <td class="num text-right font-semibold">{{ inr($r->amount) }}</td><td class="num text-right">{{ inr($r->principal_amount) }}</td><td class="num text-right">{{ inr($r->interest_amount) }}</td>
          <td class="text-xs">{{ $r->methodLabel() }}</td><td class="text-xs">{{ $r->cashAccount?->name }}</td><td class="text-xs">{{ $r->collector?->name }}</td></tr>
      @empty <tr><td colspan="10"><x-empty/></td></tr> @endforelse</tbody>
    </table>
  </div>
  {{ $repayments->links() }}
</x-layouts.app>
