{{-- What an update changed on a selfhost install, told to each admin until Got it
     (App\Support\SiteDefaults::card()): the address without "/public", the only schedule at the
     site's own address, or the address switched back because it stopped answering. Each line is
     there only while it is still true. Informational blue, like the prompts it replaces: something
     that happened, not a problem. v-pre: a schedule's name is somebody's text. --}}
@php
    $address = $card['address'] ?? null;
    $home = $card['home'] ?? null;
    $back = $card['switched_back'] ?? null;
    // A site that never was anything else has no "now" and no "as it was".
    $new = ! empty($home['new']) && ! $address && ! $back;
    $title = $back && ! $home
        ? __('messages.site_defaults_switched_back_title')
        : ($new ? __('messages.site_defaults_new_title') : ($address ? __('messages.site_defaults_title_address') : __('messages.site_defaults_title_home')));
@endphp
<section class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-700 rounded-2xl p-4 sm:px-5" aria-labelledby="site-defaults-title" v-pre>
    <div class="flex items-start gap-3">
        <svg aria-hidden="true" class="w-5 h-5 text-blue-500 dark:text-blue-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" />
        </svg>

        <div class="flex-1 min-w-0">
            <h2 id="site-defaults-title" class="text-sm font-semibold text-gray-900 dark:text-white">{{ ltr_runs($title) }}</h2>

            <div class="mt-1 space-y-1 text-sm text-gray-700 dark:text-gray-300">
                @if ($address && $home)
                    <p>{{ ltr_runs(__('messages.site_defaults_both_body', ['short' => $home['root'], 'name' => $home['name']])) }}</p>
                    <p>{{ ltr_runs(__('messages.site_defaults_login', ['login' => $home['login']])) }}</p>
                @elseif ($address)
                    <p>{{ ltr_runs(__('messages.site_defaults_address_body', ['short' => $address['short'], 'long' => $address['long']])) }}</p>
                @elseif ($new)
                    <p>{{ ltr_runs(__('messages.site_defaults_new_body', ['short' => $home['root'], 'name' => $home['name'], 'login' => $home['login']])) }}</p>
                @elseif ($home)
                    <p>{{ ltr_runs(__('messages.site_defaults_home_body', ['short' => $home['root'], 'name' => $home['name'], 'login' => $home['login']])) }}</p>
                @endif

                @if ($back)
                    <p>{{ ltr_runs(__('messages.site_defaults_switched_back_body', ['short' => $back['short'], 'long' => $back['long']])) }}</p>
                @endif

                @if (! empty($card['network']))
                    <p class="text-gray-500 dark:text-gray-400">{{ ltr_runs(__('messages.site_defaults_network')) }}</p>
                @endif
            </div>

            @if (($address || $home) && ! $new)
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                {{ __('messages.site_defaults_prefer') }}
                @if ($address)
                    {{-- ?card= survives the admin password confirm, where a #fragment does not. --}}
                    <x-link href="{{ route('admin.settings', ['card' => 'site-address']) }}" class="text-xs">{{ ltr_runs(__('messages.site_defaults_keep_public')) }}</x-link>
                @endif
                @if ($address && $home)
                    <span aria-hidden="true">·</span>
                @endif
                @if ($home)
                    <x-link href="{{ route('admin.settings', ['card' => 'home-schedule']) }}" class="text-xs">{{ ltr_runs(__('messages.site_defaults_show_login', ['short' => $home['root']])) }}</x-link>
                @endif
            </p>
            @endif

            {{-- Wraps on a phone. Got it last: it is what most people press. --}}
            <div class="mt-3 flex flex-wrap items-center gap-4">
                @if ($new)
                <x-link href="{{ route('admin.settings', ['card' => 'home-schedule']) }}" class="text-xs font-medium">{{ __('messages.site_defaults_new_login') }}</x-link>
                @else
                {{-- nexus_url: the docs live on the nexus (marketing_url can be an operator's own site). --}}
                <x-link href="{{ rtrim(config('app.nexus_url'), '/') }}/docs/selfhost/admin#{{ $address || $back ? 'settings-site-address' : 'settings-home-schedule' }}" target="_blank" class="text-xs font-medium">
                    {{ __('messages.learn_more') }}
                </x-link>
                @endif
                <form method="POST" action="{{ route('site_address.dismiss') }}">
                    @csrf
                    <x-secondary-button type="submit">{{ __('messages.site_defaults_got_it') }}</x-secondary-button>
                </form>
            </div>
        </div>
    </div>
</section>
