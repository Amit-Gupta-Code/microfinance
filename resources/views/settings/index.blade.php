<x-layouts.app :title="__('Settings')">
@php $n = fn ($k) => str_replace('.', '__', $k); @endphp
<x-page-header :title="__('सेटिंग्स') . ' · ' . __('Settings')"/>
<form method="POST" action="{{ route('settings.update') }}" class="space-y-4" x-data="{ real: {{ $s['compliance.real_lending_mode'] === '1' ? 'true' : 'false' }} }">@csrf @method('PUT')
  <div class="card card-pad"><h3 class="card-title mb-3">{{ __('Business information') }}</h3>
    <div class="grid gap-4 sm:grid-cols-2">
      <x-field :label="__('Business name')" :name="$n('business.name')" :value="$s['business.name']" required/>
      <x-field :label="__('Business name (Hindi)')" :name="$n('business.name_hi')" :value="$s['business.name_hi']"/>
      <x-field :label="__('Address')" :name="$n('business.address')" :value="$s['business.address']" class="sm:col-span-2"/>
      <x-field :label="__('Place (for agreements)')" :name="$n('business.place')" :value="$s['business.place']"/>
      <x-field :label="__('Phone')" :name="$n('business.phone')" :value="$s['business.phone']"/>
      <x-field :label="__('Registration / licence details')" :name="$n('business.registration_details')" :value="$s['business.registration_details']" class="sm:col-span-2" :help="__('Shown on agreements and receipts. Check with a lawyer which registration or money-lending licence applies to you.')"/>
    </div></div>

  <div class="card card-pad"><h3 class="card-title mb-1">{{ __('Compliance limits') }}</h3>
    <p class="help mb-3">{{ __('Loans exceeding these limits cannot be approved. Set them according to the law that applies to you.') }}</p>
    <div class="grid gap-4 sm:grid-cols-3">
      <x-field :label="__('Maximum annualized rate (% per year)')" :name="$n('compliance.max_annualized_rate')" :value="$s['compliance.max_annualized_rate']" required/>
      <x-field :label="__('Maximum principal (₹)')" :name="$n('compliance.max_principal_rupees')" :value="intdiv((int) $s['compliance.max_principal'], 100)" required/>
      <x-field :label="__('Maximum processing fee (% of principal)')" :name="$n('compliance.max_processing_fee_percent')" :value="$s['compliance.max_processing_fee_percent']" required/>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $n('compliance.allow_principal_only') }}" value="1" @checked($s['compliance.allow_principal_only'] === '1') class="rounded"> {{ __('Allow principal-only payments') }}</label>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $n('compliance.allow_interest_only') }}" value="1" @checked($s['compliance.allow_interest_only'] === '1') class="rounded"> {{ __('Allow interest-only payments') }}</label>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $n('loans.require_signed_agreement') }}" value="1" @checked($s['loans.require_signed_agreement'] === '1') class="rounded"> {{ __('Require signed agreement before disbursement') }}</label>
      <x-field :label="__('Document retention (years)')" :name="$n('borrowers.document_retention_years')" :value="$s['borrowers.document_retention_years']" required/>
    </div>
    <div class="mt-4 grid gap-4 sm:grid-cols-2">
      <x-field :label="__('Early repayment terms (English)')" :name="$n('compliance.early_repayment_terms')" type="textarea" rows="2" :value="$s['compliance.early_repayment_terms']" required/>
      <x-field :label="__('Early repayment terms (Hindi)')" :name="$n('compliance.early_repayment_terms_hi')" type="textarea" rows="2" :value="$s['compliance.early_repayment_terms_hi']" required/>
      <x-field :label="__('Charges disclosure (English)')" :name="$n('compliance.charges_text')" type="textarea" rows="2" :value="$s['compliance.charges_text']" required/>
      <x-field :label="__('Charges disclosure (Hindi)')" :name="$n('compliance.charges_text_hi')" type="textarea" rows="2" :value="$s['compliance.charges_text_hi']" required/>
    </div></div>

  <div class="card card-pad border-2 {{ $s['compliance.real_lending_mode'] === '1' ? 'border-emerald-400' : 'border-amber-300' }}">
    <h3 class="card-title mb-1">{{ __('Real lending mode') }}</h3>
    <p class="mb-3 text-sm text-slate-600">{{ __('Off by default. While off, every agreement and receipt is watermarked DEMO and a banner is shown. Turn on only after a lawyer has reviewed your templates, rates and licensing.') }}</p>
    <label class="flex items-center gap-2 font-medium"><input type="checkbox" name="{{ $n('compliance.real_lending_mode') }}" value="1" x-model="real" class="rounded"> {{ __('Enable real lending mode') }}</label>
    <div x-show="real" x-cloak class="mt-3 grid gap-3 sm:grid-cols-2">
      <x-field :label="__('Reviewed by (lawyer / firm and date)')" :name="$n('compliance.reviewed_by')" :value="$s['compliance.reviewed_by']"/>
      @if($s['compliance.real_lending_mode'] !== '1')<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="legal_review_confirmed" value="1" class="mt-1 rounded"> {{ __('I confirm that the agreement templates, interest limits and licensing have been reviewed by a qualified lawyer.') }}</label>@endif
    </div>
  </div>

  <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Integrations') }}</h3>
    <p class="text-sm text-slate-600">{{ __('SMS and WhatsApp messaging are disabled. This app has no payment gateway, UPI collection, bank API or analytics integration — by design.') }}</p></div>

  <div class="flex justify-end"><button class="btn-primary">{{ __('Save settings') }}</button></div>
