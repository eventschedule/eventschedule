// The schedule form's calendar rows (Integrations > Google Calendar, Outlook and CalDAV in role/edit.blade.php):
// the owner's Google and Outlook lists, loaded as the page opens with the calendar the schedule syncs with
// chosen (a refresh keeps what was chosen on the page; role/partials/calendar-publish-script calls the two
// loaders by their window names); "Resync to Google Calendar", open only while the calendar chosen is the
// saved one; the deletion policy, shown while a calendar is read; a team member's own Google calendar; and a
// CalDAV server tested, its calendars found and connected, then its direction changed or disconnected.
// The "Sync events" button and its status are drawn by no page today (`@if (false)` in the view).
//
// What it starts from is App\View\Schedules\CalendarsEditor's (`calendarsSetup` in the island). Each init is
// called where its code stood in the entry, at the top level while the module runs (before DOMContentLoaded),
// and initSyncButton() from the form's DOMContentLoaded handler; nothing runs when the module is loaded.

var setup = null;

// A team member's own Google calendar sync (printed to a member with a Google account connected).
export function initMemberSync(config) {
    setup = config;
    if (setup.memberGoogleSyncOn) {
        document.addEventListener('DOMContentLoaded', function() {
            var memberCalendarSelect = document.getElementById('member-calendar-select');
            var memberCalendarId = setup.userCalendarId;

            // Load calendars for member select
            fetch(setup.memberGoogleCalendarsUrl)
                .then(function(response) { return response.json(); })
                .then(function(data) {
                    memberCalendarSelect.innerHTML = setup.noSyncOption;
                    if (data.calendars && Array.isArray(data.calendars)) {
                        data.calendars.forEach(function(cal) {
                            var option = document.createElement('option');
                            option.value = cal.id;
                            option.textContent = cal.summary + (cal.primary ? ' ' + setup.t.main_calendar_suffix_u : '');
                            if (cal.id === memberCalendarId) {
                                option.selected = true;
                            }
                            memberCalendarSelect.appendChild(option);
                        });
                    }
                })
                .catch(function() {
                    memberCalendarSelect.innerHTML = setup.errorLoadingCalendarsOption;
                });

            // Save member sync
            document.getElementById('save-member-sync-btn').addEventListener('click', function() {
                var calendarId = memberCalendarSelect.value;
                var statusEl = document.getElementById('member-sync-status');

                fetch(setup.memberSyncUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ google_calendar_id: calendarId }),
                })
                .then(function(response) { return response.json(); })
                .then(function(data) {
                    statusEl.textContent = data.message || data.error;
                    statusEl.classList.remove('hidden');
                    statusEl.classList.toggle('text-green-600', !data.error);
                    statusEl.classList.toggle('dark:text-green-400', !data.error);
                    statusEl.classList.toggle('text-red-600', !!data.error);
                    statusEl.classList.toggle('dark:text-red-400', !!data.error);
                    setTimeout(function() { statusEl.classList.add('hidden'); }, 3000);
                })
                .catch(function() {
                    statusEl.textContent = setup.t.sync_error;
                    statusEl.classList.remove('hidden');
                    statusEl.classList.add('text-red-600', 'dark:text-red-400');
                    setTimeout(function() { statusEl.classList.add('hidden'); }, 3000);
                });
            });
        });
    }
}

