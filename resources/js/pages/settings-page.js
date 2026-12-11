// The settings page's own script (resources/views/profile/edit.blade.php, /settings), moved out of
// the page's inline <script> into the Vite build (lane I, the inline script budget: the stage-A
// recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation): which section is shown (the one a
// refused save left a message in, then the one the address names, then the one visited last), the
// list and the phone's headers, the address and ?tab= / ?highlight=, a row opened again after a
// form inside it saved, [data-reveal] links, the unsaved dots, and the page held at the top while
// it loads.
//
// The server wrote one value into the old inline code, the settings page's own address; it rides
// in ONE nonce'd data island printed where the script was, window.SettingsPageConfig. The island's
// script also keeps the three lines the old script ran first, WHILE the page was parsed: the
// scroll guard (`_scrollGuard`, a global this module removes once the page has loaded) and
// `window._settingsLoading`. Left in a module they would start only once the page is parsed, and a
// scroll before that would no longer be held.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) after the profile card's and the backup tool's (their partials come first
// in the page), and layouts/app prints them in the head ahead of public/js/searchable-select.js and
// resources/js/app.js, so its DOMContentLoaded listener is again registered after theirs, as when
// all three were inline. The inline scripts the layout prints after the page (the support chat's,
// the sign-out link's, the cookie banner's, the beacon's) now register theirs first; none of them
// reads or writes a section, the address or the scroll.

