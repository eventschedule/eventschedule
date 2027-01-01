{{-- What is left to set up about the install itself, for whoever runs it (App\Services\Install\YourSite):
     its address, its email, its scheduled tasks. The sister of the setup guide above it, which is about
     the schedule, and quieter than that one: no lift, a small title, and its rows closed until there is
     a first event. Every row ticks itself. The buttons are outlined, because the page's one solid
     button is its own. --}}
@if (isset($yourSite['hidden']))
<div id="your-site-hidden" class="ap-card rounded-xl your-site-hidden" role="status">
    <p>
        {{ __('messages.your_site_hidden') }}
        @foreach ($yourSite['hidden'] as $left)
        {{ __('messages.your_site_still_'.$left) }}
        @endforeach
    </p>
    <form method="POST" action="{{ route('home.your_site') }}">
        @csrf
        <input type="hidden" name="do" value="show">
        <button type="submit" class="ap-text-action">{{ __('messages.undo') }}</button>
    </form>
</div>
@else
@php
    $ltr = fn (?string $text) => '<bdi dir="ltr">'.e($text).'</bdi>';
@endphp
<section id="your-site" class="ap-card your-site" aria-labelledby="your-site-title">
    <div class="your-site-head">
        <div>
            <p class="your-site-kicker">{{ __('messages.your_site_kicker') }}</p>
            <h2 id="your-site-title" class="your-site-title">{{ __('messages.your_site_title') }}</h2>
        </div>
        <p class="your-site-count">{{ __('messages.setup_guide_n_of_m_done', ['done' => $yourSite['done'], 'total' => count($yourSite['rows'])]) }}</p>
    </div>

    @foreach ($yourSite['rows'] as $row)
    @if ($row['done'])
    <div @class(['your-site-row is-done', 'is-skipped' => ! empty($row['skipped'])])>
        <span class="your-site-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12.5l4 4 8-9" /></svg></span>
        <span class="your-site-name">
            @if ($row['key'] === 'address')
            {!! __($row['inside'] ? 'messages.your_site_address_inside' : 'messages.your_site_address_done', ['address' => $ltr($row['address'])]) !!}
            @else
            {{ __('messages.your_site_'.$row['key']) }}
            @endif
        </span>
        @if (! empty($row['skipped']))
        <form method="POST" action="{{ route('home.your_site') }}">
            @csrf
            <input type="hidden" name="do" value="want_email">
            <button type="submit" class="ap-text-action">{{ __('messages.undo') }}</button>
        </form>
        @endif
        <span class="your-site-state">{{ __(empty($row['skipped']) ? 'messages.done' : 'messages.setup_guide_skipped') }}</span>
    </div>
    @else
    <details class="your-site-row" name="your-site" @if ($row['key'] === $yourSite['open']) open @endif>
        <summary>
            <span class="your-site-mark" aria-hidden="true"></span>
            <span class="your-site-name">{{ __('messages.your_site_'.$row['key']) }}</span>
            <span class="your-site-state">{{ __('messages.setup_guide_step_open') }}</span>
        </summary>
        <div class="your-site-body">
            @if ($row['key'] === 'address')
            @php($where = str_replace('docker-compose.yml', '<bdi dir="ltr" class="whitespace-nowrap">docker-compose.yml</bdi>', __($row['container'] ? 'messages.your_site_env_compose' : 'messages.your_site_env_app')))
            <p>{!! strtr(__('messages.your_site_address_'.$row['problem']), ['.env' => $ltr('.env'), ':seen' => $ltr($row['seen']), ':address' => $ltr($row['address']), ':where' => $where]) !!}</p>
            <x-copy-link id="your-site-address" quiet :value="$row['line']" label="APP_URL" :copy="__('messages.copy')" />
            @if ($row['then'])
            <p>{{ __('messages.your_site_then_run') }}</p>
            <x-copy-link id="your-site-then" quiet wrap :value="$row['then']" :label="__('messages.your_site_then_run')" :copy="__('messages.copy')" />
            @endif
            @elseif ($row['key'] === 'email')
            <p>{{ ltr_runs(__('messages.your_site_email_body')) }}</p>
            <div class="your-site-actions">
                <x-secondary-link :href="\App\Services\Mail\InstallMail::setupUrl()" target="_blank" rel="noopener">
                    {{ __('messages.how_to_set_up_email') }}
                    {{-- x-link's own mark, on a button. --}}
                    <svg class="ms-1.5 h-3.5 w-3.5 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor" stroke="currentColor" stroke-width="0.5" aria-hidden="true">
                        <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
                    </svg>
                </x-secondary-link>
                <form method="POST" action="{{ route('home.your_site') }}">
                    @csrf
                    <input type="hidden" name="do" value="no_email">
                    <button type="submit" class="ap-text-action">{{ __('messages.your_site_no_email') }}</button>
                </form>
            </div>
            @else
            <p>
                {{ __($row['container'] ? 'messages.your_site_tasks_container' : 'messages.your_site_tasks_body') }}
                @if ($row['last'])
                {{ __('messages.your_site_tasks_last', ['time' => $row['last']->diffForHumans()]) }}
                @endif
            </p>
            @if ($row['container'])
            <x-copy-link id="your-site-log" quiet wrap :value="$row['line']" :label="__('messages.your_site_tasks')" :copy="__('messages.copy')" />
            @else
            <p><b>{{ __('messages.your_site_cron_panel') }}</b> {{ __('messages.your_site_cron_panel_text') }}</p>
            <x-copy-link id="your-site-command" quiet wrap :value="$row['command']" :label="__('messages.your_site_cron_command')" :copy="__('messages.copy')" />
            <p><b>{{ __('messages.your_site_cron_server') }}</b> {!! str_replace('crontab -e', $ltr('crontab -e'), __('messages.your_site_cron_server_text', ['user' => $ltr($row['runs_as'])])) !!}</p>
            <x-copy-link id="your-site-cron" quiet wrap :value="$row['line']" :label="__('messages.your_site_cron_line')" :copy="__('messages.copy')" />
            <p>{{ __('messages.your_site_cron_then') }}</p>
            <div class="your-site-actions">
                <x-link :href="marketing_url('/docs/selfhost/installation#cron-url')" target="_blank">{{ __('messages.your_site_no_cron') }}</x-link>
            </div>
            @endif
            @endif
        </div>
    </details>
    @endif
    @endforeach

    <form method="POST" action="{{ route('home.your_site') }}" class="your-site-foot">
        @csrf
        <input type="hidden" name="do" value="hide">
        <button type="submit" class="ap-text-action">{{ __('messages.your_site_hide') }}</button>
    </form>
</section>
@endif

<style {!! nonce_attr() !!}>
    .your-site { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 1.25rem; padding: 1rem 1.5rem .5rem; border-radius: 1rem; }
    .your-site-hidden { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0 1rem; padding: .25rem 1.5rem; font-size: .875rem; color: rgb(var(--ap-ink-2)); }
    .your-site-hidden p { padding-block: .5rem; }
    .your-site-hidden .ap-text-action { min-height: 2.75rem; padding-inline: 0; }
    .your-site-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .25rem 1rem; padding-bottom: .875rem; }
    .your-site-kicker { font-size: .8125rem; color: rgb(var(--ap-ink-2)); }
    .your-site-title { font-size: 1.0625rem; line-height: 1.4; font-weight: 600; color: rgb(var(--ap-ink)); }
    .your-site-count { font-size: .8125rem; font-weight: 500; color: rgb(var(--ap-ink-2)); }
    .your-site-row { grid-column: 1 / -1; border-top: 1px solid rgb(var(--ap-border)); }
    .your-site-row.is-done, .your-site-row > summary { display: flex; align-items: center; gap: .75rem; min-height: 3rem; padding-block: .5rem; }
    .your-site-row > summary { cursor: pointer; list-style: none; border-radius: .5rem; }
    .your-site-row > summary::-webkit-details-marker { display: none; }
    .your-site-row > summary:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--ap-focus-ring); }
    .your-site-mark { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 50%; border: 2px solid rgb(var(--ap-border-strong)); }
    .your-site-mark svg { width: .875rem; height: .875rem; }
    .your-site-row[open] .your-site-mark { border-color: var(--brand-blue); }
    .your-site-row.is-done .your-site-mark { border-color: var(--brand-button-bg); background: var(--brand-button-bg); color: #fff; }
    .your-site-name { flex: 1; min-width: 0; overflow-wrap: anywhere; font-weight: 600; font-size: .9375rem; color: rgb(var(--ap-ink)); }
    .your-site-row.is-done .your-site-name { font-weight: 500; color: rgb(var(--ap-ink-2)); }
    .your-site-state { flex: none; font-size: .8125rem; font-weight: 500; color: rgb(var(--ap-ink-2)); }
    .your-site-row[open] .your-site-state { visibility: hidden; }
    .your-site-body { display: grid; grid-template-columns: minmax(0, 1fr); gap: .75rem; padding: 0 0 1rem; padding-inline-start: 2.25rem; }
    .your-site-body p { max-width: 110ch; font-size: .8125rem; line-height: 1.5; color: rgb(var(--ap-ink-2)); overflow-wrap: anywhere; }
    .your-site-body p b { font-weight: 600; color: rgb(var(--ap-ink)); }
    .your-site-body input[readonly] { font-family: ui-monospace, SFMono-Regular, Menlo, monospace !important; font-size: .875rem !important; }
    .your-site-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; font-size: .875rem; }
    {{-- At the end of the head, and after the rows on a phone. --}}
    .your-site-foot { grid-area: 1 / 2; align-self: end; margin-bottom: .0625rem; }
    .your-site .your-site-foot .ap-text-action { padding-inline: 0; font-size: .8125rem; font-weight: 500; color: rgb(var(--ap-ink-2)); }
    .your-site .ap-text-action { min-height: 2.75rem; }
    @media (max-width: 640px) {
        .your-site { grid-template-columns: minmax(0, 1fr); padding: 1rem 1.25rem .5rem; }
        .your-site-row.is-done:not(.is-skipped) { display: none; }
        .your-site-foot { grid-area: auto; border-top: 1px solid rgb(var(--ap-border)); }
        .your-site-hidden { padding-inline: 1.25rem; }
    }
    @media (max-width: 480px) {
        .your-site .your-site-actions .ap-text-action { padding-inline: 0; }
    }
</style>
