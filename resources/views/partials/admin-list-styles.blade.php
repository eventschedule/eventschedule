{{-- The list of the admin portal's pages (.page-table): a table from a tablet up, a stack of rows on
     a phone. A part of partials/admin-page-styles, which includes it inside its own style tag, at
     the place in the order its rules were written for. --}}
    /* A list of people or things, as a table that becomes a stack of rows on a phone: it used to
       scroll sideways there, with the action that mattered (a member's role, Remove) off the edge.
       From a tablet up it reads as the design-language review's rows, not a grid: no band behind
       the headings (they stay, small capitals labels, because a list sorts by them and a screen
       reader names a cell by them), no rules between columns, a hairline between rows, the first
       cell a name in full ink over one grey line (.c-sub, or .page-person's), a figure at the end
       of its cell (.c-num) and the row's action last (.c-actions). */
    .page-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.875rem;
    }
    .page-table th {
      border-bottom: 1px solid rgb(var(--ap-border));
      padding: 0.625rem 1rem;
      font-size: 0.75rem;
      font-weight: 600;
      letter-spacing: 0.06em;
      text-align: start;
      text-transform: uppercase;
      white-space: nowrap;
      color: rgb(var(--ap-ink-3));
    }
    /* A heading the list can be sorted by is a button, so a keyboard reaches it. */
    .page-sort {
      border: 0;
      padding: 0;
      background: none;
      font: inherit;
      letter-spacing: inherit;
      text-transform: inherit;
      color: inherit;
      cursor: pointer;
    }
    .page-sort:hover {
      color: rgb(var(--ap-ink));
    }
    /* The arrow that says which way the list runs. */
    .page-sort svg {
      display: inline-block;
      width: 0.75rem;
      height: 0.75rem;
      margin-inline-start: 0.125rem;
      vertical-align: -1px;
    }
    .page-sort:focus-visible {
      outline: 2px solid var(--brand-blue);
      outline-offset: 2px;
      border-radius: 0.125rem;
    }
    .page-table td {
      border-top: 1px solid rgb(var(--ap-border));
      padding: 0.75rem 1rem;
      vertical-align: middle;
      color: rgb(var(--ap-ink-2));
    }
    .page-table tbody tr:first-child td {
      border-top: 0;
    }
    /* No header band and no column rules: the portal's table look (.ap-card thead th, a sunken
       tint, and any border a page's markup gives a cell's side) is undone for the kit's lists. */
    .ap-card .page-table thead th,
    .page-table thead th {
      background: none;
      border-inline: 0;
    }
    .page-table td {
      border-inline: 0;
    }
    .page-table tbody td:first-child {
      color: rgb(var(--ap-ink));
    }
    .page-table tbody td:first-child > .c-strong:first-child,
    .page-table tbody td:first-child .page-person-text > :first-child {
      font-weight: 600;
    }
    .page-person {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      min-width: 0;
    }
    /* A long address with nowhere to break ran out of a phone's row and was cut by the card. */
    .page-person-text {
      min-width: 0;
      overflow-wrap: anywhere;
    }
    .page-table .c-actions {
      text-align: end;
      white-space: nowrap;
    }
    .page-table .c-actions > * + * {
      margin-inline-start: 0.875rem;
    }
    .page-table .c-actions form {
      display: inline;
    }
    .page-table .c-date {
      white-space: nowrap;
      color: rgb(var(--ap-ink-3));
    }
    /* A list with more columns than its card has room for, in a card that cuts what does not fit
       (an owner's Bookings: a full date, a type, a person, an amount, a status and up to three
       links): the date and the links may take a second line, where the one that mattered, Cancel
       or Accept, was out of the card on every laptop. Each link keeps its own words together. */
    .page-table.is-snug .c-date,
    .page-table.is-snug .c-actions {
      white-space: normal;
    }
    /* A chip that falls under its status starts where the status does. */
    .page-table.is-snug .event-status {
      margin-inline-end: 0.5rem;
    }
    .page-table.is-snug .event-status + .event-chip {
      margin-inline-start: 0;
    }
    .page-table.is-snug .c-actions > * {
      display: inline-block;
      white-space: nowrap;
    }
    @media (min-width: 640px) {
      .page-table.is-snug :is(th, td) {
        padding-inline: 0.75rem;
      }
      .page-table.is-snug .c-date.is-full {
        min-width: 9.75rem;
      }
      .page-table.is-snug .c-actions.is-several {
        min-width: 12.75rem;
      }
      .page-table.is-snug .c-actions.is-three {
        min-width: 11.5rem;
      }
      .page-table.is-snug .page-person-text {
        min-width: 9rem;
      }
      .page-table.is-snug .page-person-text .c-sub {
        overflow-wrap: anywhere;
      }
    }
    .page-table .col-status {
      width: 15rem;
    }
    .page-table .col-date {
      width: 9rem;
    }
    .page-table .col-act {
      width: 6rem;
    }
    /* The layout gives every select 1rem of padding on all sides with !important, which takes
       back the room the chevron needs: a member's role read "Viewe" and "Admi" under its own
       arrow. Said again here, as firmly, for the one select these lists hold. */
    .page-table input[type="text"],
    .page-table input[type="email"],
    .page-table input[type="number"],
    .page-table textarea {
      padding: 0.4rem 0.625rem !important;
      font-size: 0.875rem !important;
      line-height: 1.25rem !important;
    }
    /* The appointment editor's time menus are as wide as their text, and the layout's padding on
       every select takes back the room at the end the arrow is drawn in: "9:00 AM" ran under it. */
    #appt-editor-form select.range-start,
    #appt-editor-form select.range-end {
      padding-inline-end: 2.25rem !important;
    }
    .page-table select {
      min-width: 8rem;
      padding-block: 0.4rem !important;
      padding-inline: 0.75rem 2.25rem !important;
      font-size: 0.875rem !important;
      line-height: 1.25rem !important;
    }
    @media (max-width: 639.98px) {
      /* Out of sight, but still the list's headings to a screen reader: a column that cannot be
         sorted (a subscriber's Status and Date) has no other name on a phone. Only the head's
         controls are put away altogether, because a sort button clipped to a pixel was still a
         stop in the tab order, three to six invisible ones a list; the bar above the list does
         their work (partials/admin-page-script), and names the column on the cell itself. */
      .page-table thead {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
      }
      .page-table thead button,
      .page-table thead input,
      .page-table thead select,
      .page-table thead a {
        visibility: hidden;
      }
      .page-table,
      .page-table tbody {
        display: block;
      }
      .page-table tr {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.375rem 0.875rem;
        border-top: 1px solid rgb(var(--ap-border));
        padding: 0.75rem 1rem;
      }
      .page-table tbody tr:first-child {
        border-top: 0;
      }
      /* A row put away (the hidden attribute, or the class) stays away: the display above
         outranks both. Any list with rows that open needs this. */
      .page-table tr[hidden], .page-table tr.hidden { display: none; }
      /* The rows start where the card's name above them does. */
      .page-card.is-flush .page-table tr { padding-inline: 1.25rem; }
      .page-table td {
        border: 0;
        padding: 0;
      }
      .page-table td:empty {
        display: none;
      }
      .page-table .c-main {
        flex: 1 1 100%;
        min-width: 0;
      }
      .page-table .c-actions {
        margin-inline-start: auto;
      }
      .page-table colgroup {
        display: none;
      }
      /* A row that is a name and a date keeps them on one line. */
      .page-table.is-compact .c-main {
        flex: 1 1 0;
      }
      /* Room for a thumb around the small links. Written with the element, as the kit writes the
         rule this has to outrank (.event-url-strip button.event-link { padding: 0 }): without it
         the padding lost and the negative margin still applied. */
      .request-foot button.event-link,
      .request-foot a.event-link,
      .event-url-strip button.event-link,
      .event-url-strip a.event-link {
        padding: 0.8125rem 0.375rem;
        margin: -0.8125rem -0.125rem;
      }
      /* In a list the room is taken back in full, so a title that is a link starts on the same
         line as the text under it, and the links at a row's end are spaced by the row, not by
         what is left of their margins (two links sat 12px apart and a button in a form 26px). */
      .page-table button.event-link,
      .page-table a.event-link {
        padding: 0.8125rem 0.375rem;
        margin: -0.8125rem -0.375rem;
      }
      .page-table .c-actions {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 1.5rem 0.875rem;
      }
      .page-table .c-actions > * + * {
        margin-inline-start: 0;
      }
      .page-table .c-actions form {
        display: inline-flex;
      }
      .request-foot .request-answer {
        gap: 1.5rem;
      }
    }
    /* The pager under a list (partials/pager): what this page holds at the start, the pages at the end. */
    .ap-pager {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.625rem 1.25rem;
    }
    .ap-pager-count {
      margin: 0;
      font-size: 0.875rem;
      font-variant-numeric: tabular-nums;
      color: rgb(var(--ap-ink-2));
    }
    .ap-pager-track {
      display: flex;
      align-items: center;
      gap: 0.125rem;
      padding: 0.125rem;
      border: 1px solid rgb(var(--ap-border-strong));
      border-radius: 0.625rem;
      background: rgb(var(--ap-surface));
    }
    .ap-pager-key {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 2.75rem;
      height: 2.75rem;
      padding-inline: 0.5rem;
      border-radius: 0.5rem;
      font-size: 0.875rem;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
      color: rgb(var(--ap-ink));
      transition: background-color 0.15s;
    }
    a.ap-pager-key:hover,
    .ap-pager-key.is-on {
      background: rgb(var(--ap-surface-active));
    }
    /* In the dark the active surface is darker than the card and all but the same: the page you are
       on and the one pointed at are drawn lighter there. */
    .dark a.ap-pager-key:hover {
      background: rgb(var(--ap-surface-hover));
    }
    .dark .ap-pager-key.is-on {
      background: rgb(var(--ap-border-strong));
    }
    a.ap-pager-key:focus-visible {
      outline: 2px solid var(--brand-blue);
      outline-offset: -2px;
    }
    .ap-pager-key.is-arrow {
      font-size: 0.9375rem;
      font-weight: 400;
    }
    .ap-pager-key.is-off,
    .ap-pager-key.is-gap {
      color: rgb(var(--ap-ink-4));
    }
    [dir="rtl"] .ap-pager-arrow {
      display: inline-block;
      transform: scaleX(-1);
    }
    /* A dozen keys are wider than a phone: there the arrows and the page you are on are enough. */
    @media (max-width: 639px) {
      .ap-pager-key:not(.is-arrow):not(.is-on) {
        display: none;
      }
    }
