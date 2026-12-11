// The Import from Eventbrite page's script (resources/views/event/import-eventbrite.blade.php),
// moved out of the page's inline <script> into the Vite build (lane I, the inline script budget: the
// stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation). One Vue app (the global build,
// which the page loads) over #eventbrite-app: connect with a token, tick events, import them.
//
// What the server wrote into the old inline code (nine sentences and the two addresses it posts to)
// is ONE nonce'd data island the page prints right after the app's element,
// window.EventbriteImportConfig, read where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script (the Vue
// loader among them) and before those two. The inline script stood inside #eventbrite-app, after
// all of its markup, and mounted at once: the mount compiles the same markup, and the script element
// it used to carry (which a Vue template drops) is no longer there. Its top-level `createApp` and
// `app` were names of the page's shared script scope; nothing else on the page reads them, and they
// are the module's own now.

const EventbriteImportConfig = window.EventbriteImportConfig;

        const { createApp } = Vue;

        const app = createApp({
            data() {
                return {
                    step: 'connect',
                    token: '',
                    showToken: false,
                    connecting: false,
                    errorMessage: '',
                    userName: '',
                    events: [],
                    selectedIds: [],
                    showPastEvents: false,
                    importingId: null,
                    importProgress: 0,
                    importTotal: 0,
                    importResults: {},
                    importComplete: false,
                    lastVenue: null,
                    connectingText: EventbriteImportConfig.t.connecting,
                    connectText: EventbriteImportConfig.t.connect,
                    ticketSingular: EventbriteImportConfig.t.ticket,
                    ticketPlural: EventbriteImportConfig.t.tickets,
                };
            },
            computed: {
                selectAll: {
                    get() {
                        return this.filteredEvents.length > 0
                            && this.filteredEvents.every(e => this.selectedIds.includes(e.eventbrite_id));
                    },
                    set(val) {
                        const filteredIds = this.filteredEvents.map(e => e.eventbrite_id);
                        if (val) {
                            const combined = new Set([...this.selectedIds, ...filteredIds]);
                            this.selectedIds = [...combined];
                        } else {
                            this.selectedIds = this.selectedIds.filter(id => !filteredIds.includes(id));
                        }
                    },
                },
                filteredEvents() {
                    if (this.showPastEvents) {
                        return this.events;
                    }
                    return this.events.filter(e => e.is_upcoming);
                },
                selectedEvents() {
                    return this.events.filter(e => this.selectedIds.includes(e.eventbrite_id));
                },
                connectedAsText() {
                    return EventbriteImportConfig.t.connectedAs.replace(':name', this.userName);
                },
                importButtonText() {
                    return EventbriteImportConfig.t.importSelected.replace(':count', this.selectedIds.length);
                },
                importProgressText() {
                    return EventbriteImportConfig.t.importProgress
                        .replace(':current', this.importProgress)
                        .replace(':total', this.importTotal);
                },
            },
            methods: {
                async connectToEventbrite() {
                    if (!this.token.trim() || this.connecting) return;

                    this.connecting = true;
                    this.errorMessage = '';

                    try {
                        const response = await fetch(EventbriteImportConfig.connectUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify({ token: this.token }),
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            this.errorMessage = data.error || EventbriteImportConfig.t.connectionFailed;
                            return;
                        }

                        this.userName = data.user_name;
                        this.events = data.events;
                        this.step = 'select';
                    } catch (error) {
                        this.errorMessage = EventbriteImportConfig.t.connectionFailed;
                    } finally {
                        this.connecting = false;
                    }
                },

                disconnect() {
                    this.step = 'connect';
                    this.events = [];
                    this.selectedIds = [];
                    this.userName = '';
                    this.errorMessage = '';
                },

                formatDate(dateStr) {
                    if (!dateStr) return '';
                    const date = new Date(dateStr.replace(' ', 'T'));
                    return date.toLocaleDateString(undefined, {
                        year: 'numeric',
                        month: 'short',
                        day: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                    });
                },

                async startImport() {
                    if (this.selectedIds.length === 0) return;

                    this.step = 'importing';
                    this.importTotal = this.selectedIds.length;
                    this.importProgress = 0;
                    this.importResults = {};
                    this.importComplete = false;
                    this.lastVenue = null;

                    for (const event of this.selectedEvents) {
                        this.importingId = event.eventbrite_id;

                        try {
                            const body = {
                                token: this.token,
                                eventbrite_id: event.eventbrite_id,
                                name: event.name,
                                start_local: event.start_local,
                                duration: event.duration,
                                category_id: event.category_id,
                                currency: event.currency,
                                image_url: event.image_url,
                                is_online: event.is_online,
                                tickets: event.tickets,
                            };

                            // Handle venue deduplication
                            if (event.venue) {
                                if (this.lastVenue && this.lastVenue.name === event.venue.name
                                    && (this.lastVenue.city || '') === (event.venue.city || '')) {
                                    body.venue_id = this.lastVenue.id;
                                } else {
                                    body.venue = event.venue;
                                }
                            }

                            const response = await fetch(EventbriteImportConfig.importUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                                    'Accept': 'application/json',
                                },
                                body: JSON.stringify(body),
                            });

                            const data = await response.json();

                            if (response.ok && data.success) {
                                this.importResults = { ...this.importResults, [event.eventbrite_id]: {
                                    success: true,
                                    view_url: data.event.view_url,
                                    edit_url: data.event.edit_url,
                                }};

                                // Track venue for deduplication
                                if (data.venue) {
                                    this.lastVenue = data.venue;
                                }
                            } else {
                                this.importResults = { ...this.importResults, [event.eventbrite_id]: {
                                    success: false,
                                    error: data.error,
                                }};
                            }
                        } catch (error) {
                            this.importResults = { ...this.importResults, [event.eventbrite_id]: {
                                success: false,
                                error: error.message,
                            }};
                        }

                        this.importProgress++;
                        this.importingId = null;
                    }

                    this.importComplete = true;
                },
            },
        });

        app.mount('#eventbrite-app');
        document.getElementById('eventbrite-app').classList.add('loaded');
