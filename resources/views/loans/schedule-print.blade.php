<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ $loan->loan_number }} — {{ __('Repayment schedule') }}</title>@vite(['resources/css/app.css'])</head>
<body class="bg-white p-6 text-sm text-slate-900">
  <div class="mx-auto max-w-3xl">
    <div class="no-print mb-4 flex gap-2"><button onclick="window.print()" class="btn-navy">{{ __('Print') }}</button><a href="{{ route('loans.show', $loan) }}" class="btn-secondary">{{ __('Back') }}</a></div>
    <h1 class="text-xl font-bold">{{ \App\Support\Settings::get('business.name') }}</h1>
    <p class="text-slate-600">{{ __('Repayment schedule') }} · किस्त सूची — {{ $loan->loan_number }} (v{{ $loan->schedule_version }})</p>
    <div class="my-4 grid grid-cols-2 gap-2">
      <div><b>{{ __('Borrower') }}:</b> {{ $loan->borrower->full_name }} ({{ $loan->borrower->borrower_code }})<br>{{ $loan->borrower->relationLabel() }}: {{ $loan->borrower->relation_name }}<br>{{ $loan->borrower->address?->oneLine() }}</div>
      <div><b>{{ __('Principal') }}:</b> {{ inr($loan->principal) }}<br><b>{{ __('Total interest') }}:</b> {{ inr($loan->total_interest) }}<br><b>{{ __('Total payable') }}:</b> {{ inr($loan->total_payable) }}<br><b>{{ __('Annualized rate (simple)') }}:</b> {{ $loan->annualized_rate }}%</div>
    </div>
    <table class="w-full border-collapse text-xs">
      <thead><tr class="border-b-2 border-slate-800">@foreach(['#', 'Due date', 'Principal', 'Interest', 'Total', 'Paid', 'Status'] as $h)<th class="p-1 text-left">{{ __($h) }}</th>@endforeach</tr></thead>
      <tbody>@foreach($loan->installments as $i)<tr class="border-b border-slate-200"><td class="p-1">{{ $i->installment_no }}</td><td class="p-1">{{ dmy($i->due_date) }}</td><td class="p-1">{{ inr($i->principal_due) }}</td><td class="p-1">{{ inr($i->interest_due) }}</td><td class="p-1 font-semibold">{{ inr($i->total_due) }}</td><td class="p-1">{{ inr($i->paidTotal()) }}</td><td class="p-1">{{ __(ucfirst($i->status)) }}</td></tr>@endforeach</tbody>
      <tfoot><tr class="border-t-2 border-slate-800 font-bold"><td class="p-1" colspan="2">{{ __('Total') }}</td><td class="p-1">{{ inr($loan->installments->sum('principal_due')) }}</td><td class="p-1">{{ inr($loan->installments->sum('interest_due')) }}</td><td class="p-1">{{ inr($loan->installments->sum('total_due')) }}</td><td class="p-1">{{ inr($s['principal_recovered'] + $s['interest_recovered']) }}</td><td></td></tr></tfoot>
    </table>
    <p class="mt-4 text-xs text-slate-500">{{ __('Printed on') }} {{ dmy_time(now()) }}. {{ __('This is a record of the agreed schedule. No penalty or compounding is applied automatically.') }}</p>
  </div>
</body></html>