// Google Calendar integration functions
export function init(config) {
    setup = config;
    document.addEventListener('DOMContentLoaded', function() {
        // Only load Google calendars if the Google Calendar section is present
        const googleCalendarSelect = document.getElementById('google-calendar-select');
        if (googleCalendarSelect) {
            loadGoogleCalendars();
        }

        // Only load Outlook calendars if the Outlook Calendar section is present
        const microsoftCalendarSelect = document.getElementById('microsoft-calendar-select');
        if (microsoftCalendarSelect) {
            loadMicrosoftCalendars();
        }

        var forceGoogleResyncBtn = document.getElementById('force-google-resync-btn');
        if (forceGoogleResyncBtn) {
            var savedCalendarId = setup.userCalendarId;
            var calendarSelect = document.getElementById('google-calendar-select');
            var saveFirstTooltip = setup.t.google_force_resync_save_first_u;

            function updateResyncButtonState() {
                if (! calendarSelect) {
                    return;
                }
                var dirty = calendarSelect.value !== savedCalendarId;
                forceGoogleResyncBtn.disabled = dirty;
                forceGoogleResyncBtn.title = dirty ? saveFirstTooltip : '';
                forceGoogleResyncBtn.classList.toggle('opacity-50', dirty);
                forceGoogleResyncBtn.classList.toggle('cursor-not-allowed', dirty);
            }

            if (calendarSelect) {
                // Disable until loadGoogleCalendars() finishes populating; the dropdown's
                // transient "" value would otherwise look dirty against the saved id.
                forceGoogleResyncBtn.disabled = true;
                calendarSelect.addEventListener('change', updateResyncButtonState);
                window.addEventListener('google-calendars-loaded', updateResyncButtonState);
            }

            forceGoogleResyncBtn.addEventListener('click', function() {
                if (! confirm(setup.t.google_force_resync_confirm_u)) {
                    return;
                }
                var statusEl = document.getElementById('force-google-resync-status');
                forceGoogleResyncBtn.disabled = true;
                if (statusEl) {
                    statusEl.classList.remove('hidden', 'text-green-600', 'dark:text-green-400', 'text-red-600', 'dark:text-red-400');
                    statusEl.classList.add('text-gray-600', 'dark:text-gray-400');
                    statusEl.textContent = setup.t.syncing_u;
                    statusEl.classList.remove('hidden');
                }
                var fallbackErrorMsg = setup.t.sync_error_u;
                var fetchUrl = setup.forceSyncToGoogleUrl;
                var httpStatus = 0;
                fetch(fetchUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: '{}',
                    credentials: 'same-origin',
                })
                    .then(function(response) {
                        httpStatus = response.status;
                        return response.text().then(function(text) {
                            var data = null;
                            try { data = text ? JSON.parse(text) : null; } catch (e) { /* not JSON */ }
                            return { ok: response.ok, status: response.status, data: data, text: text };
                        });
                    })
                    .then(function(res) {
                        if (! statusEl) {
                            return;
                        }
                        statusEl.classList.remove('hidden', 'text-gray-600', 'dark:text-gray-400');
                        if (res.ok && res.data && ! res.data.error) {
                            statusEl.textContent = res.data.message || '';
                            statusEl.classList.add('text-green-600', 'dark:text-green-400');
                        } else {
                            var msg;
                            if (res.data && res.data.error) {
                                msg = res.data.error;
                            } else if (res.data && res.data.message) {
                                // Laravel middleware (CSRF 419, throttle 429, auth, etc.)
                                msg = res.data.message;
                            } else {
                                msg = fallbackErrorMsg;
                            }
                            msg += ' (HTTP ' + res.status + ')';
                            statusEl.textContent = msg;
                            statusEl.classList.add('text-red-600', 'dark:text-red-400');
                            console.error('Force resync failed', {
                                url: fetchUrl,
                                status: res.status,
                                ok: res.ok,
                                responseBody: (res.text || '').slice(0, 500),
                            });
                        }
                    })
                    .catch(function(err) {
                        if (statusEl) {
                            statusEl.classList.remove('hidden', 'text-gray-600', 'dark:text-gray-400', 'text-green-600', 'dark:text-green-400');
                            statusEl.textContent = fallbackErrorMsg + ' (network: ' + (err && err.message ? err.message : 'unknown') + ')';
                            statusEl.classList.add('text-red-600', 'dark:text-red-400');
                        }
                        console.error('Force resync network error', { url: fetchUrl, status: httpStatus, error: err });
                    })
                    .finally(function() {
                        forceGoogleResyncBtn.disabled = false;
                    });
            });
        }
    });

    // Add event listeners for sync direction changes
    document.addEventListener('DOMContentLoaded', function() {
        // Add event listeners for sync direction radio buttons
        const syncDirectionRadios = document.querySelectorAll('input[name="sync_direction"]');
        const syncEventsButton = document.getElementById('sync-events-button');
    
        syncDirectionRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                // Enable/disable sync events button based on selection
                if (syncEventsButton) {
                    syncEventsButton.disabled = !this.value || this.value === '';
                }
            });
        });
    
        // Set initial state of sync events button
        const selectedDirection = document.querySelector('input[name="sync_direction"]:checked');
        if (syncEventsButton && selectedDirection) {
            syncEventsButton.disabled = !selectedDirection.value || selectedDirection.value === '';
        }
    });

    // Calendar deletion policy: keep the Google + Outlook copies in sync, toggle the warning, and show
    // each group only when that provider syncs inbound (direction 'from' or 'both').
    document.addEventListener('DOMContentLoaded', function() {
        function applyDeleteAction(value) {
            document.querySelectorAll('input[name="calendar_delete_action"]').forEach(function(r) {
                r.checked = (r.value === value);
            });
            document.querySelectorAll('[data-delete-action-warning]').forEach(function(w) {
                w.classList.toggle('hidden', value !== 'delete');
            });
        }

        document.querySelectorAll('input[name="calendar_delete_action"]').forEach(function(r) {
            r.addEventListener('change', function() { applyDeleteAction(this.value); });
        });

        function toggleDeleteGroup(groupId, directionName) {
            var group = document.getElementById(groupId);
            if (!group) return;
            var checked = document.querySelector('input[name="' + directionName + '"]:checked');
            var dir = checked ? checked.value : '';
            group.classList.toggle('hidden', !(dir === 'from' || dir === 'both'));
        }

        document.querySelectorAll('input[name="sync_direction"]').forEach(function(r) {
            r.addEventListener('change', function() { toggleDeleteGroup('google-delete-action-group', 'sync_direction'); });
        });
        document.querySelectorAll('input[name="microsoft_sync_direction"]').forEach(function(r) {
            r.addEventListener('change', function() { toggleDeleteGroup('microsoft-delete-action-group', 'microsoft_sync_direction'); });
        });

        toggleDeleteGroup('google-delete-action-group', 'sync_direction');
        toggleDeleteGroup('microsoft-delete-action-group', 'microsoft_sync_direction');
    });
}