</form>

<div class="mt-6 grid gap-4 lg:grid-cols-2">
  <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Accounting periods') }}</h3>
    <p class="help mb-3">{{ __('A locked period blocks any new entry or reversal dated inside it.') }}</p>
    @foreach($periods as $p)
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0 dark:border-navy-800">
        <div><b>{{ $p->name }}</b> · {{ dmy($p->start_date) }} — {{ dmy($p->end_date) }} <x-status :status="$p->status" :label="__(ucfirst($p->status))"/>@if($p->locked_at)<div class="text-xs text-slate-500">{{ $p->locker?->name }} · {{ dmy_time($p->locked_at) }}</div>@endif</div>
        @can('periods.lock')<form method="POST" action="{{ route('settings.periods.toggle', $p) }}" class="flex gap-1">@csrf<input name="reason" required minlength="5" class="input py-1 text-xs" placeholder="{{ __('Reason') }}"><button class="btn-secondary btn-sm">{{ $p->status === 'open' ? __('Lock') : __('Unlock') }}</button></form>@endcan
      </div>
    @endforeach
    @can('periods.lock')
      <form method="POST" action="{{ route('settings.periods.store') }}" class="mt-3 grid gap-2 sm:grid-cols-4">@csrf<input name="name" required class="input" placeholder="{{ __('e.g. FY 2025-26') }}"><input type="date" name="start_date" required class="input"><input type="date" name="end_date" required class="input"><button class="btn-secondary">{{ __('Add period') }}</button></form>
    @endcan
  </div>
  <div class="space-y-4">
    <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Expense categories') }}</h3>
      <div class="flex flex-wrap gap-1">@foreach($categories as $c)<span class="badge-slate">{{ $c->displayName() }}</span>@endforeach</div>
      <form method="POST" action="{{ route('expense-categories.store') }}" class="mt-3 flex gap-2">@csrf<input name="name" required class="input" placeholder="{{ __('Name') }}"><input name="name_hi" class="input" placeholder="{{ __('Name (Hindi)') }}"><button class="btn-secondary">{{ __('Add') }}</button></form></div>
    <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Loan products') }}</h3>
      @foreach($products as $p)<div class="border-b border-slate-100 py-1 text-sm last:border-0 dark:border-navy-800"><b>{{ $p->name }}</b> · {{ __(\App\Models\Loan::METHODS[$p->interest_method] ?? $p->interest_method) }} · {{ $p->interest_rate !== null ? rtrim(rtrim($p->interest_rate, '0'), '.').'% '.__(\App\Models\Loan::RATE_PERIODS[$p->rate_period] ?? '') : '' }} · {{ $p->default_duration_value }} {{ __($p->default_duration_unit) }}</div>@endforeach
      <p class="help mt-2">{{ __('Products only pre-fill the loan form; every loan stores its own terms.') }}</p></div>
  </div>
</div>
</x-layouts.app>
