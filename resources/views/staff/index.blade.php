<x-layouts.app :title="__('Staff & Users')">
  <x-page-header :title="__('स्टाफ') . ' · ' . __('Staff & Users')" :subtitle="__('Public registration is disabled. Only the owner creates logins.')">
    <a href="{{ route('staff.create') }}" class="btn-primary"><x-icon name="user-plus" class="size-4"/>{{ __('Add user') }}</a>
  </x-page-header>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Role') }}</th><th>{{ __('Mobile') }}</th><th>{{ __('Assigned loans') }}</th><th>{{ __('Cash in hand') }}</th><th>{{ __('2FA') }}</th><th>{{ __('Last login') }}</th><th>{{ __('Sessions') }}</th><th></th></tr></thead>
    <tbody>@foreach($users as $u)
      <tr class="{{ $u->is_active ? '' : 'opacity-50' }}"><td class="font-semibold">{{ $u->name }}<div class="text-xs font-normal text-slate-500">{{ $u->email }}</div></td>
        <td><span class="{{ $u->hasRole('owner') ? 'badge-navy' : ($u->hasRole('partner') ? 'badge-blue' : 'badge-slate') }}">{{ $u->roleLabel() }}</span> @unless($u->is_active)<span class="badge-gray">{{ __('Inactive') }}</span>@endunless</td>
        <td class="num">{{ $u->mobile }}</td><td>{{ $u->assigned_loans_count }}</td><td class="num">{{ $u->cashAccount ? inr($u->cashAccount->balance()) : '—' }}</td>
        <td>{{ $u->two_factor_confirmed_at ? '✓' : '—' }}</td><td class="text-xs">{{ dmy_time($u->last_login_at) }}<div class="text-slate-500">{{ $u->last_login_ip }}</div></td>
        <td class="text-xs">{{ $sessions[$u->id]->c ?? 0 }}</td>
        <td><a href="{{ route('staff.edit', $u) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="size-4"/></a></td></tr>
    @endforeach</tbody>
  </table></div>
  <div class="mt-4 grid gap-3 text-sm md:grid-cols-3">
    <div class="card p-3"><b>{{ __('Owner') }}</b><p class="text-xs text-slate-500">{{ __('Full access, including settings, backups and reversals.') }}</p></div>
    <div class="card p-3"><b>{{ __('Partner') }}</b><p class="text-xs text-slate-500">{{ __('Read-only by default. Cannot see identity documents or download backups.') }}</p></div>
    <div class="card p-3"><b>{{ __('Collection staff') }}</b><p class="text-xs text-slate-500">{{ __('Sees assigned borrowers only, records collections. Cannot see profit or capital, cannot change past transactions.') }}</p></div>
  </div>
</x-layouts.app>
