{{-- Selfhost only, and only where APP_URL ends in "/public": which address links, emails and QR
     codes use (App\Support\SiteAddress). The switch can be turned on only once the shorter address
     has answered as this site; Check again asks it from the admin's browser, from this page's own
     origin, as the dashboard does. Both addresses keep working whatever the switch says. --}}
@php
    $sa = $siteAddressCard;
    $saProved = $sa['proved'];
    $saStateLine = match (true) {
        $sa['in_use'] => __('messages.site_address_state_on', ['short' => $sa['short']]),
        $saProved => __('messages.site_address_state_off', ['long' => $sa['long']]),
        ! isset($sa['state']['result']) => __('messages.site_address_state_unchecked'),
        default => __('messages.site_address_state_failed', ['short' => $sa['short']]),
    };
@endphp
<x-page-card id="site-address" class="scroll-mt-24" :title="__('messages.site_address_title')" :lead="ltr_runs(__('messages.site_address_lead'))">
    <form method="POST" action="{{ route('admin.settings.update_site_address') }}" class="{{ $formClass }}">
        @csrf

        <div class="page-form-fields" v-pre>
            <x-toggle
                id="use_short_address"
                name="use_short_address"
                :checked="$sa['in_use']"
                :disabled="$demo || (! $sa['in_use'] && ! $saProved)"
                :label="e(__('messages.site_address_switch'))"
                :help="ltr_runs(__('messages.site_address_help', ['short' => $sa['short'], 'long' => $sa['long']]))"
            />

            <p class="sys-help" id="site-address-state">{{ ltr_runs($saStateLine) }}
                @if (isset($sa['state']['result']) && ! $saProved && ! $sa['in_use'])
                    <x-link href="{{ rtrim(config('app.nexus_url'), '/') }}/docs/selfhost/installation#troubleshooting-public" target="_blank">{{ __('messages.site_address_how_to_fix') }}</x-link>
                @endif
            </p>
            <p class="sys-help" id="site-address-result" role="status" aria-live="polite"></p>

            @if ($demo)
            <x-page-notice tone="warn">{{ __('messages.demo_mode_settings_disabled') }}</x-page-notice>
            @endif
        </div>

        <div class="page-form-actions">
            <x-secondary-button id="site-address-check" :disabled="$demo"
                data-whoami="{{ $sa['whoami'] }}" data-nonce="{{ $sa['nonce'] }}" data-check="{{ route('site_address.browser_check') }}">
                {{ __('messages.site_address_check') }}
            </x-secondary-button>
            <x-brand-button type="submit" data-quiet-until-change>{{ __('messages.save') }}</x-brand-button>
        </div>
    </form>
</x-page-card>

@include('partials.site-address-probe')
<script {!! nonce_attr() !!}>
(function () {
    var button = document.getElementById('site-address-check');
    var result = document.getElementById('site-address-result');
    var token = document.querySelector('meta[name="csrf-token"]');
    if (! button || ! result || ! token || ! window.fetch || ! window.esSiteAddressProbe) {
        return;
    }
    button.addEventListener('click', function () {
        button.disabled = true;
        window.esSiteAddressProbe(button.dataset.whoami, button.dataset.nonce).then(function (body) {
            return fetch(button.dataset.check, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token.content },
                body: JSON.stringify(body)
            });
        }).then(function (r) { return r.json(); }).then(function (j) {
            result.textContent = j.message || j.error || '';
            if (j.nonce) {
                button.dataset.nonce = j.nonce;
            }
            // The switch says what is true now: a proof can turn the short address on by itself.
            var toggle = document.getElementById('use_short_address');
            if (toggle && j.result === 'ok') {
                toggle.disabled = false;
                toggle.checked = !! j.in_use;
                var hidden = toggle.previousElementSibling;
                if (hidden) {
                    hidden.disabled = false;
                }
                var row = toggle.closest('.opacity-50');
                if (row) {
                    row.classList.remove('opacity-50');
                }
            }
        }).catch(function () {}).then(function () { button.disabled = false; });
    });
})();
</script>