const SettingsPageConfig = window.SettingsPageConfig;


    // Section navigation functionality
    document.addEventListener('DOMContentLoaded', function() {
        const sectionLinks = document.querySelectorAll('.section-nav-link');
        const sections = document.querySelectorAll('.section-content');
        const mobileHeaders = document.querySelectorAll('.mobile-section-header');

        function stored(key) {
            try { return localStorage.getItem(key); } catch (e) { return null; }
        }

        // Function to sync mobile accordion headers
        function syncMobileHeaders(sectionId) {
            mobileHeaders.forEach(header => {
                if (header.getAttribute('data-section') === sectionId) {
                    header.classList.add('active');
                } else {
                    header.classList.remove('active');
                }
            });
        }

        // Function to show a specific section and hide others
        function showSection(sectionId, preventScroll = false) {
            sections.forEach(section => {
                if (section.id === sectionId) {
                    section.style.display = 'block';
                } else {
                    section.style.display = 'none';
                }
            });

            // The save bar belongs to the Profile card and is shown with it.
            const profileBar = document.getElementById('profile-save-bar-wrap');
            if (profileBar) {
                profileBar.hidden = sectionId !== 'section-profile';
            }

            // Update active link
            sectionLinks.forEach(link => {
                if (link.getAttribute('data-section') === sectionId) {
                    link.classList.add('nav-active');
                } else {
                    link.classList.remove('nav-active');
                }
            });

            // Sync mobile accordion headers
            syncMobileHeaders(sectionId);

            // Save to localStorage for cross-page persistence
            try { localStorage.setItem('lastSettingsSection', sectionId); } catch (e) {}

            // Update URL hash
            if (history.replaceState) {
                history.replaceState(null, null, '#' + sectionId);
            } else {
                window.location.hash = sectionId;
            }

            // Prevent scroll if requested
            if (preventScroll) {
                window.scrollTo(0, 0);
            }
        }

        // The rows, the summaries and "open what holds this" all go through this one function.
        FormKit.showSection = showSection;

        function isSection(id) {
            const element = id ? document.getElementById(id) : null;

            return !! (element && element.classList.contains('section-content'));
        }

        // A tab can hold several sections, one under the other (.settings-block). One that an
        // address names, or that a refused save left a message in, is moved to once the page has
        // settled: the page holds itself at the top while it loads (the scroll guard below).
        // The first block of a tab is where the tab opens anyway.
        function blockOf(element) {
            const block = element && element.closest ? element.closest('.settings-block') : null;

            return block && block.previousElementSibling ? block : null;
        }
        function moveTo(block) {
            if (block) {
                window._settingsMoveTo = block;
                if (document.readyState === 'complete' && ! window._settingsLoading) {
                    block.scrollIntoView({ block: 'start' });
                }
            }
        }

        // Pressing the section you are on leaves its rows as they are: it used to press the first
        // tab inside it, which with rows would open one nobody asked for.
        sectionLinks.forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                showSection(this.getAttribute('data-section'));
            });
        });

        mobileHeaders.forEach(header => {
            header.addEventListener('click', function() {
                showSection(this.getAttribute('data-section'));
            });
        });

        // Rows start closed, so nothing remembers one: these two keys only misled the Help link.
        try {
            localStorage.removeItem('profileActiveTab');
            localStorage.removeItem('paymentActiveTab');
        } catch (e) {}

        // Which section to open: the one a refused save left a message in, then whatever the
        // address names (a section, a row, or a field inside one), then the last one visited.
        // A hash that names nothing here used to hide every section.
        function initializeSections() {
            // Read before a section is shown: showing one rewrites the address to the tab's own.
            const named = document.getElementById(window.location.hash.replace(/^#/, '') || ' ');
            if (FormKit.routeErrors().length) {
                moveTo(blockOf(document.querySelector('.section-content ul.text-red-600, .section-content ul.text-red-400, .section-content [data-field-error]:not(:empty)')));
                return;
            }
            if (FormKit.openFromHash(window.location.hash)) {
                window.scrollTo(0, 0);
                moveTo(blockOf(named));
                return;
            }
            // The last one visited. A name stored before the sections were gathered into tabs
            // names a section inside one now: its tab is the one to show.
            const saved = document.getElementById(stored('lastSettingsSection') || ' ');
            const savedTab = saved ? saved.closest('.section-content') : null;
            if (savedTab) {
                showSection(savedTab.id, true);
            } else if (sections[0]) {
                showSection(sections[0].id, true);
            }
        }

        window.addEventListener('hashchange', function() {
            const named = document.getElementById(window.location.hash.replace(/^#/, '') || ' ');
            if (FormKit.openFromHash(window.location.hash)) {
                moveTo(blockOf(named));
            }
        });

        initializeSections();

        const urlParams = new URLSearchParams(window.location.search);

        // ?tab= opens that row of the profile (the unsubscribe page links to ?tab=general, whose
        // fields are always on the page, so it needs nothing).
        const requestedTab = urlParams.get('tab');
        if (requestedTab && document.getElementById('profile-tab-' + requestedTab) && ! FormKit.errorSections().length) {
            showSection('section-profile', true);
            FormKit.openRow('profile', requestedTab);
        }

        // A form inside a row reloads the page when it saves. The row it was in is opened again
        // once, so the result of connecting or unlinking is where the person was looking.
        const REOPEN = 'settingsOpenRow';
        document.addEventListener('submit', function(event) {
            // Not a submit that was called off: the old unlink button, answered with Cancel, used to be
            // remembered, and the row opened by itself on the next visit.
            if (event.defaultPrevented) {
                return;
            }
            const pane = event.target.closest ? event.target.closest('.event-subrow-body') : null;
            const row = pane && pane.id ? document.querySelector('button[data-row-group][aria-controls="' + pane.id + '"]') : null;
            if (row) {
                try { sessionStorage.setItem(REOPEN, row.getAttribute('data-row-group') + ':' + row.getAttribute('data-tab')); } catch (e) {}
            }
        });
        try {
            const reopen = sessionStorage.getItem(REOPEN);
            sessionStorage.removeItem(REOPEN);
            if (reopen && ! FormKit.errorSections().length) {
                const parts = reopen.split(':');
                const row = document.querySelector('button[data-row-group="' + parts[0] + '"][data-tab="' + parts[1] + '"]');
                const section = row ? row.closest('.section-content') : null;
                if (section && section.style.display === 'block') {
                    FormKit.openRow(parts[0], parts[1]);
                }
            }
        } catch (e) {}

        // A link or button that shows one more thing in place: [data-reveal="id"].
        document.addEventListener('click', function(event) {
            const trigger = event.target.closest ? event.target.closest('[data-reveal]') : null;
            if (! trigger) {
                return;
            }
            const target = document.getElementById(trigger.getAttribute('data-reveal'));
            if (! target) {
                return;
            }
            event.preventDefault();
            target.hidden = ! target.hidden;
            trigger.setAttribute('aria-expanded', target.hidden ? 'false' : 'true');
            if (! target.hidden) {
                const field = target.querySelector(trigger.getAttribute('data-reveal-focus') || 'input:not([type="hidden"]), textarea, select');
                if (field) {
                    field.focus();
                }
            }
        });

        // When clicking Settings nav while already on Settings,
        // go to last-saved section; if already there, reset to first section
        var settingsNavLinks = document.querySelectorAll('a[href="' + SettingsPageConfig.settingsUrl + '"]');
        settingsNavLinks.forEach(function(link) {
            if (link.closest('.mt-auto')) {
                link.addEventListener('click', function(e) {
                    e.preventDefault();
                    var currentSection = document.querySelector('.section-content[style*="display: block"]');
                    var currentId = currentSection ? currentSection.id : null;
                    var saved = stored('lastSettingsSection');
                    if (saved && saved !== currentId && isSection(saved)) {
                        showSection(saved);
                    } else {
                        showSection(sections[0].id);
                    }
                });
            }
        });

        // Highlight a field the visitor was sent here for: the phone (from boost) or the
        // suggestions toggle (from the dashboard's "Suggestions are off" row). Both are among the
        // profile's always-visible fields (the switches sit under Preferences, below the image),
        // so the section is all that needs opening.
        const highlightIds = { phone: 'phone-field', suggestions: 'suggestions-field' };
        if (highlightIds[urlParams.get('highlight')]) {
            const phoneField = document.getElementById(highlightIds[urlParams.get('highlight')]);
            if (phoneField) {
                FormKit.reveal(phoneField);
                phoneField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                phoneField.classList.add('ring-2', 'ring-[var(--brand-blue)]', 'rounded-lg', 'p-2', '-m-2');
                setTimeout(() => {
                    phoneField.classList.remove('ring-2', 'ring-[var(--brand-blue)]', 'rounded-lg', 'p-2', '-m-2');
                }, 5000);
            }
        }

        // A section with something typed and not saved gets a dot. Each section saves on its own,
        // and saving one reloads the page, so the dot is what says another still holds a change.
        // Left out: password fields (a browser filling one in is not the person typing), the text
        // box of a searchable list (typing a search chooses nothing; choosing does, and the list
        // itself reports that), and anything marked data-no-dirty because it acts at once and is
        // not part of a save (a code to verify, the backup tool, a field shown once to be copied).
        FormKit.track(document, { ignore: 'input[type="password"], input[role="combobox"], [data-no-dirty], [data-no-dirty] *' });
        window.addEventListener('load', function() {
            setTimeout(function() { FormKit.arm(); }, 400);
        });
    });

    window.addEventListener('load', function() {
        window.scrollTo(0, 0);
        requestAnimationFrame(function() {
            window.scrollTo(0, 0);
            setTimeout(function() {
                window.removeEventListener('scroll', _scrollGuard);
                window._settingsLoading = false;
                // The section an address named, or the one a refused save left a message in.
                if (window._settingsMoveTo) {
                    window._settingsMoveTo.scrollIntoView({ block: 'start' });
                }
            }, 300);
        });
    });
