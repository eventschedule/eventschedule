{{-- The free tools' grid and cards, as plain CSS for a <style> element: the hub (marketing/tools)
     and the strip of the other tools at the foot of each tool's page (components/marketing/more-tools)
     both print it, so a card looks the same in both places. Its notes are Blade comments so they
     are not sent. --}}
{{-- The grid. Its column counts come from FreeTools::grid(), which also says how many cards at
     the front span two columns, so the last row is always full at every width. --}}
.tl-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1rem; grid-auto-flow: row dense; }
@media (min-width: 640px) {
    .tl-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .tl-grid[data-lg="1"] { grid-template-columns: minmax(0, 1fr); }
    .tl-grid .is-wide-sm { grid-column: span 2; }
}
@media (min-width: 1024px) {
    .tl-grid[data-lg="3"] { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .tl-grid .is-wide-sm { grid-column: auto; }
    .tl-grid .is-wide-lg { grid-column: span 2; }
}

.tl-card { display: flex; flex-direction: column; padding: 0.75rem; transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease; }
.tl-card:hover { transform: translateY(-3px); box-shadow: var(--hp-pop-shadow); border-color: var(--hp-line-2); }
.tl-card-body { display: flex; flex: 1; flex-direction: column; padding: 1.25rem 0.75rem 0.75rem; }
{{-- A card with no picture above it (the strip on a tool's page) starts its words at the top. --}}
.tl-card.is-compact .tl-card-body { padding-top: 0.75rem; }
.tl-card-name { display: flex; align-items: center; gap: 0.6rem; }
.tl-card-name svg { width: 1.5rem; height: 1.5rem; flex: none; color: var(--hp-blue); }
#hp .tl-card .hp-h3 { font-size: clamp(1.3rem, 0.6vw + 1.1rem, 1.6rem); }
.tl-card-desc { margin-top: 0.6rem; color: var(--hp-ink-2); line-height: 1.55; text-wrap: pretty; }
.tl-card .hp-more { margin-top: auto; padding-top: 1.1rem; }
.tl-card .hp-more::after { content: ""; position: absolute; inset: 0; border-radius: inherit; }
.tl-card .hp-more:focus-visible { outline: none; }
.tl-card:has(.hp-more:focus-visible) { outline: 2px solid var(--hp-blue); outline-offset: 3px; }

@media (prefers-reduced-motion: reduce) {
    .tl-card { transition: none; }
    .tl-card:hover { transform: none; }
}
