<x-app-admin-layout>
    <x-slot name="head">
        <style {!! nonce_attr() !!}>
            [v-cloak] { display: none !important; }
            .shs-thread {
              display: flex;
              flex-direction: column;
              gap: 0.75rem;
              max-height: 28rem;
              overflow-y: auto;
              padding: 0.25rem 0;
            }
            .shs-msg {
              display: flex;
              flex-direction: column;
              align-items: flex-start;
            }
            .shs-msg.is-mine {
              align-items: flex-end;
            }
            .shs-bubble {
              max-width: min(36rem, 85%);
              border-radius: 1rem;
              border-end-start-radius: 0.25rem;
              padding: 0.5rem 0.875rem;
              background: var(--ap-tint-2);
              font-size: 0.875rem;
              line-height: 1.5;
              white-space: pre-wrap;
              overflow-wrap: anywhere;
              color: rgb(var(--ap-ink));
            }
            .shs-msg.is-mine .shs-bubble {
              border-end-start-radius: 1rem;
              border-end-end-radius: 0.25rem;
              background: var(--brand-button-bg);
              color: #fff;
            }
            .shs-meta {
              margin-top: 0.25rem;
              font-size: 0.75rem;
              color: rgb(var(--ap-ink-3));
            }
            .shs-empty {
              margin: 0;
              font-size: 0.875rem;
              color: rgb(var(--ap-ink-3));
            }
            .shs-form {
              display: flex;
              flex-direction: column;
              gap: 1rem;
            }
            .shs-row {
              display: grid;
              gap: 1rem;
            }
            @media (min-width: 640px) {
              .shs-row { grid-template-columns: 1fr 1fr; }
            }
            .shs-field label {
              display: block;
              margin-bottom: 0.375rem;
              font-size: 0.875rem;
              font-weight: 600;
              color: rgb(var(--ap-ink-2));
            }
            .shs-field input,
            .shs-field textarea {
              width: 100%;
            }
            .shs-help {
              margin: 0.375rem 0 0;
              font-size: 0.8125rem;
              color: rgb(var(--ap-ink-3));
            }
            .shs-preview {
              min-height: 14rem;
              font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
              font-size: 0.75rem !important;
              line-height: 1.45;
              text-align: left;
            }
            .shs-switch {
              display: flex;
              align-items: center;
              gap: 0.75rem;
              cursor: pointer;
              font-size: 0.875rem;
              font-weight: 600;
              color: rgb(var(--ap-ink-2));
            }
            .shs-switch-track {
              position: relative;
              flex-shrink: 0;
              width: 2.75rem;
              height: 1.5rem;
              border-radius: 9999px;
              background: rgb(var(--ap-border-strong));
              transition: background-color 200ms;
            }
            .shs-switch-track::after {
              content: '';
              position: absolute;
              top: 0.125rem;
              inset-inline-start: 0.125rem;
              width: 1.25rem;
              height: 1.25rem;
              border-radius: 9999px;
              background: #fff;
              box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
              transition: transform 200ms;
            }
            .shs-switch input:checked + .shs-switch-track {
              background: var(--brand-button-bg);
            }
            .shs-switch input:checked + .shs-switch-track::after {
              transform: translateX(1.25rem);
            }
            [dir="rtl"] .shs-switch input:checked + .shs-switch-track::after {
              transform: translateX(-1.25rem);
            }
            .shs-switch input:focus-visible + .shs-switch-track {
              outline: 2px solid var(--brand-blue);
              outline-offset: 2px;
            }
            .shs-sent {
              margin: 0;
              font-size: 0.8125rem;
              line-height: 1.5;
              color: rgb(var(--ap-ink-3));
            }
        </style>
    </x-slot>

    @include('admin.partials._navigation', ['active' => 'support', 'refresh' => false])

    @php
        // Every word the page says, handed to Vue as data: nothing server-rendered sits inside the
        // mount for Vue to compile (CLAUDE.md, template injection). Built here, not inline:
        // @json() splits its argument on every comma.
        $shsText = [
            'you' => __('messages.selfhost_support_you'),
            'us' => __('messages.selfhost_support_us'),
            'empty' => __('messages.selfhost_support_empty'),
            'logsAttached' => __('messages.selfhost_support_logs_attached'),
            'messageLabel' => __('messages.selfhost_support_message_label'),
            'nameLabel' => __('messages.selfhost_support_name_label'),
            'emailLabel' => __('messages.selfhost_support_email_label'),
            'emailHelp' => __('messages.selfhost_support_email_help'),
            'include' => __('messages.selfhost_support_include'),
            'includeHelp' => __('messages.selfhost_support_include_help'),
            'previewLabel' => __('messages.selfhost_support_preview_label'),
            'previewNote' => __('messages.selfhost_support_preview_note'),
            'noErrors' => __('messages.selfhost_support_no_errors'),
            'reading' => __('messages.selfhost_support_reading'),
            'whatIsSent' => __('messages.selfhost_support_what_is_sent'),
            'send' => __('messages.send'),
            'sending' => __('messages.selfhost_support_sending'),
            'reauth' => __('messages.selfhost_support_reauth'),
            'reauthLink' => __('messages.confirm_password'),
            'failed' => __('messages.selfhost_support_error_unreachable', ['email' => $supportEmail]),
            'invalid' => __('messages.selfhost_support_error_invalid'),
        ];
    @endphp

    <div class="page-head">
        <div>
            <p class="page-lead">{{ __('messages.selfhost_support_lead') }}</p>
            <p class="page-lead">{{ __('messages.selfhost_support_best_effort') }}</p>
        </div>
    </div>

    <div class="page-shell page-stack">
        <div id="selfhost-support-app" data-vue-root v-cloak class="page-stack">
            <div v-if="error" class="page-notice-wrap" role="alert">
                <x-page-notice tone="error"><span v-text="error"></span></x-page-notice>
            </div>
            <div v-if="reauth" role="alert">
                <x-page-notice tone="warn">
                    <span v-text="t.reauth"></span>
                    <x-slot name="action"><a :href="reauthUrl" class="event-link" v-text="t.reauthLink"></a></x-slot>
                </x-page-notice>
            </div>

            <x-page-card :title="__('messages.selfhost_support_conversation')">
                <div ref="thread" class="shs-thread" aria-live="polite">
                    <p v-if="!messages.length" class="shs-empty" v-text="loaded ? t.empty : t.reading"></p>
                    <div v-for="msg in messages" :key="msg.id" class="shs-msg" :class="{ 'is-mine': msg.from === 'you' }">
                        <div class="shs-bubble" dir="auto" v-text="msg.body"></div>
                        <div class="shs-meta">
                            <span v-text="(msg.from === 'you' ? t.you : t.us) + (msg.at ? ' · ' + formatTime(msg.at) : '')"></span>
                            <span v-if="msg.has_logs" v-text="' · ' + t.logsAttached"></span>
                        </div>
                    </div>
                </div>
            </x-page-card>

            <x-page-card :title="__('messages.selfhost_support_new_message')">
                <form class="shs-form" @submit.prevent="send" novalidate>
                    <div class="shs-field">
                        <label for="shs-body" v-text="t.messageLabel"></label>
                        <textarea id="shs-body" v-model="body" rows="5" maxlength="2000" dir="auto" required
                            class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]"></textarea>
                    </div>

                    <div class="shs-row">
                        <div class="shs-field">
                            <label for="shs-name" v-text="t.nameLabel"></label>
                            <input id="shs-name" type="text" v-model="name" maxlength="100" autocomplete="name"
                                class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                        </div>
                        <div class="shs-field">
                            <label for="shs-email" v-text="t.emailLabel"></label>
                            <input id="shs-email" type="email" v-model="email" maxlength="191" required autocomplete="email" dir="ltr"
                                class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                            <p class="shs-help" v-text="emailError || t.emailHelp"></p>
                        </div>
                    </div>

                    <div>
                        <label class="shs-switch">
                            <input type="checkbox" class="sr-only" v-model="include" @change="toggleInclude">
                            <span class="shs-switch-track" aria-hidden="true"></span>
                            <span v-text="t.include"></span>
                        </label>
                        <p class="shs-help" v-text="t.includeHelp"></p>
                    </div>

                    <div v-if="include" class="shs-field">
                        <label for="shs-preview" v-text="t.previewLabel + (preview.loaded ? ' · ' + errorsText : '')"></label>
                        <p v-if="!preview.loaded" class="shs-help" v-text="t.reading"></p>
                        <template v-else>
                            <p class="shs-help" v-text="t.previewNote"></p>
                            <textarea id="shs-preview" v-model="attachment" rows="14" dir="ltr" spellcheck="false"
                                class="shs-preview mt-2 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]"></textarea>
                        </template>
                    </div>

                    <p class="shs-sent" v-text="t.whatIsSent"></p>

                    <div class="page-form-actions">
                        <x-brand-button type="submit" v-bind:disabled="sending || !body.trim() || !email.trim() || (include && !preview.loaded)">
                            <span v-text="sending ? t.sending : t.send"></span>
                        </x-brand-button>
                    </div>
                </form>
            </x-page-card>
        </div>
    </div>

    <script {!! nonce_attr() !!}>window.Vue || document.write('<script src="{{ asset('js/vue.global.prod.js') }}"{!! nonce_attr() !!}><\/script>')</script>
    <script {!! nonce_attr() !!}>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof Vue === 'undefined') return;

            var T = @json($shsText);
            var ROUTES = {
                thread: @json(route('admin.selfhost_support.thread')),
                read: @json(route('admin.selfhost_support.read')),
                preview: @json(route('admin.selfhost_support.preview')),
                send: @json(route('admin.selfhost_support.send')),
            };
            var NAME = @json($adminName);
            var EMAIL = @json($adminEmail);
            // Polled while the page is in view, and not for ever: every request here also keeps
            // the admin's password confirmation alive, so an idle tab stops after IDLE_MS.
            var POLL_MS = 30000;
            var IDLE_MS = 10 * 60 * 1000;

            function csrf() {
                var meta = document.querySelector('meta[name="csrf-token"]');
                return meta ? meta.content : '';
            }

            function uuid() {
                if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
                return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
                    var r = Math.random() * 16 | 0;
                    return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
                });
            }

            Vue.createApp({
                data() {
                    return {
                        t: T,
                        messages: [],
                        loaded: false,
                        error: '',
                        reauth: false,
                        // The page itself: the admin middleware sends it to the password
                        // confirmation and back here afterwards.
                        reauthUrl: window.location.href,
                        body: '',
                        name: NAME,
                        email: EMAIL,
                        emailError: '',
                        include: false,
                        attachment: '',
                        preview: { loaded: false, errors: 0, label: '' },
                        sending: false,
                        clientId: uuid(),
                        timer: null,
                        lastActive: Date.now(),
                    };
                },
                computed: {
                    errorsText() {
                        return this.preview.errors ? this.preview.label : this.t.noErrors;
                    },
                },
                mounted() {
                    this.load(true);
                    this.schedule();
                    ['keydown', 'pointerdown', 'focus'].forEach((name) => {
                        window.addEventListener(name, () => {
                            var wasIdle = Date.now() - this.lastActive > IDLE_MS;
                            this.lastActive = Date.now();
                            if (wasIdle) this.load(true);
                        });
                    });
                    document.addEventListener('visibilitychange', () => {
                        if (!document.hidden) this.load(true);
                    });
                },
                methods: {
                    schedule() {
                        clearInterval(this.timer);
                        this.timer = setInterval(() => {
                            if (document.hidden || Date.now() - this.lastActive > IDLE_MS) return;
                            this.load(true);
                        }, POLL_MS);
                    },
                    request(url, options) {
                        options = options || {};
                        options.headers = Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }, options.headers || {});
                        options.credentials = 'same-origin';
                        return fetch(url, options).then((r) => {
                            if (r.status === 423) {
                                this.reauth = true;
                                throw new Error('reauth');
                            }
                            // Only this server's own answers are read: a 404 (the page was
                            // withdrawn), a 419 (the session ended) or a 500 is a failure, never
                            // an empty thread or a sent message.
                            if (r.status !== 200 && r.status !== 422) {
                                throw new Error('failed');
                            }
                            return r.json().then((data) => ({ status: r.status, data: data }));
                        });
                    },
                    // Reads the thread, and marks our replies read while the page is in view.
                    load(markRead) {
                        var options = markRead && !document.hidden ? { method: 'POST' } : { method: 'GET' };
                        this.request(markRead && !document.hidden ? ROUTES.read : ROUTES.thread, options)
                            .then((res) => {
                                this.loaded = true;
                                if (res.data && res.data.error) {
                                    this.error = res.data.error;
                                    return;
                                }
                                this.error = '';
                                this.reauth = false;
                                var before = this.messages.length;
                                this.messages = (res.data && res.data.messages) || [];
                                if (this.messages.length !== before) this.$nextTick(() => this.scrollDown());
                                document.querySelectorAll('.js-selfhost-support-badge').forEach(function(badge) {
                                    badge.style.display = 'none';
                                });
                            })
                            .catch((e) => {
                                this.loaded = true;
                                // Keeps a notice already shown (not taking questions, blocked).
                                if (e && e.message !== 'reauth' && !this.error) this.error = this.t.failed;
                            });
                    },
                    toggleInclude() {
                        if (!this.include || this.preview.loaded) return;
                        this.request(ROUTES.preview, { method: 'GET' })
                            .then((res) => {
                                this.attachment = (res.data && res.data.text) || '';
                                this.preview = { loaded: true, errors: (res.data && res.data.errors) || 0, label: (res.data && res.data.label) || '' };
                            })
                            .catch((e) => {
                                this.include = false;
                                if (e && e.message !== 'reauth') this.error = this.t.failed;
                            });
                    },
                    send() {
                        if (this.sending || !this.body.trim() || !this.email.trim()) return;
                        this.sending = true;
                        this.emailError = '';
                        this.request(ROUTES.send, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                client_id: this.clientId,
                                body: this.body,
                                attachment: this.include ? this.attachment : null,
                                name: this.name,
                                email: this.email,
                            }),
                        })
                        .then((res) => {
                            this.sending = false;
                            if (res.status === 422) {
                                var errors = (res.data && res.data.errors) || {};
                                this.emailError = errors.email ? errors.email[0] : '';
                                this.error = this.emailError ? '' : this.t.invalid;
                                return;
                            }
                            if (res.data && res.data.error) {
                                // Kept as typed, with the same id: sending again cannot post it twice.
                                this.error = res.data.error;
                                return;
                            }
                            this.error = '';
                            this.body = '';
                            this.include = false;
                            this.attachment = '';
                            this.preview = { loaded: false, errors: 0, label: '' };
                            this.clientId = uuid();
                            if (res.data && res.data.message) {
                                this.messages.push(res.data.message);
                                this.$nextTick(() => this.scrollDown());
                            }
                        })
                        .catch((e) => {
                            this.sending = false;
                            if (e && e.message !== 'reauth') this.error = this.t.failed;
                        });
                    },
                    scrollDown() {
                        var el = this.$refs.thread;
                        if (el) el.scrollTop = el.scrollHeight;
                    },
                    formatTime(iso) {
                        var d = new Date(iso);
                        if (isNaN(d.getTime())) return '';
                        return d.toLocaleString(document.documentElement.lang || undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
                    },
                },
            }).mount('#selfhost-support-app[data-vue-root]');
        });
    </script>
</x-app-admin-layout>
