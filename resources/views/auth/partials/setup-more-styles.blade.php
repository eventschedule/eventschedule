{{-- A row that is folded away on a sign-in page of a selfhost install: the setup wizard's server and
     port, and the forgotten-password page's own way for whoever runs the site. --}}
<style {!! nonce_attr() !!}>
    .setup-more { margin-top: 1.25rem; }
    .setup-more summary { display: inline-flex; align-items: center; gap: .5rem; min-height: 2.75rem; font-size: .9375rem; font-weight: 600; color: var(--brand-blue-dark); cursor: pointer; list-style: none; border-radius: .25rem; }
    .setup-more summary::-webkit-details-marker { display: none; }
    .setup-more summary::before { content: ''; border-block: .3125rem solid transparent; border-inline-start: .5rem solid currentColor; }
    .setup-more[open] summary::before { transform: rotate(90deg); }
    [dir="rtl"] .setup-more[open] summary::before { transform: rotate(-90deg); }
    .setup-more summary:focus-visible { outline: 3px solid #7fa2f7; outline-offset: 2px; }
</style>
