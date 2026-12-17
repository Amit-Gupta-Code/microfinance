@php $colors = ['paid' => 'bg-emerald-500', 'partial' => 'bg-purple-500', 'overdue' => 'bg-red-500', 'today' => 'bg-orange-500', 'upcoming' => 'bg-blue-500', 'written_off' => 'bg-slate-400']; $compact ??= false; @endphp
<div class="space-y-2">
  @forelse($items as $i)
    @php $st = $i->calendarState(); $b = $i->loan->borrower; @endphp
    <div class="card p-3" x-data="copyText('{{ $b->mobile }}')">
      <div class="flex items-start gap-3">
        <span class="mt-1.5 size-3 shrink-0 rounded-full {{ $colors[$st] ?? 'bg-slate-400' }}"></span>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center justify-between gap-1">
            <a href="{{ route('loans.show', $i->loan) }}" class="font-semibold">{{ $b->full_name }}</a>
            <span class="num font-bold">{{ inr($i->remaining() ?: $i->total_due) }}</span>
          </div>
          <div class="text-xs text-slate-500">{{ $i->loan->loan_number }} · #{{ $i->installment_no }} · {{ dmy($i->due_date) }} · {{ $b->address?->village }} @if(! $compact)· {{ $i->loan->staff?->name }}@endif</div>
          <div class="text-xs">{{ __(ucfirst(str_replace('_', ' ', $st))) }} @if($i->paidTotal()) · {{ __('Paid') }} {{ inr($i->paidTotal()) }}@endif</div>
          <div class="mt-2 flex flex-wrap gap-1">
            <a href="tel:{{ $b->mobile }}" class="btn-secondary btn-sm"><x-icon name="phone" class="size-4"/>{{ __('Call') }}</a>
            <button type="button" @click="copy()" class="btn-secondary btn-sm"><x-icon name="copy" class="size-4"/><span x-text="copied ? '✓' : '{{ __('Copy') }}'"></span></button>
            @if($i->remaining() > 0 && $i->loan->isRunning())
              @can('repayments.create')<a href="{{ route('payments.receive', ['loan' => $i->loan_id]) }}" class="btn-primary btn-sm"><x-icon name="in" class="size-4"/>{{ __('Receive') }}</a>@endcan
            @endif
            <a href="{{ route('loans.show', $i->loan) }}#followups" class="btn-secondary btn-sm"><x-icon name="pencil" class="size-4"/>{{ __('Add note') }}</a>
          </div>
        </div>
      </div>
    </div>
  @empty
    <x-empty :message="__('Nothing due.')"/>
  @endforelse
</div>
