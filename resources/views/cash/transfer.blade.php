<x-layouts.app :title="__('Cash transfer')">
  <x-page-header :title="__('Cash transfer')" :subtitle="__('e.g. staff hands collected cash to the office, or office deposits into the bank')" :back="route('cash.index')"/>
  <form method="POST" action="{{ route('cash.transfer.store') }}" class="card card-pad grid max-w-3xl gap-4 sm:grid-cols-2" x-data="confirmForm('{{ __('Confirm transfer') }}')" @submit.prevent="ask()">@csrf
    <input type="hidden" name="idempotency_key" value="{{ $key }}">
    <x-field :label="__('From')" name="from_cash_account_id" type="select" required :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->displayName().' — '.inr($a->balance())])" preview="{{ __('From') }}"/>
    <x-field :label="__('To')" name="to_cash_account_id" type="select" required :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->displayName()])" preview="{{ __('To') }}"/>
    <x-field :label="__('Amount')" name="amount" money required preview="{{ __('Amount') }}"/>
    <x-field :label="__('Date')" name="date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
    <x-field :label="__('Notes')" name="notes" class="sm:col-span-2" preview="{{ __('Notes') }}"/>
    <p class="help sm:col-span-2">{{ __('Total available cash does not change. A transfer is never income.') }}</p>
    <div class="sm:col-span-2"><button class="btn-primary w-full">{{ __('Review transfer') }}</button></div>
    <x-confirm-modal/>
  </form>
</x-layouts.app>
