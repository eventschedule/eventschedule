{{-- What is left to set up about the install itself, for whoever runs it (App\Services\Install\YourSite):
     its address, its email, its scheduled tasks. The sister of the setup guide above it, which is about
     the schedule. Every row ticks itself, and the first that is open shows what to do. A notice and not a
     task: the buttons are outlined, because the page's one solid button is its own. --}}
@php
    $openRow = collect($yourSite['rows'])->firstWhere('done', false)['key'];
    $ltr = fn (?string $text) => '<bdi dir="ltr">'.e($text).'</bdi>';
    $toGo = ['', 'one', 'two', 'three'][count($yourSite['rows']) - $yourSite['done']];
@endphp
<section id="your-site" class="ap-card ap-hero your-site" aria-labelledby="your-site-title">
    <div class="your-site-head">
        <div>
            <p class="your-site-kicker">{{ __('messages.your_site_kicker') }}</p>
            <h2 id="your-site-title" class="your-site-title">{{ __('messages.setup_guide_'.$toGo.'_to_go') }}</h2>
        </div>
        <p class="your-site-count">
            {{ __('messages.setup_guide_n_of_m_done', ['done' => $yourSite['done'], 'total' => count($yourSite['rows'])]) }}
            <span class="your-site-bars" aria-hidden="true">@foreach ($yourSite['rows'] as $i => $row)<i @class(['is-done' => $i < $yourSite['done']])></i>@endforeach</span>
        </p>
    </div>

    @foreach ($yourSite['rows'] as $row)
    @if ($row['done'])
    <div class="your-site-row is-done">
        <span class="your-site-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12.5l4 4 8-9" /></svg></span>
        <span class="your-site-name">
            @if ($row['key'] === 'address')
            {!! __('messages.your_site_address_done', ['address' => $ltr($row['address'])]) !!}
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
    <details class="your-site-row" name="your-site" @if ($row['key'] === $openRow) open @endif>
        <summary>
            <span class="your-site-mark" aria-hidden="true"></span>
            <span class="your-site-name">{{ __('messages.your_site_'.$row['key']) }}</span>
            <span class="your-site-state">{{ __('messages.setup_guide_step_open') }}</span>
        </summary>
        <div class="your-site-body">
            @if ($row['key'] === 'address')
            <p>{!! str_replace('.env', $ltr('.env'), __('messages.your_site_address_'.$row['problem'], ['seen' => $ltr($row['seen']), 'address' => $ltr($row['address'])])) !!}</p>
            <x-copy-link id="your-site-address" quiet :value="$row['line']" label="APP_URL" :copy="__('messages.copy')" />
            @if ($row['then'])
            <p>{{ __('messages.your_site_then_run') }}</p>
            <x-copy-link id="your-site-then" quiet :value="$row['then']" :label="__('messages.your_site_then_run')" :copy="__('messages.copy')" />
            @endif
            @elseif ($row['key'] === 'email')
            <p>{{ __('messages.your_site_email_body') }}</p>
            <div class="your-site-actions">
                <x-secondary-link :href="\App\Services\Mail\InstallMail::setupUrl()" target="_blank">{{ __('messages.set_up_email') }}</x-secondary-link>
                <form method="POST" action="{{ route('home.your_site') }}">
                    @csrf
                    <input type="hidden" name="do" value="no_email">
                    <button type="submit" class="ap-text-action">{{ __('messages.your_site_no_email') }}</button>
                </form>
            </div>
            @else
            <p>
                @if ($row['container'])
                {{ __('messages.your_site_tasks_container') }}
                @else
                {!! __('messages.your_site_tasks_body', ['user' => $ltr($row['runs_as'])]) !!}
                @endif
                @if ($row['last'])
                {{ __('messages.your_site_tasks_last', ['time' => $row['last']->diffForHumans()]) }}
                @endif
            </p>
            <x-copy-link id="your-site-cron" quiet :value="$row['line']" :label="__('messages.your_site_tasks')" :copy="__('messages.copy')" />
            @if (! $row['container'])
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

{{-- The measures of SetupGuide.vue's own section, so that the two read as one pair. --}}
<style {!! nonce_attr() !!}>
    .your-site { padding: 1.5rem; }
    .your-site-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: .375rem 1rem; padding-bottom: .875rem; margin-bottom: 1rem; border-bottom: 1px solid rgb(var(--ap-border)); }
    .your-site-kicker { font-size: .875rem; font-weight: 500; color: var(--brand-blue); }
    .your-site-title { font-size: 1.375rem; line-height: 1.3; font-weight: 700; letter-spacing: -.01em; color: rgb(var(--ap-ink)); }
    .your-site-count { display: inline-flex; align-items: center; gap: .625rem; font-size: .8125rem; font-weight: 500; color: rgb(var(--ap-ink-2)); }
    .your-site-bars { display: inline-flex; gap: .25rem; }
    .your-site-bars i { width: 1.625rem; height: .25rem; border-radius: 1rem; background: rgb(var(--ap-border-strong)); }
    .your-site-bars i.is-done { background: var(--brand-blue); }
    .your-site-row + .your-site-row { border-top: 1px solid rgb(var(--ap-border)); }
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
    .your-site-body input[readonly] { font-family: ui-monospace, SFMono-Regular, Menlo, monospace !important; font-size: .875rem !important; }
    .your-site-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; font-size: .875rem; }
    .your-site-foot { margin-top: .5rem; }
    .your-site .your-site-foot .ap-text-action { padding-inline: 0; font-size: .8125rem; font-weight: 500; color: rgb(var(--ap-ink-3)); }
    .your-site .ap-text-action { min-height: 2.75rem; }
    @media (max-width: 480px) {
        .your-site { padding: 1.25rem; }
    }
</style>
