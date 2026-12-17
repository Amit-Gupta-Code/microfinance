<x-layouts.app :title="__('Add user')">
  <x-page-header :title="__('Add user')" :back="route('staff.index')"/>
  <form method="POST" action="{{ route('staff.store') }}" class="card card-pad grid max-w-3xl gap-4 sm:grid-cols-2">@csrf
    <x-field :label="__('Name')" name="name" required/>
    <x-field :label="__('Email (login)')" name="email" type="email" required autocomplete="off"/>
    <x-field :label="__('Mobile')" name="mobile" inputmode="numeric" maxlength="10"/>
    <x-field :label="__('Role')" name="role" type="select" :placeholder="false" value="staff" :options="['staff' => __('Collection staff'), 'partner' => __('Partner (read-only)'), 'owner' => __('Owner')]"/>
    <x-field :label="__('Password')" name="password" type="password" required autocomplete="new-password" :help="__('At least 10 characters with letters and numbers.')"/>
    <x-field :label="__('Confirm password')" name="password_confirmation" type="password" required autocomplete="new-password"/>
    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="create_cash_account" value="0"><input type="checkbox" name="create_cash_account" value="1" checked class="rounded"> {{ __('Create a "cash with staff" account for collection staff') }}</label>
    <div class="sm:col-span-2 flex justify-end"><button class="btn-primary">{{ __('Create user') }}</button></div>
  </form>
</x-layouts.app>
