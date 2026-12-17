<x-layouts.app :title="__('Dashboard')">
@php
  $r = fn ($key, $params = []) => route('reports.show', array_merge(['report' => $key], $params));
  $range = ['from' => $from, 'to' => $to];
  $c = $collections;
  $today = now()->toDateString();
@endphp

<x-page-header :title="__('Dashboard')" :subtitle="__('Complete financial position from recorded entries').' · '.__('As of').' '.dmy($asOf)">
  @can('loans.create')<a href="{{ route('loans.create') }}" class="btn-primary"><x-icon name="plus" class="size-4"/>{{ __('नया लोन दें') }}</a>@endcan
  @can('repayments.create')<a href="{{ route('payments.receive') }}" class="btn-navy"><x-icon name="in" class="size-4"/>{{ __('पैसा प्राप्त करें') }}</a>@endcan
</x-page-header>

{{-- Filters --}}
<form method="GET" class="card mb-5 flex flex-wrap items-end gap-3 p-3" x-data="{ p: '{{ $preset }}' }">
  <div>
    <label class="label text-xs">{{ __('Period') }}</label>
    <select name="preset" class="input py-2" x-model="p">
      @foreach(['today' => 'Today', 'yesterday' => 'Yesterday', 'last7' => 'Last 7 days', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_fy' => 'This financial year', 'custom' => 'Custom date range'] as $k => $v)
        <option value="{{ $k }}" @selected($preset === $k)>{{ __($v) }}</option>
      @endforeach
    </select>
  </div>
  <div x-show="p === 'custom'" x-cloak><label class="label text-xs">{{ __('From') }}</label><input type="date" name="from" value="{{ $from }}" class="input py-2"></div>
  <div x-show="p === 'custom'" x-cloak><label class="label text-xs">{{ __('To') }}</label><input type="date" name="to" value="{{ $to }}" class="input py-2"></div>
  <div><label class="label text-xs">{{ __('As-of date') }}</label><input type="date" name="as_of" value="{{ $asOf }}" max="{{ $today }}" class="input py-2"></div>
  <button class="btn-navy">{{ __('Apply') }}</button>
  <a href="{{ route('dashboard') }}" class="btn-secondary">{{ __('Reset') }}</a>
  <span class="ml-auto text-xs text-slate-500">{{ __('Period') }}: {{ dmy($from) }} → {{ dmy($to) }}</span>
</form>

@if($financials)
  @php $p = $position; @endphp
  <h2 class="mb-3 flex items-center gap-2 text-sm font-bold tracking-wide text-slate-500 uppercase"><x-icon name="building" class="size-4"/>पूंजी सारांश <span class="font-normal normal-case">· Capital summary</span></h2>
  <div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">
    <x-stat-card label="Available Cash" hi="उपलब्ध पैसा" :value="inr($p['available_cash'])" tone="emerald" icon="wallet" :href="route('cash.index')" big/>
    <x-stat-card label="Outstanding Principal" hi="मार्केट में लगा पैसा" :value="inr($p['outstanding_principal'])" tone="navy" icon="banknotes" :href="$r('outstanding_principal')" big/>
    <x-stat-card label="Total Outstanding Receivable" hi="कुल लेना बाकी" :value="inr($p['total_receivable'])" tone="blue" icon="in" :href="$r('outstanding_principal')" :sub="__('Principal').' + '.__('expected interest')" big/>
    <x-stat-card label="Realized Net Profit" hi="वास्तविक मुनाफा" :value="inr($p['realized_net_profit'])" :tone="$p['realized_net_profit'] < 0 ? 'red' : 'emerald'" icon="trend" :href="$r('profit_loss', ['preset' => 'all'])" big/>
    <x-stat-card label="Starting Capital" hi="शुरुआती पूंजी" :value="inr($p['starting_capital'])" icon="building" :href="$r('capital_statement', ['preset' => 'all'])"/>
    <x-stat-card label="Total Capital Added" hi="कुल लगाई गई पूंजी" :value="inr($p['capital_added'])" icon="building" :href="$r('capital_statement', ['preset' => 'all'])" :sub="$p['reinvested'] ? __('Reinvested profit (separate)').': '.inr($p['reinvested']) : null"/>
    <x-stat-card label="Capital Withdrawn" hi="निकाली गई पूंजी" :value="inr($p['capital_withdrawn'])" icon="out" :href="$r('capital_statement', ['preset' => 'all'])" :sub="__('Profit withdrawn').': '.inr($p['profit_withdrawn'])"/>
    <x-stat-card label="Remaining Expected Interest" hi="बाकी अनुमानित ब्याज" :value="inr($p['remaining_expected_interest'])" tone="amber" icon="clock" :href="$r('outstanding_principal')" estimate :sub="__('Not income until collected')"/>
    <x-stat-card label="Total Interest Collected" hi="प्राप्त ब्याज" :value="inr($p['interest_collected'])" tone="emerald" icon="rupee" :href="$r('interest_earning', ['preset' => 'all'])"/>
    <x-stat-card label="Total Expenses" hi="कुल खर्च" :value="inr($p['total_expenses'])" tone="red" icon="receipt" :href="$r('expenses', ['preset' => 'all'])" :sub="$p['credit_losses'] ? __('Credit losses').': '.inr($p['credit_losses']) : null"/>
    <x-stat-card label="Current Book Value" hi="वर्तमान व्यवसाय मूल्य" :value="inr($p['book_value'])" tone="navy" icon="chart" :href="$r('balance_sheet', ['as_of' => $asOf])" :sub="__('Cash + principal in market')"/>
    <x-stat-card label="Projected Business Value" hi="अनुमानित व्यवसाय मूल्य" :value="inr($p['projected_value'])" tone="purple" icon="trend" :href="$r('balance_sheet', ['as_of' => $asOf])" estimate :sub="__('Assumes full recovery, before future expenses & losses')"/>
  </div>

  {{-- Period summary --}}
  <div class="card mb-6 grid grid-cols-2 divide-slate-100 sm:grid-cols-5 sm:divide-x dark:divide-navy-800">
    @foreach([
      ['Collections in period', 'अवधि में वसूली', $period['collected'], $r('repayments', $range)],
      ['Disbursed in period', 'अवधि में दिया गया लोन', $period['disbursed'], $r('disbursements', $range)],
      ['Interest in period', 'अवधि में ब्याज', $period['interest'], $r('interest_earning', $range)],
      ['Expenses in period', 'अवधि में खर्च', $period['expenses'], $r('expenses', $range)],
      ['Profit in period', 'अवधि में मुनाफा', $period['profit'], $r('profit_loss', $range)],
    ] as [$en, $hi, $v, $href])
      <a href="{{ $href }}" class="p-4 hover:bg-slate-50 dark:hover:bg-navy-800/50">
        <div class="text-xs text-slate-500">{{ $hi }} · {{ $en }}</div>
        <div class="num mt-1 text-lg font-bold {{ $v < 0 ? 'text-red-600' : '' }}">{{ inr($v) }}</div>
      </a>
    @endforeach
  </div>
@endif

{{-- Collection summary --}}
<h2 class="mb-3 flex items-center gap-2 text-sm font-bold tracking-wide text-slate-500 uppercase"><x-icon name="calendar" class="size-4"/>{{ __('Collection summary') }} <span class="font-normal normal-case">· {{ __('वसूली सारांश') }}</span></h2>
<div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-6">
  <x-stat-card label="Today's expected collection" hi="आज की अपेक्षित वसूली" :value="inr($c['today_expected'])" icon="calendar" tone="orange" :href="route('collections.calendar', ['view' => 'day', 'date' => $asOf])"/>
  <x-stat-card label="Today's actual collection" hi="आज की वसूली" :value="inr($c['today_actual'])" icon="in" tone="emerald" :href="$r('repayments', ['from' => $asOf, 'to' => $asOf])"/>
  <x-stat-card label="Today's pending collection" hi="आज बाकी वसूली" :value="inr($c['today_pending'])" icon="clock" tone="amber" :href="route('collections.calendar', ['view' => 'day', 'date' => $asOf])"/>
  <x-stat-card label="Tomorrow's expected" hi="कल की वसूली" :value="inr($c['tomorrow_expected'])" icon="calendar" tone="blue" :href="route('collections.calendar', ['view' => 'day', 'date' => \Carbon\Carbon::parse($asOf)->addDay()->toDateString()])"/>
  <x-stat-card label="Upcoming 7 days" hi="अगले 7 दिन" :value="inr($c['next7'])" icon="calendar" tone="blue" :href="$r('upcoming_collection', ['from' => \Carbon\Carbon::parse($asOf)->addDay()->toDateString(), 'to' => \Carbon\Carbon::parse($asOf)->addDays(7)->toDateString()])"/>
  <x-stat-card label="Upcoming 30 days" hi="अगले 30 दिन" :value="inr($c['next30'])" icon="calendar" tone="blue" :href="$r('upcoming_collection', ['from' => \Carbon\Carbon::parse($asOf)->addDay()->toDateString(), 'to' => \Carbon\Carbon::parse($asOf)->addDays(30)->toDateString()])"/>
  <x-stat-card label="Current month collection" hi="इस महीने की वसूली" :value="inr($c['this_month'])" icon="in" tone="emerald" :href="$r('repayments', ['preset' => 'this_month'])"/>
  <x-stat-card label="Previous month collection" hi="पिछले महीने की वसूली" :value="inr($c['last_month'])" icon="in" :href="$r('repayments', ['preset' => 'last_month'])"/>
  <x-stat-card label="Overdue principal" hi="बकाया मूलधन" :value="inr($c['overdue_principal'])" icon="warning" tone="red" :href="$r('overdue_aging')"/>
  <x-stat-card label="Overdue interest" hi="बकाया ब्याज" :value="inr($c['overdue_interest'])" icon="warning" tone="red" :href="$r('overdue_aging')"/>
  <x-stat-card label="Total overdue amount" hi="कुल बकाया" :value="inr($c['overdue_total'])" icon="warning" tone="red" :href="route('overdue.index')" class="col-span-2 md:col-span-2"/>
</div>

{{-- Customer summary --}}
@php $cu = $customers; @endphp
<h2 class="mb-3 flex items-center gap-2 text-sm font-bold tracking-wide text-slate-500 uppercase"><x-icon name="users" class="size-4"/>{{ __('Customer summary') }} <span class="font-normal normal-case">· {{ __('ग्राहक सारांश') }}</span></h2>
<div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-8">
  @foreach([
    ['Total borrowers', 'कुल ग्राहक', $cu['total_borrowers'], route('borrowers.index'), 'users', 'slate'],
    ['Active borrowers', 'सक्रिय ग्राहक', $cu['active_borrowers'], route('borrowers.index', ['filter' => 'active']), 'users', 'emerald'],
    ['Active loans', 'चालू लोन', $cu['active_loans'], route('loans.index', ['status' => 'running']), 'banknotes', 'blue'],
    ['Completed loans', 'पूरे लोन', $cu['completed_loans'], route('loans.index', ['status' => 'completed']), 'check', 'emerald'],
    ['Overdue loans', 'बकाया लोन', $cu['overdue_loans'], route('loans.index', ['status' => 'overdue']), 'warning', 'red'],
    ['Partially paid loans', 'आंशिक भुगतान', $cu['partially_paid_loans'], route('loans.index', ['status' => 'partially_paid']), 'rupee', 'purple'],
    ['Restructured loans', 'पुनर्गठित लोन', $cu['restructured_loans'], route('loans.index', ['restructured' => 1]), 'refresh', 'amber'],
    ['Written-off loans', 'डूबे लोन', $cu['written_off_loans'], route('loans.index', ['status' => 'written_off']), 'x', 'red'],
  ] as [$en, $hi, $v, $href, $icon, $tone])
    <x-stat-card :label="$en" :hi="$hi" :value="number_format($v)" :href="$href" :icon="$icon" :tone="$tone"/>
  @endforeach
</div>

@if($financials)
  {{-- Charts --}}
  @php $ch = $charts; $money = ['scales' => ['y' => ['ticks' => ['callback' => null]]]]; @endphp
  <div class="mb-6 grid gap-4 lg:grid-cols-3">
    <div class="card card-pad">
      <h3 class="card-title mb-3">{{ __('Capital utilization') }} <span class="text-xs font-normal text-slate-500">· पूंजी उपयोग</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'doughnut', 'data' => ['labels' => [__('Available Cash'), __('Outstanding Principal')], 'datasets' => [['data' => [$ch['utilization']['cash'], $ch['utilization']['principal']], 'backgroundColor' => ['#10b981', '#213266']]]], 'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']]]]))"></canvas></div>
    </div>
    <div class="card card-pad lg:col-span-2">
      <h3 class="card-title mb-3">{{ __('Monthly interest earnings') }} <span class="text-xs font-normal text-slate-500">· मासिक ब्याज आय</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'bar', 'data' => ['labels' => $ch['months'], 'datasets' => [['label' => __('Interest collected'), 'data' => $ch['interest'], 'backgroundColor' => '#10b981', 'borderRadius' => 6]]], 'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]]]]))"></canvas></div>
    </div>
    <div class="card card-pad lg:col-span-2">
      <h3 class="card-title mb-3">{{ __('Daily collection (30 days)') }} <span class="text-xs font-normal text-slate-500">· दैनिक वसूली</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'line', 'data' => ['labels' => $ch['daily_labels'], 'datasets' => [['label' => __('Collected'), 'data' => $ch['daily'], 'borderColor' => '#10b981', 'backgroundColor' => 'rgba(16,185,129,.12)', 'fill' => true, 'tension' => .35]]], 'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]]]]))"></canvas></div>
    </div>
    <div class="card card-pad">
      <h3 class="card-title mb-3">{{ __('Overdue aging') }} <span class="text-xs font-normal text-slate-500">· बकाया आयु</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'bar', 'data' => ['labels' => array_map(fn ($l) => $l.' '.__('days'), $ch['aging_labels']), 'datasets' => [['label' => __('Overdue'), 'data' => $ch['aging'], 'backgroundColor' => ['#fca5a5', '#f87171', '#ef4444', '#dc2626', '#b91c1c', '#7f1d1d'], 'borderRadius' => 6]]], 'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]]]]))"></canvas></div>
    </div>
    <div class="card card-pad lg:col-span-2">
      <h3 class="card-title mb-3">{{ __('Expected vs actual collection') }} <span class="text-xs font-normal text-slate-500">· अपेक्षित बनाम वास्तविक</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'bar', 'data' => ['labels' => $ch['months'], 'datasets' => [['label' => __('Expected (scheduled)'), 'data' => $ch['expected'], 'backgroundColor' => '#93c5fd', 'borderRadius' => 4], ['label' => __('Actual (collected)'), 'data' => $ch['collected'], 'backgroundColor' => '#10b981', 'borderRadius' => 4]]], 'options' => ['maintainAspectRatio' => false]]))"></canvas></div>
    </div>
    <div class="card card-pad">
      <h3 class="card-title mb-3">{{ __('Monthly disbursement') }} <span class="text-xs font-normal text-slate-500">· मासिक लोन वितरण</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'bar', 'data' => ['labels' => $ch['months'], 'datasets' => [['label' => __('Disbursed'), 'data' => $ch['disbursed'], 'backgroundColor' => '#213266', 'borderRadius' => 6]]], 'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]]]]))"></canvas></div>
    </div>
    <div class="card card-pad lg:col-span-2">
      <h3 class="card-title mb-3">{{ __('Profit and expenses') }} <span class="text-xs font-normal text-slate-500">· मुनाफा और खर्च</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'bar', 'data' => ['labels' => $ch['months'], 'datasets' => [['label' => __('Realized profit'), 'data' => $ch['profit'], 'backgroundColor' => '#10b981', 'borderRadius' => 4], ['label' => __('Expenses & losses'), 'data' => $ch['expenses'], 'backgroundColor' => '#f87171', 'borderRadius' => 4]]], 'options' => ['maintainAspectRatio' => false]]))"></canvas></div>
    </div>
    <div class="card card-pad">
      <h3 class="card-title mb-3">{{ __('Outstanding balance trend') }} <span class="text-xs font-normal text-slate-500">· बकाया रुझान</span></h3>
      <div class="h-60"><canvas x-data="chart(@js(['type' => 'line', 'data' => ['labels' => $ch['months'], 'datasets' => [['label' => __('Outstanding principal'), 'data' => $ch['outstanding'], 'borderColor' => '#213266', 'backgroundColor' => 'rgba(33,50,102,.1)', 'fill' => true, 'tension' => .3]]], 'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => false]]]]))"></canvas></div>
    </div>
  </div>
