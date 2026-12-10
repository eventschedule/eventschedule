// The appointment booking page's script (resources/views/appointments/book-type.blade.php: a guest
// picking a time, and an owner or a guest moving a booking), moved out of the page's inline <script>
// into the Vite build (lane I, the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md
// F1, a verbatim relocation). One Vue app (the global build, which the page still loads) over
// #booking-app[data-vue-root].
//
// The server wrote nothing into the old inline code: everything it needs rides in the mount's own
// data-props attribute, as before, so there is no island.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`, only where it draws the picker) and layouts/app prints it in the head, ahead
// of resources/js/app.js or guest.js, so it runs once the page is parsed, after every inline script
// (the Vue loader among them) and before those, as the inline script, which stood after the whole
// of #booking-app, did. It was one IIFE whose names were its own.

        (function () {
            if (typeof Vue === 'undefined') return;
            var el = document.getElementById('booking-app');
            var props = JSON.parse(el.dataset.props);
            var { createApp } = Vue;

            createApp({
                data() {
                    return Object.assign({}, props, {
                        tz: props.scheduleTz,
                        tzOpen: false,
                        tzShowAll: false,
                        tzFilter: '',
                        tzList: [],
                        month: '',
                        selectedDate: null,
                        armed: null,
                        selectedSlot: null,
                        step: 'pick',
                        allUtc: [],
                        fetched: {},
                        loading: false,
                        error: '',
                        canRetry: false,
                        nextAvailable: null,
                        fieldErrors: {},
                        submitting: false,
                        // The booking's own page, once one exists (book() answers it beside the
                        // redirect). See the pageshow listener in mounted().
                        bookedManageUrl: null,
                        website: '',
                        turnstileToken: '',
                        turnstileWidgetId: null,
                        note: '',
                        form: { name: props.authName || '', email: props.authEmail || '', phone: '', notes: '' },
                    });
                },
                computed: {
                    visitorDays() {
                        var map = {};
                        for (var i = 0; i < this.allUtc.length; i++) {
                            var d = this.localDate(this.allUtc[i]);
                            (map[d] = map[d] || []).push(this.allUtc[i]);
                        }
                        Object.keys(map).forEach(function (k) { map[k].sort(); });
                        return map;
                    },
                    anySlots() { return Object.keys(this.visitorDays).length > 0; },
                    /**
                     * Whether the DISPLAYED month has anything. anySlots is global across every month
                     * fetched so far, so using it meant an empty month following a full one rendered a
                     * completely disabled grid with no message at all.
                     */
                    monthHasSlots() {
                        var prefix = this.month + '-';
                        return Object.keys(this.visitorDays).some(function (d) { return d.indexOf(prefix) === 0; });
                    },
                    todayLocal() {
                        // Cell keys are guest-local dates, so "today" has to be resolved in this.tz -
                        // not from new Date().getDate(), which is the browser's own zone.
                        return this.localDate(new Date().toISOString());
                    },
                    canGoPrev() { return this.month > this.minDate.slice(0, 7); },
                    canGoNext() {
                        // One month of slop: maxDate is schedule-local, and a late slot on that day can
                        // land on the following guest-local day.
                        var parts = this.maxDate.split('-');
                        var limit = new Date(Date.UTC(+parts[0], +parts[1], 1));
                        return this.month < (limit.getUTCFullYear() + '-' + String(limit.getUTCMonth() + 1).padStart(2, '0'));
                    },
                    tzChoices() {
                        var common = ['UTC', this.scheduleTz, this.tz,
                            'America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles',
                            'Europe/London', 'Europe/Paris', 'Europe/Berlin',
                            'Asia/Jerusalem', 'Asia/Dubai', 'Asia/Kolkata', 'Asia/Singapore', 'Asia/Tokyo',
                            'Australia/Sydney'];
                        var seen = {};
                        var shortlist = common.filter((z) => z && this.tzList.indexOf(z) !== -1 && !seen[z] && (seen[z] = true));
                        if (!this.tzShowAll) return shortlist;
                        var needle = this.tzFilter.trim().toLowerCase();
                        var all = needle
                            ? this.tzList.filter(function (z) { return z.toLowerCase().indexOf(needle) !== -1; })
                            : this.tzList;
                        // Keep the current value selectable even when it is filtered out.
                        return all.indexOf(this.tz) === -1 ? [this.tz].concat(all) : all;
                    },
                    flatCells() {
                        var parts = this.month.split('-'); var y = +parts[0]; var m = +parts[1];
                        var firstDow = new Date(Date.UTC(y, m - 1, 1)).getUTCDay();
                        var offset = (firstDow - this.firstDay + 7) % 7;
                        var dim = new Date(Date.UTC(y, m, 0)).getUTCDate();
                        var cells = [];
                        for (var i = 0; i < offset; i++) cells.push(null);
                        for (var d = 1; d <= dim; d++) {
                            cells.push({ date: y + '-' + String(m).padStart(2, '0') + '-' + String(d).padStart(2, '0'), day: d });
                        }
                        while (cells.length % 7) cells.push(null);
                        return cells;
                    },
                    weekdayLabels() {
                        var labels = [];
                        for (var i = 0; i < 7; i++) {
                            var dow = (this.firstDay + i) % 7;
                            var dt = new Date(Date.UTC(2024, 0, 7 + dow)); // 2024-01-07 is a Sunday
                            labels.push(new Intl.DateTimeFormat(this.locale, { weekday: 'short', timeZone: 'UTC' }).format(dt));
                        }
                        return labels;
                    },
                    monthLabel() {
                        if (!this.month) return '';
                        var parts = this.month.split('-');
                        return new Intl.DateTimeFormat(this.locale, { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(+parts[0], +parts[1] - 1, 1)));
                    },
                    selectedDateLabel() {
                        return this.dayLabel(this.selectedDate);
                    },
                    selectedSlotLabel() {
                        return this.selectedSlot ? this.dayLabel(this.localDate(this.selectedSlot)) : '';
                    },
                    // The slot the booking currently holds, rendered in the SAME zone as the grid so the
                    // two can never disagree, and re-rendered when the guest changes the timezone.
                    currentShownDate() {
                        return this.currentSlotUtc ? this.dayLabel(this.localDate(this.currentSlotUtc), true) : '';
                    },
                    currentShownTime() {
                        if (!this.currentSlotUtc) return '';
                        var start = new Date(this.currentSlotUtc);
                        if (!this.duration) return this.localTime(start.toISOString());
                        var end = new Date(start.getTime() + this.duration * 60000);
                        return this.localTime(start.toISOString()) + ' - ' + this.localTime(end.toISOString());
                    },
                    currentShownShort() {
                        return this.currentSlotUtc
                            ? this.dayLabel(this.localDate(this.currentSlotUtc)) + ', ' + this.localTime(this.currentSlotUtc)
                            : '';
                    },
                    slotGroups() {
                        var slots = this.visitorDays[this.selectedDate] || [];
                        var g = { morning: [], afternoon: [], evening: [] };
                        for (var i = 0; i < slots.length; i++) {
                            var h = this.localHour(slots[i]);
                            if (h < 12) g.morning.push(slots[i]); else if (h < 17) g.afternoon.push(slots[i]); else g.evening.push(slots[i]);
                        }
                        return g;
                    },
                    showGroups() {
                        // The old test was "> 16", but the default configuration - a 30-minute type over
                        // the editor's default 09:00-17:00 - produces exactly 16, so headers never
                        // appeared for the common case. Group once the list is long enough to scan AND
                        // it actually spans more than one part of the day.
                        var n = (this.visitorDays[this.selectedDate] || []).length;
                        var groups = this.slotGroups;
                        var filled = ['morning', 'afternoon', 'evening'].filter(function (g) { return groups[g].length; }).length;
                        return n > 8 && filled >= 2;
                    },
                    rescheduleCtaLabel() {
                        // ctaLabel() returns "Confirm and pay X" for any non-free type, which would tell
                        // an already-paid guest they are about to be charged again.
                        return this.approvalWarning || this.requiresApproval
                            ? this.t.requestThisTime
                            : this.t.rescheduleConfirm;
                    },
                    ctaLabel() {
                        // Online payment happens immediately (fanOut routes to checkout before the
                        // approval check), so payment wording wins for every priced type.
                        if (this.submitting && this.paysOnline) return this.t.redirectingToPayment;
                        if (!this.isFree) return this.t.confirmAndPay;
                        return this.requiresApproval ? this.t.requestThisTime : this.t.confirmBooking;
                    },
                },
                methods: {
                    hasSlots(date) { return (this.visitorDays[date] || []).length > 0; },
                    dayLabel(ymd, withYear) {
                        if (!ymd) return '';
                        var p = ymd.split('-');
                        var opts = { weekday: 'long', month: 'long', day: 'numeric', timeZone: 'UTC' };
                        if (withYear) opts.year = 'numeric';
                        return new Intl.DateTimeFormat(this.locale, opts).format(new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])));
                    },
                    scheduleLocalDate(utc) {
                        var parts = new Intl.DateTimeFormat('en-CA', { timeZone: this.scheduleTz, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date(utc));
                        var o = {}; parts.forEach(function (pp) { o[pp.type] = pp.value; });
                        return o.year + '-' + o.month + '-' + o.day;
                    },
                    localDate(utc) {
                        var parts = new Intl.DateTimeFormat('en-CA', { timeZone: this.tz, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date(utc));
                        var o = {}; parts.forEach(function (p) { o[p.type] = p.value; });
                        return o.year + '-' + o.month + '-' + o.day;
                    },
                    localTime(utc) {
                        return new Intl.DateTimeFormat(this.locale, { timeZone: this.tz, hour: 'numeric', minute: '2-digit', hour12: !this.use24 }).format(new Date(utc));
                    },
                    localHour(utc) {
                        return parseInt(new Intl.DateTimeFormat('en-GB', { timeZone: this.tz, hour: '2-digit', hour12: false }).format(new Date(utc)), 10);
                    },
                    mergeDays(data) {
                        var self = this;
                        var days = (data && data.days) || {};
                        Object.keys(days).forEach(function (d) {
                            days[d].forEach(function (s) {
                                if (self.allUtc.indexOf(s.utc) === -1) self.allUtc.push(s.utc);
                            });
                        });
                        if (data && data.next_available_date) self.nextAvailable = data.next_available_date;
                    },
                    stepLabel(n) {
                        return (this.t.stepOf || '').replace(':current', n).replace(':total', 2);
                    },
                    tzLabel(z) {
                        // "Asia/Jerusalem · GMT+3" reads far better than a bare identifier.
                        try {
                            var name = new Intl.DateTimeFormat(this.locale, { timeZone: z, timeZoneName: 'shortOffset' })
                                .formatToParts(new Date())
                                .find(function (p) { return p.type === 'timeZoneName'; });
                            return name ? z + ' · ' + name.value : z;
                        } catch (e) { return z; }
                    },
                    toggleTz() {
                        this.tzOpen = !this.tzOpen;
                        if (!this.tzOpen) { this.tzShowAll = false; this.tzFilter = ''; }
                    },
                    async fetchMonth(monthStr) {
                        if (this.fetched[monthStr]) return;
                        this.loading = true;
                        try {
                            var res = await fetch(this.slotsUrl + '?from=' + monthStr + '-01&days=31', { headers: { 'Accept': 'application/json' } });
                            if (!res.ok) {
                                // Read the body before giving up. A blocked booking answers 422 with the
                                // real reason ("this appointment can no longer be changed"), and throwing
                                // that away showed "Could not load times. Retry" forever, with a Retry
                                // button that just re-fired the same 422.
                                var failure = null;
                                try { failure = await res.json(); } catch (pe) { failure = null; }
                                if (failure && failure.error) {
                                    this.error = failure.error;
                                    this.canRetry = false;
                                    this.loading = false;
                                    return;
                                }
                                throw new Error('http ' + res.status);
                            }
                            var data = await res.json();
                            this.mergeDays(data);
                            this.fetched[monthStr] = true;
                            if (this.canRetry) { this.error = ''; this.canRetry = false; }
                        } catch (e) {
                            // Swallowing this left a blank calendar with no message and no way back.
                            this.error = this.t.loadError;
                            this.canRetry = true;
                        }
                        this.loading = false;
                    },
                    retryMonth() {
                        this.error = '';
                        this.canRetry = false;
                        this.fetchMonth(this.month);
                    },
                    changeMonth(delta) {
                        if (delta < 0 && !this.canGoPrev) return;
                        if (delta > 0 && !this.canGoNext) return;
                        var parts = this.month.split('-'); var y = +parts[0]; var m = +parts[1] - 1 + delta;
                        var nd = new Date(Date.UTC(y, m, 1));
                        this.month = nd.getUTCFullYear() + '-' + String(nd.getUTCMonth() + 1).padStart(2, '0');
                        // Leaving the selection behind kept the previous month's times on screen.
                        if (this.selectedDate && this.selectedDate.indexOf(this.month + '-') !== 0) {
                            this.selectedDate = null;
                            this.armed = null;
                        }
                        this.fetchMonth(this.month);
                    },
                    selectDate(date) {
                        this.selectedDate = date;
                        this.armed = null;
                        this.error = '';
                        // Below sm the panels stack, so the slot list is off-screen after a tap.
                        if (window.matchMedia && window.matchMedia('(max-width: 639px)').matches) {
                            this.$nextTick(() => {
                                var el = this.$refs.times;
                                if (el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            });
                        }
                    },
                    armSlot(u) {
                        this.armed = (this.armed === u) ? null : u;
                        // Move focus onto the confirm button that just appeared.
                        if (this.armed) {
                            this.$nextTick(() => {
                                var btn = this.$refs.nextButton;
                                btn = Array.isArray(btn) ? btn[0] : btn;
                                if (btn && btn.focus) btn.focus();
                            });
                        }
                    },
                    confirmSlot(u) {
                        this.selectedSlot = u;
                        // Reschedule gets a review step instead of a details form: there are no guest
                        // details to collect, but a move still needs an explicit confirmation.
                        this.step = this.mode === 'reschedule' ? 'review' : 'details';
                        this.error = '';
                    },
                    backToPick() { this.step = 'pick'; this.error = ''; },
                    async jumpToNext() {
                        if (!this.nextAvailable) return;
                        this.month = this.nextAvailable.slice(0, 7);
                        // Await, then resolve the day from the slots themselves: next_available_date is
                        // SCHEDULE-local while selectedDate is keyed by GUEST-local date, so assigning it
                        // straight across could select a day that has nothing on it.
                        await this.fetchMonth(this.month);
                        var target = this.nextAvailable;
                        var firstOnOrAfter = this.allUtc
                            .filter((u) => this.scheduleLocalDate(u) >= target)
                            .sort()[0];
                        this.selectedDate = firstOnOrAfter ? this.localDate(firstOnOrAfter) : null;
                        if (this.selectedDate) this.month = this.selectedDate.slice(0, 7);
                    },
                    buildTzList() {
                        try { this.tzList = Intl.supportedValuesOf('timeZone'); }
                        catch (e) { this.tzList = [this.scheduleTz, this.tz]; }
                    },
                    async submit(notify) {
                        this.submitting = true; this.error = ''; this.fieldErrors = {};
                        var fd = new FormData();

                        if (this.mode === 'reschedule') {
                            fd.append('slot', this.selectedSlot);
                            // Proves the page was not stale, so a replay cannot silently re-fire the
                            // calendar sync, the webhook and the mail.
                            if (this.currentSlotUtc) fd.append('from_slot', this.currentSlotUtc);
                            if (this.ownerMode) {
                                fd.append('notify', notify === false ? '0' : '1');
                                if (this.note) fd.append('note', this.note);
                            } else {
                                // The owner is not the guest, so their browser zone must not overwrite
                                // the zone the guest is shown their booking in.
                                fd.append('guest_timezone', this.tz);
                            }
                            return await this.post(fd);
                        }

                        fd.append('name', this.form.name); fd.append('email', this.form.email);
                        if (this.form.phone) fd.append('phone', this.form.phone);
                        if (this.form.notes) fd.append('notes', this.form.notes);
                        fd.append('slot', this.selectedSlot); fd.append('guest_timezone', this.tz);
                        fd.append('website', this.website);
                        if (this.pageLang) fd.append('lang', this.pageLang);
                        if (this.turnstileEnabled) fd.append('cf-turnstile-response', this.turnstileToken);

                        return await this.post(fd);
                    },
                    postTo(url) {
                        var f = document.createElement('form');
                        f.method = 'POST'; f.action = url;
                        var t = document.createElement('input');
                        t.type = 'hidden'; t.name = '_token'; t.value = this.csrf;
                        f.appendChild(t); document.body.appendChild(f); f.submit();
                    },
                    async post(fd) {
                        try {
                            var res = await fetch(this.bookUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.csrf, 'Accept': 'application/json' }, body: fd });
                            if (res.status === 419) { this.error = this.t.sessionExpired; this.submitting = false; return; }
                            var j;
                            try { j = await res.json(); } catch (pe) { this.error = this.t.sessionExpired; this.submitting = false; return; }
                            if (res.ok && j.manage_url) { this.bookedManageUrl = j.manage_url; }
                            if (res.ok && j.redirect_url) { window.location = j.redirect_url; return; }
                            // A gateway other than Stripe or the payment URL is started by the pay
                            // step as a real form post, so its driver may answer with a page of its
                            // own rather than a redirect a fetch could hand back.
                            if (res.ok && j.pay_url) { this.postTo(j.pay_url); return; }
                            if (j.error === undefined && j.errors) {
                                this.fieldErrors = {};
                                var leftovers = [];
                                Object.keys(j.errors).forEach((k) => {
                                    var msg = Array.isArray(j.errors[k]) ? j.errors[k][0] : j.errors[k];
                                    this.fieldErrors[k] = msg;
                                    if (['name', 'email', 'phone'].indexOf(k) === -1) leftovers.push(msg);
                                });
                                // Errors without a dedicated field slot (turnstile, notes, slot) surface here.
                                if (leftovers.length) this.error = leftovers.join(' ');
                            }
                            else if (j.slots) {
                                // Reconcile the whole refreshed schedule-local day, not just the slot we
                                // tried: siblings booked by others since our fetch must disappear too.
                                var dayKeys = Object.keys((j.slots && j.slots.days) || {});
                                if (!dayKeys.length && this.selectedSlot) dayKeys = [this.scheduleLocalDate(this.selectedSlot)];
                                this.allUtc = this.allUtc.filter((u) => dayKeys.indexOf(this.scheduleLocalDate(u)) === -1);
                                this.mergeDays(j.slots); this.armed = null; this.selectedSlot = null;
                                this.error = j.error || this.t.slotTaken; this.step = 'pick';
                            }
                            // Branch on the status. A single slotTaken fallback meant 401, 403, 404, 429
                            // and 500 all told the guest "That time was just booked" - which for a lapsed
                            // plan, a deleted booking or a database timeout is simply false, and sends
                            // them off to pick a different slot for a problem that is not about slots.
                            else if (res.status === 429) { this.error = j.error || this.t.rescheduleFailed; }
                            else if (res.status >= 500) { this.error = j.error || this.t.rescheduleFailed; }
                            else if (res.status === 401 || res.status === 403 || res.status === 404) {
                                this.error = j.error || this.t.sessionExpired;
                            }
                            else { this.error = j.error || this.t.slotTaken; }
                            if (this.turnstileEnabled && this.turnstileWidgetId !== null && typeof turnstile !== 'undefined') {
                                this.turnstileToken = ''; turnstile.reset(this.turnstileWidgetId);
                            }
                        } catch (e) { this.error = this.t.sessionExpired; }
                        this.submitting = false;
                    },
                },
                mounted() {
                    // Back from the payment page by the browser's Back button: the browser restores
                    // this page as it was left, with Confirm still busy, and the slot it offers is
                    // now held by this very booking. So a guest who has booked goes to the booking's
                    // own page, where they can pay or cancel; anything else gets its button back.
                    // The same listener the ticket form has (event/tickets).
                    window.addEventListener('pageshow', (event) => {
                        if (!event.persisted) return;
                        if (this.bookedManageUrl) { window.location.replace(this.bookedManageUrl); return; }
                        this.submitting = false;
                    });
                    if (this.turnstileEnabled && this.turnstileSiteKey) {
                        var self = this;
                        var renderWidget = function () {
                            if (typeof turnstile === 'undefined') { setTimeout(renderWidget, 100); return; }
                            var elw = document.getElementById('turnstile-booking-widget');
                            if (!elw) { setTimeout(renderWidget, 200); return; }
                            self.turnstileWidgetId = turnstile.render('#turnstile-booking-widget', {
                                sitekey: self.turnstileSiteKey,
                                size: 'flexible',
                                'retry': 'auto',
                                'refresh-expired': 'auto',
                                callback: function (token) { self.turnstileToken = token; },
                                'error-callback': function () {
                                    self.turnstileToken = '';
                                    if (self.turnstileWidgetId !== null && typeof turnstile !== 'undefined') turnstile.reset(self.turnstileWidgetId);
                                    return true;
                                },
                            });
                        };
                        // The widget container only exists on the details step; watch for it.
                        this.$watch('step', function (v) {
                            if (v !== 'details') return;
                            if (self.turnstileWidgetId !== null && typeof turnstile !== 'undefined') {
                                // Release the previous instance rather than stacking a new one on top.
                                try { turnstile.remove(self.turnstileWidgetId); } catch (e) {}
                                self.turnstileWidgetId = null;
                                self.turnstileToken = '';
                            }
                            setTimeout(renderWidget, 50);
                        });
                    }
                    this.tz = Intl.DateTimeFormat().resolvedOptions().timeZone || this.scheduleTz;
                    this.mergeDays(this.initial);
                    this.buildTzList();
                    var dates = Object.keys(this.visitorDays).sort();
                    // In reschedule mode, open on the day the booking currently sits on rather than the
                    // soonest available one: the guest is orienting from "where I am now", and nearby
                    // times are the most likely choice.
                    var preferred = null;
                    if (this.mode === 'reschedule' && this.currentSlotUtc) {
                        var currentDay = this.localDate(this.currentSlotUtc);
                        if (dates.indexOf(currentDay) !== -1) preferred = currentDay;
                    }
                    if (preferred) { this.selectedDate = preferred; this.month = preferred.slice(0, 7); }
                    else if (dates.length) { this.selectedDate = dates[0]; this.month = dates[0].slice(0, 7); }
                    else {
                        // Start on the first bookable month, not the browser's UTC month - that is also
                        // the lower bound the prev-month button honours.
                        this.month = this.minDate.slice(0, 7);
                    }
                },
            }).mount('#booking-app[data-vue-root]');
        })();
