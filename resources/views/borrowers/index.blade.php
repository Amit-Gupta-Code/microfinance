<x-layouts.app :title="__('Borrowers')">
  <x-page-header :title="__('Borrowers')" :subtitle="__('Search by borrower ID, name, mobile number, village, district or loan number')">
    @can('borrowers.create')<a href="{{ route('borrowers.create') }}" class="btn-primary"><x-icon name="user-plus" class="size-4"/>{{ __('नया ग्राहक जोड़ें') }}</a>@endcan
  </x-page-header>
  <form class="card mb-4 grid gap-3 p-3 sm:grid-cols-6">
    <input name="q" value="{{ request('q') }}" class="input sm:col-span-2" placeholder="{{ __('Search…') }}">
    <select name="village" class="input"><option value="">{{ __('All villages') }}</option>@foreach($villages as $v)<option @selected(request('village') === $v)>{{ $v }}</option>@endforeach</select>
    <select name="district" class="input"><option value="">{{ __('All districts') }}</option>@foreach($districts as $v)<option @selected(request('district') === $v)>{{ $v }}</option>@endforeach</select>
    <select name="filter" class="input"><option value="">{{ __('All borrowers') }}</option><option value="active" @selected(request('filter') === 'active')>{{ __('With running loans') }}</option></select>
    <div class="flex gap-2"><select name="sort" class="input"><option value="latest">{{ __('Newest') }}</option><option value="name" @selected(request('sort') === 'name')>{{ __('Name') }}</option><option value="code" @selected(request('sort') === 'code')>{{ __('Borrower ID') }}</option></select><button class="btn-navy"><x-icon name="search" class="size-4"/></button></div>
  </form>

  <div class="table-wrap hidden md:block">
    <table class="table">
      <thead><tr><th>{{ __('Borrower') }}</th><th>{{ __('Mobile') }}</th><th>{{ __('Village') }}</th><th>{{ __('Loans') }}</th><th class="text-right">{{ __('Outstanding') }}</th><th>{{ __('KYC') }}</th><th>{{ __('Staff') }}</th></tr></thead>
      <tbody>
        @forelse($borrowers as $b)
          <tr class="cursor-pointer" onclick="location.href='{{ route('borrowers.show', $b) }}'">
            <td><div class="flex items-center gap-3">
              @if($b->photo_path)<img src="{{ route('borrowers.photo', $b) }}" class="size-9 rounded-full object-cover" alt="" loading="lazy">@else<span class="grid size-9 place-items-center rounded-full bg-navy-100 text-xs font-bold text-navy-700">{{ $b->initials() }}</span>@endif
              <div><div class="font-semibold text-slate-900 dark:text-white">{{ $b->full_name }}</div><div class="text-xs text-slate-500">{{ $b->borrower_code }} · {{ $b->relationLabel() }}: {{ $b->relation_name }}</div></div></div></td>
            <td class="num">{{ auth()->user()->can('borrowers.edit') ? $b->mobile : mask_mobile($b->mobile) }}</td>
            <td>{{ $b->address?->village }}<div class="text-xs text-slate-500">{{ $b->address?->district }}</div></td>
            <td>{{ $b->loans_count }}</td>
            <td class="num text-right font-semibold">{{ inr((int) ($outstanding[$b->id] ?? 0)) }}</td>
            <td><x-status :status="$b->kyc_status === 'verified' ? 'verified' : 'pending'" :label="__($b->kyc_status === 'verified' ? 'Verified' : 'Pending')"/></td>
            <td class="text-xs">{{ $b->staff?->name ?? '—' }}</td>
          </tr>
        @empty <tr><td colspan="7"><x-empty/></td></tr> @endforelse
      </tbody>
    </table>
  </div>
  <div class="space-y-2 md:hidden">
    @forelse($borrowers as $b)
      <a href="{{ route('borrowers.show', $b) }}" class="card flex items-center gap-3 p-3">
        @if($b->photo_path)<img src="{{ route('borrowers.photo', $b) }}" class="size-11 rounded-full object-cover" alt="" loading="lazy">@else<span class="grid size-11 place-items-center rounded-full bg-navy-100 text-sm font-bold text-navy-700">{{ $b->initials() }}</span>@endif
        <div class="min-w-0 flex-1"><div class="truncate font-semibold">{{ $b->full_name }}</div><div class="text-xs text-slate-500">{{ $b->borrower_code }} · {{ $b->address?->village }}</div></div>
        <div class="num text-right text-sm font-bold">{{ inr((int) ($outstanding[$b->id] ?? 0), false) }}</div>
      </a>
    @empty <x-empty/> @endforelse
  </div>
  {{ $borrowers->links() }}
</x-layouts.app>