export function loadGoogleCalendars() {
    const select = document.getElementById('google-calendar-select');
    if (!select) {
        console.warn('Google Calendar select element not found');
        return;
    }
    // A refresh keeps what was chosen on the page and not saved yet.
    const keep = select.value;

    fetch(setup.googleCalendarsUrl)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            return response.json();
        })
        .then(data => {
            select.innerHTML = '<option value="">' + setup.t.select_a_calendar_u + '</option>';
            
            if (data.calendars && Array.isArray(data.calendars)) {
                data.calendars.forEach(calendar => {
                    const option = document.createElement('option');
                    option.value = calendar.id;
                    option.textContent = calendar.summary + (calendar.primary ? ' ' + setup.t.main_calendar_suffix_u : '');
                    option.dataset.primary = calendar.primary ? '1' : '0';
                    if (calendar.id === (keep || setup.userCalendarId)) {
                        option.selected = true;
                    }
                    select.appendChild(option);
                });
            } else {
                select.innerHTML = '<option value="">' + setup.t.no_calendars_available_u + '</option>';
            }
            window.dispatchEvent(new CustomEvent('google-calendars-loaded'));
            // A calendar chosen on the page and gone after a refresh: the select moved, so say so.
            if (keep && select.value !== keep) {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            window.dispatchEvent(new CustomEvent('calendar-list-loaded', { detail: { provider: 'google' } }));
        })
        .catch(error => {
            console.error('Error loading calendars:', error);
            let errorMessage = setup.t.error_loading_calendars_u;
            
            if (error.message.includes('401')) {
                errorMessage = setup.t.google_calendar_not_connected_u;
            } else if (error.message.includes('403')) {
                errorMessage = setup.t.access_denied_calendar_u;
            }
            
            select.innerHTML = '<option value="">' + errorMessage + '</option>';
        });
}

