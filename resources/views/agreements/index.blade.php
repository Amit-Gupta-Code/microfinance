<x-layouts.app :title="__('Agreements')">
  <x-page-header :title="__('समझौते') . ' · ' . __('Loan Agreements')" :subtitle="__('Templates are drafts that require legal review before real use.')"/>
  <form class="card mb-4 flex flex-wrap gap-2 p-3"><input name="q" value="{{ request('q') }}" class="input w-auto flex-1" placeholder="{{ __('Agreement, loan, borrower…') }}">
    <select name="status" class="input w-auto"><option value="">{{ __('All') }}</option>@foreach(['draft' => 'Draft', 'signed' => 'Signed', 'superseded' => 'Superseded'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($l) }}</option>@endforeach</select><button class="btn-navy"><x-icon name="search" class="size-4"/></button></form>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Agreement') }}</th><th>{{ __('Borrower') }}</th><th>{{ __('Loan') }}</th><th>{{ __('Version') }}</th><th>{{ __('Signed') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>@forelse($agreements as $a)
      <tr class="cursor-pointer" onclick="location.href='{{ route('agreements.show', $a) }}'"><td class="font-semibold">{{ $a->agreement_number }} @if($a->is_demo)<span class="badge-amber">DEMO</span>@endif</td><td>{{ $a->borrower->full_name }}</td><td>{{ $a->loan->loan_number }}</td><td>v{{ $a->currentVersion?->version_no }} · {{ strtoupper($a->currentVersion?->language ?? '') }}</td><td>{{ dmy_time($a->currentVersion?->signed_at) }}</td><td><x-status :status="$a->currentVersion?->status ?? $a->status"/></td></tr>
    @empty <tr><td colspan="6"><x-empty/></td></tr> @endforelse</tbody>
  </table></div>
  {{ $agreements->links() }}
</x-layouts.app>
