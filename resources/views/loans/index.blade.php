<x-layouts.app :title="__('Loans')">
  <x-page-header :title="__('Loans')" :subtitle="__('All loan records')">
    @can('loans.create')<a href="{{ route('loans.create') }}" class="btn-primary"><x-icon name="plus" class="size-4"/>{{ __('नया लोन दें') }}</a>@endcan
  </x-page-header>
  <form class="card mb-4 grid gap-3 p-3 sm:grid-cols-5">
    <input name="q" value="{{ request('q') }}" class="input sm:col-span-2" placeholder="{{ __('Loan number, borrower name, mobile…') }}">
    <select name="status" class="input"><option value="">{{ __('All statuses') }}</option><option value="running" @selected(request('status') === 'running')>{{ __('Running') }}</option><option value="pending" @selected(request('status') === 'pending')>{{ __('Before disbursement') }}</option>
      @foreach(\App\Models\Loan::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($l) }}</option>@endforeach</select>
    <select name="staff_id" class="input"><option value="">{{ __('All staff') }}</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected(request('staff_id') == $id)>{{ $n }}</option>@endforeach</select>
    <div class="flex gap-2"><select name="sort" class="input"><option value="">{{ __('Newest') }}</option><option value="principal" @selected(request('sort') === 'principal')>{{ __('Principal') }}</option><option value="maturity" @selected(request('sort') === 'maturity')>{{ __('Maturity') }}</option></select><button class="btn-navy"><x-icon name="search" class="size-4"/></button></div>
  </form>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>{{ __('Loan') }}</th><th>{{ __('Borrower') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Total payable') }}</th><th class="text-right">{{ __('Outstanding') }}</th><th>{{ __('Next due') }}</th><th>{{ __('Status') }}</th></tr></thead>
      <tbody>
        @forelse($loans as $loan)
          @php $s = $loan->isRunning() ? $loan->summary() : null; @endphp
          <tr class="cursor-pointer" onclick="location.href='{{ route('loans.show', $loan) }}'">
            <td class="font-semibold">{{ $loan->loan_number }}<div class="text-xs font-normal text-slate-500">{{ dmy($loan->start_date) }} · {{ __(\App\Models\Loan::FREQUENCIES[$loan->frequency] ?? $loan->frequency) }}</div></td>
            <td>{{ $loan->borrower->full_name }}<div class="text-xs text-slate-500">{{ $loan->borrower->address?->village }} · {{ $loan->staff?->name }}</div></td>
            <td class="num text-right">{{ inr($loan->principal) }}</td>
            <td class="num text-right">{{ inr($loan->total_payable) }}</td>
            <td class="num text-right font-semibold {{ $s && $s['overdue_amount'] ? 'text-red-600' : '' }}">{{ $s ? inr($s['outstanding']) : '—' }}</td>
            <td class="text-xs">{{ $s && $s['next_installment'] ? dmy($s['next_installment']->due_date) : '—' }}</td>
            <td><x-status :status="$loan->status"/></td>
          </tr>
        @empty <tr><td colspan="7"><x-empty/></td></tr> @endforelse
      </tbody>
    </table>
  </div>
  {{ $loans->links() }}
</x-layouts.app>
