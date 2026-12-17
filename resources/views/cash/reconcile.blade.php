<x-layouts.app :title="__('Cash count')">
  <x-page-header :title="__('नकद मिलान') . ' · ' . __('Cash count & reconciliation')" :back="route('cash.index')"/>
  @php $notes = [500, 200, 100, 50, 20, 10, 5, 2, 1]; @endphp
  <form class="card mb-4 flex items-end gap-2 p-3"><x-field :label="__('Account')" name="cash_account_id" type="select" :placeholder="false" :value="$selected?->id" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->displayName()])" onchange="this.form.submit()"/></form>
  @if($selected)
  <form method="POST" action="{{ route('cash.reconcile.store') }}" class="card card-pad grid max-w-3xl gap-4" x-data="{ d: {}, total() { return Object.entries(this.d).reduce((s, [k, v]) => s + k * (+v || 0), 0) } }">@csrf
    <input type="hidden" name="cash_account_id" value="{{ $selected->id }}">
    <div class="rounded-xl bg-slate-50 p-3 dark:bg-navy-950">{{ __('Recorded balance (as per ledger)') }}: <b class="num">{{ inr($recorded) }}</b></div>
    <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
      @foreach($notes as $n)<div><label class="label">₹{{ $n }} ×</label><input type="number" min="0" name="denominations[{{ $n }}]" x-model="d[{{ $n }}]" class="input num"></div>@endforeach
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
      <div><label class="label">{{ __('Physical cash counted (₹)') }} *</label><input name="physical" required inputmode="decimal" class="input num text-lg font-bold" x-bind:value="total() ? total() : ''" pattern="^\d{1,10}(\.\d{1,2})?$"></div>
      <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required/>
    </div>
    <x-field :label="__('Notes')" name="notes"/>
    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="post_adjustment" value="1" class="mt-1 rounded"> {{ __('Post an adjustment entry for any difference (shortage → Cash Shortage expense; excess → Other Income). Leave unticked to only note the difference.') }}</label>
    <button class="btn-primary" onclick="return confirm('{{ __('Save this cash count?') }}')">{{ __('Save cash count') }}</button>
  </form>
  @endif
</x-layouts.app>
