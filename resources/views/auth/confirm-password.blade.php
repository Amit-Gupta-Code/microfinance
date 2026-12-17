<x-layouts.guest :title="__('Confirm password')">
  <h1 class="mb-1 text-xl font-bold">{{ __('Confirm your password') }}</h1>
  <p class="mb-4 text-sm text-slate-500">{{ __('This is a sensitive action. Please confirm your password to continue.') }}</p>
  @if($errors->any())<div class="mb-4 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ $errors->first() }}</div>@endif
  <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-4">
    @csrf
    <input name="password" type="password" required autofocus autocomplete="current-password" class="input">
    <button class="btn-primary w-full">{{ __('Confirm') }}</button>
  </form>
</x-layouts.guest>
