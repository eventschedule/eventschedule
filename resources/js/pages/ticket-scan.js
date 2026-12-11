// The door scanner's script (resources/views/ticket/scan.blade.php: the camera, the verdict on each
// ticket read, Admit anyway and the next guest of a pass), moved out of the page's inline <script>
// into the Vite build (lane I, the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md
// F1, a verbatim relocation). One Vue app (the global build, which the page's head slot loads, as it
// does html5-qrcode) over #app.
//
// What the server wrote into the old inline code (the events this person may scan, the one chosen,
// the address a ticket is checked at and the page's sentences, each already one @json of a bare
// variable) is ONE nonce'd data island printed where the script was, window.TicketScanConfig, read
// where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script and before
// those two. The inline script mounted at once from the foot of the page; the module mounts the
// same markup a moment later, still before DOMContentLoaded. Its top-level names (createApp, the
// camera, audio, wake lock, timer and request handles kept outside Vue, three constants and the
// localStorage helper) were names of the page's shared script scope; nothing else on the page reads
// them, and they are the module's own now. `reader` in particular still means the camera here: the
// element with that id is only ever reached by its id.

const TicketScanConfig = window.TicketScanConfig;

        const { createApp } = Vue

        // Outside Vue's reactivity: a proxied camera, audio context or wake lock breaks on its own
        // methods ("Illegal invocation").
        let reader = null;
        let audio = null;
        let wakeLock = null;
        let countdownTimer = null;
        let fetchAbort = null;

        const AUTO_CONTINUE_SECONDS = 3;
        // When the scanner carries on by itself, the code just read is ignored this long: the guest
        // is often still holding their phone up, and would come back as "Already checked in".
        const SAME_CODE_MS = 4000;
        const REQUEST_TIMEOUT_MS = 12000;

        const store = {
            get(key) { try { return localStorage.getItem(key); } catch (e) { return null; } },
            set(key, value) { try { localStorage.setItem(key, value); } catch (e) {} },
            remove(key) { try { localStorage.removeItem(key); } catch (e) {} },
        };

        createApp({
            data() {
                return {
                    events: TicketScanConfig.events,
                    selectedEventId: TicketScanConfig.selectedEventId,
                    scanUrlTemplate: TicketScanConfig.scanUrlTemplate,
                    t: TicketScanConfig.t,
                    dropdownOpen: false,
                    camera: 'idle',
                    cameraError: null,
                    cameras: [],
                    torchSupported: false,
                    torchOn: false,
                    soundOn: store.get('scan_sound') !== 'off',
                    result: null,
                    lastScanUrl: null,
                    overrides: [],
                    countdown: 0,
                    lastCode: null,
                    ignoreUntil: 0,
                    liveText: '',
                }
            },
            computed: {
                selectedEvent() {
                    return this.events.find(e => e.id === this.selectedEventId) || null;
                },
                verdict() {
                    return this.result ? this.result.verdict || null : null;
                },
                isPass() {
                    return !!(this.result && this.result.is_pass);
                },
                passStatus() {
                    return this.isPass ? this.result.pass_status : null;
                },
                isElsewhere() {
                    return this.verdict === 'other_event' || this.verdict === 'other_date';
                },
                tone() {
                    const r = this.result;
                    if (!r || r.state === 'checking' || r.state === 'failed') return 'neutral';
                    if (this.isPass) {
                        if (r.error) return 'error';
                        if (this.passStatus === 'valid') return 'success';
                        if (this.passStatus === 'already_today') return 'warning';
                        if (['limit_reached', 'expired', 'not_covered'].includes(this.passStatus)) return 'error';
                        return 'info';
                    }
                    // `verdict` before `error`: the "another event / date" stops carry both.
                    if (this.verdict === 'checked_in') return 'success';
                    if (['partly_checked_in', 'already_checked_in', 'other_event', 'other_date', 'overdue'].includes(this.verdict)) return 'warning';
                    if (r.payment_status === 'overdue') return 'warning';
                    return r.error ? 'error' : 'success';
                },
                bandTitle() {
                    const r = this.result;
                    if (!r) return '';
                    if (r.state === 'checking') return this.t.checking;
                    if (r.state === 'failed') return this.t.could_not_check;
                    if (this.isPass) return r.error ? this.t.not_checked_in : this.passTitle;
                    switch (this.verdict) {
                        case 'checked_in':
                        case 'partly_checked_in':
                            return r.headcount_label || this.t.checked_in;
                        case 'already_checked_in': return this.t.already;
                        case 'other_event': return this.t.other_event;
                        case 'other_date': return this.t.other_date;
                        case 'overdue': return this.t.overdue_title.replace(':amount', r.amount_due || '');
                    }
                    return r.error ? this.t.not_checked_in : this.t.checked_in;
                },
                bandPill() {
                    const r = this.result;
                    if (r && (this.isElsewhere || this.verdict === 'overdue')) return r.headcount_label || null;
                    if (this.isPass && this.admitsLabel && this.passStatus === 'valid') return this.admitsLabel;
                    return null;
                },
                reasonLine() {
                    const r = this.result;
                    if (!r) return null;
                    if (r.state === 'failed') return r.message;
                    if (r.error && !this.isElsewhere) return r.error;
                    const firstAt = r.already_checked_in_at ? this.t.first_scanned_at.replace(':time', r.already_checked_in_at) : null;
                    switch (this.verdict) {
                        case 'checked_in': return this.t.checked_in;
                        case 'partly_checked_in': return [r.already_label, firstAt].filter(Boolean).join(' · ');
                        case 'already_checked_in': return firstAt;
                        case 'other_date': return r.door_date ? this.t.scanning_for.replace(':date', r.door_date) : null;
                        case 'overdue': return this.t.overdue_sub.replace(':paid', r.amount_paid || '').replace(':total', r.amount_total || '');
                    }
                    if (this.isPass && this.passStatus === 'already_today' && r.seats_full) return this.t.pass.no_room;
                    return null;
                },
                showDetails() {
                    const r = this.result;
                    return !!(r && r.state === 'done' && r.attendee && !(r.error && !this.isElsewhere));
                },
                ticketLines() {
                    const tickets = (this.result && this.result.tickets) || [];
                    return tickets.map(ticket => {
                        const slots = Object.values(ticket.seats || {});
                        const labels = Array.isArray(ticket.seat_labels) ? ticket.seat_labels : [];
                        return {
                            text: this.t.ticket_line.replace(':count', Math.max(1, slots.length)).replace(':type', ticket.type || ''),
                            // A real seat only where the event has a seating plan: a slot's number
                            // means nothing to the door.
                            seats: labels.length ? slots.map((value, index) => ({ label: labels[index] || '', used: !!value })).filter(s => s.label) : [],
                        };
                    });
                },
                passTitle() {
                    // A fully admitted multi-admit pass reads "all admissions used", not the
                    // single-admit "already checked in today"; a full room says so instead.
                    if (this.passStatus === 'already_today' && this.admitsPerEvent > 1 && !this.result.seats_full) {
                        return this.t.pass.all_admits_used.replace(':count', this.admitsPerEvent);
                    }
                    return this.t.pass[this.passStatus] || this.t.checked_in;
                },
                passBadgeLabel() {
                    return this.result && this.result.pass_usage_type === 'per_occurrence' ? this.t.pass.season_pass : this.t.pass.subscription;
                },
                passUsesLabel() {
                    if (!this.isPass) return null;
                    const r = this.result;
                    if (r.pass_usage_type === 'total' && r.pass_max_uses) {
                        return this.t.pass.visit_x_of_n.replace(':used', r.pass_usage_count).replace(':total', r.pass_max_uses);
                    }
                    if (r.pass_usage_type === 'unlimited' || r.pass_usage_type === 'per_occurrence') return this.t.pass.unlimited;
                    if (r.pass_usage_type === 'per_event') return this.t.pass.one_per_event;
                    return null;
                },
                admitsPerEvent() {
                    return (this.result && this.result.admits_per_event) || 1;
                },
                admitsUsed() {
                    return (this.result && this.result.admits_used) || 0;
                },
                admitsRemaining() {
                    return Math.max(0, this.admitsPerEvent - this.admitsUsed);
                },
                admitsLabel() {
                    if (this.admitsPerEvent <= 1 || !['valid', 'already_today'].includes(this.passStatus)) return null;
                    // Clamp to the limit so a lowered admits cap can't read "3 of 2".
                    const used = Math.min(this.admitsPerEvent, this.admitsUsed || this.admitsPerEvent);
                    return this.t.pass.admitted_x_of_n.replace(':used', used).replace(':total', this.admitsPerEvent);
                },
                // Carry on by itself only on a clean green with nothing left to do.
                autoContinues() {
                    return this.tone === 'success' && !(this.isPass && this.admitsRemaining > 0);
                },
            },
            methods: {
                toggleDropdown() {
                    this.dropdownOpen = !this.dropdownOpen;
                },
                closeDropdown() {
                    this.dropdownOpen = false;
                },
                onEventChange(eventId) {
                    this.selectedEventId = eventId;
                    this.closeDropdown();
                    store.set('scan_event_id', eventId);
                },

                async startCamera() {
                    if (!window.isSecureContext) return this.cameraFailed('insecure');
                    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof Html5Qrcode === 'undefined') {
                        return this.cameraFailed('unsupported');
                    }

                    this.camera = 'starting';
                    this.cameraError = null;

                    if (!reader) {
                        reader = new Html5Qrcode('reader', {
                            formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
                            verbose: false,
                            experimentalFeatures: { useBarCodeDetectorIfSupported: true },
                        });
                    }

                    const saved = store.get('scan_camera_id');
                    try {
                        await this.runCamera(saved ? { deviceId: { exact: saved } } : { facingMode: 'environment' });
                    } catch (error) {
                        // A camera saved on this phone that has gone: try the default one once.
                        if (saved && /NotFound|Overconstrained|not found/i.test(String(error && (error.name || error)))) {
                            store.remove('scan_camera_id');
                            try {
                                await this.runCamera({ facingMode: 'environment' });
                            } catch (retryError) {
                                return this.cameraFailed(this.cameraProblem(retryError));
                            }
                        } else {
                            return this.cameraFailed(this.cameraProblem(error));
                        }
                    }

                    this.camera = 'scanning';
                    store.set('scan_camera_started', '1');
                    this.afterCameraStarted();
                },
                runCamera(source) {
                    return reader.start(source, {
                        fps: 10,
                        qrbox: (width, height) => {
                            const side = Math.max(120, Math.floor(Math.min(width, height) * 0.7));
                            return { width: side, height: side };
                        },
                        aspectRatio: 1,
                    }, this.onDecode, () => {});
                },
                afterCameraStarted() {
                    try {
                        const settings = reader.getRunningTrackSettings();
                        if (settings && settings.deviceId) store.set('scan_camera_id', settings.deviceId);
                    } catch (e) {}

                    try {
                        this.torchSupported = !!reader.getRunningTrackCameraCapabilities().torchFeature().isSupported();
                    } catch (e) {
                        this.torchSupported = false;
                    }
                    this.torchOn = false;

                    Html5Qrcode.getCameras().then(list => { this.cameras = list || []; }).catch(() => {});
                    this.keepAwake();
                },
                cameraProblem(error) {
                    const text = String(error && (error.name || error.message || error));
                    if (/NotAllowed|Permission|denied/i.test(text)) return 'blocked';
                    if (/NotFound|Overconstrained|not found|no camera/i.test(text)) return 'missing';
                    return 'busy';
                },
                cameraFailed(reason) {
                    this.camera = 'error';
                    this.cameraError = reason;
                },
                async switchCamera() {
                    if (!reader || this.cameras.length < 2) return;
                    let current = store.get('scan_camera_id');
                    const index = this.cameras.findIndex(c => c.id === current);
                    const next = this.cameras[(index + 1) % this.cameras.length];
                    try { await reader.stop(); } catch (e) {}
                    this.camera = 'starting';
                    try {
                        await this.runCamera({ deviceId: { exact: next.id } });
                        this.camera = 'scanning';
                        this.afterCameraStarted();
                        if (this.result) reader.pause(true);
                    } catch (error) {
                        this.cameraFailed(this.cameraProblem(error));
                    }
                },
                async toggleTorch() {
                    try {
                        await reader.getRunningTrackCameraCapabilities().torchFeature().apply(!this.torchOn);
                        this.torchOn = !this.torchOn;
                    } catch (e) {
                        this.torchSupported = false;
                    }
                },
                toggleSound() {
                    this.soundOn = !this.soundOn;
                    store.set('scan_sound', this.soundOn ? 'on' : 'off');
                    if (this.soundOn) this.unlockAudio();
                },

                onDecode(text) {
                    if (this.result) return;
                    if (text === this.lastCode && Date.now() < this.ignoreUntil) return;

                    try { reader.pause(true); } catch (e) {}
                    this.lastCode = text;
                    this.overrides = [];

                    let url;
                    try {
                        url = new URL(text);
                    } catch (e) {
                        return this.showInvalidCode();
                    }

                    // Take only the event id + secret from the QR. The path may carry a base
                    // path (an install served under /public/), and the origin may be a custom
                    // domain, so neither is safe to reuse as the POST target.
                    const match = url.pathname.match(/\/ticket\/view\/([^/]+)\/([^/]+)\/?$/);
                    if (!match) return this.showInvalidCode();

                    this.lastScanUrl = this.scanUrlTemplate
                        .replace('__EVENT_ID__', encodeURIComponent(match[1]))
                        .replace('__SECRET__', encodeURIComponent(match[2]));
                    this.postScan();
                },
                showInvalidCode() {
                    this.settle({ state: 'done', verdict: 'error', error: this.t.invalid_qr });
                },
                async postScan() {
                    if (!this.lastScanUrl) return;
                    this.clearCountdown();
                    // Never green before the server has answered.
                    this.result = { state: 'checking' };

                    if (fetchAbort) fetchAbort.abort();
                    fetchAbort = new AbortController();
                    const timer = setTimeout(() => fetchAbort && fetchAbort.abort(), REQUEST_TIMEOUT_MS);
                    const token = document.querySelector('meta[name="csrf-token"]');

                    try {
                        const response = await fetch(this.lastScanUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            signal: fetchAbort.signal,
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                            },
                            body: JSON.stringify({ scan_event_id: this.selectedEventId || null, overrides: this.overrides }),
                        });
                        clearTimeout(timer);

                        // Signed out on a long shift: the session or its token has gone.
                        if (response.status === 401 || response.status === 419 || (response.redirected && /\/login/.test(response.url))) {
                            return this.failed('signed_out', this.t.signed_out);
                        }
                        if (!response.ok || !(response.headers.get('content-type') || '').includes('json')) {
                            return this.failed('server_error', this.t.server_error);
                        }

                        this.settle(Object.assign({ state: 'done' }, await response.json()));
                    } catch (error) {
                        clearTimeout(timer);
                        this.failed('offline', this.t.offline);
                    }
                },
                failed(reason, message) {
                    this.settle({ state: 'failed', reason, message });
                },
                settle(result) {
                    this.result = result;
                    this.liveText = [this.bandTitle, this.reasonLine, result.attendee].filter(Boolean).join('. ');
                    this.signal(this.tone);
                    if (this.autoContinues) this.startCountdown();
                },
                // Wave through the stop on screen, keeping any waved through before it.
                admitAnyway() {
                    if (!this.result || !this.result.override) return;
                    this.overrides = [...new Set([...this.overrides, this.result.override])];
                    this.postScan();
                },
                // Admit the next person (holder's guest) on a multi-admit pass without re-aiming
                // the camera at the same QR. The scan endpoint counts the admission.
                admitNextGuest() {
                    this.overrides = [];
                    this.postScan();
                },
                // `auto` only from the count: a tap passes the click event, and after a tap the same
                // code is read again at once (the guest on a pass that admits two shows the same one).
                startNewScan(auto) {
                    this.clearCountdown();
                    if (fetchAbort) fetchAbort.abort();
                    this.result = null;
                    this.overrides = [];
                    this.ignoreUntil = auto === true ? Date.now() + SAME_CODE_MS : 0;

                    // Resume the paused camera: no new session, nothing redrawn between guests.
                    if (this.camera === 'scanning' && reader) {
                        try {
                            if (reader.getState() === Html5QrcodeScannerState.PAUSED) reader.resume();
                            if (reader.getState() === Html5QrcodeScannerState.SCANNING) return;
                        } catch (e) {}
                    }
                    if (this.camera !== 'starting') this.startCamera();
                },
                reloadPage() {
                    window.location.reload();
                },

                startCountdown() {
                    this.clearCountdown();
                    this.countdown = AUTO_CONTINUE_SECONDS;
                    countdownTimer = setInterval(() => {
                        this.countdown -= 1;
                        if (this.countdown <= 0) this.startNewScan(true);
                    }, 1000);
                },
                clearCountdown() {
                    if (countdownTimer) clearInterval(countdownTimer);
                    countdownTimer = null;
                    this.countdown = 0;
                },
                holdCountdown() {
                    this.clearCountdown();
                },

                // A buzz and a tone the door can hear and feel without looking: one for green,
                // more for anything else.
                signal(tone) {
                    if (tone === 'neutral' && this.result && this.result.state === 'checking') return;
                    try {
                        if (navigator.vibrate) navigator.vibrate(tone === 'success' ? 60 : [90, 70, 90, 70, 90]);
                    } catch (e) {}

                    if (!this.soundOn) return;
                    const notes = {
                        success: [[880, 0, 0.12]],
                        warning: [[660, 0, 0.1], [660, 0.16, 0.1]],
                    }[tone] || [[220, 0, 0.35]];
                    try {
                        this.unlockAudio();
                        if (!audio) return;
                        const start = audio.currentTime;
                        notes.forEach(([frequency, at, length]) => {
                            const oscillator = audio.createOscillator();
                            const gain = audio.createGain();
                            oscillator.type = 'sine';
                            oscillator.frequency.value = frequency;
                            gain.gain.setValueAtTime(0.0001, start + at);
                            gain.gain.exponentialRampToValueAtTime(0.25, start + at + 0.01);
                            gain.gain.exponentialRampToValueAtTime(0.0001, start + at + length);
                            oscillator.connect(gain).connect(audio.destination);
                            oscillator.start(start + at);
                            oscillator.stop(start + at + length + 0.02);
                        });
                    } catch (e) {}
                },
                unlockAudio() {
                    try {
                        const Context = window.AudioContext || window.webkitAudioContext;
                        if (!Context) return;
                        audio = audio || new Context();
                        if (audio.state === 'suspended') audio.resume();
                    } catch (e) {}
                },

                // A door shift is longer than a screen timeout, and a locked phone stops the camera.
                async keepAwake() {
                    try {
                        if ('wakeLock' in navigator && !wakeLock && document.visibilityState === 'visible') {
                            wakeLock = await navigator.wakeLock.request('screen');
                            wakeLock.addEventListener('release', () => { wakeLock = null; });
                        }
                    } catch (e) {}
                },
                onVisible() {
                    if (document.visibilityState !== 'visible') return;
                    if (this.camera !== 'scanning' || !reader) return;
                    this.keepAwake();

                    // A camera the phone took away while it was locked does not come back by itself.
                    const video = document.querySelector('#reader video');
                    const track = video && video.srcObject && video.srcObject.getVideoTracks ? video.srcObject.getVideoTracks()[0] : null;
                    if (!track || track.readyState === 'ended') {
                        const restart = () => {
                            this.camera = 'idle';
                            this.startCamera();
                        };
                        try {
                            reader.stop().catch(() => {}).finally(restart);
                        } catch (e) {
                            restart();
                        }
                    }
                },
            },
            mounted() {
                // The event chosen on this phone last time, while it is still on today: a stale
                // pick from last week would stop every ticket tonight as "another event".
                const saved = store.get('scan_event_id');
                if (saved && this.events.some(e => e.id === saved && e.when === 'today')) {
                    this.selectedEventId = saved;
                }

                document.addEventListener('click', (e) => {
                    const el = document.getElementById('event-selector-dropdown');
                    if (el && !el.contains(e.target)) {
                        this.closeDropdown();
                    }
                });
                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape') this.closeDropdown();
                });
                // A browser only lets a page make a sound after a tap on it.
                document.addEventListener('pointerdown', () => { if (this.soundOn) this.unlockAudio(); }, { once: true });
                document.addEventListener('visibilitychange', () => this.onVisible());

                if (!window.isSecureContext) return this.cameraFailed('insecure');

                // Start by itself where the camera is already allowed, or has been started on this
                // phone before; otherwise wait for the button, so nobody is asked on arrival.
                const autoStart = () => this.startCamera();
                if (store.get('scan_camera_started') === '1') return autoStart();
                if (navigator.permissions && navigator.permissions.query) {
                    navigator.permissions.query({ name: 'camera' }).then(status => {
                        if (status.state === 'granted') autoStart();
                        else if (status.state === 'denied') this.cameraFailed('blocked');
                    }).catch(() => {});
                }
            }
        }).mount('#app')
