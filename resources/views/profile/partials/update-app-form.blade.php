<section>
    @include('profile.partials.heading')
    <p class="form-kit-lead">{{ __('messages.app_update_help') }}</p>

    {{-- The panel Admin > System > App Update has. --}}
    @include('partials.app-update-panel', ['from' => 'settings'])
</section>
