<x-layouts.app :title="__('Reports')">
  <x-page-header :title="__('रिपोर्ट') . ' · ' . __('Reports')" :subtitle="__('Every report can be filtered and exported to PDF, Excel, CSV or print.')"/>
  <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    @foreach($groups as $group => $keys)
      <div class="card card-pad"><h3 class="card-title mb-2">{{ __($group) }}</h3>
        @foreach($keys as $k)
          <a href="{{ route('reports.show', $k) }}" class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0 hover:text-emerald-700 dark:border-navy-800">
            <span><span class="font-medium">{{ $reports[$k][1] }}</span><br><span class="text-xs text-slate-500">{{ __($reports[$k][0]) }}</span></span><x-icon name="chevron-right" class="size-4 text-slate-400"/></a>
        @endforeach
      </div>
    @endforeach
  </div>
</x-layouts.app>
