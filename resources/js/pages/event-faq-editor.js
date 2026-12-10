// The FAQ row of the event form (event/partials/faq-editor): what the form's Vue app itself holds
// of it, as a mixin, so the save bar, the unsaved-changes watch and revealField() see it as they see
// every other part. The questions and the editing of them are resources/js/pages/event-edit/
// EventFaq.vue, which edits this list in place. Its starting data is the island's `faq`
// (App\View\Events\FaqEditor). Nothing here is saved on its own: the list is posted with the form,
// and "Copy questions" and "Suggest questions" only add rows to it.

let faqKey = 0;

export function faqItem(row, extra) {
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
  },
  methods: {
    faqRowToggle() {
      this.faqOpen = ! this.faqOpen;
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
  },
};
