@props(['status', 'label' => null])
@php
$map = [
  'completed' => 'green', 'paid' => 'green', 'posted' => 'green', 'signed' => 'green', 'approved' => 'green', 'verified' => 'green', 'matched' => 'green', 'active' => 'blue',
  'overdue' => 'red', 'written_off' => 'red', 'rejected' => 'red', 'failed' => 'red', 'reversed' => 'gray',
  'partially_paid' => 'purple', 'partial' => 'purple', 'restructured' => 'amber', 'pending' => 'amber', 'pending_review' => 'amber', 'draft' => 'slate',
  'agreement_pending' => 'orange', 'agreement_acknowledged' => 'blue', 'disbursed' => 'blue', 'cancelled' => 'gray', 'superseded' => 'gray',
  'upcoming' => 'blue', 'today' => 'orange', 'waived' => 'slate', 'difference_noted' => 'amber', 'adjusted' => 'blue', 'locked' => 'red', 'open' => 'green', 'running' => 'amber', 'pruned' => 'gray',
];
$color = $map[$status] ?? 'slate';
$text = $label ?? __(\App\Models\Loan::STATUSES[$status] ?? ucfirst(str_replace('_', ' ', (string) $status)));
@endphp
<span {{ $attributes->merge(['class' => 'badge-'.$color]) }}>{{ $text }}</span>
