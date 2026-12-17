@php
  $hi = $lang === 'hi';
  $t = fn ($h, $e) => $hi ? $h : $e;
  $b = $s['borrower'];
@endphp
<div style="font-family: freeserif, 'Hind', sans-serif; font-size: 10.5pt; line-height: 1.55; color: #0f172a;">
  @if($s['is_demo'])
    <div style="border: 2px dashed #b45309; background: #fffbeb; color: #92400e; padding: 6px; text-align: center; font-weight: bold; margin-bottom: 8px;">
      {{ $t('डेमो / ड्राफ्ट — यह टेम्पलेट कानूनी समीक्षा के बिना उपयोग न करें', 'DEMO / DRAFT — Do not use this template without legal review') }}
    </div>
  @endif
  <div style="text-align: center; border-bottom: 2px solid #0f2a4a; padding-bottom: 6px;">
    <div style="font-size: 15pt; font-weight: bold; color: #0f2a4a;">{{ $hi ? ($s['business']['name_hi'] ?: $s['business']['name']) : $s['business']['name'] }}</div>
    <div style="font-size: 9pt;">{{ $s['business']['address'] }} @if($s['business']['phone'])· {{ $s['business']['phone'] }}@endif</div>
    @if($s['business']['registration'])<div style="font-size: 8.5pt; color: #475569;">{{ $s['business']['registration'] }}</div>@endif
    <div style="font-size: 13pt; font-weight: bold; margin-top: 6px;">{{ $t('ऋण समझौता', 'LOAN AGREEMENT') }}</div>
    <div style="font-size: 9pt;">{{ $t('समझौता संख्या', 'Agreement No.') }}: {{ $s['agreement_number'] }} · {{ $t('संस्करण', 'Version') }} {{ $version->version_no }} · {{ $t('लोन', 'Loan') }}: {{ $s['loan_number'] }}</div>
  </div>

  <h4 style="margin: 10px 0 4px; color: #0f2a4a;">1. {{ $t('पक्षकार', 'Parties') }}</h4>
  <table width="100%" cellpadding="3" style="border-collapse: collapse;">
    <tr><td width="35%" style="color: #475569;">{{ $t('ऋणदाता', 'Lender') }}</td><td>{{ $s['business']['name'] }}</td></tr>
    <tr><td style="color: #475569;">{{ $t('उधारकर्ता', 'Borrower') }}</td><td><b>{{ $b['name'] }}</b> ({{ $b['code'] }}) · {{ $b['relation'] }}</td></tr>
    <tr><td style="color: #475569;">{{ $t('पता', 'Address') }}</td><td>{{ $b['address'] }}</td></tr>
    <tr><td style="color: #475569;">{{ $t('मोबाइल', 'Mobile') }}</td><td>{{ $b['mobile'] }}</td></tr>
    @if($b['ids'])<tr><td style="color: #475569;">{{ $t('पहचान (आंशिक)', 'Identity (masked)') }}</td><td>@foreach($b['ids'] as $id){{ $id['type'] }}: {{ $id['masked'] }}@if(! $loop->last); @endif @endforeach</td></tr>@endif
    @if($s['guarantor'])<tr><td style="color: #475569;">{{ $t('गारंटर', 'Guarantor') }}</td><td>{{ $s['guarantor']['name'] }} ({{ $s['guarantor']['relationship'] }}) · {{ $s['guarantor']['address'] }}</td></tr>@endif
  </table>

  <h4 style="margin: 10px 0 4px; color: #0f2a4a;">2. {{ $t('ऋण की शर्तें', 'Loan terms') }}</h4>
  <table width="100%" cellpadding="4" style="border-collapse: collapse; border: 1px solid #cbd5e1;">
    <tr style="background: #f1f5f9;"><td width="45%">{{ $t('मूलधन (ऋण राशि)', 'Principal (loan amount)') }}</td><td><b>{{ inr($s['principal']) }}</b><br><span style="font-size: 8.5pt;">{{ $hi ? $s['principal_words_hi'] : $s['principal_words_en'] }}</span></td></tr>
    <tr><td>{{ $t('ब्याज की विधि', 'Interest method') }}</td><td>{{ $s['method_label'] }} — {{ $s['rate_label'] }}</td></tr>
    <tr style="background: #f1f5f9;"><td>{{ $t('कुल ब्याज (पूरी अवधि)', 'Total interest (entire term)') }}</td><td><b>{{ inr($s['total_interest']) }}</b></td></tr>
    <tr><td>{{ $t('कुल चुकाने योग्य राशि', 'Total amount payable') }}</td><td><b>{{ inr($s['total_payable']) }}</b></td></tr>
    <tr style="background: #f1f5f9;"><td>{{ $t('प्रोसेसिंग शुल्क', 'Processing fee') }}</td><td>{{ inr($s['processing_fee']) }}</td></tr>
    <tr><td>{{ $t('वार्षिक अनुमानित लागत (साधारण)', 'Annualized cost (simple)') }}</td><td>{{ \App\Support\Money::percent($s['annualized_rate']) }} {{ $t('प्रति वर्ष', 'per year') }}</td></tr>
    <tr style="background: #f1f5f9;"><td>{{ $t('किस्तें', 'Installments') }}</td><td>{{ $s['installments_count'] }} × {{ inr($s['installment_amount']) }} ({{ $s['frequency_label'] }})</td></tr>
    <tr><td>{{ $t('ऋण आरंभ / पहली किस्त / अंतिम तिथि', 'Start / first due / maturity') }}</td><td>{{ dmy($s['start_date']) }} / {{ dmy($s['first_due_date']) }} / {{ dmy($s['maturity_date']) }}</td></tr>
    @if($s['purpose'])<tr style="background: #f1f5f9;"><td>{{ $t('ऋण का उद्देश्य', 'Purpose') }}</td><td>{{ $s['purpose'] }}</td></tr>@endif
  </table>
  @if($s['calculation_notes'])<div style="font-size: 8.5pt; color: #475569; margin-top: 3px;">@foreach($s['calculation_notes'] as $n)• {{ $n }}<br>@endforeach</div>@endif

  <h4 style="margin: 10px 0 4px; color: #0f2a4a;">3. {{ $t('किस्त सूची', 'Repayment schedule') }}</h4>
  <table width="100%" cellpadding="3" style="border-collapse: collapse; font-size: 9pt;">
    <tr style="background: #0f2a4a; color: #fff;"><th align="left">#</th><th align="left">{{ $t('देय तिथि', 'Due date') }}</th><th align="right">{{ $t('मूलधन', 'Principal') }}</th><th align="right">{{ $t('ब्याज', 'Interest') }}</th><th align="right">{{ $t('कुल', 'Total') }}</th></tr>
    @foreach($s['schedule'] as $r)<tr style="border-bottom: 1px solid #e2e8f0;"><td>{{ $r['no'] }}</td><td>{{ dmy($r['due_date']) }}</td><td align="right">{{ inr($r['principal']) }}</td><td align="right">{{ inr($r['interest']) }}</td><td align="right">{{ inr($r['total']) }}</td></tr>@endforeach
    <tr style="font-weight: bold; border-top: 2px solid #0f2a4a;"><td colspan="2">{{ $t('कुल', 'Total') }}</td><td align="right">{{ inr(collect($s['schedule'])->sum('principal')) }}</td><td align="right">{{ inr(collect($s['schedule'])->sum('interest')) }}</td><td align="right">{{ inr(collect($s['schedule'])->sum('total')) }}</td></tr>
  </table>

  <h4 style="margin: 10px 0 4px; color: #0f2a4a;">4. {{ $t('अन्य शर्तें', 'Other terms') }}</h4>
  <ol style="margin: 0; padding-left: 18px;">
    <li>{{ $t('भुगतान का बंटवारा: हर भुगतान पहले सबसे पुरानी देय किस्त पर लगेगा — पहले उस किस्त का ब्याज, फिर मूलधन।', 'Allocation: each payment is applied to the oldest due installment first — that installment\'s interest first, then principal.') }}</li>
    <li>{{ $t('समय से पहले भुगतान', 'Early repayment') }}: {{ $s['early_repayment'] }}</li>
    <li>{{ $t('शुल्क', 'Charges') }}: {{ $s['charges'] }}</li>
    <li>{{ $t('कोई स्वतः जुर्माना, दंड ब्याज या चक्रवृद्धि ब्याज नहीं लगेगा।', 'No automatic penalty, penal interest or compounding will be applied.') }}</li>
    <li>{{ $t('हर भुगतान की रसीद दी जाएगी। उधारकर्ता किसी भी समय अपना खाता विवरण माँग सकता है।', 'A receipt will be given for every payment. The borrower may ask for a statement of account at any time.') }}</li>
    <li>{{ $t('वसूली केवल सम्मानजनक तरीके से होगी — कोई धमकी, उत्पीड़न, सार्वजनिक अपमान या रिश्तेदारों/संपर्कों से संपर्क नहीं किया जाएगा।', 'Recovery will only be respectful — no threats, harassment, public shaming, or contacting relatives or contacts.') }}</li>
    <li>{{ $t('व्यक्तिगत जानकारी केवल इस ऋण के रिकॉर्ड के लिए सुरक्षित रखी जाएगी और बिना सहमति किसी को नहीं दी जाएगी।', 'Personal information is kept securely only for this loan record and will not be shared without consent.') }}</li>
    <li>{{ $t('शर्तों में कोई भी बदलाव केवल नए लिखित संस्करण और उधारकर्ता की नई सहमति से होगा।', 'Any change to these terms requires a new written version and fresh consent of the borrower.') }}</li>
    <li>{{ $t('शिकायत हेतु संपर्क', 'For complaints contact') }}: {{ $s['business']['name'] }} {{ $s['business']['phone'] }}</li>
  </ol>

  <h4 style="margin: 10px 0 4px; color: #0f2a4a;">5. {{ $t('उधारकर्ता की सहमति', 'Borrower\'s consent') }}</h4>
  <div style="border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px;">{{ $consent }}</div>

  <h4 style="margin: 12px 0 4px; color: #0f2a4a;">6. {{ $t('हस्ताक्षर स्वीकृति', 'Signature acknowledgements') }}</h4>
  <table width="100%" cellpadding="4" style="border-collapse: collapse;">
    <tr>
      @foreach(['borrower' => $t('उधारकर्ता', 'Borrower'), 'lender' => $t('ऋणदाता', 'Lender'), 'witness' => $t('गवाह', 'Witness'), 'guarantor' => $t('गारंटर', 'Guarantor')] as $type => $label)
        @if($type !== 'guarantor' || $s['guarantor'])
          <td width="25%" valign="bottom" style="border-top: 1px solid #94a3b8; text-align: center; font-size: 9pt;">
            @if(isset($signatures[$type]))<img src="{{ $signatures[$type]['img'] }}" style="height: 55px; max-width: 150px;"><br>@else<div style="height: 55px;"></div>@endif
            <b>{{ $label }}</b><br>{{ $signatures[$type]['name'] ?? ($type === 'borrower' ? $b['name'] : ($type === 'witness' ? ($version->witness_name ?? '') : ($type === 'guarantor' ? ($s['guarantor']['name'] ?? '') : ''))) }}
            @if(isset($signatures[$type]))<br><span style="font-size: 7.5pt; color: #64748b;">{{ dmy_time($signatures[$type]['at']) }}</span>@endif
          </td>
        @endif
      @endforeach
    </tr>
  </table>
  <p style="font-size: 8pt; color: #64748b; margin-top: 6px;">
    {{ $t('स्थान', 'Place') }}: {{ $version->place ?? $s['place'] }} · {{ $t('गवाह का पता', 'Witness address') }}: {{ $version->witness_address ?? '—' }}<br>
    {{ $t('ये स्क्रीन पर खींचे गए "कैप्चर्ड हस्ताक्षर स्वीकृति" हैं — प्रमाणित डिजिटल हस्ताक्षर या आधार ई-साइन नहीं।', 'These are "captured signature acknowledgements" drawn on screen — not certified digital signatures or Aadhaar eSign.') }}
    @if($version->locked_at) {{ $t('हस्ताक्षर के बाद यह संस्करण लॉक है।', 'This version is locked after signing.') }} @endif
    {{ $t('यह सॉफ़्टवेयर केवल रिकॉर्ड रखता है; इससे कोई पैसा भेजा या लिया नहीं जाता।', 'This software only keeps records; no money is transferred through it.') }}
  </p>
</div>
