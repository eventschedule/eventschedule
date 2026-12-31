// The calendar's script (resources/views/role/partials/calendar.blade.php and the month partials it
// includes), moved out of the partial's inline <script> blocks into the Vite build
// (docs/REFACTOR_PLAN.md, F3 stage A: a verbatim relocation). One entry serves every page that
// draws the calendar: the dashboard, a schedule's guest page and its embed, and the Schedule and
// Availability tabs.
//
// Every value the server wrote into the old inline code is in ONE nonce'd data island that the
// partial prints itself, window.ScheduleCalendarConfig, so each page's include keeps its own
// parameters (route, tab, category ...) and the partial keeps owning its data. A block the
// partial printed only under a Blade @if runs here only when the island says so.
//
// Load order is part of the behaviour. The partial names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js (or resources/js/guest.js), so it runs once the page is parsed, after
// every inline script and before those two. A module is strict mode and its top-level names are
// its own: anything another script or a browser test reads by name is put on window explicitly.

const ScheduleCalendarConfig = window.ScheduleCalendarConfig;

// What an embed lists under its narrow month before "Show more" (phoneGroups()).
const EMBED_MONTH_ROWS = 12;

// The template picker in the Schedule tab's header ("Use a template"): opened and closed by
// delegated handlers, because its buttons are drawn inside the calendar's Vue app.
if (ScheduleCalendarConfig.templatePicker) {
        function openTemplatePickerModal() {
            var modal = document.getElementById('template-picker-modal');
            if (modal) modal.classList.remove('hidden');
        }
        function closeTemplatePickerModal() {
            var modal = document.getElementById('template-picker-modal');
            if (modal) modal.classList.add('hidden');
        }
        // Capture-phase delegation (replaces inline onclick; the buttons render inside the calendar Vue app).
        document.addEventListener('click', function (e) {
            if (! e.target.closest) return;
            if (e.target.closest('.js-template-picker-open')) { openTemplatePickerModal(); }
            else if (e.target.closest('.js-template-picker-close')) { closeTemplatePickerModal(); }
        }, true);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeTemplatePickerModal();
        });
}

