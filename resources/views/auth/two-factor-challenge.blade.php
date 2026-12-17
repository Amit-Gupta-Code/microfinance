<x-layouts.guest :title="__('Two-factor authentication')">
  <div x-data="{ recovery: false }">
    <h1 class="mb-1 text-xl font-bold">{{ __('Two-factor authentication') }}</h1>
    <p class="mb-4 text-sm text-slate-500" x-show="!recovery">{{ __('Enter the 6-digit code from your authenticator app.') }}</p>
    <p class="mb-4 text-sm text-slate-500" x-show="recovery" x-cloak>{{ __('Enter one of your emergency recovery codes.') }}</p>
    @if($errors->any())<div class="mb-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
    <form method="POST" action="{{ url('/two-factor-challenge') }}" class="space-y-4">
      @csrf
      <div x-show="!recovery"><input name="code" inputmode="numeric" autocomplete="one-time-code" class="input text-center text-2xl tracking-[0.5em]" x-bind:disabled="recovery" autofocus></div>
      <div x-show="recovery" x-cloak><input name="recovery_code" class="input" autocomplete="one-time-code" x-bind:disabled="!recovery"></div>
      <button class="btn-primary w-full">{{ __('Verify') }}</button>
    </form>
    <button type="button" class="mt-3 w-full text-sm text-slate-500 underline" @click="recovery=!recovery" x-text="recovery ? '{{ __('Use authenticator code') }}' : '{{ __('Use a recovery code') }}'"></button>
  </div>
</x-layouts.guest>
