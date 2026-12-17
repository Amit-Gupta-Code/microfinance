@php $b = $loan->borrower; @endphp
<div style="font-family: freeserif, sans-serif; font-size: 11pt; color: #0f172a;">
  <table width="100%" style="border-bottom: 2px solid #0f2a4a; padding-bottom: 6px;"><tr>
    <td><div style="font-size: 16pt; font-weight: bold; color: #0f2a4a;">{{ \App\Support\Settings::get('business.name') }}</div>
      <div style="font-size: 9pt; color: #475569;">{{ \App\Support\Settings::get('business.address') }} {{ \App\Support\Settings::get('business.phone') ? '· '.\App\Support\Settings::get('business.phone') : '' }}</div></td>
    <td style="text-align: right;"><div style="font-size: 13pt; font-weight: bold;">भुगतान रसीद / PAYMENT RECEIPT</div><div>{{ $r->receipt_number }}</div>@if($r->status !== 'posted')<div style="color: #b91c1c; font-weight: bold;">REVERSED — {{ $r->reversal_reason }}</div>@endif</td>
  </tr></table>
  <table width="100%" style="margin-top: 10px;" cellpadding="3">
    <tr><td width="50%"><b>प्राप्ति तिथि / Date:</b> {{ dmy($r->received_on) }}</td><td><b>लोन / Loan:</b> {{ $loan->loan_number }}</td></tr>
    <tr><td><b>ग्राहक / Borrower:</b> {{ $b->full_name }} ({{ $b->borrower_code }})</td><td><b>{{ $b->relationLabel() }}:</b> {{ $b->relation_name }}</td></tr>
    <tr><td colspan="2"><b>पता / Address:</b> {{ $b->address?->oneLine() }}</td></tr>
  </table>
  <table width="100%" cellpadding="6" style="margin-top: 10px; border-collapse: collapse; border: 1px solid #cbd5e1;">
    <tr style="background: #f1f5f9;"><td><b>प्राप्त राशि / Amount received</b></td><td style="text-align: right; font-size: 14pt;"><b>{{ inr($r->amount) }}</b></td></tr>
    <tr><td colspan="2" style="font-size: 9pt;">{{ \App\Support\AmountInWords::inr($r->amount, 'hi') }} / {{ \App\Support\AmountInWords::inr($r->amount, 'en') }}</td></tr>
    <tr><td>मूलधन / Principal</td><td style="text-align: right;">{{ inr($r->principal_amount) }}</td></tr>
    <tr><td>ब्याज / Interest</td><td style="text-align: right;">{{ inr($r->interest_amount) }}</td></tr>
    <tr><td>माध्यम / Method</td><td style="text-align: right;">{{ $r->methodLabel() }} {{ $r->external_reference ? '· '.$r->external_reference : '' }}</td></tr>
    <tr><td>प्राप्तकर्ता / Collected by</td><td style="text-align: right;">{{ $r->collector?->name }}</td></tr>
  </table>
  @if($r->allocations->isNotEmpty())
  <table width="100%" cellpadding="4" style="margin-top: 10px; border-collapse: collapse; font-size: 9pt;">
    <tr style="background: #f1f5f9;"><th align="left">किस्त / Inst.</th><th align="left">देय तिथि / Due</th><th align="right">मूलधन / Principal</th><th align="right">ब्याज / Interest</th></tr>
    @foreach($r->allocations as $a)<tr><td>#{{ $a->installment?->installment_no }}</td><td>{{ dmy($a->installment?->due_date) }}</td><td align="right">{{ inr($a->principal_amount) }}</td><td align="right">{{ inr($a->interest_amount) }}</td></tr>@endforeach
  </table>
  @endif
  <table width="100%" cellpadding="4" style="margin-top: 10px; font-size: 10pt; border: 1px solid #cbd5e1;">
    <tr><td colspan="2"><b>वर्तमान बकाया (छपाई की तिथि पर) / Current balance as on {{ dmy(now()) }}</b></td></tr>
    <tr><td>बाकी मूलधन / Remaining principal</td><td align="right">{{ inr($after['remaining_principal']) }}</td></tr>
    <tr><td>बाकी ब्याज / Remaining interest</td><td align="right">{{ inr($after['remaining_interest']) }}</td></tr>
    <tr><td><b>कुल बाकी / Total outstanding</b></td><td align="right"><b>{{ inr($after['outstanding']) }}</b></td></tr>
  </table>
  <p style="margin-top: 14px; font-size: 8.5pt; color: #475569;">यह रसीद उधारकर्ता द्वारा किए गए भुगतान का रिकॉर्ड है। यह सॉफ़्टवेयर कोई पैसा न भेजता है न लेता है। / This receipt records a payment made by the borrower. This software does not transfer or collect money.</p>
  <table width="100%" style="margin-top: 30px;"><tr><td>______________________<br>प्राप्तकर्ता हस्ताक्षर / Received by</td><td align="right">______________________<br>ग्राहक / Borrower</td></tr></table>
</div>
