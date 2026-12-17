<x-layouts.app :title="__('Restructure loan')">
  <x-page-header :title="__('Restructure loan').' — '.$loan->loan_number" :subtitle="$loan->borrower->full_name" :back="route('loans.show', $loan)"/>
  <div class="grid gap-4 lg:grid-cols-3">
    <form method="POST" action="{{ route('loans.restructure.store', $loan) }}" class="card card-pad space-y-4 lg:col-span-2" x-data="confirmForm('{{ __('Confirm restructure') }}')" @submit.prevent="ask()">@csrf
      <div class="notice"><x-icon name="info" class="size-4 shrink-0"/>{{ __('The outstanding principal is rescheduled. The original schedule is preserved for history. New interest cannot exceed the remaining contractual interest (no compounding); any reduction is recorded as an approved interest waiver.') }}</div>
      <div class="grid gap-4 sm:grid-cols-2">
        <x-field :label="__('Restructure date')" name="restructure_date" type="date" :value="today()->toDateString()" required preview="{{ __('Date') }}"/>
        <x-field :label="__('New total interest (₹)')" name="new_interest" money :value="\App\Support\Money::toRupeesString($s['remaining_interest'])" :help="__('Max').': '.inr($s['remaining_interest'])" preview="{{ __('New interest') }}"/>
        <x-field :label="__('Frequency')" name="frequency" type="select" :placeholder="false" :value="$loan->frequency === 'custom' ? 'monthly' : $loan->frequency" :options="collect(\App\Models\Loan::FREQUENCIES)->except('custom')->map(fn ($l) => __($l))" preview="{{ __('Frequency') }}"/>
        <div class="grid grid-cols-2 gap-2"><x-field :label="__('Duration')" name="duration_value" type="number" value="3" required min="1" preview="{{ __('Duration') }}"/>
          <x-field label="&nbsp;" name="duration_unit" type="select" :placeholder="false" value="months" :options="['days' => __('Days'), 'weeks' => __('Weeks'), 'months' => __('Months')]"/></div>
        <x-field :label="__('Number of installments (optional)')" name="installments_count" type="number" min="1"/>
        <x-field :label="__('New first due date')" name="first_due_date" type="date" :value="today()->addMonth()->toDateString()" required preview="{{ __('First due') }}"/>
        <x-field :label="__('Reason')" name="reason" type="textarea" rows="2" required minlength="5" class="sm:col-span-2" preview="{{ __('Reason') }}"/>
      </div>
      <button class="btn-navy w-full">{{ __('Review restructure') }}</button>
      <x-confirm-modal :action="__('Confirm restructure')"/>
    </form>
    <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Current position') }}</h3>
      <dl class="dl"><dt>{{ __('Remaining principal') }}</dt><dd class="num font-bold">{{ inr($s['remaining_principal']) }}</dd><dt>{{ __('Remaining interest') }}</dt><dd class="num">{{ inr($s['remaining_interest']) }}</dd><dt>{{ __('Overdue') }}</dt><dd class="num text-red-600">{{ inr($s['overdue_amount']) }}</dd><dt>{{ __('Schedule version') }}</dt><dd>v{{ $loan->schedule_version }}</dd></dl>
    </div>
  </div>
</x-layouts.app>
