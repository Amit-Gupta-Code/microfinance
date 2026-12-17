@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>{{ $title ? $title.' · ' : '' }}{{ \App\Support\Settings::get('business.name') }}</title>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gradient-to-br from-navy-900 via-navy-800 to-emerald-900">
  <div class="flex min-h-screen items-center justify-center p-4">
    <div class="w-full max-w-md">
      <div class="mb-6 text-center text-white">
        <div class="mx-auto mb-3 grid size-14 place-items-center rounded-2xl bg-emerald-500 text-3xl font-bold text-navy-950">₹</div>
        <div class="text-2xl font-bold">{{ \App\Support\Settings::get('business.name_hi') }}</div>
        <div class="text-sm text-navy-200">{{ \App\Support\Settings::get('business.name') }} — {{ __('Lending records & accounts') }}</div>
      </div>
      <div class="card p-6">{{ $slot }}</div>
      <p class="mt-4 text-center text-xs text-navy-200">{{ __('Record-keeping only. This software never moves money.') }}</p>
    </div>
  </div>
</body>
</html>
