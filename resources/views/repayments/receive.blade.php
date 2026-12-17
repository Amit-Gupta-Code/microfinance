<x-layouts.app :title="__('Receive Payment')">
  <x-page-header :title="__('पैसा प्राप्त करें') . ' · ' . __('Receive Payment')" :subtitle="__('Record a payment the borrower has already made in cash, UPI or bank transfer.')"/>
  <livewire:receive-payment :loan="$loanId" />
</x-layouts.app>
