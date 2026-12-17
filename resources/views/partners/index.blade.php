<x-layouts.app :title="__('Partners')">
  <x-page-header :title="__('साझेदार') . ' · ' . __('Partners')" :subtitle="__('Ownership % follows net capital. Profit-sharing % is configured separately.')">
    @can('partners.manage')<a href="{{ route('partners.create') }}" class="btn-primary"><x-icon name="plus" class="size-4"/>{{ __('Add partner') }}</a>@endcan
  </x-page-header>
  <div class="mb-4 grid gap-3 md:grid-cols-3">
    @foreach($partners as $p) @php $s = $summaries[$p->id]; @endphp
      <a href="{{ route('partners.show', $p) }}" class="card p-4 hover:ring-1 hover:ring-emerald-500/40">
        <div class="flex items-center justify-between"><div class="font-bold">{{ $p->name }}</div><span class="{{ $p->is_active ? 'badge-green' : 'badge-gray' }}">{{ $p->type === 'owner' ? __('Owner') : __('Partner') }}</span></div>
        <div class="text-xs text-slate-500">{{ $p->partner_code }} · {{ $p->user?->email ?? __('No login') }}</div>
        <div class="mt-3 grid grid-cols-3 gap-2 text-sm">
          <div><div class="text-xs text-slate-500">{{ __('Capital') }}</div><div class="num font-semibold">{{ inr_short($s['capital_balance']) }}</div></div>
          <div><div class="text-xs text-slate-500">{{ __('Ownership') }}</div><div class="num font-semibold">{{ $ownership[$p->id] ?? '0.00' }}%</div></div>
          <div><div class="text-xs text-slate-500">{{ __('Profit share') }}</div><div class="num font-semibold">{{ rtrim(rtrim($p->profit_share_percent, '0'), '.') }}%</div></div>
        </div>
        <div class="mt-2 text-xs text-slate-500">{{ __('Profit balance') }}: {{ inr($s['profit_balance']) }} · {{ __('Undistributed share (estimate)') }}: {{ inr($s['undistributed_share']) }}</div>
      </a>
    @endforeach
  </div>
  @can('partners.manage')
    <form method="POST" action="{{ route('partners.shares') }}" class="card card-pad" x-data="{ s: @js($partners->mapWithKeys(fn ($p) => [$p->id => (float) $p->profit_share_percent])) }">@csrf @method('PUT')
      <h3 class="card-title mb-3">{{ __('Profit-sharing ratios') }}</h3>
      <div class="grid gap-3 sm:grid-cols-4">
        @foreach($partners as $p)<div><label class="label">{{ $p->name }} (%)</label><input type="number" step="0.0001" min="0" max="100" name="shares[{{ $p->id }}]" x-model.number="s[{{ $p->id }}]" class="input num"></div>@endforeach
        <x-field :label="__('Reason for change')" name="reason"/>
      </div>
      <div class="mt-3 flex items-center justify-between"><span class="text-sm">{{ __('Total') }}: <b x-text="Object.values(s).reduce((a, b) => a + (+b || 0), 0).toFixed(4) + '%'" :class="Math.abs(Object.values(s).reduce((a, b) => a + (+b || 0), 0) - 100) > 0.00001 ? 'text-red-600' : 'text-emerald-700'"></b> ({{ __('must be 100%') }})</span><button class="btn-primary">{{ __('Save ratios') }}</button></div>
    </form>
  @endcan
</x-layouts.app>
