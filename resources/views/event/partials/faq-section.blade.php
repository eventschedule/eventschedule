{{-- The event's FAQ on its guest page (event/show-guest), after the agenda. Only answered questions
     (EventFaq::scopeAnswered()), each a native <details> whose id is its address (#faq-<anchor>),
     so it works with no script, opens for find-in-page, and a link sent to one answer lands on it.
     Its look is .gk-faq* in partials/guest-stage-styles, its script the one below.

     Stays shown while the checkout form is open (data-keep-with-form, read by hidePanelsBelow()):
     a buyer with a question mid-checkout reads the answer instead of leaving. In a frame
     ($embedEvent) it is read-only: no link to copy, since an embed's address is not the event's.

     The owner's question is printed escaped; the answer is the narrow FAQ HTML (FaqMarkdown), and
     a `dir` sits on each text, never on the <details>, so the marker follows the page. --}}
@php
    $faqAnswerUrl = $embedEvent ? null : $event->getGuestUrl($subdomain, false, true);
@endphp
<section id="gp-faq" data-keep-with-form class="gk-o5 gk-sec gk-sec-rule {{ $role->isRtl() ? 'rtl' : '' }}" aria-labelledby="es-faq-title">
  <h2 id="es-faq-title" class="gk-label">{{ $role->customLabel('faq') }}</h2>
  <div class="gk-faq">
    @foreach ($guestFaqs as $faq)
      @php
        $faqQuestion = $faq->questionInLanguage($displayLang, $eventTargetLang);
        $faqAnswer = $faq->answerHtmlInLanguage($displayLang, $eventTargetLang);
      @endphp
      <details class="gk-faq-item" id="{{ $faq->elementId() }}" @if ($guestFaqs->count() === 1) open @endif>
        <summary class="gk-faq-q"><span class="gk-faq-qt" dir="{{ content_dir_for_language($faqQuestion, $displayLang) }}">{{ $faqQuestion }}</span><svg class="gk-faq-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg></summary>
        <div class="gk-faq-a">
          <div class="gk-faq-text" dir="{{ content_dir_for_language($faqAnswer, $displayLang) }}">{!! $faqAnswer !!}</div>
          @if ($faqAnswerUrl)
          <div class="gk-faq-tools">
            <button type="button" class="gk-faq-link" data-faq-link data-url="{{ $faqAnswerUrl }}#{{ $faq->elementId() }}"
              data-word-copy="{{ __('messages.copy_link') }}" data-word-share="{{ __('messages.share') }}" data-word-done="{{ __('messages.faq_link_copied') }}"
              aria-label="{{ __('messages.faq_copy_link_to', ['question' => $faqQuestion]) }}" data-label-share="{{ __('messages.faq_share_question', ['question' => $faqQuestion]) }}">
              <span class="gk-faq-ico gk-faq-ico-link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244"/></svg></span>
              <span class="gk-faq-ico gk-faq-ico-share"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg></span>
              <span class="gk-faq-ico gk-faq-ico-done"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg></span>
              <span data-faq-word>{{ __('messages.copy_link') }}</span>
            </button>
            <span class="gk-faq-said" aria-live="polite"></span>
          </div>
          @endif
        </div>
      </details>
    @endforeach
  </div>
</section>
<script {!! nonce_attr() !!}>
(function () {
  var root = document.getElementById('gp-faq');
  if (!root) { return; }
  var canShare = window.matchMedia && window.matchMedia('(pointer: coarse)').matches && !!navigator.share;
  root.querySelectorAll('[data-faq-link]').forEach(function (btn) {
    var word = btn.querySelector('[data-faq-word]');
    if (canShare) { btn.classList.add('is-share'); word.textContent = btn.dataset.wordShare; btn.setAttribute('aria-label', btn.dataset.labelShare); }
    var said = btn.parentNode.querySelector('.gk-faq-said');
    var timer;
    btn.addEventListener('click', function () {
      var url = btn.dataset.url;
      if (canShare) {
        var title = btn.closest('details').querySelector('.gk-faq-qt').textContent;
        navigator.share({ title: title, url: url }).catch(function () {});
        return;
      }
      var done = function () {
        btn.classList.add('is-done'); word.textContent = btn.dataset.wordDone; said.textContent = btn.dataset.wordDone;
        clearTimeout(timer);
        timer = setTimeout(function () { btn.classList.remove('is-done'); word.textContent = btn.dataset.wordCopy; said.textContent = ''; }, 2000);
      };
      var fallback = function () {
        if (btn.parentNode.parentNode.querySelector('.gk-faq-field')) { return; }
        var f = document.createElement('input');
        f.type = 'text'; f.readOnly = true; f.value = url; f.dir = 'ltr'; f.className = 'gk-faq-field';
        f.setAttribute('aria-label', btn.getAttribute('aria-label'));
        btn.parentNode.after(f); f.focus(); f.select();
      };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url).then(done, fallback); } else { fallback(); }
    });
  });
  // Arriving from a link to one answer: open it, bring it clear of the bar, and mark it for a moment.
  function arrive() {
    var id = '';
    try { id = decodeURIComponent(location.hash.slice(1)); } catch (e) { return; }
    if (id !== 'gp-faq' && id.indexOf('faq-') !== 0) { return; }
    var item = null;
    root.querySelectorAll('details').forEach(function (d) { if (d.id === id) { item = d; } });
    document.documentElement.style.scrollBehavior = 'auto';
    if (!item) { window.scrollTo(0, root.getBoundingClientRect().top + window.scrollY - 88); return; }
    item.open = true;
    window.scrollTo(0, item.getBoundingClientRect().top + window.scrollY - 88);
    item.querySelector('summary').focus({ preventScroll: true });
    item.classList.remove('is-fading'); item.classList.add('is-arrived');
    var end = function () { item.classList.add('is-fading'); setTimeout(function () { item.classList.remove('is-arrived', 'is-fading'); }, 1300); };
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      document.addEventListener('pointerdown', end, { once: true });
    } else {
      setTimeout(end, 2500);
    }
  }
  window.addEventListener('hashchange', arrive);
  if (document.readyState === 'complete') { arrive(); } else { window.addEventListener('load', arrive); }
  // Print opens every answer, and closes again what was closed.
  var wasClosed = [];
  window.addEventListener('beforeprint', function () { wasClosed = [].filter.call(root.querySelectorAll('details'), function (d) { return !d.open; }); wasClosed.forEach(function (d) { d.open = true; }); });
  window.addEventListener('afterprint', function () { wasClosed.forEach(function (d) { d.open = false; }); });
})();
</script>
