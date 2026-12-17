@props(['label', 'hi' => null, 'value', 'href' => null, 'tone' => 'slate', 'icon' => 'rupee', 'sub' => null, 'estimate' => false, 'big' => false])
@php
$tones = [
  'emerald' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300',
  'red' => 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300',
  'navy' => 'bg-navy-50 text-navy-700 dark:bg-navy-800 dark:text-navy-200',
  'amber' => 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300',
  'blue' => 'bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
  'purple' => 'bg-purple-50 text-purple-700 dark:bg-purple-900/30 dark:text-purple-300',
  'orange' => 'bg-orange-50 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300',
  'slate' => 'bg-slate-100 text-slate-700 dark:bg-navy-800 dark:text-slate-300',
];
$valueTone = ['emerald' => 'text-emerald-700 dark:text-emerald-400', 'red' => 'text-red-600 dark:text-red-400'][$tone] ?? 'text-slate-900 dark:text-white';
$tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card group flex flex-col gap-2 p-4 transition '.($href ? 'hover:-translate-y-0.5 hover:shadow-md hover:ring-1 hover:ring-emerald-500/30' : '')]) }}>
  <div class="flex items-start justify-between gap-2">
    <div class="min-w-0">
      <div class="text-[15px] font-semibold leading-tight text-slate-800 dark:text-slate-100">{{ $hi ?? __($label) }}</div>
      <div class="text-xs text-slate-500 dark:text-slate-400">{{ $label }}</div>
    </div>
    <span class="grid size-9 shrink-0 place-items-center rounded-xl {{ $tones[$tone] ?? $tones['slate'] }}"><x-icon :name="$icon" class="size-5"/></span>
  </div>
  <div class="num {{ $big ? 'text-2xl sm:text-[28px]' : 'text-xl sm:text-2xl' }} font-bold tracking-tight {{ $valueTone }}">{{ $value }}</div>
  @if($sub || $estimate)
    <div class="text-xs text-slate-500 dark:text-slate-400">@if($estimate)<span class="badge-amber mr-1">{{ __('Estimate') }}</span>@endif{{ $sub }}</div>
  @endif
</{{ $tag }}>
