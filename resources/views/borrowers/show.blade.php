<x-layouts.app :title="$borrower->full_name">
@php
  $tabs = ['overview' => 'Overview', 'personal' => 'Personal information', 'documents' => 'Documents', 'active' => 'Active loans', 'previous' => 'Previous loans',
    'repayments' => 'Repayment history', 'agreements' => 'Agreements', 'outstanding' => 'Outstanding balance', 'notes' => 'Notes', 'timeline' => 'Activity timeline'];
  $u = auth()->user();
  $a = $borrower->address;
  $mobile = $u->can('borrowers.edit') || $u->hasRole('staff') ? $borrower->mobile : mask_mobile($borrower->mobile);
@endphp

<div class="card mb-4 flex flex-col gap-4 p-4 sm:flex-row sm:items-center">
  @if($borrower->photo_path)<img src="{{ route('borrowers.photo', $borrower) }}" class="size-20 rounded-2xl object-cover" alt="">@else<span class="grid size-20 place-items-center rounded-2xl bg-navy-100 text-2xl font-bold text-navy-700">{{ $borrower->initials() }}</span>@endif
  <div class="min-w-0 flex-1">
    <div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-bold">{{ $borrower->full_name }}</h1><span class="badge-slate">{{ $borrower->borrower_code }}</span>
      <x-status :status="$borrower->kyc_status === 'verified' ? 'verified' : 'pending'" :label="'KYC: '.__($borrower->kyc_status === 'verified' ? 'Verified' : 'Pending')"/>
      @if($borrower->is_demo)<span class="badge-amber">DEMO</span>@endif</div>
    <div class="mt-1 text-sm text-slate-500">{{ $borrower->relationLabel() }}: {{ $borrower->relation_name }} · {{ $a?->village }}, {{ $a?->district }}</div>
    <div class="mt-2 flex flex-wrap gap-2 text-sm" x-data="copyText('{{ $borrower->mobile }}')">
      <a href="tel:{{ $borrower->mobile }}" class="btn-secondary btn-sm"><x-icon name="phone" class="size-4"/>{{ $mobile }}</a>
      <button type="button" class="btn-secondary btn-sm" @click="copy()"><x-icon name="copy" class="size-4"/><span x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy') }}'"></span></button>
    </div>
  </div>
  <div class="flex flex-wrap gap-2">
    @can('loans.create')<a href="{{ route('loans.create', ['borrower' => $borrower->id]) }}" class="btn-primary"><x-icon name="plus" class="size-4"/>{{ __('नया लोन दें') }}</a>@endcan
    @can('update', $borrower)<a href="{{ route('borrowers.edit', $borrower) }}" class="btn-secondary"><x-icon name="pencil" class="size-4"/>{{ __('Edit') }}</a>@endcan
    @can('reports.view')<a href="{{ route('reports.show', ['report' => 'borrower_statement', 'borrower_id' => $borrower->id]) }}" class="btn-secondary"><x-icon name="document" class="size-4"/>{{ __('Statement') }}</a>@endcan
  </div>
</div>

<div class="grid grid-cols-2 gap-3 sm:grid-cols-5 mb-4">
  <x-stat-card label="Total Outstanding" hi="कुल लेना बाकी" :value="inr($totals['outstanding'])" tone="blue"/>
  <x-stat-card label="Principal outstanding" hi="बाकी मूलधन" :value="inr($totals['principal'])" tone="navy" icon="banknotes"/>
  <x-stat-card label="Remaining interest" hi="बाकी ब्याज" :value="inr($totals['interest'])" tone="amber" icon="clock"/>
  <x-stat-card label="Overdue" hi="बकाया" :value="inr($totals['overdue'])" :tone="$totals['overdue'] ? 'red' : 'slate'" icon="warning"/>
  <x-stat-card label="Total paid" hi="कुल भुगतान" :value="inr((int) $totals['paid'])" tone="emerald" icon="in"/>
</div>

