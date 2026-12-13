<script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>

<style {!! nonce_attr() !!}>
    #event-import-app {
        visibility: hidden;
    }
    
    #event-import-app.loaded {
        visibility: visible;
    }

    /* Custom time picker dropdown */
    .time-dropdown-import {
        display: none;
        position: absolute;
        z-index: 50;
        width: 100%;
        max-height: 200px;
        overflow-y: auto;
        background: linear-gradient(to bottom, #ffffff, #fafafa);
        border: 1px solid rgba(0, 0, 0, 0.08);
        border-radius: 0.5rem;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        margin-top: 2px;
    }
    .dark .time-dropdown-import {
        background: linear-gradient(to bottom, rgb(var(--ap-border)), rgb(var(--ap-rail-active)));
        border-color: rgba(255, 255, 255, 0.06);
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
    }
    .time-dropdown-import.open {
        display: block;
    }
    .time-dropdown-item-import {
        padding: 6px 12px;
        cursor: pointer;
        font-size: 0.875rem;
        color: #111827;
        transition: all 0.15s ease;
    }
    .dark .time-dropdown-item-import {
        color: rgb(var(--ap-ink-2));
    }
    .time-dropdown-item-import:hover,
    .time-dropdown-item-import.highlighted {
        background: linear-gradient(to bottom, #f3f4f6, #eef0f3);
        color: #111827;
    }
    .dark .time-dropdown-item-import:hover,
    .dark .time-dropdown-item-import.highlighted {
        background: linear-gradient(to bottom, rgb(var(--ap-border-strong)), #383838);
        color: #fff;
    }
    .time-input-wrapper {
        position: relative;
    }
</style>

@php
    // The guest submission form shares this view. Everything about links is the editor's alone:
    // a signed-out visitor must never be able to make the server fetch an address.
    $isGuestPage = isset($isGuest) && $isGuest;
    $hasAi = \App\Services\Imports\ImportOptions::aiAvailable();
    // An editor on an install with no AI key still gets the box: a calendar link, or a page that
    // publishes its own event data, needs no model.
    $linksOnly = ! $hasAi && ! $isGuestPage;
    // Google Calendar as a place to bring events in from. The owner's alone: a schedule's Google
    // connection is its owner's. Absent where Google is not set up, and in the demo. The band on
    // the first-event form asks the same (App\Services\Imports\ImportOptions), so its tile always lands here.
    $googleSource = ! $isGuestPage && \App\Services\Imports\ImportOptions::googleAvailable($role, auth()->user());
    $googleConnectUrl = $googleSource
        ? route('google.calendar.redirect', ['from' => 'import', 'subdomain' => $role->subdomain])
        : null;
@endphp
@if (! $hasAi && $isGuestPage)
<div class="ap-card p-4 sm:p-8 shadow-md rounded-lg">
    <div class="max-w-3xl mx-auto">
        <x-gemini-setup-guide />
    </div>
</div>
@else
{{-- The page's script is a Vite module (resources/js/pages/event-import.js) that must run ahead of
     resources/js/app.js: layouts/app lists it before that entry, read off the request. It starts
     the descriptions' Markdown editors, so a guest's page asks its layout for the bundle that has
     them (`page_editors`). --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/event-import.js']));
    request()->attributes->set('page_editors', true);
@endphp
<form method="post"
    action="{{ isset($isGuest) && $isGuest ? route('event.guest_import.store', ['subdomain' => $role->subdomain]) : route('event.import', ['subdomain' => $role->subdomain]) }}"
    enctype="multipart/form-data"
    id="event-import-app">

    @csrf

    {{-- Guests only: this page is shared with the authenticated event.import flow, whose
         payload must stay unchanged. The submit builds its JSON body by hand, so the value
         is bound into Vue and sent explicitly rather than picked up from the form. --}}
    @if (isset($isGuest) && $isGuest)
    <x-honeypot vmodel="honeypot" />
    @endif

        @php $use24hr = get_use_24_hour_time($role ?? null); @endphp

        @if (isset($isGuest) && $isGuest)
        {{-- Sent, and waiting for the schedule. The server's own sentence (it names the schedule, so
             it arrives as data and is written with v-text, never compiled as a template). The form
             below it is cleared for the next event, which is the "submit another". --}}
        <div v-if="guestSent" v-cloak class="ap-card p-6 sm:p-10 shadow-md rounded-xl mb-4 text-center" role="status">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-green-100 dark:bg-green-900/40">
                <svg class="h-7 w-7 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <p class="max-w-xl mx-auto text-base text-gray-700 dark:text-gray-300" v-text="guestSent.message"></p>
            <div class="mt-6 flex flex-col sm:flex-row items-center justify-center gap-3">
                <a :href="guestSent.schedule_url" class="px-4 py-3 text-base font-semibold rounded-lg bg-gray-200 dark:bg-gray-700 text-gray-900 dark:text-gray-100 hover:bg-gray-300 dark:hover:bg-gray-600 transition-all duration-200">{{ __('messages.view_schedule') }}</a>
            </div>
        </div>
        @endif

        <div v-if="!preview || !preview.parsed || preview.parsed.length === 0">
            <div class="ap-card p-4 sm:p-8 shadow-md rounded-lg">
            <div class="max-w-3xl mx-auto">
                <!-- Centered single column layout -->
                <div class="flex justify-center">
                    <div class="w-full max-w-2xl md:max-w-xl lg:max-w-2xl">
                        <!-- Status header for guest users (curators that do NOT require an account) -->
                        @if (isset($isGuest) && $isGuest && ! auth()->check())
                        <div class="gk-note mb-4">
                            <p class="gk-note-body">
                                {!! __('messages.create_account_link', ['link' => '<a href="' . app_url('/sign_up') . '" class="font-medium underline hover:no-underline">' . __('messages.create_an_account') . '</a>']) !!}
                                <span class="text-sm text-gray-400 dark:text-gray-500 mx-1">|</span> <a href="{{ marketing_url('/why-create-account') }}{{ request()->has('lang') && is_valid_language_code(request()->get('lang')) ? '?lang=' . request()->get('lang') : '' }}" target="_blank" class="font-medium underline hover:no-underline">{{ __('messages.why_create_account_learn_more') }} <svg class="inline-block w-3 h-3 ml-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg></a>
                            </p>
                        </div>
                        @endif

                        {{-- Art. 13: what is pasted or dropped here goes to the AI provider. --}}
                        {{-- An editor's notice also covers a pasted link. With no AI on this install
                             nothing here reaches an AI service, so there is nothing to disclose. --}}
                        @if ($isGuestPage)
                        <p class="mb-2 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.ai_processing_notice') }}</p>
                        @elseif (! $linksOnly)
                        <p v-show="source !== 'google'" class="mb-2 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.ai_processing_notice_links') }}</p>
                        @endif

                        @if ($googleSource)
                        {{-- Google Calendar, in place of the box: connect, choose a calendar, then the
                             same list any other source ends in. Nothing here is read by an AI service. --}}
                        <div v-if="source === 'google'" v-cloak>
                            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                                <h3 class="flex items-center gap-2 text-base font-semibold text-gray-900 dark:text-gray-100">
                                    <svg class="h-5 w-5 flex-shrink-0" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                                </svg>
                                    {{ __('messages.import_source_google') }}
                                </h3>
                                <button type="button" @click="closeGoogle" :disabled="isLoading"
                                        class="rounded-md px-2 py-1 text-sm font-medium text-gray-600 underline-offset-2 transition-all duration-200 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] disabled:opacity-50 dark:text-gray-400 dark:hover:text-gray-100">
                                    {{ __('messages.import_google_back') }}
                                </button>
                            </div>

                            <div v-if="google.error" role="alert" class="mb-4 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/20">
                                <svg class="h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                </svg>
                                <p class="text-sm text-amber-800 dark:text-amber-200" v-text="google.error"></p>
                            </div>

                            {{-- Not connected: what will happen, what it may do, and the button. --}}
                            <div v-if="!google.connected">
                                <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('messages.import_google_intro') }}</p>
                                <p class="mt-2 flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                                    <svg class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                                    </svg>
                                    {{ __('messages.import_google_read_only') }}
                                </p>
                                <div class="mt-4 sm:max-w-xs">
                                    <x-google-button :href="$googleConnectUrl" class="js-leave-import min-h-[44px]">{{ __('messages.connect_google_calendar') }}</x-google-button>
                                </div>
                            </div>

                            <div v-else>
                                <div v-if="google.loading" role="status" aria-live="polite">
                                    <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('messages.import_google_loading') }}</p>
                                    <div class="mt-3 space-y-2" aria-hidden="true">
                                        @foreach ([0, 1, 2] as $row)
                                        <div class="h-12 rounded-xl bg-gray-200 motion-safe:animate-pulse dark:bg-gray-700"></div>
                                        @endforeach
                                    </div>
                                </div>

                                <div v-else-if="google.loaded">
                                    {{-- Whose calendars these are. No picture: it would be fetched from Google. --}}
                                    <div v-if="google.account" class="mb-4 flex flex-wrap items-center gap-3">
                                        <span class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-gray-100 text-sm font-semibold uppercase text-gray-700 dark:bg-gray-700 dark:text-gray-200" aria-hidden="true" v-text="google.account.charAt(0)"></span>
                                        <span dir="ltr" class="min-w-[10rem] flex-1 truncate text-sm font-medium text-gray-900 dark:text-gray-100" v-text="google.account"></span>
                                        <a v-if="google.canSwitch" href="{{ $googleConnectUrl }}&amp;choose=1"
                                           class="js-leave-import flex-shrink-0 rounded-md px-2 py-1 text-sm font-medium text-gray-600 underline-offset-2 transition-all duration-200 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] dark:text-gray-400 dark:hover:text-gray-100">
                                            {{ __('messages.import_google_different_account') }}
                                        </a>
                                    </div>

                                    <p v-if="!google.calendars.length" class="text-sm text-gray-600 dark:text-gray-300">{{ __('messages.import_google_no_calendars') }}</p>

                                    <fieldset v-else :disabled="isLoading">
                                        <legend class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('messages.import_google_choose_calendar') }}</legend>
                                        <div class="space-y-2">
                                            <label v-for="calendar in google.calendars" :key="calendar.id"
                                                   :class="['flex min-h-[48px] cursor-pointer items-center gap-3 rounded-xl border px-4 py-2 transition-all duration-200',
                                                       google.selected === calendar.id
                                                           ? 'border-[var(--brand-blue)] bg-blue-50 dark:bg-blue-500/10'
                                                           : 'border-gray-200 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50']">
                                                <input type="radio" name="google_import_calendar" :value="calendar.id" v-model="google.selected"
                                                       class="h-4 w-4 border-gray-300 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] dark:border-gray-600 dark:[&:not(:checked)]:bg-gray-900">
                                                <span class="h-3 w-3 flex-shrink-0 rounded-full" :style="{ backgroundColor: calendar.color || '#9ca3af' }" aria-hidden="true"></span>
                                                <span class="min-w-0 flex-1 truncate text-sm font-medium text-gray-900 dark:text-gray-100"><bdi v-text="calendar.name"></bdi></span>
                                                <span v-if="calendar.primary" class="flex-shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('messages.import_google_main_calendar') }}</span>
                                                <span v-else-if="calendar.read_only" class="flex-shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('messages.import_google_shared_calendar') }}</span>
                                            </label>
                                        </div>
                                    </fieldset>

                                    <div v-if="google.calendars.length" class="mt-4 flex justify-end">
                                        <x-brand-button type="button" @click="showGoogleEvents" v-bind:disabled="!google.selected || isLoading">
                                            {{ __('messages.import_google_show_events') }}
                                        </x-brand-button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif

                        <!-- Combined textarea and image section -->
                        <div class="mb-1">
                            <div class="relative" v-show="source !== 'google'">
                                <textarea id="event_details" 
                                    ref="eventDetails"
                                    name="event_details" 
                                    rows="7"
                                    v-model="eventDetails"
                                    v-bind:readonly="savedEvent"
                                    @input="handleInputChange"
                                    @paste="handlePaste" 
                                    @keydown="handleKeydown"
                                    @dragenter.prevent="dragEnterDetails"
                                    @dragover.prevent="dragOverDetails"
                                    @dragleave.prevent="dragLeaveDetails"
                                    @drop.prevent="handleDetailsImageDrop"
                                    @dragend="dragEndDetails"
                                    autofocus
                                    :class="['mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm transition-all duration-200', 
                                        isDraggingDetails ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/30 ring-2 ring-blue-200 dark:ring-blue-800' : '']"
                                    dir="auto"
                                    placeholder="{{ $isGuestPage ? __('messages.drag_drop_image_or_type_text') : ($linksOnly ? __('messages.import_box_placeholder_links') : __('messages.import_box_placeholder')) }}"></textarea>
                                
                                <!-- Drop message overlay for textarea -->
                                <div v-show="isDraggingDetails" 
                                     @dragenter.prevent="dragEnterDetails"
                                     @dragover.prevent="dragOverDetails"
                                     @dragleave.prevent="dragLeaveDetails"
                                     @drop.prevent="handleDetailsImageDrop"
                                     @dragend="dragEndDetails"
                                     class="absolute inset-0 flex items-center justify-center bg-blue-50 dark:bg-blue-900/30 border-2 border-blue-500 rounded-lg z-10 transition-all duration-200 ease-in-out"
                                     :class="{ 'opacity-100 scale-100': isDraggingDetails, 'opacity-0 scale-95': !isDraggingDetails }">
                                    <div class="text-center">
                                        <svg class="mx-auto h-8 w-8 text-blue-500 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                        </svg>
                                        <p class="text-blue-700 dark:text-blue-300 font-medium">{{ __('messages.drop_files_here') }}</p>
                                    </div>
                                </div>
                                
                                <!-- Image preview overlay -->
                                <div v-if="detailsImage" 
                                     :class="['absolute bottom-3 w-16 h-16 rounded-lg overflow-hidden border-2 border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 shadow-sm', 
                                         'start-3']">
                                    <img v-if="detailsImageUrl" 
                                         :src="detailsImageUrl" 
                                         class="object-cover w-full h-full" 
                                         alt="Event details image preview">
                                    <div v-else class="flex items-center justify-center h-full text-gray-400">
                                        <svg class="w-6 h-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                            <path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </div>
                                    
                                    <!-- Remove image button -->
                                    <button
                                        @click="removeDetailsImage"
                                        type="button"
                                        style="width: 20px; height: 20px; min-width: 20px; min-height: 20px;"
                                        :class="['absolute -top-1 -end-1 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center text-xs transition-all duration-200 hover:scale-105']"
                                        title="{{ __('messages.remove_image') }}">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>
                                
                                {{-- The two buttons sit together at the box's end. An editor's carry their label:
                                     an icon alone is a guess on a phone, where there is no hover to explain it. --}}
                                <div class="absolute bottom-3 end-5 flex items-center gap-3">
                                @unless ($linksOnly)
                                <!-- Plus icon button for file picker -->
                                <button 
                                    type="button"
                                    @click="openDetailsFileSelector"
                                    :disabled="isLoading || detailsImage"
                                    :class="['inline-flex items-center gap-1.5 p-2 rounded-lg transition-all duration-200 shadow-md {{ $isGuestPage ? '' : 'min-h-[44px]' }}', 
                                        (isLoading || detailsImage)
                                            ? 'bg-gray-300 dark:bg-gray-600 text-gray-500 dark:text-gray-400 cursor-not-allowed border border-gray-400 dark:border-gray-500'
                                            : '{{ (isset($isGuest) && $isGuest) ? 'gk-imp-go cursor-pointer' : 'bg-[var(--brand-button-bg)] hover:bg-[var(--brand-button-bg-hover)] text-white cursor-pointer border border-[var(--brand-blue-a30)] shadow-lg hover:shadow-xl' }}']"
                                    title="{{ __('messages.add_image') }}">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    </svg>
                                    @unless ($isGuestPage)
                                    <span class="pe-1 text-sm font-medium">{{ __('messages.add_image') }}</span>
                                    @endunless
                                </button>
                                @endunless

                                <!-- Submit button with up arrow -->
                                <button 
                                    type="button"
                                    @click="handleSubmit"
                                    :disabled="!canSubmit || isLoading"
                                    :class="['inline-flex items-center gap-1.5 p-2 rounded-lg transition-all duration-200 shadow-md {{ $isGuestPage ? '' : 'min-h-[44px]' }}', 
                                        canSubmit && !isLoading
                                            ? '{{ (isset($isGuest) && $isGuest) ? 'gk-imp-go cursor-pointer' : 'bg-[var(--brand-button-bg)] hover:bg-[var(--brand-button-bg-hover)] text-white cursor-pointer border border-[var(--brand-blue-a30)] shadow-lg hover:shadow-xl' }}'
                                            : 'bg-gray-300 dark:bg-gray-600 text-gray-500 dark:text-gray-400 cursor-not-allowed border border-gray-400 dark:border-gray-500']"
                                    title="{{ __('messages.submit') }}">
                                    @unless ($isGuestPage)
                                    {{-- Says what pressing it will do with what is in the box. --}}
                                    <span class="ps-1 text-sm font-semibold" v-text="submitLabel"></span>
                                    @endunless
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                                    </svg>
                                </button>
                                </div>
                            </div>

                            @unless ($isGuestPage)
                            {{-- The box holds a link and nothing else: say so, and name where it goes. --}}
                            <p v-if="source !== 'google' && isLink && !errorMessage" v-cloak class="mt-2 inline-flex max-w-full items-center gap-2 rounded-lg bg-blue-50 px-3 py-1.5 text-sm text-blue-800 dark:bg-blue-500/10 dark:text-blue-200">
                                <svg class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" />
                                </svg>
                                <span dir="ltr" class="truncate font-medium" v-text="linkLabel"></span>
                                <span class="flex-shrink-0 opacity-80">{{ __('messages.import_link_detected') }}</span>
                            </p>
                            <p v-else-if="source !== 'google' && !eventDetails.trim() && !detailsImage && !isLoading && !errorMessage" v-cloak class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                                {{ $linksOnly ? __('messages.import_box_examples_links') : __('messages.import_box_examples') }}
                            </p>
                            @endunless
                            <x-input-error class="mt-2" :messages="$errors->get('event_details')" />

                            @if ($isGuestPage)
                            <!-- Error message display -->
                            <div v-if="errorMessage" class="mt-4 p-3 text-sm text-red-600 dark:text-red-400 bg-red-100 dark:bg-red-900/30 rounded-lg">
                                @{{ errorMessage }}
                            </div>

                            <div v-if="isLoading" class="mt-4 flex items-center gap-3 text-sm text-gray-600 dark:text-gray-400">
                                <div class="relative">
                                    <div class="w-4 h-4 rounded-full bg-blue-500/30"></div>
                                    <div class="absolute top-0 left-0 w-4 h-4 rounded-full border-2 border-blue-500 border-t-transparent animate-spin"></div>
                                </div>
                                <div class="inline-flex items-center">
                                    <span class="animate-pulse">
                                        {{ __('messages.loading') }}
                                    </span>
                                    <span class="ms-1 inline-flex animate-[ellipsis_1.5s_steps(4,end)_infinite]">...</span>
                                </div>
                            </div>

                            {{-- The way past the box: the same schedule's booking form, for a visitor with
                                 nothing to paste or once the day's AI reads are used up
                                 (BookingForm::bookingFormOpens()). --}}
                            <p v-show="!isLoading" class="mt-4 text-sm text-gray-600 dark:text-gray-400">
                                <x-link href="{{ route('event.booking_request', array_filter(['subdomain' => $role->subdomain, 'lang' => is_string(request()->lang) && is_valid_language_code(request()->lang) ? request()->lang : null])) }}">{{ __('messages.fill_in_details_yourself') }}</x-link>
                            </p>
                            @else
                            {{-- What went wrong and what to do instead, in place and until the next try.
                                 What the person typed stays in the box. --}}
                            <div v-if="errorMessage" v-cloak role="alert" class="mt-4 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/20">
                                <svg class="h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                </svg>
                                <p class="whitespace-pre-line text-sm text-amber-800 dark:text-amber-200" v-text="errorMessage"></p>
                            </div>

                            {{-- A read can take a minute. Say what is being read, show the shape of what
                                 is coming, and leave a way out. --}}
                            <div v-if="isLoading" v-cloak class="mt-4">
                                <div class="flex items-center gap-3 text-sm text-gray-600 dark:text-gray-400" role="status" aria-live="polite">
                                    <span class="relative flex-shrink-0">
                                        <span class="block h-4 w-4 rounded-full bg-blue-500/30"></span>
                                        <span class="absolute start-0 top-0 block h-4 w-4 rounded-full border-2 border-blue-500 border-t-transparent motion-safe:animate-spin"></span>
                                    </span>
                                    <span class="min-w-0 flex-1 truncate" v-text="readingLabel"></span>
                                    <button type="button" @click="cancelReading" class="flex-shrink-0 rounded-md px-2 py-1 font-medium text-gray-700 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] dark:text-gray-300 dark:hover:bg-gray-700">
                                        {{ __('messages.cancel') }}
                                    </button>
                                </div>
                                <p v-if="isSlow" class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.import_reading_slow') }}</p>
                                <div class="mt-4 space-y-3" aria-hidden="true">
                                    @foreach ([70, 55, 80, 60, 45] as $width)
                                    <div class="flex items-center gap-3">
                                        <span class="h-10 w-10 flex-shrink-0 rounded-lg bg-gray-200 motion-safe:animate-pulse dark:bg-gray-700"></span>
                                        <span class="h-4 rounded bg-gray-200 motion-safe:animate-pulse dark:bg-gray-700" style="width: {{ $width }}%"></span>
                                    </div>
                                    @endforeach
                                </div>
                            </div>

                            @if ($linksOnly)
                            <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.import_ai_optional') }}</p>
                            @endif
                            @endif
                        </div>
                    </div>
                </div>

            </div>
            </div>

            @unless ($isGuestPage)
            {{-- Where else events can come from. After a failed read it is the way out, so it says so. --}}
            <div class="mt-4">
                <h3 v-if="errorMessage" v-cloak class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('messages.import_try_another_way') }}</h3>
                <h3 v-else class="mb-2 text-sm font-medium text-gray-500 dark:text-gray-400">{{ __('messages.import_other_sources') }}</h3>
                @include('event.partials.import-other-sources')
            </div>

            @if ($linksOnly && auth()->user()?->isAdmin())
            {{-- Only whoever runs the install can act on this, and nothing above needs it. --}}
            <div class="mt-4">
                <x-gemini-setup-guide :optional="true" />
            </div>
            @endif
            @endunless
        </div>

        {{-- The block above used to be left open here, one closing tag short, so everything down
             to a stray closing tag after the Save All card sat inside it and vanished with it the
             moment a preview appeared: "Show all fields" and "Save All" were never on screen. The
             terms panel keeps the condition it had by that accident. --}}
        @if(isset($isGuest) && $isGuest && $role->accept_requests && $role->request_terms)
        <!-- Request Terms Panel -->
        <div v-if="!preview || !preview.parsed || preview.parsed.length === 0" class="ap-card p-4 sm:p-8 shadow-md rounded-lg mb-4 mt-4">
            <div class="max-w-3xl mx-auto">
                <div class="flex justify-center">
                    <div class="w-full max-w-2xl md:max-w-xl lg:max-w-2xl">
                        <div class="flex items-start">
                            {{-- v-pre: this panel is inside the #event-import-app Vue mount, which compiles
                                 its HTML as a template. e() does not escape mustaches, so owner-written
                                 terms containing a template expression would run in every visitor's browser. --}}
                            <div v-pre class="text-sm text-gray-700 dark:text-gray-300"
                                 dir="{{ is_rtl() ? 'rtl' : 'ltr' }}"
                                 style="{{ is_rtl() ? 'text-align: right;' : 'text-align: left;' }}">
                                <p>{!! nl2br(e($role->translatedRequestTerms())) !!}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <!-- Show All Fields and Save All buttons when events are parsed -->
        {{-- Only when it has something in it: the checkbox is the installation admin's, and Save
             All is for an automated run. For everyone else, guests included, it was an empty card. --}}
        @if ((auth()->user() && auth()->user()->isAdmin()) || (request()->has('automate') && ! $isGuestPage))
        {{-- With a list the card holds only the admin's checkbox, so only the admin gets it. --}}
        <div v-if="preview && preview.parsed && preview.parsed.length > 0 && (!listMode || {{ auth()->user() && auth()->user()->isAdmin() ? 'true' : 'false' }})" class="ap-card p-4 sm:p-8 shadow-md rounded-lg mb-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                @if (auth()->user() && auth()->user()->isAdmin())
                <div class="flex items-center mb-3 sm:mb-0">
                    <input type="checkbox" 
                            id="show_all_fields" 
                            v-model="showAllFields" 
                            @change="saveShowAllFieldsPreference"
                            class="rounded border-gray-300 dark:border-gray-600 {{ (isset($isGuest) && $isGuest) ? 'text-blue-500 focus:border-blue-500 focus:ring-blue-500/50' : 'text-[var(--brand-blue)] focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]/50' }} shadow-sm focus:ring">
                    <label for="show_all_fields" class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                        {{ __('messages.show_all_fields') }}
                    </label>
                </div>
                @else
                <div></div>
                @endif

                <!-- Action buttons - now includes Save All -->
                <div class="flex gap-2 self-end sm:self-auto">
                    <button @click="handleSaveAll" v-if="!listMode && ({{ request()->has('automate') ? 'true' : 'false' }} || preview.parsed.length > 1) && !{{ isset($isGuest) && $isGuest ? 'true' : 'false' }}" type="button" class="px-4 py-2 bg-[var(--brand-button-bg)] text-white rounded-lg hover:bg-[var(--brand-button-bg-hover)] transition-all duration-200 hover:scale-105 hover:shadow-md">
                        {{ __('messages.save_all') }}
                    </button>
                </div>
            </div>
        </div>
        @endif


        <!-- Hidden file input for details image -->
        <input type="file"
                ref="detailsFileInput"
                @change="handleDetailsFileSelect"
                accept="image/*"
                class="hidden">

        @unless ($isGuestPage)
        {{-- A link that read fine and found nothing new. --}}
        <div v-if="preview && preview.parsed && preview.parsed.length === 0 && preview.meta" v-cloak class="ap-card mb-4 rounded-xl p-6" role="status">
            <p v-if="preview.meta.source === 'google'" class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.import_all_on_schedule_google') }}</p>
            <p v-else class="text-sm text-gray-700 dark:text-gray-300">{{ __('messages.import_all_on_schedule') }}</p>
        </div>

        {{-- Two or more events are a list to choose from, whatever they were read from: one row
             each, the full card on request, and one button that says how many it will add. --}}
        <div v-if="showsReadSummary" v-cloak class="ap-card mb-4 rounded-xl p-4 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 id="import-list-heading" tabindex="-1" class="text-base font-semibold text-gray-900 focus:outline-none dark:text-gray-100" v-text="foundLabel"></h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        <span v-text="timezoneLabel"></span>
                        &middot;
                        <x-link :href="route('role.edit', ['subdomain' => $role->subdomain])" class="js-leave-import">{{ __('messages.change_timezone') }}</x-link>
                    </p>
                </div>
                <div class="flex flex-shrink-0 items-center gap-2">
                    {{-- Only above a list. One event has "Clear" on its card, which does the same. --}}
                    <button v-if="listMode" type="button" @click="handleClear" :disabled="isAddingAll" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 transition-all duration-200 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] disabled:opacity-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                        {{ __('messages.import_start_over') }}
                    </button>
                    {{-- Once anything is added there is somewhere to go and see it. --}}
                    <a v-if="savedEvents.some(Boolean) && !isAddingAll" href="{{ route('event.import_done', ['subdomain' => $role->subdomain]) }}"
                       class="rounded-lg bg-[var(--brand-button-bg)] px-3 py-2 text-sm font-semibold text-white transition-all duration-200 hover:bg-[var(--brand-button-bg-hover)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-800">
                        {{ __('messages.import_see_schedule') }}
                    </a>
                </div>
            </div>

            <ul v-if="listNotes.length" class="mt-3 space-y-1 text-sm text-gray-600 dark:text-gray-400">
                <li v-for="note in listNotes" :key="note" v-text="note"></li>
            </ul>

            {{-- A calendar address, or a page's own event data, is something a feed can go on
                 reading. The address goes by POST, through the form after this page's own (a form
                 cannot stand inside another), never in a query string: for a private calendar it
                 is the key to it. This card is the editor's alone (the block it is in), so a
                 guest's form has none of it. --}}
            <p v-if="canKeepInSync" class="mt-3 text-sm text-gray-600 dark:text-gray-400">
                <button type="button" @click="keepInSync" :disabled="isAddingAll" class="font-medium text-[var(--brand-blue)] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] disabled:opacity-50">{{ __('messages.feeds_keep_in_sync') }}</button>
                <span class="ms-1">{{ __('messages.feeds_keep_in_sync_help') }}</span>
            </p>
            <div v-if="canKeepInSync && feedPlanNotice" role="status" class="mt-3 rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-300">
                {{ __('messages.feeds_need_enterprise') }} {{ __('messages.feeds_gate_text') }}
                <x-link :href="route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'feeds'])" class="js-leave-import">{{ __('messages.feeds_see_plan') }}</x-link>
            </div>

            <button v-if="preview.meta && preview.meta.can_read_whole_page" type="button" @click="fetchPreview(true)" :disabled="isAddingAll"
                    class="mt-3 text-sm font-medium text-[var(--brand-blue)] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]">
                {{ __('messages.import_read_whole_page') }}
            </button>

            <label v-if="listMode" class="mt-4 flex cursor-pointer items-center gap-3 border-t border-gray-100 pt-4 text-sm text-gray-700 dark:border-gray-700/50 dark:text-gray-300">
                <input type="checkbox" ref="selectAll" :checked="allSelected" @change="toggleAll" :disabled="isAddingAll || selectableCount === 0"
                       class="h-5 w-5 rounded border-gray-300 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] dark:border-gray-600 dark:[&:not(:checked)]:bg-gray-900">
                <span class="font-medium">{{ __('messages.eventbrite_select_all') }}</span>
                <span class="text-gray-500 dark:text-gray-400" v-text="selectedLabel"></span>
            </label>
        </div>
        @endunless

        <!-- Events cards - Moved outside the main div -->
        <div v-if="preview && preview.parsed && preview.parsed.length > 0"
             :class="listMode ? 'ap-card overflow-hidden rounded-xl divide-y divide-gray-100 dark:divide-gray-700/50' : 'space-y-6'">
            <template v-for="(event, idx) in preview.parsed" :key="idx">
            @unless ($isGuestPage)
            <div v-if="listMode && isRowVisible(idx)"
                 :class="['flex items-center gap-3 px-4 py-3 transition-colors duration-200',
                        expandedRow === idx ? 'bg-gray-50 dark:bg-[#252526]' : '',
                        (rowState(idx) === 'idle' || rowState(idx) === 'error') && !rowSelected(idx) ? 'opacity-60' : '']">
                {{-- A checkbox until it is being saved; then what became of it, in a shape as
                     well as a colour. --}}
                <span class="flex h-6 w-6 flex-shrink-0 items-center justify-center">
                    <svg v-if="rowState(idx) === 'saving'" class="h-5 w-5 text-[var(--brand-blue)] motion-safe:animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <svg v-else-if="rowState(idx) === 'saved'" class="h-5 w-5 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" role="img" aria-label="{{ __('messages.saved') }}">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    {{-- A row that failed keeps its checkbox, so it can be left out of the next
                         try: what went wrong is said in words on the row. --}}
                    <input v-else type="checkbox" :checked="rowSelected(idx)" @change="toggleRow(idx)" :disabled="isAddingAll || !rowComplete(idx)"
                           :aria-label="event.event_name"
                           class="h-5 w-5 rounded border-gray-300 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] dark:border-gray-600 dark:[&:not(:checked)]:bg-gray-900">
                </span>

                <span class="flex h-12 w-12 flex-shrink-0 flex-col items-center justify-center rounded-lg bg-gray-100 dark:bg-gray-700" aria-hidden="true">
                    <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400" v-text="rowDate(idx).month"></span>
                    <span class="text-base font-bold leading-none text-gray-900 dark:text-gray-100" v-text="rowDate(idx).day"></span>
                </span>

                <button type="button" @click="expandRow(idx)" :disabled="isAddingAll" :aria-expanded="expandedRow === idx ? 'true' : 'false'" title="{{ __('messages.import_show_details') }}"
                        class="group flex min-h-[44px] min-w-0 flex-1 items-center gap-3 rounded-md text-start focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium text-gray-900 dark:text-gray-100"><bdi v-text="event.event_name"></bdi></span>
                        <span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400" v-text="rowMeta(idx)"></span>
                        <span v-if="rowProblem(idx)" :class="['mt-0.5 block text-xs font-medium', rowState(idx) === 'error' ? 'text-red-700 dark:text-red-400' : 'text-amber-700 dark:text-amber-400']" v-text="rowProblem(idx)"></span>
                    </span>
                    <svg :class="['h-5 w-5 flex-shrink-0 text-gray-400 transition-transform duration-200 dark:text-gray-500', expandedRow === idx ? 'rotate-90' : 'rtl:rotate-180']" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                    </svg>
                </button>
            </div>
            @endunless
            <div v-if="!listMode || expandedRow === idx"
                    :class="[listMode ? 'bg-gray-50 p-4 dark:bg-[#252526] sm:p-6' : 'ap-card p-4 sm:p-8 shadow-md sm:rounded-xl mt-4',
                            (!listMode && savedEvents[idx]) ? 'border-2 border-green-500 dark:border-green-600' : '']">
                
                <!-- Card header -->
                @if (auth()->user())
                <div v-if="!listMode && (savedEvents[idx] || saveErrors[idx])" :class="['px-4 py-3 -m-4 sm:-m-8 mt-4 sm:mb-4 flex justify-between items-center rounded-t-lg', 
                                savedEvents[idx] ? 'bg-green-50 dark:bg-green-900/30' : 'bg-red-50 dark:bg-red-900/30']">
                    <h3 class="font-medium text-lg">
                        <span v-if="savedEvents[idx]" class="ms-2 text-sm text-green-600 dark:text-green-400">
                            <svg class="inline-block w-4 h-4 me-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            {{ __('messages.saved') }}
                        </span>
                        <span v-else-if="saveErrors[idx]" class="ms-2 text-sm text-red-600 dark:text-red-400">
                            <svg class="inline-block w-4 h-4 me-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                            {{ __('messages.error') }}: @{{ saveErrors[idx] }}
                        </span>
                    </h3>                            
                </div>
                @endif
                
                <!-- Card body -->
                <div class="grid lg:grid-cols-2 gap-4">
                    <!-- Left column: Form fields -->
                    <div class="space-y-4">
                        <!-- Show matching event if found for this specific event -->
                        {{-- For a listed series this is whichever of its dates resembles one: the
                             card is the whole row's. --}}
                        <div v-if="rowListedIndex(idx) !== null" class="p-3 text-sm bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-200 rounded-lg">
                            <div class="flex items-center justify-between">
                                <div>
                                    {{ __('messages.similar_event_found') }}
                                </div>
                                <div class="flex gap-2">
                                    <!-- View button -->
                                    <a :href="preview.parsed[rowListedIndex(idx)].event_url"
                                        target="_blank"
                                        class="px-4 py-2 {{ (isset($isGuest) && $isGuest) ? 'bg-blue-500 hover:bg-blue-600' : 'bg-[var(--brand-button-bg)] hover:bg-[var(--brand-button-bg-hover)]' }} text-white rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md">
                                        {{ __('messages.view') }}
                                    </a>
                                    <!-- Show Select button if event hasn't been added to curator schedule -->
                                    <button v-if="isCurator && !preview.parsed[rowListedIndex(idx)].is_curated" 
                                            @click="handleSelect(rowListedIndex(idx))" 
                                            type="button" 
                                            :disabled="savingEvents[rowListedIndex(idx)] || isAddingAll"
                                            :class="['px-4 py-2 rounded-lg transition-all duration-200',
                                                (savingEvents[rowListedIndex(idx)] || isAddingAll)
                                                    ? 'bg-gray-400 text-gray-200 cursor-not-allowed'
                                                    : 'bg-green-500 text-white hover:bg-green-600 hover:scale-105']">
                                        <span v-if="savingEvents[rowListedIndex(idx)]" class="inline-flex items-center">
                                            <svg class="animate-spin -ms-1 me-1 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                            {{ __('messages.selecting') }}
                                        </span>
                                        <span v-else>{{ __('messages.select') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <div>
                            <x-input-label for="name_@{{ idx }}" :value="__('messages.event_name')" />
                            <x-text-input id="name_@{{ idx }}"
                                name="name_@{{ idx }}"
                                type="text"
                                class="mt-1 block w-full"
                                v-model="preview.parsed[idx].event_name"
                                v-bind:readonly="savedEvents[idx]"
                                required />
                        </div>

                        <div>
                            <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">
                                {{ __('messages.date_and_time') }}
                            </label>
                            <div class="flex flex-wrap items-center gap-2 sm:gap-3 mt-1">
                                <input type="text"
                                    :class="'datepicker_date_' + idx + ' flex-1 min-w-[140px] basis-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm'"
                                    v-model="preview.parsed[idx].event_date"
                                    v-bind:readonly="savedEvents[idx]"
                                    autocomplete="off"
                                    aria-label="{{ __('messages.date') }}" />
                                <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                                    <div class="time-input-wrapper">
                                        <input type="text"
                                            class="w-28 sm:w-32 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                            v-model="preview.parsed[idx].event_start_time"
                                            v-bind:readonly="savedEvents[idx]"
                                            @focus="openTimeDropdown(idx, 'start')"
                                            @click="openTimeDropdown(idx, 'start')"
                                            @blur="onStartTimeBlur(idx); closeTimeDropdown(idx, 'start')"
                                            @input="filterTimeOptions(idx, 'start')"
                                            @keydown="handleTimeKeydown($event, idx, 'start')"
                                            placeholder="{{ __('messages.start_time') }}"
                                            autocomplete="off"
                                            aria-label="{{ __('messages.start_time') }}" />
                                        <div :class="['time-dropdown-import', { 'open': activeTimeDropdown === idx + '-start' }]"
                                            :ref="'time_dropdown_' + idx + '_start'">
                                            <div v-for="time in timeOptions" :key="time"
                                                class="time-dropdown-item-import"
                                                :class="{ 'highlighted': highlightedTimeIndex[idx + '-start'] === timeOptions.indexOf(time) }"
                                                v-show="!timeFilter[idx + '-start'] || time.toLowerCase().includes(timeFilter[idx + '-start'].toLowerCase())"
                                                @mousedown.prevent="selectTime(idx, 'start', time)">
                                                @{{ time }}
                                            </div>
                                        </div>
                                    </div>
                                    <span class="text-gray-500 dark:text-gray-400 text-sm shrink-0">{{ __('messages.to') }}</span>
                                    <div class="time-input-wrapper">
                                        <input type="text"
                                            class="w-28 sm:w-32 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                            v-model="preview.parsed[idx].event_end_time"
                                            v-bind:readonly="savedEvents[idx]"
                                            @focus="openTimeDropdown(idx, 'end')"
                                            @click="openTimeDropdown(idx, 'end')"
                                            @blur="onEndTimeBlur(idx); closeTimeDropdown(idx, 'end')"
                                            @input="filterTimeOptions(idx, 'end')"
                                            @keydown="handleTimeKeydown($event, idx, 'end')"
                                            placeholder="{{ __('messages.end_time') }}"
                                            autocomplete="off"
                                            aria-label="{{ __('messages.end_time') }}" />
                                        <div :class="['time-dropdown-import', { 'open': activeTimeDropdown === idx + '-end' }]"
                                            :ref="'time_dropdown_' + idx + '_end'">
                                            <div v-for="time in timeOptions" :key="time"
                                                class="time-dropdown-item-import"
                                                :class="{ 'highlighted': highlightedTimeIndex[idx + '-end'] === timeOptions.indexOf(time) }"
                                                v-show="!timeFilter[idx + '-end'] || time.toLowerCase().includes(timeFilter[idx + '-end'].toLowerCase())"
                                                @mousedown.prevent="selectTime(idx, 'end', time)">
                                                @{{ time }}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Venue display for saved events -->
                        <div v-if="savedEvents[idx]" class="border border-gray-300 dark:border-gray-600 rounded-lg p-4">
                            <x-input-label :value="__('messages.venue')" class="mb-2" />
                            <div class="text-gray-900 dark:text-gray-100">
                                <!-- Show selected existing venue -->
                                <template v-if="eventSelectedVenues[idx]">
                                    <p class="font-medium">@{{ eventSelectedVenues[idx].name || eventSelectedVenues[idx].address1 }}</p>
                                </template>
                                <!-- Show created venue info -->
                                <template v-else>
                                    <p v-if="preview.parsed[idx].venue_name" class="font-medium">@{{ preview.parsed[idx].venue_name }}</p>
                                    <p v-if="preview.parsed[idx].event_address" class="text-sm text-gray-600 dark:text-gray-400">@{{ preview.parsed[idx].event_address }}</p>
                                    <p v-if="preview.parsed[idx].event_city" class="text-sm text-gray-600 dark:text-gray-400">@{{ preview.parsed[idx].event_city }}</p>
                                </template>
                            </div>
                        </div>

                        <!-- Venue section with border (editable) -->
                        <div v-if="!savedEvents[idx]" class="border border-gray-300 dark:border-gray-600 rounded-lg p-4">
                            <x-input-label :value="__('messages.venue')" class="mb-2" />

                            <!-- Venue selection - show when venues available (auth) OR venue match exists (guest) -->
                            <div v-if="venues.length > 0 || preview.parsed[idx].venue_id">
                                <fieldset>
                                <div class="mt-2 mb-4 space-y-4 sm:flex sm:items-center sm:space-x-10 sm:space-y-0">
                                    <div class="flex items-center">
                                        <input :id="'use_existing_venue_' + idx" :name="'venue_type_' + idx" type="radio" value="use_existing" v-model="eventVenueTypes[idx]" @change="onVenueTypeChange(idx)"
                                            class="h-4 w-4 border-gray-300 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                                        <label :for="'use_existing_venue_' + idx"
                                            class="ms-3 block text-sm font-medium leading-6 text-gray-900 dark:text-gray-100">{{ __('messages.use_existing') }}</label>
                                    </div>
                                    <div class="flex items-center">
                                        <input :id="'create_new_venue_' + idx" :name="'venue_type_' + idx" type="radio" value="create_new" v-model="eventVenueTypes[idx]" @change="onVenueTypeChange(idx)"
                                            class="h-4 w-4 border-gray-300 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                                        <label :for="'create_new_venue_' + idx"
                                            class="ms-3 block text-sm font-medium leading-6 text-gray-900 dark:text-gray-100">{{ __('messages.create_new') }}</label>
                                    </div>
                                </div>
                            </fieldset>

                            <!-- Venue dropdown - only for authenticated users -->
                            @auth
                            <div v-if="eventVenueTypes[idx] === 'use_existing' && venues.length > 0">
                                <select :id="'selected_venue_' + idx" data-searchable
                                        class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                        @change="onVenueSelect(idx, $event.target.value ? venues.find(v => v.id === $event.target.value) : null)"
                                        :value="eventSelectedVenues[idx]?.id || ''">
                                    <option value="" disabled selected>{{ __('messages.please_select') }}</option>
                                    <option v-if="venueGroupCount > 1 && memberVenues.length" disabled>── {{ __('messages.member') }} ──</option>
                                    <option v-for="venue in memberVenues" :key="venue.id" :value="venue.id">
                                        @{{ (venue.name || venue.address1) + (venue.city && venue.city !== (venue.name || venue.address1) ? ', ' + venue.city : '') }}
                                    </option>
                                    <option v-if="venueGroupCount > 1 && followingVenues.length" disabled>── {{ __('messages.following') }} ──</option>
                                    <option v-for="venue in followingVenues" :key="venue.id" :value="venue.id">
                                        @{{ (venue.name || venue.address1) + (venue.city && venue.city !== (venue.name || venue.address1) ? ', ' + venue.city : '') }}
                                    </option>
                                    <option v-if="venueGroupCount > 1 && connectedVenues.length" disabled>── {{ __('messages.from_past_events') }} ──</option>
                                    <option v-for="venue in connectedVenues" :key="venue.id" :value="venue.id">
                                        @{{ (venue.name || venue.address1) + (venue.city && venue.city !== (venue.name || venue.address1) ? ', ' + venue.city : '') }}
                                    </option>
                                </select>
                                <p v-if="preview.parsed[idx].matched_venue_name" class="mt-1 text-sm text-green-600 dark:text-green-400">
                                    ✓ {{ __('messages.matched_venue_label') }}: @{{ preview.parsed[idx].matched_venue_name }}
                                </p>
                            </div>
                            @endauth

                            <!-- Matched venue message - for unauthenticated users with matched venue -->
                            @guest
                            <div v-if="eventVenueTypes[idx] === 'use_existing' && preview.parsed[idx].venue_id" class="mt-1">
                                <p class="text-sm text-green-600 dark:text-green-400">
                                    {{ __('messages.matched_venue') }}:
                                    <template v-if="preview.parsed[idx].venue_url">
                                        <a v-bind:href="preview.parsed[idx].venue_url"
                                           target="_blank"
                                           class="underline hover:text-green-800 dark:hover:text-green-300">
                                            @{{ preview.parsed[idx].matched_venue_name || preview.parsed[idx].venue_name }}
                                        </a>
                                    </template>
                                    <template v-else>
                                        @{{ preview.parsed[idx].matched_venue_name || preview.parsed[idx].venue_name }}
                                    </template>
                                </p>
                            </div>
                            @endguest
                            </div>

                            <!-- Venue fields (when "Create New" selected or no venues available) -->
                            <div v-if="shouldShowVenueFields(idx) && !eventSelectedVenues[idx]" class="mt-4">
                                <!-- Venue Name -->
                                <div>
                                    <x-input-label for="venue_name_@{{ idx }}" :value="__('messages.name')" />
                                    <x-text-input id="venue_name_@{{ idx }}"
                                        name="venue_name_@{{ idx }}"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="preview.parsed[idx].venue_name"
                                        v-bind:readonly="savedEvents[idx]"
                                        autocomplete="off" />
                                </div>

                                <!-- Street Address -->
                                <div class="mt-4">
                                    <x-input-label for="venue_address1_@{{ idx }}" :value="__('messages.street_address')" />
                                    <x-text-input id="venue_address1_@{{ idx }}"
                                        name="venue_address1_@{{ idx }}"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="preview.parsed[idx].event_address"
                                        v-bind:readonly="savedEvents[idx]"
                                        autocomplete="off" />
                                </div>

                                <!-- City -->
                                <div class="mt-4">
                                    <x-input-label for="venue_city_@{{ idx }}" :value="__('messages.city')" />
                                    <x-text-input id="venue_city_@{{ idx }}"
                                        name="venue_city_@{{ idx }}"
                                        type="text"
                                        class="mt-1 block w-full"
                                        v-model="preview.parsed[idx].event_city"
                                        v-bind:readonly="savedEvents[idx]"
                                        placeholder="{{ $role->isCurator() ? $role->city : '' }}"
                                        autocomplete="off" />
                                </div>
                            </div>

                            @auth
                            {{-- Rendered once for the whole venue section so it covers a brand-new
                                 venue AND an existing venue nobody has claimed yet. canClaimVenue()
                                 is the only place that rule lives on the client; the payload
                                 re-checks it, and ResolveVenue::claimVenueOwnership() enforces it. --}}
                            <div v-if="canClaimVenue(idx)" class="mt-4 flex items-center">
                                <input :id="'claim_venue_' + idx" type="checkbox"
                                    v-model="eventClaimVenue[idx]"
                                    v-bind:disabled="savedEvents[idx]"
                                    class="h-4 w-4 rounded border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-[var(--brand-blue)] focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]/50">
                                <label :for="'claim_venue_' + idx" class="ms-2 text-sm text-gray-700 dark:text-gray-300">
                                    {{ __('messages.claim_new_venue_ownership') }}
                                </label>
                            </div>
                            @endauth
                        </div>

                        <!-- Configurable Import Fields -->
                        @php $importFields = $role->import_config['fields'] ?? []; @endphp

                        <!-- Short Description -->
                        <div class="mt-4" v-if="importFields.short_description || showAllFields" v-show="!savedEvents[idx]">
                            <x-input-label for="short_description_@{{ idx }}">{{ __('messages.short_description') }}<span v-if="requiredFields.short_description" class="text-red-500"> *</span></x-input-label>
                            <x-text-input
                                id="short_description_@{{ idx }}"
                                type="text"
                                class="mt-1 block w-full"
                                maxlength="200"
                                v-model="preview.parsed[idx].short_description"
                                v-bind:readonly="savedEvents[idx]"
                                autocomplete="off" />
                        </div>

                        <!-- Description -->
                        <div class="mt-4" v-if="importFields.description || showAllFields" v-show="!savedEvents[idx]">
                            <x-input-label for="description_@{{ idx }}">{{ __('messages.description') }}<span v-if="requiredFields.description" class="text-red-500"> *</span></x-input-label>
                            <textarea
                                :id="'import_description_' + idx"
                                :ref="'descriptionEditor_' + idx"
                                rows="4"
                                dir="auto"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                v-bind:readonly="savedEvents[idx]">@{{ preview.parsed[idx].event_details }}</textarea>
                            {{-- A link to one event whose page carried only a summary of it
                                 (App\Services\Imports\FullDescription). --}}
                            <p v-if="preview.parsed[idx].summary_only" class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('messages.import_summary_only') }}</p>
                        </div>

                        <!-- Price -->
                        <div class="mt-4" v-if="importFields.ticket_price || showAllFields" v-show="!savedEvents[idx]">
                            <x-input-label>{{ __('messages.price') }}<span v-if="requiredFields.ticket_price" class="text-red-500"> *</span></x-input-label>
                            <div class="mt-1 flex gap-3">
                                <select v-model="preview.parsed[idx].ticket_currency_code" data-searchable
                                    v-bind:disabled="savedEvents[idx]"
                                    class="w-28 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    @foreach ($currencies as $currency)
                                    @if ($loop->index == 2)
                                    <option disabled>──────</option>
                                    @endif
                                    <option value="{{ $currency->value }}">{{ $currency->value }}</option>
                                    @endforeach
                                </select>
                                <x-text-input type="number" step="0.01" min="0"
                                    class="flex-1 min-w-0"
                                    v-model="preview.parsed[idx].ticket_price"
                                    v-bind:readonly="savedEvents[idx]" :aria-label="__('messages.price')" />
                                {{-- The top of a range ("60 - 80"), read off the flyer or typed. --}}
                                <span class="self-center text-gray-500 dark:text-gray-400" aria-hidden="true">&ndash;</span>
                                <x-text-input type="number" step="0.01" min="0"
                                    class="flex-1 min-w-0"
                                    v-model="preview.parsed[idx].ticket_price_max"
                                    v-bind:readonly="savedEvents[idx]"
                                    :placeholder="__('messages.ticket_price_max_placeholder')" :aria-label="__('messages.ticket_price_max')" />
                            </div>
                            {{-- "Starting price": a lowest price with no known top ("from £60"), as the
                                 event form offers it. Only while a price above zero is typed and no top. --}}
                            <div class="mt-2 flex items-center gap-3"
                                v-if="Number(preview.parsed[idx].ticket_price) > 0 && (preview.parsed[idx].ticket_price_max === '' || preview.parsed[idx].ticket_price_max === null || preview.parsed[idx].ticket_price_max === undefined)">
                                <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                                    <input type="checkbox" class="sr-only peer" :id="'ticket_price_from_' + idx"
                                        v-model="preview.parsed[idx].ticket_price_from" v-bind:disabled="savedEvents[idx]">
                                    <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                                    <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                                </label>
                                <label :for="'ticket_price_from_' + idx" class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">{{ __('messages.ticket_price_from') }}</label>
                            </div>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.external_price_help') }}</p>
                        </div>

                        <!-- Coupon Code -->
                        <div class="mt-4" v-if="importFields.coupon_code || showAllFields" v-show="!savedEvents[idx]">
                            <x-input-label for="coupon_code_@{{ idx }}">{{ __('messages.coupon_code') }}<span v-if="requiredFields.coupon_code" class="text-red-500"> *</span></x-input-label>
                            <x-text-input id="coupon_code_@{{ idx }}" type="text" class="mt-1 block w-full"
                                maxlength="255" v-model="preview.parsed[idx].coupon_code"
                                v-bind:readonly="savedEvents[idx]" autocomplete="off" />

                            <x-input-label class="mt-4">{{ __('messages.discount') }}</x-input-label>
                            <div class="mt-1 flex gap-3">
                                <select v-model="preview.parsed[idx].coupon_discount_type"
                                    v-bind:disabled="savedEvents[idx]"
                                    class="w-28 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                                    <option value="fixed">@{{ preview.parsed[idx].ticket_currency_code }}</option>
                                    <option value="percentage">%</option>
                                </select>
                                <x-text-input type="number" step="0.01" min="0"
                                    class="flex-1"
                                    v-model="preview.parsed[idx].coupon_discount"
                                    v-bind:readonly="savedEvents[idx]" />
                            </div>
                        </div>

                        <!-- Registration URL -->
                        <div class="mt-4" v-if="importFields.registration_url || showAllFields" v-show="!savedEvents[idx]">
                            <x-input-label for="registration_url_@{{ idx }}">{{ __('messages.registration_url') }}<span v-if="requiredFields.registration_url" class="text-red-500"> *</span></x-input-label>
                            <x-text-input
                                id="registration_url_@{{ idx }}"
                                type="url"
                                class="mt-1 block w-full"
                                v-model="preview.parsed[idx].registration_url"
                                v-bind:readonly="savedEvents[idx]"
                                autocomplete="off" />
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.registration_url_help') }}</p>
                        </div>

                        <!-- Category -->
                        <div class="mt-4" v-if="importFields.category_id || showAllFields" v-show="!savedEvents[idx]">
                            <x-input-label for="category_id_@{{ idx }}">{{ __('messages.category') }}<span v-if="requiredFields.category_id" class="text-red-500"> *</span></x-input-label>
                            <select
                                id="category_id_@{{ idx }}"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm {{ rtl_class($role, 'rtl', '', true) }}"
                                v-model="preview.parsed[idx].category_id"
                                v-bind:disabled="savedEvents[idx]">
                                <option value="">{{ __('messages.please_select') }}</option>
                                {{-- v-pre: custom category names are curator-controlled, and this select is
                                     inside a Vue mount, so an unguarded mustache would be compiled as JS --}}
                                @foreach(get_translated_categories($role ?? null) as $catId => $catName)
                                <option v-pre value="{{ $catId }}">{{ $catName }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Sub-schedule -->
                        <div class="mt-4" v-if="(importFields.group_id || showAllFields) && groups.length > 0" v-show="!savedEvents[idx]">
                            <x-input-label for="group_id_@{{ idx }}">{{ __('messages.schedule') }}<span v-if="requiredFields.group_id" class="text-red-500"> *</span></x-input-label>
                            <select
                                id="group_id_@{{ idx }}"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm {{ rtl_class($role, 'rtl', '', true) }}"
                                v-model="preview.parsed[idx].group_id"
                                v-bind:disabled="savedEvents[idx]">
                                <option value="">{{ __('messages.please_select') }}</option>
                                <option v-for="group in groups" :key="group.id" :value="group.id">@{{ group.name }}</option>
                            </select>
                        </div>

                        <!-- Custom Fields Section -->
                        @php
                            // Guests only see the fields the schedule opted to put on its request
                            // form; the admin import page still shows every field.
                            $isGuestImport = isset($isGuest) && $isGuest;
                            $eventCustomFields = $isGuestImport
                                ? (new \App\Services\Schedules\ScheduleCustomFields($role))->getRequestFormCustomFields()
                                : (new \App\Services\Schedules\ScheduleCustomFields($role))->getEventCustomFields();
                        @endphp
                        @if ($role->isPro() && count($eventCustomFields) > 0)
                        <div class="mt-6">
                            @foreach($eventCustomFields as $fieldKey => $field)
                            @php
                                $fieldRegex = $field['regex'] ?? '';
                                $fieldRegexHint = $field['regex_hint'] ?? '';
                            @endphp
                            <div class="mt-4">
                                {{-- v-pre on every element below that renders owner-authored text as
                                     a text node: this view is included by guest-import.blade.php, so
                                     Vue would compile a mustache in a field label, option or hint
                                     and run it in the visitor's browser. --}}
                                <x-input-label v-pre for="custom_field_{{ $fieldKey }}_@{{ idx }}" :value="(new \App\Services\Schedules\ScheduleCustomFields($role))->customFieldLabel($field, $fieldKey, $isGuestImport) . (!empty($field['required']) ? ' *' : '')" />

                                @if(($field['type'] ?? 'string') === 'string')
                                <x-text-input
                                    id="custom_field_{{ $fieldKey }}_@{{ idx }}"
                                    type="text"
                                    class="mt-1 block w-full"
                                    v-model="preview.parsed[idx].custom_field_values.{{ $fieldKey }}"
                                    v-bind:readonly="savedEvents[idx]"
                                    :pattern="$fieldRegex ?: null"
                                    :title="$fieldRegexHint ?: null"
                                    autocomplete="off" />
                                @elseif(($field['type'] ?? '') === 'multiline_string')
                                <textarea
                                    id="custom_field_{{ $fieldKey }}_@{{ idx }}"
                                    rows="2"
                                    dir="auto"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                    {!! $fieldRegexHint ? 'title="' . e($fieldRegexHint) . '"' : '' !!}
                                    v-model="preview.parsed[idx].custom_field_values.{{ $fieldKey }}"
                                    v-bind:readonly="savedEvents[idx]"></textarea>
                                @elseif(($field['type'] ?? '') === 'switch')
                                <div class="mt-2">
                                    <input type="checkbox"
                                        id="custom_field_{{ $fieldKey }}_@{{ idx }}"
                                        v-model="preview.parsed[idx].custom_field_values.{{ $fieldKey }}"
                                        true-value="1"
                                        false-value="0"
                                        class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded"
                                        v-bind:disabled="savedEvents[idx]" />
                                </div>
                                @elseif(($field['type'] ?? '') === 'date')
                                <x-text-input
                                    id="custom_field_{{ $fieldKey }}_@{{ idx }}"
                                    type="date"
                                    class="mt-1 block w-full"
                                    v-model="preview.parsed[idx].custom_field_values.{{ $fieldKey }}"
                                    v-bind:readonly="savedEvents[idx]" />
                                @elseif(($field['type'] ?? '') === 'dropdown')
                                <select
                                    id="custom_field_{{ $fieldKey }}_@{{ idx }}"
                                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                                    v-model="preview.parsed[idx].custom_field_values.{{ $fieldKey }}"
                                    v-bind:disabled="savedEvents[idx]">
                                    <option value="">{{ __('messages.select') }}...</option>
                                    @foreach(explode(',', $field['options'] ?? '') as $option)
                                        @php $option = trim($option); @endphp
                                        @if($option)
                                        <option v-pre value="{{ $option }}">{{ $option }}</option>
                                        @endif
                                    @endforeach
                                </select>
                                @elseif(($field['type'] ?? '') === 'multiselect')
                                <div class="mt-1 space-y-1">
                                    @foreach(explode(',', $field['options'] ?? '') as $option)
                                        @php $option = trim($option); @endphp
                                        @if($option)
                                        <label class="flex items-center gap-2 text-gray-700 dark:text-gray-300">
                                            <input type="checkbox"
                                                value="{{ $option }}"
                                                :checked="(preview.parsed[idx].custom_field_values.{{ $fieldKey }} || '').split(', ').map(s => s.trim()).includes(@js($option))"
                                                @change="toggleImportMultiselect(idx, '{{ $fieldKey }}', @js($option), $event)"
                                                :disabled="savedEvents[idx]"
                                                class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded" />
                                            {{-- v-pre goes on the span, not the label: the label
                                                 wraps an input carrying :checked/@change/:disabled,
                                                 and v-pre would stop those compiling. --}}
                                            <span v-pre>{{ $option }}</span>
                                        </label>
                                        @endif
                                    @endforeach
                                </div>
                                @endif

                                @if ($fieldRegexHint && in_array($field['type'] ?? 'string', ['string', 'multiline_string'], true))
                                <p v-pre class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $fieldRegexHint }}</p>
                                @endif
                                {{-- An answer to a field the schedule prints on its event pages is
                                     public: say so where it is typed. The owner's own import page
                                     too, where the answer may be one the AI guessed. --}}
                                @if (\App\Services\Schedules\ScheduleCustomFields::isEventCustomFieldOnEventPage($field))
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-answer-on-event>{{ __('messages.request_answer_on_event') }}</p>
                                @endif
                            </div>
                            @endforeach
                        </div>
                        @endif

                        <!-- Account creation checkbox for guest users (curators that do NOT require an account) -->
                        @if (isset($isGuest) && $isGuest && ! auth()->check())
                        <div class="flex items-center">
                            <input type="checkbox" 
                                    id="create_account_@{{ idx }}" 
                                    name="create_account_@{{ idx }}" 
                                    v-model="createAccount"
                                    class="rounded border-gray-300 dark:border-gray-600 text-blue-500 shadow-sm focus:border-blue-500 focus:ring focus:ring-blue-500/50">
                            <label for="create_account_@{{ idx }}" class="ms-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ __('messages.create_account') }}
                            </label>
                            <span class="text-sm text-gray-400 dark:text-gray-500 mx-1">|</span> <a href="{{ marketing_url('/why-create-account') }}{{ request()->has('lang') && is_valid_language_code(request()->get('lang')) ? '?lang=' . request()->get('lang') : '' }}" target="_blank" class="text-sm text-blue-600 dark:text-blue-300 underline hover:no-underline">{{ __('messages.why_create_account_learn_more') }} <svg class="inline-block w-3 h-3 ml-0.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg></a>
                        </div>

                        <div v-if="createAccount" class="space-y-4">
                            <div>
                                <x-input-label for="name_@{{ idx }}" :value="__('messages.name')" />
                                <x-text-input id="name_@{{ idx }}" 
                                    name="name_@{{ idx }}" 
                                    type="text" 
                                    class="mt-1 block w-full" 
                                    v-model="userName"
                                    required />
                            </div>
                            
                            <div>
                                <x-input-label for="email_@{{ idx }}" :value="__('messages.email')" />
                                <x-text-input id="email_@{{ idx }}" 
                                    name="email_@{{ idx }}" 
                                    type="email" 
                                    class="mt-1 block w-full" 
                                    v-model="userEmail"
                                    required />
                            </div>
                            
                            <div>
                                <x-input-label for="password_@{{ idx }}" :value="__('messages.password')" />
                                <x-text-input id="password_@{{ idx }}"
                                    name="password_@{{ idx }}"
                                    type="password"
                                    class="mt-1 block w-full"
                                    v-model="userPassword"
                                    required />
                            </div>
                            <div class="relative flex items-start">
                                <div class="flex h-6 items-center">
                                    {{-- Bound and sent: it used to be a bare box the page never read, so an
                                         account made here carried no record of the terms being accepted.
                                         :id, because Vue does not interpolate a mustache inside an attribute
                                         and the label beside it is :for="'terms_' + idx". --}}
                                    <input type="checkbox" :id="'terms_' + idx" v-model="acceptedTerms" required
                                        class="h-4 w-4 rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-blue-500 focus:ring-blue-500">
                                </div>
                                <div class="ms-3 text-sm leading-6">
                                    <label :for="'terms_' + idx" class="font-medium text-gray-700 dark:text-gray-300">
                                        @if (config('app.hosted'))
                                            {!! str_replace([':terms', ':privacy'], [
                                                '<a href="' . policy_url('terms') . '" target="_blank" class="text-blue-600 dark:text-blue-400 hover:underline"> ' . __('messages.terms_of_service') . '</a>',
                                                '<a href="' . policy_url('privacy') . '" target="_blank" class="text-blue-600 dark:text-blue-400 hover:underline">' . __('messages.privacy_policy') . '</a>'
                                            ], __('messages.i_accept_the_terms_and_privacy')) !!}
                                        @else
                                            {!! str_replace([':terms'], [
                                                '<a href="' . policy_url('terms', '/self-hosting-terms-of-service') . '" target="_blank" class="text-blue-600 dark:text-blue-400 hover:underline"> ' . __('messages.terms_of_service') . '</a>',
                                            ], __('messages.i_accept_the_terms')) !!}
                                        @endif
                                    </label>
                                </div>
                            </div>
                        </div>
                        @endif

                        <!-- Add buttons at the bottom of the left column -->
                        <div class="mt-12 flex justify-end gap-2">
                            {{-- In a list a row is done when all of it is: a series whose first
                                 date went in and whose third did not still needs its Save. --}}
                            <template v-if="listMode ? rowState(idx) === 'saved' : savedEvents[idx]">
                                <button v-if="!savedEventData[idx]?.is_curated && !{{ isset($isGuest) && $isGuest ? 'true' : 'false' }}" @click="handleEdit(idx)" type="button" class="px-4 py-2 {{ (isset($isGuest) && $isGuest) ? 'bg-blue-500 hover:bg-blue-600' : 'bg-[var(--brand-button-bg)] hover:bg-[var(--brand-button-bg-hover)]' }} text-white rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md">
                                    {{ __('messages.edit') }}
                                </button>
                                <button v-if="{{ auth()->check() ? 'true' : 'false' }}" @click="handleView(idx)" type="button" class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-all duration-200 hover:scale-105 hover:shadow-md">
                                    {{ __('messages.view') }}
                                </button>
                                <button v-if="!listMode" @click="handleClearForNext" type="button" class="px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition-all duration-200 hover:scale-105 hover:shadow-md">
                                    {{ __('messages.clear') }}
                                </button>
                            </template>
                            <template v-else>
                                <button @click="handleRemoveEvent(idx)" v-if="preview.parsed.length > 1" type="button" class="px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition-all duration-200 hover:scale-105 hover:shadow-md">
                                    {{ __('messages.remove') }}
                                </button>
                                <button @click="handleClear" type="button" v-if="preview.parsed.length == 1" class="px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-900 dark:text-gray-100 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition-all duration-200 hover:scale-105 hover:shadow-md">
                                    {{ __('messages.clear') }}
                                </button>
                                <button @click="saveRow(idx)" 
                                        type="button" 
                                        :disabled="savingEvents[idx] || !canSaveRow(idx)"
                                        :class="['px-4 py-2 rounded-lg transition-all duration-200',
                                            (savingEvents[idx] || !canSaveRow(idx))
                                                ? 'bg-gray-400 text-gray-200 cursor-not-allowed'
                                                : '{{ (isset($isGuest) && $isGuest) ? 'bg-blue-500 text-white hover:bg-blue-600' : 'bg-[var(--brand-button-bg)] text-white hover:bg-[var(--brand-button-bg-hover)]' }} hover:scale-105']">
                                    <span v-if="savingEvents[idx]" class="inline-flex items-center">
                                        <svg class="animate-spin -ms-1 me-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        {{ __('messages.saving') }}
                                    </span>
                                    <span v-else>{{ __('messages.save') }}</span>
                                </button>
                                <!--
                                <button v-if="isCurator && preview.parsed[idx].event_url && !preview.parsed[idx].is_curated && !{{ isset($isGuest) && $isGuest ? 'true' : 'false' }}" 
                                        @click="handleCurate(idx)" 
                                        type="button" 
                                        class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-colors">
                                    {{ __('messages.curate') }}
                                </button>
                                -->
                            </template>
                        </div>
                        



                    </div>
                    
                    <!-- Right column: Image -->
                    <div class="flex flex-col">
                        <div class="relative h-full flex flex-col">
                            <!-- Image preview -->
                            <div v-if="preview.parsed[idx].social_image" 
                                    class="flex-grow rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-800">
                                <img v-bind:src="getSocialImageUrl(preview.parsed[idx].social_image)" 
                                        class="object-contain w-full h-full" 
                                        alt="Event preview image">
                                
                                <!-- Remove image button -->
                                <button v-if="!isLoading"
                                        @click="removeImage(idx)"
                                        type="button"
                                        v-bind:disabled="savedEvents[idx]"
                                        style="width: 20px; height: 20px; min-width: 20px; min-height: 20px;"
                                        class="absolute top-2 end-2 bg-red-500 text-white rounded-full hover:bg-red-600 focus:outline-none disabled:opacity-50 disabled:cursor-not-allowed transition-all duration-200 hover:scale-105 flex items-center justify-center">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <!-- Drop zone -->
                            <div v-else-if="!savedEvents[idx]"
                                    @dragover.prevent="dragOver"
                                    @dragleave.prevent="dragLeave"
                                    @drop.prevent="(e) => handleDrop(e, idx)"
                                    @click="() => openFileSelector(idx)"
                                    v-bind:class="['flex-grow flex items-center justify-center rounded-lg border-2 border-dashed cursor-pointer', 
                                            isDragging ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/30' : 'border-gray-300 dark:border-gray-600']">
                                <div class="text-center py-10">
                                    <!-- Show loading spinner when uploading -->
                                    <template v-if="isUploadingImage === idx">
                                        <div class="relative mx-auto w-12 h-12">
                                            <div class="w-12 h-12 rounded-full bg-blue-500/30"></div>
                                            <div class="absolute top-0 left-0 w-12 h-12 rounded-full border-4 border-blue-500 border-t-transparent animate-spin"></div>
                                        </div>
                                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                                            {{ __('messages.uploading') }}...
                                        </p>
                                    </template>
                                    <!-- Default upload icon and text -->
                                    <template v-else>
                                        <svg class="mx-auto h-12 w-12 text-gray-400" stroke="currentColor" fill="none" viewBox="0 0 48 48">
                                            <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                            {{ __('messages.drag_drop_image') }}
                                        </p>

                                    </template>
                                </div>
                            </div>

                            <!-- Hidden file input -->
                            <input type="file" 
                                    v-bind:ref="'fileInput_' + idx"
                                    @change="(e) => handleFileSelect(e, idx)"
                                    accept="image/*"
                                    class="hidden">
                        </div>
                    </div>
                </div>

                <!-- YouTube Videos Section for Talent - Now below the form and image -->
                <div v-if="!savedEvents[idx] && preview.parsed[idx].performers && preview.parsed[idx].performers.length > 0" class="mt-6">
                    <div v-for="(performer, performerIdx) in preview.parsed[idx].performers" :key="performerIdx" class="my-4 bg-gray-50 dark:bg-gray-800 rounded-lg">
                        <!-- Only show YouTube video selection for the first performer when there are multiple performers -->
                        <div v-if="performerIdx === 0 && ! performer.talent_id">

                            <!-- Loading state -->
                            <div v-if="performer.searching" class="flex items-center space-x-2 text-sm text-gray-500 dark:text-gray-400">
                                <div class="animate-spin rounded-full h-3 w-3 border-b-2 border-blue-500"></div>
                                <span>{{ __('messages.searching_youtube') }}</span>
                            </div>

                            <!-- Videos grid - Now in two columns if there's room -->
                            <div v-else-if="performer.videos && performer.videos.length > 0" class="space-y-3">
                                <div class="text-xs text-gray-600 dark:text-gray-400 mb-2">
                                    {{ __('messages.results_for') }} "@{{ performer.name }}"
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 -mx-3 p-3">
                                    <div v-for="video in performer.videos.slice(0, 6)" :key="video.id" 
                                            class="border rounded-lg p-2 cursor-pointer hover:border-blue-300 transition-colors relative"
                                            :class="isVideoSelected(idx, performerIdx, video) ? 'border-blue-500 bg-blue-50 dark:bg-blue-900/30' : 'border-gray-200 dark:border-gray-600'"
                                            @click="selectVideo(idx, performerIdx, video)">
                                        <div class="flex items-center space-x-3">
                                            <div class="w-16 h-12 bg-gray-100 dark:bg-gray-700 rounded flex items-center justify-center relative flex-shrink-0">
                                                <img v-if="video.thumbnail" :src="video.thumbnail" :alt="video.title" class="w-full h-full object-cover rounded">
                                                <svg v-else class="h-6 w-6 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                                </svg>
                                            </div>
                                            
                                            <div class="flex-1 min-w-0">
                                                <h6 class="text-xs font-medium text-gray-900 dark:text-gray-100 truncate">@{{ video.title }}</h6>
                                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate">@{{ video.channelTitle }}</p>
                                                <div class="flex items-center space-x-3 text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                    <div class="flex items-center space-x-1">
                                                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                            <path d="M10 12a2 2 0 100-4 2 2 0 000 4z"/>
                                                            <path fill-rule="evenodd" d="M.458 10C1.732 5.943 5.522 3 10 3s8.268 2.943 9.542 7c-1.274 4.057-5.064 7-9.542 7S1.732 14.057.458 10zM14 10a4 4 0 11-8 0 4 4 0 018 0z" clip-rule="evenodd"/>
                                                        </svg>
                                                        <span>@{{ formatNumber(video.viewCount) }}</span>
                                                    </div>
                                                    <div class="flex items-center space-x-1">
                                                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                            <path fill-rule="evenodd" d="M3.172 5.172a4 4 0 015.656 0L10 6.343l1.172-1.171a4 4 0 115.656 5.656L10 17.657l-6.828-6.829a4 4 0 010-5.656z" clip-rule="evenodd"/>
                                                        </svg>
                                                        <span>@{{ formatNumber(video.likeCount) }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <!-- Watch button -->
                                            <a :href="video.url" target="_blank" 
                                                class="inline-flex items-center text-xs text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 font-medium transition-colors flex-shrink-0"
                                                @click.stop>
                                                <svg class="w-3 h-3 me-1" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
                                                </svg>
                                                Watch
                                            </a>
                                        </div>
                                        
                                        <!-- Selection indicator -->
                                        <div v-if="isVideoSelected(idx, performerIdx, video)" class="absolute top-2 end-2">
                                            <div class="bg-blue-500 text-white rounded-full w-5 h-5 flex items-center justify-center">
                                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                                </svg>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Error state -->
                            @if (auth()->user() && auth()->user()->isAdmin())
                            <div v-else-if="performer.error" class="text-xs text-red-600 dark:text-red-400">
                                @{{ performer.error }}
                            </div>
                            @endif

                        </div>
                    </div>
                </div>
            </div>
            </template>
        </div>

        @unless ($isGuestPage)
        {{-- Sticky, not fixed: it stays with the list and leaves the rest of the page alone. --}}
        <div v-if="listMode" v-cloak class="ap-card sticky bottom-0 z-10 mt-4 flex flex-wrap items-center justify-between gap-4 rounded-xl p-4">
            <div class="min-w-0 flex-1" role="status" aria-live="polite">
                <template v-if="isAddingAll">
                    <div class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300" v-text="progressLabel"></div>
                    <div class="h-2.5 w-full rounded-full bg-gray-200 dark:bg-gray-700" role="progressbar" aria-valuemin="0" :aria-valuemax="addProgress.total" :aria-valuenow="addProgress.done">
                        <div class="h-2.5 rounded-full bg-[var(--brand-button-bg)] transition-all duration-300" :style="{ width: (addProgress.total ? Math.round(addProgress.done / addProgress.total * 100) : 0) + '%' }"></div>
                    </div>
                </template>
                <p v-else-if="addSummary" class="text-sm text-gray-700 dark:text-gray-300" v-text="summaryLabel"></p>
                <p v-else class="text-sm text-gray-500 dark:text-gray-400" v-text="selectedLabel"></p>
            </div>
            <button type="button" @click="addSelected" :disabled="isAddingAll || allDone || selectedCount === 0"
                    :class="['inline-flex items-center justify-center gap-2 rounded-lg px-4 py-3 text-base font-semibold shadow-sm transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-800',
                        (isAddingAll || allDone || selectedCount === 0)
                            ? 'cursor-not-allowed bg-gray-300 text-gray-500 dark:bg-gray-600 dark:text-gray-400'
                            : 'bg-[var(--brand-button-bg)] text-white hover:bg-[var(--brand-button-bg-hover)] hover:shadow-md']">
                <svg v-if="allDone" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                </svg>
                <span v-text="addLabel"></span>
            </button>
        </div>
        @endunless

</form>

@unless ($isGuestPage)
{{-- "Keep this link in sync": the address the page read, handed to the feed's own check. --}}
<form method="post" id="feed-keep-form" action="{{ route('role.feeds.check', ['subdomain' => $role->subdomain]) }}" hidden>
    @csrf
    <input type="hidden" name="address" id="feed-keep-address">
</form>
@endunless

{{-- The one data island of the import page's script (resources/js/pages/event-import.js, which the
     layout loads ahead of resources/js/app.js: `page_vite_entries` where this branch begins). Every
     value the server wrote into that script, as it was written there: plain properties for words,
     flags and addresses, a getter for each other json value so every read builds a fresh one, as the
     inline literal did, and a value printed under a directive is printed under the same directive. A
     module is deferred, so this runs before it. --}}
                        @php
                            // Recomputed rather than reusing $isGuestImport from the markup above:
                            // that block sits inside the preview card, so its scope is not
                            // guaranteed to have run by the time this script renders.
                            $seedCustomFields = (isset($isGuest) && $isGuest)
                                ? (new \App\Services\Schedules\ScheduleCustomFields($role))->getRequestFormCustomFields()
                                : (new \App\Services\Schedules\ScheduleCustomFields($role))->getEventCustomFields();
                        @endphp
<script {!! nonce_attr() !!}>
window.EventImportConfig = {
    isCurator: {{ $role->isCurator() ? 'true' : 'false' }},
    isGuestPage: {{ $isGuestPage ? 'true' : 'false' }},
    feedsAllowed: {{ ! $isGuestPage && \App\Models\EventFeed::allowedFor($role) ? 'true' : 'false' }},
    linksOnly: {{ $linksOnly ? 'true' : 'false' }},
    use24hr: {{ $use24hr ? 'true' : 'false' }},
    parseUrl: '{{ isset($isGuest) && $isGuest ? route("event.guest_parse", ["subdomain" => $role->subdomain]) : route("event.parse", ["subdomain" => $role->subdomain]) }}',
    isGuest: {{ isset($isGuest) && $isGuest ? 'true' : 'false' }},
    defaultCurrency: '{{ $defaultCurrency }}',
    defaultCouponDiscountType: '{{ \App\Models\Event::DEFAULT_COUPON_DISCOUNT_TYPE }}',
    languageCode: '{{ $role->language_code }}',
    curatorCity: @json($role->isCurator() ? (string) $role->city : ''),
    importUrl: '{{ isset($isGuest) && $isGuest ? route("event.guest_import.store", ["subdomain" => $role->subdomain]) : route("event.import", ["subdomain" => $role->subdomain]) }}',
    countryCode: '{{ $role->country_code }}',
    curatorListing: @json((bool) ($role->isCurator() && !isset($isGuest))),
    tmpImageUrl: `{{ route('event.tmp_image', ['filename' => '']) }}`,
    uploadImageUrl: '{{ isset($isGuest) && $isGuest ? route("event.guest_upload_image", ["subdomain" => $role->subdomain]) : route("event.upload_image", ["subdomain" => $role->subdomain]) }}',
    guestSearchYoutubeUrl: `{{ route('role.guest_search_youtube', ['subdomain' => $role->subdomain]) }}`,
    searchYoutubeUrl: `{{ route('role.search_youtube', ['subdomain' => $role->subdomain]) }}`,
@if ($role->isCurator() && !isset($isGuest))
    curatorId: '{{ \App\Utils\UrlUtils::encodeId($role->id) }}',
@endif
    t: {
        import_read_link: @json(__('messages.import_read_link'), JSON_UNESCAPED_UNICODE),
        import_read_flyer: @json(__('messages.import_read_flyer'), JSON_UNESCAPED_UNICODE),
        import_read_text: @json(__('messages.import_read_text'), JSON_UNESCAPED_UNICODE),
        import_reading_host: @json(__('messages.import_reading_host', ['host' => '__HOST__']), JSON_UNESCAPED_UNICODE),
        import_reading: @json(__('messages.import_reading'), JSON_UNESCAPED_UNICODE),
        import_selected_count: @json(__('messages.import_selected_count', ['selected' => '__S__', 'total' => '__T__']), JSON_UNESCAPED_UNICODE),
        import_added_all: @json(__('messages.import_added_all', ['count' => '__N__']), JSON_UNESCAPED_UNICODE),
        import_add_one: @json(__('messages.import_add_one'), JSON_UNESCAPED_UNICODE),
        import_add_many: @json(__('messages.import_add_many', ['count' => '__N__']), JSON_UNESCAPED_UNICODE),
        import_saving_progress: @json(__('messages.import_saving_progress', ['done' => '__D__', 'total' => '__T__']), JSON_UNESCAPED_UNICODE),
        import_added_summary: @json(__('messages.import_added_summary', ['added' => '__A__', 'failed' => '__F__']), JSON_UNESCAPED_UNICODE),
        import_added_all2: @json(__('messages.import_added_all', ['count' => '__A__']), JSON_UNESCAPED_UNICODE),
        import_stopped_daily_limit: @json(__('messages.import_stopped_daily_limit'), JSON_UNESCAPED_UNICODE),
        import_found_in_calendar: @json(__('messages.import_found_in_calendar', ['calendar' => '__C__', 'count' => '__N__']), JSON_UNESCAPED_UNICODE),
        import_found_on_host: @json(__('messages.import_found_on_host', ['host' => '__H__', 'count' => '__N__']), JSON_UNESCAPED_UNICODE),
        import_found_events: @json(__('messages.import_found_events', ['count' => '__N__']), JSON_UNESCAPED_UNICODE),
        import_times_shown_in: @json(__('messages.import_times_shown_in', ['timezone' => '__Z__']), JSON_UNESCAPED_UNICODE),
        import_already_on_schedule: @json(__('messages.import_already_on_schedule', ['count' => '__N__']), JSON_UNESCAPED_UNICODE),
        import_showing_next: @json(__('messages.import_showing_next', ['shown' => '__S__', 'found' => '__F__']), JSON_UNESCAPED_UNICODE),
        import_text_truncated: @json(__('messages.import_text_truncated'), JSON_UNESCAPED_UNICODE),
        import_calendar_truncated: @json(__('messages.import_calendar_truncated'), JSON_UNESCAPED_UNICODE),
        import_unreadable_left_out: @json(__('messages.import_unreadable_left_out', ['count' => '__N__']), JSON_UNESCAPED_UNICODE),
        import_one_time_copy_google: @json(__('messages.import_one_time_copy_google'), JSON_UNESCAPED_UNICODE),
        import_one_time_copy: @json(__('messages.import_one_time_copy'), JSON_UNESCAPED_UNICODE),
        import_repeats_daily: @json(__('messages.import_repeats_daily'), JSON_UNESCAPED_UNICODE),
        import_repeats_weekly: @json(__('messages.import_repeats_weekly', ['days' => '__D__']), JSON_UNESCAPED_UNICODE),
        import_repeats_every_n_weeks: @json(__('messages.import_repeats_every_n_weeks', ['count' => '__N__', 'days' => '__D__']), JSON_UNESCAPED_UNICODE),
        import_repeats_yearly: @json(__('messages.import_repeats_yearly'), JSON_UNESCAPED_UNICODE),
        import_repeats_monthly: @json(__('messages.import_repeats_monthly'), JSON_UNESCAPED_UNICODE),
        import_repeats_until: @json(__('messages.import_repeats_until', ['date' => '__U__']), JSON_UNESCAPED_UNICODE),
        import_all_day: @json(__('messages.import_all_day'), JSON_UNESCAPED_UNICODE),
        import_series_dates: @json(__('messages.import_series_dates', ['count' => '__N__', 'date' => '__D__']), JSON_UNESCAPED_UNICODE),
        import_local_time: @json(__('messages.import_local_time', ['timezone' => '__Z__']), JSON_UNESCAPED_UNICODE),
        import_row_incomplete: @json(__('messages.import_row_incomplete'), JSON_UNESCAPED_UNICODE),
        import_already_listed: @json(__('messages.import_already_listed'), JSON_UNESCAPED_UNICODE),
        import_row_meeting_details: @json(__('messages.import_row_meeting_details'), JSON_UNESCAPED_UNICODE),
        import_row_email_thread: @json(__('messages.import_row_email_thread'), JSON_UNESCAPED_UNICODE),
        event_created: @json(__("messages.event_created")),
        google_import_load_failed: @json(__('messages.google_import_load_failed'), JSON_UNESCAPED_UNICODE),
        ai_rate_limit: @json(__('messages.ai_rate_limit'), JSON_UNESCAPED_UNICODE),
        not_authorized: @json(__('messages.not_authorized'), JSON_UNESCAPED_UNICODE),
        error_occurred: @json(__('messages.error_occurred'), JSON_UNESCAPED_UNICODE),
        error: @json(__('messages.error')),
        too_many_attempts: @json(__('messages.too_many_attempts')),
        import_clear_unsaved: @json(__('messages.import_clear_unsaved'), JSON_UNESCAPED_UNICODE),
        invalid_image_type: @json(__("messages.invalid_image_type")),
        image_size_warning: @json(__("messages.image_size_warning")),
        error_uploading_image: @json(__("messages.error_uploading_image")),
        confirm_remove_event: @json(__("messages.confirm_remove_event")),
        event_removed: @json(__("messages.event_removed")),
        event_added_to_schedule: @json(__("messages.event_added_to_schedule")),
        error_adding_event: @json(__("messages.error_adding_event")),
        curate_event: @json(__("messages.curate_event")),
        error_curating_event: @json(__("messages.error_curating_event")),
        all_events_processed: @json(__("messages.all_events_processed")),
        events_processed_with_errors: @json(__("messages.events_processed_with_errors")),
        events_skipped: @json(__("messages.events_skipped")),
        import_image_too_large: @json(__("messages.import_image_too_large"), JSON_UNESCAPED_UNICODE),
        no_videos_found: @json(__("messages.no_videos_found")),
        error_searching_videos: @json(__("messages.error_searching_videos")),
    },
    get importFields() { return @json($role->import_config['fields'] ?? []); },
    get requiredFields() { return @json($role->import_config['required_fields'] ?? []); },
    get groups() { return @json(($role->groups ?? collect())->map(fn($g) => ['id' => \App\Utils\UrlUtils::encodeId($g->id), 'name' => $g->translatedName()])); },
    get source() { return @json($googleSource && request('source') === 'google' ? 'google' : 'box'); },
    get googleConnected() { return @json($googleSource && (bool) auth()->user()->google_token); },
    get googleError() { return @json($googleSource ? session('google_import_error') : null, JSON_UNESCAPED_UNICODE); },
    get venues() { return @json($venues ?? []); },
    get captureTimezone() { return @json($role->captureTimezone()); },
    get roleCity() { return @json($role->city); },
    get importDoneUrl() { return @json(route('event.import_done', ['subdomain' => $role->subdomain])); },
    get googleCalendarsUrl() { return @json($googleSource ? route('google.calendar.import_calendars', ['subdomain' => $role->subdomain]) : null); },
    get googleEventsUrl() { return @json($googleSource ? route('google.calendar.import_events', ['subdomain' => $role->subdomain]) : null); },
    get seedCustomFields() { return @json($seedCustomFields); },
    get curateUrl() { return @json(route('event.curate', ['subdomain' => $role->subdomain, 'hash' => '--hash--'])); },
};
</script>
@endif