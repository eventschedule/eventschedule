<section>
    @include('profile.partials.heading')
    <p class="form-kit-lead">{{ __('messages.backup_description') }}</p>

    @include('profile.partials.notice', ['noticeDemo' => true])

    {{-- Export and Import are rows that open in place, where two tabs used to be. They are opened
         by this Vue app's own activeTab (an empty string is "neither"), not by the page's row
         script: this element is a Vue mount, and its markup is Vue's to change. --}}
    {{-- inert in demo mode: the dimmed look stops a mouse, and this stops a keyboard as well (the
         buttons in here are Vue's, so they are not switched off by the Save partial). --}}
    <div id="backup-app" class="event-subrows {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}" data-no-dirty @if (is_demo_mode()) inert @endif>
        <button type="button" class="event-subrow" data-tab="export" data-row-action="{{ __('messages.setup_guide_step_open') }}" :aria-expanded="activeTab === 'export' ? 'true' : 'false'" @click="activeTab = activeTab === 'export' ? '' : 'export'">
            <span class="event-row-title">{{ __('messages.backup_export') }}</span>
            <span class="event-row-summary" :class="{ 'is-empty': ! exportBusy }"><bdi v-if="exportBusy">{{ __('messages.settings_in_progress') }}</bdi><bdi v-else>{{ __('messages.backup_export_summary') }}</bdi></span>
            <svg class="event-row-chevron" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
        </button>

        {{-- Export Section --}}
        <div id="backup-tab-export" v-show="activeTab === 'export'" class="event-subrow-body">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                {{ __('messages.backup_export_description') }}
                @if (config('queue.default') !== 'sync' && \App\Services\Mail\InstallMail::sends())
                    {{ __('messages.backup_export_email_note') }}
                @endif
            </p>

            @if (config('app.hosted'))
            <div class="mt-3 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
                <div class="flex gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <p class="text-sm text-amber-700 dark:text-amber-300">{{ __('messages.backup_newsletter_exclusion_warning') }}</p>
                </div>
            </div>
            @endif

            <form class="mt-4 space-y-6" @submit.prevent="onExportSubmit">

                <div v-if="roles.length > 0">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('messages.backup_select_schedules') }}</label>
                    <div class="space-y-2">
                        <label v-for="role in roles" :key="role.id" class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="role_ids[]" :value="role.id" v-model="selectedRoleIds"
                                class="rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                            <span class="text-sm text-gray-700 dark:text-gray-300">@{{ role.name }} <span class="text-gray-400">(@{{ role.type_label }})</span></span>
                        </label>
                    </div>
                </div>

                <div class="mt-3">
                    <x-toggle name="include_images" id="include_images" :checked="false" :label="__('messages.backup_include_images')" :help="__('messages.backup_include_images_help')" />
                </div>

                <div class="flex items-center gap-4">
                    <x-brand-button type="submit" v-bind:disabled="exportProcessing || selectedRoleIds.length === 0">
                        {{ __('messages.backup_export') }}
                    </x-brand-button>
                </div>
            </form>

            {{-- Export Status --}}
            <div v-if="exportJob" class="mt-6">
                <div v-if="exportJob.status === 'pending' || exportJob.status === 'processing'" class="flex items-center gap-3 p-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-700 rounded-lg">
                    <svg class="animate-spin h-5 w-5 text-blue-500 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span class="text-sm text-blue-700 dark:text-blue-300">
                        {{ __('messages.backup_processing') }}
                        <span v-if="exportJob.progress">@{{ exportJob.progress.current_label }} (@{{ exportJob.progress.current }}/@{{ exportJob.progress.total }})</span>
                    </span>
                    <button type="button" @click="cancelJob('export')" class="ml-auto text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200">
                        {{ __('messages.cancel') }}
                    </button>
                </div>

                <div v-if="exportJob.status === 'completed' && exportJob.download_url" class="flex items-center gap-3 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 rounded-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-green-600 dark:text-green-400">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span class="text-sm text-green-700 dark:text-green-300">
                        {{ __('messages.backup_export_complete') }}
                        <a :href="exportJob.download_url" :download="'backup-' + new Date().toISOString().slice(0,10) + '.zip'" class="text-[var(--brand-blue)] hover:underline font-medium">{{ __('messages.backup_download_button') }}</a>
                        <span class="text-gray-500 dark:text-gray-400"> ({{ __('messages.backup_expires_in_7_days') }})</span>
                    </span>
                </div>

                <div v-if="exportJob.status === 'failed'" class="flex items-center gap-3 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 rounded-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-red-600 dark:text-red-400">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                    </svg>
                    <span class="text-sm text-red-700 dark:text-red-300">@{{ exportJob.error || exportFailedMessage }}</span>
                </div>
            </div>

            @if (! config('app.hosted'))
            <div class="mt-3 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg">
                <div class="flex gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <p class="text-sm text-amber-700 dark:text-amber-300">{{ __('messages.backup_pii_warning') }}</p>
                </div>
            </div>
            @endif
        </div>

        {{-- Import Section --}}
        <button type="button" class="event-subrow" data-tab="import" data-row-action="{{ __('messages.setup_guide_step_open') }}" :aria-expanded="activeTab === 'import' ? 'true' : 'false'" @click="activeTab = activeTab === 'import' ? '' : 'import'">
            <span class="event-row-title">{{ __('messages.backup_import') }}</span>
            <span class="event-row-summary" :class="{ 'is-empty': ! importBusy }"><bdi v-if="importBusy">{{ __('messages.settings_in_progress') }}</bdi><bdi v-else>{{ __('messages.backup_import_summary') }}</bdi></span>
            <svg class="event-row-chevron" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
        </button>
        <div id="backup-tab-import" v-show="activeTab === 'import'" class="event-subrow-body">
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('messages.backup_import_description') }}</p>

            @if (! config('app.hosted'))
            <div class="mt-3 p-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-700 rounded-lg">
                <div class="flex gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-blue-600 dark:text-blue-400 flex-shrink-0 mt-0.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                    </svg>
                    <p class="text-sm text-blue-700 dark:text-blue-300">{{ __('messages.backup_mysqldump_recommendation') }}</p>
                </div>
            </div>
            @endif

            <div class="mt-4 space-y-4">
                <div v-if="!importPreview">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('messages.backup_select_file') }}</label>
                    <input type="file" accept=".zip" @change="onFileSelected" ref="fileInput"
                        class="block w-full text-sm text-gray-500 dark:text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-gray-800 file:text-white hover:file:bg-gray-700 dark:file:bg-gray-200 dark:file:text-gray-800 dark:hover:file:bg-white file:cursor-pointer">

                    <div v-show="selectedFile" class="flex items-center gap-4 mt-4">
                        <x-brand-button @click="uploadFile" v-bind:disabled="!selectedFile || uploadProcessing">
                            {{ __('messages.backup_upload') }}
                        </x-brand-button>
                        <span v-if="uploadProcessing" class="text-sm text-gray-500 dark:text-gray-400">{{ __('messages.backup_uploading') }}...</span>
                    </div>

                    <div v-if="uploadError" class="mt-3 flex items-center gap-3 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 rounded-lg">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-red-600 dark:text-red-400">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                        </svg>
                        <span class="text-sm text-red-700 dark:text-red-300">@{{ uploadError }}</span>
                    </div>
                </div>

                {{-- Import Preview --}}
                <div v-if="importPreview" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-4">
                    <div class="flex items-start gap-2 mb-3">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                        <p class="text-sm text-amber-700 dark:text-amber-300">{{ __('messages.backup_import_preview_notice') }}</p>
                    </div>

                    <div class="space-y-3">
                        <label v-for="(schedule, index) in importPreview" :key="index" class="flex items-start gap-3 p-3 bg-white dark:bg-gray-800 rounded-lg cursor-pointer">
                            <input type="checkbox" :value="index" v-model="selectedImportIndices"
                                class="mt-1 rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                            <div>
                                <span class="text-sm font-medium text-gray-900 dark:text-gray-100">@{{ schedule.name }} <span class="text-gray-400">(@{{ schedule.type_label }})</span></span>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                    @{{ schedule.events }} {{ strtolower(__('messages.events')) }}
                                    &middot; @{{ schedule.tickets }} {{ strtolower(__('messages.tickets')) }}
                                    &middot; @{{ schedule.sales }} {{ strtolower(__('messages.sales')) }}
                                    <span v-if="schedule.date_range"> &middot; @{{ schedule.date_range }}</span>
                                </p>
                            </div>
                        </label>
                    </div>

                    <div class="flex items-center gap-4 mt-4">
                        {{-- Forward button last. --}}
                        <button type="button" @click="cancelImport" class="event-link event-link-quiet">
                            {{ __('messages.cancel') }}
                        </button>
                        <x-brand-button @click="startImport" v-bind:disabled="selectedImportIndices.length === 0 || importProcessing">
                            {{ __('messages.backup_start_import') }}
                        </x-brand-button>
                    </div>
                </div>

                {{-- Import Status --}}
                <div v-if="importJob">
                    <div v-if="importJob.status === 'pending' || importJob.status === 'processing'" class="flex items-center gap-3 p-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-700 rounded-lg">
                        <svg class="animate-spin h-5 w-5 text-blue-500 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="text-sm text-blue-700 dark:text-blue-300">
                            {{ __('messages.backup_processing') }}
                            <span v-if="importJob.progress">@{{ importJob.progress.current_label }} (@{{ importJob.progress.current }}/@{{ importJob.progress.total }})</span>
                        </span>
                        <button type="button" @click="cancelJob('import')" class="ml-auto text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200">
                            {{ __('messages.cancel') }}
                        </button>
                    </div>

                    <div v-if="importJob.status === 'completed'" class="p-3 rounded-lg" :class="importHasErrors ? 'bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700' : 'bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700'">
                        <div class="flex items-center gap-3">
                            <svg v-if="importHasErrors" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-amber-600 dark:text-amber-400">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                            </svg>
                            <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-green-600 dark:text-green-400">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="text-sm" :class="importHasErrors ? 'text-amber-700 dark:text-amber-300' : 'text-green-700 dark:text-green-300'">
                                @if (config('queue.default') !== 'sync' && \App\Services\Mail\InstallMail::sends())
                                    {{ __('messages.backup_import_complete') }}
                                @else
                                    {{ __('messages.backup_import_complete_sync') }}
                                @endif
                            </span>
                        </div>
                        <div v-if="importJob.report" class="mt-3 space-y-3">
                            <div v-for="(schedule, sIdx) in importJob.report" :key="sIdx" class="text-sm text-gray-700 dark:text-gray-300">
                                <p v-if="importJob.report.length > 1" class="font-medium text-gray-900 dark:text-gray-100 mb-1">@{{ schedule.name }}</p>
                                <div v-if="schedule.error" class="text-red-600 dark:text-red-400">@{{ schedule.error }}</div>
                                <div v-else class="space-y-1">
                                    <template v-for="entity in ['schedules', 'sub_schedules', 'events', 'tickets', 'sales', 'promo_codes', 'newsletters']" :key="entity">
                                        <div v-if="schedule[entity] && (schedule[entity].success > 0 || schedule[entity].failed > 0)" class="flex items-center gap-2">
                                            <span>@{{ formatEntityName(entity) }}:</span>
                                            <span class="text-green-700 dark:text-green-400">@{{ schedule[entity].success }} {{ strtolower(__('messages.backup_imported')) }}</span>
                                            <span v-if="schedule[entity].failed > 0" class="text-red-600 dark:text-red-400">@{{ schedule[entity].failed }} {{ strtolower(__('messages.failed')) }}</span>
                                        </div>
                                    </template>
                                    <div v-if="schedule.subdomain" class="mt-2">
                                        <a :href="scheduleBaseUrl.replace('__SUBDOMAIN__', schedule.subdomain)" class="text-[var(--brand-blue)] hover:underline text-sm font-medium">
                                            {{ __('messages.backup_view_schedule') }} &rarr;
                                        </a>
                                    </div>
                                    <div v-if="schedule.warnings && schedule.warnings.length > 0" class="mt-2 p-2 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded">
                                        <div v-for="(warning, wIdx) in schedule.warnings" :key="wIdx" class="flex items-center gap-2 text-amber-700 dark:text-amber-300 text-xs">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 flex-shrink-0">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                            </svg>
                                            <span>@{{ warning }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="importJob.status === 'failed'" class="flex items-center gap-3 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 rounded-lg">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-red-600 dark:text-red-400">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                        </svg>
                        <span class="text-sm text-red-700 dark:text-red-300">@{{ importJob.error || importFailedMessage }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>

@php
$roleData = $editorRoles->map(function($role) {
    return [
        'id' => $role->id,
        'name' => $role->name,
        'type_label' => \App\Services\Schedules\ScheduleTypeLabel::for($role->type),
        'checked' => true,
    ];
})->values();
@endphp

{{-- The tool's script is resources/js/pages/backup-restore.js, named on the request so layouts/app
     loads it ahead of app.js; what the server tells it is this island. The address the page was
     opened with is kept here, as the page is parsed: the settings page rewrites it before the tool
     mounts, and the tool opens the row it names. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/backup-restore.js']));
    $backupRestoreConfig = [
        'roles' => $roleData,
        'activeExportJobId' => $activeExportJobId ?? null,
        'activeImportJobId' => $activeImportJobId ?? null,
        'scheduleBaseUrl' => route('role.view_guest', ['subdomain' => '__SUBDOMAIN__']),
        'exportUrl' => route('backup.export'),
        'statusUrl' => route_path('backup.status', ['backupJob' => '__JOB__']),
        'uploadUrl' => route('backup.upload'),
        'confirmUrl' => route('backup.confirm'),
        'cancelUploadUrl' => route('backup.cancel_upload'),
        'cancelUrl' => route_path('backup.cancel', ['backupJob' => '__JOB__']),
        't' => [
            'exportFailed' => __('messages.backup_export_failed'),
            'importFailed' => __('messages.backup_import_failed'),
            'entities' => [
                'schedules' => __('messages.backup_entity_schedules'),
                'sub_schedules' => __('messages.backup_entity_sub_schedules'),
                'events' => __('messages.backup_entity_events'),
                'tickets' => __('messages.backup_entity_tickets'),
                'sales' => __('messages.backup_entity_sales'),
                'promo_codes' => __('messages.backup_entity_promo_codes'),
                'newsletters' => __('messages.backup_entity_newsletters'),
            ],
        ],
    ];
@endphp
<script {!! nonce_attr() !!}>
window.BackupRestoreConfig = @json($backupRestoreConfig);
window.BackupRestoreConfig.initialHash = window.location.hash;
</script>