<div class="no-print mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-navy-800">
  @foreach($tabs as $k => $l)
    @if($k !== 'documents' || $canDocs)
      <a href="{{ route('borrowers.show', [$borrower, 'tab' => $k]) }}" class="tab {{ $tab === $k ? 'active' : '' }}">{{ __($l) }}</a>
    @endif
  @endforeach
</div>

@if($tab === 'overview' || $tab === 'active' || $tab === 'previous')
  @php $list = $tab === 'previous' ? $previousLoans : ($tab === 'active' ? $activeLoans : $loans); @endphp
  <div class="grid gap-3 md:grid-cols-2">
    @forelse($list as $loan)
      @php $s = $summaries[$loan->id]; @endphp
      <a href="{{ route('loans.show', $loan) }}" class="card block p-4 hover:ring-1 hover:ring-emerald-500/40">
        <div class="flex items-center justify-between"><div class="font-bold">{{ $loan->loan_number }}</div><x-status :status="$loan->status"/></div>
        <div class="mt-3 grid grid-cols-3 gap-2 text-sm">
          <div><div class="text-xs text-slate-500">{{ __('Principal') }}</div><div class="num font-semibold">{{ inr($loan->principal, false) }}</div></div>
          <div><div class="text-xs text-slate-500">{{ __('Total payable') }}</div><div class="num font-semibold">{{ inr($loan->total_payable, false) }}</div></div>
          <div><div class="text-xs text-slate-500">{{ __('Outstanding') }}</div><div class="num font-semibold {{ $s['overdue_amount'] ? 'text-red-600' : '' }}">{{ inr($s['outstanding'], false) }}</div></div>
        </div>
        <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-navy-800"><div class="h-full bg-emerald-500" style="width: {{ $loan->total_payable ? min(100, round((($s['principal_recovered'] + $s['interest_recovered']) / $loan->total_payable) * 100)) : 0 }}%"></div></div>
        <div class="mt-2 text-xs text-slate-500">{{ $s['paid_installments'] }}/{{ $s['installments'] }} {{ __('installments') }} · {{ __('Next') }}: {{ $s['next_installment'] ? dmy($s['next_installment']->due_date).' — '.inr($s['next_installment']->remaining()) : '—' }}</div>
      </a>
    @empty
      <div class="card md:col-span-2"><x-empty :message="__('No loans.')">@can('loans.create')<a href="{{ route('loans.create', ['borrower' => $borrower->id]) }}" class="btn-primary btn-sm">{{ __('नया लोन दें') }}</a>@endcan</x-empty></div>
    @endforelse
  </div>
@endif

