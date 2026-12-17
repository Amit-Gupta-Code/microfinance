@props(['title' => null])
@php
  $u = auth()->user();
  $nav = [
    ['dashboard', 'Dashboard', 'home', 'dashboard.view', 'dashboard'],
    ['borrowers.index', 'Borrowers', 'users', 'borrowers.view', 'borrowers.*'],
    ['loans.index', 'Loans', 'banknotes', 'loans.view', 'loans.*'],
    ['payments.receive', 'Receive Payment', 'in', 'repayments.create', 'payments.*'],
    ['collections.calendar', 'Collection Calendar', 'calendar', 'collections.view', 'collections.*'],
    ['overdue.index', 'Overdue', 'warning', 'collections.view', 'overdue.*'],
    ['capital.index', 'Capital Management', 'building', 'capital.view', 'capital.*'],
    ['partners.index', 'Partners', 'partners', 'partners.view', 'partners.*'],
    ['cash.index', 'Cash Accounts', 'wallet', 'cash.view', 'cash.*'],
    ['expenses.index', 'Expenses', 'receipt', 'expenses.view', 'expenses.*'],
    ['agreements.index', 'Agreements', 'document', 'agreements.view', 'agreements.*'],
    ['transactions.index', 'Transactions', 'arrows', 'transactions.view', 'transactions.*'],
    ['reports.index', 'Reports', 'chart', 'reports.view', 'reports.*'],
    ['staff.index', 'Staff', 'id', 'staff.manage', 'staff.*'],
    ['activity.index', 'Activity Logs', 'clock', 'audit.view', 'activity.*'],
    ['backups.index', 'Backup', 'download', 'backups.manage', 'backups.*'],
    ['settings.index', 'Settings', 'cog', 'settings.manage', 'settings.*'],
  ];
  $quick = [
    ['borrowers.create', 'New Borrower', 'नया ग्राहक जोड़ें', 'user-plus', 'borrowers.create'],
    ['loans.create', 'New Loan', 'नया लोन दें', 'banknotes', 'loans.create'],
    ['payments.receive', 'Receive Payment', 'पैसा प्राप्त करें', 'in', 'repayments.create'],
    ['expenses.create', 'Add Expense', 'खर्च जोड़ें', 'receipt', 'expenses.create'],
    ['capital.index', 'Add Capital', 'पूंजी जोड़ें', 'building', 'capital.manage'],
    ['cash.transfer', 'Transfer Cash Entry', 'नकद ट्रांसफर दर्ज करें', 'arrows', 'cash.manage'],
  ];
  $quick = array_filter($quick, fn ($q) => $u->can($q[4]));
  $unread = $u->unreadNotifications()->count();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#0f1a35">
  <title>{{ $title ? $title.' · ' : '' }}{{ \App\Support\Settings::get('business.name') }}</title>
  <script>if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');</script>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
  @livewireStyles
