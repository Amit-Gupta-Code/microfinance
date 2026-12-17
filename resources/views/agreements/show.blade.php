<x-layouts.app :title="$agreement->agreement_number">
  <x-page-header :title="__('Agreement').' '.$agreement->agreement_number" :subtitle="$agreement->borrower->full_name.' · '.$agreement->loan->loan_number" :back="route('loans.show', $agreement->loan)">
    @if($current)
      <a href="{{ route('agreements.pdf', $current) }}" target="_blank" class="btn-secondary"><x-icon name="download" class="size-4"/>PDF</a>
      @if($current->status === 'draft')@can('manage', $agreement)<a href="{{ route('agreements.sign', $current) }}" class="btn-primary"><x-icon name="pencil" class="size-4"/>{{ __('Capture signature acknowledgements') }}</a>@endcan @endif
    @endif
  </x-page-header>
  <div class="grid gap-4 lg:grid-cols-3">
    <div class="card overflow-auto bg-white p-6 text-slate-900 lg:col-span-2">
      @if($current?->isLocked())<div class="mb-3 flex items-center gap-2 rounded-lg bg-emerald-50 p-2 text-sm text-emerald-800"><x-icon name="lock" class="size-4"/>{{ __('Signed and locked on :d. Any change needs a new version and fresh consent.', ['d' => dmy_time($current->locked_at)]) }}</div>@endif
      {!! $html !!}
    </div>
    <div class="space-y-4">
      <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Versions') }}</h3>
        @foreach($agreement->versions->sortByDesc('version_no') as $v)
          <div class="border-b border-slate-100 py-2 text-sm last:border-0 dark:border-navy-800">
            <div class="flex items-center justify-between"><b>v{{ $v->version_no }} · {{ strtoupper($v->language) }}</b><x-status :status="$v->status"/></div>
            <div class="text-xs text-slate-500">{{ __('Prepared') }} {{ dmy_time($v->created_at) }} · {{ $v->creator?->name }}</div>
            @if($v->signed_at)<div class="text-xs text-slate-500">{{ __('Signed') }} {{ dmy_time($v->signed_at) }} · {{ $v->signatures->pluck('signer_type')->map(fn ($t) => __(ucfirst($t)))->implode(', ') }}</div>@endif
            @if($v->pdf_sha256)<div class="break-all text-[10px] text-slate-400">SHA-256: {{ $v->pdf_sha256 }}</div>@endif
            @if($v->superseded_at)<div class="text-xs text-slate-500">{{ __('Superseded') }} {{ dmy_time($v->superseded_at) }}</div>@endif
            <a href="{{ route('agreements.pdf', $v) }}" target="_blank" class="text-xs font-semibold text-emerald-700">PDF</a>
          </div>
        @endforeach
      </div>
      <div class="notice text-xs"><x-icon name="info" class="size-4 shrink-0"/>{{ __('Signatures are captured signature acknowledgements, not certified digital signatures or Aadhaar eSign. Have a lawyer review this template before real use.') }}</div>
    </div>
  </div>
</x-layouts.app>
