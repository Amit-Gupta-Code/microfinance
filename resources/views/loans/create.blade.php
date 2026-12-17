<x-layouts.app :title="__('New Loan')">
  <x-page-header :title="__('नया लोन दें') . ' · ' . __('New Loan')" :subtitle="__('Creates a loan record with a schedule. No money moves here.')" :back="route('loans.index')"/>
  <livewire:loan-wizard :borrower="$borrower" />
</x-layouts.app>
