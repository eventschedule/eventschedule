@props(['id', 'value', 'label' => null])

{{-- A command to run on the server, shown whole (it wraps: a long path cut off in a field hid the
     end of the command), with a Copy button beside it, or under it on a phone. Where the clipboard API is unavailable (an
     http:// selfhost install) the button selects the command instead, ready to copy by hand. The
     button is outlined: a page has one solid button. --}}
<div {{ $attributes->merge(['class' => 'flex items-start gap-2 max-[479px]:flex-col max-[479px]:items-stretch']) }}>
    <code id="{{ $id }}" dir="ltr" @if ($label) aria-label="{{ $label }}" @endif
        class="block flex-1 min-w-0 rounded-lg border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-900 px-3 py-2.5 font-mono text-sm text-gray-900 dark:text-gray-100 break-all select-all" v-pre>{{ $value }}</code>
    <button type="button" data-copy-command="{{ $id }}"
        class="ap-secondary-btn ap-btn-sm inline-flex shrink-0 items-center justify-center rounded-lg border border-gray-300 dark:border-gray-600 px-4 text-sm font-semibold text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
        <span data-copy-command-label>{{ __('messages.copy') }}</span>
    </button>
</div>

@once
<script {!! nonce_attr() !!}>
// One delegated listener for every command on the page.
document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-copy-command]');
    if (! btn) return;
    var code = document.getElementById(btn.getAttribute('data-copy-command'));
    var label = btn.querySelector('[data-copy-command-label]');
    if (! code || ! label) return;
    var range = document.createRange();
    range.selectNodeContents(code);
    var selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
    if (! navigator.clipboard) return;
    navigator.clipboard.writeText(code.textContent).then(function () {
        var original = label.textContent;
        label.textContent = @json(__('messages.copied'), JSON_UNESCAPED_UNICODE);
        setTimeout(function () { label.textContent = original; }, 2000);
    }).catch(function () {});
});
</script>
@endonce
