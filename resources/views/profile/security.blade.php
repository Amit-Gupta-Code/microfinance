<x-layouts.app :title="__('Security')">
  <x-page-header :title="__('Account security')" :subtitle="$user->email"/>
  <div class="grid gap-4 lg:grid-cols-2">
    <div class="card card-pad">
      <h3 class="card-title mb-2">{{ __('Two-factor authentication') }}</h3>
      @if($twoFactorEnabled)
        <p class="mb-3 text-sm text-emerald-700">✓ {{ __('Enabled. You will be asked for a code from your authenticator app when logging in.') }}</p>
        <details class="mb-3"><summary class="cursor-pointer text-sm font-semibold">{{ __('Show recovery codes') }}</summary>
          <div class="mt-2 grid grid-cols-2 gap-1 rounded-lg bg-slate-50 p-3 font-mono text-xs dark:bg-navy-950">@foreach($user->recoveryCodes() as $code)<span>{{ $code }}</span>@endforeach</div>
          <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}" class="mt-2">@csrf<button class="btn-secondary btn-sm">{{ __('Regenerate codes') }}</button></form></details>
        <form method="POST" action="{{ route('two-factor.disable') }}" onsubmit="return confirm('{{ __('Disable two-factor authentication?') }}')">@csrf @method('DELETE')<button class="btn-danger">{{ __('Disable') }}</button></form>
      @elseif($twoFactorPending)
        <p class="mb-2 text-sm">{{ __('Scan this QR code with Google Authenticator / Microsoft Authenticator, then enter the 6-digit code.') }}</p>
        <div class="mb-3 inline-block rounded-xl bg-white p-3">{!! $user->twoFactorQrCodeSvg() !!}</div>
        <form method="POST" action="{{ route('two-factor.confirm') }}" class="flex gap-2">@csrf<input name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="input w-40 num" placeholder="123456"><button class="btn-primary">{{ __('Confirm') }}</button></form>
        @error('code', 'confirmTwoFactorAuthentication')<p class="error">{{ $message }}</p>@enderror
        <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-3">@csrf @method('DELETE')<button class="text-sm text-slate-500 underline">{{ __('Cancel setup') }}</button></form>
      @else
        <p class="mb-3 text-sm text-slate-600">{{ __('Strongly recommended for owner and partner accounts.') }}</p>
        <form method="POST" action="{{ route('two-factor.enable') }}">@csrf<button class="btn-primary"><x-icon name="shield" class="size-4"/>{{ __('Enable two-factor authentication') }}</button></form>
      @endif
    </div>

    <form method="POST" action="{{ route('user-password.update') }}" class="card card-pad space-y-3">@csrf @method('PUT')
      <h3 class="card-title">{{ __('Change password') }}</h3>
      @if(session('status') === 'password-updated')<p class="text-sm text-emerald-700">✓ {{ __('Password updated.') }}</p>@endif
      <div><label class="label">{{ __('Current password') }}</label><input type="password" name="current_password" required autocomplete="current-password" class="input">@error('current_password', 'updatePassword')<p class="error">{{ $message }}</p>@enderror</div>
      <div><label class="label">{{ __('New password') }}</label><input type="password" name="password" required autocomplete="new-password" class="input">@error('password', 'updatePassword')<p class="error">{{ $message }}</p>@enderror</div>
      <div><label class="label">{{ __('Confirm new password') }}</label><input type="password" name="password_confirmation" required autocomplete="new-password" class="input"></div>
      <button class="btn-primary">{{ __('Update password') }}</button>
    </form>

    <div class="card card-pad lg:col-span-2">
      <div class="mb-2 flex items-center justify-between"><h3 class="card-title">{{ __('Active sessions') }}</h3>
        <form method="POST" action="{{ route('profile.sessions.others') }}">@csrf<button class="btn-secondary btn-sm">{{ __('Log out other sessions') }}</button></form></div>
      @foreach($sessions as $s)
        <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-navy-800">
          <div><b>{{ $s->agent }}</b> · {{ $s->ip }} @if($s->current)<span class="badge-green">{{ __('This device') }}</span>@endif<div class="text-xs text-slate-500">{{ __('Last active') }} {{ $s->last->diffForHumans() }}</div></div>
          @unless($s->current)<form method="POST" action="{{ route('profile.sessions.destroy', $s->id) }}">@csrf @method('DELETE')<button class="btn-secondary btn-sm">{{ __('Log out') }}</button></form>@endunless
        </div>
      @endforeach
      <p class="help mt-2">{{ __('Sessions expire after :m minutes of inactivity.', ['m' => config('session.lifetime')]) }}</p>
    </div>
  </div>
</x-layouts.app>