export function loadMicrosoftCalendars() {
    const select = document.getElementById('microsoft-calendar-select');
    if (!select) {
        return;
    }
    // A refresh keeps what was chosen on the page and not saved yet.
    const keep = select.value;

    fetch(setup.microsoftCalendarsUrl)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            return response.json();
        })
        .then(data => {
            select.innerHTML = '<option value="">' + setup.t.select_a_calendar_u + '</option>';

            if (data.calendars && Array.isArray(data.calendars)) {
                data.calendars.forEach(calendar => {
                    const option = document.createElement('option');
                    option.value = calendar.id;
                    option.textContent = calendar.summary + (calendar.primary ? ' ' + setup.t.main_calendar_suffix_u : '');
                    option.dataset.primary = calendar.primary ? '1' : '0';
                    if (calendar.id === (keep || setup.userMicrosoftCalendarId)) {
                        option.selected = true;
                    }
                    select.appendChild(option);
                });
            } else {
                select.innerHTML = '<option value="">' + setup.t.no_calendars_available_u + '</option>';
            }
            window.dispatchEvent(new CustomEvent('microsoft-calendars-loaded'));
            // A calendar chosen on the page and gone after a refresh: the select moved, so say so.
            if (keep && select.value !== keep) {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            window.dispatchEvent(new CustomEvent('calendar-list-loaded', { detail: { provider: 'microsoft' } }));
        })
        .catch(error => {
            let errorMessage = setup.t.error_loading_calendars_u;

            if (error.message.includes('401')) {
                errorMessage = setup.t.microsoft_calendar_not_connected_u;
            } else if (error.message.includes('403')) {
                errorMessage = setup.t.access_denied_microsoft_calendar_u;
            }

            select.innerHTML = '<option value="">' + errorMessage + '</option>';
        });
}



export function syncEvents() {
    const selectedDirection = document.querySelector('input[name="sync_direction"]:checked');
    const syncEventsButton = document.getElementById('sync-events-button');
    
    // Check if button is disabled
    if (syncEventsButton && syncEventsButton.disabled) {
        showSyncMessage('Please select a sync direction other than "No Sync" to enable syncing', 'error');
        return;
    }
    
    if (!selectedDirection || !selectedDirection.value) {
        showSyncMessage('Please select a sync direction first', 'error');
        return;
    }

    showSyncStatus();
    
    // Use the unified sync endpoint
    const selectedDeleteAction = document.querySelector('input[name="calendar_delete_action"]:checked');
    const requestBody = {
        sync_direction: selectedDirection.value
    };
    if (selectedDeleteAction) {
        requestBody.delete_action = selectedDeleteAction.value;
    }

    fetch(setup.googleSyncUrl, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(requestBody),
    })
    .then(response => {
        if (!response.ok) throw new Error('Request failed');
        return response.json();
    })
    .then(data => {
        hideSyncStatus();
        if (data.error) {
            showSyncMessage('Error: ' + data.error, 'error');
        } else {
            showSyncMessage(data.message);
        }
    })
    .catch(error => {
        hideSyncStatus();
        showSyncMessage('Error: ' + error.message, 'error');
    });
}

function showSyncStatus() {
    document.getElementById('sync-status').classList.remove('hidden');
    document.getElementById('sync-results').classList.add('hidden');
}

function hideSyncStatus() {
    document.getElementById('sync-status').classList.add('hidden');
}

function showSyncMessage(message, type = 'success') {
    const resultsDiv = document.getElementById('sync-results');
    const messageDiv = document.getElementById('sync-message');
    
    if (!resultsDiv || !messageDiv) {
        console.error('Sync results elements not found');
        return;
    }
    
    messageDiv.textContent = message;
    
    // Get the inner div that contains the styling classes
    const innerDiv = resultsDiv.querySelector('div');
    const textDiv = innerDiv.querySelector('div');
    
    if (!innerDiv || !textDiv) {
        console.error('Sync results inner elements not found');
        return;
    }
    
    if (type === 'error') {
        // Remove green classes and add red classes
        innerDiv.className = 'p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg';
        textDiv.className = 'text-sm text-red-800 dark:text-red-200';
    } else {
        // Remove red classes and add green classes
        innerDiv.className = 'p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg';
        textDiv.className = 'text-sm text-green-800 dark:text-green-200';
    }
    
    resultsDiv.classList.remove('hidden');
}

