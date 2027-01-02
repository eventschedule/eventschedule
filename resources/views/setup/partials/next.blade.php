{{-- Live: what there is to do with it now (App\View\Setups\SetupNext). --}}
<div class="part next">
    <h2>{{ __('messages.describe_next_title') }}</h2>
    <ol>
        <li><div>
            <b>{{ __('messages.describe_share') }}</b>
            <div class="ways"><a class="text" href="{{ $next['whatsapp'] }}" target="_blank" rel="noopener">WhatsApp</a><a class="text" href="{{ $next['mail'] }}">{{ __('messages.email') }}</a>
            <details class="qr">
                <summary class="text">{{ __('messages.qr_code') }}</summary>
                <img src="{{ $next['qr'] }}" width="180" height="180" alt="{{ __('messages.qr_code') }}: {{ $site['address'] }}">
                <a class="text" href="{{ $next['qr'] }}" download="{{ $role->subdomain }}-qr.png">{{ __('messages.download') }}</a>
            </details></div>
        </div></li>
        @foreach ($isTheirs ? $next['links'] : [] as $link)
        <li><div><b><a href="{{ $link['url'] }}">{{ $link['title'] }}</a></b><span>{{ $link['line'] }}</span></div></li>
        @endforeach
    </ol>
</div>
