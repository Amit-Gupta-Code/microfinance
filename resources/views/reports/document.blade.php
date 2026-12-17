@php $cols = $report['columns']; $num = fn ($t) => in_array($t, ['money', 'number', 'percent'], true); @endphp
<div style="font-family: freeserif, sans-serif; font-size: 9pt; color: #0f172a;">
  <table width="100%" style="border-bottom: 2px solid #0f2a4a; margin-bottom: 6px;"><tr>
    <td><div style="font-size: 14pt; font-weight: bold; color: #0f2a4a;">{{ \App\Support\Settings::get('business.name') }}</div><div style="font-size: 11pt;">{{ $report['title_hi'] }} / {{ $report['title'] }}</div></td>
    <td style="text-align: right; font-size: 8pt; color: #475569;">
      @php $needs = \App\Services\FinancialReportService::REPORTS[$report['key']][2]; @endphp
      @if(in_array('range', $needs, true)){{ __('Period') }}: {{ dmy($report['filters']['from']) }} — {{ dmy($report['filters']['to']) }}<br>@endif
      @if(in_array('as_of', $needs, true)){{ __('As of') }}: {{ dmy($report['filters']['as_of']) }}<br>@endif
      @if(in_array('date', $needs, true)){{ __('Date') }}: {{ dmy($report['filters']['date']) }}<br>@endif
      {{ __('Generated') }}: {{ dmy_time(now()) }}</td></tr></table>
  @if($report['summary'])<table width="100%" cellpadding="3" style="margin-bottom: 6px;"><tr>@foreach($report['summary'] as $l => $v)<td style="border: 1px solid #cbd5e1;"><span style="color: #475569;">{{ $l }}</span><br><b>{{ $v }}</b></td>@if($loop->iteration % 4 === 0)</tr><tr>@endif @endforeach</tr></table>@endif
  <table width="100%" cellpadding="3" style="border-collapse: collapse;">
    <thead><tr style="background: #0f2a4a; color: #fff;">@foreach($cols as $c)<th style="text-align: {{ $num($c['type']) ? 'right' : 'left' }};">{{ __($c['label']) }}</th>@endforeach</tr></thead>
    <tbody>@foreach($report['rows'] as $r)<tr style="border-bottom: 1px solid #e2e8f0; {{ ! empty($r['_bold']) ? 'font-weight: bold; background: #f1f5f9;' : '' }}">@foreach($cols as $k => $c)<td style="text-align: {{ $num($c['type']) ? 'right' : 'left' }};">{{ \App\Support\ReportFormat::display($r[$k] ?? null, $c['type']) }}</td>@endforeach</tr>@endforeach</tbody>
    @if($report['totals'])<tfoot><tr style="font-weight: bold; border-top: 2px solid #0f2a4a;">@foreach($cols as $k => $c)<td style="text-align: {{ $num($c['type']) ? 'right' : 'left' }};">{{ array_key_exists($k, $report['totals']) ? \App\Support\ReportFormat::display($report['totals'][$k], $c['type']) : ($loop->first ? __('Total') : '') }}</td>@endforeach</tr></tfoot>@endif
  </table>
  @foreach($report['notes'] as $n)<p style="font-size: 7.5pt; color: #64748b; margin: 2px 0;">• {{ $n }}</p>@endforeach
  <p style="font-size: 7.5pt; color: #64748b;">{{ __('Record-keeping report. Expected interest is shown only as an estimate and is never counted as income.') }}</p>
</div>