@if($tab === 'overview' || $tab === 'personal')
  <div class="card card-pad mt-4">
    <h3 class="card-title mb-3">{{ __('Personal information') }}</h3>
    <dl class="dl">
      <dt>{{ __('Date of birth') }}</dt><dd>{{ dmy($borrower->date_of_birth) }}</dd>
      <dt>{{ __('Gender') }}</dt><dd>{{ $borrower->gender ? __(ucfirst($borrower->gender)) : '—' }}</dd>
      <dt>{{ __('Mobile') }}</dt><dd class="num">{{ $mobile }} {{ $borrower->alt_mobile ? ' / '.($u->can('borrowers.edit') ? $borrower->alt_mobile : mask_mobile($borrower->alt_mobile)) : '' }}</dd>
      <dt>{{ __('Occupation') }}</dt><dd>{{ $borrower->occupation ?: '—' }}</dd>
      <dt>{{ __('Monthly income') }}</dt><dd class="num">{{ $borrower->monthly_income !== null ? inr($borrower->monthly_income) : '—' }}</dd>
      <dt>{{ __('Monthly household expenses') }}</dt><dd class="num">{{ $borrower->monthly_expenses !== null ? inr($borrower->monthly_expenses) : '—' }}</dd>
      <dt>{{ __('Existing financial obligations') }}</dt><dd class="num">{{ $borrower->existing_obligations !== null ? inr($borrower->existing_obligations) : '—' }} {{ $borrower->existing_obligations_notes }}</dd>
      <dt>{{ __('Address') }}</dt><dd>{{ $a?->oneLine() }}@if($a?->landmark) · {{ __('Landmark') }}: {{ $a->landmark }}@endif @if($a?->full_address)<br>{{ $a->full_address }}@endif</dd>
      <dt>{{ __('Assigned staff') }}</dt><dd>{{ $borrower->staff?->name ?? '—' }}</dd>
      <dt>{{ __('Created') }}</dt><dd>{{ dmy_time($borrower->created_at) }} · {{ $borrower->creator?->name }}</dd>
    </dl>
    @if($tab === 'personal')
      <h3 class="card-title mt-6 mb-2">{{ __('Guarantors') }}</h3>
      @forelse($borrower->guarantors as $g)
        <div class="mb-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-navy-800"><b>{{ $g->name }}</b> ({{ $g->relationship }}) · {{ $u->can('borrowers.edit') ? $g->mobile : mask_mobile($g->mobile) }} · {{ $g->address }} · {{ __('Consent') }}: {{ $g->consent_given ? '✓ '.dmy($g->consent_at) : '✗' }}</div>
      @empty <p class="text-sm text-slate-500">{{ __('No guarantor.') }}</p> @endforelse
      @can('update', $borrower)
      <details class="mt-2"><summary class="cursor-pointer text-sm font-semibold text-emerald-700">+ {{ __('Add guarantor') }}</summary>
        <form method="POST" action="{{ route('borrowers.guarantors.store', $borrower) }}" class="mt-3 grid gap-3 sm:grid-cols-4">@csrf
          <x-field :label="__('Name')" name="name" required/><x-field :label="__('Relationship')" name="relationship"/><x-field :label="__('Mobile')" name="mobile"/><x-field :label="__('Address')" name="address"/>
          <label class="flex items-center gap-2 text-sm sm:col-span-3"><input type="checkbox" name="consent_given" value="1" required class="rounded"> {{ __('Guarantor consents to stand as guarantor and to storing these details.') }}</label>
          <button class="btn-primary">{{ __('Save') }}</button>
        </form></details>
      @endcan
      <h3 class="card-title mt-6 mb-2">{{ __('Consent records') }}</h3>
      @foreach($borrower->consents as $c)
        <div class="mb-2 rounded-xl bg-slate-50 p-3 text-xs dark:bg-navy-950"><div class="font-semibold">{{ dmy_time($c->given_at) }} · {{ $c->recorder?->name }} · {{ __('Retention') }}: {{ $c->retention_period }}</div><div class="mt-1">{{ __('Purpose') }}: {{ $c->purpose }}</div><div class="mt-1 text-slate-500">{{ $c->consent_text }}</div></div>
      @endforeach
      @can('update', $borrower)
      @if($borrower->photo_path === null || true)
      <form method="POST" action="{{ route('borrowers.photo.update', $borrower) }}" enctype="multipart/form-data" class="mt-6 flex flex-wrap items-end gap-2">@csrf
        <div><label class="label">{{ __('Update photograph') }}</label><input type="file" name="photo" accept="image/*" capture="user" class="input" required></div><button class="btn-secondary">{{ __('Upload') }}</button>
      </form>
      @endif
      @endcan
    @endif
  </div>
@endif

