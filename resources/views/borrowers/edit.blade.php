<x-layouts.app :title="__('Edit borrower')">
  <x-page-header :title="__('Edit borrower').' — '.$borrower->borrower_code" :back="route('borrowers.show', $borrower)"/>
  @php $a = $borrower->address; @endphp
  <form method="POST" action="{{ route('borrowers.update', $borrower) }}" class="card card-pad space-y-6">
    @csrf @method('PUT')
    <div class="grid gap-4 sm:grid-cols-3">
      <x-field :label="__('Full name')" name="full_name" :value="$borrower->full_name" required/>
      <x-field :label="__('Relation')" name="relation_type" type="select" :value="$borrower->relation_type" :placeholder="false" :options="['father' => __('Father'), 'husband' => __('Husband'), 'wife' => __('Wife'), 'mother' => __('Mother'), 'other' => __('Guardian')]"/>
      <x-field :label="__('Father\'s / spouse\'s name')" name="relation_name" :value="$borrower->relation_name" required/>
      <x-field :label="__('Date of birth')" name="date_of_birth" type="date" :value="$borrower->date_of_birth?->toDateString()"/>
      <x-field :label="__('Gender')" name="gender" type="select" :value="$borrower->gender" :options="['male' => __('Male'), 'female' => __('Female'), 'other' => __('Other')]"/>
      <x-field :label="__('Mobile number')" name="mobile" :value="$borrower->mobile" required inputmode="numeric" maxlength="10"/>
      <x-field :label="__('Alternate mobile')" name="alt_mobile" :value="$borrower->alt_mobile" inputmode="numeric" maxlength="10"/>
      <x-field :label="__('Occupation')" name="occupation" :value="$borrower->occupation"/>
      <x-field :label="__('Assigned collection staff')" name="assigned_staff_id" type="select" :value="$borrower->assigned_staff_id" :options="$staff"/>
      <x-field :label="__('Monthly income (₹)')" name="monthly_income" :value="\App\Support\Money::toRupeesString($borrower->monthly_income)"/>
      <x-field :label="__('Monthly household expenses (₹)')" name="monthly_expenses" :value="\App\Support\Money::toRupeesString($borrower->monthly_expenses)"/>
      <x-field :label="__('Existing financial obligations (₹)')" name="existing_obligations" :value="\App\Support\Money::toRupeesString($borrower->existing_obligations)"/>
      <x-field :label="__('Obligation details')" name="existing_obligations_notes" :value="$borrower->existing_obligations_notes" class="sm:col-span-3"/>
    </div>
    <h3 class="card-title">{{ __('Address') }}</h3>
    <div class="grid gap-4 sm:grid-cols-3">
      @foreach(['village' => 'Village', 'panchayat' => 'Panchayat', 'post_office' => 'Post office', 'police_station' => 'Police station', 'block' => 'Block', 'district' => 'District', 'state' => 'State', 'pincode' => 'PIN code', 'landmark' => 'Landmark'] as $k => $l)
        <x-field :label="__($l)" :name="$k" :value="$a?->{$k} ?? ($k === 'state' ? 'Bihar' : null)" :required="in_array($k, ['village', 'district', 'state'])"/>
      @endforeach
      <x-field :label="__('Complete address')" name="full_address" type="textarea" :value="$a?->full_address" class="sm:col-span-3" rows="2"/>
    </div>
    <x-field :label="__('Notes')" name="notes" type="textarea" :value="$borrower->notes" rows="2"/>
    <x-field :label="__('Reason for change (recorded in history)')" name="change_reason"/>
    <div class="flex justify-end gap-2"><a href="{{ route('borrowers.show', $borrower) }}" class="btn-secondary">{{ __('Cancel') }}</a><button class="btn-primary">{{ __('Save changes') }}</button></div>
  </form>
</x-layouts.app>