</head>
<body class="min-h-screen" x-data="{ nav: false, quick: false }">
  {{-- Sidebar --}}
  <aside class="no-print fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col bg-navy-900 text-white transition-transform lg:translate-x-0" :class="nav && 'translate-x-0'">
    <div class="flex h-16 items-center gap-3 border-b border-white/10 px-5">
      <span class="grid size-9 place-items-center rounded-xl bg-emerald-500 text-lg font-bold text-navy-950">₹</span>
      <div class="leading-tight">
        <div class="font-bold">{{ \App\Support\Settings::get('business.name_hi') }}</div>
        <div class="text-xs text-navy-200">{{ \App\Support\Settings::get('business.name') }}</div>
      </div>
      <button class="ml-auto lg:hidden" @click="nav=false" aria-label="Close"><x-icon name="x"/></button>
    </div>
    <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-4">
      @foreach($nav as [$route, $label, $icon, $perm, $pattern])
        @can($perm)
          <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($pattern) ? 'active' : '' }}"><x-icon :name="$icon" class="size-5 shrink-0"/><span>{{ __($label) }}</span></a>
        @endcan
      @endforeach
    </nav>
    <div class="border-t border-white/10 p-4 text-xs text-navy-200">
      <div class="font-semibold text-white">{{ $u->name }}</div>
      <div>{{ $u->roleLabel() }}</div>
      <p class="mt-2 opacity-70">{{ __('Record-keeping only. This software never moves money.') }}</p>
    </div>
  </aside>
  <div x-cloak x-show="nav" class="fixed inset-0 z-40 bg-navy-950/50 lg:hidden" @click="nav=false"></div>

  <div class="lg:pl-64">
    {{-- Top bar --}}
    <header class="no-print sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-slate-200 bg-white/90 px-3 backdrop-blur sm:px-6 dark:border-navy-800 dark:bg-navy-900/90">
      <button class="btn-secondary btn-sm lg:hidden" @click="nav=true" aria-label="Menu"><x-icon name="menu"/></button>
      <form action="{{ route('search') }}" method="GET" class="relative hidden max-w-md flex-1 sm:block">
        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"/>
        <input name="q" value="{{ request('q') }}" class="input py-2 pl-9" placeholder="{{ __('Search borrower ID, name, mobile, village, loan no.') }}">
      </form>
      <div class="ml-auto flex items-center gap-1.5">
        <a href="{{ route('search') }}" class="btn-secondary btn-sm sm:hidden" aria-label="Search"><x-icon name="search" class="size-4"/></a>
        <form method="POST" action="{{ route('locale', app()->getLocale() === 'hi' ? 'en' : 'hi') }}">@csrf
          <button class="btn-secondary btn-sm" title="Language / भाषा"><x-icon name="language" class="size-4"/>{{ app()->getLocale() === 'hi' ? 'EN' : 'हिं' }}</button>
        </form>
        <button class="btn-secondary btn-sm" @click="$store.theme.toggle()" title="{{ __('Dark mode') }}"><x-icon name="moon" class="size-4"/></button>
        <a href="{{ route('notifications.index') }}" class="btn-secondary btn-sm relative" title="{{ __('Notifications') }}"><x-icon name="bell" class="size-4"/>
          @if($unread)<span class="absolute -top-1 -right-1 grid min-w-5 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">{{ $unread }}</span>@endif
        </a>
        <div class="relative" x-data="{ o: false }">
          <button class="btn-secondary btn-sm" @click="o=!o"><span class="grid size-6 place-items-center rounded-full bg-navy-800 text-[11px] font-bold text-white">{{ mb_substr($u->name, 0, 1) }}</span><x-icon name="chevron-down" class="size-3"/></button>
          <div x-cloak x-show="o" @click.outside="o=false" class="card absolute right-0 mt-2 w-56 p-1.5 text-sm">
            <div class="px-3 py-2"><div class="font-semibold">{{ $u->name }}</div><div class="text-xs text-slate-500">{{ $u->email }}</div></div>
            <a href="{{ route('profile.security') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 hover:bg-slate-100 dark:hover:bg-navy-800"><x-icon name="shield" class="size-4"/>{{ __('Security & 2FA') }}</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20"><x-icon name="logout" class="size-4"/>{{ __('Log out') }}</button></form>
          </div>
        </div>
      </div>
    </header>

    @unless(\App\Support\Settings::realLendingMode())
      <div class="no-print border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-center text-xs font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-900/30 dark:text-amber-200">
        {{ __('Training / demo mode: real lending mode is OFF. Agreements are DRAFTS needing legal review. Configure compliance in Settings before real use.') }}
      </div>
    @endunless

    <main class="mx-auto max-w-[1500px] px-3 pt-5 pb-28 sm:px-6 lg:pb-10">
      @if(session('success'))
        <div class="mb-4 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200" x-data="{s:true}" x-show="s"><x-icon name="check" class="size-5 shrink-0"/><div class="flex-1">{!! nl2br(e(session('success'))) !!}</div><button @click="s=false"><x-icon name="x" class="size-4"/></button></div>
      @endif
      @if(session('error'))
        <div class="mb-4 flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/30 dark:text-red-200"><x-icon name="warning" class="size-5 shrink-0"/><div>{{ session('error') }}</div></div>
      @endif
      @if($errors->any() && ! session('error'))
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/30 dark:text-red-200">
          <div class="font-semibold">{{ __('Please correct the highlighted fields.') }}</div>
          <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
      @endif
      {{ $slot }}
    </main>
  </div>

  {{-- Floating quick-entry button --}}
  @if($quick)
  <div class="no-print fixed right-4 bottom-24 z-40 lg:right-6 lg:bottom-6" @keydown.escape.window="quick=false">
    <div x-cloak x-show="quick" x-transition @click.outside="quick=false" class="card mb-3 w-64 p-1.5">
      @foreach($quick as [$route, $en, $hi, $icon])
        <a href="{{ route($route) }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 hover:bg-emerald-50 dark:hover:bg-navy-800">
          <span class="grid size-8 place-items-center rounded-lg bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300"><x-icon :name="$icon" class="size-4"/></span>
          <span class="leading-tight"><span class="block text-sm font-semibold">{{ $hi }}</span><span class="block text-xs text-slate-500">{{ $en }}</span></span>
        </a>
      @endforeach
    </div>
    <button class="ml-auto hidden size-14 place-items-center rounded-full bg-emerald-600 text-white shadow-lg shadow-emerald-600/30 hover:bg-emerald-700 lg:grid" @click="quick=!quick" aria-label="{{ __('Quick entry') }}">
      <x-icon name="plus" class="size-7 transition" x-bind:class="quick && 'rotate-45'"/>
    </button>
  </div>
  @endif

  {{-- Mobile bottom navigation --}}
  <nav class="no-print fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] lg:hidden dark:border-navy-800 dark:bg-navy-900">
    @php $b = 'flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium'; @endphp
    <a href="{{ route('dashboard') }}" class="{{ $b }} {{ request()->routeIs('dashboard') ? 'text-emerald-600' : 'text-slate-500' }}"><x-icon name="home"/>{{ __('Home') }}</a>
    <a href="{{ route('borrowers.index') }}" class="{{ $b }} {{ request()->routeIs('borrowers.*') ? 'text-emerald-600' : 'text-slate-500' }}"><x-icon name="users"/>{{ __('Customers') }}</a>
    <button @click="quick=!quick" class="{{ $b }} text-slate-500"><span class="-mt-6 grid size-12 place-items-center rounded-full bg-emerald-600 text-white shadow-lg ring-4 ring-white dark:ring-navy-900"><x-icon name="plus" class="size-6"/></span>{{ __('Add Entry') }}</button>
    <a href="{{ route('collections.calendar') }}" class="{{ $b }} {{ request()->routeIs('collections.*') ? 'text-emerald-600' : 'text-slate-500' }}"><x-icon name="calendar"/>{{ __('Collections') }}</a>
    <button @click="nav=true" class="{{ $b }} text-slate-500"><x-icon name="more"/>{{ __('More') }}</button>
  </nav>

  @livewireScripts
  @stack('scripts')
</body>
</html>
