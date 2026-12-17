<div>
  @php
    $steps = [1 => ['Personal', 'व्यक्तिगत'], 2 => ['Address', 'पता'], 3 => ['Documents', 'दस्तावेज़'], 4 => ['Guarantor', 'गारंटर'], 5 => ['Review', 'जाँच']];
    $in = fn ($f) => 'input'.($errors->has($f) ? ' input-error' : '');
  @endphp
  {{-- Stepper --}}
  <ol class="mb-5 grid grid-cols-5 gap-1 text-center text-xs">
    @foreach($steps as $n => [$en, $hi])
      <li>
        <button type="button" wire:click="goTo({{ $n }})" class="flex w-full flex-col items-center gap-1 {{ $n < $step ? 'cursor-pointer' : 'cursor-default' }}">
          <span class="grid size-8 place-items-center rounded-full text-sm font-bold {{ $n < $step ? 'bg-emerald-600 text-white' : ($n === $step ? 'bg-navy-800 text-white ring-4 ring-navy-200 dark:ring-navy-700' : 'bg-slate-200 text-slate-500 dark:bg-navy-800') }}">{{ $n < $step ? '✓' : $n }}</span>
          <span class="hidden font-medium sm:block">{{ $hi }}</span><span class="hidden text-slate-500 sm:block">{{ $en }}</span>
        </button>
      </li>
    @endforeach
  </ol>

  <div class="card card-pad">
    {{-- STEP 1 --}}
    @if($step === 1)
      <h2 class="card-title mb-4">{{ __('Step 1 — Personal Information') }} <span class="text-sm font-normal text-slate-500">· व्यक्तिगत जानकारी</span></h2>
      <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label">{{ __('Full name') }} *</label><input wire:model.blur="full_name" class="{{ $in('full_name') }}" autocomplete="off">@error('full_name')<p class="error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-3 gap-2">
          <div><label class="label">{{ __('Relation') }}</label><select wire:model="relation_type" class="input"><option value="father">{{ __('Father') }}</option><option value="husband">{{ __('Husband') }}</option><option value="wife">{{ __('Wife') }}</option><option value="mother">{{ __('Mother') }}</option><option value="other">{{ __('Guardian') }}</option></select></div>
          <div class="col-span-2"><label class="label">{{ __("Father's / spouse's name") }} *</label><input wire:model.blur="relation_name" class="{{ $in('relation_name') }}">@error('relation_name')<p class="error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label class="label">{{ __('Date of birth') }}</label><input type="date" wire:model.blur="date_of_birth" class="{{ $in('date_of_birth') }}" max="{{ now()->subYears(18)->toDateString() }}">@error('date_of_birth')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('Gender') }}</label><select wire:model="gender" class="input"><option value="">—</option><option value="male">{{ __('Male') }}</option><option value="female">{{ __('Female') }}</option><option value="other">{{ __('Other') }}</option></select></div>
        <div><label class="label">{{ __('Mobile number') }} *</label><input wire:model.blur="mobile" inputmode="numeric" maxlength="10" class="{{ $in('mobile') }} num" placeholder="98XXXXXXXX">@error('mobile')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('Alternate mobile') }}</label><input wire:model.blur="alt_mobile" inputmode="numeric" maxlength="10" class="{{ $in('alt_mobile') }} num">@error('alt_mobile')<p class="error">{{ $message }}</p>@enderror</div>
        <div class="sm:col-span-2">
          <label class="label">{{ __('Borrower photograph') }}</label>
          <div class="flex items-center gap-3">
            @if($photo && method_exists($photo, 'isPreviewable') && $photo->isPreviewable())<img src="{{ $photo->temporaryUrl() }}" class="size-16 rounded-xl object-cover" alt="">@endif
            <input type="file" wire:model="photo" accept="image/*" capture="user" class="input">
          </div>
          <div wire:loading wire:target="photo" class="help">{{ __('Uploading…') }}</div>
          @error('photo')<p class="error">{{ $message }}</p>@enderror
          <p class="help">{{ __('Stored encrypted in private storage. Never public.') }}</p>
        </div>
        <div><label class="label">{{ __('Occupation') }}</label><input wire:model.blur="occupation" class="input" placeholder="{{ __('e.g. Farmer, Shopkeeper') }}"></div>
        <div><label class="label">{{ __('Assigned collection staff') }}</label><select wire:model="assigned_staff_id" class="input"><option value="">—</option>@foreach($staff as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('Monthly income (₹)') }}</label><input wire:model.blur="monthly_income" inputmode="decimal" class="{{ $in('monthly_income') }} num">@error('monthly_income')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('Monthly household expenses (₹)') }}</label><input wire:model.blur="monthly_expenses" inputmode="decimal" class="{{ $in('monthly_expenses') }} num">@error('monthly_expenses')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('Existing financial obligations (₹)') }}</label><input wire:model.blur="existing_obligations" inputmode="decimal" class="{{ $in('existing_obligations') }} num">@error('existing_obligations')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('Obligation details') }}</label><input wire:model.blur="existing_obligations_notes" class="input" placeholder="{{ __('e.g. SHG loan ₹10,000') }}"></div>
      </div>
      @if($warnings)<div class="notice mt-4"><x-icon name="warning" class="size-4 shrink-0"/><div>@foreach($warnings as $w)<div>{{ $w }}</div>@endforeach</div></div>@endif
    @endif

    {{-- STEP 2 --}}
    @if($step === 2)
      <h2 class="card-title mb-4">{{ __('Step 2 — Address') }} <span class="text-sm font-normal text-slate-500">· पता</span></h2>
      <datalist id="villages">@foreach(['Narkatiaganj', 'Bagaha', 'Bettiah', 'Ramnagar', 'Chanpatia', ...$villages] as $v)<option value="{{ $v }}">@endforeach</datalist>
      <div class="grid gap-4 sm:grid-cols-3">
        <div><label class="label">{{ __('Village') }} *</label><input wire:model.blur="village" list="villages" class="{{ $in('village') }}">@error('village')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('Panchayat') }}</label><input wire:model.blur="panchayat" class="input"></div>
        <div><label class="label">{{ __('Post office') }}</label><input wire:model.blur="post_office" class="input"></div>
        <div><label class="label">{{ __('Police station') }}</label><input wire:model.blur="police_station" class="input"></div>
        <div><label class="label">{{ __('Block') }}</label><input wire:model.blur="block" class="input"></div>
        <div><label class="label">{{ __('District') }} *</label><input wire:model.blur="district" class="{{ $in('district') }}">@error('district')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('State') }} *</label><input wire:model.blur="state" class="input"></div>
        <div><label class="label">{{ __('PIN code') }}</label><input wire:model.blur="pincode" inputmode="numeric" maxlength="6" class="{{ $in('pincode') }} num">@error('pincode')<p class="error">{{ $message }}</p>@enderror</div>
        <div><label class="label">{{ __('Landmark') }}</label><input wire:model.blur="landmark" class="input"></div>
        <div class="sm:col-span-3"><label class="label">{{ __('Complete address') }}</label><textarea wire:model.blur="full_address" rows="2" class="input"></textarea></div>
      </div>
    @endif

    {{-- STEP 3 --}}
    @if($step === 3)
      <h2 class="card-title mb-1">{{ __('Step 3 — Identity Documents') }} <span class="text-sm font-normal text-slate-500">· पहचान दस्तावेज़</span></h2>
      <div class="notice mb-4"><x-icon name="shield" class="size-4 shrink-0"/><div>{{ __('Aadhaar is NOT mandatory — any listed ID is acceptable. For Aadhaar, upload only a MASKED copy and enter only the last 4 digits. Full Aadhaar numbers and biometrics are never stored.') }}</div></div>
      <div class="space-y-3">
        @foreach($docs as $i => $d)
          <div class="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-12 dark:border-navy-800" wire:key="doc-{{ $i }}">
            <div class="sm:col-span-3"><label class="label">{{ __('Document type') }}</label><select wire:model.live="docs.{{ $i }}.document_type" class="input">@foreach($docTypes as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            @if($d['document_type'] === 'aadhaar_masked')
              <div class="sm:col-span-3"><label class="label">{{ __('Aadhaar last 4 digits only') }}</label><input wire:model.blur="docs.{{ $i }}.aadhaar_last4" maxlength="4" inputmode="numeric" class="{{ $in("docs.$i.aadhaar_last4") }} num" placeholder="1234">@error("docs.$i.aadhaar_last4")<p class="error">{{ $message }}</p>@enderror</div>
            @else
              <div class="sm:col-span-3"><label class="label">{{ __('Document number') }}</label><input wire:model.blur="docs.{{ $i }}.id_number" class="{{ $in("docs.$i.id_number") }}" autocomplete="off">@error("docs.$i.id_number")<p class="error">{{ $message }}</p>@enderror<p class="help">{{ __('Encrypted; only last 4 shown') }}</p></div>
            @endif
            <div class="sm:col-span-5"><label class="label">{{ __('File (JPG/PNG/PDF, max 5 MB)') }}</label><input type="file" wire:model="docFiles.{{ $i }}" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">@error("docFiles.$i")<p class="error">{{ $message }}</p>@enderror</div>
            <div class="flex items-end sm:col-span-1">@if(count($docs) > 1)<button type="button" wire:click="removeDoc({{ $i }})" class="btn-secondary btn-sm text-red-600"><x-icon name="trash" class="size-4"/></button>@endif</div>
          </div>
        @endforeach
        <button type="button" wire:click="addDoc" class="btn-secondary btn-sm"><x-icon name="plus" class="size-4"/>{{ __('Add another document') }}</button>
      </div>
      <div class="mt-5 rounded-xl border border-slate-200 p-4 dark:border-navy-800">
        <h3 class="mb-2 font-semibold">{{ __('Consent record') }} <span class="text-sm font-normal text-slate-500">· सहमति</span></h3>
        <p class="mb-3 rounded-lg bg-slate-50 p-3 text-sm dark:bg-navy-950">{{ \App\Livewire\BorrowerWizard::consentText() }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div><label class="label">{{ __('Collection purpose') }}</label><textarea wire:model.blur="purpose" rows="2" class="input"></textarea></div>
          <div><label class="label">{{ __('Retention period') }}</label><input wire:model.blur="retention" class="input"></div>
        </div>
        <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" wire:model="consent" class="mt-1 rounded"> <span>{{ __('The borrower has read / heard the consent text above and agrees.') }} <b>{{ __('उधारकर्ता ने सहमति दी है।') }}</b></span></label>
        @error('consent')<p class="error">{{ $message }}</p>@enderror
      </div>
    @endif

    {{-- STEP 4 --}}
    @if($step === 4)
      <h2 class="card-title mb-4">{{ __('Step 4 — Guarantor (optional)') }} <span class="text-sm font-normal text-slate-500">· गारंटर (वैकल्पिक)</span></h2>
      <label class="mb-4 flex items-center gap-2 font-medium"><input type="checkbox" wire:model.live="hasGuarantor" class="rounded"> {{ __('Add a guarantor') }}</label>
      @if($hasGuarantor)
        <div class="grid gap-4 sm:grid-cols-2">
          <div><label class="label">{{ __('Guarantor name') }} *</label><input wire:model.blur="g.name" class="{{ $in('g.name') }}">@error('g.name')<p class="error">{{ $message }}</p>@enderror</div>
          <div><label class="label">{{ __('Relationship') }}</label><input wire:model.blur="g.relationship" class="input"></div>
          <div><label class="label">{{ __('Mobile number') }}</label><input wire:model.blur="g.mobile" maxlength="10" inputmode="numeric" class="{{ $in('g.mobile') }} num">@error('g.mobile')<p class="error">{{ $message }}</p>@enderror</div>
          <div><label class="label">{{ __('Address') }}</label><input wire:model.blur="g.address" class="input"></div>
          <div><label class="label">{{ __('Optional ID number (not Aadhaar)') }}</label><input wire:model.blur="g.id_number" class="input"></div>
          <div><label class="label">{{ __('Optional ID document') }}</label><input type="file" wire:model="gFile" accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">@error('gFile')<p class="error">{{ $message }}</p>@enderror</div>
        </div>
        <label class="mt-4 flex items-start gap-2 text-sm"><input type="checkbox" wire:model="g.consent" class="mt-1 rounded"> {{ __('Guarantor consents to stand as guarantor and to storing these details.') }}</label>
        @error('g.consent')<p class="error">{{ $message }}</p>@enderror
        <label class="mt-2 flex items-start gap-2 text-sm"><input type="checkbox" wire:model="g.ack" class="mt-1 rounded"> {{ __('Guarantor signature acknowledgement will be captured on the loan agreement.') }}</label>
      @else
        <p class="text-sm text-slate-500">{{ __('No guarantor. You can add one later from the borrower profile.') }}</p>
      @endif
    @endif

    {{-- STEP 5 --}}
    @if($step === 5)
      <h2 class="card-title mb-4">{{ __('Step 5 — Review and Save') }} <span class="text-sm font-normal text-slate-500">· जाँच कर सेव करें</span></h2>
      @if($warnings)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-900/20 dark:text-amber-200">
          <div class="mb-1 flex items-center gap-1 font-semibold"><x-icon name="warning" class="size-4"/>{{ __('Possible duplicate borrower') }}</div>
          @foreach($warnings as $w)<div>• {{ $w }}</div>@endforeach
          <div class="mt-1 text-xs">{{ __('Check carefully before saving. You can still save if this is a different person.') }}</div>
        </div>
      @endif
      <div class="grid gap-4 md:grid-cols-2">
        <dl class="dl rounded-xl border border-slate-200 p-4 dark:border-navy-800">
          <dt>{{ __('Full name') }}</dt><dd>{{ $full_name }}</dd>
          <dt>{{ __('Relation') }}</dt><dd>{{ __(ucfirst($relation_type)) }}: {{ $relation_name }}</dd>
          <dt>{{ __('Mobile') }}</dt><dd class="num">{{ $mobile }} {{ $alt_mobile ? '/ '.$alt_mobile : '' }}</dd>
          <dt>{{ __('Date of birth') }}</dt><dd>{{ $date_of_birth ? dmy($date_of_birth) : '—' }}</dd>
          <dt>{{ __('Occupation') }}</dt><dd>{{ $occupation ?: '—' }}</dd>
          <dt>{{ __('Monthly income') }}</dt><dd class="num">{{ $monthly_income ? inr(\App\Support\Money::toPaise($monthly_income)) : '—' }}</dd>
          <dt>{{ __('Monthly household expenses') }}</dt><dd class="num">{{ $monthly_expenses ? inr(\App\Support\Money::toPaise($monthly_expenses)) : '—' }}</dd>
          <dt>{{ __('Existing financial obligations') }}</dt><dd class="num">{{ $existing_obligations ? inr(\App\Support\Money::toPaise($existing_obligations)) : '—' }}</dd>
        </dl>
        <dl class="dl rounded-xl border border-slate-200 p-4 dark:border-navy-800">
          <dt>{{ __('Address') }}</dt><dd>{{ collect([$village, $panchayat, $post_office ? 'PO '.$post_office : null, $police_station ? 'PS '.$police_station : null, $block, $district, $state, $pincode])->filter()->implode(', ') }}</dd>
          <dt>{{ __('Landmark') }}</dt><dd>{{ $landmark ?: '—' }}</dd>
          <dt>{{ __('Documents') }}</dt><dd>@foreach($docs as $i => $d){{ $docTypes[$d['document_type']] ?? '' }}{{ $d['document_type'] === 'aadhaar_masked' && $d['aadhaar_last4'] ? ' (XXXX '.$d['aadhaar_last4'].')' : '' }}{{ isset($docFiles[$i]) ? ' 📎' : '' }}@if(! $loop->last), @endif @endforeach</dd>
          <dt>{{ __('Consent') }}</dt><dd>{{ $consent ? __('Given') : __('No') }} · {{ $retention }}</dd>
          <dt>{{ __('Guarantor') }}</dt><dd>{{ $hasGuarantor ? $g['name'].' ('.$g['relationship'].')' : '—' }}</dd>
          <dt>{{ __('Borrower ID') }}</dt><dd>{{ __('Generated automatically (BOR-YYYY-NNNNN)') }}</dd>
        </dl>
      </div>
    @endif

    <div class="mt-6 flex items-center justify-between gap-2 border-t border-slate-100 pt-4 dark:border-navy-800">
      <button type="button" wire:click="back" class="btn-secondary" @disabled($step === 1)>← {{ __('Back') }}</button>
      <div wire:loading class="text-sm text-slate-500">{{ __('Please wait…') }}</div>
      @if($step < 5)
        <button type="button" wire:click="next" class="btn-navy" wire:loading.attr="disabled">{{ __('Next') }} →</button>
      @else
        <button type="button" wire:click="save" wire:loading.attr="disabled" class="btn-primary"><x-icon name="check" class="size-4"/>{{ __('Save borrower') }}</button>
      @endif
    </div>
  </div>
</div>
