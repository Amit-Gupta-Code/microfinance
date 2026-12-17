{{-- Rendered inside a <form x-data="confirmForm('...')">. Shows a complete preview before any financial entry. --}}
@props(['action' => null])
<div x-cloak x-show="open" x-transition.opacity class="fixed inset-0 z-[70] flex items-end justify-center bg-navy-950/60 p-0 sm:items-center sm:p-4" @keydown.escape.window="open=false">
  <div class="card w-full max-w-lg rounded-b-none p-5 sm:rounded-2xl" @click.outside="open=false">
    <div class="mb-3 flex items-center gap-2">
      <span class="grid size-9 place-items-center rounded-xl bg-amber-100 text-amber-700"><x-icon name="shield"/></span>
      <h3 class="text-lg font-bold" x-text="title"></h3>
    </div>
    <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-navy-800 dark:border-navy-800">
      <template x-for="r in rows" :key="r.label">
        <div class="flex justify-between gap-3 px-3 py-2"><dt class="text-slate-500" x-text="r.label"></dt><dd class="num text-right font-semibold" x-text="r.value"></dd></div>
      </template>
    </dl>
    <p class="notice mt-3"><x-icon name="info" class="size-4 shrink-0"/> <span>{{ __('This only RECORDS a transaction that already happened outside this app. No money will be transferred or collected.') }}<br><span class="text-xs opacity-80">{{ __('यह केवल रिकॉर्ड है — इस ऐप से कोई पैसा भेजा या लिया नहीं जाता।') }}</span></span></p>
    <div class="mt-4 flex justify-end gap-2">
      <button type="button" class="btn-secondary" @click="open=false">{{ __('Cancel') }}</button>
      <button type="button" class="btn-primary" @click="proceed()" :disabled="submitting">{{ $action ?? __('Confirm & Save') }}</button>
    </div>
  </div>
</div>