@endif

<div class="grid gap-4 lg:grid-cols-2">
  {{-- Upcoming collections --}}
  <div class="card card-pad">
    <div class="mb-3 flex items-center justify-between"><h3 class="card-title">{{ __('Upcoming collections') }} <span class="text-xs font-normal text-slate-500">· आने वाली वसूली</span></h3><a href="{{ route('collections.calendar', ['view' => 'list']) }}" class="text-sm text-emerald-700">{{ __('View all') }} →</a></div>
    <div class="divide-y divide-slate-100 dark:divide-navy-800">
      @forelse($upcoming as $i)
        <a href="{{ route('loans.show', $i->loan_id) }}" class="flex items-center justify-between gap-3 py-2.5 text-sm">
          <div class="min-w-0"><div class="truncate font-semibold">{{ $i->loan->borrower->full_name }}</div><div class="text-xs text-slate-500">{{ $i->loan->loan_number }} · {{ $i->loan->borrower->address?->village }} · #{{ $i->installment_no }}</div></div>
          <div class="text-right"><div class="num font-bold">{{ inr($i->remaining()) }}</div><div class="text-xs {{ $i->calendarState() === 'today' ? 'font-semibold text-orange-600' : 'text-slate-500' }}">{{ dmy($i->due_date) }}</div></div>
        </a>
      @empty <x-empty :message="__('No collections due in the next 7 days.')"/> @endforelse
    </div>
  </div>
  {{-- Overdue borrowers --}}
  <div class="card card-pad">
    <div class="mb-3 flex items-center justify-between"><h3 class="card-title text-red-700 dark:text-red-400">{{ __('Overdue borrowers') }} <span class="text-xs font-normal text-slate-500">· बकाया ग्राहक</span></h3><a href="{{ route('overdue.index') }}" class="text-sm text-emerald-700">{{ __('View all') }} →</a></div>
    <div class="divide-y divide-slate-100 dark:divide-navy-800">
      @forelse($overdue as $o)
        <a href="{{ route('loans.show', $o['loan']) }}" class="flex items-center justify-between gap-3 py-2.5 text-sm">
          <div class="min-w-0"><div class="truncate font-semibold">{{ $o['loan']->borrower->full_name }}</div><div class="text-xs text-slate-500">{{ $o['loan']->loan_number }} · {{ $o['loan']->borrower->address?->village }}</div></div>
          <div class="text-right"><div class="num font-bold text-red-600">{{ inr($o['summary']['overdue_amount']) }}</div><div class="text-xs text-red-500">{{ $o['summary']['overdue_days'] }} {{ __('days') }}</div></div>
        </a>
      @empty <x-empty :message="__('No overdue loans.')" icon="check"/> @endforelse
    </div>
  </div>

  @if($followups->isNotEmpty())
  <div class="card card-pad">
    <h3 class="card-title mb-3">{{ __('Follow-ups due') }} <span class="text-xs font-normal text-slate-500">· आज के फॉलो-अप</span></h3>
    <div class="divide-y divide-slate-100 text-sm dark:divide-navy-800">
      @foreach($followups as $f)
        <a href="{{ route('loans.show', $f->loan_id) }}" class="flex justify-between gap-3 py-2"><span><b>{{ $f->loan->borrower->full_name }}</b> — {{ \Illuminate\Support\Str::limit($f->notes, 60) }}</span><span class="text-xs text-slate-500">{{ dmy($f->next_followup_date) }}</span></a>
      @endforeach
    </div>
  </div>
  @endif

  @if($financials)
  <div class="card card-pad">
    <div class="mb-3 flex items-center justify-between"><h3 class="card-title">{{ __('Recent transactions') }} <span class="text-xs font-normal text-slate-500">· हाल के लेनदेन</span></h3><a href="{{ route('transactions.index') }}" class="text-sm text-emerald-700">{{ __('पूरा हिसाब देखें') }} →</a></div>
    <div class="divide-y divide-slate-100 text-sm dark:divide-navy-800">
      @forelse($transactions as $t)
        <a href="{{ route('transactions.show', $t) }}" class="flex items-center justify-between gap-3 py-2">
          <div class="min-w-0"><div class="truncate font-medium">{{ $t->description }}</div><div class="text-xs text-slate-500">{{ $t->entry_number }} · {{ dmy($t->entry_date) }} · {{ $t->typeLabel() }}</div></div>
          <div class="num shrink-0 font-semibold {{ $t->status === 'reversed' ? 'text-slate-400 line-through' : '' }}">{{ inr($t->total_amount) }}</div>
        </a>
      @empty <x-empty/> @endforelse
    </div>
  </div>
  @if($activity->isNotEmpty())
  <div class="card card-pad">
    <div class="mb-3 flex items-center justify-between"><h3 class="card-title">{{ __('Recent administrative activity') }}</h3><a href="{{ route('activity.index') }}" class="text-sm text-emerald-700">{{ __('View all') }} →</a></div>
    <div class="divide-y divide-slate-100 text-sm dark:divide-navy-800">
      @foreach($activity as $a)
        <div class="flex justify-between gap-3 py-2"><span><b>{{ $a->user?->name ?? 'System' }}</b> · {{ $a->action }} @if($a->reference)<span class="text-slate-500">({{ $a->reference }})</span>@endif</span><span class="shrink-0 text-xs text-slate-500">{{ dmy_time($a->created_at) }}</span></div>
      @endforeach
    </div>
  </div>
  @endif
  @endif
</div>
</x-layouts.app>
