<x-layouts.app :title="$r->receipt_number">
  <x-page-header :title="__('Receipt').' '.$r->receipt_number" :back="route('loans.show', $loan)">
    <button onclick="window.print()" class="btn-secondary"><x-icon name="printer" class="size-4"/>{{ __('Print') }}</button>
    <a href="{{ route('repayments.receipt.pdf', $r) }}" target="_blank" class="btn-navy"><x-icon name="download" class="size-4"/>PDF</a>
    @if($r->proof_path)<a href="{{ route('repayments.proof', $r) }}" target="_blank" class="btn-secondary"><x-icon name="eye" class="size-4"/>{{ __('Proof') }}</a>@endif
    @if($loan->isRunning())@can('repayments.create')<a href="{{ route('payments.receive') }}" class="btn-primary"><x-icon name="plus" class="size-4"/>{{ __('Next payment') }}</a>@endcan @endif
  </x-page-header>
  <div class="card mx-auto max-w-2xl bg-white p-6 text-slate-900 print:shadow-none">
    @include('repayments.receipt-document')
  </div>
  @if($r->status === 'posted' && $r->journal_entry_id)
    @can('reverse', $r)
      <details class="no-print card card-pad mx-auto mt-4 max-w-2xl"><summary class="cursor-pointer font-semibold text-red-700">{{ __('Reverse this payment (wrong entry)') }}</summary>
        <form method="POST" action="{{ route('transactions.reverse', $r->journal_entry_id) }}" class="mt-3 flex gap-2" onsubmit="return confirm('{{ __('A reversing entry will be posted. The original stays in history. Continue?') }}')">@csrf
          <input name="reason" required minlength="5" class="input" placeholder="{{ __('Reason for reversal') }}"><button class="btn-danger">{{ __('Reverse') }}</button></form>
        <p class="help">{{ __('Previous transactions are never edited or deleted; a correcting entry is recorded instead.') }}</p>
      </details>
    @endcan
  @endif
</x-layouts.app>