// The month's script (role/partials/month-script): how a day is written, what a card and a day's
// panel hold, and the hands that open them, as window.monthMixin (mixed into the calendar's
// app below) and window.monthClamp (its v-clamp directive). Its values are the partial's own
// island, window.ScheduleCalendarMonth.
window.monthMixin = (function () {
'use strict';

const OPEN_MS = 240;        // rest on an event this long before its card opens
const SWITCH_MS = 70;       // once one is open, the next opens almost at once
const TOWARD_MS = 320;      // unless the pointer is on its way to the card
const CLOSE_MS = 340;       // and it stays this long after the pointer leaves both
const NARROW = 150;         // px of day below which the card says less and is three days wide
const L = window.ScheduleCalendarMonth.labels;
const CAN = window.ScheduleCalendarMonth.can;
const AWAY = window.ScheduleCalendarMonth.away;

const two = (n) => String(n).padStart(2, '0');
const ymd = (d) => d.getFullYear() + '-' + two(d.getMonth() + 1) + '-' + two(d.getDate());
const day = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
const shift = (s, n) => { const d = day(s); d.setDate(d.getDate() + n); return ymd(d); };
const say = (text, values) => Object.keys(values).reduce((out, k) => out.replace(':' + k, values[k]), String(text || ''));
const fineHover = () => !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
// A leading mark (an emoji, a symbol) is never left alone on a line: it is tied to the first
// word, at every width. Where the pair is longer than the whole line the month is set a size
// smaller (monthFit()), and only then does the word break inside.
const tied = (name) => String(name || '').replace(/^([^\p{L}\p{N}\s"'(\[]{1,8})\s+(?=\S)/u, '$1\u00A0');

return {
    data() {
        return {
            // Moved once a minute: "Now", "1 earlier today" and what is over follow the clock.
            monthTick: 0,
            // The card (monthShow()) and the day's panel (monthOpenDay()), as plain values.
            monthPeek: null,
            monthDayPanel: null,
            // The side the month last arrived from ('gk-cal-weeks-next', '-prev' or ''), for its slide.
            monthCame: '',
        };
    },

    computed: {
        // Which column is today's weekday, in the month that holds today; -1 elsewhere.
        monthTodayCol() {
            void this.monthTick;
            const today = this.scheduleDay(0);
            if (today.slice(0, 7) !== this.monthYearDatetime) return -1;
            return this.calendarDays.slice(0, 7).findIndex((d) => day(d.date).getDay() === day(today).getDay());
        },

        // The month, a week at a time, with everything a day prints already decided.
        monthWeeks() {
            void this.monthTick;
            const today = this.scheduleDay(0);
            const inThisMonth = today.slice(0, 7) === this.monthYearDatetime;
            const days = this.calendarDays;
            const weeks = [];
            for (let i = 0; i < days.length; i += 7) {
                const cells = days.slice(i, i + 7).map((d) => ({ date: d.date, n: d.day, inMonth: d.isCurrentMonth, today: d.date === today, past: d.date < today }));
                const runs = this.monthLanes(cells);
                // Written small: a week that is wholly over, and only in the month that holds
                // today. Today's week, and a month somebody went back to, keep their size.
                const small = !CAN.portal && inThisMonth && cells.every((c) => c.past);
                weeks.push({ key: cells[0].date, small, days: cells.map((c, col) => this.monthDay(c, runs, col, small)) });
            }
            return weeks;
        },

        // Nothing at all on the days of this month (its neighbours' days do not count).
        monthIsBare() {
            return !this.monthWeeks.some((w) => w.days.some((d) => d.inMonth && d.count > 0));
        },

    },

    methods: {
        /* ---- an event on a day ------------------------------------------------------------ */

        monthOn(date) {
            return this.getEventsForDate(date).filter((e) => this.isEventVisible(e));
        },

        // "7pm", "7:30pm" in the month (short), "7:00 PM" in the card; 24-hour where the schedule is.
        monthTime(hhmm, short) {
            if (!hhmm) return '';
            const [h, mi] = hhmm.split(':').map(Number);
            const d = new Date(2000, 0, 1, h, mi);
            const lang = this.languageCode;
            if (this.use24Hour) return d.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit', hour12: false });
            if (!short) return d.toLocaleTimeString(lang, { hour: 'numeric', minute: '2-digit', hour12: true });
            const parts = new Intl.DateTimeFormat(lang, { hour: 'numeric', minute: '2-digit', hour12: true }).formatToParts(d);
            let out = '';
            parts.forEach((p, i) => {
                if (mi === 0 && (p.type === 'minute' || (p.type === 'literal' && parts[i + 1] && parts[i + 1].type === 'minute'))) return;
                out += p.value;
            });
            return /^en/.test(lang) ? out.replace(/\s+/g, '').toLowerCase() : out.trim();
        },

        // The run of days an event that lasts several is on, around a date: [first, last].
        monthRun(e, date) {
            const series = !!(e.days_of_week && e.days_of_week.length);
            if (!series && e.local_date && e.local_end_date) return [e.local_date, e.local_end_date];
            if (series) {
                // One occurrence of a series: from its own day to the day it ends. The days a
                // series is on are its STARTS, so walking them made a weekly weekend end on the
                // day it began, and a daily one a single run that answered for its first day.
                const start = (e.local_starts_at || '').slice(11, 16);
                if (!start || !(e.duration > 0)) return [date, date];
                const s = day(date); const [h, mi] = start.split(':').map(Number);
                return [date, ymd(new Date(s.getFullYear(), s.getMonth(), s.getDate(), h, mi + Math.round(e.duration * 60) - 1))];
            }
            const has = (d) => (this.eventsMap[d] || []).includes(e.id);
            let a = date, b = date;
            for (let i = 0; i < 40 && has(shift(a, -1)); i++) a = shift(a, -1);
            for (let i = 0; i < 40 && has(shift(b, 1)); i++) b = shift(b, 1);
            return [a, b];
        },

        // What is true of an event on a day. Its tickets are asked of the list's own helpers
        // (rowSoldOut(), rowLow(), rowPrice() ...), through a COPY of the row that carries the
        // day: those read the day off the row, and the shared row of a series holds its first.
        monthFacts(e, date) {
            const start = (e.local_starts_at || '').slice(11, 16);
            const span = !!e.is_multi_day;
            const [first, last] = span ? this.monthRun(e, date) : [date, date];
            const row = Object.assign({}, e, { occurrenceDate: first, _originalOccurrenceDate: first });
            const now = this.monthNow(e.zone);
            let live = false, ended = false, end = '', endDay = last;
            if (start) {
                const hours = e.duration > 0 ? e.duration : 2;
                const s = day(first); const [h, mi] = start.split(':').map(Number);
                const endAt = new Date(s.getFullYear(), s.getMonth(), s.getDate(), h, mi + Math.round(hours * 60));
                const endStr = ymd(endAt) + ' ' + two(endAt.getHours()) + ':' + two(endAt.getMinutes());
                const began = now >= first + ' ' + start;
                live = began && now < endStr;
                ended = now >= endStr;
                if (e.duration > 0) { end = two(endAt.getHours()) + ':' + two(endAt.getMinutes()); endDay = ymd(endAt); }
            }
            // By its own end where it has a time: a 10pm night is not over at midnight.
            const past = start ? ended : last < now.slice(0, 10);
            const over = this.rowSalesOver(row);
            const locked = !!e.is_password_protected;
            const cancelled = !!e.is_cancelled;
            const soldOut = !cancelled && this.rowSoldOut(row);
            const low = !cancelled && !soldOut && this.rowLow(row);
            const price = this.rowPrice(row);
            const freeTicket = !!e.ticket_free;
            const free = !!((freeTicket && !over) || (e.rsvp_enabled && !locked && !past));
            const elsewhere = this.rowSoldElsewhere(row);
            // endDay: the day the hour in `end` belongs to. `last` is the last day an event is ON,
            // which for one that ends on the stroke of midnight is the day before.
            return { start, end, endDay, span, first, last, past, over, live, ended, locked, soldOut, low, price, free, freeTicket, elsewhere, cancelled,
                draft: !!e.is_draft, internal: !!e.is_internal };
        },

        // The one thing a day may say under an event's name: [tone, words, is it a price].
        // Sold out is said plainly, not in red: it is the event a visitor can do least about.
        monthNote(e, f) {
            if (f.cancelled) return ['out', L.cancelled];
            if (f.past) return null;
            if (f.soldOut) return ['out', L.sold_out];
            if (f.low) return ['warn', L.few_left];
            if (f.free) return ['ok', L.free];
            if (f.price) return ['', f.price, true];
            // A range typed under Tickets elsewhere comes worded ("From ₪60", EventPrices::elsewhereCardFields()).
            if (f.elsewhere) return e.ticket_price == 0 && !e.ticket_price_label ? ['ok', L.free] : ['', e.ticket_price_label || this.formatPrice(e.ticket_price, e.ticket_currency_code), true];
            return null;
        },

        // The schedule's clock, read once a second at the most: a month of 275 events asked it
        // more than a thousand times a draw.
        monthNow(zone) {
            // A watcher reads the month before created() has made monthHands, and on a page
            // that is handed its events with the page (?graphic=1) that first read gets here.
            const m = this.monthHands, stamp = Math.floor(Date.now() / 1000);
            if (!m) return this.scheduleNow(zone);
            if (!m.now || m.now.stamp !== stamp) m.now = { stamp, at: {} };
            const key = zone || '';
            return m.now.at[key] || (m.now.at[key] = this.scheduleNow(zone));
        },

        // What only a member is sent, and is told in words wherever the event is written.
        monthMark(e) {
            if (e.is_internal) return ['warn', L.internal, 'internal'];
            if (e.is_draft) return ['', L.draft, 'draft'];
            return null;
        },

        // Bars for the events that run over several days: per week, which lane each takes.
        monthLanes(cells) {
            const runs = [];
            const seen = {};
            cells.forEach((cell, col) => {
                this.monthOn(cell.date).filter((e) => e.is_multi_day).forEach((e) => {
                    if (seen[e.id] != null && seen[e.id] >= col) return;
                    let end = col;
                    // A series is on a day because an occurrence STARTS there: each is its own bar.
                    const series = !!(e.days_of_week && e.days_of_week.length);
                    while (!series && end < 6 && (this.eventsMap[cells[end + 1].date] || []).includes(e.id)) end++;
                    seen[e.id] = end;
                    const [first, last] = this.monthRun(e, cell.date);
                    // An occurrence of a series is drawn on its own day only, so it is not
                    // given the edge that says a bar goes on: nothing is drawn where it would lead.
                    runs.push({ e, col, end, in: first < cell.date, out: !series && last > cells[end].date, first });
                });
            });
            runs.sort((x, y) => x.col - y.col || (y.end - y.col) - (x.end - x.col));
            const taken = [];
            runs.forEach((r) => {
                let lane = 0;
                while (taken[lane] && taken[lane].some((o) => !(o.end < r.col || o.col > r.end))) lane++;
                (taken[lane] = taken[lane] || []).push(r);
                r.lane = lane;
            });
            return runs;
        },

        // One event in a day, as the template prints it. opt.sub: 'all' says its state and its
        // price, 'state' only a state, 'none' nothing. opt.small: the name alone.
        monthChip(e, date, opt) {
            const f = this.monthFacts(e, date);
            const note = this.monthNote(e, f);
            const mark = this.monthMark(e);
            const time = f.start && !opt.small ? this.monthTime(f.start, true) : '';
            const notes = [];
            // What a member is told about an event (Draft, Internal, Cancelled) is said on every
            // day it is written, one that is over too: an owner looks back for the one that was
            // never published. What is said about its tickets is for a day still to come.
            const told = opt.sub !== 'none';
            if (mark) notes.push({ k: 'mark', cls: 'gk-cal-note-say', text: mark[1], mark: mark[2] });
            if (told && f.live) notes.push({ k: 'now', cls: 'gk-cal-note-say gk-cal-now', text: L.now, mark: null });
            if (note && !note[2] && (told || f.cancelled)) notes.push({ k: 'state', cls: 'gk-cal-note-say' + (note[0] ? ' gk-cal-note-' + note[0] : ''), text: note[1], mark: null });
            if (note && note[2] && opt.sub === 'all') notes.push({ k: 'price', cls: 'gk-cal-note-price', text: note[1], mark: null });
            const cls = [];
            if (f.cancelled) cls.push('gk-cal-ev-off');
            if (f.past) cls.push('gk-cal-ev-past');
            // The time ends the event's last line. Where a line under the name says a state or a
            // price, that is the last line, and the time stands at its end.
            if (notes.length && time) cls.push('gk-cal-ev-under');
            let art = null, tall = false;
            if (opt.art) {
                art = (!f.locked && (e.image_thumb_url || e.image_url || e.flyer_thumb_url || e.flyer_url)) || null;
                tall = !!(e.flyer_width && e.flyer_height && e.flyer_height > e.flyer_width * 1.12);
                if (art || !opt.lead) cls.push('gk-cal-ev-feat');
                if (art && opt.lead) cls.push('gk-cal-ev-lead');
                if (!art && !opt.lead) cls.push('gk-cal-ev-bare');
            }
            const name = this.getEventDisplayName(e);
            const said = [f.start ? this.monthTime(f.start) : '', f.live ? L.now : '', note ? note[1] : '', mark ? mark[1] : ''].filter(Boolean).join(', ');
            return {
                key: e.id + '|' + date, id: e.id, url: e.guest_url ? this.getEventUrl(e, date) : null, cls: cls.join(' '),
                label: name + (said ? ', ' + said : ''), name: tied(name), dir: this.getEventDisplayDir(e),
                dot: this.getEventDotColor(e), lock: f.locked, time, notes, art, tall,
                spare: !!opt.spare, at: f.start, draft: !!e.is_draft,
            };
        },

        // What a day says about the events it does not show: how many, how many of them are
        // drafts, and the hours they cover (last, and the first thing to go where the line
        // has no room: a time is never cut short).
        monthMore(lateN, goneN, hours, drafts, past) {
            const sorted = hours.filter(Boolean).sort();
            const span = sorted.length ? (sorted[0] === sorted[sorted.length - 1] ? this.monthTime(sorted[0], true) : this.monthTime(sorted[0], true) + '–' + this.monthTime(sorted[sorted.length - 1], true)) : '';
            return {
                words: lateN ? say(L.more, { count: lateN + goneN }) : say(L.earlier, { count: goneN }),
                drafts: drafts ? say(L.drafts, { count: drafts }) : '',
                hours: past || CAN.portal ? '' : span,
            };
        },

        // A day of the month, as the template prints it.
        monthDay(cell, runs, col, small) {
            const all = this.monthOn(cell.date);
            const singles = all.filter((e) => !e.is_multi_day);
            const d = day(cell.date);
            const full = d.toLocaleDateString(this.languageCode, { weekday: 'long', month: 'long', day: 'numeric' });
            const cls = [];
            if (!cell.inMonth) cls.push('gk-cal-day-out');
            if (cell.past) cls.push('gk-cal-day-past');
            if (cell.today) cls.push('gk-cal-day-today');
            // Team members away that day (the admin's Schedule tab): a tint and a mark, and who.
            const away = AWAY.filter((member) => member.dates.includes(cell.date)).map((member) => member.name);
            if (away.length) cls.push('gk-cal-day-away');

            const mine = runs.filter((r) => r.col <= col && r.end >= col);
            const laneCount = mine.length ? Math.max.apply(null, mine.map((r) => r.lane)) + 1 : 0;
            const lanes = [];
            for (let i = 0; i < laneCount; i++) {
                const r = mine.find((x) => x.lane === i);
                if (r && r.col === col) {
                    const f = this.monthFacts(r.e, cell.date);
                    const name = this.getEventDisplayName(r.e);
                    lanes.push({
                        id: r.e.id, url: r.e.guest_url ? this.getEventUrl(r.e, r.first) : null, cols: r.end - r.col + 1, name: tied(name), label: name, dir: this.getEventDisplayDir(r.e),
                        cls: (r.in ? 'gk-cal-span-in ' : '') + (r.out ? 'gk-cal-span-out ' : '') + (f.past ? 'gk-cal-span-past' : ''),
                    });
                } else {
                    lanes.push(null);
                }
            }

            // What is over today gives its place to what is not, and does not count against it.
            // When nothing is left today there is nobody to give the place to: the day is then
            // written as any day that is over, its events quiet, and not as a bare
            // "2 earlier today" with no name on it.
            let gone = cell.today ? singles.filter((e) => this.monthFacts(e, cell.date).ended) : [];
            if (gone.length === singles.length) gone = [];
            const live = singles.filter((e) => !gone.includes(e));
            const n = live.length;
            // How much each event may say. A small row has room for about four lines: one event
            // takes three, two take two each. Any other day that is over keeps its size and goes
            // quiet: in today's week the row is that tall anyway.
            let lines = 2, sub = 'state', keep = 3, art = false;
            if (small) { lines = n === 1 ? 3 : n === 2 ? 2 : 1; sub = 'none'; keep = 2; } else {
                if (n <= 2) lines = 3;
                art = n === 1;
                sub = cell.past ? 'none' : (n <= 2 ? 'all' : 'state');
            }
            if (CAN.portal) { lines = 2; sub = 'none'; keep = 2; art = false; }
            // "+1 more" would take the line the one event could have had (in the portal two
            // is the most a day shows, so a third is always behind "+1 more").
            const shown = n <= keep + (CAN.portal ? 0 : 1) ? live : live.slice(0, keep);
            const late = live.filter((e) => !shown.includes(e));
            const hidden = late.concat(gone);
            // Today leads with the picture of what is on now or next: on the busiest schedule
            // there is then one thing to look at before anything is hovered.
            const lead = !CAN.portal && cell.today && !small && n > 1 && !this.monthFacts(shown[0], cell.date).ended ? shown[0] : null;
            const chips = shown.map((e) => this.monthChip(e, cell.date, { sub, art: art || e === lead, lead: e === lead, small }));
            let more = null;
            if (hidden.length) {
                // A coming day's other events are in the page too, out of sight: monthFill()
                // shows as many as the week's row already has room for.
                if (!small && !cell.past && !CAN.portal) late.forEach((e) => chips.push(this.monthChip(e, cell.date, { sub, small, spare: true })));
                more = this.monthMore(late.length, gone.length, late.map((e) => (e.local_starts_at || '').slice(11, 16)), hidden.filter((e) => e.is_draft).length, cell.past);
                more.gone = gone.length;
                more.goneDrafts = gone.filter((e) => e.is_draft).length;
                more.label = more.words + ', ' + full;
            }
            return {
                date: cell.date, col, inMonth: cell.inMonth, today: cell.today, past: cell.past, cls: cls.join(' '),
                num: cell.n === 1 ? d.toLocaleDateString(this.languageCode, { month: 'short', day: 'numeric' }) : String(cell.n),
                count: all.length, label: full + (all.length ? ', ' + L.events + ': ' + all.length : ''), full,
                away: away.length ? L.unavailable + ': ' + away.join(', ') : '',
                add: CAN.add ? CAN.add.replace('MONTH-DATE', cell.date) : null, addLabel: L.add_event + ': ' + full,
                lanes, chips, more,
                listCls: 'gk-cal-list-' + lines + (lines > 1 ? ' gk-cal-list-wrap' : '') + (art ? ' gk-cal-list-feat' : ''),
            };
        },

        /* ---- what no stylesheet can do, done to the page after Vue has drawn it ------------ */

        // A picture that turns out to be a portrait flyer is shown whole.
        monthArtLoaded(ev) {
            const img = ev.target;
            if (img.naturalHeight > img.naturalWidth * 1.12) img.parentNode.classList.add('gk-cal-art-tall');
        },

        // Where a week's row is taller than a coming day needs (today's picture, a neighbour's
        // long names), that day shows more of its events before "+N more": as many as fit
        // without making the row any taller.
        monthFill(root) {
            root.querySelectorAll('.gk-cal-spare').forEach((li) => { li.hidden = true; });
            root.querySelectorAll('.gk-cal-more-li').forEach((li) => { li.hidden = false; });
            root.querySelectorAll('.gk-cal-week').forEach((week) => {
                const days = Array.from(week.querySelectorAll('.gk-cal-day')).filter((d) => d.querySelector('.gk-cal-spare'));
                if (!days.length) return;
                const h = week.getBoundingClientRect().height;
                days.forEach((d) => {
                    const spare = Array.from(d.querySelectorAll('.gk-cal-spare'));
                    const btn = d.querySelector('.gk-cal-more');
                    if (!btn) return;
                    const gone = Number(btn.dataset.gone || 0);
                    let n = 0;
                    for (let i = 0; i < spare.length; i++) {
                        const last = i === spare.length - 1 && !gone;
                        spare[i].hidden = false;
                        if (last) btn.parentNode.hidden = true;   // the last one takes the place of "+1 more"
                        if (week.getBoundingClientRect().height > h + 0.5) { spare[i].hidden = true; if (last) btn.parentNode.hidden = false; break; }
                        n++;
                    }
                    const rest = spare.slice(n);
                    if (!rest.length && !gone) return;
                    // What is left behind the button, said again. Its three parts are always in
                    // the page (role/partials/month), so only their text and their hiding change.
                    const more = this.monthMore(rest.length, gone, rest.map((x) => x.dataset.at), rest.filter((x) => x.hasAttribute('data-draft')).length + Number(btn.dataset.goneDrafts || 0), false);
                    const part = (cls, text) => { const el = btn.querySelector(cls); if (el) { el.textContent = text; el.hidden = !text; } };
                    part('.gk-cal-more-n', more.words);
                    part('.gk-cal-more-say', more.drafts);
                    part('.gk-cal-more-from', more.hours);
                    btn.setAttribute('aria-label', more.words + ', ' + (d.dataset.full || ''));
                });
            });
        },

        // Run after every draw of the month and on a change of its width:
        // 1. a day shows as many events as its week's row already has room for (monthFill());
        // 2. a first word (with the mark tied to it) longer than a whole line sets the month a
        //    size smaller before it is let break inside (the whole month, so no day stands out);
        // 3. a name that would be cut takes the lines its row still has to spare;
        // 4. a name that still runs past its lines ends in an ellipsis, cut so that the time
        //    still stands at the end of its last line. There is none to be had from CSS on a
        //    line that shares its end. The whole name stays in data-full and in the link's label.
        monthFit() {
            const root = this.$refs.monthRoot;
            if (!root || !root.offsetParent) return;
            this.monthFill(root);
            /* One-line lists too (.gk-cal-list-1): their names were left to CSS, which clips by
                 screen position (step 4). */
            const parts = Array.from(root.querySelectorAll('.gk-cal-list .gk-cal-ev'))
                .map((a) => ({ a, name: a.querySelector('.gk-cal-name'), nm: a.querySelector('.gk-cal-nm') }))
                .filter((p) => p.name && p.nm);
            parts.forEach((p) => {
                const full = p.nm.dataset.full || '';
                if (p.nm.textContent !== full) p.nm.textContent = full;
                p.name.classList.remove('gk-cal-name-cut');
                p.name.style.maxHeight = '';
                delete p.nm.dataset.shown;
            });
            root.classList.remove('gk-cal-tight');
            const seen = parts.filter((p) => p.a.offsetParent);
            const range = document.createRange();
            root.classList.toggle('gk-cal-tight', seen.some((p) => {
                const node = p.nm.firstChild;
                if (!node || !node.length) return false;
                const end = node.data.search(/[ \t\n]/);
                range.setStart(node, 0); range.setEnd(node, end < 0 ? node.length : end);
                const tops = Array.from(range.getClientRects()).map((r) => r.top);
                return tops.length > 1 && Math.max.apply(null, tops) - Math.min.apply(null, tops) > 6;
            }));
            const rowH = new Map();
            /* Not in the portal, where a name keeps to its two lines on every day. */
            seen.filter((p) => !CAN.portal && p.name.scrollHeight > p.name.clientHeight + 1 && !p.a.closest('.gk-cal-week-past')).forEach((p) => {
                const week = p.a.closest('.gk-cal-week');
                if (!week) return;
                if (!rowH.has(week)) rowH.set(week, week.getBoundingClientRect().height);
                const lh = parseFloat(getComputedStyle(p.name).lineHeight) || 18;
                const base = Math.round(p.name.clientHeight / lh);
                let kept = 0;
                for (let lines = base + 1; lines <= 4; lines++) {
                    p.name.style.maxHeight = (lines * lh + 0.5) + 'px';
                    if (week.getBoundingClientRect().height > rowH.get(week) + 0.5) break;
                    kept = lines;
                    if (p.name.scrollHeight <= p.name.clientHeight + 1) break;
                }
                p.name.style.maxHeight = kept ? (kept * lh + 0.5) + 'px' : '';
            });
            // Too tall, or on a one-line day too wide: cut by the script in reading order, never
            // by CSS. text-overflow clips by screen position, and in a Hebrew line an English run
            // sits to the left, so "מחווה ל- Tears For Fears" lost "Tears" and kept "For Fears".
            const over = (p) => p.name.scrollHeight > p.name.clientHeight + 1 || p.nm.scrollWidth > p.nm.clientWidth + 1;
            seen.filter(over).forEach((p) => {
                const chars = Array.from(p.nm.dataset.full || '');
                const put = (k) => { p.nm.textContent = chars.slice(0, k).join('').replace(/[\s\u00A0.,:;(\[\-\u2013]+$/u, '') + '\u2026'; };
                let lo = 0, hi = chars.length - 1;
                while (lo < hi) {
                    const mid = Math.ceil((lo + hi) / 2);
                    put(mid);
                    if (over(p)) hi = mid - 1; else lo = mid;
                }
                // Not one letter fits: the measure cannot be trusted (some browsers report a box
                // that holds nothing), and "…" alone tells the reader nothing. Keep the whole name
                // and let the box clip it (issue #146: a selfhost admin's month read "…" throughout).
                if (lo === 0) {
                    p.nm.textContent = p.nm.dataset.full || '';
                    return;
                }
                put(lo);
                p.nm.dataset.shown = lo;
                p.name.classList.add('gk-cal-name-cut');
            });
            const m = this.monthHands;
            // A day, a bar and an event carry a :class of their own, and when that changes (an
            // event ends, midnight passes) Vue writes the whole attribute: what the script had
            // added for an open card or panel is put back.
            if (m.cur && m.cur.el.isConnected) {
                if (m.cur.el.dataset.ev === m.cur.id) m.cur.el.classList.add('gk-cal-ev-on');
                const shown = this.filteredEvents.find((x) => String(x.id) === m.cur.id);
                if (shown) this.monthKin(shown, m.cur.date);
            }
            if (m.day && m.day.cell && m.day.cell.isConnected) m.day.cell.classList.add('gk-cal-day-open');
            this.monthPlace();
            this.monthPlaceDay();
            if (m.refocus && !this.isLoadingEvents) {
                m.refocus = false;
                // A month with nothing on it has no day to hold the focus: the page's month buttons.
                const first = root.querySelector('.gk-cal-day:not(.gk-cal-day-out) button.gk-cal-num') || root.querySelector('button.gk-cal-num')
                    || document.querySelector('#month-nav-controls button, #month-nav-controls a');
                if (first) first.focus({ preventScroll: true });
            }
        },

        /* ---- the card ---------------------------------------------------------------------- */

        // The event's other coming dates in the month that is shown.
        monthAlso(id, date) {
            const today = this.scheduleDay(0);
            return Object.keys(this.eventsMap).sort().filter((d) => d !== date && d >= today && (this.eventsMap[d] || []).includes(id));
        },

        // While a card is open the event's other dates are ringed: its own line where it has
        // one, else the "+N more" (or the number) it is behind.
        monthKin(e, date) {
            const root = this.$refs.monthRoot;
            if (!root) return;
            root.querySelectorAll('.gk-cal-kin').forEach((n) => n.classList.remove('gk-cal-kin'));
            if (!e) return;
            if (e.is_multi_day) {
                root.querySelectorAll('.gk-cal-span[data-ev="' + e.id + '"]').forEach((n) => n.classList.add('gk-cal-kin'));
                return;
            }
            const today = this.scheduleDay(0);
            root.querySelectorAll('.gk-cal-day').forEach((cell) => {
                const on = cell.dataset.date;
                if (on === date || on < today || !(this.eventsMap[on] || []).includes(e.id)) return;
                const chip = Array.from(cell.querySelectorAll('[data-ev="' + e.id + '"]')).find((n) => n.offsetParent);
                const mark = chip || cell.querySelector('.gk-cal-more') || cell.querySelector('.gk-cal-num');
                if (mark) mark.classList.add('gk-cal-kin');
            });
        },

        // The card's one button: what it does, and what it costs where it sells.
        // A filled button sells or signs up; View Event is always the quiet one.
        monthAction(e, f, url) {
            const withParam = (p) => url + (url.includes('?') ? '&' : '?') + p;
            const view = { label: L.view_event, href: url, kind: 'secondary', plain: true };
            // On the admin's pages the month is the owner's: edit what may be edited.
            if (!CAN.guest) return e.can_edit ? { label: L.edit_event, href: this.editUrl(e) || url, kind: 'primary', plain: true, edit: true } : view;
            if (!url || f.locked || f.past || f.cancelled || f.soldOut) return view;
            if (e.rsvp_enabled) return { label: L.register, href: withParam('rsvp=true'), kind: 'primary', price: L.free };
            if (f.price || (f.freeTicket && !f.over)) return { label: f.freeTicket ? L.get_tickets : L.buy_tickets, href: withParam('tickets=true'), kind: 'primary', price: f.freeTicket ? L.free : f.price };
            return view;
        },

        // The .ics and the two calendars' own pages, from the event's address. Not from
        // getEventUrl(), which carries the list's filters as a query string.
        monthCalendarLinks(e, date) {
            const page = this.monthPage(e, date);
            if (!page) return null;
            // The page's language rides along, so the entry is named in the language it was added in.
            const lang = this.carryLang ? 'lang=' + encodeURIComponent(this.carryLang) : '';
            return { apple: page + '/ical' + (lang ? '?' + lang : ''), google: page + '/ical?to=google' + (lang ? '&' + lang : ''), outlook: page + '/ical?to=outlook' + (lang ? '&' + lang : '') };
        },

        // The event's own address, a series' with its night, and nothing else: getEventUrl()
        // carries the list's filters and layout, which is right for a way back and wrong for
        // an address somebody passes on. Empty where the event has no public page.
        monthPage(e, date) {
            if (!e.guest_url) return '';
            const series = !!(e.days_of_week && e.days_of_week.length);
            return String(e.guest_url).replace(/\/+$/, '') + (series && date ? '/' + date : '');
        },

        // Everything the card prints, as plain values (role/partials/month-peek).
        monthPeekModel(e, date) {
            const f = this.monthFacts(e, date);
            const lang = this.languageCode;
            // An event with no public page (on the dashboard, one on schedules nobody has claimed)
            // is given no address: built from an empty one, its links went to the page they were on.
            const url = e.guest_url ? this.getEventUrl(e, f.first) : null;
            const src = (!f.locked && (e.image_url || e.image_thumb_url || e.flyer_url)) || null;
            const d = day(f.first);
            const short = { weekday: 'short', month: 'short', day: 'numeric' };
            // The venue's own clock, named where the reader's is another.
            let zone = '';
            try {
                const here = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (e.zone && here && here !== e.zone) {
                    // Asked at noon UTC of the day, not at the reader's own midnight, which on a
                    // day the clocks change is the other side of the change for half the world.
                    const part = new Intl.DateTimeFormat(lang, { timeZone: e.zone, timeZoneName: 'short' }).formatToParts(new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate(), 12))).find((x) => x.type === 'timeZoneName');
                    if (part) zone = ' ' + part.value;
                }
            } catch (x) { /* an unknown zone names nothing */ }
            const when = [];
            let clock = '';
            if (f.span) {
                // Both ends in full: a start time alone on three days says nothing about the other two.
                when.push({ clock: false, text: d.toLocaleDateString(lang, short) + (f.start ? ', ' : '') });
                if (f.start) when.push({ clock: true, text: this.monthTime(f.start) });
                when.push({ clock: false, text: ' – ' + day(f.end ? f.endDay : f.last).toLocaleDateString(lang, short) + (f.end ? ', ' : '') });
                if (f.end) when.push({ clock: true, text: this.monthTime(f.end) + zone });
            } else {
                clock = f.start ? this.monthTime(f.start) + (f.end ? ' – ' + this.monthTime(f.end) : '') + zone : '';
                when.push({ clock: false, text: d.toLocaleDateString(lang, short) + (clock ? ' · ' : '') });
                if (clock) when.push({ clock: true, text: clock });
            }

            // One place for what state it is in: on the picture, or beside the date where there is none.
            const pills = [];
            if (f.internal) pills.push({ text: L.internal, cls: 'gk-peek-pill-warn' });
            if (f.draft) pills.push({ text: L.draft, cls: '' });
            if (f.cancelled) pills.push({ text: L.cancelled, cls: '' });
            else if (f.live) pills.push({ text: L.happening_now, cls: 'gk-peek-pill-live' });
            else if (!f.past && f.soldOut) pills.push({ text: L.sold_out, cls: '' });
            else if (!f.past && f.low) pills.push({ text: L.few_left, cls: 'gk-peek-pill-warn' });

            const go = this.monthAction(e, f, url);
            const chips = [];
            const free = { text: L.free, cls: 'gk-peek-chip-free' };
            if (CAN.guest && go.plain && !f.past && !f.cancelled && !f.soldOut) {
                // The button does not sell here, so the price is said on its own.
                if (f.elsewhere) {
                    const elsewhereFree = e.ticket_price == 0 && !e.ticket_price_label;
                    chips.push(elsewhereFree ? free : { text: e.ticket_price_label || this.formatPrice(e.ticket_price, e.ticket_currency_code), cls: '' });
                    if (!elsewhereFree && e.coupon_code) chips.push({ text: L.coupon + ': ' + e.coupon_code, cls: 'gk-peek-chip-accent' });
                } else if (f.price) chips.push({ text: f.price, cls: '' });
                else if (f.free) chips.push(free);
            }
            if (!CAN.guest && !f.past && !f.cancelled) {
                if (f.free) chips.push(free); else if (f.price) chips.push({ text: f.price, cls: '' });
            }

            // Its other dates, named, and one press away: what the rings in the month are about.
            const others = f.span ? [] : this.monthAlso(e.id, date);
            const sold = (x) => (e.sold_out_dates || []).includes(x);
            const also = others.slice(0, 4).map((x) => ({
                date: x, out: sold(x), label: day(x).toLocaleDateString(lang, { month: 'short', day: 'numeric' }),
                aria: sold(x) ? day(x).toLocaleDateString(lang, { month: 'long', day: 'numeric' }) + ', ' + L.sold_out : null,
            }));

            const ownVenue = !!(e.venue_subdomain && e.venue_subdomain === this.subdomain);
            const acts = (e.talent || []).filter((t) => t.guest_url !== null || (e.talent || []).length > 1);
            const links = CAN.calendar && !f.locked && !f.past && !f.cancelled ? this.monthCalendarLinks(e, f.first) : null;
            const sibs = this.monthOn(date);
            const at = sibs.findIndex((x) => x.id === e.id);
            return {
                id: e.id, date, url, name: this.getEventDisplayName(e), locked: f.locked,
                src, glow: src ? (e.image_thumb_url || src) : null,
                tall: !!(e.flyer_width && e.flyer_height && e.flyer_height > e.flyer_width * 1.12),
                tile: { month: d.toLocaleDateString(lang, { month: 'short' }), day: d.getDate(), weekday: d.toLocaleDateString(lang, { weekday: 'long' }), clock },
                span: f.span, word: this.dayWord(f.first), when, pills,
                where: e.venue_name && !f.locked && !ownVenue ? { name: e.venue_name, url: e.venue_guest_url ? this.withLang(e.venue_guest_url) : null } : null,
                online: !!(e.is_online && !e.venue_name),
                faces: f.locked ? [] : acts.filter((t) => t.profile_image).slice(0, 3).map((t) => t.profile_image),
                who: f.locked || !acts.length ? '' : acts.slice(0, 3).map((t) => t.name).join(', ') + (acts.length > 3 ? ' +' + (acts.length - 3) : ''),
                desc: e.short_description && !f.locked ? e.short_description : '', descDir: e.description_dir || e.dir || 'auto',
                also, alsoMore: Math.max(0, others.length - 4), chips,
                go, details: go.plain ? null : url,
                view: !CAN.guest && e.can_edit ? url : null,
                edit: CAN.guest && e.can_edit ? this.editUrl(e) : null,
                // A curator's own calendar: an event it only lists comes off here.
                remove: e.remove_url || null,
                links, share: CAN.share && !f.draft && !f.internal && !!e.guest_url, page: this.withLang(this.monthPage(e, f.first)), menu: false, copied: false,
                step: sibs.length > 1 ? {
                    label: day(date).toLocaleDateString(lang, short) + ' · ' + say(L.n_of, { a: at + 1, b: sibs.length }),
                    prev: at > 0, next: at < sibs.length - 1,
                } : null,
            };
        },

        monthShow(el, opts) {
            opts = opts || {};
            const m = this.monthHands;
            const peek = this.$refs.monthPeekEl;
            const id = String(opts.id || el.dataset.ev), date = opts.date || el.dataset.date;
            const e = this.filteredEvents.find((x) => String(x.id) === id);
            if (!e || !peek) return;
            const was = !!m.cur;
            if (m.cur) m.cur.el.classList.remove('gk-cal-ev-on');
            m.cur = { id, date, el };
            m.pinned = !!opts.pin; m.held = false;
            if (el.dataset.ev === id) el.classList.add('gk-cal-ev-on');
            this.monthKin(e, date);
            this.monthPeek = this.monthPeekModel(e, date);
            this.$nextTick(() => {
                if (!m.cur || m.cur.el !== el || m.cur.id !== id) return;
                peek.classList.toggle('gk-peek-pinned', m.pinned);
                peek.classList.toggle('gk-peek-first', !was);
                peek.classList.remove('gk-peek-swap');
                if (was) { void peek.offsetWidth; peek.classList.add('gk-peek-swap'); }
                this.monthPlace();
                // Placing it found its event gone (a redraw under a resting pointer): nothing to show.
                if (!m.cur) return;
                peek.classList.add('gk-peek-shown');
                if (opts.focus) { const again = peek.querySelector('.gk-peek-title a'); if (again) again.focus({ preventScroll: true }); }
            });
        },

        // A picture that turns out to be a portrait flyer changes the card's height.
        monthPeekImg(ev) {
            const img = ev.target;
            if (img.naturalHeight > img.naturalWidth * 1.12) { img.parentNode.classList.add('gk-peek-media-tall'); this.monthPlace(); }
        },

        // Beside the day, never over it, and as wide as whole days so no name is cut down its
        // middle. Before the day where that many days stand there (what has been read gives
        // way, what is still to come stays in sight); after it for the first days of a week.
        monthPlace() {
            const m = this.monthHands;
            const peek = this.$refs.monthPeekEl, root = this.$refs.monthRoot;
            if (!m || !m.cur || !peek || !root) return;
            const el = m.cur.el;
            if (!el.isConnected || !el.offsetParent) return this.monthHide(true);
            const card = peek.querySelector('.gk-peek-card');
            if (!card) return;
            const cell = el.closest('.gk-cal-day') || el;
            const c = cell.getBoundingClientRect();
            const chip = el.getBoundingClientRect();
            const vw = document.documentElement.clientWidth, vh = window.innerHeight;
            const gap = 10, edge = 8;
            const colW = c.width;
            const cols = Math.min(3, Math.max(2, Math.ceil(288 / colW)));
            const W = Math.min(416, Math.max(280, Math.round(cols * colW - gap)));
            peek.style.width = W + 'px';
            peek.classList.toggle('gk-peek-compact', colW < NARROW);
            // Beside laptop-sized days the price is always under the button's words, whatever the
            // words are; on a wider card it goes under only when the two will not share a line.
            const goBtn = peek.querySelector('.gk-peek-go');
            const goPrice = goBtn && goBtn.querySelector('.gk-peek-go-price');
            if (goPrice) {
                goBtn.classList.remove('gk-peek-go-2');
                goBtn.classList.toggle('gk-peek-go-2', (W < 336 && peek.querySelectorAll('.gk-peek-actions > *').length > 1) || goPrice.offsetTop > goBtn.querySelector('.gk-peek-go-l').offsetTop + 4);
            }
            card.style.minHeight = '';
            let real = peek.offsetHeight;
            const H = real;
            // A bar over several days is docked outside the whole of it.
            const span = el.classList.contains('gk-cal-span');
            const first = Number(cell.dataset.col || 0);
            const lastCol = span ? Math.min(6, first + Number(el.dataset.cols || 1) - 1) : first;
            const rtl = this.isRtl;
            const leftX = span ? Math.min(chip.left, chip.right) : c.left;
            const rightX = span ? Math.max(chip.left, chip.right) : c.right;
            const daysLeft = rtl ? 6 - lastCol : first;
            const daysRight = rtl ? first : 6 - lastCol;
            // "Before" in reading order is the left in a left-to-right month and the right otherwise.
            const beforeIsLeft = !rtl;
            const daysBefore = beforeIsLeft ? daysLeft : daysRight, daysAfter = beforeIsLeft ? daysRight : daysLeft;
            const wantBefore = daysBefore >= cols || (daysAfter < cols && daysBefore >= daysAfter);
            let side = (wantBefore === beforeIsLeft) ? 'left' : 'right';
            let x = side === 'left' ? leftX - gap - W : rightX + gap;
            if (x < edge || x + W > vw - edge) {
                const other = side === 'left' ? rightX + gap : leftX - gap - W;
                if (other >= edge && other + W <= vw - edge) { x = other; side = side === 'left' ? 'right' : 'left'; } else { side = 'over'; x = Math.max(edge, Math.min(c.left, vw - W - edge)); }
            }
            // Kept under whatever of the page stays at the top of the window while it scrolls.
            const roof = this.monthRoof(edge);
            let y;
            if (side === 'over') {
                y = chip.bottom + 8; if (y + H > vh - edge) y = Math.max(roof, chip.top - H - 8);
            } else {
                // Its foot on the week's foot, whatever it has to say: the button stays where it
                // is while the pointer runs down a day, and the card grows up, over the weeks
                // behind. It never leaves the weeks: beside a month's first weeks, where it would
                // rise over the weekday names, it hangs from its own week's top line and grows down.
                const weeksTop = root.querySelector('.gk-cal-weeks').getBoundingClientRect().top;
                y = c.bottom - H + 2;
                if (y < weeksTop) y = Math.max(weeksTop, c.top) - 1;
                y = Math.max(roof, Math.min(y, vh - H - edge));
                if (chip.top + chip.height / 2 < y + 18) y = Math.max(roof, chip.top - 18);
                if (chip.top + chip.height / 2 > y + H - 18) y = Math.min(vh - H - edge, chip.bottom + 18 - H);
                // A top edge inside a week's row of numbers would leave half a number at each
                // corner: the card is stretched up to that week's own line.
                for (const w of root.querySelectorAll('.gk-cal-week')) {
                    const wr = w.getBoundingClientRect();
                    const head = w.querySelector('.gk-cal-dayhead');
                    const band = head ? head.getBoundingClientRect().bottom + 4 : wr.top + 32;
                    if (y > wr.top - 3 && y < band) {
                        const lift = Math.min(y - roof, y - (wr.top - 1));
                        if (lift > 0) { card.style.minHeight = Math.round(real + lift) + 'px'; y -= lift; real += lift; }
                        break;
                    }
                }
            }
            const cy = Math.max(16, Math.min(real - 28, chip.top + chip.height / 2 - y - 6));
            const media = peek.querySelector('.gk-peek-media');
            peek.classList.toggle('gk-peek-nocaret', !!media && cy < media.offsetHeight + 4);
            peek.dataset.side = side;
            peek.style.setProperty('--peek-cy', cy + 'px');
            peek.style.setProperty('--peek-ox', side === 'left' ? '100%' : '0px');
            peek.style.setProperty('--peek-oy', cy + 'px');
            peek.style.setProperty('--peek-from', side === 'left' ? '.375rem' : '-.375rem');
            peek.style.transform = 'translate3d(' + Math.round(x) + 'px,' + Math.round(y) + 'px,0)';
            m.side = side;
            // A bar that starts under the card and comes out the far side would show the tail
            // of its name: it goes without its words while the card stands on it.
            const box = { l: Math.round(x), r: Math.round(x) + W, t: y, b: y + real };
            root.querySelectorAll('.gk-cal-span').forEach((s) => {
                const r = s.getBoundingClientRect();
                const startX = rtl ? r.right - 12 : r.left + 12;
                const under = startX > box.l && startX < box.r && r.top < box.b && r.bottom > box.t;
                const out = r.left < box.l - 4 || r.right > box.r + 4;
                s.classList.toggle('gk-cal-span-veiled', under && out && s !== el);
            });
        },

        // How far down the window the page's own bar reaches: the admin's is sticky, a guest
        // page's is fixed and slides away (out of sight, its foot is above the window).
        monthRoof(edge) {
            let roof = edge;
            document.querySelectorAll('[data-month-top], .gk-headbar').forEach((bar) => {
                const stays = getComputedStyle(bar).position;
                if (stays !== 'sticky' && stays !== 'fixed') return;
                const r = bar.getBoundingClientRect();
                if (r.height && r.top <= edge && r.bottom > 0) roof = Math.max(roof, r.bottom + edge);
            });
            return roof;
        },

        // Focus given back to an event when its card closes: without opening the card again.
        monthBack(el) {
            if (!el || !el.isConnected) return;
            const m = this.monthHands;
            m.mute = el; el.focus({ preventScroll: true }); m.mute = null;
        },

        monthHide() {
            const m = this.monthHands;
            const peek = this.$refs.monthPeekEl, root = this.$refs.monthRoot;
            if (!m) return;
            clearTimeout(m.timer);
            if (!m.cur || !peek) return;
            m.cur.el.classList.remove('gk-cal-ev-on');
            this.monthKin(null);
            const back = peek.contains(document.activeElement) ? m.cur.el : null;
            m.cur = null; m.pinned = false; m.held = false;
            if (root) root.querySelectorAll('.gk-cal-span-veiled').forEach((s) => s.classList.remove('gk-cal-span-veiled'));
            peek.classList.remove('gk-peek-shown', 'gk-peek-pinned', 'gk-peek-swap');
            if (this.monthPeek) this.monthPeek.menu = false;
            this.monthBack(back);
        },

        // Hover intent: an event the pointer rests on is wanted; nothing is wanted when it leaves.
        monthWant(el, delay) {
            const m = this.monthHands;
            clearTimeout(m.timer);
            if (el && m.cur && m.cur.el === el) return;
            if (!el) { if (!m.pinned) m.timer = setTimeout(() => this.monthHide(), delay != null ? delay : CLOSE_MS); return; }
            if (m.pinned) return;
            const toward = m.cur && m.side !== 'over' && ((m.side === 'right' ? 1 : -1) * m.last.dx > Math.abs(m.last.dy) * 0.6) && Math.abs(m.last.dx) > 1.5;
            const ms = delay != null ? delay : (m.cur ? (toward ? TOWARD_MS : SWITCH_MS) : OPEN_MS);
            m.timer = setTimeout(() => this.monthShow(el), ms);
        },

        /* The card's own buttons. */
        monthPeekClose() { const m = this.monthHands; const el = m.cur && m.cur.el; this.monthHide(); this.monthBack(el); },
        monthPeekStep(dir) {
            const m = this.monthHands;
            if (!m.cur) return;
            const sibs = this.monthOn(m.cur.date);
            const nx = sibs[sibs.findIndex((x) => String(x.id) === m.cur.id) + dir];
            if (!nx) return;
            // An event under "+N more" has no line of its own: the card stays where it is.
            const el = Array.from(this.$refs.monthRoot.querySelectorAll('[data-ev="' + nx.id + '"][data-date="' + m.cur.date + '"]')).find((n) => n.offsetParent);
            this.monthShow(el || m.cur.el, { pin: true, id: nx.id, date: m.cur.date });
        },
        // A date named in the card: the card goes to it.
        monthPeekGo(date, ev) {
            const m = this.monthHands;
            if (!m.cur) return;
            const cell = this.$refs.monthRoot.querySelector('.gk-cal-day[data-date="' + date + '"]');
            const el = cell && (Array.from(cell.querySelectorAll('[data-ev="' + m.cur.id + '"]')).find((n) => n.offsetParent) || cell.querySelector('.gk-cal-more') || cell.querySelector('.gk-cal-num'));
            const byKey = ev.detail === 0;
            // Pinned as it was before the calendar menu held it: the menu's hold is not a pin.
            if (el) this.monthShow(el, { pin: (m.held ? !!m.wasPinned : m.pinned) || byKey, id: m.cur.id, date, focus: byKey });
        },
        monthPeekMenu(ev) {
            const m = this.monthHands;
            if (!this.monthPeek) return;
            this.monthPeek.menu = !this.monthPeek.menu;
            // Held while the menu is open, and as it was once it is closed: left pinned, the
            // card stayed for good and no other event's would open.
            if (this.monthPeek.menu) { if (!m.held) { m.held = true; m.wasPinned = m.pinned; } m.pinned = true; } else if (m.held) { m.held = false; m.pinned = !!m.wasPinned; }
            if (this.monthPeek.menu) this.$nextTick(() => { const a = this.$refs.monthPeekEl.querySelector('.gk-peek-menu a'); if (a) a.focus({ preventScroll: true }); });
        },
        // One of the menu's links was pressed: the menu closes, and the focus goes to its button
        // and not to nowhere (the link it was on has just been hidden).
        monthPeekPick() {
            if (!this.monthPeek || !this.monthPeek.menu) return;
            this.monthPeekMenu();
            const b = this.$refs.monthPeekEl.querySelector('[data-peek-cal]');
            if (b) b.focus({ preventScroll: true });
        },
        monthPeekShare() {
            const p = this.monthPeek;
            if (!p) return;
            if (!p.page) return;
            const url = new URL(p.page, window.location.href).href;
            const done = () => { p.copied = true; setTimeout(() => { p.copied = false; }, 1600); };
            // The Clipboard API exists only on a secure page: a selfhosted install on plain http
            // copies through a hidden field, as the list's Copy link does. "Copied" is said only
            // when something was.
            const fallback = () => {
                // Selecting the field takes the focus out of the card, which a card that is not
                // pinned answers by closing: it is held meanwhile, and the focus is given back.
                const m = this.monthHands, was = m.pinned, back = document.activeElement;
                m.pinned = true;
                const field = document.createElement('textarea');
                field.value = url;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                try { if (document.execCommand('copy')) done(); } catch (err) { /* nothing was copied, nothing is said */ }
                document.body.removeChild(field);
                if (back && back.focus) back.focus({ preventScroll: true });
                m.pinned = was;
            };
            if (navigator.share && !fineHover()) navigator.share({ title: p.name, url }).catch(() => {});
            else if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(url).then(done).catch(fallback);
            else fallback();
        },
        monthPeekLeave(ev) { if (ev.pointerType === 'mouse') this.monthWant(null); },
        monthPeekEnter() { clearTimeout(this.monthHands.timer); },
        monthPeekFocusOut(ev) {
            const m = this.monthHands, peek = this.$refs.monthPeekEl;
            if (!peek.contains(ev.relatedTarget) && !(m.cur && m.cur.el === ev.relatedTarget) && !m.pinned) this.monthWant(null, 80);
        },
        monthPeekKey(ev) {
            const m = this.monthHands, peek = this.$refs.monthPeekEl, root = this.$refs.monthRoot;
            if (ev.key !== 'Tab' || !m.cur) return;
            const f = Array.from(peek.querySelectorAll('a[href]:not([tabindex="-1"]), button:not([disabled])')).filter((n) => n.offsetParent);
            const i = f.indexOf(document.activeElement);
            if (ev.shiftKey && i <= 0) { ev.preventDefault(); m.cur.el.focus(); } else if (!ev.shiftKey && i === f.length - 1) {
                // Out of the card and on to whatever follows the event it belongs to.
                ev.preventDefault();
                const all = Array.from(root.querySelectorAll('.gk-cal-span, .gk-cal-ev, .gk-cal-more, button.gk-cal-num')).filter((n) => n.offsetParent);
                const next = all[all.indexOf(m.cur.el) + 1];
                const el = m.cur.el; this.monthHide(); (next || el).focus();
            }
        },

        /* ---- the day's panel --------------------------------------------------------------- */

        // The nearest day before or after that has anything on it, among the days the month shows.
        monthDayBeside(date, dir) {
            const days = this.monthWeeks.flatMap((w) => w.days).filter((d) => d.count).map((d) => d.date);
            const at = days.indexOf(date);
            return at === -1 ? null : (days[at + dir] || null);
        },

        // Everything the panel prints, as plain values (role/partials/month-peek).
        monthDayModel(date) {
            const lang = this.languageCode;
            const root = this.$refs.monthRoot;
            const list = this.monthOn(date);
            const rows = list.map((e) => {
                const f = this.monthFacts(e, date);
                const note = this.monthNote(e, f);
                const own = !!(e.venue_subdomain && e.venue_subdomain === this.subdomain);
                const sub = [];
                if (f.live) sub.push({ k: 'now', venue: false, cls: 'gk-cal-now', text: L.now });
                if (e.venue_name && !f.locked && !own) sub.push({ k: 'venue', venue: true, cls: '', text: e.venue_name });
                if (note) sub.push({ k: 'note', venue: false, cls: 'gk-dayp-note' + (note[0] ? ' gk-cal-note-' + note[0] : ''), text: note[1] });
                if (f.internal) sub.push({ k: 'internal', venue: false, cls: 'gk-dayp-note gk-cal-note-warn', text: L.internal });
                if (f.draft) sub.push({ k: 'draft', venue: false, cls: 'gk-dayp-note', text: L.draft });
                return {
                    key: e.id + '|' + date, id: e.id, url: e.guest_url ? this.getEventUrl(e, f.first) : null, cls: (f.past ? 'gk-dayp-row-past ' : '') + (f.cancelled ? 'gk-dayp-row-off' : ''),
                    time: f.span && f.first < date ? '…' : this.monthTime(f.start), dot: this.getEventDotColor(e),
                    name: this.getEventDisplayName(e), locked: f.locked, sub,
                    img: (!f.locked && (e.image_thumb_url || e.image_url || e.flyer_url)) || null,
                    remove: e.remove_url || null,
                };
            });
            // In short where the panel is narrow.
            const brief = root && root.clientWidth / 7 < 176;
            return {
                date, word: this.dayWord(date), rows,
                title: day(date).toLocaleDateString(lang, brief ? { weekday: 'short', month: 'short', day: 'numeric' } : { weekday: 'long', month: 'long', day: 'numeric' }),
                count: L.events + ': ' + list.length,
                prev: !!this.monthDayBeside(date, -1), next: !!this.monthDayBeside(date, 1),
                away: AWAY.filter((member) => member.dates.includes(date)).map((member) => member.name).join(', '),
                add: CAN.add ? CAN.add.replace('MONTH-DATE', date) : null,
            };
        },

        monthOpenDay(date, opener, byKey, focusStep) {
            const m = this.monthHands;
            const root = this.$refs.monthRoot, panel = this.$refs.monthDayEl;
            if (!root || !panel) return;
            this.monthHide();
            this.monthDayPanel = this.monthDayModel(date);
            const cell = root.querySelector('.gk-cal-day[data-date="' + date + '"]');
            m.day = { date, opener, cell };
            if (cell) {
                cell.classList.add('gk-cal-day-open');
                cell.querySelectorAll('[data-day-open]').forEach((b) => b.setAttribute('aria-expanded', 'true'));
            }
            this.$nextTick(() => {
                if (!m.day || m.day.date !== date) return;
                this.monthPlaceDay();
                void panel.offsetWidth;
                panel.classList.add('gk-dayp-shown');
                // The focus goes in however it was opened: the panel stands at the foot of the
                // page's markup, and a screen reader's own press is not always told from a pointer's.
                const to = focusStep ? (panel.querySelector('[data-day-step="' + focusStep + '"]:not([disabled])') || panel.querySelector('[data-day-close]')) : (panel.querySelector('.gk-dayp-row') || panel.querySelector('[data-day-close]'));
                if (to) to.focus({ preventScroll: true });
            });
        },

        // Over its own day: from that day's own line and exactly two days wide (three where days
        // are narrow), so it never ends in the middle of a neighbour. Kept inside the month.
        monthPlaceDay() {
            const m = this.monthHands;
            const root = this.$refs.monthRoot, panel = this.$refs.monthDayEl;
            if (!m || !m.day || !root || !panel) return;
            if (!m.day.cell || !m.day.cell.isConnected || !m.day.cell.offsetParent) return this.monthCloseDay(true);
            const c = m.day.cell.getBoundingClientRect();
            const grid = root.getBoundingClientRect();
            const vw = document.documentElement.clientWidth, vh = window.innerHeight, edge = 12;
            const cols = c.width < NARROW ? 3 : 2;
            const W = Math.min(Math.round(cols * c.width), vw - 2 * edge);
            panel.style.width = W + 'px';
            const H = panel.offsetHeight;
            let x = this.isRtl ? c.right - W : c.left;
            x = Math.max(grid.left, Math.min(x, grid.right - W));
            x = Math.max(edge, Math.min(x, vw - W - edge));
            let y = c.top;
            if (H <= grid.height) y = Math.max(grid.top, Math.min(y, grid.bottom - H));
            y = Math.max(this.monthRoof(edge), Math.min(y, vh - H - edge));
            panel.style.setProperty('--dayp-ox', Math.round((this.isRtl ? c.right - 20 : c.left + 20) - x) + 'px');
            panel.style.setProperty('--dayp-oy', Math.round(c.top + 16 - y) + 'px');
            panel.style.transform = 'translate3d(' + Math.round(x) + 'px,' + Math.round(y) + 'px,0)';
        },

        monthCloseDay(quiet) {
            const m = this.monthHands, panel = this.$refs.monthDayEl;
            if (!m || !m.day) return;
            const o = m.day; m.day = null;
            if (panel) panel.classList.remove('gk-dayp-shown');
            if (o.cell) {
                o.cell.classList.remove('gk-cal-day-open');
                o.cell.querySelectorAll('[data-day-open]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
            }
            if (!quiet && o.opener && o.opener.isConnected && panel && panel.contains(document.activeElement)) o.opener.focus({ preventScroll: true });
        },

        monthDayStep(dir) {
            const m = this.monthHands;
            if (!m.day) return;
            const to = this.monthDayBeside(m.day.date, dir);
            const opener = m.day.opener;
            if (to) { this.monthCloseDay(true); this.monthOpenDay(to, opener, false, String(dir)); }
        },
        monthDayKey(ev) {
            if (ev.key === 'Tab') {
                // Past either end of the panel it closes, and the focus is back on what opened
                // it: left open, it stood over the month with the focus somewhere behind it.
                const stops = Array.from(this.$refs.monthDayEl.querySelectorAll('a[href], button:not([disabled])')).filter((n) => n.offsetParent);
                const at = stops.indexOf(document.activeElement);
                if (ev.shiftKey ? at <= 0 : at === stops.length - 1) { ev.preventDefault(); this.monthCloseDay(); }
                return;
            }
            const rows = Array.from(this.$refs.monthDayEl.querySelectorAll('.gk-dayp-row'));
            const i = rows.indexOf(document.activeElement);
            if (ev.key === 'ArrowDown' && rows[i + 1]) { ev.preventDefault(); rows[i + 1].focus(); }
            if (ev.key === 'ArrowUp' && rows[i - 1]) { ev.preventDefault(); rows[i - 1].focus(); }
        },

        /* ---- hands: what the month itself hears -------------------------------------------- */

        // One of the month's own words, for a binding that picks between two.
        monthL(key) { return L[key]; },
        monthChipOf(n) { return n && n.closest ? n.closest('.gk-cal-ev, .gk-cal-span') : null; },
        monthStops(cell) { return Array.from(cell.querySelectorAll('.gk-cal-span, .gk-cal-ev, .gk-cal-more')).filter((n) => n.offsetParent); },

        monthOver(ev) {
            if (ev.pointerType !== 'mouse') return;
            const el = this.monthChipOf(ev.target);
            if (el && !(ev.relatedTarget && el.contains(ev.relatedTarget))) this.monthWant(el);
        },
        monthOut(ev) {
            if (ev.pointerType !== 'mouse') return;
            const el = this.monthChipOf(ev.target);
            if (el && !(ev.relatedTarget && el.contains(ev.relatedTarget)) && !this.monthChipOf(ev.relatedTarget)) this.monthWant(null);
        },
        // The keyboard sees what the pointer sees: focus opens the card at once.
        monthFocusIn(ev) {
            const m = this.monthHands;
            const el = this.monthChipOf(ev.target);
            if (el && el !== m.mute && el.matches(':focus-visible')) { clearTimeout(m.timer); this.monthShow(el); }
        },
        monthFocusOut(ev) {
            const m = this.monthHands, peek = this.$refs.monthPeekEl;
            if (this.monthChipOf(ev.target) && !(peek && peek.contains(ev.relatedTarget)) && !this.monthChipOf(ev.relatedTarget) && !m.pinned) this.monthWant(null, 80);
        },
        monthClick(ev) {
            const m = this.monthHands;
            const open = ev.target.closest('[data-day-open]');
            if (open) {
                ev.preventDefault();
                const same = m.day && m.day.date === open.dataset.dayOpen;
                this.monthCloseDay(true);
                if (!same) this.monthOpenDay(open.dataset.dayOpen, open, ev.detail === 0);
                return;
            }
            const el = this.monthChipOf(ev.target);
            if (!el) return;
            // A finger has no hover: the first tap shows the card, the card's own button goes on.
            if ((m.pointer === 'touch' || m.pointer === 'pen' || !fineHover()) && !(m.cur && m.cur.el === el)) {
                ev.preventDefault(); clearTimeout(m.timer); this.monthShow(el, { pin: true });
                return;
            }
            // Into the event: one of the guest pages' daily counts, as a press on a row of the list is.
            this.countListTap();
            // On the organizer's own site (an embed with events=onsite), the event opens there.
            if (this.embedOnsite) {
                const e = this.filteredEvents.find((x) => String(x.id) === String(el.dataset.ev));
                if (this.embedOpenEvent(el.getAttribute('href'), e ? e.name : '', ev)) {
                    this.embedOpener = el;
                    this.monthHide();
                }
            }
        },
        // A link in the card or the day's panel to the event itself, on the organizer's own site
        // (embedOnsite): the event opens there, and focus comes back to the event in the month.
        monthEmbedFollow(ev, id) {
            if (!this.embedOnsite || !ev || !ev.currentTarget) return;
            const m = this.monthHands;
            const back = (m && m.cur && m.cur.el) || (m && m.day && m.day.opener) || null;
            const e = this.filteredEvents.find((x) => String(x.id) === String(id));
            if (this.embedOpenEvent(ev.currentTarget.getAttribute('href'), e ? e.name : '', ev)) {
                if (back && back.isConnected) this.embedOpener = back;
                this.monthHide();
                this.monthCloseDay(true);
            }
        },
        monthKey(ev) {
            const m = this.monthHands, root = this.$refs.monthRoot, peek = this.$refs.monthPeekEl;
            // From anywhere in the month, an empty month's own button included: that is where
            // the focus is left when a month with nothing on it arrives.
            if (ev.key === 'PageDown' || ev.key === 'PageUp') { ev.preventDefault(); this.monthTurn(ev.key === 'PageDown' ? 1 : -1); return; }
            const el = ev.target.closest('.gk-cal-span, .gk-cal-ev, .gk-cal-more, .gk-cal-num');
            if (!el) return;
            const cell = el.closest('.gk-cal-day');
            if (ev.key === 'Tab' && !ev.shiftKey && m.cur && m.cur.el === el) {
                const first = peek && peek.querySelector('.gk-peek-title a');
                if (first) { ev.preventDefault(); m.pinned = false; first.focus({ preventScroll: true }); }
                return;
            }
            const move = { ArrowDown: [0, 1], ArrowUp: [0, -1], ArrowRight: [this.isRtl ? -1 : 1, 0], ArrowLeft: [this.isRtl ? 1 : -1, 0] }[ev.key];
            if (!move) return;
            const cells = Array.from(root.querySelectorAll('.gk-cal-day'));
            const ci = cells.indexOf(cell);
            const stops = this.monthStops(cell);
            const si = stops.indexOf(el);
            let target = null;
            if (move[1]) {
                if (si < 0 && move[1] > 0 && stops.length) target = stops[0];
                else if (si >= 0 && stops[si + move[1]]) target = stops[si + move[1]];
                else {
                    // The same weekday above or below, past any day with nothing on it.
                    for (let i = ci + move[1] * 7; i >= 0 && i < cells.length; i += move[1] * 7) {
                        const s = this.monthStops(cells[i]);
                        if (s.length) { target = move[1] > 0 ? s[0] : s[s.length - 1]; break; }
                    }
                }
            } else {
                for (let i = ci + move[0]; i >= 0 && i < cells.length; i += move[0]) {
                    const s = this.monthStops(cells[i]);
                    if (s.length) { target = s[Math.min(Math.max(si, 0), s.length - 1)]; break; }
                }
            }
            if (target && target.focus) { ev.preventDefault(); target.focus(); }
        },
        // Straight to the month a date is in (an empty month's way to the next event).
        monthGoTo(date) {
            this.monthHands.refocus = true;
            const [y, mo] = date.split('-').map(Number);
            this.pageMonth = mo === 1 ? 12 : mo - 1;
            this.pageYear = mo === 1 ? y - 1 : y;
            this.navigateMonth(1);
        },
        // The month before or after. A guest's page changes month in place; the admin's pages
        // do it by their own two links, so those are followed.
        monthTurn(dir) {
            // The key that turned the month came from inside it, and what held the focus is
            // about to go: the new month is given it back once it is drawn (monthFit()).
            this.monthHands.refocus = true;
            if (CAN.guest) return this.navigateMonth(dir);
            const link = document.querySelector('#month-nav-controls a:' + (dir > 0 ? 'last-of-type' : 'first-of-type'));
            if (link) link.click();
        },
    },

    watch: {
        // The month was drawn again (another month, a filter, the minute turning): fit it again.
        // A card or a panel whose day is gone closes itself in the placing that follows.
        // Fitted once everything of that draw is in the page, the names v-clamp prints included.
        monthWeeks: { handler() { this.$nextTick(() => this.monthFit()); }, flush: 'post' },
        // Which way the month turned, for the side its weeks come in from.
        monthYearDatetime(now, was) { this.monthCame = now > was ? 'gk-cal-weeks-next' : 'gk-cal-weeks-prev'; },
        // A month that is on its way has no days to stand beside: the card and the panel close.
        isLoadingEvents(now) { if (now) { this.monthHide(); this.monthCloseDay(true); } },
    },

    created() {
        // What the hands hold between events. Not reactive: none of it is printed.
        this.monthHands = { cur: null, pinned: false, timer: 0, side: '', last: { x: 0, y: 0, dx: 0, dy: 0 }, pointer: 'mouse', mute: null, day: null, off: [] };
    },

    mounted() {
        const m = this.monthHands, root = this.$refs.monthRoot;
        if (!root) return;
        const on = (target, type, fn, opt) => { target.addEventListener(type, fn, opt); m.off.push(() => target.removeEventListener(type, fn, opt)); };
        on(document, 'pointerdown', (ev) => {
            m.pointer = ev.pointerType || 'mouse';
            const peek = this.$refs.monthPeekEl, panel = this.$refs.monthDayEl;
            if (m.cur && !(peek && peek.contains(ev.target)) && !this.monthChipOf(ev.target)) this.monthHide();
            if (m.day && !(panel && panel.contains(ev.target)) && !(peek && peek.contains(ev.target)) && !ev.target.closest('[data-day-open]')) this.monthCloseDay(true);
        }, true);
        on(document, 'pointermove', (ev) => { m.last = { x: ev.clientX, y: ev.clientY, dx: ev.clientX - m.last.x, dy: ev.clientY - m.last.y }; }, { passive: true });
        on(document, 'keydown', (ev) => {
            if (ev.key !== 'Escape') return;
            if (this.monthPeek && this.monthPeek.menu) {
                this.monthPeekMenu();
                const b = this.$refs.monthPeekEl.querySelector('[data-peek-cal]'); if (b) b.focus();
                return;
            }
            if (m.cur) { this.monthHide(); return; }
            if (m.day) this.monthCloseDay();
        });
        let raf = 0;
        const again = () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(() => { this.monthPlace(); this.monthPlaceDay(); }); };
        on(window, 'scroll', again, { passive: true, capture: true });
        on(window, 'resize', again);
        // A name that fits at one width may not at another, and a month that was out of sight
        // (the list was showing, the events were loading) has a width only once it is shown.
        if (window.ResizeObserver) {
            let seen = 0, fit = 0;
            const ro = new ResizeObserver(() => {
                const w = root.clientWidth;
                if (w === seen) return;
                seen = w;
                cancelAnimationFrame(fit);
                fit = requestAnimationFrame(() => this.monthFit());
            });
            ro.observe(root);
            m.off.push(() => ro.disconnect());
        }
        const tick = setInterval(() => { this.monthTick++; }, 60000);
        m.off.push(() => clearInterval(tick));
        this.$nextTick(() => this.monthFit());
    },

    beforeUnmount() {
        (this.monthHands.off || []).forEach((off) => off());
    },
};
})();

// A name is put on the page as text, and never again unless it changes: monthFit() shortens
// what is on the page, and a redraw for any other reason must leave that alone.
window.monthClamp = {
    // Before the element is put in, and before it is updated: a watcher that waits for the
    // draw (`flush: 'post'`) runs AHEAD of a directive's mounted and updated hooks of the same
    // draw, so with those the month was fitted around names that were not there yet.
    beforeMount(el, binding) {
        el.textContent = binding.value == null ? '' : String(binding.value);
        el.dataset.full = el.textContent;
    },
    beforeUpdate(el, binding) {
        if (binding.value === binding.oldValue) return;
        el.textContent = binding.value == null ? '' : String(binding.value);
        el.dataset.full = el.textContent;
        delete el.dataset.shown;
    },
};

// The calendar's Vue app: the list, the month (with window.monthMixin and window.monthClamp above),
// the filters, the events it fetches, and window.calendarVueApp, which other code drives.
if (typeof Vue !== 'undefined') {
const { createApp } = Vue;

// Event animations: the entries of the event lists (the wide list's cards, a phone's rows, the
// rows under a phone's month; on the admin and the dashboard, the mobile list and agenda)
// animate in as they scroll into view, styled by resources/css/list-reveal.css. The CSS only hides
// a card under a root that carries data-list-anim, which Vue binds from activeListAnimation, so a
// script that never runs leaves every card visible. The reveal state lives in data-list-revealed
// (an attribute, not a class, so Vue's class patching can never wipe it):
//   "in"      - playing (transitions and keyframes run, staggered by --reveal-delay)
//   "instant" - shown with no motion (a card the visitor has already scrolled past)
//   "done"    - settled: no transform, filter or pseudo-element is left on the card
const listRevealMotionOk = (() => {
    try {
        const nav = performance.getEntriesByType('navigation')[0];
        return 'IntersectionObserver' in window
            && !window.matchMedia('(prefers-reduced-motion: reduce)').matches
            // The accessibility widget's own switch. Its class lands on <html> only once the
            // widget's module runs, after this script, so read what it persisted instead.
            && localStorage.getItem('es_a11y_reduce_motion') !== '1'
            // Coming back from an event page, the list should already be there.
            && !(nav && nav.type === 'back_forward');
    } catch (e) {
        return false;
    }
})();

const listReveal = (() => {
    // Keys of cards that have already revealed, so a card Vue re-creates (a filter change, a
    // refetch) settles straight away instead of replaying or flashing.
    const revealedKeys = new Set();
    const pending = new Set();
    let observer = null;
    let dealCounter = 0;
    let firstBatch = true;

    const keyFor = (binding) => (binding.arg || '') + ':' + binding.value;
    const isRendered = (el) => el.offsetWidth > 0 || el.offsetHeight > 0 || el.getClientRects().length > 0;

    // The wave inside a card: each row of the text column gets an offset from a decelerating
    // table (rows start in quick succession and ease into the last ones), each badge tile its
    // row's offset + 40ms, and each talent avatar its row's + 80ms, 40ms apart. The CSS turns
    // --lr-t into a delay on the element itself. Empty rows (an action row with nothing in it)
    // are skipped rather than holding a slot. ListAnimationPicker.vue keeps a copy of this.
    const ROW_OFFSETS = [0, 50, 95, 135, 170, 200, 225, 245];

    function stampOffsets(card) {
        const stamped = [];
        const stamp = (node, ms) => {
            node.style.setProperty('--lr-t', ms + 'ms');
            stamped.push(node);
        };
        card.querySelectorAll('[data-reveal-body]').forEach(body => {
            let i = 0;
            Array.from(body.children).forEach(row => {
                if (!row.children.length && !row.textContent.trim()) return;
                const t = ROW_OFFSETS[Math.min(i++, ROW_OFFSETS.length - 1)];
                stamp(row, t);
                row.querySelectorAll('[data-reveal-date], [data-reveal-tile]').forEach(tile => stamp(tile, t + 40));
                row.querySelectorAll('[data-reveal-pop]').forEach(pop => {
                    Array.from(pop.children).forEach((child, j) => stamp(child, t + 80 + Math.min(j, 4) * 40));
                });
            });
        });
        return stamped;
    }

    function settle(el, state, delay) {
        pending.delete(el);
        if (observer) observer.unobserve(el);
        if (el._listRevealKey) revealedKeys.add(el._listRevealKey);
        if (state === 'instant') {
            el.setAttribute('data-list-revealed', 'instant');
            return;
        }
        // Written in the same frame as "in": no hidden-state rule reads them, so no reflow.
        const stamped = stampOffsets(el);
        el.style.setProperty('--reveal-delay', delay + 'ms');
        el.setAttribute('data-list-revealed', 'in');
        setTimeout(() => {
            el.setAttribute('data-list-revealed', 'done');
            el.style.removeProperty('--reveal-delay');
            stamped.forEach(node => node.style.removeProperty('--lr-t'));
        }, delay + 1500);
    }

    // A lazy flyer that has not arrived yet would make the card animate in empty and the poster
    // pop in afterwards. Give it a moment (never more than 350ms) before playing the batch.
    function whenImagesReady(els) {
        const waits = [];
        els.forEach(el => el.querySelectorAll('[data-reveal-media] img').forEach(img => {
            if (!img.complete) {
                waits.push(new Promise(resolve => {
                    img.addEventListener('load', resolve, { once: true });
                    img.addEventListener('error', resolve, { once: true });
                }));
            }
        }));
        if (!waits.length) return Promise.resolve();
        return Promise.race([Promise.all(waits), new Promise(resolve => setTimeout(resolve, 350))]);
    }

    function onIntersect(entries) {
        const batch = [];
        entries.forEach(entry => {
            if (!entry.isIntersecting || !pending.has(entry.target)) return;
            if (entry.boundingClientRect.top < 0) {
                settle(entry.target, 'instant');
            } else {
                batch.push(entry.target);
            }
        });

        // Anything still waiting ABOVE the viewport was jumped past (End, find-in-page, a restored
        // scroll). Show it as-is: animating it later, from the wrong direction, looks broken.
        // Only the list on screen is scanned (the others are display:none, or not in the page),
        // and every position is read before anything is written, so a long jump costs one layout.
        const rootShown = new Map();
        const passed = [...pending].filter(el => {
            const root = el._lrRoot;
            if (!rootShown.has(root)) rootShown.set(root, !!root && root.getClientRects().length > 0);
            return rootShown.get(root) && isRendered(el) && el.getBoundingClientRect().bottom <= 0;
        });
        passed.forEach(el => settle(el, 'instant'));

        if (!batch.length) return;
        batch.sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING) ? -1 : 1);

        // Slide sends a card's text and image in from their own outer edges, and which side the
        // image is on differs between the lists. Measure every card first, then write, then
        // flush styles once, so the hidden state the transition starts from is already correct.
        // offsetLeft, not getBoundingClientRect(): the hidden state has already shifted the text
        // column, and a wrong guess makes the two columns overlap so neither test could pass.
        const sides = batch.map(el => {
            const body = el.querySelector('[data-reveal-body]');
            const media = el.querySelector('[data-reveal-media]');
            if (!body || !media || body.offsetParent !== media.offsetParent) return null;
            const bl = body.offsetLeft;
            const ml = media.offsetLeft;
            if (ml >= bl + body.offsetWidth - 1) return '1';
            if (ml + media.offsetWidth <= bl + 1) return '-1';
            return null;
        });
        batch.forEach((el, i) => {
            if (sides[i]) el.style.setProperty('--lr-side', sides[i]);
        });
        void batch[0].offsetWidth;

        // The first batch is the entrance someone opening a shared link sees, so it gets a
        // deliberate cascade. Later batches stay quick so fast scrolling never shows blank cards.
        const entrance = firstBatch;
        firstBatch = false;
        const delays = batch.map((el, i) => entrance
            ? 80 + Math.min(i, 5) * 90
            : (batch.length > 4 ? 0 : i * 70));

        whenImagesReady(batch).then(() => {
            batch.forEach((el, i) => {
                if (pending.has(el)) settle(el, 'in', delays[i]);
            });
        });
    }

    return {
        created(el, binding) {
            el.setAttribute('data-list-reveal', '');
            el._listRevealKey = keyFor(binding);
            // Deal tilts alternate cards opposite ways. A running counter rather than
            // :nth-child, which restarts at every date and counts the date header.
            el.style.setProperty('--deal-dir', (dealCounter++ % 2) ? '1' : '-1');
            if (revealedKeys.has(el._listRevealKey)) {
                el.setAttribute('data-list-revealed', 'done');
            }
        },
        mounted(el) {
            el._lrRoot = el.closest('[data-list-anim]');
            if (el.hasAttribute('data-list-revealed') || !el._lrRoot) return;
            if (!observer) {
                // Threshold 0 with a bottom inset rather than a ratio threshold: a card taller
                // than the viewport could never reach a ratio, and would stay hidden.
                observer = new IntersectionObserver(onIntersect, { threshold: 0, rootMargin: '0px 0px -8% 0px' });
            }
            pending.add(el);
            observer.observe(el);
        },
        unmounted(el) {
            pending.delete(el);
            if (observer) observer.unobserve(el);
        },
    };
})();

const calendarApp = createApp({
    // The month, its card and its day's panel: role/partials/month-script.
    mixins: [window.monthMixin],
    data() {
        return {
            selectedGroup: ScheduleCalendarConfig.selectedGroup,
            // JSON-encoded, not echoed inside quotes: HTML escaping leaves a backslash alone, so a
            // shared ?category=%5C would close the string early and take the whole calendar down.
            selectedCategory: ScheduleCalendarConfig.selectedCategory,
            allEvents: ScheduleCalendarConfig.allEvents,
            eventsMap: ScheduleCalendarConfig.eventsMap,
            eventIdsInViewedMonth: [],
            groups: ScheduleCalendarConfig.groups,
            categories: ScheduleCalendarConfig.categories,
            startOfMonth: ScheduleCalendarConfig.startOfMonth,
            endOfMonth: ScheduleCalendarConfig.endOfMonth,
            use24Hour: ScheduleCalendarConfig.use24Hour,
            hidePastEvents: ScheduleCalendarConfig.hidePastEvents,
            // How many upcoming rows the list draws. It was a fixed 200 with nothing after it;
            // "Show more" raises it (role/partials/list-more).
            // A guest's list draws its first screens and then grows by itself as the visitor nears
            // the end (growListRows(), up to listAutoUntil), after which "Show more" is what it
            // always was. It drew 200 occurrences at once, which on a weekly schedule was 431 rows
            // and 11,000 elements built before the first one could be seen: 0.6s on a laptop with
            // a slowed CPU and twice that on a phone, almost all of it below the fold.
            listRowLimit: ScheduleCalendarConfig.listRowLimit,
            listAutoUntil: ScheduleCalendarConfig.listAutoUntil,
            // The past rows under them, newest first, the same way: they were every past
            // occurrence of the last 90 days at once (231 of the 431 rows above), and grow from
            // their own sentinel at the end of the list (growPastRows()).
            pastRowLimit: ScheduleCalendarConfig.pastRowLimit,
            // The past rows of a guest list are folded under their divider until it is pressed
            // (pastFolded()).
            pastOpen: false,
            // The server's row cap cut the payload: later events exist that the page does not hold.
            listTruncated: false,
            // The last load failed. Every empty state is behind this: "No scheduled events" is a
            // statement about the schedule, and used to be what a dropped connection produced.
            loadFailed: false,
            pastLoadFailed: false,
            subdomain: ScheduleCalendarConfig.subdomain,
            guestBasePath: ScheduleCalendarConfig.guestBasePath,
            guestOwnPath: ScheduleCalendarConfig.guestOwnPath,
            filterShareGroupBaseUrl: ScheduleCalendarConfig.filterShareGroupBaseUrl,
            route: ScheduleCalendarConfig.route,
            tab: ScheduleCalendarConfig.tab,
            embed: ScheduleCalendarConfig.embed,
            /* The Embed dialog's "Show it on your website" (?events=onsite, App\Support\
                 EmbedEventView): a plain click on an event shows it on the organizer's own page,
                 in embed.js's overlay when the page has it and in this frame when it does not.
                 Without it an embed opens the event's page in a new tab, as it always has. */
            embedOnsite: ScheduleCalendarConfig.embedOnsite,
            embedOpener: null,
            embedLabels: { close: ScheduleCalendarConfig.t.close, dialog: ScheduleCalendarConfig.t.event_details },
            embedDark: ScheduleCalendarConfig.embedDark,
            // The layout ?layout= asked for, or null. Read from the helper rather than $role
            // because this partial also renders on the home route, which has none. It is the
            // requested value, not currentView, so a link from here to an event carries what
            // the address asked for, and the event's way back returns to that view.
            layoutFromUrl: ScheduleCalendarConfig.layoutFromUrl,
            directRegistration: ScheduleCalendarConfig.directRegistration,
            /* The dashboard is the person's own page, as the admin's are: its direction and its
                 language are theirs. Left to the schedule's (there is none there), the month was
                 forced left to right and wrote its dates in English for every other language. */
            isRtl: ScheduleCalendarConfig.isRtl,
            durationLabels: {
                h: ScheduleCalendarConfig.t.duration_hour_short,
                d: ScheduleCalendarConfig.t.duration_day_short,
                m: ScheduleCalendarConfig.t.duration_minute_short,
            },
            /* Also the language forwarded to the guest calendar endpoints, so their payload can no
                 longer disagree with the server-rendered chrome around it. */
            languageCode: ScheduleCalendarConfig.languageCode,
            /* The language a link to an event (or a venue) carries as ?lang=, set while this page
                 shows its translation. An embed opens events in a new tab, where no session from a
                 cross-site iframe follows, so without it every event opened in the authored
                 language. Empty on the authored language, whose links stay clean. */
            carryLang: ScheduleCalendarConfig.carryLang,
            backFrom: ScheduleCalendarConfig.backFrom || '',
            /* The zone the past-event filters resolve "today" in. Must be the same one $today
                 above uses: these compare against occurrenceDate, which is the SCHEDULE's calendar
                 date, so a viewer-anchored today hides an event that is still running. */
            userTimezone: ScheduleCalendarConfig.userTimezone,
            dayWords: { today: ScheduleCalendarConfig.t.today, tomorrow: ScheduleCalendarConfig.t.tomorrow },
            /* How many on a day, in each language's own plural (messages.day_event_count): "5 событий", never "5 События". */
            dayEventCounts: ScheduleCalendarConfig.dayEventCounts,
            leadFilterKeyAtLoad: null,
            // The phone's month: the day that was picked (the month is folded to a line while
            // one is), and whether the days of this month that are over are shown.
            phoneDay: '',
            phoneShowPast: false,
            // A guest page's month on a phone (not the embed, which keeps the agenda there).
            phoneMonth: ScheduleCalendarConfig.phoneMonth,
            // How many of the month's events an embed lists under its narrow month (phoneGroups()).
            embedMonthRows: EMBED_MONTH_ROWS,
            // What the list was left as, when this page is come back to (see the watcher).
            listToRestore: null,
            showFiltersDrawer: false,
            showDesktopFiltersModal: false,
            showOnlineOnly: false,
            selectedVenue: '',
            // The City filter (role/partials/filter-city): a city's key (venue_city_key), from
            // ?city= on arrival. The spelling the address gave labels it until an event does.
            selectedCity: ScheduleCalendarConfig.selectedCity || '',
            initialCityLabel: ScheduleCalendarConfig.initialCityLabel || '',
            // A schedule whose list is too long to load whole sends every city it has (`cities`)
            // and is asked again for one city's events when one is chosen (fetchFilterParams()).
            serverCities: null,
            loadedCity: '',
            // Each events request is numbered, so the reply to one overtaken by another is dropped.
            loadSeq: 0,
            showFreeOnly: false,
            // The list's date filter (filter-when partial): the first and last day shown, as
            // the schedule's own Y-m-d, and which button chose them ('' for none).
            dateFrom: '',
            dateTo: '',
            datePreset: '',
            // The month "Choose dates" shows (Y-m), which "All of <month>" stands for.
            pickerMonth: '',
            // The month a guest list was loaded from instead of this one ('' for this one): a
            // range that starts after the last event of a list cut at its limit (wantedListAnchor()).
            listAnchor: '',
            // Which section of the filter panel a pill above the list opened it on.
            filterFocusSection: '',
            currentView: ScheduleCalendarConfig.currentView,
            pastEvents: ScheduleCalendarConfig.pastEvents,
            hasMorePastEvents: ScheduleCalendarConfig.hasMorePastEvents,
            loadingPastEvents: false,
            showPastEvents: false,
            isAuthenticated: ScheduleCalendarConfig.isAuthenticated,
            // A signed-out visitor submitting fan content has to supply a name, an email and
            // (on hosted) a Turnstile challenge. Those live on the event page, whose forms are
            // in the DOM from the start; the ones here are v-if'd in on demand, which Turnstile
            // cannot auto-render into. So send guests to the event page instead of opening a
            // form that could never pass validation.
            fanContentGuestRedirect: ScheduleCalendarConfig.fanContentGuestRedirect,
            openVideoForm: {},
            playingVideo: null,
            openCommentForm: {},
            openPhotoForm: {},
            accentColor: ScheduleCalendarConfig.accentColor,
            // 'none' also whenever the visitor asks for less motion, on the device or with the
            // accessibility widget (listRevealMotionOk). The CSS forces cards visible either way.
            activeListAnimation: listRevealMotionOk ? ScheduleCalendarConfig.listAnimation : 'none',
            votingPoll: {},
            pollAnimating: {},
            isLoadingEvents: ScheduleCalendarConfig.isLoadingEvents,
            uniqueCategoryIds: ScheduleCalendarConfig.uniqueCategoryIds,
            filterCustomFields: ScheduleCalendarConfig.filterCustomFields,
            searchableCustomFields: ScheduleCalendarConfig.searchableCustomFields,
            // Normalized keys (normKey()); the raw spellings they came from label an option that
            // no event in scope uses, so a shared link to an empty room still reads "Room A".
            selectedCustomFields: ScheduleCalendarConfig.selectedCustomFields,
            initialCustomFilterLabels: ScheduleCalendarConfig.initialCustomFilterLabels,
            searchInput: '',
            searchQuery: '',
            searchDebounceTimer: null,
            // Below md there is no month grid: a guest page shows cards or rows by it, and the
            // calendar layout is a small month there (the flat agenda on the admin, the
            // dashboard and in an embed; see filterScopeIsMonth). Kept live by a matchMedia
            // listener in mounted().
            isNarrow: !!(window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches),
            restoringFiltersFromUrl: false,
            filterShareBaseUrl: ScheduleCalendarConfig.filterShareBaseUrl,
            filterParamMaxLength: ScheduleCalendarConfig.filterParamMaxLength,
            filterChipLabels: ScheduleCalendarConfig.filterChipLabels,
            dateLabels: ScheduleCalendarConfig.dateLabels || {},
            weekendDays: ScheduleCalendarConfig.weekendDays || [5, 6, 0],
            eventsLabel: ScheduleCalendarConfig.eventsLabel,
            linkCopied: false,
            linkCopiedTimer: null,
            filterPanelOpener: null,
            // One column in the dialog, for a schedule with next to nothing to filter by.
            filterPanelFew: false,
            pageMonth: ScheduleCalendarConfig.pageMonth,
            pageYear: ScheduleCalendarConfig.pageYear,
            listDataLoaded: false,
            firstDayOfWeek: ScheduleCalendarConfig.firstDayOfWeek,
            todayDate: ScheduleCalendarConfig.todayDate
        }
    },
    computed: {
        calendarDays() {
            const year = this.pageYear;
            const month = this.pageMonth;
            const firstDay = this.firstDayOfWeek;
            const lastDay = (firstDay + 6) % 7;

            // First day of the month
            const firstOfMonth = new Date(year, month - 1, 1);
            // Last day of the month
            const lastOfMonth = new Date(year, month, 0);

            // Start of calendar grid: go back to the start of the week containing the 1st
            const start = new Date(firstOfMonth);
            while (start.getDay() !== firstDay) {
                start.setDate(start.getDate() - 1);
            }

            // End of calendar grid: go forward to the end of the week containing the last day
            const end = new Date(lastOfMonth);
            while (end.getDay() !== lastDay) {
                end.setDate(end.getDate() + 1);
            }

            const days = [];
            const current = new Date(start);
            while (current <= end) {
                const y = current.getFullYear();
                const m = String(current.getMonth() + 1).padStart(2, '0');
                const d = String(current.getDate()).padStart(2, '0');
                const dateStr = `${y}-${m}-${d}`;
                days.push({
                    date: dateStr,
                    day: current.getDate(),
                    isCurrentMonth: current.getMonth() + 1 === month && current.getFullYear() === year,
                    isToday: dateStr === this.todayDate
                });
                current.setDate(current.getDate() + 1);
            }
            return days;
        },
        monthYearLabel() {
            const date = new Date(this.pageYear, this.pageMonth - 1, 1);
            return date.toLocaleDateString(this.languageCode, { month: 'long', year: 'numeric' });
        },
        monthYearDatetime() {
            return String(this.pageYear).padStart(4, '0') + '-' + String(this.pageMonth).padStart(2, '0');
        },
        hasDesktopFilters() {
            return this.groups.length > 1 || this.availableCategories.length > 1 || this.hasOnlineEvents || this.uniqueVenues.length > 1 || this.cityFilterShown || this.hasFreeEvents || this.filterCustomFields.length > 0;
        },
        dynamicFilterCount() {
            let count = 0;
            if (this.groups.length > 1) count++;
            if (this.availableCategories.length > 1) count++;
            if (this.hasOnlineEvents) count++;
            if (this.uniqueVenues.length > 1) count++;
            if (this.cityFilterShown) count++;
            if (this.hasFreeEvents) count++;
            this.filterCustomFields.forEach(field => {
                if ((this.availableCustomFieldOptions[field.key] || []).length > 1) count++;
            });
            return count;
        },
        activeFilterCount() {
            let count = 0;
            if (this.selectedGroup) count++;
            if (this.selectedCategory) count++;
            if (this.showOnlineOnly) count++;
            if (this.selectedVenue) count++;
            if (this.selectedCity) count++;
            if (this.showFreeOnly) count++;
            Object.values(this.selectedCustomFields).forEach(v => { if (v) count++; });
            if (this.isSearching) count++;
            if (this.dateFilterOn) count++;
            return count;
        },
        // A date filter is the list's: the month is already laid out by date. Offered on a
        // guest page (a customer asked for one, 2026-12, with a single day as its narrowest).
        dateFilterOffered() {
            return this.route === 'guest' && this.currentView === 'list';
        },
        dateFilterOn() {
            return this.dateFilterOffered && !!this.dateFrom;
        },
        datePresets() {
            const L = this.dateLabels || {};
            return [
                { id: '', label: L.any_time },
                { id: 'today', label: L.today },
                { id: 'tomorrow', label: L.tomorrow },
                { id: 'weekend', label: L.this_weekend },
                { id: 'week', label: L.next_7_days },
                { id: 'month', label: L.this_month },
                { id: 'pick', label: L.choose_dates },
            ];
        },
        // Everything the visitor can choose that changes which events the list shows.
        leadFilterKey() {
            return [this.selectedGroup, this.selectedCategory, this.showOnlineOnly, this.selectedVenue, this.selectedCity, this.showFreeOnly,
                this.isSearching, JSON.stringify(this.selectedCustomFields), this.dateFilterOn ? this.dateFrom + '..' + this.dateTo : ''].join('|');
        },
        // The filters that narrow the page the visitor is on. A sub-schedule is left out: it is
        // the page itself (/schedule/kids), so on its own it gets no chips row and keeps the
        // plain "No scheduled events" message. The hero badge still counts it, as before.
        narrowingFilterCount() {
            return this.activeFilterCount - (this.selectedGroup ? 1 : 0);
        },
        selectedGroupObj() {
            if (!this.selectedGroup) return null;
            return this.groups.find(g => g.slug === this.selectedGroup) || null;
        },
        selectedGroupName() {
            if (!this.selectedGroup) return '';
            const group = this.groups.find(g => g.slug === this.selectedGroup);
            return group ? group.name : this.selectedGroup;
        },
        selectedCategoryName() {
            if (!this.selectedCategory) return '';
            const cat = this.availableCategories.find(c => c.id == this.selectedCategory);
            return cat ? cat.name : '';
        },
        // The search box, folded the way the event text is (see searchFold()) and split into
        // words. Every word has to appear somewhere in an event for it to match.
        searchTokens() {
            return this.searchFold(this.searchQuery).split(/\s+/).filter(Boolean);
        },
        isSearching() {
            return this.searchTokens.length > 0;
        },
        // Each loaded event's searchable text, folded once per payload rather than per keystroke.
        // Depends on isSearching (a boolean) rather than the query, so typing does not rebuild it,
        // and nothing is built at all until someone searches.
        searchHaystacks() {
            const map = {};
            if (!this.isSearching) return map;
            // Upcoming only: any active filter, search included, hides past events
            // (flatPastEvents), so indexing them would be work nobody sees.
            this.allEvents.forEach(event => {
                if (event && !(event.id in map)) {
                    map[event.id] = this.buildSearchHaystack(event);
                }
            });
            return map;
        },
        // Whether the filters look at the one month being shown (true), or at every loaded
        // upcoming event: the list layout, and wherever the calendar layout below md is the
        // flat agenda reaching six months ahead (the admin, the dashboard).
        // Offering that agenda only this month's rooms would hide a room that is in use next
        // month from the very list it filters.
        filterScopeIsMonth() {
            // A guest page's phone month is a month too (phoneMonth): its chips, counts and
            // "N events" are about the month it draws, as the laptop grid's are.
            return this.currentView === 'calendar' && (!this.isNarrow || this.phoneMonth);
        },
        eventCountByGroup() {
            // Filter by other active filters (except sub-schedule and category)
            const baseEvents = this.eventsForFilters.filter(e => this.passesFilters(e, { group: true, category: true }));

            const counts = { '': baseEvents.length };
            this.groups.forEach(g => {
                counts[g.slug] = baseEvents.filter(e => e.group_id === g.id).length;
            });
            return counts;
        },
        eventCountByCategory() {
            const filteredEvents = this.eventsForFilters.filter(e => this.passesFilters(e, { category: true }));
            const counts = { '': filteredEvents.length };
            this.availableCategories.forEach(c => {
                counts[c.id] = filteredEvents.filter(e => e.category_id == c.id).length;
            });
            return counts;
        },
        eventsForFilters() {
            if (this.currentView === 'list' || !this.filterScopeIsMonth) {
                // The panel's counts follow the dates chosen: a one-off by its own days, a series
                // always (its occurrences are dated only when the list is drawn).
                return this.dateFilterOn ? this.futureEvents.filter(e => this.eventMayFallInRange(e)) : this.futureEvents;
            }
            return this.allEvents.filter(e => this.eventIdsInViewedMonth.includes(e.id));
        },
        futureEvents() {
            return this.allEvents.filter(event => {
                if (event.days_of_week && event.days_of_week.length > 0) return true;
                return !this.isEventPast(event);
            });
        },
        filteredEvents() {
            return this.allEvents.filter(event => this.passesFilters(event));
        },
        filteredEventsForView() {
            return this.eventsForFilters.filter(event => this.passesFilters(event));
        },
        // How many events on the viewed month's grid survive the filters. Drives the desktop
        // grid's "nothing matches" notice, which is about that grid whatever eventsForFilters is.
        monthMatchCount() {
            return this.allEvents.filter(e => this.eventIdsInViewedMonth.includes(e.id) && this.passesFilters(e)).length;
        },
        phoneMonthTitle() {
            return new Date(this.pageYear, this.pageMonth - 1, 1).toLocaleDateString(this.languageCode, { month: 'long', year: 'numeric' });
        },
        // The phone's month. Seven narrow weekday names from the schedule's first day.
        phoneWeekdays() {
            return [0, 1, 2, 3, 4, 5, 6].map(step => new Date(2023, 0, 1 + ((this.firstDayOfWeek + step) % 7))
                .toLocaleDateString(this.languageCode, { weekday: 'narrow' }));
        },
        // The month being shown, by day, read as the laptop's grid reads it: the server's map
        // of the month (getEventsForDate), which has the days that are over, any month paged
        // to and a series for as long as it runs. Each occurrence is a row of its own day.
        phoneMonthByDay() {
            if (!this.phoneMonth) { return {}; }
            const prefix = this.pageYear + '-' + String(this.pageMonth).padStart(2, '0') + '-';
            const today = this.scheduleDay(0);
            const days = {};
            Object.keys(this.eventsMap || {}).filter(date => date.startsWith(prefix)).forEach(date => {
                const rows = this.getEventsForDate(date).map(event => {
                    const row = { ...event, occurrenceDate: date, uniqueKey: event.id + '-' + date, _isPast: date < today };
                    // A one-time event over several days is listed on each of them: say which
                    // day this is, and keep the day its tickets are sold under (rowDate).
                    if (event.is_multi_day && event.local_date && event.local_end_date && !(event.days_of_week && event.days_of_week.length)) {
                        const day = 86400000, at = text => { const [y, m, d] = text.split('-').map(Number); return Date.UTC(y, m - 1, d); };
                        row._originalOccurrenceDate = event.local_date;
                        row._multiDayNum = Math.round((at(date) - at(event.local_date)) / day) + 1;
                        row._multiDayTotal = Math.round((at(event.local_end_date) - at(event.local_date)) / day) + 1;
                    }
                    return row;
                });
                if (rows.length) { days[date] = rows; }
            });
            return days;
        },
        phoneMonthCells() {
            const year = this.pageYear, month = this.pageMonth;
            const lead = (new Date(year, month - 1, 1).getDay() - this.firstDayOfWeek + 7) % 7;
            const count = new Date(year, month, 0).getDate();
            const today = this.scheduleDay(0);
            const cells = [];
            for (let gap = 0; gap < lead; gap++) cells.push({ key: 'gap-' + gap });
            for (let day = 1; day <= count; day++) {
                const date = year + '-' + String(month).padStart(2, '0') + '-' + String(day).padStart(2, '0');
                cells.push({ key: date, date, day, count: (this.phoneMonthByDay[date] || []).length, today: date === today, past: date < today });
            }
            return cells;
        },
        // Whether the month has days that are over AND days that are not: only then is there
        // something to put away. A month that is wholly past is simply shown.
        phoneHasEarlierDays() {
            const today = this.scheduleDay(0);
            const dates = Object.keys(this.phoneMonthByDay);
            return dates.some(date => date < today) && dates.some(date => date >= today);
        },
        phoneMonthGroups() {
            const today = this.scheduleDay(0);
            const all = this.phoneShowPast || !this.phoneHasEarlierDays;
            return Object.keys(this.phoneMonthByDay).sort()
                .filter(date => all || date >= today)
                .map(date => ({ date, events: this.phoneMonthByDay[date], past: date < today }));
        },
        // What stands under the phone's month: the month's days. In an embed a picked day stands
        // alone: a frame fitted to its calendar cannot scroll down to it (pickPhoneDay()). And
        // the month is cut there, with a button for the rest: that frame is as tall as its list,
        // and a month of 240 events was 47,000px in the middle of somebody's page.
        phoneGroups() {
            if (!this.embed) { return this.phoneMonthGroups; }
            if (!this.phoneDay) {
                let room = this.embedMonthRows;
                return this.phoneMonthGroups.map(group => {
                    const events = group.events.slice(0, room);
                    room -= events.length;
                    return { ...group, events };
                }).filter(group => group.events.length);
            }
            const events = this.phoneMonthByDay[this.phoneDay];
            return events ? [{ date: this.phoneDay, events, past: this.phoneDay < this.scheduleDay(0) }] : [];
        },
        embedMonthHasMore() {
            return this.embed && !this.phoneDay && this.phoneMonthGroups.reduce((sum, group) => sum + group.events.length, 0) > this.embedMonthRows;
        },
        // The chips above the guest list: sub-schedules where the schedule has them, its
        // categories otherwise (the same two lists the Filters window offers).
        // An embed whose address names a sub-schedule or a category is about that one, so its
        // visitors are not offered the others.
        quickChipKind() {
            if (this.groups && this.groups.length > 1 && !(this.embed && ScheduleCalendarConfig.selectedGroup)) return 'group';
            return this.availableCategories.length > 1 && !(this.embed && ScheduleCalendarConfig.selectedCategory) ? 'category' : '';
        },
        quickChips() {
            if (this.quickChipKind === 'group') {
                return this.groups.map(group => ({ value: String(group.slug), name: group.name, color: group.color || null }));
            }
            if (this.quickChipKind === 'category') {
                // A category's colour is carried by its events (category_color), as its name is.
                return this.availableCategories.map(category => ({
                    value: String(category.id),
                    name: category.name,
                    color: (this.eventsForFilters.find(event => String(event.category_id) === String(category.id)) || {}).category_color || null,
                }));
            }
            return [];
        },
        quickChipValue() {
            return String((this.quickChipKind === 'group' ? this.selectedGroup : this.selectedCategory) || '');
        },
        availableCategories() {
            // Get events filtered only by group (not by category) to show all available categories
            const groupFilteredEvents = this.eventsForFilters.filter(event => {
                if (this.selectedGroupObj && event.group_id !== this.selectedGroupObj.id) {
                    return false;
                }
                return true;
            });

            // Build {id → name}, preferring the per-event resolved category_name (handles
            // cross-schedule foreign categories not in the viewing schedule's own list).
            const nameById = {};
            groupFilteredEvents.forEach(event => {
                if (!event.category_id) return;
                if (!nameById[event.category_id]) {
                    nameById[event.category_id] = event.category_name || this.categories[event.category_id] || `Category ${event.category_id}`;
                }
            });

            return Object.entries(nameById)
                .map(([id, name]) => ({ id: parseInt(id), name }))
                .sort((a, b) => a.name.localeCompare(b.name));
        },
        selectedCategoryColor() {
            if (!this.selectedCategory) return null;
            const ev = this.eventsForFilters.find(e => e.category_id == this.selectedCategory && e.category_color);
            return ev ? ev.category_color : null;
        },
        uniqueVenues() {
            const venuesMap = new Map();
            this.eventsForFilters.forEach(event => {
                // With a city chosen, only the venues in it.
                if (this.selectedCity && event.venue_city_key !== this.selectedCity) return;
                if (event.venue_subdomain && event.venue_name) {
                    venuesMap.set(event.venue_subdomain, event.venue_name);
                }
            });
            return Array.from(venuesMap.entries())
                .map(([subdomain, name]) => ({ subdomain, name }))
                .sort((a, b) => a.name.localeCompare(b.name));
        },
        // The City filter's options: [{ key, label, count }], A to Z in the page's language. From
        // the events loaded, keyed by venue_city_key and labelled with the spelling most of them
        // use, or, where the list is too long to load whole, from the server's list of every
        // city (serverCities, counted over all the upcoming events). Where the events are in
        // more than one country a city says which ("Paris (FR)"). A chosen city is always
        // offered, so a shared ?city= link can be seen and cleared when nothing loaded is there.
        uniqueCities() {
            let cities;
            if (this.serverCities) {
                cities = this.serverCities.map(c => ({ key: c.key, label: c.label, country: c.country || '', count: c.count }));
            } else {
                const found = {};
                this.eventsForFilters.forEach(event => {
                    const key = event.venue_city_key;
                    if (!key) return;
                    const city = found[key] || (found[key] = { key, spellings: {}, countries: {} });
                    const label = event.venue_city || key;
                    city.spellings[label] = (city.spellings[label] || 0) + 1;
                    if (event.venue_country) city.countries[event.venue_country] = (city.countries[event.venue_country] || 0) + 1;
                });
                const most = counts => Object.entries(counts).sort((a, b) => b[1] - a[1])[0];
                cities = Object.values(found).map(c => ({ key: c.key, label: most(c.spellings)[0], country: (most(c.countries) || [''])[0], count: null }));
            }
            if (new Set(cities.map(c => c.country).filter(Boolean)).size > 1) {
                cities = cities.map(c => (c.country ? { ...c, label: c.label + ' (' + c.country.toUpperCase() + ')' } : c));
            }
            if (this.selectedCity && !cities.some(c => c.key === this.selectedCity)) {
                cities.push({ key: this.selectedCity, label: this.initialCityLabel || this.selectedCity, country: '', count: 0 });
            }
            return cities.sort((a, b) => a.label.localeCompare(b.label, this.languageCode, { sensitivity: 'base' }));
        },
        // Shown where the events are in two or more cities, and always while one is chosen.
        cityFilterShown() {
            return this.uniqueCities.length > 1 || !!this.selectedCity;
        },
        // How many events each city has with the other filters on. Where the list is too long
        // to load whole, the server's count over every upcoming event instead (cityOptionText()).
        eventCountByCity() {
            const baseEvents = this.eventsForFilters.filter(e => this.passesFilters(e, { city: true }));
            const counts = { '': baseEvents.length };
            baseEvents.forEach(e => {
                if (e.venue_city_key) counts[e.venue_city_key] = (counts[e.venue_city_key] || 0) + 1;
            });
            return counts;
        },
        // "All cities (312)": no count where the list is too long to load whole, as it is not known.
        cityOptionAll() {
            const all = (this.filterChipLabels || {}).all_cities || '';
            return this.serverCities ? all : all + ' (' + (this.eventCountByCity[''] || 0) + ')';
        },
        selectedCityLabel() {
            const city = this.uniqueCities.find(c => c.key === this.selectedCity);
            return city ? city.label : (this.initialCityLabel || this.selectedCity);
        },
        hasFreeEvents() {
            let hasFree = false, hasPaid = false;
            for (const event of this.eventsForFilters) {
                if (event.is_free) hasFree = true;
                else hasPaid = true;
                if (hasFree && hasPaid) return true;
            }
            return false;
        },
        hasOnlineEvents() {
            return this.eventsForFilters.some(e => e.is_online);
        },
        eventCountByVenue() {
            const baseEvents = this.eventsForFilters.filter(e => this.passesFilters(e, { venue: true }));

            const counts = { '': baseEvents.length };
            this.uniqueVenues.forEach(v => {
                counts[v.subdomain] = baseEvents.filter(e => e.venue_subdomain === v.subdomain).length;
            });
            return counts;
        },
        // The options each filter field offers: [{ key, value, label }]. `key` is the normalized
        // form every comparison uses (normKey()), `value` the spelling the URL carries, and
        // `label` what the guest reads. An option list keeps the order the owner defined and only
        // offers options some event in scope uses. A text field offers each distinct value, with
        // "Room A", "room a" and "Room  A " folded into one, labelled with the most common
        // spelling and sorted naturally (Room 2 before Room 10). The selected option is always
        // offered, even when nothing in scope uses it, so an active filter stays visible and
        // clearable - a shared ?custom_1= link can name a room that is empty this month.
        availableCustomFieldOptions() {
            const result = {};
            this.filterCustomFields.forEach(field => {
                const optionsMap = field.optionsMap || {};
                const selected = this.selectedCustomFields[field.key] || '';

                if (field.type !== 'string') {
                    const inUse = new Set();
                    this.eventsForFilters.forEach(e => this.customFieldValuesOf(e, field).forEach(k => inUse.add(k)));
                    const options = [];
                    (field.options || []).forEach(option => {
                        const key = this.normKey(option);
                        if (key && (inUse.has(key) || key === selected) && !options.some(o => o.key === key)) {
                            options.push({ key, value: option, label: optionsMap[option] || option });
                        }
                    });
                    result[field.key] = options;
                    return;
                }

                const spellings = {};
                this.eventsForFilters.forEach(e => {
                    const raw = (e.custom_field_values || {})[field.key];
                    if (raw === null || raw === undefined) return;
                    const value = String(raw).trim().replace(/\s+/g, ' ');
                    const key = this.normKey(value);
                    if (!key) return;
                    if (!spellings[key]) spellings[key] = {};
                    spellings[key][value] = (spellings[key][value] || 0) + 1;
                });

                const options = Object.entries(spellings).map(([key, counts]) => {
                    let best = '';
                    let bestCount = 0;
                    Object.entries(counts).forEach(([spelling, count]) => {
                        if (count > bestCount) {
                            best = spelling;
                            bestCount = count;
                        }
                    });
                    return { key, value: best, label: best };
                });

                if (selected && !spellings[selected]) {
                    const initial = String((this.initialCustomFilterLabels || {})[field.key] || '');
                    const label = this.normKey(initial) === selected ? initial.trim().replace(/\s+/g, ' ') : selected;
                    options.push({ key: selected, value: label, label });
                }

                result[field.key] = options.sort((a, b) => a.label.localeCompare(b.label, undefined, { numeric: true, sensitivity: 'base' }));
            });
            return result;
        },
        eventCountByCustomField() {
            const result = {};
            this.filterCustomFields.forEach(field => {
                const baseEvents = this.eventsForFilters.filter(e => this.passesFilters(e, { customField: field.key }));
                const counts = { '': baseEvents.length };
                (this.availableCustomFieldOptions[field.key] || []).forEach(option => {
                    counts[option.key] = baseEvents.filter(e => this.customFieldValuesOf(e, field).includes(option.key)).length;
                });
                result[field.key] = counts;
            });
            return result;
        },
        // One chip per active filter, for the row above the calendar: what is narrowing the view
        // and a way to drop each piece. A visitor arriving from a shared "Room A" link or a QR
        // code on a door otherwise sees a partial schedule with no explanation.
        activeFilterChips() {
            const labels = this.filterChipLabels || {};
            const chips = [];
            if (this.selectedGroup) {
                chips.push({ id: 'group', text: (labels.schedule ? labels.schedule + ': ' : '') + this.selectedGroupName, clear: () => { this.selectedGroup = ''; } });
            }
            if (this.selectedCategory) {
                const name = this.selectedCategoryName || this.categories[this.selectedCategory] || '';
                chips.push({ id: 'category', text: (labels.category ? labels.category + ': ' : '') + name, clear: () => { this.selectedCategory = ''; } });
            }
            if (this.selectedCity) {
                chips.push({ id: 'city', text: (labels.city ? labels.city + ': ' : '') + this.selectedCityLabel, clear: () => { this.selectedCity = ''; } });
            }
            if (this.selectedVenue) {
                const venue = this.uniqueVenues.find(v => v.subdomain === this.selectedVenue);
                chips.push({ id: 'venue', text: (labels.venue ? labels.venue + ': ' : '') + (venue ? venue.name : this.selectedVenue), clear: () => { this.selectedVenue = ''; } });
            }
            this.filterCustomFields.forEach(field => {
                const selected = this.selectedCustomFields[field.key];
                if (!selected) return;
                const option = (this.availableCustomFieldOptions[field.key] || []).find(o => o.key === selected);
                chips.push({
                    id: 'cf-' + field.key,
                    text: field.name + ': ' + (option ? option.label : selected),
                    clear: () => { this.selectedCustomFields = { ...this.selectedCustomFields, [field.key]: '' }; },
                });
            });
            if (this.isSearching) {
                chips.push({ id: 'search', text: '"' + this.searchQuery.trim() + '"', clear: () => { this.clearSearch(); } });
            }
            if (this.showFreeOnly) {
                chips.push({ id: 'free', text: labels.free_entry || '', clear: () => { this.showFreeOnly = false; } });
            }
            if (this.showOnlineOnly) {
                chips.push({ id: 'online', text: labels.online || '', clear: () => { this.showOnlineOnly = false; } });
            }
            if (this.dateFilterOn) {
                chips.push({ id: 'when', text: this.dateRangeLabel, clear: () => { this.setDatePreset(''); } });
            }
            return chips;
        },
        // The days the picker is given: one day as one date, because a range picker handed the
        // same day twice treats it as a finished range and starts over on the next press.
        pickedDays() {
            if (!this.dateFrom) return [];
            return this.dateTo && this.dateTo !== this.dateFrom ? [this.dateFrom, this.dateTo] : [this.dateFrom];
        },
        // The words of "All of <month>", with the month the calendar shows, in the page's language.
        allOfMonthLabel() {
            const [y, m] = (this.pickerMonth || this.scheduleDay(0).slice(0, 7)).split('-').map(Number);
            const name = new Date(Date.UTC(y, m - 1, 1)).toLocaleDateString(this.languageCode, { month: 'long', timeZone: 'UTC' });
            return String((this.dateLabels || {}).all_of_month || '').replace(':month', name);
        },
        // The pills that open a section of the filter panel, before the sub-schedule or category
        // ones: the dates (the list's, where the events are on more than one day, or while dates
        // are chosen) and the city (wherever the City section shows).
        datePillShown() {
            return this.dateFilterOffered && (this.dateFilterOn || this.futureEvents.length > 1 || this.futureEvents.some(e => e.days_of_week && e.days_of_week.length > 0));
        },
        menuPillsShown() {
            return this.datePillShown || this.cityFilterShown;
        },
        datePillText() {
            return this.dateFilterOn ? this.dateRangeLabel : (this.dateLabels || {}).any_time;
        },
        cityPillText() {
            return this.selectedCity ? this.selectedCityLabel : (this.filterChipLabels || {}).all_cities;
        },
        // The last day the loaded upcoming events reach (a series aside, which repeats past it).
        lastLoadedDate() {
            let last = '';
            this.allEvents.forEach(e => {
                if (e.days_of_week && e.days_of_week.length > 0) return;
                const day = e.local_end_date || e.local_date || '';
                if (day > last) last = day;
            });
            return last;
        },
        // What the list's dates need loaded: the nearest events from this month on (''), or,
        // for a range that starts after the last event of a list cut at its limit, the nearest
        // from that range's month (Y-m). Kept while the range stays inside what it loaded.
        wantedListAnchor() {
            if (!this.dateFilterOn) return '';
            const month = this.dateFrom.slice(0, 7);
            if (month <= this.scheduleDay(0).slice(0, 7)) return '';
            if (this.listAnchor) {
                const inside = this.dateFrom >= this.listAnchor + '-01' && (!this.listTruncated || this.dateFrom <= this.lastLoadedDate);
                return inside ? this.listAnchor : month;
            }
            return this.listTruncated && this.dateFrom > this.lastLoadedDate ? month : '';
        },
        // Watched: the dates as the address carries them.
        dateUrlKey() {
            return this.datePreset + '|' + this.dateFrom + '|' + this.dateTo;
        },
        // What the date filter's chip says: its button's words, or the days chosen.
        dateRangeLabel() {
            const preset = this.datePresets.find(p => p.id === this.datePreset && p.id !== 'pick' && p.id !== '');
            if (preset) return preset.label;
            const fmt = date => {
                const [y, m, d] = date.split('-').map(Number);
                return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString(this.languageCode, { day: 'numeric', month: 'short', timeZone: 'UTC' });
            };
            return this.dateTo && this.dateTo !== this.dateFrom ? fmt(this.dateFrom) + ' - ' + fmt(this.dateTo) : fmt(this.dateFrom);
        },
        // The count shown beside the filters, with the month when the filters only look at one.
        filteredCountLabel() {
            const count = this.filteredEventsForView.length;
            return this.filterScopeIsMonth ? count + ' ' + this.eventsLabel + ' · ' + this.monthYearLabel : count + ' ' + this.eventsLabel;
        },
        // A category or custom field filter someone could hand to another visitor. Sub-schedule
        // alone is not one: its own page URL already is that link.
        hasShareableFilter() {
            return !!this.selectedCategory || !!this.selectedCity || this.dateFilterOn || this.filterCustomFields.some(f => f.index && this.selectedCustomFields[f.key]);
        },
        // The link "Copy link" copies: the schedule page, the sub-schedule path, and the category
        // and custom_N params - nothing else, so no month, language or layout rides along.
        shareableFilterUrl() {
            const base = this.route === 'admin'
                ? this.filterShareBaseUrl
                : window.location.origin;
            if (!base) return '';
            // A sub-schedule always lives under the schedule's path, even when the schedule
            // itself is shown at the site's root (a selfhost home schedule).
            const url = this.route === 'admin'
                ? (this.selectedGroup ? this.filterShareGroupBaseUrl + '/' + encodeURIComponent(this.selectedGroup) : base)
                : base + (this.selectedGroup ? this.guestBasePath + '/' + encodeURIComponent(this.selectedGroup) : this.guestOwnPath);
            const params = new URLSearchParams();
            if (this.selectedCategory) params.set('category', this.selectedCategory);
            if (this.selectedCity) params.set('city', this.selectedCity);
            if (this.dateFilterOn) this.dateUrlParams().forEach(([name, value]) => params.set(name, value));
            this.customFieldUrlParams().forEach(([name, value]) => params.set(name, value));
            const query = params.toString();
            return query ? url + '?' + query : url;
        },
        // Every upcoming occurrence the loaded payload can project, UNSLICED. Split out of
        // mobileEventsList so "Show more" can tell whether the cut hid anything, and so the
        // phone's month can count a day past it: a computed that has already sliced cannot.
        allMobileOccurrences() {
            // Create a mobile-friendly events list that includes all upcoming occurrences
            const mobileEvents = [];
            
            // Get today's date
            let today = new Date();
            if (this.userTimezone) {
                const userNow = new Date().toLocaleString("en-US", {timeZone: this.userTimezone});
                today = new Date(userNow);
            }
            today.setHours(0, 0, 0, 0);
            
            // Calculate upcoming dates for the next 6 months, or as far as the dates chosen reach
            const endDate = new Date(today);
            endDate.setMonth(endDate.getMonth() + 6);
            if (this.dateFilterOn && this.dateTo) {
                const [ty, tm, td] = this.dateTo.split('-').map(Number);
                const until = new Date(ty, tm - 1, td);
                if (until > endDate) endDate.setTime(until.getTime());
            }
            
            // Helper function to check if a date should be included based on recurring end settings
            const shouldIncludeDate = (event, dateStr) => {
                if (!event.days_of_week || event.days_of_week.length === 0) {
                    return true; // Not a recurring event
                }
                
                const recurringEndType = event.recurring_end_type || 'never';
                
                if (recurringEndType === 'never') {
                    return true;
                }
                
                if (recurringEndType === 'on_date' && event.recurring_end_value) {
                    const endDate = new Date(event.recurring_end_value + 'T00:00:00');
                    const checkDate = new Date(dateStr + 'T00:00:00');
                    return checkDate <= endDate;
                }
                
                if (recurringEndType === 'after_events' && event.recurring_end_value && event.start_date) {
                    const maxOccurrences = parseInt(event.recurring_end_value);
                    const startDate = new Date(event.start_date + 'T00:00:00');
                    const checkDate = new Date(dateStr + 'T00:00:00');

                    const occurrenceCount = this.countOccurrencesForFrequency(event, startDate, checkDate);

                    return occurrenceCount <= maxOccurrences;
                }
                
                return true;
            };
            
            // Process all filtered events
            this.filteredEvents.forEach(event => {
                if (event.days_of_week && event.days_of_week.length > 0) {
                    // Recurring event - generate all occurrences
                    // For multi-day recurring events, look back to catch still-running occurrences
                    const lookBackDays = (event.is_multi_day && event.duration) ? Math.ceil(event.duration / 24) - 1 : 0;
                    const currentDate = new Date(today);
                    if (lookBackDays > 0) {
                        currentDate.setDate(currentDate.getDate() - lookBackDays);
                    }
                    if (event.start_date) {
                        const eventStartDate = new Date(event.start_date + 'T00:00:00');
                        if (currentDate < eventStartDate) {
                            currentDate.setTime(eventStartDate.getTime());
                        }
                    }

                    while (currentDate <= endDate) {
                        if (this.matchesFrequency(event, currentDate)) {
                            const dateStr = currentDate.getFullYear() + '-' +
                                          String(currentDate.getMonth() + 1).padStart(2, '0') + '-' +
                                          String(currentDate.getDate()).padStart(2, '0');

                            // For past occurrences, only include if multi-day and still running
                            const isPastOccurrence = currentDate < today;
                            if (isPastOccurrence) {
                                if (event.is_multi_day && event.duration) {
                                    const occEnd = new Date(currentDate);
                                    occEnd.setHours(occEnd.getHours() + event.duration);
                                    if (occEnd < today) {
                                        currentDate.setDate(currentDate.getDate() + 1);
                                        continue;
                                    }
                                } else {
                                    currentDate.setDate(currentDate.getDate() + 1);
                                    continue;
                                }
                            }

                            // Check if this date should be included based on recurring end settings
                            if (shouldIncludeDate(event, dateStr)) {
                                if (event.is_multi_day && event.duration) {
                                    const totalDays = Math.ceil(event.duration / 24);
                                    const displayDate = (currentDate < today) ? today.getFullYear() + '-' +
                                        String(today.getMonth() + 1).padStart(2, '0') + '-' +
                                        String(today.getDate()).padStart(2, '0') : dateStr;
                                    mobileEvents.push({
                                        ...event,
                                        occurrenceDate: displayDate,
                                        uniqueKey: `${event.id}-${dateStr}`,
                                        _originalOccurrenceDate: dateStr,
                                        _multiDayNum: 1,
                                        _multiDayTotal: totalDays,
                                    });
                                } else {
                                    mobileEvents.push({
                                        ...event,
                                        occurrenceDate: dateStr,
                                        uniqueKey: `${event.id}-${dateStr}`
                                    });
                                }
                            }
                        }

                        currentDate.setDate(currentDate.getDate() + 1);
                    }
                } else if (event.starts_at || event.local_date) {
                    // One-time event
                    const eventDate = event.local_date || event.utc_date;
                    if (eventDate) {
                        const [year, month, day] = eventDate.split('-').map(Number);
                        const startDate = new Date(year, month - 1, day);
                        startDate.setHours(0, 0, 0, 0);

                        if (event.is_multi_day && event.local_end_date) {
                            const [ey, em, ed] = event.local_end_date.split('-').map(Number);
                            const endCheck = new Date(ey, em - 1, ed);
                            endCheck.setHours(0, 0, 0, 0);
                            if (endCheck >= today) {
                                const totalDays = Math.round((endCheck - startDate) / (1000 * 60 * 60 * 24)) + 1;
                                const displayDate = (startDate < today) ?
                                    today.getFullYear() + '-' +
                                    String(today.getMonth() + 1).padStart(2, '0') + '-' +
                                    String(today.getDate()).padStart(2, '0') : eventDate;
                                mobileEvents.push({
                                    ...event,
                                    occurrenceDate: displayDate,
                                    uniqueKey: event.id,
                                    _originalOccurrenceDate: eventDate,
                                    _multiDayNum: 1,
                                    _multiDayTotal: totalDays,
                                });
                            }
                        } else if (startDate >= today) {
                            mobileEvents.push({
                                ...event,
                                occurrenceDate: eventDate,
                                uniqueKey: event.id
                            });
                        }
                    }
                }
            });
            
            // Sort by date, then by time
            return mobileEvents.sort((a, b) => {
                const dateComparison = a.occurrenceDate.localeCompare(b.occurrenceDate);
                if (dateComparison !== 0) return dateComparison;

                return this.compareSameDay(a, b, a.occurrenceDate);
            });
        },
        // How many rows the list draws: the number "Show more" raises.
        listRowCap() {
            return this.listRowLimit;
        },
        mobileEventsList() {
            return this.datedOccurrences.slice(0, this.listRowCap);
        },
        // The occurrences the When filter lets through, before the list's cut, so a range past
        // the first rows is not cut away by them (and "Show more" counts only what it can add).
        // A run of days is one row: it is in when any of its days is, and it is listed under
        // the first of its days in the range, never under a day the visitor did not ask for.
        datedOccurrences() {
            if (!this.dateFilterOn) return this.allMobileOccurrences;
            const from = this.dateFrom, to = this.dateTo || this.dateFrom;
            const rows = [];
            this.allMobileOccurrences.forEach(row => {
                const start = row.occurrenceDate;
                const end = row._multiDayTotal > 1 && row._originalOccurrenceDate
                    ? this.scheduleDayPlus(row._originalOccurrenceDate, row._multiDayTotal - 1)
                    : start;
                if (start > to || end < from) return;
                rows.push(start < from ? { ...row, occurrenceDate: from } : row);
            });
            return rows;
        },
        // Whether "Show more" has anything to show: a visible occurrence past the cut. The list
        // drawn is by construction a PREFIX of datedOccurrences, so "more visible than
        // shown" is "any visible occurrence past the cut", which stops at the first one instead
        // of walking every occurrence twice. Visibility matters because the filters gate each
        // row, and a plain count would offer more when everything past the cut is filtered out.
        // Past rows not drawn yet (pastRowLimit): the end of the list grows into them.
        hasMorePastRows() {
            return !this.hidePastEvents && !this.pastFolded && this.flatPastEvents.length > this.pastRowLimit;
        },
        hasMoreListRows() {
            return this.datedOccurrences.slice(this.listRowLimit).some(e => this.isEventVisible(e));
        },
        // Where the past rows begin in allListGroups (-1: none are drawn). "Show more" belongs at
        // the end of the upcoming rows, which is above the past ones.
        firstPastGroupIndex() {
            return this.allListGroups.findIndex(group => group.events.every(e => e._isPast));
        },
        // A guest list keeps its past rows folded under "Past events" while anything is coming,
        // so the page leads with what a visitor can still go to (a customer, 2026-12: the past
        // nights ran on under the coming ones). Pressing it opens them in place; with nothing
        // coming they are open, or the page would look empty. Not in an embed, whose divider
        // stays a marker, and never where the owner hides past events altogether.
        pastFoldable() {
            return !ScheduleCalendarConfig.notGuestList && !this.hidePastEvents && this.flatUpcomingEvents.length > 0;
        },
        pastFolded() {
            return this.pastFoldable && !this.pastOpen;
        },
        // There is something under the fold: rows already here, or older ones still to load.
        hasFoldedPast() {
            return this.pastFolded && this.activeFilterCount === 0 && (this.flatPastEvents.length > 0 || this.hasMorePastEvents);
        },
        /* A guest list of one or two coming events, and nothing else (no past rows, no
             "Show more", no rows cut by the server): drawn as large cards (.gk-few), so the flyers
             fill the page instead of standing small in a list built for dozens. 0 otherwise. */
        fewCount() {
            // A list with past nights keeps the list's shape, folded or open, so opening them
            // never turns two large cards into rows.
            if (ScheduleCalendarConfig.notGuestList || this.hasMoreListRows || this.listTruncated || this.hasFoldedPast) return 0;
            let n = 0;
            for (const group of this.allListGroups) {
                for (const e of group.events) {
                    if (e._isPast) return 0;
                    /* An event over several days is one card, on its first day. */
                    if (e._multiDayNum > 1) continue;
                    if (this.isEventVisible(e) && ++n > 2) return 0;
                }
            }
            return n;
        },
        /* Two large cards share one picture box, so their feet line up: the shape of
             the tallest picture among them (a poster when any is a flyer, wider when all are photos). */
        fewBox() {
            if (!this.fewCount) return null;
            let r = 4 / 3;
            for (const group of this.allListGroups) {
                for (const e of group.events) {
                    if (!(e._multiDayNum > 1) && this.isEventVisible(e) && (e.image_url || e.flyer_url) && !e.is_password_protected) r = Math.min(r, Number(this.rowRatio(e)));
                }
            }
            return Math.max(0.8, r).toFixed(3);
        },
        eventsGroupedByDate() {
            const grouped = {};
            this.mobileEventsList.forEach(event => {
                const date = event.occurrenceDate;
                if (!grouped[date]) {
                    grouped[date] = [];
                }
                grouped[date].push(event);
            });
            return Object.keys(grouped).sort().map(date => ({
                date: date,
                events: grouped[date]
            }));
        },
        listViewUpcomingGroups() {
            // Filter eventsGroupedByDate to only non-past dates
            return this.eventsGroupedByDate.filter(group => !this.isPastEvent(group.date));
        },
        filteredPastEventsCount() {
            return this.flatPastEvents.length;
        },
        flatUpcomingEvents() {
            const events = [];
            this.eventsGroupedByDate.forEach(group => {
                if (!this.isPastEvent(group.date)) {
                    group.events.forEach(event => {
                        if (this.isEventVisible(event)) {
                            events.push(event);
                        }
                    });
                }
            });
            return events.slice(0, this.listRowCap);
        },
        flatPastEvents() {
            if (this.activeFilterCount > 0) return [];

            let today = new Date();
            if (this.userTimezone) {
                const userNow = new Date().toLocaleString("en-US", {timeZone: this.userTimezone});
                today = new Date(userNow);
            }
            today.setHours(0, 0, 0, 0);

            const yesterday = new Date(today);
            yesterday.setDate(yesterday.getDate() - 1);

            // Start with server-provided past events (one-time), expanding multi-day
            const events = [];
            this.pastEvents.forEach(event => {
                if (!this.isEventVisible(event) || !event.occurrenceDate || !this.isEventPast(event)) return;
                if (event.is_multi_day && event.local_end_date) {
                    const [sy, sm, sd] = event.occurrenceDate.split('-').map(Number);
                    const evStartDate = new Date(sy, sm - 1, sd);
                    evStartDate.setHours(0, 0, 0, 0);
                    const [ey, em, ed] = event.local_end_date.split('-').map(Number);
                    const endCheck = new Date(ey, em - 1, ed);
                    endCheck.setHours(0, 0, 0, 0);
                    const totalDays = Math.round((endCheck - evStartDate) / (1000 * 60 * 60 * 24)) + 1;
                    events.push({
                        ...event,
                        occurrenceDate: event.occurrenceDate,
                        uniqueKey: `${event.id}-past-${event.occurrenceDate}`,
                        _originalOccurrenceDate: event.occurrenceDate,
                        _multiDayNum: 1,
                        _multiDayTotal: totalDays,
                    });
                } else {
                    events.push(event);
                }
            });

            // Also generate past occurrences from recurring events
            this.filteredEvents.forEach(event => {
                if (event.days_of_week && event.days_of_week.length > 0 && event.start_date) {
                    const startDate = new Date(event.start_date + 'T00:00:00');
                    // Go back max 90 days from today, but not before the event's start_date
                    const ninetyDaysAgo = new Date(today);
                    ninetyDaysAgo.setDate(ninetyDaysAgo.getDate() - 90);
                    const rangeStart = new Date(Math.max(startDate.getTime(), ninetyDaysAgo.getTime()));

                    const currentDate = new Date(rangeStart);

                    while (currentDate <= yesterday) {
                        if (this.matchesFrequency(event, currentDate)) {
                            const dateStr = currentDate.getFullYear() + '-' +
                                String(currentDate.getMonth() + 1).padStart(2, '0') + '-' +
                                String(currentDate.getDate()).padStart(2, '0');

                            // Check recurring end conditions
                            if (this.shouldIncludePastDate(event, dateStr)) {
                                if (event.is_multi_day && event.duration) {
                                    const totalDays = Math.ceil(event.duration / 24);
                                    events.push({
                                        ...event,
                                        occurrenceDate: dateStr,
                                        uniqueKey: `${event.id}-past-${dateStr}`,
                                        _originalOccurrenceDate: dateStr,
                                        _multiDayNum: 1,
                                        _multiDayTotal: totalDays,
                                    });
                                } else {
                                    events.push({
                                        ...event,
                                        occurrenceDate: dateStr,
                                        uniqueKey: `${event.id}-past-${dateStr}`
                                    });
                                }
                            }
                        }
                        currentDate.setDate(currentDate.getDate() + 1);
                    }
                }
            });

            // Sort reverse-chronologically, then by time within same date
            return events.sort((a, b) => {
                const dateComparison = (b.occurrenceDate || '').localeCompare(a.occurrenceDate || '');
                if (dateComparison !== 0) return dateComparison;
                return this.compareSameDay(a, b, a.occurrenceDate || '');
            });
        },
        pastEventsGroupedByDate() {
            // Group past events by date, sorted reverse-chronologically
            const grouped = {};
            this.flatPastEvents.forEach(event => {
                if (!event.occurrenceDate) return;
                const date = event.occurrenceDate;
                if (!grouped[date]) {
                    grouped[date] = [];
                }
                grouped[date].push(event);
            });
            return Object.keys(grouped).sort().reverse().map(date => ({
                date: date,
                events: grouped[date]
            }));
        },
        allListGroups() {
            const groups = {};
            this.flatUpcomingEvents.forEach(event => {
                const date = event.occurrenceDate || 'no-date';
                if (!groups[date]) groups[date] = {date, events: [], hasPast: false};
                groups[date].events.push({...event, _isPast: false});
            });
            if (!this.hidePastEvents && !this.pastFolded) {
                this.flatPastEvents.slice(0, this.pastRowLimit).forEach(event => {
                    const date = event.occurrenceDate || 'no-date';
                    if (!groups[date]) groups[date] = {date, events: [], hasPast: true};
                    groups[date].events.push({...event, _isPast: true});
                    groups[date].hasPast = true;
                });
            }
            return Object.values(groups).sort((a, b) => {
                // upcoming dates first (ascending), then past dates (descending)
                const aIsPast = a.events.every(e => e._isPast);
                const bIsPast = b.events.every(e => e._isPast);
                if (aIsPast !== bIsPast) return aIsPast ? 1 : -1;
                if (aIsPast) return b.date.localeCompare(a.date);
                return a.date.localeCompare(b.date);
            });
        }
    },
    watch: {
        // Back from an event: the list is as it was left. Its rows are fetched after the page
        // has loaded, so the browser's own return to where the visitor had scrolled finds a
        // page too short to scroll and stays at the top; and how far "Show more" had reached
        // and the day picked on a phone's month were simply forgotten. What was left is
        // noted as the page is put away (rememberList(), on pagehide) and put back here, once,
        // when the rows are in.
        isLoadingEvents(loading) {
            if (loading || !this.listToRestore) { return; }
            const left = this.listToRestore;
            this.listToRestore = null;
            this.listRowLimit = Math.max(this.listRowLimit, left.limit || 0);
            this.pastRowLimit = Math.max(this.pastRowLimit, left.pastLimit || 0);
            this.pastOpen = !!left.pastOpen;
            this.phoneShowPast = !!left.past;
            this.phoneDay = left.day || '';
            this.$nextTick(() => requestAnimationFrame(() => window.scrollTo(0, left.y || 0)));
        },
        // The next-event card above the month was chosen by the server for the page as it was
        // asked for (its sub-schedule and category included; an address that filters by anything
        // else gets no lead at all, see role/show-guest). Once the visitor changes what the
        // list shows it may not be among it, so it steps aside until the list is back as it
        // loaded: leadFilterKeyAtLoad, read in created() before anything can have changed.
        // Compared by what is chosen, not by how many filters are on: going from one
        // sub-schedule to another leaves the count at one.
        leadFilterKey(key) {
            const lead = this.route === 'guest' ? document.getElementById('gp-next-event') : null;
            // Its wrapper goes with it, or the room it stood in stays.
            if (lead) { (lead.closest('[data-lead-wrap]') || lead).hidden = key !== this.leadFilterKeyAtLoad; }
        },
        selectedGroup(newGroupSlug) {
            // Back/Forward (readFiltersFromUrl) restores the sub-schedule AND the category the
            // address names together: neither re-writes the address nor second-guesses them.
            if (this.restoringFiltersFromUrl) {
                return;
            }
            if (this.route === 'guest' && !this.embed) {
                this.updateUrlWithGroup(newGroupSlug);
            }
            // Reset category selection when group changes, as available categories may change
            if (this.selectedCategory && !this.availableCategories.find(cat => cat.id == this.selectedCategory)) {
                this.selectedCategory = '';
            }
            // updateUrlWithGroup() drops ?category= unconditionally; put back the one that survived.
            this.syncFiltersToUrl();
        },
        selectedCategory() {
            this.syncFiltersToUrl();
        },
        // A venue in another city is let go of, as a category the new sub-schedule does not
        // have is; and a list too long to load whole is asked for that city's events.
        selectedCity(city) {
            if (city && this.selectedVenue && this.allEvents.some(e => e.venue_subdomain === this.selectedVenue && e.venue_city_key !== city)) {
                this.selectedVenue = '';
            }
            this.syncFiltersToUrl();
            this.reloadForFilters();
        },
        selectedCustomFields: {
            deep: true,
            handler() {
                this.syncFiltersToUrl();
            },
        },
        // The dates are in the address, and a range past what was loaded is loaded.
        dateUrlKey() {
            this.syncFiltersToUrl();
            this.reloadForFilters();
        },
        searchInput(value) {
            clearTimeout(this.searchDebounceTimer);
            if (!value) {
                this.searchQuery = '';
                return;
            }
            this.searchDebounceTimer = setTimeout(() => { this.searchQuery = value; }, 150);
        },
        showFiltersDrawer(open) {
            this.onFilterPanelToggle(open, false);
            if (open && this.datePreset === 'pick') this.$nextTick(() => this.mountDatePickers());
        },
        showDesktopFiltersModal(open) {
            this.onFilterPanelToggle(open, true);
            if (open && this.datePreset === 'pick') this.$nextTick(() => this.mountDatePickers());
        },
        // A tablet turned with its filters open: they move to the other panel. The stylesheet hid
        // the one that was open, and the page stayed locked behind nothing.
        isNarrow(narrow) {
            if (! this.showFiltersDrawer && ! this.showDesktopFiltersModal) return;
            this.showFiltersDrawer = narrow;
            this.showDesktopFiltersModal = ! narrow;
        },
    },
    methods: {
        commaBreak(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML.replace(/ , /g, '<br>');
        },
        matchesFrequency(event, date) {
            const dateStr = date.getFullYear() + '-' +
                String(date.getMonth() + 1).padStart(2, '0') + '-' +
                String(date.getDate()).padStart(2, '0');

            // Exclude dates have highest priority
            if (event.recurring_exclude_dates && event.recurring_exclude_dates.length > 0
                && event.recurring_exclude_dates.includes(dateStr)) {
                return false;
            }

            // Include dates bypass pattern checks
            if (event.recurring_include_dates && event.recurring_include_dates.length > 0
                && event.recurring_include_dates.includes(dateStr)) {
                return true;
            }

            return this.matchesFrequencyPattern(event, date);
        },
        matchesFrequencyPattern(event, date) {
            const frequency = event.recurring_frequency || 'weekly';
            const dayOfWeek = date.getDay();

            switch (frequency) {
                case 'daily':
                    return true;

                case 'weekly':
                    return event.days_of_week && event.days_of_week[dayOfWeek] === '1';

                case 'every_n_weeks': {
                    if (!event.days_of_week || event.days_of_week[dayOfWeek] !== '1') return false;
                    const interval = event.recurring_interval || 2;
                    const startDate = new Date(event.start_date + 'T00:00:00');
                    // Get start of week (Sunday) for both dates
                    const startWeek = new Date(startDate);
                    startWeek.setDate(startWeek.getDate() - startWeek.getDay());
                    const dateWeek = new Date(date);
                    dateWeek.setDate(dateWeek.getDate() - dateWeek.getDay());
                    const daysDiff = Math.round((dateWeek - startWeek) / (1000 * 60 * 60 * 24));
                    const weeksDiff = Math.floor(daysDiff / 7);
                    return weeksDiff % interval === 0;
                }

                case 'monthly_date': {
                    const startDate = new Date(event.start_date + 'T00:00:00');
                    return date.getDate() === startDate.getDate();
                }

                case 'monthly_weekday': {
                    const startDate = new Date(event.start_date + 'T00:00:00');
                    const nthWeekday = Math.ceil(startDate.getDate() / 7);
                    const targetDayOfWeek = startDate.getDay();
                    const dateNthWeekday = Math.ceil(date.getDate() / 7);
                    return date.getDay() === targetDayOfWeek && dateNthWeekday === nthWeekday;
                }

                case 'yearly': {
                    const startDate = new Date(event.start_date + 'T00:00:00');
                    return date.getMonth() === startDate.getMonth() && date.getDate() === startDate.getDate();
                }

                default:
                    return event.days_of_week && event.days_of_week[dayOfWeek] === '1';
            }
        },
        countOccurrencesForFrequency(event, startDate, checkDate) {
            const frequency = event.recurring_frequency || 'weekly';
            let count = 0;

            switch (frequency) {
                case 'daily': {
                    const diffTime = checkDate.getTime() - startDate.getTime();
                    count = Math.floor(diffTime / (1000 * 60 * 60 * 24)) + 1;
                    break;
                }

                case 'monthly_date': {
                    const current = new Date(startDate);
                    while (current <= checkDate) {
                        count++;
                        current.setMonth(current.getMonth() + 1);
                    }
                    break;
                }

                case 'monthly_weekday': {
                    const nthWeekday = Math.ceil(startDate.getDate() / 7);
                    const targetDayOfWeek = startDate.getDay();
                    const current = new Date(startDate);
                    current.setDate(1);
                    while (current <= checkDate) {
                        const targetMonth = current.getMonth();
                        let found = 0;
                        const candidate = new Date(current);
                        while (candidate.getMonth() === targetMonth) {
                            if (candidate.getDay() === targetDayOfWeek) {
                                found++;
                                if (found === nthWeekday) {
                                    if (candidate >= startDate && candidate <= checkDate) {
                                        count++;
                                    }
                                    break;
                                }
                            }
                            candidate.setDate(candidate.getDate() + 1);
                        }
                        // Move to next month
                        current.setMonth(current.getMonth() + 1);
                        current.setDate(1);
                    }
                    break;
                }

                case 'yearly': {
                    const current = new Date(startDate);
                    while (current <= checkDate) {
                        count++;
                        current.setFullYear(current.getFullYear() + 1);
                    }
                    break;
                }

                case 'every_n_weeks': {
                    const interval = event.recurring_interval || 2;
                    const current = new Date(startDate);
                    while (current <= checkDate) {
                        const startWeek = new Date(startDate);
                        startWeek.setDate(startWeek.getDate() - startWeek.getDay());
                        const currentWeek = new Date(current);
                        currentWeek.setDate(currentWeek.getDate() - currentWeek.getDay());
                        const daysDiff = Math.round((currentWeek - startWeek) / (1000 * 60 * 60 * 24));
                        const weeksDiff = Math.floor(daysDiff / 7);
                        if (weeksDiff % interval === 0 && event.days_of_week && event.days_of_week[current.getDay()] === '1') {
                            count++;
                        }
                        current.setDate(current.getDate() + 1);
                    }
                    break;
                }

                case 'weekly':
                default: {
                    const current = new Date(startDate);
                    while (current <= checkDate) {
                        if (event.days_of_week && event.days_of_week[current.getDay()] === '1') {
                            count++;
                        }
                        current.setDate(current.getDate() + 1);
                    }
                    break;
                }
            }

            // Adjust count for include/exclude dates
            if (event.recurring_exclude_dates && event.recurring_exclude_dates.length > 0) {
                event.recurring_exclude_dates.forEach(excludeDateStr => {
                    const excludeDate = new Date(excludeDateStr + 'T00:00:00');
                    if (excludeDate >= startDate && excludeDate <= checkDate
                        && this.matchesFrequencyPattern(event, excludeDate)) {
                        count--;
                    }
                });
            }

            if (event.recurring_include_dates && event.recurring_include_dates.length > 0) {
                event.recurring_include_dates.forEach(includeDateStr => {
                    const includeDate = new Date(includeDateStr + 'T00:00:00');
                    if (includeDate >= startDate && includeDate <= checkDate
                        && !this.matchesFrequencyPattern(event, includeDate)) {
                        count++;
                    }
                });
            }

            return Math.max(0, count);
        },
        getEventDotColor(event) {
            if (event.category_color) return event.category_color;
            if (!event.group_id) return null;
            const group = this.groups.find(g => g.id === event.group_id);
            return group && group.color ? group.color : null;
        },
        playVideo(key) {
            this.playingVideo = this.playingVideo === key ? null : key;
        },
        showMoreListRows() {
            this.listRowLimit += 200;
        },
        // The next rows, as the end of the list comes near (the sentinel in role/partials/
        // list-more, watched by listGrowObserver): never past listAutoUntil, so how far the list
        // runs by itself is what it drew at once before.
        growListRows() {
            if (this.listRowLimit < this.listAutoUntil) {
                this.listRowLimit = Math.min(this.listAutoUntil, this.listRowLimit + 40);
                // The sentinel is the same element after the draw, and an observer only speaks
                // when reach CHANGES: one still in reach would never grow the list again.
                this.listSentinelSeen = null;
                this.$nextTick(() => this.watchListSentinel());
            }
        },
        // Watch the sentinel the last draw left (there is at most one on screen, the list's).
        // Observing an element reports it at once, so a sentinel still in reach after a growth
        // grows the list again, until the list runs past the screen or reaches listAutoUntil.
        // "Past events" pressed: open or fold the past rows, and watch the sentinel the open
        // rows bring, so they grow as the end of the list comes near.
        // The button pressed is replaced by its twin (folded at the end of the coming rows, open
        // above the past ones), so focus goes to the twin, and a fold brings it into view: the
        // rows the visitor was reading are gone from under them.
        togglePast() {
            this.pastOpen = !this.pastOpen;
            this.listSentinelSeen = null;
            this.$nextTick(() => {
                this.watchListSentinel();
                const twin = document.querySelector('.gk-past-toggle');
                if (twin) {
                    twin.focus({ preventScroll: true });
                    if (!this.pastOpen) twin.scrollIntoView({ block: 'nearest' });
                }
            });
        },
        growPastRows() {
            if (this.hasMorePastRows) {
                this.pastRowLimit += 40;
                this.listSentinelSeen = null;
                this.$nextTick(() => this.watchListSentinel());
            }
        },
        // Watch the sentinels the last draw left: the upcoming rows' (role/partials/list-more)
        // and the past rows' at the end of the list. Skipped when they are the same elements as
        // last time, as most redraws leave them.
        watchListSentinel() {
            if (!this.listGrowObserver) { return; }
            const seen = Array.from(document.querySelectorAll('[data-list-sentinel]'));
            if (this.listSentinelSeen && seen.length === this.listSentinelSeen.length && seen.every((el, i) => el === this.listSentinelSeen[i])) { return; }
            this.listGrowObserver.disconnect();
            this.listSentinelSeen = seen;
            seen.forEach(el => this.listGrowObserver.observe(el));
        },
        // Where the list is being left: how far down, how many rows, the phone month's day.
        // Kept for this tab only, under this page's own address (filters are in the address).
        listMemoryKey() {
            return 'es_list_' + window.location.pathname + window.location.search;
        },
        rememberList() {
            try {
                // A venue, Free, Online and a search are not in the address (a city and dates
                // are), so Back returns the list WITHOUT them: a place measured in the narrowed
                // list would land somewhere else in the full one. Then nothing is kept and Back
                // opens at the top.
                if (this.selectedVenue || this.showFreeOnly || this.showOnlineOnly || this.isSearching) {
                    sessionStorage.removeItem(this.listMemoryKey());
                    return;
                }
                sessionStorage.setItem(this.listMemoryKey(), JSON.stringify({
                    y: Math.round(window.scrollY), limit: this.listRowLimit, pastLimit: Number.isFinite(this.pastRowLimit) ? this.pastRowLimit : 0, pastOpen: this.pastOpen, day: this.phoneDay, past: this.phoneShowPast, at: Date.now(),
                }));
            } catch (e) {}
        },
        // Only when the page is come BACK to (the browser's Back or Forward), never on a fresh
        // visit or a reload, and only for half an hour.
        recallList() {
            try {
                const entry = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
                const left = JSON.parse(sessionStorage.getItem(this.listMemoryKey()) || 'null');
                if (entry && entry.type === 'back_forward' && left && Date.now() - left.at < 30 * 60 * 1000) {
                    this.listToRestore = left;
                }
            } catch (e) {}
        },
        // Try the load again: the button on the failed-load notice, and the browser's `online`
        // event. The same choice mounted() makes between the list's payload and the month's.
        retryLoad() {
            if (this.isLoadingEvents) {
                return;
            }
            this.isLoadingEvents = true;
            if (this.currentView === 'list') {
                this.fetchCalendarEvents({ skipMonthFilter: true });
            } else {
                this.fetchCalendarEventsForMonth(this.pageMonth, this.pageYear);
            }
        },
        toggleView(view) {
            this.currentView = view;
            this.updatePanelWrapper(view);
            this.updateOuterContainers(view);
            if (this.subdomain) {
                try {
                    localStorage.setItem('es_view_' + this.subdomain, view);
                } catch (e) {
                    // localStorage not available
                }
            }

            if (view === 'list' && !this.listDataLoaded) {
                // The list needs the wide (row-capped) upcoming set, not just the current month grid.
                this.isLoadingEvents = true;
                this.fetchCalendarEvents({ skipMonthFilter: true });
            } else if (view === 'calendar' && this.listDataLoaded) {
                this.listDataLoaded = false;
                this.isLoadingEvents = true;
                this.fetchCalendarEventsForMonth(this.pageMonth, this.pageYear);
            } else if (this.loadFailed) {
                // Neither branch above loads anything when the LIST's load was the one that
                // failed, so "Failed to load data" used to stay above a month that had loaded
                // fine. Load for the view just chosen; success takes the notice down.
                this.retryLoad();
            }
        },
        updatePanelWrapper(view) {
            const wrapper = document.getElementById('gp-calendar');
            if (wrapper) {
                if (view === 'list') {
                    wrapper.classList.add('calendar-panel-border-transparent');
                    wrapper.classList.remove('calendar-panel-border');
                    wrapper.style.paddingLeft = '0';
                    wrapper.style.paddingRight = '0';
                    wrapper.style.paddingTop = '0';
                    wrapper.style.paddingBottom = '0';
                } else {
                    wrapper.classList.remove('calendar-panel-border-transparent');
                    wrapper.classList.add('calendar-panel-border');
                    wrapper.style.paddingLeft = '';
                    wrapper.style.paddingRight = '';
                    wrapper.style.paddingTop = '';
                    wrapper.style.paddingBottom = '';
                }
            }
        },
        updateOuterContainers(view, animate = true) {
            const maxWidth = view === 'list' ? '56rem' : '200rem';
            // The next-event card (role/show-guest) is told which view is on: it leads the
            // month, and stands aside in the list view at every width.
            const leadWrap = document.querySelector('[data-lead-wrap]');
            if (leadWrap) { leadWrap.dataset.view = view; }
            document.querySelectorAll('[data-view-width]').forEach(el => {
                const prevMaxWidth = el.style.maxWidth;
                el.style.maxWidth = maxWidth;
                if (animate) {
                    const anim = view === 'calendar' ? 'view-toggle-bounce-expand' : 'view-toggle-bounce-shrink';
                    const playBounce = () => {
                        el.style.animation = 'none';
                        el.offsetHeight;
                        el.style.animation = anim + ' 0.4s ease-out';
                        el.addEventListener('animationend', function handler() {
                            el.style.animation = '';
                            el.removeEventListener('animationend', handler);
                        });
                    };
                    if (view === 'calendar' || prevMaxWidth === maxWidth) {
                        playBounce();
                    } else {
                        el.addEventListener('transitionend', function handler(e) {
                            if (e.propertyName !== 'max-width') return;
                            el.removeEventListener('transitionend', handler);
                            playBounce();
                        });
                    }
                }
            });
            // The view switch in the schedule's header says which view is on; how a pressed
            // button looks is the stylesheet's (partials/guest-kit-styles, .gk-head-seg-btn).
            ['list', 'calendar'].forEach((name) => {
                const btn = document.getElementById('toggle-' + name + '-btn');
                if (btn) { btn.setAttribute('aria-pressed', view === name ? 'true' : 'false'); }
            });
        },
        getHeaderImage(event) {
            if (event.venue_header_image) return event.venue_header_image;
            if (event.talent && event.talent.length > 0) {
                for (const t of event.talent) {
                    if (t.header_image) return t.header_image;
                }
            }
            return null;
        },
        formatDuration(hours) {
            if (!hours) return '';
            const labels = this.durationLabels;
            if (hours >= 24) {
                const days = Math.floor(hours / 24);
                const remainingHours = Math.round(hours % 24);
                if (remainingHours > 0) return `${days} ${labels.d} ${remainingHours} ${labels.h}`;
                return `${days} ${labels.d}`;
            }
            const totalMinutes = Math.round(hours * 60);
            const h = Math.floor(totalMinutes / 60);
            const m = totalMinutes % 60;
            if (h > 0 && m > 0) return `${h} ${labels.h} ${m} ${labels.m}`;
            if (h > 0) return `${h} ${labels.h}`;
            return `${m} ${labels.m}`;
        },
        clearFilters() {
            this.selectedGroup = '';
            this.selectedCategory = '';
            this.showOnlineOnly = false;
            this.selectedVenue = '';
            this.selectedCity = '';
            this.showFreeOnly = false;
            this.selectedCustomFields = Object.fromEntries(this.filterCustomFields.map(f => [f.key, '']));
            this.clearSearch();
            this.setDatePreset('');
        },
        // Whether an event can have a day in the range: a one-off or a run of days by its own
        // dates; a series is decided per occurrence (datedOccurrences()), so it is let through here.
        eventMayFallInRange(event) {
            if (event.days_of_week && event.days_of_week.length > 0) return true;
            const start = event.local_date || event.start_date || '';
            const end = event.local_end_date || start;
            return !start || (start <= (this.dateTo || this.dateFrom) && end >= this.dateFrom);
        },
        // The Y-m-d of a day counted from today on the schedule's clock.
        scheduleDayPlus(from, days) {
            const [y, m, d] = from.split('-').map(Number);
            const day = new Date(Date.UTC(y, m - 1, d + days));
            return day.toISOString().slice(0, 10);
        },
        // A button of the When section: the days it stands for, on the schedule's clock. The
        // weekend is the schedule's (weekendDays, from its own language, not the one a visitor
        // reads it in): Friday to Sunday, Thursday to Saturday for a Hebrew schedule, as its
        // nights out are counted there, and Friday and Saturday for an Arabic one.
        setDatePreset(id) {
            const today = this.scheduleDay(0);
            this.datePreset = id;
            if (id === '') {
                this.dateFrom = ''; this.dateTo = '';
            } else if (id === 'today') {
                this.dateFrom = today; this.dateTo = today;
            } else if (id === 'tomorrow') {
                this.dateFrom = this.scheduleDayPlus(today, 1); this.dateTo = this.dateFrom;
            } else if (id === 'week') {
                this.dateFrom = today; this.dateTo = this.scheduleDayPlus(today, 6);
            } else if (id === 'month') {
                this.dateFrom = today; this.dateTo = this.lastDayOfMonth(today);
            } else if (id === 'weekend') {
                const days = this.weekendDays;
                const [y, m, d] = today.split('-').map(Number);
                const dow = new Date(Date.UTC(y, m - 1, d)).getUTCDay();
                const into = days.indexOf(dow);
                const ahead = into >= 0 ? 0 : (days[0] - dow + 7) % 7;
                this.dateFrom = this.scheduleDayPlus(today, ahead);
                this.dateTo = this.scheduleDayPlus(this.dateFrom, days.length - 1 - Math.max(into, 0));
            } else if (id === 'pick') {
                this.pickerMonth = (this.dateFrom || today).slice(0, 7);
                this.$nextTick(() => {
                    this.mountDatePickers();
                    const box = [...document.querySelectorAll('.flt-cal')].find(el => el.getClientRects().length > 0);
                    if (box) box.scrollIntoView({ block: 'nearest' });
                });
            }
        },
        // The last day of the month a Y-m-d is in.
        lastDayOfMonth(date) {
            const [y, m] = date.split('-').map(Number);
            return new Date(Date.UTC(y, m, 0)).toISOString().slice(0, 10);
        },
        // "All of March": the whole month the calendar shows, from today when it is this one.
        pickWholeMonth() {
            const today = this.scheduleDay(0);
            const month = this.pickerMonth || today.slice(0, 7);
            const last = this.lastDayOfMonth(month + '-01');
            if (last < today) return;
            this.datePreset = 'pick';
            this.dateFrom = month + '-01' < today ? today : month + '-01';
            this.dateTo = last;
            document.querySelectorAll('[data-date-pick]').forEach(el => {
                if (el._flatpickr) el._flatpickr.setDate(this.pickedDays, false);
            });
        },
        // Dates from an address (?when= for a button, ?start=&end= for days picked), as the server
        // or the browser's Back read them. A button is worked out again from today, so a shared
        // "this weekend" is always the coming one; days already over are left out of a range,
        // and a range that is all over is none.
        applyDates(dates) {
            const d = dates || {};
            const presets = ['today', 'tomorrow', 'weekend', 'week', 'month'];
            if (presets.includes(d.when)) {
                this.setDatePreset(d.when);
                return;
            }
            const today = this.scheduleDay(0);
            const to = this.isDay(d.to) ? d.to : '';
            if (!this.isDay(d.from) || (to && to < today)) {
                if (this.datePreset || this.dateFrom) this.setDatePreset('');
                return;
            }
            const from = d.from < today ? today : d.from;
            this.datePreset = 'pick';
            this.dateFrom = from;
            this.dateTo = to && to > from ? to : from;
            this.pickerMonth = from.slice(0, 7);
        },
        isDay(value) {
            return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
        },
        // [param, value] pairs for the dates chosen: ?when= for a button, ?start=&end= for days.
        // Never ?from=: that is the curator the visitor came from (scheduleLink()), which the
        // header's way back reads.
        dateUrlParams() {
            if (!this.dateFrom) return [];
            if (this.datePreset && this.datePreset !== 'pick') return [['when', this.datePreset]];
            return [['start', this.dateFrom], ['end', this.dateTo || this.dateFrom]];
        },
        // The dates an address names, for applyDates(). A ?from= that is a day is an address
        // written before the dates had names of their own; any other ?from= is a curator.
        datesInAddress(params) {
            const old = !params.has('start') && this.isDay(params.get('from'));
            return { when: params.get('when'), from: params.get(old ? 'from' : 'start'), to: params.get(old ? 'to' : 'end') };
        },
        // A pill above the list opens the filter panel on its own section (the dialog on a
        // laptop, the drawer on a phone): no popover of its own.
        openFilterSection(section) {
            this.filterFocusSection = section;
            if (this.isNarrow) {
                this.showFiltersDrawer = true;
            } else {
                this.showDesktopFiltersModal = true;
            }
        },
        // Where focus goes in a panel a pill opened: the city's select, or the When button that
        // is pressed (the first one otherwise), brought into view.
        focusFilterSection(desktop) {
            const section = this.filterFocusSection;
            this.filterFocusSection = '';
            const suffix = desktop ? 'd' : 'm';
            let target = null;
            if (section === 'city') {
                target = document.getElementById('filter-city-' + suffix);
            } else if (section === 'when') {
                const group = document.getElementById('filter-when-group-' + suffix);
                target = group && (group.querySelector('[aria-pressed="true"]') || group.querySelector('button'));
            }
            if (!target) return false;
            target.scrollIntoView({ block: 'center' });
            target.focus({ preventScroll: true });
            return true;
        },
        // The calendar of "Choose dates", drawn inside the panel (inline), as a range: one day
        // pressed is that day, a second one ends the range. One per panel that is open.
        mountDatePickers() {
            if (!window.flatpickr) return;
            const locales = window.flatpickrLocales || {};
            document.querySelectorAll('[data-date-pick]').forEach(el => {
                // A panel still open from before shows the days chosen since, not the old range.
                if (el._flatpickr) {
                    el._flatpickr.setDate(this.pickedDays, false);
                    return;
                }
                window.flatpickr(el, {
                    inline: true,
                    mode: 'range',
                    // The month's name as text: the page's own rules for a select (padding and an
                    // arrow of their own) ran it into the year and the arrows.
                    monthSelectorType: 'static',
                    dateFormat: 'Y-m-d',
                    minDate: this.scheduleDay(0),
                    defaultDate: this.pickedDays.length ? this.pickedDays : null,
                    locale: locales[this.languageCode] || locales[String(this.languageCode).split('-')[0]] || 'default',
                    onChange: (dates, str, fp) => {
                        if (!dates.length) return;
                        this.dateFrom = fp.formatDate(dates[0], 'Y-m-d');
                        this.dateTo = fp.formatDate(dates[dates.length - 1], 'Y-m-d');
                    },
                    // "All of <month>" follows the month on screen.
                    onReady: (dates, str, fp) => { this.pickerMonth = this.pickerMonthOf(fp); },
                    onMonthChange: (dates, str, fp) => { this.pickerMonth = this.pickerMonthOf(fp); },
                    onYearChange: (dates, str, fp) => { this.pickerMonth = this.pickerMonthOf(fp); },
                });
            });
        },
        pickerMonthOf(fp) {
            return fp.currentYear + '-' + String(fp.currentMonth + 1).padStart(2, '0');
        },
        // Cancels a pending debounce too, or the text just cleared would come back 150ms later.
        clearSearch() {
            clearTimeout(this.searchDebounceTimer);
            this.searchDebounceTimer = null;
            this.searchInput = '';
            this.searchQuery = '';
        },
        // How every custom field value is compared: trimmed, inner whitespace collapsed, and
        // lowercased, so text typed by hand ("Room A", "room a ") still lands on one option.
        normKey(value) {
            if (value === null || value === undefined) return '';
            return String(value).trim().replace(/\s+/g, ' ').toLowerCase();
        },
        // An event's values for one filter field, normalized. A multiselect is stored as the
        // comma-joined "A, B" (Role::sanitizeCustomFieldValues()), so it is split into its
        // options; a dropdown or text value is kept whole. String() because an AI-parsed value
        // is not guaranteed to be a string, and .trim() on anything else would throw and take
        // the whole calendar down with it.
        customFieldValuesOf(event, field) {
            const raw = (event.custom_field_values || {})[field.key];
            if (raw === null || raw === undefined || raw === '') return [];
            if (field.type === 'multiselect') {
                return String(raw).split(',').map(v => this.normKey(v)).filter(v => v !== '');
            }
            const key = this.normKey(raw);
            return key === '' ? [] : [key];
        },
        matchesCustomFields(event, exceptKey = null) {
            for (const field of this.filterCustomFields) {
                if (field.key === exceptKey) continue;
                const selected = this.selectedCustomFields[field.key];
                if (!selected) continue;
                if (!this.customFieldValuesOf(event, field).includes(selected)) return false;
            }
            return true;
        },
        // Accent- and case-insensitive: "cafe" finds "Café".
        searchFold(text) {
            if (text === null || text === undefined) return '';
            return String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        },
        buildSearchHaystack(event) {
            const parts = [event.name, event.short_description, event.venue_name, event.category_name || (event.category_id ? this.categories[event.category_id] : '')];
            (event.talent || []).forEach(t => parts.push(t && t.name));
            (event.parts || []).forEach(p => parts.push(p && p.name));
            const values = event.custom_field_values || {};
            Object.entries(this.searchableCustomFields || {}).forEach(([key, conf]) => {
                const raw = values[key];
                if (raw === null || raw === undefined || raw === '') return;
                parts.push(raw);
                // The translated option labels too, so a visitor reading the English version can
                // search for the words they are actually looking at.
                const map = (conf && conf.optionsMap) || {};
                String(raw).split(',').forEach(v => {
                    const translated = map[v.trim()];
                    if (translated) parts.push(translated);
                });
            });
            return this.searchFold(parts.filter(p => p !== null && p !== undefined && p !== '').map(p => String(p)).join('\n'));
        },
        matchesSearch(event) {
            if (!this.isSearching) return true;
            const haystack = this.searchHaystacks[event.id] ?? this.buildSearchHaystack(event);
            return this.searchTokens.every(token => haystack.includes(token));
        },
        // The one filter predicate. Every list, grid cell and count goes through here, so they
        // cannot disagree about what a filter means. `except` leaves one filter out, for the
        // counts beside that filter's own options.
        passesFilters(event, except = {}) {
            if (!except.group && this.selectedGroupObj && event.group_id !== this.selectedGroupObj.id) {
                return false;
            }
            if (!except.category && this.selectedCategory && event.category_id != this.selectedCategory) {
                return false;
            }
            if (this.showOnlineOnly && !event.is_online) {
                return false;
            }
            if (!except.venue && this.selectedVenue && event.venue_subdomain !== this.selectedVenue) {
                return false;
            }
            if (!except.city && this.selectedCity && event.venue_city_key !== this.selectedCity) {
                return false;
            }
            if (this.showFreeOnly && !event.is_free) {
                return false;
            }
            if (!this.matchesCustomFields(event, except.customField || null)) {
                return false;
            }
            return this.matchesSearch(event);
        },
        // [param, value] pairs for the active custom field filters that have a stable index. The
        // value is the option's own spelling where it is known ("Room A"), not the lowercased key.
        customFieldUrlParams() {
            const pairs = [];
            this.filterCustomFields.forEach(field => {
                const selected = this.selectedCustomFields[field.key];
                if (!field.index || !selected) return;
                const option = (this.availableCustomFieldOptions[field.key] || []).find(o => o.key === selected);
                pairs.push(['custom_' + field.index, option ? option.value : selected]);
            });
            return pairs;
        },
        // Mirrors the category and custom field filters into the address bar, so the page a
        // visitor copies or reloads is the page they are looking at. replaceState, not
        // pushState: a filter change is not a place to go Back to, and passing history.state on
        // keeps navigateMonth()'s { month, year } for the popstate handler. The sub-schedule is
        // the path and is written by updateUrlWithGroup().
        syncFiltersToUrl() {
            if (this.route !== 'guest' || this.embed || this.restoringFiltersFromUrl) {
                return;
            }
            const url = new URL(window.location);
            if (this.selectedCategory) {
                url.searchParams.set('category', this.selectedCategory);
            } else {
                url.searchParams.delete('category');
            }
            if (this.selectedCity) {
                url.searchParams.set('city', this.selectedCity);
            } else {
                url.searchParams.delete('city');
            }
            // Kept while the month is shown, as the value is, for when the list comes back.
            ['when', 'start', 'end'].forEach(name => url.searchParams.delete(name));
            if (this.isDay(url.searchParams.get('from'))) ['from', 'to'].forEach(name => url.searchParams.delete(name));
            this.dateUrlParams().forEach(([name, value]) => url.searchParams.set(name, value));
            for (let i = 1; i <= 10; i++) {
                url.searchParams.delete('custom_' + i);
            }
            this.customFieldUrlParams().forEach(([name, value]) => url.searchParams.set(name, value));
            if (url.toString() !== window.location.href) {
                window.history.replaceState(window.history.state, '', url.toString());
            }
        },
        // The popstate half of syncFiltersToUrl(): Back/Forward lands on a URL whose filters
        // should be the ones shown. The flag keeps the watchers from writing the URL straight back.
        // The sub-schedule is restored too, from the path (or ?schedule=): restoring a category
        // without it can pair the category with a sub-schedule that has none of its events.
        readFiltersFromUrl() {
            const params = new URLSearchParams(window.location.search);
            this.restoringFiltersFromUrl = true;

            const path = window.location.pathname;
            const base = this.guestBasePath || '';
            const rest = path.startsWith(base) ? path.slice(base.length) : '';
            let segment = rest.replace(/^\/+/, '').split('/')[0] || '';
            // decodeURIComponent throws on a malformed "%" sequence; an unknown slug is dropped below anyway.
            try { segment = decodeURIComponent(segment); } catch (e) { segment = ''; }
            let slug = segment || params.get('schedule') || '';
            if (slug && !this.groups.some(g => g.slug === slug)) slug = '';
            this.selectedGroup = slug;

            this.selectedCategory = params.get('category') || '';
            this.selectedCity = this.normKey((params.get('city') || '').slice(0, 255));
            this.applyDates(this.datesInAddress(params));
            const selection = {};
            this.filterCustomFields.forEach(field => {
                // A field without an index has no URL param, so the address says nothing about
                // it: keep what is selected rather than clearing it on every Back.
                if (!field.index) {
                    selection[field.key] = this.selectedCustomFields[field.key] || '';
                    return;
                }
                const raw = params.get('custom_' + field.index);
                let key = raw ? this.normKey(raw.slice(0, this.filterParamMaxLength)) : '';
                if (key && field.type !== 'string' && !(field.options || []).some(o => this.normKey(o) === key)) {
                    key = '';
                }
                selection[field.key] = key;
            });
            this.selectedCustomFields = selection;
            this.$nextTick(() => { this.restoringFiltersFromUrl = false; });
        },
        // The Clipboard API only exists in a secure context, so a plain-HTTP selfhost install (or
        // a denied permission) falls back to a hidden textarea and execCommand('copy'), the same
        // way the schedule editor's copy buttons do.
        copyFilterLink() {
            const url = this.shareableFilterUrl;
            if (!url) return;
            const done = () => {
                this.linkCopied = true;
                clearTimeout(this.linkCopiedTimer);
                this.linkCopiedTimer = setTimeout(() => { this.linkCopied = false; }, 2000);
            };
            const fallback = () => {
                const textarea = document.createElement('textarea');
                textarea.value = url;
                textarea.setAttribute('readonly', '');
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                try { if (document.execCommand('copy')) done(); } catch (err) {}
                document.body.removeChild(textarea);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done).catch(fallback);
            } else {
                fallback();
            }
        },
        // Removing a chip can remove the row it sits in; focus then goes back to the Filters
        // button rather than falling to <body>.
        removeFilterChip(chip) {
            chip.clear();
            this.$nextTick(() => {
                if (this.narrowingFilterCount === 0) this.focusFiltersOpener();
            });
        },
        focusFiltersOpener() {
            this.$nextTick(() => {
                const candidates = ['hero-filters-btn', 'hero-filters-btn-mobile']
                    .map(id => document.getElementById(id))
                    .filter(el => el && el.offsetParent !== null);
                if (candidates.length) candidates[0].focus();
            });
        },
        closeFilterPanels() {
            this.showFiltersDrawer = false;
            this.showDesktopFiltersModal = false;
        },
        // Focus goes into the panel on open and back to whatever opened it on close. The search
        // box takes focus only in the desktop modal: in the phone drawer it would pop the keyboard
        // up over the filters the visitor opened the sheet to see.
        onFilterPanelToggle(open, desktop) {
            const anyOpen = this.showFiltersDrawer || this.showDesktopFiltersModal;
            document.body.style.overflow = anyOpen ? 'hidden' : '';
            if (open) {
                this.filterPanelFew = ! this.dateFilterOffered && this.filterFieldCount() < 2;
                if (! this.filterPanelOpener) {
                    this.filterPanelOpener = document.activeElement && document.activeElement !== document.body ? document.activeElement : null;
                }
                this.$nextTick(() => {
                    if (this.filterFocusSection && this.focusFilterSection(desktop)) return;
                    // The search box only with a real pointer: a tablet opens the desktop modal too,
                    // and focusing a text box there pops the keyboard over the filters.
                    const finePointer = window.matchMedia && window.matchMedia('(pointer: fine)').matches;
                    const target = desktop
                        ? (finePointer ? this.$refs.desktopFilterSearch : this.$refs.desktopFilterPanel)
                        : this.$refs.mobileFilterPanel;
                    if (target && target.focus) target.focus();
                });
                return;
            }
            // Moved to the other panel, not closed.
            if (anyOpen) return;
            const opener = this.filterPanelOpener;
            this.filterPanelOpener = null;
            if (opener && opener.focus && document.body.contains(opener)) {
                opener.focus();
            }
        },
        // How many selects and switches the panel shows. Asked as it opens and kept until it closes:
        // the choices change as filters apply, and the dialog must not change width under a hand.
        filterFieldCount() {
            const custom = this.filterCustomFields.filter(f => (this.availableCustomFieldOptions[f.key] || []).length > 1 || this.selectedCustomFields[f.key]);
            return [this.groups.length > 1, this.availableCategories.length > 1, this.cityFilterShown, this.uniqueVenues.length > 1, this.hasFreeEvents, this.hasOnlineEvents]
                .filter(Boolean).length + custom.length;
        },
        // Tab goes round inside the panel: what is behind it cannot be seen or used.
        keepFocusInFilters(event) {
            const panel = event.currentTarget;
            const stops = [...panel.querySelectorAll('button, input, select, a[href]')]
                .filter(el => ! el.disabled && el.tabIndex >= 0 && el.getClientRects().length > 0);
            if (! stops.length) return;
            const first = stops[0], last = stops[stops.length - 1], at = document.activeElement;
            if (event.shiftKey && (at === first || at === panel)) {
                event.preventDefault();
                last.focus();
            } else if (! event.shiftKey && at === last) {
                event.preventDefault();
                first.focus();
            }
        },
        // The button goes with the filters it clears, so focus is handed to the panel.
        clearFiltersInPanel(event) {
            const panel = event.currentTarget.closest('[role="dialog"]');
            this.clearFilters();
            if (panel) panel.focus();
        },
        // Enter applies the search and gets out of the way: on a phone the keyboard plus the
        // sheet otherwise cover every result the search just found.
        onSearchEnter(event) {
            clearTimeout(this.searchDebounceTimer);
            this.searchQuery = this.searchInput;
            if (event && event.target) event.target.blur();
            this.closeFilterPanels();
        },
        // Escape in the box clears it first; a second Escape (or one on an empty box) closes.
        onSearchEscape() {
            if (this.searchInput) {
                this.clearSearch();
                return;
            }
            this.closeFilterPanels();
        },
        getEventsForDate(dateStr) {
            // Use the pre-calculated events map from the backend
            if (this.eventsMap[dateStr]) {
                const eventIds = this.eventsMap[dateStr];
                return this.filteredEvents.filter(event => {
                    return eventIds.includes(event.id);
                }).sort((a, b) => this.compareSameDay(a, b, dateStr));
            }
            return [];
        },
        updateEventIdsInViewedMonth(rawEventsMap) {
            const ids = new Set();
            for (const dateStr in rawEventsMap) {
                if (rawEventsMap[dateStr]) {
                    rawEventsMap[dateStr].forEach(id => ids.add(id));
                }
            }
            this.eventIdsInViewedMonth = Array.from(ids);
        },
        isEventVisible(event) {
            return this.passesFilters(event);
        },
        // A day of the phone's month: fold the month to a line and bring that day's rows up.
        pickPhoneDay(date) {
            if (!this.embed && date < this.scheduleDay(0)) { this.phoneShowPast = true; }
            this.phoneDay = date;
            // The pressed day is gone with the month it was in: focus goes to the line the
            // month folded to, which is what brings the month back.
            this.$nextTick(() => {
                if (this.$refs.phoneFold) { this.$refs.phoneFold.focus({ preventScroll: true }); }
                // In an embed the day is already right under the line (phoneGroups()), and
                // scrolling to it would move the page around the frame.
                if (this.embed) { return; }
                const panel = document.getElementById('gk-day-' + date);
                if (panel) { panel.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
            });
        },
        // The month again, with focus on the day that had been picked.
        unfoldPhoneMonth() {
            const date = this.phoneDay;
            this.phoneDay = '';
            this.$nextTick(() => {
                const day = date ? document.querySelector('[data-phone-month] [data-day="' + date + '"]') : null;
                if (day) { day.focus({ preventScroll: true }); }
            });
        },
        pickQuickChip(value, clickEvent) {
            if (this.quickChipKind === 'group') {
                this.selectedGroup = value;
            } else {
                this.selectedCategory = value;
            }
            // An embed shows a picked day alone: the month comes back, or a chip with nothing on
            // that day left an empty frame.
            if (this.embed) { this.phoneDay = ''; this.embedMonthRows = EMBED_MONTH_ROWS; }
            // The chosen chip is brought into view: in a row that scrolls sideways, one picked
            // at its edge was half off the screen.
            const chip = clickEvent && clickEvent.currentTarget;
            if (chip && chip.scrollIntoView) {
                this.$nextTick(() => chip.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }));
            }
        },
        // Today's date, or a day from it, where the schedule is (userTimezone is the schedule's
        // zone, the one the rows are bucketed into days by), read as the heading is drawn.
        scheduleDay(offset) {
            const there = this.userTimezone ? new Date(new Date().toLocaleString('en-US', { timeZone: this.userTimezone })) : new Date();
            there.setDate(there.getDate() + offset);
            return there.getFullYear() + '-' + String(there.getMonth() + 1).padStart(2, '0') + '-' + String(there.getDate()).padStart(2, '0');
        },
        dayEventCount(n) {
            return this.dayEventCounts[n] || this.dayEventCounts[60].replace('60', n);
        },
        dayWord(dateStr) {
            if (dateStr === this.scheduleDay(0)) return this.dayWords.today;
            if (dateStr === this.scheduleDay(1)) return this.dayWords.tomorrow;
            return '';
        },
        // The day a row's tickets are sold under. A series: the occurrence, and for one that
        // runs over several days the day it BEGAN, not the day it is listed on while it runs.
        // Anything else has one day, whatever day its row stands under.
        rowDate(event) {
            if (event.days_of_week && event.days_of_week.length) {
                return event._originalOccurrenceDate || event.occurrenceDate || null;
            }
            return event.local_date || null;
        },
        // 'YYYY-MM-DD HH:MM' in a zone: the event's own (event.zone) where a row has one. On a
        // curator's page that is not the page's, and an event's times are in its own: a New
        // York curator's page dropped the price of a Los Angeles 20:00 show at 17:00 there.
        scheduleNow(zone) {
            const where = zone || this.userTimezone;
            const there = where ? new Date(new Date().toLocaleString('en-US', { timeZone: where })) : new Date();
            const two = number => String(number).padStart(2, '0');
            return there.getFullYear() + '-' + two(there.getMonth() + 1) + '-' + two(there.getDate()) + ' ' + two(there.getHours()) + ':' + two(there.getMinutes());
        },
        // Whether our own tickets for this row can no longer be bought because the night has
        // begun, or ended: Event::passesSellingWindow() on the list's clock, branch for branch.
        // An occurrence sells until it STARTS; until it ENDS where the event sells after it
        // starts, and for an event on one date that runs over several days (not for a series
        // of them). Its end is its length, or two hours where it has none (getEndDateTime()).
        // The server already leaves the price off a one-day event that has begun; this is for
        // a series, which has a different answer each day, and for a page left open.
        rowSalesOver(event) {
            const date = this.rowDate(event);
            const time = (event.local_starts_at || '').slice(11, 16);
            if (!date || !time) { return false; }
            const now = this.scheduleNow(event.zone);
            const series = !!(event.days_of_week && event.days_of_week.length);
            if (!event.sells_after_start && (series || !event.is_multi_day)) { return now >= date + ' ' + time; }
            const hours = event.duration > 0 ? event.duration : 2;
            const [y, m, d] = date.split('-').map(Number), [h, min] = time.split(':').map(Number);
            const end = new Date(y, m - 1, d, h, min + Math.round(hours * 60));
            const two = number => String(number).padStart(2, '0');
            return now >= end.getFullYear() + '-' + two(end.getMonth() + 1) + '-' + two(end.getDate()) + ' ' + two(end.getHours()) + ':' + two(end.getMinutes());
        },
        // Sold out here on the row's day, or sold out on the other site, as its organizer says
        // (sold_out_elsewhere, EventPrices::elsewhereCardFields()).
        rowSoldOut(event) {
            const date = this.rowDate(event);
            return !!date && !this.rowSalesOver(event) && (!!event.sold_out_elsewhere || (event.sold_out_dates || []).includes(date));
        },
        rowLow(event) {
            const date = this.rowDate(event);
            return !!date && !this.rowSalesOver(event) && (event.low_stock_dates || []).includes(date);
        },
        // What our own tickets cost, while they can be bought.
        rowPrice(event) {
            return event.ticket_from && !this.rowSalesOver(event) ? event.ticket_from : null;
        },
        // A card's own ticket line (role/partials/card-ticket-badge): our tickets, never beside
        // the sign-up badge or the owner's typed price, which have lines of their own.
        cardHasTickets(event) {
            if (event._isPast || event.is_password_protected || event.rsvp_enabled) return false;
            return !!(this.rowSoldOut(event) || this.rowPrice(event) || (event.ticket_free && !this.rowSalesOver(event)));
        },
        rowHasChips(event) {
            if (event.is_internal || event.is_draft) return true;
            if (event._isPast) return false;
            return !!(this.rowFree(event) || this.rowPrice(event) || this.rowSoldOut(event) || this.rowSoldElsewhere(event));
        },
        // Free tickets of ours, or a sign-up, which costs nothing by its nature.
        rowFree(event) {
            return !!((event.ticket_free && !this.rowSalesOver(event)) || (event.rsvp_enabled && !event.is_password_protected));
        },
        // Sold somewhere else, at a price the owner typed: not beside a price of our own.
        rowSoldElsewhere(event) {
            return !!(event.registration_url && event.ticket_price != null && !event.is_password_protected
                && !event.ticket_free && !event.rsvp_enabled && !event.ticket_from && !event.sold_out_elsewhere);
        },
        // What a row's button says (role/partials/guest-row): 'register', 'get_tickets',
        // 'tickets' or 'details'. Tickets sold somewhere else at a price the owner typed are
        // tickets too (the event page leads to them); at a price of 0 that is free entry, with
        // nothing to get, so the row says Details. Anything but Details is drawn solid.
        rowAction(event) {
            if (event.rsvp_enabled) return 'register';
            if (this.cardHasTickets(event)) return this.rowFree(event) ? 'get_tickets' : 'tickets';
            if (this.rowSoldElsewhere(event) && (Number(event.ticket_price) > 0 || event.ticket_price_label)) return 'tickets';
            return 'details';
        },
        // Edit, carrying the month on screen so the save comes back to it
        // (EventController::update()): a series was sent to the month it began in.
        editUrl(event) {
            if (!event.edit_url) return null;
            const url = new URL(event.edit_url, window.location.href);
            url.searchParams.set('year', this.pageYear);
            url.searchParams.set('month', this.pageMonth);
            return url.toString();
        },
        getEventUrl(event, occurrenceDate = null) {
            let url = event.guest_url;  // Already has /{subdomain}/{slug}/{id}
            let queryParams = [];

            // Check if this is a recurring event
            const isRecurring = event.days_of_week && event.days_of_week.length > 0;

            // Add date to path only for recurring events
            if (isRecurring) {
                // For recurring events, prioritize the occurrence date over the original start date
                const dateStr = occurrenceDate || event.occurrenceDate;
                if (dateStr) {
                    // Parse the date string as UTC to ensure it's always UTC
                    const [year, month, day] = dateStr.split('-').map(Number);
                    const utcDate = new Date(Date.UTC(year, month - 1, day));
                    url += '/' + utcDate.toISOString().split('T')[0];
                }
            }

            // Keep filters as query params (these don't affect social sharing)
            if (this.selectedCategory) {
                queryParams.push('category=' + this.selectedCategory);
            }

            if (this.selectedGroup) {
                queryParams.push('schedule=' + this.selectedGroup);
            }

            // So the event page's back link returns to the same filtered view.
            this.customFieldUrlParams().forEach(([name, value]) => {
                queryParams.push(name + '=' + encodeURIComponent(value));
            });

            // Carry a URL-forced layout through to the event page so the breadcrumb there
            // can hand it back and the visitor returns to the view they left.
            if (this.layoutFromUrl) {
                queryParams.push('layout=' + this.layoutFromUrl);
            }

            if (this.carryLang) {
                queryParams.push('lang=' + encodeURIComponent(this.carryLang));
            }

            // Showing events on the organizer's site: what the frame was set to and where it is,
            // which the embed never writes to its own address, so the event shown in the frame
            // keeps its theme and language and its Back returns to this month
            // (App\Support\EmbedEventView::carried() reads the same keys).
            if (this.embedOnsite) {
                queryParams.push('events=onsite');
                if (this.embedDark) {
                    queryParams.push('dark=' + this.embedDark);
                }
                if (this.pageMonth && this.pageYear) {
                    queryParams.push('month=' + encodeURIComponent(this.pageMonth));
                    queryParams.push('year=' + encodeURIComponent(this.pageYear));
                }
            }

            if (queryParams.length > 0) {
                url += '?' + queryParams.join('&');
            }

            return url;
        },
        // An event shown on the organizer's own site (embedOnsite): the event's page with
        // embed=true&view=event, which RoleController renders as a framed event. Only a plain
        // click: a modified or middle click, or a press with no event to read, is the browser's
        // own, to the link's real address in a new tab. Returns whether it handled the click.
        //
        // With embed.js on the host page (it has greeted this frame), the host opens it in its
        // overlay from a PATH this sends, resolved against this frame's own origin; an event whose
        // page is on another of our hosts is shown in this frame instead, as is every event when
        // the host page has no script or wraps the code in a frame of its own.
        embedOpenEvent(url, name, e) {
            if (!this.embedOnsite || !url) return false;
            if (e && (e.defaultPrevented || (e.button !== undefined && e.button !== 0) || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey)) return false;
            let target;
            try {
                target = new URL(url, window.location.href);
            } catch (err) {
                return false;
            }
            if (!/^https?:$/.test(target.protocol)) return false;
            if (e) e.preventDefault();
            target.searchParams.set('embed', 'true');
            target.searchParams.set('view', 'event');

            const opener = e && e.target && e.target.closest ? (e.target.closest('a, button, [tabindex]') || e.currentTarget) : document.activeElement;
            this.embedOpener = opener || null;

            const frame = window.esEmbedFrame;
            if (frame && frame.greeted && !frame.overlay && target.origin === window.location.origin
                && frame.post('open', {
                    path: target.pathname + target.search,
                    name: String(name || '').slice(0, 200),
                    lang: document.documentElement.lang || '',
                    dir: this.isRtl ? 'rtl' : 'ltr',
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    // Plain strings: the data object is a reactive proxy, which postMessage cannot
                    // clone, and a refused message would quietly open the event in the frame.
                    labels: { close: String(this.embedLabels.close), dialog: String(this.embedLabels.dialog) },
                })) {
                return true;
            }

            // In this frame. The month on screen is written to this page's own address first, so
            // the browser's Back (the event's Back) returns to it, and the list keeps its place.
            try {
                const here = new URL(window.location.href);
                here.searchParams.set('month', this.pageMonth);
                here.searchParams.set('year', this.pageYear);
                window.history.replaceState(window.history.state, '', here.toString());
            } catch (err) {}
            this.rememberList();
            window.location.href = target.toString();
            return true;
        },
        // A row's link to a venue's or a performer's own page: in this page's language and, from
        // a curator's list, saying where the visitor came from (?from=), so that page offers the
        // way back here (App\Services\GuestPages\GuestHeader::cameFrom(), which believes it only for a
        // curator that really lists that schedule). Never ?via=: that is a promoter's code on
        // the same pages (App\Services\Ticketing\PromoterLinks), and a curator named like a promoter
        // would have been credited with their sales.
        scheduleLink(url) {
            const withLang = this.withLang(url);
            if (!withLang || !this.backFrom) return withLang;
            try {
                const u = new URL(withLang, window.location.href);
                u.searchParams.set('from', this.backFrom);
                return u.toString();
            } catch (e) {
                return withLang;
            }
        },
        // A link to another guest page (a venue's) in the language this page is shown in.
        withLang(url) {
            if (!url || !this.carryLang) return url;
            try {
                const u = new URL(url, window.location.href);
                u.searchParams.set('lang', this.carryLang);
                return u.toString();
            } catch (e) {
                return url;
            }
        },
        openFanContentOnEventPage(event) {
            if (!this.fanContentGuestRedirect) return false;

            // No event URL to send them to. Returning false would open the inline form, which
            // carries no guest name/email fields and so could never pass validation - better to
            // do nothing than to bounce them off a form that always fails.
            if (!event.guest_url) return true;

            const url = this.withLang(event.guest_url) + '#gp-fan-content';

            // This partial is also rendered inside the embed widget. Navigating there would
            // replace the embed with a full event page inside someone else's site, so open a
            // new tab when we are framed.
            if (window.self !== window.top) {
                window.open(url, '_blank', 'noopener');
            } else {
                window.location.href = url;
            }

            return true;
        },
        toggleVideoForm(event, $event) {
            if (this.openFanContentOnEventPage(event)) return;
            const key = event.uniqueKey;
            const btn = $event?.target?.closest('button');
            this.openVideoForm = { ...this.openVideoForm, [key]: !this.openVideoForm[key] };
            if (this.openVideoForm[key]) {
                this.openCommentForm = { ...this.openCommentForm, [key]: false };
                this.openPhotoForm = { ...this.openPhotoForm, [key]: false };
                this.$nextTick(() => {
                    if (!btn) return;
                    const form = btn.closest('div').parentElement.querySelector('form input[name="youtube_url"]');
                    if (form) form.focus();
                });
            }
        },
        togglePhotoForm(event, $event) {
            if (this.openFanContentOnEventPage(event)) return;
            const key = event.uniqueKey;
            this.openPhotoForm = { ...this.openPhotoForm, [key]: !this.openPhotoForm[key] };
            if (this.openPhotoForm[key]) {
                this.openVideoForm = { ...this.openVideoForm, [key]: false };
                this.openCommentForm = { ...this.openCommentForm, [key]: false };
            }
        },
        toggleCommentForm(event, $event) {
            if (this.openFanContentOnEventPage(event)) return;
            const key = event.uniqueKey;
            const btn = $event?.target?.closest('button');
            this.openCommentForm = { ...this.openCommentForm, [key]: !this.openCommentForm[key] };
            if (this.openCommentForm[key]) {
                this.openVideoForm = { ...this.openVideoForm, [key]: false };
                this.openPhotoForm = { ...this.openPhotoForm, [key]: false };
                this.$nextTick(() => {
                    if (!btn) return;
                    const form = btn.closest('div').parentElement.querySelector('form textarea[name="comment"]');
                    if (form) form.focus();
                });
            }
        },
        async votePoll(event, poll, optionIndex, clickEvent) {
            if (this.votingPoll[poll.id] != null) return;
            this.votingPoll = { ...this.votingPoll, [poll.id]: optionIndex };
            try {
                const url = event.vote_poll_url.replace('POLL_HASH', poll.id);
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ option_index: optionIndex }),
                });
                if (response.status === 401) {
                    window.location.href = ScheduleCalendarConfig.loginUrl;
                    return;
                }
                const data = await response.json();
                if (data.success) {
                    poll.results = data.results;
                    poll.total_votes = data.total_votes;
                    const btn = clickEvent?.target?.closest('button');
                    // Loaded only where the page's own events carry a poll (see the script tags
                    // above), and a poll can arrive later with an Ajax month.
                    if (btn && typeof firePollConfetti === 'function') firePollConfetti(btn, this.accentColor);
                    this.pollAnimating = { ...this.pollAnimating, [poll.id]: true };
                    await new Promise(r => setTimeout(r, 600));
                    poll.user_vote = optionIndex;
                    await this.$nextTick();
                    requestAnimationFrame(() => {
                        requestAnimationFrame(() => {
                            this.pollAnimating = { ...this.pollAnimating, [poll.id]: false };
                        });
                    });
                } else {
                    alert(data.error || ScheduleCalendarConfig.anErrorOccurred);
                }
            } finally {
                this.votingPoll = { ...this.votingPoll, [poll.id]: null };
            }
        },
        getVoteCount(poll, idx) {
            return (poll.results && poll.results[idx]) || 0;
        },
        getVotePercent(poll, idx) {
            if (!poll.total_votes) return 0;
            return Math.round((this.getVoteCount(poll, idx) / poll.total_votes) * 100);
        },
        getMaxVoteCount(poll) {
            if (!poll.results) return 0;
            return Math.max(...Object.values(poll.results), 0);
        },
        // The target of the event links on the cards: a new tab where a click on the card opens
        // one (navigateToEvent() below) - inside an embed, and in the admin portal.
        eventLinkTarget() {
            return (this.embed || this.route === 'admin') ? '_blank' : null;
        },
        // A card's title and image are real links, for crawlers and for "open in new tab". A
        // plain click keeps the one behaviour a link cannot express on its own: direct
        // registration opens the registration page instead, as a click on the card does. Anything
        // else - a modified or middle click, or no direct registration - is the browser's own
        // navigation to the anchor's href and target.
        //
        // registration_url arrives as Event::registrationHref(), an http(s) link or null. The
        // test is the backstop in the only place it would execute: window.open() runs a
        // javascript: URL on this page.
        onEventLinkClick(event, e) {
            if (!e || e.defaultPrevented || e.button !== 0) return;

            // Opened in a new tab or window: the browser follows the link itself, to the event
            // page. Still a tap into the event, as it is on the month grid's links.
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                this.countListTap();
                return;
            }

            if (this.directRegistration && event.registration_url && /^https?:\/\//i.test(event.registration_url)) {
                e.preventDefault();
                window.open(event.registration_url, '_blank', 'noopener');
                return;
            }

            this.countListTap();
            this.embedOpenEvent(this.getEventUrl(event), event.name, e);
        },
        // One of the guest pages' daily counts (App\Services\Analytics\GuestFunnel): a visitor went from a
        // schedule's list or month grid into an event. Only on the schedule's own page, and only
        // where the page printed the beacon (partials/guest-funnel decides whose visits count).
        countListTap() {
            if (this.route === 'guest' && !this.embed && window.esGuestFunnel) {
                window.esGuestFunnel('list_tap');
            }
        },
        navigateToEvent(event, e) {
            // Don't navigate if clicking on the edit link or a form/button
            if (!e?.target || e.target?.closest('a') || e.target?.closest('form') || e.target?.closest('button')) return;

            // Direct registration, on the same terms as onEventLinkClick() above.
            if (this.directRegistration && event.registration_url && /^https?:\/\//i.test(event.registration_url)) {
                window.open(event.registration_url, '_blank', 'noopener');
                return;
            }

            const url = this.getEventUrl(event);
            const openInNewTab = this.embed || this.route === 'admin';

            this.countListTap();

            if (this.embedOpenEvent(url, event.name, e)) {
                return;
            }

            if (openInNewTab) {
                window.open(url, '_blank');
            } else {
                window.location.href = url;
            }
        },
        // Mirrors getEventDisplayName below: that method shows the VENUE name when you are
        // looking at a talent's own schedule, so the cell must not always use the event
        // name's direction.
        getEventDisplayDir(event) {
            if (this.subdomain && this.isRoleAMember(event)) {
                return (event.venue_name ? event.venue_dir : event.dir) || 'auto';
            }
            return event.dir || 'auto';
        },
        getEventDisplayName(event) {
            if (this.subdomain && this.isRoleAMember(event)) {
                return event.venue_name || event.name;
            }
            return event.name;
        },
        // Where an event falls within dateStr: 'HH:MM' in its schedule's clock, or '' (first)
        // for a multi-day event already running when dateStr begins. local_starts_at is a
        // series' ANCHOR (its first date), so only its time of day belongs to the occurrence -
        // comparing the full value put every older series ahead of that night's one-off events.
        sameDaySortKey(event, dateStr) {
            const startDate = event._originalOccurrenceDate || (event.days_of_week ? dateStr : event.local_date);
            if (startDate && startDate < dateStr) return '';
            return (event.local_starts_at || '').slice(11, 16);
        },
        compareSameDay(a, b, dateStr) {
            const ka = this.sameDaySortKey(a, dateStr);
            const kb = this.sameDaySortKey(b, dateStr);
            return ka < kb ? -1 : (ka > kb ? 1 : 0);
        },
        getEventTime(event) {
            if (!event.local_starts_at) return '';
            if (event.is_multi_day && event.local_end_date) {
                const startDate = new Date(event.local_starts_at);
                const [ey, em, ed] = event.local_end_date.split('-').map(Number);
                const endDate = new Date(ey, em - 1, ed);
                const opts = { month: 'short', day: 'numeric' };
                return startDate.toLocaleDateString(this.languageCode, opts) +
                    ' - ' + endDate.toLocaleDateString(this.languageCode, opts);
            }
            const date = new Date(event.local_starts_at);
            if (this.use24Hour) {
                return date.toLocaleTimeString(this.languageCode, { hour: '2-digit', minute: '2-digit', hour12: false });
            } else {
                return date.toLocaleTimeString(this.languageCode, { hour: 'numeric', minute: '2-digit', hour12: true });
            }
        },
        formatPrice(price, currencyCode) {
            const num = Number(price);
            const isWhole = Number.isFinite(num) && num === Math.trunc(num);
            return new Intl.NumberFormat(ScheduleCalendarConfig.appLocale, {
                style: 'currency',
                currency: currencyCode,
                currencyDisplay: 'narrowSymbol',
                minimumFractionDigits: isWhole ? 0 : 2,
                maximumFractionDigits: 2,
            }).format(num);
        },
        isRoleAMember(event) {
            // This would need to be determined server-side and passed to the frontend
            // For now, return false as a placeholder
            return false;
        },
        shouldIncludePastDate(event, dateStr) {
            const recurringEndType = event.recurring_end_type || 'never';

            if (recurringEndType === 'never') {
                return true;
            }

            if (recurringEndType === 'on_date' && event.recurring_end_value) {
                const endDate = new Date(event.recurring_end_value + 'T00:00:00');
                const checkDate = new Date(dateStr + 'T00:00:00');
                return checkDate <= endDate;
            }

            if (recurringEndType === 'after_events' && event.recurring_end_value && event.start_date) {
                const maxOccurrences = parseInt(event.recurring_end_value);
                const startDate = new Date(event.start_date + 'T00:00:00');
                const checkDate = new Date(dateStr + 'T00:00:00');

                const occurrenceCount = this.countOccurrencesForFrequency(event, startDate, checkDate);

                return occurrenceCount <= maxOccurrences;
            }

            return true;
        },
        isPastEvent(dateStr) {
            // Parse the date string manually to avoid timezone issues
            const [year, month, day] = dateStr.split('-').map(Number);
            const eventDate = new Date(year, month - 1, day); // month is 0-indexed
            eventDate.setHours(23, 59, 59, 999);

            let today = new Date();

            // If user has a timezone, adjust today's date to their timezone
            if (this.userTimezone) {
                // Create a date in the user's timezone
                const userNow = new Date().toLocaleString("en-US", {timeZone: this.userTimezone});
                today = new Date(userNow);
            }

            today.setHours(0, 0, 0, 0);
            return eventDate < today;
        },
        isEventPast(event) {
            if (event && event.is_multi_day) {
                // For recurring events, compute end date from the occurrence date
                if (event.days_of_week && event.days_of_week.length > 0 && event.occurrenceDate && event.duration) {
                    const [y, m, d] = event.occurrenceDate.split('-').map(Number);
                    const occStart = new Date(y, m - 1, d);
                    const occEnd = new Date(occStart.getTime() + event.duration * 60 * 60 * 1000);
                    const endDateStr = occEnd.getFullYear() + '-' +
                        String(occEnd.getMonth() + 1).padStart(2, '0') + '-' +
                        String(occEnd.getDate()).padStart(2, '0');
                    return this.isPastEvent(endDateStr);
                }
                if (event.local_end_date) {
                    return this.isPastEvent(event.local_end_date);
                }
            }
            return this.isPastEvent(event?.occurrenceDate || event?.local_date);
        },
        formatMobileDate(dateStr) {
            if (!dateStr) return '';

            // Parse the date string manually to avoid timezone issues
            const [year, month, day] = dateStr.split('-').map(Number);
            const eventDate = new Date(year, month - 1, day); // month is 0-indexed
            const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
                              'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const dayNum = eventDate.getDate();
            const suffix = this.getDaySuffix(dayNum);
            const monthName = monthNames[eventDate.getMonth()];

            return `${monthName} ${dayNum}${suffix}`;
        },
        formatDateHeader(dateStr) {
            if (!dateStr) return '';
            const [year, month, day] = dateStr.split('-').map(Number);
            const eventDate = new Date(year, month - 1, day);
            return eventDate.toLocaleDateString(this.languageCode, {
                weekday: 'long',
                month: 'long',
                day: 'numeric'
            });
        },
        formatDateShort(dateStr) {
            if (!dateStr) return '';
            const [year, month, day] = dateStr.split('-').map(Number);
            const eventDate = new Date(year, month - 1, day);
            return eventDate.toLocaleDateString(this.languageCode, {
                month: 'short',
                day: 'numeric',
                year: 'numeric'
            });
        },
        formatDayName(dateStr) {
            if (!dateStr) return '';
            const [year, month, day] = dateStr.split('-').map(Number);
            const eventDate = new Date(year, month - 1, day);
            return eventDate.toLocaleDateString(this.languageCode, {
                weekday: 'long'
            });
        },
        getMonthAbbr(dateStr) {
            if (!dateStr) return '';
            const [year, month, day] = dateStr.split('-').map(Number);
            const eventDate = new Date(year, month - 1, day);
            return eventDate.toLocaleDateString(this.languageCode, { month: 'short' }).toUpperCase();
        },
        getMonthLong(dateStr) {
            if (!dateStr) return '';
            const [year, month, day] = dateStr.split('-').map(Number);
            return new Date(year, month - 1, day).toLocaleDateString(this.languageCode, { month: 'long' });
        },
        /* The shape of a large card's picture box: the flyer's own, held between a tall poster
             (0.7) and a square, so a landscape flyer is not a strip and a tall one not a column. */
        rowRatio(event) {
            const w = Number(event.flyer_url && event.flyer_width), h = Number(event.flyer_url && event.flyer_height);
            const r = w > 0 && h > 0 ? w / h : 0.8;
            return Math.min(4 / 3, Math.max(0.7, r)).toFixed(3);
        },
        getDayNum(dateStr) {
            if (!dateStr) return '';
            const parts = dateStr.split('-');
            return parseInt(parts[2], 10);
        },
        getMultiDayBadge(event) {
            const startDateStr = event._originalOccurrenceDate || event.occurrenceDate;
            if (!startDateStr || !event.local_end_date) return '';
            const startDay = parseInt(startDateStr.split('-')[2], 10);
            const [sy, sm] = startDateStr.split('-').map(Number);
            const [ey, em, ed] = event.local_end_date.split('-').map(Number);
            if (sy === ey && sm === em) {
                return startDay + '-' + ed;
            }
            const endDate = new Date(ey, em - 1, ed);
            const endStr = endDate.toLocaleDateString(this.languageCode, { month: 'short', day: 'numeric' });
            return startDay + ' - ' + endStr;
        },
        getDaySuffix(day) {
            if (day >= 11 && day <= 13) return 'th';
            switch (day % 10) {
                case 1: return 'st';
                case 2: return 'nd';
                case 3: return 'rd';
                default: return 'th';
            }
        },
        getTalentHeaderImages(event) {
            if (!event.talent) return [];
            return event.talent.filter(t => t.header_image).map(t => ({ name: t.name, image: t.header_image }));
        },
        async loadMorePastEvents() {
            if (this.loadingPastEvents || !this.hasMorePastEvents) return;
            this.loadingPastEvents = true;
            this.pastLoadFailed = false;
            try {
                const oldestEvent = this.pastEvents[this.pastEvents.length - 1];
                if (!oldestEvent || !oldestEvent.starts_at) return;
                const baseUrl = ScheduleCalendarConfig.pastEventsUrl;
                let url = baseUrl + '?before=' + encodeURIComponent(oldestEvent.starts_at);
                if (this.route === 'guest') {
                    url += '&lang=' + encodeURIComponent(this.languageCode);
                }
                const response = await fetch(url);
                // An error answered in JSON has no has_more: read as "no more", the button used to
                // vanish as though the past had run out.
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                const data = await response.json();
                if (data.events && data.events.length > 0) {
                    this.pastEvents = this.pastEvents.concat(data.events);
                }
                this.hasMorePastEvents = data.has_more;
            } catch (e) {
                console.error('Failed to load more past events:', e);
                this.pastLoadFailed = true;
            } finally {
                this.loadingPastEvents = false;
            }
        },
        onEventsReady() {
            this.$nextTick(() => {
                const showPastEventsBtn = document.getElementById('showPastEventsBtn');
                const pastEventEls = document.querySelectorAll('.past-event');
                if (pastEventEls.length > 0 && showPastEventsBtn) {
                    showPastEventsBtn.classList.remove('hidden');
                    showPastEventsBtn.onclick = function() {
                        pastEventEls.forEach(event => {
                            event.classList.remove('hidden');
                        });
                        showPastEventsBtn.classList.add('hidden');
                    };
                }
            });
        },
        navigateMonth(direction) {
            let newMonth = this.pageMonth;
            let newYear = this.pageYear;

            if (direction === 0) {
                // The schedule's month, not the browser's: around the turn of a month a visitor
                // in another zone was sent to the month the schedule is not in yet, or has left.
                const [todayYear, todayMonth] = this.scheduleDay(0).split('-').map(Number);
                newMonth = todayMonth;
                newYear = todayYear;
            } else {
                newMonth += direction;
                if (newMonth > 12) {
                    newMonth = 1;
                    newYear++;
                } else if (newMonth < 1) {
                    newMonth = 12;
                    newYear--;
                }
            }

            this.pageMonth = newMonth;
            this.pageYear = newYear;
            this.phoneDay = '';
            this.phoneShowPast = false;
            this.embedMonthRows = EMBED_MONTH_ROWS;
            this.listDataLoaded = false;
            this.isLoadingEvents = true;

            this.fetchCalendarEventsForMonth(newMonth, newYear);

            // Update browser URL (skip in embed mode)
            if (!this.embed) {
                const currentUrl = new URL(window.location);
                currentUrl.searchParams.set('year', newYear);
                currentUrl.searchParams.set('month', newMonth);
                window.history.pushState({ month: newMonth, year: newYear }, '', currentUrl.toString());
            }
        },
        async fetchCalendarEventsForMonth(month, year) {
            if (this.tab === 'availability') {
                this.isLoadingEvents = false;
                return;
            }

            const cacheKeySuffix = month + '_' + year;
            // Read once, for the key and the address alike: the cached copy drawn below can turn
            // the city on (applyCityMeta()), and a city's payload was then stored under the key
            // of the whole list.
            const filterParams = this.fetchFilterParams();
            // The language is part of the key: without it, toggling EN/HE repainted the previous
            // language's names from cache before the fetch resolved.
            const cacheKey = `es_cal_${this.route}_${this.subdomain}_${this.languageCode}_${cacheKeySuffix}${filterParams}`;

            // Show cached data immediately if available
            try {
                const cached = sessionStorage.getItem(cacheKey);
                if (cached) {
                    const data = JSON.parse(cached);
                    if (data && data.events && data.eventsMap && data.filterMeta) {
                        this.allEvents = data.events;
                        this.eventsMap = data.eventsMap;
                        this.updateEventIdsInViewedMonth(data.eventsMap);
                        this.pastEvents = data.pastEvents || [];
                        this.hasMorePastEvents = data.hasMorePastEvents || false;
                        this.listTruncated = !!data.truncated;
                        this.uniqueCategoryIds = data.filterMeta.uniqueCategoryIds;
                        this.applyCityMeta(data);
                        this.isLoadingEvents = false;
                        this.onEventsReady();
                    }
                }
            } catch (e) {
                // sessionStorage unavailable
            }

            const seq = ++this.loadSeq;
            try {
                let url;
                if (this.route === 'home') {
                    url = ScheduleCalendarConfig.homeEventsUrl;
                } else if (this.route === 'admin') {
                    url = ScheduleCalendarConfig.adminEventsUrl;
                } else {
                    url = ScheduleCalendarConfig.guestEventsUrl;
                }
                const separator = url.includes('?') ? '&' : '?';
                url += separator + 'month=' + month + '&year=' + year;
                if (this.route === 'guest') {
                    url += '&lang=' + encodeURIComponent(this.languageCode) + filterParams;
                }

                this.loadFailed = false;
                const response = await fetch(url);
                // fetch() resolves on a 500 or a 404 too, so the status has to be read.
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                const data = await response.json();
                // A later request (another city, another month) was made while this one was out.
                if (seq !== this.loadSeq) {
                    return;
                }

                this.allEvents = data.events;
                this.eventsMap = data.eventsMap;
                this.updateEventIdsInViewedMonth(data.eventsMap);
                this.pastEvents = data.pastEvents || [];
                this.hasMorePastEvents = data.hasMorePastEvents || false;
                this.listTruncated = !!data.truncated;
                this.uniqueCategoryIds = data.filterMeta.uniqueCategoryIds;
                this.applyCityMeta(data);
                this.$nextTick(() => this.reloadForFilters());

                // Cache for stale-while-revalidate on next visit
                try {
                    sessionStorage.setItem(cacheKey, JSON.stringify(data));
                } catch (e) {
                    // Quota exceeded or unavailable
                }

            } catch (e) {
                console.error('Failed to load calendar events:', e);
                // Said on the page (data-load-failed), above whatever the cache could still draw.
                if (seq === this.loadSeq) {
                    this.loadFailed = true;
                }
            } finally {
                // Only the latest request ends the loading: an overtaken one's would show the
                // old events as loaded while the new ones are still on their way.
                if (seq === this.loadSeq) {
                    this.isLoadingEvents = false;
                    this.onEventsReady();
                }
            }
        },
        async fetchCalendarEvents(options = {}) {
            if (this.tab === 'availability') {
                this.isLoadingEvents = false;
                return;
            }

            const skipMonthFilter = options.skipMonthFilter || false;

            if (!skipMonthFilter) {
                return this.fetchCalendarEventsForMonth(this.pageMonth, this.pageYear);
            }

            // Read once, for the key and the address alike (fetchCalendarEventsForMonth()).
            const filterParams = this.fetchFilterParams();
            const cacheKey = `es_cal_${this.route}_${this.subdomain}_${this.languageCode}_list${this.listAnchor}${filterParams}`;

            // Show cached data immediately if available
            try {
                const cached = sessionStorage.getItem(cacheKey);
                if (cached) {
                    const data = JSON.parse(cached);
                    if (data && data.events && data.eventsMap && data.filterMeta) {
                        this.allEvents = data.events;
                        this.eventsMap = data.eventsMap;
                        this.updateEventIdsInViewedMonth(data.eventsMap);
                        this.pastEvents = data.pastEvents || [];
                        this.hasMorePastEvents = data.hasMorePastEvents || false;
                        this.listTruncated = !!data.truncated;
                        this.uniqueCategoryIds = data.filterMeta.uniqueCategoryIds;
                        this.applyCityMeta(data);
                        this.isLoadingEvents = false;
                        this.onEventsReady();
                    }
                }
            } catch (e) {
                // sessionStorage unavailable
            }

            const seq = ++this.loadSeq;
            try {
                let url;
                if (this.route === 'home') {
                    url = ScheduleCalendarConfig.homeEventsUrl;
                } else if (this.route === 'admin') {
                    url = ScheduleCalendarConfig.adminEventsUrl;
                } else {
                    url = ScheduleCalendarConfig.guestEventsUrl;
                }
                const separator = url.includes('?') ? '&' : '?';
                // List layout: omit month/year and request the unbounded (row-capped) upcoming set
                // so future-month events load in one fetch instead of just the current month.
                url += separator + 'list=1';
                if (this.route === 'guest' && this.listAnchor) {
                    const [anchorYear, anchorMonth] = this.listAnchor.split('-').map(Number);
                    url += '&month=' + anchorMonth + '&year=' + anchorYear;
                }
                if (this.route === 'guest') {
                    url += '&lang=' + encodeURIComponent(this.languageCode) + filterParams;
                }

                this.loadFailed = false;
                const response = await fetch(url);
                // fetch() resolves on a 500 or a 404 too, so the status has to be read.
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                const data = await response.json();
                // A later request (another city, another month) was made while this one was out.
                if (seq !== this.loadSeq) {
                    return;
                }

                this.allEvents = data.events;
                this.eventsMap = data.eventsMap;
                this.updateEventIdsInViewedMonth(data.eventsMap);
                this.pastEvents = data.pastEvents || [];
                this.hasMorePastEvents = data.hasMorePastEvents || false;
                this.listTruncated = !!data.truncated;
                this.uniqueCategoryIds = data.filterMeta.uniqueCategoryIds;
                this.applyCityMeta(data);
                this.$nextTick(() => this.reloadForFilters());

                this.listDataLoaded = true;

                // Cache for stale-while-revalidate on next visit
                try {
                    sessionStorage.setItem(cacheKey, JSON.stringify(data));
                } catch (e) {
                    // Quota exceeded or unavailable
                }

            } catch (e) {
                console.error('Failed to load calendar events:', e);
                // Said on the page (data-load-failed), above whatever the cache could still draw.
                if (seq === this.loadSeq) {
                    this.loadFailed = true;
                }
            } finally {
                // Only the latest request ends the loading: an overtaken one's would show the
                // old events as loaded while the new ones are still on their way.
                if (seq === this.loadSeq) {
                    this.isLoadingEvents = false;
                    this.onEventsReady();
                }
            }
        },
        // What a guest page's events request adds for the filters the server applies: the
        // city, once a payload has said the list is too long to load whole (serverCities).
        fetchFilterParams() {
            if (this.route !== 'guest') return '';
            return this.serverCities && this.selectedCity ? '&city=' + encodeURIComponent(this.selectedCity) : '';
        },
        // What a payload says about cities: every one the schedule has, where it could not send
        // them all, and the one it holds.
        applyCityMeta(data) {
            this.serverCities = Array.isArray(data.cities) ? data.cities : null;
            this.loadedCity = typeof data.city === 'string' ? data.city : '';
        },
        // Asks again where the events loaded are not the ones the filters need: a city chosen
        // (or let go of) on a list too long to load whole, or dates past the last event of a
        // list cut at its limit (and back). The list shows its loading state.
        reloadForFilters() {
            if (this.route !== 'guest' || this.tab === 'availability' || this.isLoadingEvents) return;
            const anchor = this.currentView === 'list' ? this.wantedListAnchor : this.listAnchor;
            const cityOff = !!this.serverCities && (this.selectedCity || '') !== this.loadedCity;
            if (!cityOff && anchor === this.listAnchor) return;
            this.listAnchor = anchor;
            this.isLoadingEvents = true;
            if (this.currentView === 'list') {
                this.fetchCalendarEvents({ skipMonthFilter: true });
            } else {
                this.fetchCalendarEventsForMonth(this.pageMonth, this.pageYear);
            }
        },
        // A City option's words: the city and its count (the server's, over every upcoming
        // event, where the list is too long to load whole).
        cityOptionText(city) {
            const count = this.serverCities ? city.count : (this.eventCountByCity[city.key] || 0);
            return city.label + ' (' + (count || 0) + ')';
        },
        updateUrlWithGroup(newGroupSlug) {
            // Only the path changes here, so carry the rest of the query string over rather
            // than re-deriving a couple of keys - otherwise picking a sub-schedule silently
            // drops ?layout=, ?lang= and ?dark=, and the URL the visitor copies or reloads
            // renders differently from what they are looking at.
            //
            // Two params must NOT survive. ?schedule= is the query form of the very thing the
            // path now expresses, and viewGuest falls back to it when the path resolves no
            // group - leaving it would resurrect a sub-schedule the visitor just cleared.
            // ?category= may have been reset a moment ago by the selectedGroup watcher above
            // (or by clearFilters, which reaches here through it) because the new sub-schedule
            // does not offer that category.
            const currentUrl = new URL(window.location);
            currentUrl.pathname = (newGroupSlug ? this.guestBasePath + '/' + newGroupSlug : this.guestOwnPath) || '/';
            currentUrl.searchParams.delete('schedule');
            currentUrl.searchParams.delete('category');

            window.history.pushState({}, '', currentUrl.toString());
        }
    },
    created() {
        // ?when= or ?start=&end=, as the server read them (role/partials/calendar).
        if (this.route === 'guest') {
            this.applyDates(ScheduleCalendarConfig.initialDates);
        }
        this.leadFilterKeyAtLoad = this.leadFilterKey;
    },
    mounted() {
        if (this.route === 'guest') {
            this.recallList();
            window.addEventListener('pagehide', () => this.rememberList());
        }
        if (this.listAutoUntil > 0 && 'IntersectionObserver' in window) {
            // Not reactive on purpose: only the rows it adds are.
            this.listGrowObserver = new IntersectionObserver(
                (entries) => {
                    entries.filter(entry => entry.isIntersecting).forEach(entry => {
                        if (entry.target.dataset.listSentinel === 'past') { this.growPastRows(); } else { this.growListRows(); }
                    });
                },
                { rootMargin: '0px 0px 1500px 0px' }
            );
            this.listSentinelSeen = null;
        } else {
            // Nothing to grow the past rows by: draw them all, as the list always did.
            this.pastRowLimit = Infinity;
        }
        // The overlay embed.js opened for an event from here was closed: the focus comes back to
        // what was pressed (partials/embed-frame raises this on the host's word).
        if (this.embedOnsite) {
            document.addEventListener('es-embed:closed', () => {
                const el = this.embedOpener;
                this.embedOpener = null;
                if (el && el.isConnected && el.focus) {
                    try { el.focus({ preventScroll: true }); } catch (e) {}
                }
            });
        }
        // Check localStorage for saved view preference. Skipped when ?layout= asked for a
        // specific view, and inside an embed: the embedding site chooses the layout, there
        // is no toggle in the frame to change it, and without this a preference the visitor
        // saved on the schedule's own page would silently override every embed of it.
        if (this.subdomain && this.route !== 'admin' && !this.embed && !this.layoutFromUrl) {
            try {
                const saved = localStorage.getItem('es_view_' + this.subdomain);
                if (saved && ['calendar', 'list'].includes(saved)) {
                    this.currentView = saved;
                    this.updateOuterContainers(saved, false);
                }
            } catch (e) {
                // localStorage not available
            }
        }

        // Update panel wrapper for initial view
        this.updatePanelWrapper(this.currentView);

        // Clean up early-load CSS override; Vue/inline styles now have correct values
        document.documentElement.removeAttribute('data-es-view');

        // A load that failed for want of a connection is tried again when there is one.
        window.addEventListener('online', () => {
            if (this.loadFailed) {
                this.retryLoad();
            }
        });

        if (this.isLoadingEvents) {
            // Ajax mode: fetch events, then init popups after data loads. The list layout needs the
            // wide (row-capped) upcoming set on first load, not just the current month grid.
            if (this.currentView === 'list') {
                this.fetchCalendarEvents({ skipMonthFilter: true });
            } else {
                this.fetchCalendarEvents();
            }
        } else {
            // Graphic mode: data already server-rendered
            this.$nextTick(() => {
                const showPastEventsBtn = document.getElementById('showPastEventsBtn');
                const pastEvents = document.querySelectorAll('.past-event');

                if (pastEvents.length > 0) {
                    showPastEventsBtn?.classList.remove('hidden');

                    if (showPastEventsBtn) {
                        showPastEventsBtn.onclick = function() {
                            pastEvents.forEach(event => {
                                event.classList.remove('hidden');
                            });
                            showPastEventsBtn.classList.add('hidden');
                        };
                    }
                }
            });
        }

        // Handle browser back/forward for AJAX month navigation
        if (ScheduleCalendarConfig.popstate) {
        window.addEventListener('popstate', (e) => {
            const params = new URLSearchParams(window.location.search);
            const month = parseInt(params.get('month')) || ScheduleCalendarConfig.nowMonth;
            const year = parseInt(params.get('year')) || ScheduleCalendarConfig.nowYear;
            if (month !== this.pageMonth || year !== this.pageYear) {
                this.pageMonth = month;
                this.pageYear = year;
                this.phoneDay = '';
                this.phoneShowPast = false;
                this.listDataLoaded = false;
                this.isLoadingEvents = true;
                this.fetchCalendarEventsForMonth(month, year);
            }
            if (!this.embed) {
                this.readFiltersFromUrl();
            }
        });
        }

        // Keep isNarrow in step with the viewport (see filterScopeIsMonth).
        if (window.matchMedia) {
            const narrowQuery = window.matchMedia('(max-width: 767.98px)');
            const onNarrowChange = (e) => { this.isNarrow = e.matches; };
            if (narrowQuery.addEventListener) {
                narrowQuery.addEventListener('change', onNarrowChange);
            } else if (narrowQuery.addListener) {
                narrowQuery.addListener(onNarrowChange);
            }
        }

        // Escape closes the filter panels wherever focus is. The search box handles its own
        // Escape first (clear, then close) and stops it from reaching here.
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && (this.showFiltersDrawer || this.showDesktopFiltersModal)) {
                this.closeFilterPanels();
            }
        });

    },
    updated() {
        this.watchListSentinel();
    }
});

// How the month prints a name (role/partials/month-script).
calendarApp.directive('clamp', window.monthClamp);

if (typeof FileReader !== 'undefined') {
    calendarApp.config.globalProperties.FileReader = FileReader;
}
calendarApp.directive('list-reveal', listReveal);
const calendarAppInstance = calendarApp.mount('#calendar-app[data-vue-root]');
window.calendarVueApp = calendarAppInstance;

// The filter buttons in the schedule's header (role/partials/headers/tools): a badge on each
// says how many filters are on. The buttons are drawn by the server and shown by the stylesheet.
function updateHeroFiltersButton() {
    if (! window.calendarVueApp) return;
    const count = window.calendarVueApp.activeFilterCount;
    ['hero-filters-badge', 'hero-filters-badge-mobile'].forEach((id) => {
        const badge = document.getElementById(id);
        if (! badge) return;
        badge.textContent = count > 0 ? count : '';
        badge.hidden = ! (count > 0);
    });
}

// Initial update and watch for changes
updateHeroFiltersButton();
calendarAppInstance.$watch('activeFilterCount', updateHeroFiltersButton);
}
