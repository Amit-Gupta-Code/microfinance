<x-layouts.app :title="$entry->entry_number">
  <x-page-header :title="$entry->entry_number" :subtitle="$entry->typeLabel().' · '.dmy($entry->entry_date)" :back="route('transactions.index')"/>
  <div class="grid gap-4 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
      <div class="card card-pad">
        <div class="mb-3 flex flex-wrap items-center gap-2"><x-status :status="$entry->status"/>@if($entry->reversalOf)<span class="badge-gray">{{ __('Reverses') }} <a href="{{ route('transactions.show', $entry->reversalOf) }}" class="underline">{{ $entry->reversalOf->entry_number }}</a></span>@endif
          @if($entry->reversedBy)<span class="badge-red">{{ __('Reversed by') }} <a href="{{ route('transactions.show', $entry->reversedBy) }}" class="underline">{{ $entry->reversedBy->entry_number }}</a></span>@endif</div>
        <p class="mb-3">{{ $entry->description }}</p>
        <table class="table">
          <thead><tr><th>{{ __('Account') }}</th><th>{{ __('Memo') }}</th><th class="text-right">{{ __('Debit') }}</th><th class="text-right">{{ __('Credit') }}</th></tr></thead>
          <tbody>@foreach($entry->lines as $l)<tr><td><span class="text-xs text-slate-500">{{ $l->account->code }}</span> {{ $l->account->displayName() }}</td><td class="text-xs">{{ $l->memo }}</td><td class="num text-right">{{ $l->debit ? inr($l->debit) : '' }}</td><td class="num text-right">{{ $l->credit ? inr($l->credit) : '' }}</td></tr>@endforeach</tbody>
          <tfoot><tr><td colspan="2">{{ __('Total') }}</td><td class="num text-right">{{ inr($entry->lines->sum('debit')) }}</td><td class="num text-right">{{ inr($entry->lines->sum('credit')) }}</td></tr></tfoot>
        </table>
      </div>
      @if($reversible)
        @can('transactions.reverse')
          <form method="POST" action="{{ route('transactions.reverse', $entry) }}" class="card card-pad space-y-3 border-red-200" onsubmit="return confirm('{{ __('Post a reversing entry? The original stays in history and related records (installments, loan status, balances) are restored.') }}')">@csrf
            <h3 class="card-title text-red-700">{{ __('Reverse this entry') }}</h3>
            <x-field :label="__('Reason (required)')" name="reason" required minlength="5"/>
            <button class="btn-danger">{{ __('Post reversal') }}</button>
            <p class="help">{{ __('Transactions are never edited or deleted. A reversal is blocked if it would make cash negative or break dependent records (reverse later payments first).') }}</p>
          </form>
        @endcan
      @endif
    </div>
    <div class="card card-pad"><dl class="dl">
      <dt>{{ __('Type') }}</dt><dd>{{ $entry->typeLabel() }}</dd>
      <dt>{{ __('Date') }}</dt><dd>{{ dmy($entry->entry_date) }}</dd>
      <dt>{{ __('Amount') }}</dt><dd class="num">{{ inr($entry->total_amount) }}</dd>
      <dt>{{ __('Created by') }}</dt><dd>{{ $entry->creator?->name ?? 'System' }}</dd>
      <dt>{{ __('Posted at') }}</dt><dd>{{ dmy_time($entry->posted_at ?? $entry->created_at) }}</dd>
      @if($entry->reversal_reason)<dt>{{ __('Reversal reason') }}</dt><dd>{{ $entry->reversal_reason }}</dd>@endif
      @if($entry->loan_id)<dt>{{ __('Loan') }}</dt><dd><a href="{{ route('loans.show', $entry->loan_id) }}" class="text-emerald-700">{{ __('Open loan') }}</a></dd>@endif
      @if($entry->borrower_id)<dt>{{ __('Borrower') }}</dt><dd><a href="{{ route('borrowers.show', $entry->borrower_id) }}" class="text-emerald-700">{{ __('Open borrower') }}</a></dd>@endif
      @if($entry->source_type === \App\Models\Repayment::class && $entry->source)<dt>{{ __('Receipt') }}</dt><dd><a href="{{ route('repayments.receipt', $entry->source) }}" class="text-emerald-700">{{ $entry->source->receipt_number }}</a></dd>@endif
    </dl></div>
  </div>
</x-layouts.app>
