<x-layouts.app :title="__('Edit loan')">
  <x-page-header :title="__('Edit loan').' — '.$loan->loan_number" :subtitle="__('Only possible before disbursement. A changed loan needs a fresh agreement and consent.')" :back="route('loans.show', $loan)"/>
  <livewire:loan-wizard :loan="$loan" />
</x-layouts.app>
