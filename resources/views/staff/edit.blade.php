<x-layouts.app :title="$user->name">
  <x-page-header :title="__('Edit user').' — '.$user->name" :back="route('staff.index')"/>
  <div class="grid gap-4 lg:grid-cols-3">
    <form method="POST" action="{{ route('staff.update', $user) }}" class="card card-pad grid gap-4 sm:grid-cols-2 lg:col-span-2">@csrf @method('PUT')
      <x-field :label="__('Name')" name="name" :value="$user->name" required/>
      <x-field :label="__('Email (login)')" name="email" type="email" :value="$user->email" required/>
      <x-field :label="__('Mobile')" name="mobile" :value="$user->mobile"/>
      <x-field :label="__('Role')" name="role" type="select" :placeholder="false" :value="$user->getRoleNames()->first()" :options="['staff' => __('Collection staff'), 'partner' => __('Partner (read-only)'), 'owner' => __('Owner')]"/>
      <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($user->is_active) class="rounded"> {{ __('Active (can log in)') }}</label>
      <div class="sm:col-span-2 flex justify-end"><button class="btn-primary">{{ __('Save') }}</button></div>
    </form>
    <div class="space-y-4">
      <form method="POST" action="{{ route('staff.password', $user) }}" class="card card-pad space-y-3">@csrf
        <h3 class="card-title">{{ __('Set new password') }}</h3>
        <x-field :label="__('New password')" name="password" type="password" required autocomplete="new-password"/>
        <x-field :label="__('Confirm password')" name="password_confirmation" type="password" required autocomplete="new-password"/>
        <button class="btn-secondary w-full">{{ __('Change password') }}</button>
      </form>
      <form method="POST" action="{{ route('staff.sessions', $user) }}" class="card card-pad">@csrf<button class="btn-secondary w-full">{{ __('Log out all sessions of this user') }}</button></form>
      <div class="card card-pad"><h3 class="card-title mb-2">{{ __('Permissions') }}</h3><div class="flex flex-wrap gap-1">@foreach($permissions as $p)<span class="badge-slate">{{ $p }}</span>@endforeach</div></div>
    </div>
  </div>
</x-layouts.app>
