<x-layouts.app :title="__('Notifications')">
  <x-page-header :title="__('Notifications')"><form method="POST" action="{{ route('notifications.read') }}">@csrf<button class="btn-secondary">{{ __('Mark all as read') }}</button></form></x-page-header>
  <div class="card divide-y divide-slate-100 dark:divide-navy-800">
    @forelse($notifications as $n)
      <a href="{{ $n->data['url'] ?? '#' }}" class="block p-4 {{ $n->read_at ? '' : 'bg-emerald-50/50 dark:bg-emerald-900/10' }}"><div class="font-medium">{{ $n->data['title'] ?? __('Notification') }}</div><div class="text-sm text-slate-600 dark:text-slate-300">{{ $n->data['message'] ?? '' }}</div><div class="text-xs text-slate-500">{{ dmy_time($n->created_at) }}</div></a>
    @empty <x-empty :message="__('No notifications.')"/> @endforelse
  </div>
  {{ $notifications->links() }}
</x-layouts.app>
