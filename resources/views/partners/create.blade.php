<x-layouts.app :title="__('Add partner')">
  <x-page-header :title="__('Add partner')" :back="route('partners.index')"/>
  <form method="POST" action="{{ route('partners.store') }}" class="card card-pad grid max-w-3xl gap-4 sm:grid-cols-2">@csrf
    <x-field :label="__('Name')" name="name" required/>
    <x-field :label="__('Type')" name="type" type="select" :placeholder="false" :options="['partner' => __('Partner'), 'owner' => __('Owner')]"/>
    <x-field :label="__('Mobile')" name="mobile" inputmode="numeric" maxlength="10"/>
    <x-field :label="__('Email')" name="email" type="email"/>
    <x-field :label="__('Linked login (optional)')" name="user_id" type="select" :options="$users" :help="__('Create the login first under Staff & Users if needed.')"/>
    <x-field :label="__('Joined on')" name="joined_on" type="date" :value="today()->toDateString()" required/>
    <x-field :label="__('Notes')" name="notes" type="textarea" rows="2" class="sm:col-span-2"/>
    <p class="help sm:col-span-2">{{ __('Capital and profit ledger accounts are created automatically. Record opening capital from the Capital page.') }}</p>
    <div class="sm:col-span-2 flex justify-end"><button class="btn-primary">{{ __('Save') }}</button></div>
  </form>
</x-layouts.app>
