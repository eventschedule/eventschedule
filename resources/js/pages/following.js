// The /following page's script (resources/views/role/index.blade.php: the schedules a person
// follows), moved out of the page's inline <script> into the Vite build (lane I, the inline script
// budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation). Plain DOM: the
// filter and the sort ask for the list again, the ticks and the bulk button, a row's menu.
//
// What the server wrote into the old inline code (the sort it opened on, seven words and two
// addresses) is ONE nonce'd data island the page prints where the script was,
// window.FollowingPageConfig, read where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script and before
// those two, as the inline script at the foot of the page did. It was one IIFE whose names were its
// own; it registers its listeners when it runs, on elements that were already there.

const FollowingPageConfig = window.FollowingPageConfig;

(function() {
    let timeoutId;
    let currentSortBy = FollowingPageConfig.sortBy;
    let currentSortDir = FollowingPageConfig.sortDir;
    const filterInput = document.getElementById('filter');
    const clearButton = document.getElementById('clear-filter');
    const bulkActionBtn = document.getElementById('bulk-action-btn');
    const bulkSubdomainsInput = document.getElementById('bulk-subdomains');
    const bulkActionForm = document.getElementById('bulk-action-form');
    const followingTable = document.getElementById('following-table');

    const unfollowLabel = FollowingPageConfig.t.unfollow;
    const deleteLabel = FollowingPageConfig.t.delete;
    const confirmMessage = FollowingPageConfig.t.confirm;
    const copiedLabel = FollowingPageConfig.t.copied;
    const syncError = FollowingPageConfig.t.syncError;
    const notConnected = FollowingPageConfig.t.notConnected;
    const selectCalendar = FollowingPageConfig.t.selectCalendar;
    const calendarsUrl = FollowingPageConfig.calendarsUrl;
    const memberSyncUrl = FollowingPageConfig.memberSyncUrl;

    clearButton.hidden = ! filterInput.value;

    filterInput.addEventListener('input', function(e) {
        clearTimeout(timeoutId);
        clearButton.hidden = ! e.target.value;
        timeoutId = setTimeout(updateResults, 500);
    });

    clearButton.addEventListener('click', function() {
        filterInput.value = '';
        clearButton.hidden = true;
        updateResults();
        filterInput.focus();
    });

    function updateResults() {
        const params = new URLSearchParams();
        if (filterInput.value) {
            params.append('filter', filterInput.value);
        }
        params.append('sort_by', currentSortBy);
        params.append('sort_dir', currentSortDir);

        fetch(`${window.location.pathname}?${params.toString()}`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => response.text())
        .then(html => {
            followingTable.innerHTML = html;
            updateBulkActionButton();
        })
        .catch(() => {});
    }

    function rowCheckboxes() {
        return Array.from(followingTable.querySelectorAll('.row-checkbox'));
    }

    function updateSelectAllState() {
        const selectAll = document.getElementById('select-all');
        const boxes = rowCheckboxes();
        if (selectAll && boxes.length > 0) {
            const allChecked = boxes.every(cb => cb.checked);
            selectAll.checked = allChecked;
            selectAll.indeterminate = ! allChecked && boxes.some(cb => cb.checked);
        }
    }

    function updateBulkActionButton() {
        const checked = rowCheckboxes().filter(cb => cb.checked);
        // A followed schedule nobody runs (no address of its own) is removed, not just unfollowed.
        const unfollowCount = checked.filter(cb => cb.dataset.hasEmail === 'true').length;
        const deleteCount = checked.length - unfollowCount;

        bulkSubdomainsInput.value = JSON.stringify(checked.map(cb => cb.value));
        bulkActionBtn.hidden = checked.length === 0;

        if (unfollowCount > 0 && deleteCount > 0) {
            bulkActionBtn.textContent = `${unfollowLabel} (${unfollowCount}) | ${deleteLabel} (${deleteCount})`;
        } else if (deleteCount > 0) {
            bulkActionBtn.textContent = `${deleteLabel} (${deleteCount})`;
        } else {
            bulkActionBtn.textContent = `${unfollowLabel} (${unfollowCount})`;
        }
    }

    // The list is replaced whole by the filter box and by sorting, so everything in it is heard
    // on the wrapper that stays: a listener on a row would be gone with the row.
    followingTable.addEventListener('change', function(e) {
        if (e.target.id === 'select-all') {
            rowCheckboxes().forEach(cb => cb.checked = e.target.checked);
        } else if (! e.target.classList.contains('row-checkbox')) {
            return;
        }
        updateSelectAllState();
        updateBulkActionButton();
    });

    followingTable.addEventListener('click', function(e) {
        const header = e.target.closest('[data-sort]');
        if (header) {
            const sortBy = header.getAttribute('data-sort');
            currentSortDir = currentSortBy === sortBy && currentSortDir === 'asc' ? 'desc' : 'asc';
            currentSortBy = sortBy;
            updateResults();
            return;
        }

        // Anywhere on a row ticks it, except on the things in it that do something themselves.
        const row = e.target.closest('tbody tr');
        if (! row || e.target.closest('a, button, input, .pop-up-menu')) {
            return;
        }
        const cb = row.querySelector('.row-checkbox');
        if (cb) {
            cb.checked = ! cb.checked;
            updateSelectAllState();
            updateBulkActionButton();
        }
    });

    bulkActionForm.addEventListener('submit', function(e) {
        if (! confirm(confirmMessage)) {
            e.preventDefault();
        }
    });

    function toast(text) {
        if (typeof Toastify !== 'undefined') {
            Toastify({ text: text, duration: 2000, position: 'center', style: { background: 'var(--toast-done)' } }).showToast();
        }
    }

    function postMemberSync(subdomain, calendarId) {
        return fetch(memberSyncUrl + '/' + encodeURIComponent(subdomain), {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ google_calendar_id: calendarId }),
        })
        .then(response => response.json())
        .then(data => {
            alert(data.message || data.error);
            if (! data.error) {
                location.reload();
            }
        });
    }

    function syncToCalendar(subdomain) {
        fetch(calendarsUrl)
            .then(response => response.json())
            .then(data => {
                const calendars = (data.calendars && Array.isArray(data.calendars)) ? data.calendars : [];
                if (! calendars.length) {
                    alert(notConnected);
                    return;
                }

                const options = calendars.map((cal, i) => (i + 1) + '. ' + cal.summary).join('\n');
                const choice = prompt(selectCalendar + ':\n\n' + options);
                if (! choice) {
                    return;
                }

                const index = parseInt(choice, 10) - 1;
                if (isNaN(index) || index < 0 || index >= calendars.length) {
                    return;
                }

                return postMemberSync(subdomain, calendars[index].id);
            })
            .catch(() => alert(syncError));
    }

    // A row's menu. Heard in the capture phase: the layout stops a click inside one of its menus
    // from travelling any further up, and the menu closes itself on the same click.
    document.addEventListener('click', function(e) {
        if (! e.target.closest) {
            return;
        }

        const copy = e.target.closest('[data-copy-feed]');
        if (copy) {
            // The menu closes under the pointer, so the old "Copied" written into the button was
            // never seen. Said where it can be.
            navigator.clipboard.writeText(copy.getAttribute('data-copy-feed'))
                .then(() => toast(copiedLabel))
                .catch(() => {});
            return;
        }

        const sync = e.target.closest('[data-calendar-sync]');
        if (sync) {
            syncToCalendar(sync.getAttribute('data-calendar-sync'));
            return;
        }

        const unsync = e.target.closest('[data-calendar-unsync]');
        if (unsync && confirm(confirmMessage)) {
            postMemberSync(unsync.getAttribute('data-calendar-unsync'), '').catch(() => alert(syncError));
        }
    }, true);
})();
