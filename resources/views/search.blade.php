<x-layouts.app :title="__('Search')">
  <x-page-header :title="__('Search')"/>
  <form class="card mb-4 flex gap-2 p-3"><input name="q" value="{{ $q }}" autofocus class="input text-lg" placeholder="{{ __('Borrower ID, name, mobile, village, district or loan number…') }}"><button class="btn-navy"><x-icon name="search" class="size-4"/></button></form>
  @if(mb_strlen($q) < 2)
    <p class="text-sm text-slate-500">{{ __('Type at least 2 characters.') }}</p>
  @else
    <div class="grid gap-4 lg:grid-cols-2">
      <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Borrowers') }} ({{ $borrowers->count() }})</h3>
        @forelse($borrowers as $b)<a href="{{ route('borrowers.show', $b) }}" class="block border-b border-slate-100 py-2 last:border-0 dark:border-navy-800"><b>{{ $b->full_name }}</b> <span class="text-xs text-slate-500">{{ $b->borrower_code }} · {{ $b->relationLabel() }}: {{ $b->relation_name }} · {{ $b->address?->village }}, {{ $b->address?->district }}</span></a>
        @empty <x-empty/> @endforelse</div>
      <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Loans') }} ({{ $loans->count() }})</h3>
        @forelse($loans as $l)<a href="{{ route('loans.show', $l) }}" class="flex justify-between border-b border-slate-100 py-2 last:border-0 dark:border-navy-800"><span><b>{{ $l->loan_number }}</b> <span class="text-xs text-slate-500">{{ $l->borrower->full_name }} · {{ inr($l->principal) }}</span></span><x-status :status="$l->status"/></a>
        @empty <x-empty/> @endforelse</div>
    </div>
  @endif
</x-layouts.app>
