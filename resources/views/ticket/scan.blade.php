<x-app-admin-layout>

    <x-slot name="head">

        <script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>
        <script src="{{ asset('js/html5-qrcode.min.js') }}" {!! nonce_attr() !!}></script>

        {{-- The door scanner, used standing at a door on a phone. The camera sits in a square
             stage, and the answer is a card laid over the same square (grid stacking, so a long
             order can grow it): a solid band that says admit or not from across a room, then
             who it is and what they hold. The camera is driven with Html5Qrcode, the lower-level
             class of the bundled library, so none of its own buttons are drawn. The bands are
             state colours measured as large text on white ink (green-700 5.0:1, red-700 6.5:1,
             blue-700 6.7:1, slate-600 7.6:1) and dark ink on amber-400 (10:1), in both themes. --}}
        <style {!! nonce_attr() !!}>
            .scan-picker {
                margin-bottom: 1rem;
            }
            .scan-stage {
                display: grid;
                width: 100%;
                max-width: 28rem;
                margin-inline: auto;
            }
            .scan-stage > * {
                grid-area: 1 / 1;
                min-width: 0;
            }
            .scan-camera {
                display: flex;
                align-items: center;
                justify-content: center;
                aspect-ratio: 1 / 1;
                overflow: hidden;
                border-radius: 1rem;
                background: #0b0b0d;
            }
            {{-- Under an answer the paused camera folds away, so the card is the size of what it
                 says. Only its box is clipped: the video keeps its size, so resuming does not
                 move the library's scanning frame. --}}
            .scan-stage.has-result .scan-camera {
                visibility: hidden;
                aspect-ratio: auto;
                height: 0;
            }
            #reader {
                width: 100%;
                border: 0 !important;
            }
            #reader video {
                display: block;
                width: 100% !important;
                height: auto !important;
            }
            .scan-overlay {
                position: relative;
                z-index: 2;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 1rem;
                padding: 1.5rem;
                border-radius: 1rem;
                text-align: center;
                color: #e5e7eb;
            }
            .scan-overlay > svg {
                width: 2.5rem;
                height: 2.5rem;
                color: #9ca3af;
            }
            .scan-overlay p {
                margin: 0;
                max-width: 22rem;
                font-size: 0.9375rem;
                line-height: 1.375rem;
            }
            .scan-hint {
                position: relative;
                z-index: 2;
                align-self: end;
                justify-self: center;
                margin: 0 0.75rem 0.875rem;
                border-radius: 999px;
                padding: 0.375rem 0.875rem;
                background: rgba(0, 0, 0, 0.6);
                font-size: 0.8125rem;
                line-height: 1.25rem;
                text-align: center;
                color: #fff;
                pointer-events: none;
            }
            .scan-result {
                position: relative;
                z-index: 3;
                align-self: stretch;
                display: flex;
                flex-direction: column;
                overflow: hidden;
                border: 1px solid rgb(var(--ap-border));
                border-radius: 1rem;
                background: rgb(var(--ap-surface));
                box-shadow: var(--ap-shadow-card);
            }
            .scan-band {
                display: flex;
                align-items: center;
                gap: 0.75rem;
                padding: 1rem 1.25rem;
                color: #fff;
            }
            .scan-band > svg {
                flex: none;
                width: 2rem;
                height: 2rem;
            }
            .scan-band-title {
                flex: 1;
                min-width: 0;
                margin: 0;
                font-size: 1.5rem;
                line-height: 1.875rem;
                font-weight: 700;
                overflow-wrap: anywhere;
            }
            .scan-band-pill {
                flex: none;
                border-radius: 999px;
                padding: 0.25rem 0.625rem;
                background: rgba(255, 255, 255, 0.2);
                font-size: 0.875rem;
                font-weight: 600;
                white-space: nowrap;
            }
            .scan-result.is-success .scan-band { background: #15803d; }
            .scan-result.is-error .scan-band { background: #b91c1c; }
            .scan-result.is-info .scan-band { background: #1d4ed8; }
            .scan-result.is-neutral .scan-band { background: #475569; }
            .scan-result.is-warning .scan-band {
                background: #fbbf24;
                color: #451a03;
            }
            .scan-result.is-warning .scan-band-pill {
                background: rgba(69, 26, 3, 0.12);
            }
            .scan-body {
                display: flex;
                flex: 1;
                flex-direction: column;
                gap: 0.5rem;
                padding: 1rem 1.25rem 1.25rem;
            }
            .scan-body p {
                margin: 0;
            }
            .scan-reason {
                font-size: 1rem;
                line-height: 1.5rem;
                font-weight: 500;
                color: rgb(var(--ap-ink));
            }
            .scan-name {
                font-size: 1.25rem;
                line-height: 1.75rem;
                font-weight: 600;
                color: rgb(var(--ap-ink));
                overflow-wrap: anywhere;
            }
            .scan-label {
                font-size: 0.8125rem;
                color: rgb(var(--ap-ink-3));
            }
            .scan-big {
                font-size: 1.125rem;
                line-height: 1.625rem;
                font-weight: 600;
                color: rgb(var(--ap-ink));
                overflow-wrap: anywhere;
            }
            .scan-lines {
                display: flex;
                flex-direction: column;
                gap: 0.5rem;
                margin: 0;
                padding: 0;
                list-style: none;
                font-size: 1rem;
                color: rgb(var(--ap-ink-2));
            }
            .scan-seats {
                display: flex;
                flex-wrap: wrap;
                gap: 0.375rem;
                margin-top: 0.375rem;
            }
            .scan-seat {
                display: inline-flex;
                align-items: center;
                min-height: 2rem;
                border: 1px solid rgb(var(--ap-border-strong));
                border-radius: 0.5rem;
                padding: 0 0.625rem;
                font-size: 0.875rem;
                font-weight: 600;
                color: rgb(var(--ap-ink));
            }
            .scan-seat.is-used {
                border-color: #f59e0b;
                background: rgba(245, 158, 11, 0.12);
                color: #92400e;
            }
            .dark .scan-seat.is-used {
                color: #fcd34d;
            }
            .scan-meta {
                font-size: 0.875rem;
                line-height: 1.25rem;
                color: rgb(var(--ap-ink-3));
            }
            .scan-pass-badge {
                display: inline-flex;
                align-items: center;
                align-self: flex-start;
                gap: 0.25rem;
                border-radius: 999px;
                padding: 0.25rem 0.75rem;
                background: var(--ap-tint-2);
                font-size: 0.75rem;
                font-weight: 600;
                color: var(--brand-blue);
            }
            .scan-tools {
                display: flex;
                flex-wrap: wrap;
                justify-content: center;
                gap: 0.5rem;
                margin-top: 0.75rem;
            }
            .scan-tools .page-tool[aria-pressed="false"] {
                color: rgb(var(--ap-ink-3));
            }
            .scan-actions {
                max-width: 28rem;
                margin-inline: auto;
            }
            .scan-countdown {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 1.5rem;
                height: 1.5rem;
                margin-inline-start: 0.5rem;
                border-radius: 999px;
                background: rgba(255, 255, 255, 0.25);
                font-size: 0.875rem;
                font-variant-numeric: tabular-nums;
            }
            @media (max-width: 639.98px) {
                {{-- The camera's hint says the same, and on a phone every line above the camera
                     pushes it further down. --}}
                .scan-page .page-lead {
                    display: none;
                }
                {{-- A thumb's reach on a phone: the next step stays at the bottom of the screen
                     however long the order is. --}}
                .scan-actions {
                    position: sticky;
                    bottom: 0;
                    z-index: 5;
                    max-width: none;
                    margin: 1rem -1.25rem -1.25rem;
                    border-top: 1px solid rgb(var(--ap-border));
                    border-radius: 0 0 0.75rem 0.75rem;
                    padding: 0.75rem 1.25rem calc(0.75rem + env(safe-area-inset-bottom));
                    background: rgb(var(--ap-surface));
                }
            }
            @media (prefers-reduced-motion: no-preference) {
                .scan-result {
                    animation: scan-result-in 0.16s ease-out;
                }
                @keyframes scan-result-in {
                    from {
                        opacity: 0;
                        transform: scale(0.98);
                    }
                }
            }
        </style>

    </x-slot>

    @php
        // Everything the script says, in one value: @json splits its argument on commas, so it is
        // handed a bare variable (CLAUDE.md, "Never hand @json an expression with a comma").
        $scanStrings = [
            'checking' => __('messages.scan_checking'),
            'checked_in' => __('messages.scan_checked_in'),
            'not_checked_in' => __('messages.scan_not_checked_in'),
            'already' => __('messages.scan_already_checked_in'),
            'first_scanned_at' => __('messages.scan_first_scanned_at'),
            'other_event' => __('messages.scan_other_event'),
            'other_date' => __('messages.scan_other_date'),
            'scanning_for' => __('messages.scan_scanning_for'),
            'overdue_title' => __('messages.installment_door_title'),
            'overdue_sub' => __('messages.installment_door_sub'),
            'could_not_check' => __('messages.scan_could_not_check'),
            'offline' => __('messages.scan_offline'),
            'server_error' => __('messages.scan_server_error'),
            'signed_out' => __('messages.scan_signed_out'),
            'invalid_qr' => __('messages.invalid_ticket_qr_code'),
            'ticket_line' => __('messages.scan_ticket_line'),
            'camera' => [
                'blocked' => __('messages.scan_camera_blocked'),
                'missing' => __('messages.scan_camera_missing'),
                'busy' => __('messages.scan_camera_busy'),
                'insecure' => __('messages.scan_camera_insecure'),
                'unsupported' => __('messages.scan_camera_unsupported'),
            ],
            'pass' => [
                'season_pass' => __('messages.season_pass'),
                'subscription' => __('messages.subscription'),
                'valid' => __('messages.pass_welcome_checked_in'),
                'already_today' => __('messages.pass_already_checked_in_today'),
                'no_event_today' => __('messages.pass_no_event_today'),
                'too_early' => __('messages.pass_valid'),
                'event_over' => __('messages.pass_event_over'),
                'limit_reached' => __('messages.pass_limit_reached'),
                'expired' => __('messages.pass_expired'),
                'not_covered' => __('messages.pass_not_covered'),
                'all_admits_used' => __('messages.pass_all_admits_used'),
                'no_room' => __('messages.pass_no_room_for_guest'),
                'visit_x_of_n' => __('messages.pass_visit_x_of_n'),
                'unlimited' => __('messages.pass_unlimited_visits'),
                'one_per_event' => __('messages.pass_one_per_event'),
                'admitted_x_of_n' => __('messages.pass_admitted_x_of_n'),
                'all_guests_admitted' => __('messages.pass_all_guests_admitted'),
                'entered_at' => __('messages.pass_entered_at'),
                'check_in_opens' => __('messages.pass_check_in_opens_at'),
                'next_event' => __('messages.pass_next_event'),
                'valid_until' => __('messages.pass_valid_until'),
            ],
        ];
        $secondaryButton = 'ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800';
    @endphp

    <div class="page-shell page-col is-narrow scan-page">
        <x-page-header :title="__('messages.scan_ticket')" :lead="__('messages.scan_lead')"
                       :back="route('sales')" :back-label="__('messages.sales')">
            {{-- The check-in dashboard is Pro and hidden below it, as on the Sales page. Scanning is not. --}}
            @if ($hasPro ?? false)
            <x-slot name="actions">
                <x-secondary-link :href="route('checkin.index')">{{ __('messages.checkin_dashboard') }}</x-secondary-link>
            </x-slot>
            @endif
        </x-page-header>

        @include('partials.team-access-notice', ['roles' => $planBlockedRoles])

        <div id="app">
            <div class="ap-card rounded-xl page-card">

                {{-- Which event the door is for. A pass is redeemed at it, and an ordinary ticket for
                     another event or another night of it stops for "Admit anyway". --}}
                @if (!empty($events) && count($events) > 0)
                <div class="scan-picker">
                    <p class="page-card-title mb-2">{{ __('messages.scanning_at_event') }}</p>
                    <x-event-selector />
                </div>
                @endif

                <div :class="['scan-stage', result ? 'has-result' : '']">
                    {{-- The library draws inside #reader, so nothing here is ever bound or removed
                         by Vue: a redraw must not take its video away. --}}
                    <div class="scan-camera">
                        <div id="reader"></div>
                    </div>

                    <div v-if="camera === 'idle'" class="scan-overlay">
                        <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z" /></svg>
                        <x-brand-button v-on:click="startCamera">{{ __('messages.scan_start_camera') }}</x-brand-button>
                    </div>

                    <div v-else-if="camera === 'starting'" class="scan-overlay" role="status">
                        <svg class="animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                        <span class="sr-only">{{ __('messages.loading') }}</span>
                    </div>

                    <div v-else-if="camera === 'error'" class="scan-overlay" role="alert">
                        <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" /></svg>
                        <p>@{{ t.camera[cameraError] || t.camera.busy }}</p>
                        <x-brand-button v-if="cameraError !== 'insecure' && cameraError !== 'unsupported'" v-on:click="startCamera">{{ __('messages.try_again') }}</x-brand-button>
                    </div>

                    <p v-if="camera === 'scanning' && !result" class="scan-hint">{{ __('messages.scan_point_camera') }}</p>

                    {{-- The answer. Tapping it holds a count that is running, so it can be read. --}}
                    <div v-if="result" :class="['scan-result', 'is-' + tone]" v-on:pointerdown="holdCountdown">
                        <div class="scan-band">
                            <svg v-if="result.state === 'checking'" class="animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                            <svg v-else-if="tone === 'success'" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <svg v-else-if="tone === 'warning'" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                            <svg v-else-if="tone === 'error'" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <svg v-else fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" /></svg>
                            <p class="scan-band-title">@{{ bandTitle }}</p>
                            <span v-if="bandPill" class="scan-band-pill">@{{ bandPill }}</span>
                        </div>

                        <div v-if="result.state !== 'checking'" class="scan-body">
                            <span v-if="isPass" class="scan-pass-badge">@{{ passBadgeLabel }}</span>

                            <p v-if="reasonLine" class="scan-reason">@{{ reasonLine }}</p>

                            <template v-if="showDetails">
                                {{-- Another event or night: which one is the news. --}}
                                <template v-if="isElsewhere">
                                    <p class="scan-label">{{ __('messages.scan_ticket_is_for') }}</p>
                                    <p class="scan-big"><bdi>@{{ result.event }}</bdi></p>
                                    <p v-if="result.date" class="scan-big">@{{ result.date }}</p>
                                </template>

                                <p class="scan-name"><bdi>@{{ result.attendee }}</bdi></p>

                                <ul v-if="ticketLines.length" class="scan-lines">
                                    <li v-for="(line, index) in ticketLines" :key="index">
                                        <bdi>@{{ line.text }}</bdi>
                                        <div v-if="line.seats.length" class="scan-seats">
                                            <span v-for="(seat, n) in line.seats" :key="n" :class="['scan-seat', seat.used ? 'is-used' : '']"><bdi>@{{ seat.label }}</bdi></span>
                                        </div>
                                    </li>
                                </ul>

                                {{-- Season pass or subscription: where this visit stands --}}
                                <template v-if="isPass">
                                    <p v-if="passStatus === 'already_today' && result.checked_in_at" class="scan-meta">@{{ t.pass.entered_at }} @{{ result.checked_in_at }}</p>
                                    <p v-if="passStatus === 'too_early' && result.check_in_opens" class="scan-meta">@{{ t.pass.check_in_opens }} @{{ result.check_in_opens }}</p>
                                    <p v-if="passUsesLabel" class="scan-meta">@{{ passUsesLabel }}</p>
                                    <p v-if="admitsLabel && passStatus !== 'valid'" class="scan-meta">@{{ admitsLabel }}</p>
                                    <p v-if="passStatus === 'valid' && admitsPerEvent > 1 && admitsRemaining === 0" class="scan-meta">@{{ t.pass.all_guests_admitted }}</p>
                                    <p v-if="result.valid_until" class="scan-meta">@{{ t.pass.valid_until }} @{{ result.valid_until }}</p>
                                </template>

                                <p v-if="!isElsewhere" class="scan-meta">
                                    <bdi>@{{ result.event }}</bdi><template v-if="result.date"> &middot; <span v-if="isPass && passStatus === 'no_event_today'">@{{ t.pass.next_event }}: </span>@{{ result.date }}</template>
                                </p>
                            </template>

                            {{-- Red, too early or over: which night the ticket IS for --}}
                            <p v-else-if="result.event && result.date" class="scan-meta"><bdi>@{{ result.event }}</bdi> &middot; @{{ result.date }}</p>
                        </div>
                    </div>
                </div>

                <div v-if="camera === 'scanning' && !result" class="scan-tools">
                    <button v-if="cameras.length > 1" v-on:click="switchCamera" type="button" class="page-tool">
                        <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>
                        {{ __('messages.scan_switch_camera') }}
                    </button>
                    <button v-if="torchSupported" v-on:click="toggleTorch" type="button" class="page-tool" :aria-pressed="torchOn ? 'true' : 'false'">
                        <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5l10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75z" /></svg>
                        {{ __('messages.scan_light') }}
                    </button>
                    <button v-on:click="toggleSound" type="button" class="page-tool" :aria-pressed="soundOn ? 'true' : 'false'">
                        <svg v-if="soundOn" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 010 12.728M16.463 8.288a5.25 5.25 0 010 7.424M6.75 8.25l4.72-4.72a.75.75 0 011.28.53v15.88a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75z" /></svg>
                        <svg v-else fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75L19.5 12m0 0l2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6l4.72-4.72a.75.75 0 011.28.531V19.94a.75.75 0 01-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.506-1.938-1.354A9.01 9.01 0 012.25 12c0-.83.112-1.633.322-2.395C2.806 8.757 3.63 8.25 4.51 8.25H6.75z" /></svg>
                        {{ __('messages.scan_sound') }}
                    </button>
                </div>

                {{-- What to do next, the one that goes on at the end. --}}
                <div v-if="result && result.state !== 'checking'" class="page-form-actions scan-actions">
                    <button v-if="result.override" v-on:click="admitAnyway" type="button" class="{{ $secondaryButton }}">
                        {{ __('messages.admit_anyway') }}
                    </button>
                    <button v-if="isPass && passStatus === 'valid' && admitsRemaining > 0" v-on:click="admitNextGuest" type="button" class="{{ $secondaryButton }}">
                        {{ __('messages.pass_admit_guest') }} (@{{ admitsRemaining }})
                    </button>
                    <x-brand-button v-if="result.reason !== 'signed_out'" v-on:click="startNewScan">
                        {{ __('messages.scan_next') }}<span v-if="countdown" class="scan-countdown" aria-hidden="true">@{{ countdown }}</span>
                    </x-brand-button>
                    <x-brand-button v-else v-on:click="reloadPage">{{ __('messages.reload') }}</x-brand-button>
                </div>
            </div>

            <p class="sr-only" aria-live="assertive">@{{ liveText }}</p>
        </div>
    </div>

    {{-- The page's script is resources/js/pages/ticket-scan.js, named on the request so layouts/app
         loads it ahead of app.js; what the server tells it is this island. --}}
    @php
        request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/ticket-scan.js']));
        $ticketScanConfig = [
            'events' => $events ?? [],
            'selectedEventId' => $selectedEventId ?? '',
            'scanUrlTemplate' => $scanUrlTemplate ?? '',
            't' => $scanStrings,
        ];
    @endphp
    <script {!! nonce_attr() !!}>
        window.TicketScanConfig = @json($ticketScanConfig);
    </script>

</x-app-admin-layout>