@if($tab === 'documents' && $canDocs)
  <div class="card card-pad">
    <div class="notice mb-4"><x-icon name="lock" class="size-4 shrink-0"/>{{ __('Documents are encrypted in private storage and opened only through this authorized screen. Every view is logged.') }}</div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>{{ __('Type') }}</th><th>{{ __('Number (masked)') }}</th><th>{{ __('File') }}</th><th>{{ __('Status') }}</th><th>{{ __('Uploaded') }}</th><th>{{ __('Retain until') }}</th><th></th></tr></thead>
      <tbody>
        @forelse($documents as $d)
          <tr>
            <td class="font-medium">{{ $d->typeLabel() }} @if($d->guarantor)<span class="text-xs text-slate-500">({{ __('Guarantor') }}: {{ $d->guarantor->name }})</span>@endif</td>
            <td class="num">{{ $d->id_number_masked ?? '—' }}</td>
            <td>@if($d->file_path)<a href="{{ route('documents.show', $d) }}" target="_blank" rel="noopener" class="btn-secondary btn-sm"><x-icon name="eye" class="size-4"/>{{ __('View') }}</a>@else — @endif</td>
            <td><x-status :status="$d->verification_status" :label="__(ucfirst($d->verification_status))"/></td>
            <td class="text-xs">{{ dmy($d->created_at) }} · {{ $d->uploader?->name }}</td>
            <td class="text-xs">{{ dmy($d->retention_until) }}</td>
            <td>@can('documents.upload')
              <form method="POST" action="{{ route('documents.verify', $d) }}" class="flex gap-1">@csrf @method('PATCH')
                <select name="verification_status" class="input py-1 text-xs"><option value="verified">{{ __('Verified') }}</option><option value="rejected">{{ __('Rejected') }}</option><option value="pending">{{ __('Pending') }}</option></select>
                <button class="btn-secondary btn-sm">✓</button></form>@endcan</td>
          </tr>
        @empty <tr><td colspan="7"><x-empty/></td></tr> @endforelse
      </tbody></table></div>
    @can('uploadDocuments', $borrower)
      <form method="POST" action="{{ route('documents.store', $borrower) }}" enctype="multipart/form-data" class="mt-5 grid gap-3 rounded-xl border border-slate-200 p-4 sm:grid-cols-4 dark:border-navy-800" x-data="{ t: 'voter_id' }">@csrf
        <div><label class="label">{{ __('Document type') }}</label><select name="document_type" class="input" x-model="t">@foreach(\App\Models\BorrowerDocument::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div x-show="t === 'aadhaar_masked'"><label class="label">{{ __('Aadhaar last 4 digits only') }}</label><input name="aadhaar_last4" maxlength="4" inputmode="numeric" class="input" x-bind:disabled="t !== 'aadhaar_masked'"></div>
        <div x-show="t !== 'aadhaar_masked'"><label class="label">{{ __('Document number') }}</label><input name="id_number" class="input" autocomplete="off" x-bind:disabled="t === 'aadhaar_masked'"></div>
        <div><label class="label">{{ __('File (JPG/PNG/PDF, max 5 MB)') }}</label><input type="file" name="file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input"></div>
        <div class="flex items-end"><button class="btn-primary w-full"><x-icon name="lock" class="size-4"/>{{ __('Upload securely') }}</button></div>
      </form>
    @endcan
  </div>
@endif

@if($tab === 'repayments')
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Receipt') }}</th><th>{{ __('Loan') }}</th><th class="text-right">{{ __('Amount') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Interest') }}</th><th>{{ __('Method') }}</th><th>{{ __('Collected by') }}</th><th></th></tr></thead>
    <tbody>@forelse($repayments as $r)
      <tr class="{{ $r->status !== 'posted' ? 'opacity-50' : '' }}"><td>{{ dmy($r->received_on) }}</td><td>{{ $r->receipt_number }} @if($r->status !== 'posted')<x-status status="reversed"/>@endif</td><td>{{ $r->loan->loan_number }}</td>
        <td class="num text-right font-semibold">{{ inr($r->amount) }}</td><td class="num text-right">{{ inr($r->principal_amount) }}</td><td class="num text-right">{{ inr($r->interest_amount) }}</td>
        <td class="text-xs">{{ $r->methodLabel() }}</td><td class="text-xs">{{ $r->collector?->name }}</td><td><a href="{{ route('repayments.receipt', $r) }}" class="btn-secondary btn-sm"><x-icon name="printer" class="size-4"/></a></td></tr>
    @empty <tr><td colspan="9"><x-empty/></td></tr> @endforelse</tbody>
  </table></div>
  {{ $repayments->links() }}
@endif

