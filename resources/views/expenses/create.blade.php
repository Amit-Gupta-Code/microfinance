<x-layouts.app :title="__('Add expense')">
  <x-page-header :title="__('खर्च जोड़ें') . ' · ' . __('Add expense')" :back="route('expenses.index')"/>
  <form method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data" class="card card-pad grid max-w-3xl gap-4 sm:grid-cols-2" x-data="confirmForm('{{ __('Confirm expense') }}')" @submit.prevent="ask()">@csrf
    <input type="hidden" name="idempotency_key" value="{{ $key }}">
    <x-field :label="__('Amount')" name="amount" money required preview="{{ __('Amount') }}"/>
    <x-field :label="__('Date')" name="expense_date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
    <x-field :label="__('Category')" name="expense_category_id" type="select" required :options="$categories->mapWithKeys(fn ($c) => [$c->id => $c->displayName()])" preview="{{ __('Category') }}"/>
    <x-field :label="__('Paid from')" name="cash_account_id" type="select" required :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->displayName().' — '.inr($a->balance())])" preview="{{ __('Paid from') }}"/>
    <x-field :label="__('Paid by (user)')" name="paid_by_user_id" type="select" :options="$users" :value="auth()->id()"/>
    <x-field :label="__('Paid by (other name)')" name="paid_by_name"/>
    <x-field :label="__('Description')" name="description" required class="sm:col-span-2" preview="{{ __('Description') }}"/>
    <x-field :label="__('Bill / receipt (optional)')" name="bill" type="file" class="sm:col-span-2"/>
    @can('expenses.approve')<label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="approve_now" value="0"><input type="checkbox" name="approve_now" value="1" checked class="rounded"> {{ __('Approve and post now') }}</label>@else<p class="help sm:col-span-2">{{ __('This expense will wait for owner approval.') }}</p>@endcan
    <div class="sm:col-span-2"><button class="btn-primary w-full">{{ __('Review expense') }}</button></div>
    <x-confirm-modal/>
  </form>
</x-layouts.app>
