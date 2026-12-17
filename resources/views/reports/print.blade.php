<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ $report['title'] }}</title>@vite(['resources/css/app.css'])</head>
<body class="bg-white p-6 text-slate-900">
  <div class="no-print mb-4 flex gap-2"><button onclick="window.print()" class="btn-navy">{{ __('Print') }}</button><button onclick="window.close()" class="btn-secondary">{{ __('Close') }}</button></div>
  @include('reports.document')
  <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body></html>
