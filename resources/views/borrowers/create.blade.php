<x-layouts.app :title="__('New Borrower')">
  <x-page-header :title="__('नया ग्राहक जोड़ें') . ' · ' . __('New Borrower')" :subtitle="__('Simple 5-step onboarding. Fields marked * are required.')" :back="route('borrowers.index')"/>
  <livewire:borrower-wizard />
</x-layouts.app>
