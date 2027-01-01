<section>
    @include('profile.partials.heading')
    <p class="form-kit-lead">{{ __('messages.update_your_accounts_profile_information_and_email_address') }}</p>

    @include('profile.partials.notice', ['noticeDemo' => true])

    {{-- Saved by the floating bar under this card (partials/form-save-bar, placed by profile/edit
         beside the card and tied to this form by its id), as the other forms are. --}}
    <form id="profile-info-form" method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data">
        @csrf
        @method('patch')

        {{-- Always on the page: these used to be the General tab. A link that points at one of
             them (the unsubscribe page, the boost form's "add a phone") needs no tab opened. --}}
        <div id="profile-tab-general" class="form-kit-fields space-y-6">
            {{-- 2026-11 redesign: who you are as two fields to a row from a tablet up. --}}
            <div class="grid gap-6 sm:grid-cols-2">
            <div>
                <x-input-label for="name" :value="__('messages.name')" />
                <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)"
                    required autofocus autocomplete="name" :disabled="is_demo_mode()" />
                <x-input-error class="mt-2" :messages="$errors->get('name')" />
            </div>

            <div>
                <x-input-label for="email" :value="__('messages.email')" />
                <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                    :value="old('email', $user->email)" required autocomplete="username" :disabled="is_demo_mode()" />
                <x-input-error class="mt-2" :messages="$errors->get('email')" />

            </div>
            </div>

            <div class="grid gap-6 sm:grid-cols-2">

            {{-- With no SMS service on a selfhosted site nothing is ever sent to a number, so none is
                 asked for; one that is stored can still be changed or taken off. --}}
            @if (config('app.hosted') || $user->phone || $errors->has('phone') || \App\Services\Messaging\SmsService::isConfigured())
            <div id="phone-field">
                <x-input-label for="phone" :value="__('messages.phone_number')" optional />
                <x-phone-input name="phone" :value="old('phone', $user->phone)" :disabled="is_demo_mode()" />
                <x-input-error class="mt-2" :messages="$errors->get('phone')" />

                @if (!is_demo_mode() && config('app.hosted'))
                    @if ($user->phone && !$user->hasVerifiedPhone())
                    <div id="phone-verify-section" class="mt-3" data-no-dirty>
                        @include('profile.partials.notice', ['noticeText' => __('messages.your_phone_is_unverified'), 'noticeClass' => 'mb-0'])

                        @if (\App\Services\Messaging\SmsService::isConfigured())
                        <div id="phone-verify-ui" class="mt-2">
                            <button type="button" id="phone-send-code-btn" class="event-link">
                                {{ __('messages.click_here_to_verify_phone') }}
                            </button>
                            <p id="phone-sms-consent" class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.sms_verify_consent', ['app' => config('app.name')]) }}</p>

                            <div id="phone-code-input" style="display: none;" class="mt-2 flex items-center gap-2">
                                <input type="text" id="phone-verification-code" maxlength="6" placeholder="000000" inputmode="numeric" autocomplete="one-time-code"
                                    aria-label="{{ __('messages.verify') }}"
                                    class="w-28 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-center tracking-widest" />
                                <x-secondary-button id="phone-verify-code-btn">{{ __('messages.verify') }}</x-secondary-button>
                            </div>

                            <p id="phone-verify-message" class="mt-2 text-sm" style="display: none;" role="status"></p>
                        </div>
                        @endif
                    </div>
                    @endif
                @endif
            </div>
            @endif

            @if (isset($editorRoles) && $editorRoles->count() > 1)
            <div>
                <x-input-label for="default_role_id" :value="__('messages.default_schedule')" />
                <select name="default_role_id" id="default_role_id" {{ is_demo_mode() ? 'disabled' : '' }}
                    class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                    <option value="">{{ __('messages.none') }}</option>
                    @foreach ($editorRoles as $editorRole)
                    <option value="{{ $editorRole->id }}" {{ old('default_role_id', $user->default_role_id) == $editorRole->id ? 'selected' : '' }}>
                        {{ $editorRole->name }} ({{ $editorRole->subdomain }})
                    </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('messages.default_schedule_help') }}</p>
                <x-input-error class="mt-2" :messages="$errors->get('default_role_id')" />
            </div>
            @endif
            </div>

            <div>
                <x-input-label :value="__('messages.profile_image')" />
                <input id="profile_image" name="profile_image" type="file" class="hidden"
                    accept="image/png, image/jpeg" data-file-trigger="profile_image" data-filename-target="profile_image_filename" data-preview-target="profile_image_preview" />
                <div id="profile_image_choose" style="{{ $user->profile_image_url ? 'display:none' : '' }}">
                    @php
                        // The person's initials stand in for a picture not chosen yet (the 2026-11 redesign).
                        $initials = collect(preg_split('/\s+/u', trim((string) $user->name)))->filter()->take(2)
                            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
                    @endphp
                    <div class="mt-2 flex items-center gap-4">
                        <span class="flex h-14 w-14 flex-none items-center justify-center rounded-xl bg-[var(--brand-blue-a20)] text-lg font-bold text-[var(--brand-blue)]" aria-hidden="true" v-pre>{{ $initials }}</span>
                        <div class="min-w-0">
                        <button type="button" data-trigger-file-input="profile_image"
                            class="form-kit-file focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
                            {{ __('messages.choose_file') }}
                        </button>
                        <span id="profile_image_filename" class="text-sm text-gray-500 dark:text-gray-400"></span>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('messages.square_images_work_best') }}</p>
                        </div>
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('profile_image')" />
                    @include('profile.partials.notice', ['noticeId' => 'profile_image_size_warning', 'noticeClass' => 'mt-3 mb-0', 'noticeHidden' => true, 'noticeText' => ''])
                </div>

                <div id="profile_image_preview_clear" class="relative inline-block pt-3" style="display: none;">
                    <img id="profile_image_preview" src="" alt="{{ __('messages.square_profile_image') }}" style="max-height:120px;" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                    <button type="button" data-clear-file-input="profile_image" data-clear-preview="profile_image_preview" data-clear-filename="profile_image_filename" style="width: 20px; height: 20px; min-width: 20px; min-height: 20px;" class="absolute top-1 -right-2 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center" aria-label="{{ __('messages.remove') }}">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>

                @if ($user->profile_image_url)
                <div id="profile_image_existing" class="relative inline-block mt-4 pt-1" data-show-on-delete="profile_image_choose">
                    <img src="{{ $user->profile_image_url }}" alt="{{ __('messages.square_profile_image') }}" style="max-height:120px" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                    <button type="button"
                        data-delete-image-url="{{ route('profile.delete_image') }}"
                        data-delete-image-token="{{ csrf_token() }}"
                        data-delete-image-parent="true"
                        aria-label="{{ __('messages.remove') }}"
                        style="width: 20px; height: 20px; min-width: 20px; min-height: 20px;"
                        class="absolute -top-2 -right-2 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
                {{-- A delete that failed says so here; it used to raise an alert(). --}}
                <p id="profile_image_error" class="mt-2 text-sm text-red-600 dark:text-red-400" role="alert" hidden></p>
                @endif
            </div>

            {{-- The three switches about what the app sends you and asks you, together under one
                 heading and after the fields that say who you are. Two of them used to sit between
                 Email and Phone, and the third in Localization, which it has nothing to do with. --}}
            <div id="profile-preferences" class="space-y-6 toggles-end">
                <p class="event-group-label">{{ __('messages.settings_preferences') }}</p>
            {{-- users.is_subscribed: the account-wide opt-out the signed unsubscribe link in our
                 emails sets. Without this there was no way back once somebody clicked it. Always
                 on the page, never inside a row, because the unsubscribe page's "turn emails back
                 on" link lands here. --}}
            <div>
                <x-toggle name="is_subscribed" label="{{ __('messages.email_updates') }}"
                    help="{{ __(\App\Services\Mail\InstallMail::sends() ? 'messages.email_updates_help' : 'messages.no_mail_email_updates') }}"
                    checked="{{ old('is_subscribed', $user->is_subscribed) }}" />
            </div>

            {{-- users.suggestions_off_at: the dashboard's "Turn off suggestions", and the way
                 back on. Beside "Email updates", which is the switch for the reminder emails
                 that ask the same things: this one is about what the app shows, and stops no
                 mail. Only for somebody who edits a schedule: nobody else is
                 ever suggested anything. The wrapper carries the id (the toggle component puts
                 its attributes on a hidden checkbox) for the page's highlight script. --}}
            @if (isset($editorRoles) && $editorRoles->isNotEmpty())
            <div id="suggestions-field">
                <x-toggle name="show_suggestions" label="{{ __('messages.suggestions_toggle') }}"
                    help="{{ __('messages.suggestions_toggle_help') }}"
                    checked="{{ old('show_suggestions', $user->wantsSuggestions()) }}" />
            </div>
            @endif

                <div>
                    <x-toggle name="ask_before_following" label="{{ __('messages.ask_before_following') }}"
                        help="{{ __('messages.settings_ask_before_following_help') }}"
                        checked="{{ old('ask_before_following', ! $user->follow_consent_dismissed) }}" />
                </div>
            </div>
        </div>

        {{-- Rows that open in place, where three more tabs used to be. Each says what it holds, so
             the language or the time format can be read without opening anything. --}}
        <div class="event-subrows">
            <x-form-row group="profile" tab="localization" class="profile-tab" :title="__('messages.localization')" :summary="$settingsLocalization" />
            <div id="profile-tab-localization" class="event-subrow-body" hidden>
                <div class="form-kit-fields space-y-6">
                    <div>
                        <x-input-label for="timezone" :value="__('messages.timezone')" />
                        <select name="timezone" id="timezone" required {{ is_demo_mode() ? 'disabled' : '' }} data-searchable
                            class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                            <x-timezone-options :selected="old('timezone', $user->timezone)" />
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('timezone')" />
                    </div>

                    <div>
                        <x-input-label for="language_code" :value="__('messages.language')" />
                        {{-- old() first: a save refused over another field used to bring this back
                             on the stored language, and the next save kept that. $settingsLanguage
                             is the stored one, or the language the page is in when the stored one
                             is not in the list: with nothing marked the browser offers the first
                             of the list, and a save about something else would store it. --}}
                        <select name="language_code" id="language_code" required {{ is_demo_mode() ? 'disabled' : '' }}
                            class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                            @foreach(config('app.supported_languages') as $key => $value)
                            <option value="{{ $key }}" {{ old('language_code', $settingsLanguage) == $key ? 'selected' : '' }}>{{ __('messages.' . $value) }}</option>
                            @endforeach
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('language_code')" />
                    </div>

                    <div>
                        <x-toggle name="use_24_hour_time" label="{{ __('messages.use_24_hour_time_format') }}"
                            checked="{{ old('use_24_hour_time', uses_24_hour_time($user, null)) }}" />
                    </div>

                </div>
            </div>

            {{-- Appearance holds no named inputs: the theme is stored in localStorage, per device,
                 so nothing here belongs in the profile POST, and its summary is written by the
                 script below from the picker itself. The picker is the same component the sidebar
                 footer's theme popover renders; markup, styling and its driver ship with it. --}}
            <x-form-row group="profile" tab="appearance" class="profile-tab" :title="__('messages.appearance')" />
            <div id="profile-tab-appearance" class="event-subrow-body" hidden data-no-dirty>
                <div class="max-w-md">
                    <x-theme-picker tone="surface" headings="full" />
                </div>
            </div>

            {{-- Offered only while the accessibility widget is hidden on this device (the script
                 below reads that from localStorage), since all it holds is the way to bring it back. --}}
            <x-form-row group="profile" tab="accessibility" id="profile-tab-nav-accessibility" class="profile-tab" hidden
                :title="__('accessibility.footer_link')" :summary="__('accessibility.settings_widget_hidden_note')" />
            <div id="profile-tab-accessibility" class="event-subrow-body" hidden data-no-dirty>
                <x-secondary-button id="accessibility-widget-show">{{ __('accessibility.settings_show_widget') }}</x-secondary-button>
            </div>
        </div>
    </form>
</section>

{{-- The card's script is resources/js/pages/profile-card.js, named on the request so layouts/app
     loads it ahead of app.js; what the server tells it is this island. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/profile-card.js']));
    $profileCardConfig = [
        'savedPhone' => (string) $user->phone,
        'csrf' => csrf_token(),
        'sendCodeUrl' => route('phone.send_code'),
        'verifyCodeUrl' => route('phone.verify_code'),
        't' => [
            'imageSizeWarning' => __('messages.image_size_warning'),
            'imageNotSquare' => __('messages.image_not_square'),
            'areYouSure' => __('messages.are_you_sure'),
            'failedToDeleteImage' => __('messages.failed_to_delete_image'),
            'clickToVerifyPhone' => __('messages.click_here_to_verify_phone'),
            'savePhoneFirst' => __('messages.settings_save_phone_first'),
            'anErrorOccurred' => __('messages.an_error_occurred'),
            'hour24' => __('messages.settings_24_hour'),
            'hour12' => __('messages.settings_12_hour'),
        ],
    ];
@endphp
<script {!! nonce_attr() !!}>
window.ProfileCardConfig = @json($profileCardConfig);
</script>

<script {!! nonce_attr() !!}>
document.addEventListener('DOMContentLoaded', function() {
    var row = document.getElementById('profile-tab-nav-accessibility');
    var btn = document.getElementById('accessibility-widget-show');
    var widgetHidden = false;
    try {
        widgetHidden = localStorage.getItem('es_a11y_hide_widget') === '1';
    } catch (e) {}

    if (widgetHidden && row) {
        row.hidden = false;
    }

    if (btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            try {
                localStorage.removeItem('es_a11y_hide_widget');
            } catch (err) {}
            window.location.reload();
        });
    }
});
</script>
