{{-- The FAQ row's look (event/partials/faq-editor), included in the event form's own <style>. Kept
     apart from the markup because a <style> inside the Vue mount is dropped by Vue's compiler.
     Ported from the approved prototype (2026-12-01). The kit's .event-row, .event-link,
     .event-icon-btn and .event-add-box do the rest. --}}

.faq-body .event-hint { margin-top: 0; }
.faq-list { border-top: 1px solid rgb(var(--ap-border)); }
.faq-list:empty { display: none; }
.faq-item { border-bottom: 1px solid rgb(var(--ap-border)); }
.faq-item.is-open { padding-bottom: .875rem; }
.faq-item.is-added, .faq-item.is-new { animation: faq-added 2.4s ease-out; }
@keyframes faq-added { 0%, 40% { background: color-mix(in srgb, var(--brand-blue) 9%, transparent); } 100% { background: transparent; } }
.faq-head { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: .5rem; min-height: 3.25rem; padding: .375rem 0; }
.faq-drag { align-self: center; }
button.faq-sum, form button.faq-sum { display: flex; flex-direction: column; align-items: stretch; gap: .125rem; min-width: 0; min-height: 0; padding: .25rem 0; border: 0; background: none; text-align: start; cursor: pointer; }
.faq-q { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; font-size: .9375rem; font-weight: 600; line-height: 1.35; color: rgb(var(--ap-ink)); overflow-wrap: anywhere; }
.faq-untitled { font-weight: 500; color: rgb(var(--ap-ink-3)); }
.faq-prev { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-size: .8125rem; line-height: 1.35; color: rgb(var(--ap-ink-3)); }
.faq-prev.is-warn, .faq-note.is-warn { color: #b45309; }
.dark .faq-prev.is-warn, .dark .faq-note.is-warn { color: #fbbf24; }
button.faq-sum:hover .faq-q { text-decoration: underline; text-decoration-color: rgb(var(--ap-border-strong)); text-underline-offset: 3px; }
.faq-open-title { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-size: .8125rem; font-weight: 600; letter-spacing: .02em; color: rgb(var(--ap-ink-3)); }
.faq-acts { display: flex; align-items: center; gap: .125rem; }
.faq-fold svg { transition: transform .2s; }
.faq-fold[aria-expanded="true"] svg { transform: rotate(180deg); }
.faq-fields { padding-inline-start: 1.75rem; padding-inline-end: 8.25rem; }
.faq-qin { font-weight: 600; }
.faq-fields .faq-error { margin: -.125rem 0 .5rem; }
.faq-acts .faq-fold { margin-inline-start: .375rem; }
.faq-label { display: block; margin: .25rem 0 .25rem; font-size: .8125rem; font-weight: 500; color: rgb(var(--ap-ink-2)); }
.faq-fields .faq-label + .faq-input { margin-top: 0; }
.faq-fields .faq-input + .faq-label, .faq-fields .faq-error + .faq-label { margin-top: .75rem; }
textarea.faq-answer { min-height: 5.5rem; field-sizing: content; max-height: 20rem; padding: .625rem .875rem; font-size: .9375rem; line-height: 1.5; resize: vertical; }
.faq-input.faq-err { border-color: #dc2626; }
.faq-error { margin: .375rem 0 0; font-size: .8125rem; color: #dc2626; }
.dark .faq-error { color: #f87171; }
.faq-also-wrap { margin-top: .875rem; padding: .75rem .875rem; border-radius: .75rem; background: var(--ap-tint-1); }
.faq-tools { display: flex; justify-content: flex-start; margin-top: .5rem; }
button.faq-copylink, form button.faq-copylink { display: inline-flex; align-items: center; gap: .375rem; min-height: 2rem; }
.faq-copylink svg { width: 1rem; height: 1rem; }
.faq-w-copy { display: inline-flex; align-items: center; gap: .375rem; }
.faq-count { margin: .25rem 0 0; font-size: .75rem; color: rgb(var(--ap-ink-3)); text-align: end; }
.faq-count.is-full { color: #b45309; }
.dark .faq-count.is-full { color: #fbbf24; }
.faq-w-copy svg { flex: none; }
.faq-filter { margin-bottom: .25rem; }
.faq-removed { display: flex; align-items: center; gap: .625rem; min-height: 3.25rem; padding-inline-start: 1.75rem; border-bottom: 1px solid rgb(var(--ap-border)); font-size: .875rem; color: rgb(var(--ap-ink-2)); }
.faq-mdhint { margin: .625rem 0 0; font-size: .8125rem; color: rgb(var(--ap-ink-3)); }
.faq-starters { display: grid; gap: .125rem; margin: .25rem 0 .75rem; padding: 0; list-style: none; }
button.faq-starter, form button.faq-starter, .faq-starter { display: inline-flex; align-items: center; gap: .625rem; min-height: 2.5rem; padding: 0 .5rem; margin-inline-start: -.5rem; border: 0; border-radius: .625rem; background: none; font-size: .9375rem; font-weight: 500; color: var(--brand-blue); text-align: start; cursor: pointer; }
button.faq-starter:hover { background: var(--ap-tint-1); }
.faq-starter-mark { display: inline-flex; align-items: center; justify-content: center; width: 1.25rem; height: 1.25rem; flex: none; border-radius: 999px; box-shadow: inset 0 0 0 1.5px currentColor; font-size: .9375rem; font-weight: 600; line-height: 1; }
.faq-starter.is-used { color: rgb(var(--ap-ink-3)); cursor: default; }
.faq-starter.is-used .faq-starter-mark { box-shadow: none; background: var(--ap-tint-2); color: rgb(var(--ap-ink-2)); }
.faq-starter-mark svg { width: .8125rem; height: .8125rem; }
.faq-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1.25rem; margin-top: .875rem; }
.faq-spark { width: 1rem; height: 1rem; flex: none; }
button.faq-suggest, form button.faq-suggest { display: inline-flex; align-items: center; gap: .375rem; }
.faq-suggest.is-locked { color: rgb(var(--ap-ink-2)); }
/* The word that opened a tick list reads as pressed while the list is open; the other waits. */
.faq-actions button.event-link[aria-expanded="true"] { color: rgb(var(--ap-ink)); font-weight: 600; text-decoration: underline; text-underline-offset: 4px; text-decoration-thickness: 2px; text-decoration-color: var(--brand-blue); }
.faq-actions button.event-link:disabled { color: rgb(var(--ap-ink-4)); cursor: default; text-decoration: none; }
.faq-pick-title .faq-spin { color: var(--brand-blue); }
.faq-spin { width: .875rem; height: .875rem; border-radius: 999px; border: 2px solid currentColor; border-inline-end-color: transparent; animation: faq-spin .8s linear infinite; }
@keyframes faq-spin { to { transform: rotate(360deg); } }
.faq-pick { padding: 1rem 1rem .75rem; }
.faq-pick-head { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem .75rem; margin-bottom: .5rem; }
.faq-pick-head .faq-label { margin: 0; }
.faq-select { flex: 1 1 14rem; width: auto; min-width: 0; padding: .5rem 2.25rem .5rem .75rem !important; font-size: .875rem; }
.faq-pick-head.is-ai { display: block; }
.faq-pick-title { display: flex; align-items: center; gap: .375rem; margin: 0; font-size: .875rem; font-weight: 600; color: rgb(var(--ap-ink)); }
.faq-pick-note { margin: .25rem 0 0; font-size: .8125rem; color: rgb(var(--ap-ink-3)); }
.faq-ticks { margin: 0; padding: 0; list-style: none; }
.faq-ticks > li + li { border-top: 1px solid rgb(var(--ap-border)); }
.faq-tick { display: flex; align-items: flex-start; gap: .75rem; padding: .625rem 0; cursor: pointer; }
.faq-check { flex: none; width: 1.125rem; height: 1.125rem; margin-top: .125rem; }
.faq-tick-text { display: grid; gap: .0625rem; min-width: 0; }
.faq-note { font-size: .75rem; font-weight: 600; color: rgb(var(--ap-ink-3)); }
.faq-ticks .is-here .faq-q, .faq-ticks .is-here .faq-prev { color: rgb(var(--ap-ink-3)); }
.faq-pick-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1rem; margin-top: .5rem; padding-top: .75rem; border-top: 1px solid rgb(var(--ap-border)); }
.faq-pick-btns { display: flex; align-items: center; gap: 1rem; margin-inline-start: auto; }
.faq-over { margin: 0; font-size: .8125rem; color: #b45309; }
.faq-said { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.faq-skel li { display: grid; gap: .375rem; padding: .75rem 0; }
.faq-skel li span { display: block; height: .75rem; border-radius: 999px; background: var(--ap-tint-2); animation: faq-pulse 1.4s ease-in-out infinite; }
.faq-skel li span:first-child { width: 55%; height: .875rem; }
.faq-skel li span:last-child { width: 85%; }
@keyframes faq-pulse { 50% { opacity: .45; } }
.faq-payoff { margin: .75rem 0 0; font-size: .875rem; }
@media (pointer: coarse) {
  .faq-drag { display: none; }
  .faq-fields { padding-inline-end: 0; }
  .faq-head { grid-template-columns: minmax(0, 1fr) auto; }
  button.faq-ibtn, form button.faq-ibtn { width: 2.75rem; height: 2.75rem; }
  .faq-fields, .faq-removed { padding-inline-start: 0; }
  button.faq-copylink, form button.faq-copylink { min-height: 2.75rem; }
  .faq-starter { min-height: 2.75rem; }
  .faq-actions button.event-link, form .faq-actions button.event-link, .faq-payoff a { display: inline-flex; align-items: center; min-height: 2.75rem; }
  .faq-actions { row-gap: 0; }
}
@media (max-width: 639px) {
  .faq-acts .faq-ibtn:not(.is-remove):not(.faq-fold) { display: none; }
  .faq-item.is-open { display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-auto-flow: row dense; column-gap: .5rem; padding-top: .625rem; }
  .faq-item.is-open .faq-head, .faq-item.is-open .faq-fields { display: contents; }
  .faq-item.is-open .faq-drag { display: none; }
  .faq-item.is-open .faq-qin { grid-column: 1 / -1; order: 1; }
  .faq-item.is-open .faq-error { grid-column: 1 / -1; order: 2; margin: .375rem 0 0; }
  .faq-item.is-open .faq-answer { grid-column: 1 / -1; order: 3; margin-top: .5rem; }
  .faq-item.is-open .faq-also-wrap { grid-column: 1 / -1; order: 4; }
  .faq-item.is-open .faq-tools { grid-column: 1; order: 5; align-self: center; margin-top: .25rem; }
  .faq-item.is-open .faq-acts { grid-column: 2; order: 5; margin-top: .25rem; }
  .faq-item.is-open .faq-acts .faq-ibtn { display: inline-flex; }
}
