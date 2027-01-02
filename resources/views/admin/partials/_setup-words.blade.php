{{-- Who sent a request and, behind a press, what they wrote. Plain text in a <pre>-like block: a stranger's words. --}}
@if (blank($row->email))
<span class="c-sub">@lang('messages.describe_admin_forgotten')</span>
@else
<bdi class="c-strong" dir="ltr">{{ $row->email }}</bdi>
<details class="setup-words">
    <summary class="event-link">@lang('messages.describe_admin_read')</summary>
    <p v-pre dir="auto" style="white-space: pre-wrap; overflow-wrap: anywhere; margin-top: .5rem;">{{ rescue(fn () => $row->words, '', false) }}</p>
    @if (filled($row->refused_words))
    <p class="c-sub">@lang('messages.describe_admin_not_taken')</p>
    <p v-pre dir="auto" style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ rescue(fn () => $row->refused_words, '', false) }}</p>
    @endif
    @if ($pictures && $row->pictures)
    <p style="display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .5rem;">
        @foreach ($row->pictures as $picture)
        @if (filled($picture['path'] ?? null))
        <a href="{{ route('setup.picture', [$row->secret, $picture['id']]) }}" target="_blank" rel="noopener"><img src="{{ route('setup.picture', [$row->secret, $picture['id']]) }}" alt="" loading="lazy" style="height: 6rem; width: auto; border-radius: .5rem;"></a>
        @endif
        @endforeach
    </p>
    @endif
</details>
@endif
