// The FAQ row of the event form (event/partials/faq-editor): a mixin of the form's Vue app, so the
// save bar, the unsaved-changes watch and revealField() see it as they see every other part.
// Its starting data is the island's `faq` (App\View\Events\FaqEditor). Nothing here is saved on
// its own: the list is posted with the form, and "Copy questions" and "Suggest questions" only
// add rows to it.

let faqKey = 0;

function faqItem(row, extra) {
  return Object.assign({
    key: ++faqKey,
    id: row.id || null,
    anchor: row.anchor || null,
    q: row.q || '',
    a: row.a || '',
    savedQ: row.savedQ === undefined ? null : row.savedQ,
    savedA: row.savedA === undefined ? null : row.savedA,
    also: !! row.also,
    err: row.err || '',
    open: false,
    added: false,
    alsoShown: !! row.also,
  }, extra || {});
}

function postJson(url, body) {
  const config = window.EventEditConfig || {};
  return fetch(url, {
    method: body ? 'POST' : 'GET',
    headers: Object.assign({ 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrfToken || '' } : {}),
    body: body ? JSON.stringify(body) : undefined,
  }).then((r) => r.json().catch(() => ({})).then((data) => {
    if (! r.ok || data.error) {
      throw new Error(data.error || 'failed');
    }
    return data;
  }));
}

