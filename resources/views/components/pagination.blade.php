@if ($paginator->hasPages())
<nav class="no-print mt-4 flex items-center justify-between gap-2 text-sm" role="navigation">
  <div class="text-slate-500">{{ __('Showing') }} {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} {{ __('of') }} {{ $paginator->total() }}</div>
  <div class="flex gap-1">
    @if ($paginator->onFirstPage())<span class="btn-secondary btn-sm opacity-40">‹</span>@else<a class="btn-secondary btn-sm" href="{{ $paginator->previousPageUrl() }}">‹</a>@endif
    @foreach ($elements as $element)
      @if (is_string($element))<span class="btn-secondary btn-sm opacity-50">…</span>@endif
      @if (is_array($element))
        @foreach ($element as $page => $url)
          @if ($page == $paginator->currentPage())<span class="btn-sm btn bg-emerald-600 text-white">{{ $page }}</span>@elseif(abs($page - $paginator->currentPage()) < 3 || $page == 1 || $page == $paginator->lastPage())<a class="btn-secondary btn-sm" href="{{ $url }}">{{ $page }}</a>@endif
        @endforeach
      @endif
    @endforeach
    @if ($paginator->hasMorePages())<a class="btn-secondary btn-sm" href="{{ $paginator->nextPageUrl() }}">›</a>@else<span class="btn-secondary btn-sm opacity-40">›</span>@endif
  </div>
</nav>
@endif
