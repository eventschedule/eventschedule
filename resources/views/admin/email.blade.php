{{-- How a selfhost install sends email (App\Http\Controllers\AdminEmailController). Two cards at the
     most: what sends the mail now, with a test of it, and the form that sets it up or changes it.
     Somebody who has never heard of SMTP should get through it: one question first (who sends it),
     and then only what has to be typed for that answer, the server's details folded away. What .env
     says is used as it is, so then there is no form.

     The form is server-rendered and wired by the plain script at its foot; without the script every
     field shows, and an empty one takes what the choice says (SaveInstallMailRequest). --}}
@php
    $demo = is_demo_mode();
    $field = 'mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm';
    $value = fn (string $key, $default = '') => old($key, $saved[$key] ?? $default);
    $chosen = old('provider', $saved['provider'] ?? '');
    $failed = session('site_email_problem');
    $keepsPassword = ($saved['has_password'] ?? false) && ! $passwordLost;
    $detailErrors = $errors->hasAny(['host', 'port', 'encryption']);
@endphp
<x-app-admin-layout>
    <x-slot name="head">
        <style {!! nonce_attr() !!}>
            .site-email-help { margin: 0.375rem 0 0; font-size: 0.8125rem; line-height: 1.5; color: rgb(var(--ap-ink-2)); }
            .site-email-intro { border-radius: 0.75rem; padding: 0.875rem 1rem; background: rgb(var(--ap-surface-hover)); font-size: 0.875rem; line-height: 1.55; color: rgb(var(--ap-ink-2)); }
            .site-email-intro a { display: inline-flex; align-items: center; min-height: 2.75rem; margin-bottom: -0.5rem; padding-inline: 0; }
            .site-email-intro a[hidden] { display: none; }
            .site-email-pair { display: grid; gap: 1.25rem; }
            .site-email-details > summary { display: flex; align-items: center; gap: 0.5rem; min-height: 2.75rem; cursor: pointer; font-size: 0.875rem; font-weight: 600; color: rgb(var(--ap-ink)); list-style: none; border-radius: 0.5rem; }
            .site-email-details > summary::-webkit-details-marker { display: none; }
            .site-email-details > summary:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ap-focus-ring); }
            .site-email-details > summary svg { width: 1rem; height: 1rem; flex: none; transition: transform .2s; color: rgb(var(--ap-ink-3)); }
            .site-email-details[open] > summary svg { transform: rotate(180deg); }
            .site-email-details > summary bdi { font-weight: 400; color: rgb(var(--ap-ink-2)); overflow-wrap: anywhere; }
            .site-email-details.is-open > summary { display: none; }
            .site-email-details > form { margin-top: 1rem; }
            .site-email-now dd { white-space: normal; text-align: end; overflow-wrap: anywhere; }
            .site-email-now dd.is-bad { color: #b91c1c; }
            .dark .site-email-now dd.is-bad { color: #fca5a5; }
            .site-email-now-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 1.25rem; margin-top: 1.25rem; }
            .site-email-now-actions .ap-text-action { padding-inline: 0; }
            .site-email-now + .site-email-help { margin-top: 0.875rem; }
            .site-email-foot { align-items: center; }
            .site-email-foot p { flex: 1 1 16rem; margin: 0; font-size: 0.875rem; color: rgb(var(--ap-ink-2)); overflow-wrap: anywhere; }
            @media (min-width: 640px) { .site-email-pair { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } .site-email-pair.is-server { grid-template-columns: minmax(0, 1fr) 7rem minmax(0, 1fr); } }
        </style>
    </x-slot>

    @include('admin.partials._navigation', ['active' => 'email', 'refresh' => false])

    <div class="page-head">
        <p class="page-lead">{{ __($source ? 'messages.site_email_lead_on' : 'messages.site_email_lead') }}</p>
    </div>

    <div class="page-shell page-stack">
        <x-page-flash :keys="['success' => 'success', 'error' => 'error']" />

        @if ($failed)
        <x-page-notice tone="error" role="alert" id="site-email-problem" :title="__('messages.site_email_failed')">
            <p>{{ ltr_runs($failed['text']) }}</p>
            <p>{{ __('messages.site_email_nothing_saved') }}</p>
        </x-page-notice>
        @elseif ($last && $last['problem'])
        <x-page-notice tone="error" :role="session('site_email_tested') ? 'alert' : null" :title="__('messages.site_email_failed')">{{ ltr_runs($last['problem']) }}</x-page-notice>
        @elseif ($passwordLost && $source !== 'env')
        <x-page-notice tone="warn">{{ ltr_runs(__('messages.site_email_password_lost', ['server' => $saved['host']])) }}</x-page-notice>
        @endif

        @if ($source)
        <x-page-card :title="__('messages.site_email_now')">
            <dl class="page-kv site-email-now">
                <div><dt>{{ __('messages.site_email_through') }}</dt><dd><bdi dir="ltr">{{ $server }}</bdi></dd></div>
                <div><dt>{{ __('messages.from') }}</dt><dd><bdi>{{ $fromName }}</bdi> <small><bdi dir="ltr">{{ $fromAddress }}</bdi></small></dd></div>
                <div>
                    <dt>{{ __('messages.site_email_last_test') }}</dt>
                    @if ($last && $last['problem'])
                    <dd class="is-bad">{{ __('messages.site_email_failed') }}</dd>
                    @elseif ($last)
                    <dd>{{ __('messages.site_email_accepted', ['time' => $last['at']->diffForHumans(['options' => \Carbon\Carbon::JUST_NOW])]) }}</dd>
                    @else
                    <dd>{{ __('messages.site_email_no_test') }}</dd>
                    @endif
                </div>
            </dl>
            @if ($source === 'env')
            <p class="site-email-help">{!! str_replace(['.env', 'MAIL_MAILER'], ['<bdi dir="ltr">.env</bdi>', '<bdi dir="ltr">MAIL_MAILER</bdi>'], e(__('messages.site_email_env'))) !!}</p>
            @endif
            <div class="site-email-now-actions">
                <form method="POST" action="{{ route('admin.email.test') }}" data-site-email-send>
                    @csrf
                    <x-secondary-button type="submit" :disabled="$demo">{{ __('messages.site_email_send_test') }}</x-secondary-button>
                </form>
                @if ($saved)
                <form method="POST" action="{{ route('admin.email.forget') }}">
                    @csrf
                    <button type="submit" class="ap-text-action" data-confirm="{{ __($source === 'env' ? 'messages.site_email_forget_confirm' : 'messages.site_email_stop_confirm') }}">{{ __($source === 'env' ? 'messages.site_email_forget' : 'messages.site_email_stop') }}</button>
                </form>
                @endif
            </div>
        </x-page-card>
        @endif

        @if ($source !== 'env')
        {{-- Something works already: changing it is a row to open, so the page is about what is in use. --}}
        <x-page-card :title="$source ? null : __('messages.set_up_email')">
            @if ($source)
            <details class="site-email-details" id="site-email-change" @if ($failed || $errors->any()) open @endif>
            <summary>
                {{ __('messages.site_email_change') }}
                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 011.06 0L10 11.94l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 9.28a.75.75 0 010-1.06z" clip-rule="evenodd" /></svg>
            </summary>
            @endif
            <form method="POST" action="{{ route('admin.email.save') }}" id="site-email-form" data-site-email-send class="page-form-fields">
                @csrf
                <div>
                    <x-input-label for="site_email_provider" :value="__('messages.site_email_through')" />
                    <select id="site_email_provider" name="provider" class="{{ $field }}" required @disabled($demo) aria-describedby="site-email-choose-help">
                        <option value="">{{ __('messages.site_email_choose') }}</option>
                        @foreach ($providers['groups'] as $group => $ones)
                        <optgroup label="{{ $group }}">
                            @foreach ($ones as $key => $name)
                            <option value="{{ $key }}" @selected($chosen === $key)>{{ $name }}</option>
                            @endforeach
                        </optgroup>
                        @endforeach
                        <option value="other" @selected($chosen === 'other')>{{ __('messages.site_email_other') }}</option>
                    </select>
                    <p class="site-email-help" id="site-email-choose-help">{{ __('messages.site_email_choose_help') }}</p>
                    <x-input-error class="mt-2" :messages="$errors->get('provider')" />
                </div>

                <div id="site-email-rest" class="page-form-fields">
                    <div class="site-email-intro" id="site-email-intro">
                        <p data-text="intro">{{ __('messages.site_email_other_intro') }}</p>
                        <a href="#" target="_blank" rel="noopener" class="ap-text-action" hidden>
                            <span data-text="open"></span>
                            <svg class="ms-1 h-3.5 w-3.5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" /></svg>
                        </a>
                    </div>

                    <details class="site-email-details" id="site-email-details" open>
                        <summary>
                            {{ __('messages.site_email_server_details') }}
                            <bdi dir="ltr" id="site-email-server-line"></bdi>
                            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 011.06 0L10 11.94l3.72-3.72a.75.75 0 111.06 1.06l-4.25 4.25a.75.75 0 01-1.06 0L5.22 9.28a.75.75 0 010-1.06z" clip-rule="evenodd" /></svg>
                        </summary>
                        <div class="site-email-pair is-server">
                            <div>
                                <x-input-label for="site_email_host" :value="__('messages.site_email_server')" />
                                <x-text-input id="site_email_host" name="host" type="text" dir="ltr" class="mt-1 block w-full" :value="$value('host')" autocomplete="off" autocapitalize="none" spellcheck="false" :disabled="$demo" />
                                <x-input-error class="mt-2" :messages="$errors->get('host')" />
                            </div>
                            <div>
                                <x-input-label for="site_email_port" :value="__('messages.port')" />
                                <x-text-input id="site_email_port" name="port" type="text" inputmode="numeric" dir="ltr" class="mt-1 block w-full" :value="$value('port')" autocomplete="off" :disabled="$demo" />
                                <x-input-error class="mt-2" :messages="$errors->get('port')" />
                            </div>
                            <div>
                                <x-input-label for="site_email_encryption" :value="__('messages.encryption')" />
                                <select id="site_email_encryption" name="encryption" class="{{ $field }}" @disabled($demo)>
                                    @foreach (['tls', 'ssl', 'none'] as $security)
                                    <option value="{{ $security }}" @selected($value('encryption', 'tls') === $security)>{{ __('messages.site_email_security_'.$security) }}</option>
                                    @endforeach
                                </select>
                                <x-input-error class="mt-2" :messages="$errors->get('encryption')" />
                            </div>
                        </div>
                    </details>

                    <div class="site-email-pair" id="site-email-sign-in">
                        <div data-part="user">
                            <x-input-label for="site_email_username"><span data-text="user">{{ __('messages.site_email_user') }}</span></x-input-label>
                            <x-text-input id="site_email_username" name="username" type="text" dir="ltr" class="mt-1 block w-full" :value="$value('username')" autocomplete="off" autocapitalize="none" spellcheck="false" :disabled="$demo" />
                            <x-input-error class="mt-2" :messages="$errors->get('username')" />
                        </div>
                        <div>
                            <x-input-label for="site_email_password"><span data-text="secret">{{ __('messages.password') }}</span></x-input-label>
                            <x-text-input id="site_email_password" name="password" type="password" dir="ltr" class="mt-1 block w-full" autocomplete="new-password" :disabled="$demo" />
                            @if ($keepsPassword)
                            <p class="site-email-help" id="site-email-kept">{{ __('messages.site_email_password_kept') }}</p>
                            @endif
                            <x-input-error class="mt-2" :messages="$errors->get('password')" />
                        </div>
                    </div>

                    <div class="site-email-pair">
                        <div data-part="from">
                            <x-input-label for="site_email_from_address" :value="__('messages.from_address')" />
                            <x-text-input id="site_email_from_address" name="from_address" type="email" dir="ltr" class="mt-1 block w-full" :value="$value('from_address')" autocomplete="off" :disabled="$demo" />
                            <p class="site-email-help" data-text="fromHelp">{{ __('messages.site_email_from_help_other') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('from_address')" />
                        </div>
                        <div>
                            <x-input-label for="site_email_from_name" :value="__('messages.from_name')" />
                            <x-text-input id="site_email_from_name" name="from_name" type="text" dir="auto" class="mt-1 block w-full" :value="$value('from_name', $siteName)" maxlength="100" autocomplete="off" :disabled="$demo" />
                            <p class="site-email-help">{{ __('messages.site_email_from_name_help') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('from_name')" />
                        </div>
                    </div>

                    @if ($demo)
                    <x-page-notice tone="warn">{{ __('messages.demo_mode_settings_disabled') }}</x-page-notice>
                    @endif

                    <div class="page-form-actions site-email-foot" id="site-email-foot">
                        <p>{!! str_replace(':email', '<bdi dir="ltr">'.e($testTo).'</bdi>', e(__('messages.site_email_test_first'))) !!}</p>
                        <x-brand-button type="submit" :disabled="$demo">{{ __('messages.site_email_save') }}</x-brand-button>
                    </div>
                </div>
            </form>
            @if ($source)
            </details>
            @endif
        </x-page-card>
        @endif
    </div>

    <script {!! nonce_attr() !!}>
        (function () {
            var form = document.getElementById('site-email-form');

            // A test waits for a mail server that may never answer: say so, and take one press.
            document.querySelectorAll('[data-site-email-send]').forEach(function (one) {
                var button = one.querySelector('button[type="submit"]');
                var label = button.innerHTML;
                one.addEventListener('submit', function () {
                    button.disabled = true;
                    button.textContent = @json(__('messages.site_email_sending'));
                });
                window.addEventListener('pageshow', function (event) {
                    if (event.persisted) { button.disabled = false; button.innerHTML = label; }
                });
            });

            if (! form) return;

            var texts = @json($providers['texts']);
            var at = function (id) { return document.getElementById(id); };
            var provider = at('site_email_provider'), rest = at('site-email-rest'), details = at('site-email-details'), kept = at('site-email-kept');
            var host = at('site_email_host'), port = at('site_email_port'), encryption = at('site_email_encryption');
            var savedFor = @json($saved['provider'] ?? null), keepOpen = @json($detailErrors);

            var line = function () {
                at('site-email-server-line').textContent = host.value ? host.value + ', ' + port.value : '';
            };

            var draw = function (fill) {
                var chosen = texts[provider.value];
                rest.hidden = ! chosen;
                if (! chosen) return;

                form.querySelectorAll('[data-text]').forEach(function (one) {
                    one.textContent = chosen[one.dataset.text] || '';
                });
                at('site-email-choose-help').hidden = true;
                var link = at('site-email-intro').querySelector('a');
                link.hidden = ! chosen.url;
                if (chosen.url) link.href = chosen.url;
                form.querySelector('[data-part="user"]').hidden = ! chosen.user;
                form.querySelector('[data-part="from"]').hidden = ! chosen.asksFrom;
                at('site_email_username').type = chosen.asksFrom ? 'text' : 'email';

                if (fill) {
                    host.value = chosen.host;
                    port.value = chosen.port;
                    encryption.value = chosen.encryption;
                    at('site_email_username').value = '';
                }
                host.placeholder = chosen.example;
                if (kept) kept.hidden = provider.value !== savedFor;

                // A server nobody can know for them is asked for; any other is there to be looked up.
                var asks = ! chosen.host;
                details.classList.toggle('is-open', asks);
                details.open = asks || keepOpen;
                rest.insertBefore(details, asks ? at('site-email-sign-in') : at('site-email-foot'));
                line();
            };

            // The port follows the security while it is one of the two that go with one.
            encryption.addEventListener('change', function () {
                if (encryption.value === 'ssl' && port.value === '587') port.value = '465';
                if (encryption.value === 'tls' && port.value === '465') port.value = '587';
                line();
            });
            host.addEventListener('input', line);
            port.addEventListener('input', line);
            provider.addEventListener('change', function () { keepOpen = false; draw(true); });
            draw(false);
        })();
    </script>
</x-app-admin-layout>