// CalDAV integration functions
export function initCaldav(config) {
    setup = config;
    document.addEventListener('DOMContentLoaded', function() {
        const caldavTestBtn = document.getElementById('caldav-test-btn');
        const caldavConnectBtn = document.getElementById('caldav-connect-btn');
        const caldavDisconnectBtn = document.getElementById('caldav-disconnect-btn');
        const caldavTestResult = document.getElementById('caldav-test-result');
        const caldavCalendarContainer = document.getElementById('caldav-calendar-select-container');
        const caldavSyncDirectionContainer = document.getElementById('caldav-sync-direction-container');
        const caldavConnectContainer = document.getElementById('caldav-connect-container');
        const caldavCalendarSelect = document.getElementById('caldav_calendar_url');

        const caldavSubdomain = setup.caldavSubdomain;

        // Test Connection
        if (caldavTestBtn) {
            caldavTestBtn.addEventListener('click', function() {
                const serverUrl = document.getElementById('caldav_server_url').value.trim();
                const username = document.getElementById('caldav_username').value.trim();
                const password = document.getElementById('caldav_password').value.trim();

                if (!serverUrl || !username || !password) {
                    showCaldavResult(setup.t.fill_all_fields_u, 'error');
                    return;
                }

                if (!serverUrl.startsWith('https://')) {
                    showCaldavResult(setup.t.caldav_https_required_u, 'error');
                    return;
                }

                caldavTestBtn.disabled = true;
                caldavTestBtn.textContent = setup.t.testing_u;

                fetch(setup.caldavTestConnectionUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        server_url: serverUrl,
                        username: username,
                        password: password
                    }),
                })
                .then(response => {
                    if (!response.ok) throw new Error('Request failed');
                    return response.json();
                })
                .then(data => {
                    caldavTestBtn.disabled = false;
                    caldavTestBtn.textContent = setup.t.test_connection_u;

                    if (data.success) {
                        showCaldavResult(setup.t.connection_successful_u, 'success');
                        // Discover calendars
                        discoverCaldavCalendars(serverUrl, username, password);
                    } else {
                        showCaldavResult(data.message || setup.t.connection_failed_u, 'error');
                    }
                })
                .catch(error => {
                    caldavTestBtn.disabled = false;
                    caldavTestBtn.textContent = setup.t.test_connection_u;
                    showCaldavResult(setup.t.connection_failed_u + ': ' + error.message, 'error');
                });
            });
        }

        // Discover Calendars
        function discoverCaldavCalendars(serverUrl, username, password) {
            fetch(setup.caldavDiscoverCalendarsUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    server_url: serverUrl,
                    username: username,
                    password: password
                }),
            })
            .then(response => {
                if (!response.ok) throw new Error('Request failed');
                return response.json();
            })
            .then(data => {
                if (data.success && data.calendars && data.calendars.length > 0) {
                    // Populate calendar select
                    caldavCalendarSelect.innerHTML = '<option value="">' + setup.t.select_a_calendar_u + '</option>';
                    data.calendars.forEach(calendar => {
                        const option = document.createElement('option');
                        option.value = calendar.url;
                        option.textContent = calendar.name;
                        caldavCalendarSelect.appendChild(option);
                    });

                    // Show calendar selection and sync direction
                    caldavCalendarContainer.classList.remove('hidden');
                    caldavSyncDirectionContainer.classList.remove('hidden');
                    caldavConnectContainer.classList.remove('hidden');
                } else {
                    showCaldavResult(setup.t.no_calendars_found_u, 'error');
                }
            })
            .catch(error => {
                showCaldavResult(setup.t.error_discovering_calendars_u + ': ' + error.message, 'error');
            });
        }

        // Connect
        if (caldavConnectBtn) {
            caldavConnectBtn.addEventListener('click', function() {
                if (!caldavSubdomain) {
                    showCaldavResult(setup.t.save_schedule_first_u, 'error');
                    return;
                }

                const serverUrl = document.getElementById('caldav_server_url').value.trim();
                const username = document.getElementById('caldav_username').value.trim();
                const password = document.getElementById('caldav_password').value.trim();
                const calendarUrl = caldavCalendarSelect.value;
                const syncDirection = document.querySelector('input[name="caldav_sync_direction_new"]:checked')?.value || 'to';

                if (!calendarUrl) {
                    showCaldavResult(setup.t.select_a_calendar_u, 'error');
                    return;
                }

                caldavConnectBtn.disabled = true;
                caldavConnectBtn.textContent = setup.t.connecting_u;

                fetch(setup.caldavSettingsUrl + caldavSubdomain, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        server_url: serverUrl,
                        username: username,
                        password: password,
                        calendar_url: calendarUrl,
                        sync_direction: syncDirection
                    }),
                })
                .then(response => {
                    if (!response.ok) throw new Error('Request failed');
                    return response.json();
                })
                .then(data => {
                    caldavConnectBtn.disabled = false;
                    caldavConnectBtn.textContent = setup.t.connect_u;

                    if (data.success) {
                        showCaldavResult(data.message || setup.t.caldav_settings_saved_u, 'success');
                        // Reload page to show connected state
                        setTimeout(() => window.location.reload(), 1500);
                    } else {
                        showCaldavResult(data.message || setup.t.failed_to_save_settings_u, 'error');
                    }
                })
                .catch(error => {
                    caldavConnectBtn.disabled = false;
                    caldavConnectBtn.textContent = setup.t.connect_u;
                    showCaldavResult(setup.t.failed_to_save_settings_u + ': ' + error.message, 'error');
                });
            });
        }

        // Handle sync direction changes when already connected
        const caldavSyncDirectionRadios = document.querySelectorAll('input[name="caldav_sync_direction"]');
        if (caldavSyncDirectionRadios.length > 0 && caldavSubdomain) {
            caldavSyncDirectionRadios.forEach(function(radio) {
                radio.addEventListener('change', function() {
                    const syncDirection = this.value;

                    fetch(setup.caldavSyncDirectionUrl + caldavSubdomain, {
                        method: 'PATCH',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            sync_direction: syncDirection
                        }),
                    })
                    .then(response => {
                        if (!response.ok) throw new Error('Request failed');
                        return response.json();
                    })
                    .then(data => {
                        if (data.success) {
                            // Show brief success feedback
                            showCaldavResult(data.message || setup.t.sync_direction_updated_u, 'success');
                            setTimeout(() => {
                                if (caldavTestResult) {
                                    caldavTestResult.classList.add('hidden');
                                }
                            }, 2000);
                        } else {
                            showCaldavResult(data.message || setup.t.failed_to_save_settings_u, 'error');
                        }
                    })
                    .catch(error => {
                        showCaldavResult(setup.t.failed_to_save_settings_u + ': ' + error.message, 'error');
                    });
                });
            });
        }

        // Disconnect
        if (caldavDisconnectBtn) {
            caldavDisconnectBtn.addEventListener('click', function() {
                if (!caldavSubdomain) return;

                if (!confirm(setup.t.confirm_disconnect_caldav_u)) {
                    return;
                }

                caldavDisconnectBtn.disabled = true;
                caldavDisconnectBtn.textContent = setup.t.disconnecting_u;

                fetch(setup.caldavDisconnectUrl + caldavSubdomain, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    },
                })
                .then(response => {
                    if (!response.ok) throw new Error('Request failed');
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // Reload page to show disconnected state
                        window.location.reload();
                    } else {
                        caldavDisconnectBtn.disabled = false;
                        caldavDisconnectBtn.textContent = setup.t.disconnect_u;
                        alert(data.message || setup.t.failed_to_disconnect_u);
                    }
                })
                .catch(error => {
                    caldavDisconnectBtn.disabled = false;
                    caldavDisconnectBtn.textContent = setup.t.disconnect_u;
                    alert(setup.t.failed_to_disconnect_u + ': ' + error.message);
                });
            });
        }

        function showCaldavResult(message, type = 'success') {
            if (!caldavTestResult) return;

            if (type === 'error') {
                caldavTestResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
            } else {
                caldavTestResult.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
            }
            caldavTestResult.textContent = message;
            caldavTestResult.classList.remove('hidden');
        }
    });
}

// Sync events button
export function initSyncButton() {
    var syncEventsBtn = document.getElementById('sync-events-button');
    if (syncEventsBtn) {
        syncEventsBtn.addEventListener('click', function() { syncEvents(); });
    }
}
