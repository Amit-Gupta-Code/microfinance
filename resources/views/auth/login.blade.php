<x-layouts.guest :title="__('Log in')">
  <h1 class="mb-1 text-xl font-bold">{{ __('Log in') }} <span class="text-base font-medium text-slate-500">/ लॉग इन</span></h1>
  <p class="mb-5 text-sm text-slate-500">{{ __('Accounts are created by the owner. There is no public registration.') }}</p>
  @if($errors->any())<div class="mb-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
  @if(session('status'))<div class="mb-4 rounded-xl bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') }}</div>@endif
  <form method="POST" action="{{ route('login') }}" class="space-y-4">
    @csrf
    <div><label class="label" for="email">{{ __('Email') }}</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input"></div>
    <div><label class="label" for="password">{{ __('Password') }}</label><input id="password" name="password" type="password" required autocomplete="current-password" class="input"></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" class="rounded"> {{ __('Remember me on this device') }}</label>
    <button class="btn-primary w-full">{{ __('Log in') }}</button>
  </form>
  <div class="mt-4 flex justify-center gap-3 text-xs">
    <form method="POST" action="{{ route('locale', 'hi') }}">@csrf<button class="underline">हिंदी</button></form>
    <form method="POST" action="{{ route('locale', 'en') }}">@csrf<button class="underline">English</button></form>
  </div>
</x-layouts.guest>