@if($tab === 'agreements')
  <div class="card card-pad">@forelse($agreements as $ag)
    <a href="{{ route('agreements.show', $ag) }}" class="flex items-center justify-between border-b border-slate-100 py-3 last:border-0 dark:border-navy-800"><div><b>{{ $ag->agreement_number }}</b> · {{ $ag->loan->loan_number }} · v{{ $ag->currentVersion?->version_no }}</div><x-status :status="$ag->status"/></a>
  @empty <x-empty :message="__('No agreements yet.')"/> @endforelse</div>
@endif

@if($tab === 'outstanding')
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Loan') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Principal') }}</th><th class="text-right">{{ __('Principal recovered') }}</th><th class="text-right">{{ __('Interest recovered') }}</th><th class="text-right">{{ __('Remaining principal') }}</th><th class="text-right">{{ __('Remaining interest') }}</th><th class="text-right">{{ __('Overdue') }}</th><th class="text-right">{{ __('Outstanding') }}</th></tr></thead>
    <tbody>@foreach($loans->filter->isRunning() as $loan) @php $s = $summaries[$loan->id]; @endphp
      <tr><td><a class="font-semibold text-emerald-700" href="{{ route('loans.show', $loan) }}">{{ $loan->loan_number }}</a></td><td><x-status :status="$loan->status"/></td>
        <td class="num text-right">{{ inr($loan->principal) }}</td><td class="num text-right">{{ inr($s['principal_recovered']) }}</td><td class="num text-right">{{ inr($s['interest_recovered']) }}</td>
        <td class="num text-right">{{ inr($s['remaining_principal']) }}</td><td class="num text-right">{{ inr($s['remaining_interest']) }}</td><td class="num text-right text-red-600">{{ inr($s['overdue_amount']) }}</td><td class="num text-right font-bold">{{ inr($s['outstanding']) }}</td></tr>
    @endforeach</tbody>
    <tfoot><tr><td colspan="5">{{ __('Total') }}</td><td class="num text-right">{{ inr($totals['principal']) }}</td><td class="num text-right">{{ inr($totals['interest']) }}</td><td class="num text-right text-red-600">{{ inr($totals['overdue']) }}</td><td class="num text-right">{{ inr($totals['outstanding']) }}</td></tr></tfoot>
  </table></div>
@endif

@if($tab === 'notes')
  <div class="card card-pad">
    <form method="POST" action="{{ route('borrowers.notes.store', $borrower) }}" class="mb-4 flex gap-2">@csrf<input name="body" required maxlength="2000" class="input" placeholder="{{ __('Add a note…') }}"><button class="btn-primary">{{ __('Add') }}</button></form>
    @forelse($notes as $n)<div class="border-b border-slate-100 py-2 text-sm last:border-0 dark:border-navy-800"><div>{{ $n->body }}</div><div class="text-xs text-slate-500">{{ $n->user?->name }} · {{ dmy_time($n->created_at) }}</div></div>
    @empty <x-empty :message="__('No notes yet.')"/> @endforelse
  </div>
@endif

@if($tab === 'timeline')
  <div class="card card-pad"><ol class="relative space-y-4 border-l border-slate-200 pl-5 dark:border-navy-800">
    @forelse($timeline as $t)
      <li><span class="absolute -left-1.5 mt-1.5 size-3 rounded-full {{ $t->category === 'financial' ? 'bg-emerald-500' : ($t->category === 'security' ? 'bg-red-500' : 'bg-slate-400') }}"></span>
        <div class="text-sm"><b>{{ $t->action }}</b> @if($t->reference)<span class="text-slate-500">{{ $t->reference }}</span>@endif</div>
        <div class="text-xs text-slate-500">{{ $t->user?->name ?? 'System' }} · {{ dmy_time($t->created_at) }} @if($t->reason)· {{ __('Reason') }}: {{ $t->reason }}@endif</div></li>
    @empty <x-empty/> @endforelse
  </ol></div>
@endif
</x-layouts.app>
