<x-layouts.app :title="__('Backups')">
  <x-page-header :title="__('बैकअप') . ' · ' . __('Encrypted Backups')" :subtitle="__('AES-256 encrypted archives of the database and private documents. Stored outside the public folder.')">
    <form method="POST" action="{{ route('backups.store') }}" class="flex items-center gap-2">@csrf
      <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="include_files" value="1" checked class="rounded"> {{ __('Include documents') }}</label>
      <button class="btn-primary"><x-icon name="download" class="size-4"/>{{ __('Create backup now') }}</button></form>
  </x-page-header>
  @unless($keyConfigured)<div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('BACKUP_ENCRYPTION_KEY is not set in .env, so the key is derived from APP_KEY. Set a separate key and store it safely offline — without it backups cannot be restored.') }}</div>@endunless
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Created') }}</th><th>{{ __('File') }}</th><th>{{ __('Type') }}</th><th>{{ __('Size') }}</th><th>{{ __('Documents') }}</th><th>{{ __('Status') }}</th><th>SHA-256</th><th></th></tr></thead>
    <tbody>@forelse($backups as $b)
      <tr><td class="text-xs">{{ dmy_time($b->created_at) }}<div class="text-slate-500">{{ $b->creator?->name ?? 'Scheduler' }}</div></td><td class="text-xs">{{ $b->filename }}</td><td>{{ __(ucfirst($b->type)) }}</td><td class="num">{{ number_format($b->size / 1024, 1) }} KB</td>
        <td>{{ $b->includes_files ? '✓' : '—' }}</td><td><x-status :status="$b->status" :label="__(ucfirst($b->status))"/>@if($b->error)<div class="text-xs text-red-600">{{ $b->error }}</div>@endif</td>
        <td class="max-w-[10rem] truncate text-[10px] text-slate-400" title="{{ $b->sha256 }}">{{ $b->sha256 }}</td>
        <td>@if($b->status === 'completed')<a href="{{ route('backups.download', $b) }}" class="btn-secondary btn-sm"><x-icon name="download" class="size-4"/></a>@endif</td></tr>
    @empty <tr><td colspan="8"><x-empty :message="__('No backups yet.')"/></td></tr> @endforelse</tbody>
  </table></div>
  {{ $backups->links() }}
  <div class="card card-pad mt-4 text-sm">
    <h3 class="card-title mb-2">{{ __('Restore (command line only)') }}</h3>
    <p class="mb-2 text-slate-600">{{ __('Restoring replaces ALL current data. For safety it is only possible from the server command line, and a safety backup is taken first.') }}</p>
    <pre class="overflow-x-auto rounded-lg bg-navy-950 p-3 text-xs text-emerald-200">php artisan backup:restore storage/app/backups/FILE.afbk --inspect
php artisan backup:restore storage/app/backups/FILE.afbk</pre>
    <p class="mt-2 text-xs text-slate-500">{{ __('Backups are kept in') }} <code>{{ $directory }}</code> · {{ __('Last :n are kept automatically. Copy them regularly to a safe offline place.', ['n' => $keep]) }}</p>
  </div>
</x-layouts.app>
