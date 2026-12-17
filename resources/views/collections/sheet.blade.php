<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ __('Daily collection sheet') }} {{ dmy($day) }}</title>@vite(['resources/css/app.css'])</head>
<body class="bg-white p-4 text-sm text-slate-900">
<div class="mx-auto max-w-4xl">
  <form class="no-print mb-4 flex flex-wrap gap-2">
    <input type="date" name="date" value="{{ $day }}" class="input w-auto">
    @if($staff->isNotEmpty())<select name="staff_id" class="input w-auto"><option value="">{{ __('All staff') }}</option>@foreach($staff as $id => $n)<option value="{{ $id }}" @selected(request('staff_id') == $id)>{{ $n }}</option>@endforeach</select>@endif
    <label class="flex items-center gap-1"><input type="checkbox" name="overdue" value="1" @checked($withOverdue)> {{ __('Include overdue') }}</label>
    <button class="btn-navy">{{ __('Show') }}</button><button type="button" onclick="window.print()" class="btn-secondary">{{ __('Print') }}</button><a href="{{ route('collections.calendar') }}" class="btn-secondary">{{ __('Back') }}</a>
  </form>
  <h1 class="text-lg font-bold">{{ \App\Support\Settings::get('business.name') }} — दैनिक वसूली सूची / Daily collection sheet</h1>
  <p class="mb-3">{{ __('Date') }}: <b>{{ dmy($day) }}</b> · {{ __('Staff') }}: <b>{{ $staffName }}</b> · {{ count($items) }} {{ __('borrowers') }} · {{ __('Total due') }}: <b>{{ inr($items->sum('due')) }}</b></p>
  <table class="w-full border-collapse text-xs">
    <thead><tr class="border-b-2 border-slate-800">@foreach(['#', 'Village', 'Borrower', 'Mobile', 'Loan', 'Oldest due', 'Amount due', 'Collected', 'Remarks'] as $h)<th class="p-1 text-left">{{ __($h) }}</th>@endforeach</tr></thead>
    <tbody>@forelse($items as $n => $r)
      <tr class="border-b border-slate-300"><td class="p-1">{{ $n + 1 }}</td><td class="p-1">{{ $r['loan']->borrower->address?->village }}</td><td class="p-1 font-semibold">{{ $r['loan']->borrower->full_name }}<div class="font-normal text-slate-500">{{ $r['loan']->borrower->relationLabel() }}: {{ $r['loan']->borrower->relation_name }}</div></td>
        <td class="p-1">{{ $r['loan']->borrower->mobile }}</td><td class="p-1">{{ $r['loan']->loan_number }}</td><td class="p-1 {{ $r['oldest'] < $day ? 'font-bold text-red-700' : '' }}">{{ dmy($r['oldest']) }}</td>
        <td class="p-1 text-right font-semibold">{{ inr($r['due']) }}</td><td class="w-24 p-1"></td><td class="w-32 p-1"></td></tr>
    @empty <tr><td colspan="9" class="p-4 text-center text-slate-500">{{ __('Nothing due.') }}</td></tr> @endforelse</tbody>
    <tfoot><tr class="border-t-2 border-slate-800 font-bold"><td colspan="6" class="p-1">{{ __('Total') }}</td><td class="p-1 text-right">{{ inr($items->sum('due')) }}</td><td></td><td></td></tr></tfoot>
  </table>
  <p class="mt-6 text-xs text-slate-500">{{ __('Record every payment in the app and give a receipt. Be polite and respectful; no harassment or pressure.') }}</p>
  <div class="mt-8 flex justify-between text-xs"><span>______________________<br>{{ __('Staff signature') }}</span><span>______________________<br>{{ __('Checked by') }}</span></div>
</div>
</body></html>
