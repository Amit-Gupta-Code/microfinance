@props(['title', 'subtitle' => null, 'back' => null])
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
  <div class="min-w-0">
    @if($back)<a href="{{ $back }}" class="no-print mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-emerald-700"><x-icon name="chevron-left" class="size-4"/>{{ __('Back') }}</a>@endif
    <h1 class="text-xl font-bold text-slate-900 sm:text-2xl dark:text-white">{{ $title }}</h1>
    @if($subtitle)<p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>@endif
  </div>
  @if(trim($slot))<div class="no-print flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
