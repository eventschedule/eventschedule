@props(['id', 'value', 'label' => null, 'copy' => null, 'quiet' => false, 'wrap' => false])

{{-- A read-only URL with a Copy button beside it. The input is there so the link can still be
     selected by hand where nothing may be copied for them. `quiet` is the outlined button, for a page
     whose one solid button is another; `copy` its words where the value is not a link. `wrap` gives a command that a phone would
     cut short a line of its own, with the button under it. --}}
<div {{ $attributes->merge(['class' => 'flex gap-2'.($wrap ? ' flex-wrap sm:flex-nowrap' : '')]) }}>
    <input type="text" id="{{ $id }}" readonly dir="ltr" value="{{ $value }}" @if ($label) aria-label="{{ $label }}" @endif
        class="flex-1 {{ $wrap ? 'basis-full sm:basis-0' : '' }} min-w-0 rounded-lg border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
    <button type="button" data-copy-link="{{ $id }}"
        @class([
            'inline-flex shrink-0 items-center',
            'ap-secondary-btn ap-btn-sm rounded-xl border px-4 py-2 text-sm' => $quiet,
            'rounded-lg bg-[var(--brand-button-bg)] px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-[var(--brand-button-bg-hover)] transition-colors' => ! $quiet,
        ])>
        <svg class="w-4 h-4 me-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
        </svg>
        <span data-copy-link-label>{{ $copy ?: __('messages.copy_link') }}</span>
    </button>
</div>

@once
<script {!! nonce_attr() !!}>
// One delegated listener for every copy link on the page.
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy-link]');
    if (! btn) return;
    var input = document.getElementById(btn.getAttribute('data-copy-link'));
    var label = btn.querySelector('[data-copy-link-label]');
    if (! input || ! label) return;
    input.select();
    function copied() {
        var original = label.dataset.copyLinkLabel || label.textContent;
        label.dataset.copyLinkLabel = original;
        label.textContent = @json(__('messages.copied'), JSON_UNESCAPED_UNICODE);
        setTimeout(function () { label.textContent = original; }, 2000);
    }
    // An http:// selfhost install has no clipboard API. The old way still works there.
    if (! navigator.clipboard) {
        try { if (document.execCommand('copy')) copied(); } catch (e) {}
        return;
    }
    navigator.clipboard.writeText(input.value).then(copied).catch(function () {});
});
</script>
@endonce
