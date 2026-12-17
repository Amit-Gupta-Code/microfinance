<x-layouts.app :title="__('Sign agreement')">
  @php $hasGuarantor = ! empty($s['guarantor']); @endphp
  <x-page-header :title="__('हस्ताक्षर') . ' · ' . __('Capture signature acknowledgements')" :subtitle="$version->agreement->agreement_number.' v'.$version->version_no.' · '.$s['borrower']['name']" :back="route('agreements.show', $version->agreement)"/>
  <div class="grid gap-4 lg:grid-cols-2">
    <div class="space-y-4">
      <div class="card card-pad">
        <h3 class="card-title mb-2">{{ __('Consent summary — read aloud to the borrower') }}</h3>
        <div class="rounded-xl border-2 border-emerald-300 bg-emerald-50 p-4 text-base leading-relaxed text-emerald-950" lang="hi">{{ $consentHi }}</div>
        <details class="mt-2"><summary class="cursor-pointer text-sm text-slate-500">English</summary><p class="mt-2 text-sm">{{ $consentEn }}</p></details>
        <div class="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
          <div class="rounded-lg bg-slate-50 p-2 dark:bg-navy-950"><div class="text-xs text-slate-500">{{ __('Principal') }}</div><b class="num">{{ inr($s['principal']) }}</b></div>
          <div class="rounded-lg bg-slate-50 p-2 dark:bg-navy-950"><div class="text-xs text-slate-500">{{ __('Interest') }}</div><b class="num">{{ inr($s['total_interest']) }}</b></div>
          <div class="rounded-lg bg-slate-50 p-2 dark:bg-navy-950"><div class="text-xs text-slate-500">{{ __('Total payable') }}</div><b class="num">{{ inr($s['total_payable']) }}</b></div>
          <div class="rounded-lg bg-slate-50 p-2 dark:bg-navy-950"><div class="text-xs text-slate-500">{{ __('Installments') }}</div><b class="num">{{ $s['installments_count'] }} × {{ inr($s['installment_amount']) }}</b></div>
        </div>
      </div>
      <details class="card card-pad"><summary class="cursor-pointer font-semibold">{{ __('Full agreement text') }}</summary><div class="mt-3 max-h-[60vh] overflow-auto bg-white p-3 text-slate-900">{!! $html !!}</div></details>
    </div>

    <form method="POST" action="{{ route('agreements.sign.store', $version) }}" class="card card-pad space-y-4" x-data="{ ok: false }" @submit="if (! confirm('{{ __('After signing, this version is locked and cannot be edited. Continue?') }}')) $event.preventDefault()">@csrf
      @foreach(['borrower' => __('Borrower signature').' · उधारकर्ता', 'lender' => __('Lender signature').' · ऋणदाता', 'witness' => __('Witness signature (optional)').' · गवाह', 'guarantor' => __('Guarantor signature').' · गारंटर'] as $type => $label)
        @if($type !== 'guarantor' || $hasGuarantor)
          <div x-data="signaturePad('sig_{{ $type }}')">
            <input type="hidden" name="sig_{{ $type }}" value="">
            <div class="mb-1 flex items-center justify-between"><label class="label mb-0">{{ $label }} @if(in_array($type, ['borrower', 'lender'], true))<span class="text-red-500">*</span>@endif</label>
              <span x-show="confirmed" class="badge-green">✓ {{ __('Confirmed') }}</span></div>
            <canvas x-ref="canvas" class="h-36 w-full touch-none rounded-xl border-2 border-dashed border-slate-300 bg-white"></canvas>
            <div class="mt-1 flex gap-2"><button type="button" @click="undo()" class="btn-secondary btn-sm">{{ __('Undo') }}</button><button type="button" @click="clear()" class="btn-secondary btn-sm">{{ __('Clear') }}</button>
              <button type="button" @click="confirm()" :disabled="empty" class="btn-navy btn-sm">{{ __('Confirm signature') }}</button></div>
            @error('sig_'.$type)<p class="error">{{ $message }}</p>@enderror
          </div>
        @endif
      @endforeach
      <div class="grid gap-3 sm:grid-cols-2">
        <x-field :label="__('Lender name')" name="lender_name" :value="auth()->user()->name"/>
        <x-field :label="__('Place')" name="place" :value="$version->place ?? \App\Support\Settings::get('business.place')"/>
        <x-field :label="__('Witness name')" name="witness_name" :value="$version->witness_name"/>
        <x-field :label="__('Witness address')" name="witness_address" :value="$version->witness_address"/>
      </div>
      <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="read_aloud" value="1" required class="mt-1 rounded"> {{ __('The full agreement and the consent summary were read/explained to the borrower in a language they understand.') }}</label>
      <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent_confirmed" value="1" required class="mt-1 rounded"> <span>{{ __('The borrower confirmed the consent summary and agrees voluntarily.') }} <b>उधारकर्ता ने सहमति की पुष्टि की।</b></span></label>
      <p class="help">{{ __('These are captured signature acknowledgements drawn on screen — not certified digital signatures or Aadhaar eSign.') }}</p>
      <button class="btn-primary w-full"><x-icon name="lock" class="size-4"/>{{ __('Sign and lock agreement') }}</button>
    </form>
  </div>
</x-layouts.app>
