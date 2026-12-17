<x-layouts.app :title="__('Collection Calendar')">
@php
  $colors = ['paid' => 'bg-emerald-500', 'partial' => 'bg-purple-500', 'overdue' => 'bg-red-500', 'today' => 'bg-orange-500', 'upcoming' => 'bg-blue-500', 'written_off' => 'bg-slate-400'];
  $q = fn ($extra = []) => route('collections.calendar', array_merge(request()->only('view', 'date', 'staff_id', 'village'), $extra));
  $step = ['day' => 'day', 'week' => 'week', 'month' => 'month', 'list' => 'month', 'village' => 'month'][$view];
  $u = auth()->user();
@endphp
<x-page-header :title="__('किस्त कैलेंडर') . ' · ' . __('Collection Calendar')" :subtitle="dmy($from).' — '.dmy($to)">
  <a href="{{ route('collections.sheet', ['date' => $selected ?? now()->toDateString()]) }}" class="btn-secondary"><x-icon name="printer" class="size-4"/>{{ __('Daily sheet') }}</a>
</x-page-header>

<div class="card mb-4 flex flex-wrap items-center gap-2 p-3">
  <div class="flex overflow-hidden rounded-xl border border-slate-200 dark:border-navy-800">
    @foreach(['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'list' => 'List', 'village' => 'Village'] as $k => $l)
      <a href="{{ $q(['view' => $k, 'day' => null]) }}" class="px-3 py-1.5 text-sm {{ $view === $k ? 'bg-navy-800 text-white' : 'hover:bg-slate-50 dark:hover:bg-navy-900' }}">{{ __($l) }}</a>
    @endforeach
  </div>
  <div class="flex items-center gap-1">
    <a href="{{ $q(['date' => $date->sub(1, $step)->toDateString(), 'day' => null]) }}" class="btn-secondary btn-sm"><x-icon name="chevron-left" class="size-4"/></a>
    <a href="{{ $q(['date' => now()->toDateString(), 'day' => null]) }}" class="btn-secondary btn-sm">{{ __('Today') }}</a>
    <a href="{{ $q(['date' => $date->add(1, $step)->toDateString(), 'day' => null]) }}" class="btn-secondary btn-sm"><x-icon name="chevron-right" class="size-4"/></a>
    <span class="ml-2 font-semibold">{{ $view === 'day' ? dmy($date) : $date->translatedFormat('F Y') }}</span>
  </div>
  <form class="ml-auto flex gap-2">
    <input type="hidden" name="view" value="{{ $view }}"><input type="hidden" name="date" value="{{ $date->toDateString() }}">
    @if($staff->isNotEmpty())<select name="staff_id" class="input py-1.5" onchange="this.form.submit()"><option value="">{{ __('All staff') }}</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected(request('staff_id') == $id)>{{ $n }}</option>@endforeach</select>@endif
    <select name="village" class="input py-1.5" onchange="this.form.submit()"><option value="">{{ __('All villages') }}</option>@foreach($villages as $v)<option @selected(request('village') === $v)>{{ $v }}</option>@endforeach</select>
  </form>
</div>

<div class="mb-4 flex flex-wrap gap-3 text-xs">
  @foreach($legend as $k => $l)<span class="flex items-center gap-1"><span class="size-3 rounded-full {{ $colors[$k] }}"></span>{{ __($l) }}</span>@endforeach
  <span class="ml-auto font-semibold">{{ __('Due') }} {{ inr($totals['due']) }} · {{ __('Paid') }} <span class="text-emerald-700">{{ inr($totals['paid']) }}</span> · {{ __('Pending') }} <span class="text-red-600">{{ inr($totals['pending']) }}</span></span>
</div>

<div class="grid gap-4 {{ $selected ? 'lg:grid-cols-3' : '' }}">
  <div class="{{ $selected ? 'lg:col-span-2' : '' }}">
    @if($view === 'month' || $view === 'week')
      <div class="card overflow-hidden">
        <div class="grid grid-cols-7 border-b border-slate-200 bg-slate-50 text-center text-xs font-semibold text-slate-500 dark:border-navy-800 dark:bg-navy-950">
          @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<div class="py-2">{{ __($d) }}</div>@endforeach
        </div>
        <div class="grid grid-cols-7">
          @for($d = $from; $d->lte($to); $d = $d->addDay())
            @php $ds = $d->toDateString(); $items = $byDate[$ds] ?? collect(); $states = $items->map->calendarState()->countBy(); @endphp
            <a href="{{ $q(['day' => $ds]) }}" class="min-h-20 border-b border-r border-slate-100 p-1.5 text-left hover:bg-slate-50 sm:min-h-24 dark:border-navy-800 dark:hover:bg-navy-950 {{ $d->month !== $date->month && $view === 'month' ? 'opacity-40' : '' }} {{ $selected === $ds ? 'ring-2 ring-inset ring-emerald-500' : '' }}">
              <div class="text-xs font-semibold {{ $d->isToday() ? 'inline-grid size-6 place-items-center rounded-full bg-navy-800 text-white' : '' }}">{{ $d->day }}</div>
              @if($items->isNotEmpty())
                <div class="mt-1 flex flex-wrap gap-0.5">@foreach($states as $st => $c)<span class="rounded px-1 text-[10px] font-bold text-white {{ $colors[$st] ?? 'bg-slate-400' }}">{{ $c }}</span>@endforeach</div>
                <div class="num mt-1 hidden text-[11px] font-semibold sm:block">{{ inr_short($items->sum(fn ($i) => $i->remaining()) ?: $items->sum('total_due')) }}</div>
              @endif
            </a>
          @endfor
        </div>
      </div>
    @elseif($view === 'village')
      <div class="grid gap-3 md:grid-cols-2">
        @forelse($byVillage as $village => $items)
          <div class="card card-pad"><div class="mb-2 flex justify-between"><h3 class="font-bold"><x-icon name="pin" class="inline size-4"/> {{ $village }}</h3><span class="num text-sm font-semibold">{{ inr($items->sum(fn ($i) => $i->remaining())) }}</span></div>
            @foreach($items->groupBy('loan_id') as $rows) @php $i = $rows->first(); @endphp
              <a href="{{ route('loans.show', $i->loan) }}" class="flex justify-between border-t border-slate-100 py-1.5 text-sm dark:border-navy-800"><span>{{ $i->loan->borrower->full_name }} <span class="text-xs text-slate-500">{{ $rows->count() }}×</span></span><span class="num">{{ inr($rows->sum(fn ($x) => $x->remaining())) }}</span></a>
            @endforeach</div>
        @empty <div class="card"><x-empty/></div> @endforelse
      </div>
    @else
      @include('collections._list', ['items' => $installments])
    @endif
  </div>

  @if($selected)
    <div>
      <div class="card card-pad sticky top-20">
        <div class="mb-2 flex items-center justify-between"><h3 class="card-title">{{ dmy($selected) }}</h3><a href="{{ $q(['day' => null]) }}" class="btn-secondary btn-sm"><x-icon name="x" class="size-4"/></a></div>
        <div class="mb-3 text-sm">{{ __('Due') }}: <b class="num">{{ inr($dayItems->sum('total_due')) }}</b> · {{ __('Pending') }}: <b class="num text-red-600">{{ inr($dayItems->sum(fn ($i) => $i->remaining())) }}</b></div>
        @include('collections._list', ['items' => $dayItems, 'compact' => true])
      </div>
    </div>
  @endif
</div>
</x-layouts.app>
