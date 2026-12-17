<x-layouts.app :title="__('Overdue')">
  <x-page-header :title="__('बकाया') . ' · ' . __('Overdue Loans')" :subtitle="__('Contractual dues not yet received. No automatic penalty or compounding is applied.')"/>
  <div class="mb-4 grid grid-cols-3 gap-2 sm:grid-cols-7">
    <a href="{{ route('overdue.index', request()->except('bucket')) }}" class="card p-3 {{ ! $bucket ? 'ring-2 ring-red-500' : '' }}"><div class="text-xs text-slate-500">{{ __('All') }}</div><div class="num font-bold text-red-600">{{ inr_short(collect($aging)->sum('amount')) }}</div></a>
    @foreach($aging as $label => $a)
      <a href="{{ route('overdue.index', array_merge(request()->query(), ['bucket' => $label])) }}" class="card p-3 {{ $bucket === $label ? 'ring-2 ring-red-500' : '' }}"><div class="text-xs text-slate-500">{{ $label }} {{ __('days') }}</div><div class="num font-bold">{{ inr_short($a['amount']) }}</div><div class="text-xs text-slate-500">{{ $a['loans'] }} {{ __('loans') }}</div></a>
    @endforeach
  </div>
  <form class="card mb-4 flex flex-wrap gap-2 p-3">
    <input type="hidden" name="bucket" value="{{ $bucket }}">
    @if($staff->isNotEmpty())<select name="staff_id" class="input w-auto"><option value="">{{ __('All staff') }}</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected(request('staff_id') == $id)>{{ $n }}</option>@endforeach</select>@endif
    <select name="village" class="input w-auto"><option value="">{{ __('All villages') }}</option>@foreach($villages as $v)<option @selected(request('village') === $v)>{{ $v }}</option>@endforeach</select>
    <button class="btn-navy">{{ __('Filter') }}</button>
    <span class="ml-auto self-center font-semibold">{{ count($rows) }} {{ __('loans') }} · <span class="text-red-600">{{ inr($total) }}</span></span>
  </form>
  <div class="grid gap-4 lg:grid-cols-3">
    <div class="table-wrap lg:col-span-2">
      <table class="table">
        <thead><tr><th>{{ __('Borrower') }}</th><th>{{ __('Loan') }}</th><th class="text-right">{{ __('Overdue') }}</th><th>{{ __('Days') }}</th><th class="text-right">{{ __('Outstanding') }}</th><th>{{ __('Last follow-up') }}</th><th></th></tr></thead>
        <tbody>@forelse($rows as $r)
          @php $l = $r['loan']; $s = $r['s']; @endphp
          <tr><td><a href="{{ route('borrowers.show', $l->borrower) }}" class="font-semibold">{{ $l->borrower->full_name }}</a><div class="text-xs text-slate-500">{{ $l->borrower->address?->village }} · {{ $l->staff?->name }}</div></td>
            <td><a href="{{ route('loans.show', $l) }}" class="text-emerald-700">{{ $l->loan_number }}</a></td>
            <td class="num text-right font-bold text-red-600">{{ inr($s['overdue_amount']) }}<div class="text-xs font-normal text-slate-500">{{ __('P') }} {{ inr($s['overdue_principal'], false) }} · {{ __('I') }} {{ inr($s['overdue_interest'], false) }}</div></td>
            <td><span class="{{ $s['overdue_days'] > 30 ? 'badge-red' : 'badge-amber' }}">{{ $s['overdue_days'] }}</span></td>
            <td class="num text-right">{{ inr($s['outstanding']) }}</td>
            <td class="text-xs">@if($r['last']){{ __(\App\Models\CollectionFollowup::OUTCOMES[$r['last']->outcome] ?? '') }} · {{ dmy($r['last']->followup_date) }}@if($r['last']->promise_to_pay_date)<div class="text-amber-700">{{ __('Promise') }}: {{ dmy($r['last']->promise_to_pay_date) }}</div>@endif @else — @endif</td>
            <td class="whitespace-nowrap"><a href="tel:{{ $l->borrower->mobile }}" class="btn-secondary btn-sm"><x-icon name="phone" class="size-4"/></a>
              @can('repayments.create')<a href="{{ route('payments.receive', ['loan' => $l->id]) }}" class="btn-primary btn-sm"><x-icon name="in" class="size-4"/></a>@endcan</td></tr>
        @empty <tr><td colspan="7"><x-empty :message="__('No overdue loans.')"/></td></tr> @endforelse</tbody>
      </table>
    </div>
    <div class="card card-pad">
      <h3 class="card-title mb-2">{{ __('Follow-ups due') }}</h3>
      @forelse($followups as $f)
        <a href="{{ route('loans.show', $f->loan) }}" class="block border-b border-slate-100 py-2 text-sm last:border-0 dark:border-navy-800"><b>{{ $f->loan->borrower->full_name }}</b> · {{ dmy($f->next_followup_date) }}<div class="text-xs text-slate-500">{{ $f->notes }}</div></a>
      @empty <p class="text-sm text-slate-500">{{ __('None due.') }}</p> @endforelse
      <p class="mt-3 text-xs text-slate-500">{{ __('Contact respectfully. No harassment, shaming, threats or contacting the borrower\'s relatives or contacts. Automated calls are disabled.') }}</p>
    </div>
  </div>
</x-layouts.app>
