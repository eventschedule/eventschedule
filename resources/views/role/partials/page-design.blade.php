{{-- The whole page's design: every one this install has (App\Services\GuestPages\PageDesign), each
     to be seen on the schedule's own page before anything is saved. --}}
@php $pageDesign = old('page_design', $role->guestPageSetting->page_design ?? 'classic'); @endphp
<fieldset class="mb-6" id="style-page-design">
    <legend class="block font-medium text-sm text-gray-700 dark:text-gray-300">{{ __('messages.page_design') }}</legend>
    <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
        <div class="event-pills">
        @foreach (\App\Services\GuestPages\PageDesign::choices() as $designKey => $designName)
        <label class="event-pill" for="page_design_{{ $designKey }}">
            <input type="radio" id="page_design_{{ $designKey }}" name="page_design" value="{{ $designKey }}" {{ $pageDesign === $designKey ? 'checked' : '' }} class="sr-only">
            <span>{{ $designName }}</span>
        </label>
        @endforeach
        </div>
        @if ($role->exists)
        @foreach (\Illuminate\Support\Arr::except(\App\Services\GuestPages\PageDesign::choices(), \App\Services\GuestPages\PageDesign::CLASSIC) as $designKey => $designName)
        <x-link href="{{ $role->getGuestUrl() }}?design={{ $designKey }}" target="_blank">{{ __('messages.preview') }}: {{ $designName }}</x-link>
        @endforeach
        @endif
    </div>
    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.page_design_help') }}</p>
    <x-input-error class="mt-2" :messages="$errors->get('page_design')" />
</fieldset>
