<x-app-admin-layout>

    @include('admin.partials._navigation', ['active' => 'app-update'])

    {{-- Selfhost only (the nexus deploys from git and answers 404 here). The panel is the one
         Settings > App Update has. --}}
    <div class="page-head">
        <p class="page-lead">{{ __('messages.admin_app_update_lead') }}</p>
    </div>

    <div class="page-shell page-stack">
        <x-page-card :title="__('messages.app_update')">
            @include('partials.app-update-panel', ['from' => 'admin'])
        </x-page-card>
    </div>

</x-app-admin-layout>
