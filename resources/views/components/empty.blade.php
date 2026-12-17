@props(['message' => null, 'icon' => 'info'])
<div class="flex flex-col items-center justify-center gap-2 px-4 py-10 text-center text-slate-500">
  <x-icon :name="$icon" class="size-8 text-slate-300"/>
  <p class="text-sm">{{ $message ?? __('No records found.') }}</p>
  {{ $slot }}
</div>