export const faqEditorMixin = {
  data() {
    const config = (window.EventEditConfig && window.EventEditConfig.faq) || null;
    const items = config ? config.items.map((row) => faqItem(row, { open: !! row.err })) : [];
    const hashOpens = typeof location !== 'undefined' && location.hash === '#section-faq';
    return {
      faqEnabled: !! config,
      faq: Object.assign({
        items: [], savedIds: [], hasSaved: false, hasAnswered: false, alsoOn: {}, source: null,
        starters: [], suggest: 'hidden', first: false, max: 30, answerMax: 5000, pageUrl: '', urls: {}, labels: {},
      }, config || {}, {
        items: items,
        removed: null,
        lostSaved: false,
        pick: null,
        failed: false,
        live: '',
        copied: null,
        used: {},
        sources: [],
      }),
      faqOpen: !! (config && (config.open || hashOpens)),
      faqMounted: false,
      faqDragFrom: null,
      faqTouch: typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(pointer: coarse)').matches : false,
    };
  },
  computed: {
    // The row's line: the questions, or the first one with no answer, named first.
    faqSummary() {
      const L = this.faq.labels;
      const asked = this.faq.items.filter((it) => it.q.trim());
      if (! asked.length) {
        return { text: L.prompt || '', empty: true, warn: false };
      }
      const missing = asked.find((it) => ! it.a.trim());
      if (missing) {
        return { text: (L.no_answer_named || '').replace(':question', () => missing.q.trim()), empty: false, warn: true };
      }
      return { text: asked.map((it) => it.q.trim()).join(' · '), empty: false, warn: false };
    },
    // What Save posts, as one value the unsaved-changes watch can hear (listTabs in event-edit.js).
    // Opening a question or a tick list is not a change.
    faqPosted() {
      return JSON.stringify(this.faq.items.map((it) => [it.id, it.q, it.a, it.also]));
    },
    // "Saving removes questions from this event's FAQ." when a saved question is gone.
    faqRemoves() {
      if (! this.faqEnabled) {
        return '';
      }
      const here = this.faq.items.map((it) => it.id).filter(Boolean);
      const gone = this.faq.savedIds.some((id) => here.indexOf(id) === -1);
      return gone ? this.faq.labels.saving_removes : '';
    },
    // "Saving also changes this answer on ...", for each question whose toggle is on.
    faqStanding() {
      if (! this.faqEnabled) {
        return '';
      }
      return this.faq.items
        .filter((it) => it.also && it.id && this.faq.alsoOn[it.id] && it.q === it.savedQ)
        .map((it) => this.faq.labels.also_saving.replace(':names', () => this.faq.alsoOn[it.id]))
        .join(' ');
    },
    // Up to three starters in the schedule's language, fitted to what the form says now (parking
    // and access need a place, giving a ticket away needs tickets). Gone once the event has saved
    // questions; one already used stays, with a check.
    faqStarters() {
      if (this.faq.hasSaved) {
        return [];
      }
      const used = this.faq.used;
      if (! Object.keys(used).length && this.faq.items.length >= 3) {
        return [];
      }
      const hasPlace = !! (this.isInPerson && (this.selectedVenue || (this.venueName || '').trim()));
      const sells = this.ticketMode === 'tickets';
      return this.faq.starters.filter((s) => used[s.key]
        || (s.needs === 'venue' ? hasPlace : (s.needs === 'tickets' ? sells : true))).slice(0, 3);
    },
    faqCopyWord() {
      const L = this.faq.labels;
      const src = this.faq.source;
      return src && src.recent && ! this.faq.items.length
        ? L.copy_from.replace(':name', () => src.name)
        : L.copy_from_another;
    },
    faqSourcesShown() {
      const pick = this.faq.pick;
      const filter = pick && pick.filter ? pick.filter.trim().toLowerCase() : '';
      const list = this.faq.sources.filter((src) => ! filter || src.name.toLowerCase().indexOf(filter) !== -1);
      // The one being shown stays in the list while a filter hides the rest.
      if (pick && pick.src && ! list.some((src) => src.hash === pick.src)) {
        const current = this.faq.sources.find((src) => src.hash === pick.src);
        if (current) { list.unshift(current); }
      }
      return list;
    },
    faqPickCount() {
      return this.faq.pick && this.faq.pick.rows ? this.faq.pick.rows.filter((r) => r.ticked).length : 0;
    },
    faqPickOver() {
      return this.faq.items.length + this.faqPickCount > this.faq.max;
    },
    faqPickLabel() {
      const L = this.faq.labels;
      const n = this.faqPickCount;
      return (L.add_counts || [])[n] || String(n);
    },
  },
  mounted() {
    this.faqMounted = true;
    // A refused save: the question it points at comes into view once the page is laid out. The
    // page's load-time scroll guard (event/edit) brings eventLoadFocus into view after every load
    // listener, so this only names it.
    const refused = this.faq.items.find((it) => it.err);
    if (refused) {
      window.addEventListener('load', () => { window.eventLoadFocus = 'faq_q_' + refused.key; });
    }
  },
  methods: {
    faqPlain(text) {
      return String(text || '').replace(/\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/[*_`#>]+/g, '').replace(/\s+/g, ' ').trim();
    },
    faqFocus(id, scroll) {
      this.$nextTick(() => {
        const el = document.getElementById(id);
        if (! el) { return; }
        el.focus({ preventScroll: true });
        if (scroll !== false) {
          const r = el.getBoundingClientRect();
          if (r.top < 80 || r.bottom > window.innerHeight - 140) {
            window.scrollTo(0, r.top + window.scrollY - 200);
          }
        }
      });
    },
    faqChanged() {
      if (this.markTabDirty) { this.markTabDirty('section-details'); }
    },
    faqRowToggle() {
      this.faqOpen = ! this.faqOpen;
    },
    faqToggle(it) {
      it.open = ! it.open;
      it.added = false;
      this.faqFocus(it.open ? 'faq_q_' + it.key : null, false);
    },
    faqTyped(it) {
      if (it.err && it.q.trim()) {
        it.err = '';
      }
    },
    faqNew(q, a, extra) {
      const it = faqItem({ q: q, a: a }, extra);
      this.faq.items.push(it);
      this.faq.removed = null;
      this.faqChanged();
      return it;
    },
    faqAdd() {
      if (this.faq.items.length >= this.faq.max) { return; }
      const it = this.faqNew('', '', { open: true });
      this.faqFocus('faq_q_' + it.key);
    },
    faqStarter(s) {
      if (this.faq.items.length >= this.faq.max) { return; }
      this.faq.used[s.key] = true;
      const it = this.faqNew(s.q, '', { open: true });
      this.faqFlash([it]);
      this.faqFocus('faq_a_' + it.key);
    },
    faqFlash(items) {
      items.forEach((it) => { it.added = true; });
      setTimeout(() => items.forEach((it) => { it.added = false; }), 2400);
    },
    faqMove(i, step) {
      const j = i + step;
      if (j < 0 || j >= this.faq.items.length) { return; }
      const list = this.faq.items;
      list.splice(j, 0, list.splice(i, 1)[0]);
      this.faq.removed = null;
      this.faqChanged();
      // The button pressed moved with its row; keep the caret on it.
      this.$nextTick(() => {
        const row = document.querySelector('.faq-item[data-faq-index="' + j + '"]');
        const btns = row ? row.querySelectorAll('.faq-acts .faq-ibtn') : [];
        const btn = btns[step < 0 ? 0 : 1];
        if (btn && ! btn.disabled) { btn.focus(); } else if (row) { const fold = row.querySelector('.faq-fold'); if (fold) { fold.focus(); } }
      });
    },
    faqRemove(i) {
      const gone = this.faq.items.splice(i, 1)[0];
      if (this.faq.removed && this.faq.removed.item.id) {
        this.faq.lostSaved = true;
      }
      this.faq.removed = { item: gone, at: i };
      this.faqChanged();
      this.$nextTick(() => {
        const undo = document.querySelector('#event-faq-body .faq-undo');
        if (undo) { undo.focus(); }
      });
    },
    faqUndo() {
      const r = this.faq.removed;
      if (! r) { return; }
      this.faq.items.splice(Math.min(r.at, this.faq.items.length), 0, r.item);
      this.faq.removed = null;
      this.$nextTick(() => {
        const row = document.querySelector('.faq-item[data-faq-index="' + r.at + '"] .faq-fold');
        if (row) { row.focus(); }
      });
    },
    // The browser refused Save over a question left empty under an answer.
    faqInvalid(it) {
      it.open = true;
      it.err = this.faq.labels.question_needed;
      this.faqOpen = true;
    },
    // A field inside the row is where a refused save points: open the row and its question.
    faqReveal(el) {
      this.faqOpen = true;
      const row = el && el.closest ? el.closest('.faq-item') : null;
      if (row) {
        const it = this.faq.items[Number(row.getAttribute('data-faq-index'))];
        if (it) { it.open = true; }
      }
    },
    faqAnswerChanged(it) {
      if (it.id && it.savedA && it.a !== it.savedA && this.faq.alsoOn[it.id]) {
        it.alsoShown = true;
      }
    },
    faqAlsoShown(it) {
      // Only while the question reads as it does on the other events: they are found by it.
      return !! (it.id && this.faq.alsoOn[it.id] && (it.alsoShown || it.also) && it.a.trim() && it.a !== it.savedA && it.q === it.savedQ);
    },
    faqAlsoLabel(it) {
      return this.faq.labels.also.replace(':names', () => this.faq.alsoOn[it.id] || '');
    },
    faqAlsoToggle(it) {
      it.also = ! it.also;
      this.faqChanged();
    },
    faqCopyLink(it) {
      const url = this.faq.pageUrl + '#faq-' + it.anchor;
      if (this.faqTouch && navigator.share) {
        navigator.share({ title: it.q, url: url }).catch(() => {});
        return;
      }
      const done = () => {
        this.faq.copied = it.key;
        setTimeout(() => { if (this.faq.copied === it.key) { this.faq.copied = null; } }, 2000);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(done, () => window.prompt('', url));
      } else {
        window.prompt('', url);
      }
    },
    faqRowsFor(list) {
      const here = this.faq.items.map((it) => it.q.trim().toLowerCase());
      return list.map((r) => {
        const isHere = here.indexOf(String(r.question || '').trim().toLowerCase()) !== -1;
        return { q: r.question || '', a: r.answer || '', here: isHere, ticked: ! isHere };
      });
    },
    faqOpenPick(kind) {
      if (this.faq.pick) {
        if (this.faq.pick.kind === kind) { this.faqPickClose(); }
        return;
      }
      this.faq.failed = false;
      if (kind === 'copy') {
        const src = this.faq.source ? this.faq.source.hash : '';
        this.faq.pick = { kind: 'copy', src: src, rows: [], filter: '', busy: false };
        if (! this.faq.sources.length) {
          // The named event stands in the picker while the list loads.
          if (this.faq.source) { this.faq.sources = [{ hash: src, name: this.faq.source.name, date: '' }]; }
          postJson(this.faq.urls.sources + (window.EventEditConfig && window.EventEditConfig.encodedEventId ? '?except=' + encodeURIComponent(window.EventEditConfig.encodedEventId) : ''))
            .then((data) => {
              this.faq.sources = data.events || [];
              if (this.faq.pick && ! this.faq.pick.src && this.faq.sources.length) { this.faq.pick.src = this.faq.sources[0].hash; }
            })
            .catch(() => {});
        }
        if (src) { this.faqPickSource(src); }
        this.faqFocus('faq_src', false);
        return;
      }
      this.faq.pick = { kind: 'ai', busy: true, rows: [] };
      const field = (id) => { const el = document.getElementById(id); return el ? (el._easyMDE ? el._easyMDE.value() : el.value) : ''; };
      const venue = this.isInPerson && this.selectedVenue
        ? [this.selectedVenue.name, this.selectedVenue.address1, this.selectedVenue.city].filter(Boolean).join(', ')
        : (this.isInPerson ? (this.venueName || '') : '');
      postJson(this.faq.urls.suggest, {
        name: field('event_name') || (this.event && this.event.name) || '',
        short_description: field('short_description'),
        description: field('description'),
        venue: venue,
        online: !! this.isOnline,
        tickets: this.ticketMode === 'tickets',
        existing: this.faq.items.map((it) => it.q).filter((q) => q.trim()),
      }).then((data) => {
        if (! this.faq.pick || this.faq.pick.kind !== 'ai') { return; }
        this.faq.pick = { kind: 'ai', busy: false, rows: this.faqRowsFor(data.faqs || []) };
        this.faq.live = this.faq.labels.ready;
        setTimeout(() => { this.faq.live = ''; }, 1500);
        this.$nextTick(() => { const box = document.querySelector('#event-faq-body .faq-check'); if (box) { box.focus(); } });
      }).catch(() => {
        this.faq.pick = null;
        this.faq.failed = true;
      });
    },
    faqPickSource(hash) {
      if (! this.faq.pick) { return; }
      this.faq.pick.src = hash;
      this.faq.pick.rows = [];
      postJson(this.faq.urls.faqs.replace('__HASH__', encodeURIComponent(hash)))
        .then((data) => {
          if (this.faq.pick && this.faq.pick.src === hash) {
            this.faq.pick.rows = this.faqRowsFor(data.faqs || []);
          }
        })
        .catch(() => {});
    },
    faqPickClose() {
      const kind = this.faq.pick ? this.faq.pick.kind : '';
      this.faq.pick = null;
      this.$nextTick(() => {
        const word = document.querySelector('#event-faq-body ' + (kind === 'ai' ? '.faq-suggest' : '.faq-copy-open'));
        if (word) { word.focus(); }
      });
    },
    faqPickAdd() {
      if (! this.faq.pick || this.faqPickOver) { return; }
      const added = this.faq.pick.rows.filter((r) => r.ticked).map((r) => this.faqNew(r.q, r.a));
      this.faq.pick = null;
      this.faqFlash(added);
    },
    // Reordering by the handle, where a pointer can (the handle is hidden on touch).
    faqDragStart(e, i) {
      this.faqDragFrom = i;
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', '');
      }
    },
    faqDragOver(e) {
      if (this.faqDragFrom !== null) { e.preventDefault(); }
    },
    faqDrop(e, to) {
      if (this.faqDragFrom === null) { return; }
      e.preventDefault();
      const from = this.faqDragFrom;
      this.faqDragFrom = null;
      if (from !== to) {
        this.faq.items.splice(to, 0, this.faq.items.splice(from, 1)[0]);
        this.faqChanged();
      }
    },
  },
};
