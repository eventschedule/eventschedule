// /admin/dashboard's scripts, moved out of the page's inline <script>s into the Vite build (lane I,
// the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation),
// in the order the page printed them: the live part (resources/views/admin/realtime/_script.blade.php,
// with the So far today charts it included inside its DOMContentLoaded closure, which were
// admin/realtime/_so-far-script), then the cards under it (which were admin/dashboard/_cards-script).
//
// The three values the server wrote into the old inline code (the words, the addresses and options,
// the first answer) are ONE nonce'd data island admin/realtime/_script prints where the script was,
// window.AdminDashboardConfig, read where they were read.
//
// Load order is part of the behaviour. The partial names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script (Chart.js
// and the Vue loader among them: Vue is still the global build here) and before those two. The live
// part only registers its DOMContentLoaded listener, still before the event; the cards' IIFE runs at
// once, as it did, and still finds the live part undrawn and waits for its word. The only listeners
// now registered ahead of the live part's are the inline ones the layout prints after the page,
// which touch nothing it draws. Every name here was a closure's or an IIFE's own; the two the parts
// share are on window by name (adminDashboardLiveDrawn and its event), as before.

const AdminDashboardConfig = window.AdminDashboardConfig;

    document.addEventListener('DOMContentLoaded', function () {
        var MSG = AdminDashboardConfig.msg;
        var CONFIG = AdminDashboardConfig.config;
        var INITIAL = AdminDashboardConfig.payload;
        var BASE_TITLE = document.title;
        var LOCALE = CONFIG.locale;

        var numberFormat = new Intl.NumberFormat(LOCALE + '-u-nu-latn');
        var percentFormat = null;
        try { percentFormat = new Intl.NumberFormat(LOCALE + '-u-nu-latn', { style: 'percent', maximumFractionDigits: 0, signDisplay: 'exceptZero' }); } catch (e) {}
        var relative = null, regionNames = null, clockFormat = null;
        var relativeExact = null;
        try { relative = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto', style: 'short' }); } catch (e) {}
        // "Left now" reads like a contradiction, so a phrase that already says when uses a number.
        try { relativeExact = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'always', style: 'short' }); } catch (e) {}
        try { regionNames = new Intl.DisplayNames([LOCALE], { type: 'region' }); } catch (e) {}
        // In the zone Trends uses (CONFIG.timezone), so the page reads one clock.
        try { clockFormat = new Intl.DateTimeFormat(LOCALE + '-u-nu-latn', { hour: 'numeric', minute: '2-digit', timeZone: CONFIG.timezone }); } catch (e) {
            try { clockFormat = new Intl.DateTimeFormat(LOCALE + '-u-nu-latn', { hour: 'numeric', minute: '2-digit' }); } catch (e2) {}
        }

        function unit(value, name) {
            try {
                return new Intl.NumberFormat(LOCALE + '-u-nu-latn', { style: 'unit', unit: name, unitDisplay: 'narrow' }).format(value);
            } catch (e) {
                return value + ' ' + name;
            }
        }

        // Colours are read from the live palette, never hardcoded: the theme picker switches between
        // six palettes without a reload, so they are re-read whenever the html element changes.
        function probe(className, property) {
            var el = document.createElement('span');
            el.className = className;
            el.style.display = 'none';
            document.body.appendChild(el);
            var value = getComputedStyle(el)[property];
            el.remove();
            return value;
        }
        function chartColors() {
            return {
                blue: getComputedStyle(document.documentElement).getPropertyValue('--brand-blue').trim() || '#4E81FA',
                gray: probe('bg-gray-300 dark:bg-gray-600', 'backgroundColor'),
                grid: probe('border-gray-200 dark:border-gray-700', 'borderTopColor'),
                ink: probe('text-gray-500 dark:text-gray-400', 'color'),
                green: probe('text-green-500', 'color'),
                white: probe('text-white', 'color'),
            };
        }

        /* Plain script, included INSIDE _script's DOMContentLoaded closure (it reads MSG and numberFormat
     there), never on its own. Brought over from Stackapella's Growth page (web/js/admin/growth-chart.js
     and FairCompare::judge), 2026-11-12. Its template is a string, so nothing a person typed can
     reach it: it prints numbers and the page's own words. Its colours are the --ap-* tokens through
     the so-far-* classes in _script's stylesheet, so every palette draws it in its own inks. */

        // How a gap between a count and what was expected is said, the same way everywhere on the
        // page: `n` now against `expected` if nothing had changed, where the baseline's own noise is
        // `k` times its size (1 for one day or span, 1/4 for the mean of four). Under 5 on both sides
        // nothing is said but the counts; within two chance-sized steps it is "About the same"; a
        // change is a count under 20 and a percentage from there, and "3 times as many" past +200%.
        function fairVerdict(n, expected, k) {
            var e = Math.max(0, expected || 0);
            var sigma = Math.sqrt(e * (1 + k));
            var out = { verdict: 'none', change: null, expected: e, low: Math.max(0, Math.round(e - 2 * sigma)), high: Math.round(e + 2 * sigma) };
            if (n === 0 && e < 0.5) return out;
            if (Math.max(n, e) < 5) { out.verdict = 'tooFew'; return out; }
            if (e < 0.5) { out.verdict = 'new'; return out; }
            var z = (n - e) / sigma;
            out.verdict = z >= 2 ? 'up' : (z <= -2 ? 'down' : (z >= 1.5 ? 'maybeUp' : (z <= -1.5 ? 'maybeDown' : 'same')));
            out.change = e < 20 ? { kind: 'count', value: Math.round(n - e) }
                : (n > 3 * e ? { kind: 'times', value: Math.round((n / e) * 2) / 2 } : { kind: 'percent', value: Math.round(((n - e) / e) * 100) });
            return out;
        }

        function changeText(change) {
            if (!change) return '';
            if (change.kind === 'times') return MSG.soFar.times.replace(':n', numberFormat.format(change.value));
            // The locale's own percent ("+41 %" in German); the caller sets the figure left to right,
            // or a Hebrew page reads "41%+".
            if (change.kind === 'percent' && percentFormat) return percentFormat.format(change.value / 100);
            var sign = change.value > 0 ? '+' : (change.value < 0 ? '\u2212' : '');
            return sign + numberFormat.format(Math.abs(change.value)) + (change.kind === 'percent' ? '%' : '');
        }

        // Up and down are blue and orange, never green and red: they hold apart for every common
        // colour blindness, and an ordinary dip should not read as an alarm. Always with a word.
        function verdictArrow(verdict) {
            return verdict === 'up' || verdict === 'maybeUp' || verdict === 'new' ? '↑' : (verdict === 'down' || verdict === 'maybeDown' ? '↓' : '');
        }

        var SO_FAR_H = 220;
        var SO_FAR_M = { top: 20, right: 14, bottom: 26, left: 40 };

        function soFarRunning(counts) {
            var sum = 0;
            return (counts || []).map(function (n) {
                if (n === null || n === undefined) return null;
                sum += n;
                return sum;
            });
        }

        // Three or four round gridline values from 0 to just above max.
        function soFarTicks(max) {
            if (!(max > 0)) return [0, 1];
            var raw = max / 3, pow = Math.pow(10, Math.floor(Math.log10(raw)));
            var step = (pow < 10 ? [1, 2, 5, 10] : [1, 2, 2.5, 5, 10]).map(function (m) { return m * pow; }).find(function (s) { return s >= raw; }) || 10 * pow;
            if (step < 1) step = 1;
            var out = [];
            for (var v = 0; v <= max + step * 0.001; v += step) out.push(Math.round(v * 100) / 100);
            if (out[out.length - 1] < max) out.push(out[out.length - 1] + step);
            return out;
        }

        // A sentence inside the chart, which is set left to right: isolated, so a Hebrew one keeps
        // its own order around its numbers.
        function soFarIsolate(text) {
            return '\u2068' + text + '\u2069';
        }

        function soFarRound(n) {
            return Math.abs(n) >= 1000 ? Math.round(n / 10) * 10 : Math.round(n);
        }

        var SoFarChart = {
            props: {
                chart: { type: Object, required: true },
                metric: { type: String, required: true },
                label: { type: String, required: true },
            },
            data: function () {
                return { width: 560, hover: null, pinned: null, table: false, H: SO_FAR_H, M: SO_FAR_M, t: MSG.soFar, verdicts: MSG.verdict, pageDir: CONFIG.rtl ? 'rtl' : 'ltr' };
            },
            template: `
<figure class="min-w-0 space-y-2" :data-chart="metric">
    <figcaption class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <span class="text-sm font-semibold text-gray-900 dark:text-white" v-text="label"></span>
        <span v-if="m && m.previousTotal !== null" class="text-xs text-gray-500 dark:text-gray-400" v-text="t.before_had.replace(':n', fmt(m.previousTotal))"></span>
    </figcaption>
    <p v-if="!m" class="py-10 text-sm text-gray-500 dark:text-gray-400" v-text="t.collecting"></p>
    <template v-else>
        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-400">
            <li class="inline-flex items-center gap-1.5"><svg width="18" height="6" aria-hidden="true"><line x1="0" y1="3" x2="18" y2="3" class="so-far-ink" stroke-width="2"></line></svg><span v-text="t.today"></span></li>
            <li v-if="s.before" class="inline-flex items-center gap-1.5"><svg width="18" height="6" aria-hidden="true"><line x1="0" y1="3" x2="18" y2="3" class="so-far-muted" stroke-width="1.5" stroke-dasharray="4 3"></line></svg><span v-text="t.yesterday"></span></li>
            <li v-if="s.usual" class="inline-flex items-center gap-1.5"><svg width="18" height="8" aria-hidden="true"><rect x="0" y="0" width="18" height="8" rx="2" class="so-far-band"></rect></svg><span v-text="t.usual.replace(':weekday', chart.weekday)"></span></li>
            <li v-if="s.projection" class="inline-flex items-center gap-1.5"><svg width="18" height="6" aria-hidden="true"><line x1="0" y1="3" x2="18" y2="3" class="so-far-ink" stroke-width="2" stroke-dasharray="1.5 3" stroke-linecap="round"></line></svg><span v-text="t.projected_legend"></span></li>
        </ul>
        <div v-show="!table" ref="box" class="relative" dir="ltr" @pointerleave="hover = pinned">
            <svg :width="width" :height="H" class="so-far-svg block max-w-full touch-pan-y select-none" role="img" :aria-label="summary" @pointermove="point" @pointerdown="pin">
                <g class="so-far-axis">
                    <g v-for="v in yTicks" :key="'y' + v">
                        <line :x1="M.left" :x2="width - M.right" :y1="sy(v)" :y2="sy(v)" class="so-far-grid" stroke-width="1" :opacity="v === 0 ? 1 : 0.6"></line>
                        <text :x="M.left - 6" :y="sy(v) + 3.5" text-anchor="end" class="so-far-muted-fill" v-text="fmt(v)"></text>
                    </g>
                    <text v-for="(tick, i) in m.ticks" :key="'x' + i" :x="sx(i * 6)" :y="H - 6" text-anchor="middle" class="so-far-muted-fill" v-text="tick"></text>
                </g>
                <g v-if="s.usual">
                    <path :d="band(s.usual.low, s.usual.high)" class="so-far-band"></path>
                    <path :d="line(s.usual.mean)" fill="none" class="so-far-muted" stroke-width="1" opacity="0.7"></path>
                </g>
                <path v-if="s.before" :d="line(s.before)" fill="none" class="so-far-muted" stroke-width="1.5" stroke-dasharray="5 4" data-line-before></path>
                <g v-if="s.projection" data-projection>
                    <path :d="band(s.projection.lowPath, s.projection.highPath)" class="so-far-fan"></path>
                    <path :d="line(s.projection.mean)" fill="none" class="so-far-ink" stroke-width="2" stroke-dasharray="1.5 4" stroke-linecap="round"></path>
                    <circle :cx="sx(24)" :cy="sy(s.projection.value)" r="4.5" class="so-far-ring" stroke-width="1.5"></circle>
                    <text :x="sx(24) - 8" :y="sy(s.projection.value) - 9" text-anchor="end" class="so-far-label so-far-ink-fill" v-text="projectedLabel"></text>
                </g>
                <line :x1="sx(nowX)" :x2="sx(nowX)" :y1="M.top - 6" :y2="H - M.bottom" class="so-far-muted" stroke-width="1" opacity="0.6"></line>
                <text :x="sx(nowX)" :y="M.top - 9" text-anchor="middle" class="so-far-axis so-far-muted-fill" v-text="isolate(t.now)"></text>
                <path :d="line(s.today)" fill="none" class="so-far-ink" stroke-width="2" stroke-linejoin="round" data-line-today></path>
                <circle :cx="sx(nowX)" :cy="sy(s.soFar)" r="4" class="so-far-dot" stroke-width="2"></circle>
                <text :x="sx(nowX) + nowLabel.dx" :y="sy(s.soFar) + nowLabel.dy" :text-anchor="nowLabel.anchor" class="so-far-label so-far-strong so-far-ink-fill" v-text="atNowLabel"></text>
                <line v-if="hover !== null" :x1="sx(hover)" :x2="sx(hover)" :y1="M.top" :y2="H - M.bottom" class="so-far-ink" stroke-width="1" opacity="0.35"></line>
            </svg>
            <div v-if="hover !== null" class="so-far-tip pointer-events-none absolute top-1 rounded-lg px-2.5 py-1.5 text-xs shadow" :style="tipStyle" :dir="pageDir" v-text="tip"></div>
        </div>
        <dl v-if="rows.length" class="space-y-1.5 border-t so-far-rule pt-3">
            <div v-for="row in rows" :key="row.key" class="text-sm" :data-row="row.key" :data-verdict="row.v.verdict">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <dt class="min-w-0 text-gray-600 dark:text-gray-400" v-text="row.name"></dt>
                    <dd class="flex shrink-0 items-baseline gap-2 tabular-nums">
                        <span class="text-gray-500 dark:text-gray-400" v-text="fmt(Math.round(row.v.expected))"></span>
                        <b v-if="row.v.change" class="font-semibold text-gray-900 dark:text-white" dir="ltr" v-text="changeText(row.v.change)"></b>
                        <span class="so-far-chip" :class="'is-' + row.v.verdict"><span v-if="arrow(row.v.verdict)" class="so-far-arrow" aria-hidden="true" v-text="arrow(row.v.verdict)"></span><span v-text="verdicts[row.v.verdict]"></span></span>
                    </dd>
                </div>
                <p v-if="row.range" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400" v-text="row.range"></p>
            </div>
        </dl>
        <p v-if="!rows.length" class="text-sm text-gray-500 dark:text-gray-400" v-text="t.no_count"></p>
        <p v-if="hiddenLine" class="text-xs text-gray-500 dark:text-gray-400" v-text="hiddenLine"></p>
        <button type="button" class="event-link text-xs" :aria-expanded="table ? 'true' : 'false'" @click="table = !table" v-text="table ? t.show_chart : t.show_table"></button>
        <div v-if="table" class="max-h-96 overflow-auto">
            <table class="w-full text-sm">
                <caption class="pb-1 text-start text-xs text-gray-500 dark:text-gray-400" v-text="t.table_caption.replace(':what', label)"></caption>
                <thead class="text-xs text-gray-500 dark:text-gray-400"><tr>
                    <th scope="col" class="py-1 pe-2 text-start font-semibold" v-text="t.col_by"></th>
                    <th scope="col" class="px-2 py-1 text-end font-semibold" v-text="t.today"></th>
                    <th v-if="s.before" scope="col" class="px-2 py-1 text-end font-semibold" v-text="t.yesterday"></th>
                    <th v-if="s.usual" scope="col" class="px-2 py-1 text-end font-semibold" v-text="t.col_usual"></th>
                    <th v-if="s.projection" scope="col" class="ps-2 py-1 text-end font-semibold" v-text="t.col_projected"></th>
                </tr></thead>
                <tbody class="tabular-nums">
                    <tr v-for="r in tableRows" :key="r.hour">
                        <th scope="row" class="py-1 pe-2 text-start font-normal text-gray-500 dark:text-gray-400" v-text="r.by"></th>
                        <td class="px-2 py-1 text-end text-gray-900 dark:text-white" v-text="r.today"></td>
                        <td v-if="s.before" class="px-2 py-1 text-end text-gray-900 dark:text-white" v-text="r.before"></td>
                        <td v-if="s.usual" class="px-2 py-1 text-end text-gray-500 dark:text-gray-400" v-text="r.usual"></td>
                        <td v-if="s.projection" class="ps-2 py-1 text-end text-gray-500 dark:text-gray-400" v-text="r.projected"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </template>
</figure>`,
            computed: {
                m: function () {
                    return (this.chart.metrics || {})[this.metric] || null;
                },
                // How far this metric is counted today: visits a few minutes behind the clock.
                cut: function () {
                    return (this.m && this.m.cut) || { slot: 0, fraction: 0, label: '' };
                },
                nowX: function () {
                    return (this.cut.slot || 0) + (this.cut.fraction || 0);
                },
                // Beside the dot; above it where the projection runs on from it, and below it
                // where the projection's label would sit on it (the evening, when the two meet).
                nowLabel: function () {
                    var p = this.s.projection, x = this.sx(this.nowX);
                    var end = !!p || x > this.width * 0.6;
                    var below = p && Math.abs(this.sy(this.s.soFar) - this.sy(p.value)) < 18 && this.sy(this.s.soFar) + 17 < this.H - this.M.bottom - 4;
                    var dy = p ? (below ? 17 : -9) : 4;
                    return { dx: end ? -8 : 8, dy: dy, anchor: end ? 'end' : 'start' };
                },
                // Each line as [hour, running total] points, x from 0 (midnight) to 24.
                s: function () {
                    var m = this.m, slot = this.cut.slot || 0, nowX = this.nowX;
                    if (!m) return { today: [[0, 0]], before: null, usual: null, projection: null, soFar: 0 };
                    var today = soFarRunning(m.now);
                    var soFar = m.soFar;
                    var points = function (arr) { return [[0, 0]].concat(arr.map(function (v, i) { return [i + 1, v]; })); };
                    var todayPts = [[0, 0]].concat(today.slice(0, slot).map(function (v, i) { return [i + 1, v]; })).concat([[nowX, soFar]]);
                    var p = m.projection;
                    // A running total cannot end below what is already in, so the fan is held at it.
                    var along = function (arr) { return [[nowX, soFar]].concat((arr || []).map(function (v, j) { return [slot + j + 1, Math.max(v, soFar)]; })); };
                    return {
                        today: todayPts,
                        before: m.previous ? points(soFarRunning(m.previous)) : null,
                        usual: m.usual ? { low: points(m.usual.low), high: points(m.usual.high), mean: points(m.usual.mean) } : null,
                        projection: p && p.shown && p.path ? { mean: along(p.path.mean), lowPath: along(p.path.low), highPath: along(p.path.high), value: p.value, low: p.low, high: p.high } : null,
                        soFar: soFar,
                    };
                },
                yMax: function () {
                    var s = this.s, values = [];
                    [s.today, s.before, s.usual && s.usual.high, s.projection && s.projection.highPath].forEach(function (pts) {
                        (pts || []).forEach(function (pt) { if (isFinite(pt[1])) values.push(pt[1]); });
                    });
                    // Headroom over the now dot, so its label never sits on the "Now" label.
                    return Math.max.apply(null, [1, s.soFar * 1.15].concat(values));
                },
                yTicks: function () {
                    return soFarTicks(this.yMax);
                },
                atNowLabel: function () {
                    return soFarIsolate(this.t.at_now.replace(':n', this.fmt(this.s.soFar)).replace(':time', this.cut.label));
                },
                projectedLabel: function () {
                    var p = this.s.projection;
                    return p ? soFarIsolate(this.t.projected.replace(':n', this.fmt(soFarRound(p.value))).replace(':low', this.fmt(soFarRound(p.low))).replace(':high', this.fmt(soFarRound(p.high)))) : '';
                },
                hiddenLine: function () {
                    var p = this.m && this.m.projection;
                    if (!p || p.shown) return '';
                    if (p.hidden === 'early') return p.showsFrom === null ? '' : this.t.hidden_early.replace(':time', p.showsFrom);
                    return p.hidden === 'tooFew' ? this.t.hidden_too_few : this.t.hidden_no_history;
                },
                // Against yesterday by now, and against a usual day of this weekday by now.
                rows: function () {
                    var m = this.m, t = this.t, out = [];
                    if (!m) return out;
                    if (m.previousByNow !== null) {
                        out.push({ key: 'previous', name: t.yesterday_by.replace(':time', this.cut.label), v: fairVerdict(m.soFar, m.previousByNow, 1), range: '' });
                    }
                    if (m.usual) {
                        var v = fairVerdict(m.soFar, m.usual.byNow, 1 / m.usual.available);
                        var said = v.verdict !== 'none' && v.verdict !== 'tooFew';
                        // The range the band draws at this time (the lowest and highest of those
                        // days), not the verdict's chance range: one card, one "usual".
                        out.push({ key: 'usual', name: t.usual_by.replace(':weekday', this.chart.weekday).replace(':time', this.cut.label), v: v, range: said ? t.usually.replace(':low', this.fmt(Math.round(m.usual.lowByNow))).replace(':high', this.fmt(Math.round(m.usual.highByNow))) : '' });
                    }
                    return out;
                },
                summary: function () {
                    var before = this.s.before ? this.valueAt(this.s.before, this.nowX) : null;
                    if (before === null) return this.t.summary_alone.replace(':what', this.label).replace(':n', this.fmt(this.s.soFar)).replace(':time', this.cut.label);
                    return this.t.summary.replace(':what', this.label).replace(':n', this.fmt(this.s.soFar)).replace(':time', this.cut.label)
                        .replace(':before', this.fmt(Math.round(before)));
                },
                tip: function () {
                    var x = this.hover, t = this.t, s = this.s;
                    if (x === null) return '';
                    var parts = [t.tip_by.replace(':time', this.m.hours[x % 24])];
                    if (x <= this.nowX) parts.push(t.tip_today.replace(':n', this.fmt(Math.round(this.valueAt(s.today, x)))));
                    if (s.before) parts.push(t.tip_yesterday.replace(':n', this.fmt(Math.round(this.valueAt(s.before, x)))));
                    if (s.usual) parts.push(t.tip_usual.replace(':low', this.fmt(Math.round(this.valueAt(s.usual.low, x)))).replace(':high', this.fmt(Math.round(this.valueAt(s.usual.high, x)))));
                    if (s.projection && x > this.nowX) parts.push(t.tip_projected.replace(':n', this.fmt(soFarRound(this.valueAt(s.projection.mean, x)))));
                    return parts.join(', ');
                },
                tipStyle: function () {
                    var x = this.sx(this.hover || 0);
                    // Physical sides: the chart runs left to right on every page, while the tip
                    // itself takes the page's direction, which would turn inline sides around.
                    return x > this.width / 2 ? { right: (this.width - x + 8) + 'px' } : { left: (x + 8) + 'px' };
                },
                tableRows: function () {
                    var self = this, s = this.s, slot = this.cut.slot || 0;
                    var rows = [];
                    for (var i = 0; i < 24; i++) {
                        var x = i + 1;
                        rows.push({
                            hour: i,
                            by: i === slot ? self.cut.label : (i === 23 ? self.m.ticks[4] : self.m.hours[i + 1]),
                            today: i <= slot ? self.fmt(Math.round(self.valueAt(s.today, Math.min(x, self.nowX)))) : '',
                            // The row for the hour under way is read at the cut, every column of it.
                            before: s.before ? self.fmt(Math.round(self.valueAt(s.before, i === slot ? self.nowX : x))) : '',
                            usual: s.usual ? self.t.range.replace(':low', self.fmt(Math.round(self.valueAt(s.usual.low, i === slot ? self.nowX : x)))).replace(':high', self.fmt(Math.round(self.valueAt(s.usual.high, i === slot ? self.nowX : x)))) : '',
                            projected: s.projection && i > slot ? self.fmt(soFarRound(s.projection.mean[i - slot + 1][1])) : '',
                        });
                    }
                    return rows;
                },
            },
            mounted: function () {
                this.watchBox();
            },
            // The box exists only once the metric has numbers, which can be after mounting.
            updated: function () {
                this.watchBox();
            },
            beforeUnmount: function () {
                if (this.observer) this.observer.disconnect();
            },
            methods: {
                fmt: function (n) { return numberFormat.format(n || 0); },
                changeText: changeText,
                arrow: verdictArrow,
                isolate: soFarIsolate,
                watchBox: function () {
                    var self = this, box = this.$refs.box;
                    if (!box || this.watched === box) return;
                    this.watched = box;
                    this.fit();
                    if (!('ResizeObserver' in window)) return;
                    if (!this.observer) this.observer = new ResizeObserver(function () { self.fit(); });
                    this.observer.observe(box);
                },
                fit: function () {
                    var w = this.$refs.box && this.$refs.box.clientWidth;
                    if (w) this.width = Math.max(260, Math.round(w));
                },
                sx: function (hour) {
                    // Left to right on every page, like the Trends chart: a clock runs that way.
                    return this.M.left + (hour / 24) * (this.width - this.M.left - this.M.right);
                },
                sy: function (v) {
                    var top = this.yTicks[this.yTicks.length - 1] || 1;
                    return this.M.top + (1 - v / top) * (this.H - this.M.top - this.M.bottom);
                },
                line: function (pts) {
                    var self = this;
                    return (pts || []).map(function (pt, i) { return (i ? 'L' : 'M') + self.sx(pt[0]).toFixed(1) + ' ' + self.sy(pt[1]).toFixed(1); }).join(' ');
                },
                band: function (low, high) {
                    var self = this;
                    if (!low || !high) return '';
                    return this.line(low) + ' ' + high.slice().reverse().map(function (pt) { return 'L' + self.sx(pt[0]).toFixed(1) + ' ' + self.sy(pt[1]).toFixed(1); }).join(' ') + ' Z';
                },
                // A line's value at hour x, straight between its points.
                valueAt: function (pts, x) {
                    if (!pts || !pts.length) return 0;
                    for (var i = 1; i < pts.length; i++) {
                        var a = pts[i - 1], b = pts[i];
                        if (x >= a[0] && x <= b[0]) return b[0] === a[0] ? b[1] : a[1] + ((b[1] - a[1]) * (x - a[0])) / (b[0] - a[0]);
                    }
                    return pts[pts.length - 1][1];
                },
                point: function (event) {
                    if (this.pinned !== null) return;
                    this.hover = this.hourAt(event);
                },
                pin: function (event) {
                    var h = this.hourAt(event);
                    this.pinned = this.pinned === h ? null : h;
                    this.hover = this.pinned === null ? h : this.pinned;
                },
                hourAt: function (event) {
                    var box = event.currentTarget.getBoundingClientRect();
                    var x = event.clientX - box.left;
                    var h = ((x - this.M.left) / (this.width - this.M.left - this.M.right)) * 24;
                    return Math.min(24, Math.max(0, Math.round(h)));
                },
            },
        };

        // The longer periods (7 days, 4 weeks, this month; RealtimeSoFar::periodSeries()), day by
        // day as columns: this period in ink, the same day of the period before as a grey tick
        // across its column, today lighter, and the rest of today as a dashed outline up to its
        // projection, with a whisker for the range. Brought over from Stackapella's column charts.
        var SO_FAR_COL_M = { top: 20, right: 10, bottom: 26, left: 40 };

        var SoFarColumns = {
            props: {
                chart: { type: Object, required: true },
                metric: { type: String, required: true },
                label: { type: String, required: true },
            },
            data: function () {
                return { width: 560, hover: null, table: false, H: 200, M: SO_FAR_COL_M, t: MSG.soFar, verdicts: MSG.verdict, pageDir: CONFIG.rtl ? 'rtl' : 'ltr' };
            },
            template: `
<figure class="min-w-0 space-y-2" :data-chart="metric" data-chart-kind="days">
    <figcaption class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <span class="text-sm font-semibold text-gray-900 dark:text-white" v-text="label"></span>
        <span v-if="m && m.previousTotal !== null" class="text-xs text-gray-500 dark:text-gray-400" v-text="header"></span>
    </figcaption>
    <p v-if="!m" class="py-10 text-sm text-gray-500 dark:text-gray-400" v-text="t.collecting"></p>
    <template v-else>
        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-400">
            <li class="inline-flex items-center gap-1.5"><svg width="10" height="10" aria-hidden="true"><rect x="0" y="0" width="10" height="10" rx="2" class="so-far-col"></rect></svg><span v-text="t.this_period"></span></li>
            <li class="inline-flex items-center gap-1.5"><svg width="14" height="6" aria-hidden="true"><line x1="0" y1="3" x2="14" y2="3" class="so-far-muted" stroke-width="2"></line></svg><span v-text="t['before_' + chart.period]"></span></li>
            <li v-if="dayProjection" class="inline-flex items-center gap-1.5"><svg width="12" height="12" aria-hidden="true"><rect x="0.5" y="0.5" width="11" height="11" fill="none" class="so-far-ink" stroke-dasharray="2 2"></rect></svg><span v-text="t.projected_legend"></span></li>
        </ul>
        <div v-show="!table" ref="box" class="relative" dir="ltr" @pointerleave="hover = null">
            <svg :width="width" :height="H" class="so-far-svg block max-w-full touch-pan-y select-none" role="img" :aria-label="summary" @pointermove="point">
                <g class="so-far-axis">
                    <g v-for="v in yTicks" :key="'y' + v">
                        <line :x1="M.left" :x2="width - M.right" :y1="sy(v)" :y2="sy(v)" class="so-far-grid" stroke-width="1" :opacity="v === 0 ? 1 : 0.6"></line>
                        <text :x="M.left - 6" :y="sy(v) + 3.5" text-anchor="end" class="so-far-muted-fill" v-text="fmt(v)"></text>
                    </g>
                    <template v-for="(slot, i) in m.slots" :key="'x' + i">
                        <text v-if="showLabel(i)" :x="cx(i)" :y="H - 6" text-anchor="middle" class="so-far-muted-fill" v-text="slot.label"></text>
                    </template>
                </g>
                <rect v-if="hover !== null" :x="cx(hover) - band / 2" :y="M.top" :width="band" :height="H - M.top - M.bottom" class="so-far-hover"></rect>
                <g v-for="(n, i) in m.now" :key="'c' + i">
                    <rect v-if="n !== null && n > 0" :x="cx(i) - colW / 2" :y="sy(n)" :width="colW" :height="Math.max(0, sy(0) - sy(n))" rx="2" class="so-far-col" :class="i === m.todayIndex ? 'is-today' : ''"></rect>
                </g>
                <g v-if="dayProjection" data-projection>
                    <rect :x="cx(m.todayIndex) - colW / 2" :y="sy(dayProjection.value)" :width="colW" :height="Math.max(0, sy(m.now[m.todayIndex] || 0) - sy(dayProjection.value))" fill="none" class="so-far-ink" stroke-width="1" stroke-dasharray="3 2"></rect>
                    <line :x1="cx(m.todayIndex)" :x2="cx(m.todayIndex)" :y1="sy(dayProjection.low)" :y2="sy(dayProjection.high)" class="so-far-ink" stroke-width="1"></line>
                    <line :x1="cx(m.todayIndex) - 3" :x2="cx(m.todayIndex) + 3" :y1="sy(dayProjection.high)" :y2="sy(dayProjection.high)" class="so-far-ink" stroke-width="1"></line>
                </g>
                <g v-for="(n, i) in m.previous" :key="'p' + i">
                    <line v-if="n !== null" :x1="cx(i) - band * 0.42" :x2="cx(i) + band * 0.42" :y1="sy(n)" :y2="sy(n)" class="so-far-muted" stroke-width="2" stroke-linecap="round"></line>
                </g>
            </svg>
            <div v-if="hover !== null" class="so-far-tip pointer-events-none absolute top-1 rounded-lg px-2.5 py-1.5 text-xs shadow" :style="tipStyle" :dir="pageDir" v-text="tip"></div>
        </div>
        <dl v-if="rows.length" class="space-y-1.5 border-t so-far-rule pt-3">
            <div v-for="row in rows" :key="row.key" class="text-sm" :data-row="row.key" :data-verdict="row.v.verdict">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <dt class="min-w-0 text-gray-600 dark:text-gray-400" v-text="row.name"></dt>
                    <dd class="flex shrink-0 items-baseline gap-2 tabular-nums">
                        <span class="text-gray-500 dark:text-gray-400" v-text="fmt(Math.round(row.v.expected))"></span>
                        <b v-if="row.v.change" class="font-semibold text-gray-900 dark:text-white" dir="ltr" v-text="changeText(row.v.change)"></b>
                        <span class="so-far-chip" :class="'is-' + row.v.verdict"><span v-if="arrow(row.v.verdict)" class="so-far-arrow" aria-hidden="true" v-text="arrow(row.v.verdict)"></span><span v-text="verdicts[row.v.verdict]"></span></span>
                    </dd>
                </div>
                <p v-if="row.range" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400" v-text="row.range"></p>
            </div>
        </dl>
        <p v-if="!rows.length" class="text-sm text-gray-500 dark:text-gray-400" v-text="t.no_count"></p>
        <p v-if="projectionLine" class="text-xs text-gray-500 dark:text-gray-400" v-text="projectionLine"></p>
        <button type="button" class="event-link text-xs" :aria-expanded="table ? 'true' : 'false'" @click="table = !table" v-text="table ? t.show_chart : t.show_table"></button>
        <div v-if="table" class="max-h-96 overflow-auto">
            <table class="w-full text-sm">
                <caption class="pb-1 text-start text-xs text-gray-500 dark:text-gray-400" v-text="label"></caption>
                <thead class="text-xs text-gray-500 dark:text-gray-400"><tr>
                    <th scope="col" class="py-1 pe-2 text-start font-semibold" v-text="t.col_day"></th>
                    <th scope="col" class="px-2 py-1 text-end font-semibold" v-text="t.this_period"></th>
                    <th scope="col" class="ps-2 py-1 text-end font-semibold" v-text="t['before_' + chart.period]"></th>
                </tr></thead>
                <tbody class="tabular-nums">
                    <tr v-for="(slot, i) in m.slots" :key="slot.date">
                        <th scope="row" class="py-1 pe-2 text-start font-normal text-gray-500 dark:text-gray-400" v-text="slot.title"></th>
                        <td class="px-2 py-1 text-end text-gray-900 dark:text-white" v-text="m.now[i] === null ? '' : (i === m.todayIndex ? t.so_far.replace(':n', fmt(m.now[i])) : fmt(m.now[i]))"></td>
                        <td class="ps-2 py-1 text-end text-gray-900 dark:text-white" v-text="m.previous[i] === null ? '' : fmt(m.previous[i])"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </template>
</figure>`,
            computed: {
                m: function () {
                    return (this.chart.metrics || {})[this.metric] || null;
                },
                count: function () {
                    return this.m ? this.m.slots.length : 1;
                },
                band: function () {
                    return (this.width - this.M.left - this.M.right) / this.count;
                },
                colW: function () {
                    return Math.max(2, Math.min(28, this.band * 0.6));
                },
                dayProjection: function () {
                    var p = this.m && this.m.projection;
                    return p && p.day ? p.day : null;
                },
                yMax: function () {
                    var m = this.m, values = [1];
                    if (!m) return 1;
                    m.now.concat(m.previous).forEach(function (n) { if (n !== null) values.push(n); });
                    if (this.dayProjection) values.push(this.dayProjection.high);
                    return Math.max.apply(null, values);
                },
                yTicks: function () {
                    return soFarTicks(this.yMax);
                },
                header: function () {
                    var m = this.m;
                    var words = this.chart.period === 'month' ? this.t.last_month_had : this.t.period_had;
                    return this.t.so_far.replace(':n', this.fmt(m.soFar)) + ' · ' + words.replace(':n', this.fmt(m.previousTotal));
                },
                // Against the period before, cut at the same time; 7 days against a usual week too.
                rows: function () {
                    var m = this.m, t = this.t, out = [], time = this.m ? this.m.cut.label : '';
                    if (!m) return out;
                    var prev = m.compare.previous;
                    if (prev) {
                        var name = prev.scaled ? t.previous_month_scaled : t['previous_' + this.chart.period].replace(':time', time);
                        out.push({ key: 'previous', name: name, v: fairVerdict(m.soFar, prev.expected, 1), range: '' });
                    }
                    var usual = m.compare.usual;
                    if (usual) {
                        var v = fairVerdict(m.soFar, usual.expected, 1 / usual.available);
                        var said = v.verdict !== 'none' && v.verdict !== 'tooFew';
                        out.push({ key: 'usual', name: t.usual_week.replace(':time', time), v: v, range: said ? t.usually.replace(':low', this.fmt(usual.low)).replace(':high', this.fmt(usual.high)) : '' });
                    }
                    return out;
                },
                projectionLine: function () {
                    var p = this.m && this.m.projection, t = this.t;
                    if (!p) return '';
                    if (p.shown) {
                        var words = this.chart.period === 'month' ? t.projected_month : t.projected_period;
                        return words.replace(':n', this.fmt(soFarRound(p.value))).replace(':low', this.fmt(soFarRound(p.low))).replace(':high', this.fmt(soFarRound(p.high)));
                    }
                    if (p.hidden === 'early') return this.chart.period === 'month' ? t.hidden_month_early : '';
                    return p.hidden === 'tooFew' ? (this.chart.period === 'month' ? t.hidden_too_few_month : t.hidden_too_few) : t.hidden_no_history;
                },
                summary: function () {
                    return this.m ? this.t.summary_period.replace(':what', this.label).replace(':n', this.fmt(this.m.soFar)) : this.label;
                },
                tip: function () {
                    var i = this.hover, m = this.m, t = this.t;
                    if (i === null || !m) return '';
                    var parts = [m.slots[i].title];
                    if (m.now[i] !== null) parts.push(i === m.todayIndex ? t.so_far.replace(':n', this.fmt(m.now[i])) : this.fmt(m.now[i]));
                    if (m.previous[i] !== null) parts.push(t.tip_before.replace(':n', this.fmt(m.previous[i])));
                    return parts.join(', ');
                },
                tipStyle: function () {
                    var x = this.cx(this.hover || 0);
                    return x > this.width / 2 ? { right: (this.width - x + 8) + 'px' } : { left: (x + 8) + 'px' };
                },
            },
            mounted: function () {
                this.watchBox();
            },
            updated: function () {
                this.watchBox();
            },
            beforeUnmount: function () {
                if (this.observer) this.observer.disconnect();
            },
            methods: {
                fmt: function (n) { return numberFormat.format(n || 0); },
                changeText: changeText,
                arrow: verdictArrow,
                watchBox: SoFarChart.methods.watchBox,
                fit: SoFarChart.methods.fit,
                cx: function (i) {
                    return this.M.left + (i + 0.5) * this.band;
                },
                sy: function (v) {
                    var top = this.yTicks[this.yTicks.length - 1] || 1;
                    return this.M.top + (1 - v / top) * (this.H - this.M.top - this.M.bottom);
                },
                // Every day for a week; a week apart for a longer period.
                showLabel: function (i) {
                    return this.count <= 7 || i % 7 === 0;
                },
                point: function (event) {
                    var box = event.currentTarget.getBoundingClientRect();
                    var i = Math.floor((event.clientX - box.left - this.M.left) / this.band);
                    this.hover = i >= 0 && i < this.count ? i : null;
                },
            },
        };

        Vue.createApp({
            components: { 'so-far-chart': SoFarChart, 'so-far-columns': SoFarColumns },
            data: function () {
                return {
                    msg: MSG,
                    icons: CONFIG.icons,
                    p: INITIAL,
                    status: 'live',
                    stopMessage: null,
                    pinging: false,
                    who: INITIAL.who || 'all',
                    all: !!INITIAL.all,
                    admins: !!INITIAL.admins,
                    filters: Object.assign({}, INITIAL.filters || {}),
                    expanded: null,
                    held: null,
                    pointerIn: false,
                    focusIn: false,
                    chartTries: 0,
                    freshTimer: null,
                    activityAll: false,
                    feed: (INITIAL.activity && INITIAL.activity.feed) || INITIAL.feed || null,
                    signupsAll: false,
                    bumped: {},
                    expandedCards: { pages: false, sources: false, countries: false },
                    // The country whose block menu is open (_breakdown), or null.
                    blockMenu: null,
                    // The breakdown cards' span: '30m' is the live poll, the rest the hourly totals.
                    cardsRange: CONFIG.cards || '30m',
                    rangeCards: null,
                    // How many rows of each list are out of sight at xl (measureOverflow).
                    hiddenBelow: { feed: 0, signups: 0 },
                    fresh: {},
                    lastOk: Date.now(),
                    nowMs: Date.now(),
                    failures: 0,
                    retryAt: 0,
                    inflight: false,
                    queued: false,
                    timer: null,
                    debounce: null,
                    titleDot: false,
                    seenCursor: INITIAL.activity ? INITIAL.activity.cursor : null,
                    // Asked the first time the card nears the screen (watchTrends), never with the page.
                    trends: null,
                    trendRange: CONFIG.trend || '24h',
                    trendsWatched: false,
                    // The card has come near the screen and been asked for (watchTrends).
                    trendsAsked: false,
                    // The corner card's figures (hosted): null until they arrive.
                    revenue: null,
                    trendMetric: 'views',
                    trendsLoading: false,
                    // So far today (RealtimeSoFar): null until it arrives, then once a minute.
                    soFar: null,
                    soFarAsked: false,
                    // The period the card reads, remembered in this browser (a convenience, so
                    // read and written in try/catch); asked from the server with ?period=.
                    soFarPeriod: (function () { try { var v = localStorage.getItem('admin-so-far-period'); return ['today', '7d', '28d', 'month'].indexOf(v) >= 0 ? v : 'today'; } catch (e) { return 'today'; } })(),
                    soFarLoading: false,
                    trendTries: 0,
                };
            },

            computed: {
                // "Times are Israel Time. It is 5:06 PM there now." The zone named in the reader's
                // language, the time the server's own (the card's cut).
                soFarClock: function () {
                    var c = this.soFar, zone = c ? c.zone : '';
                    if (!c) return '';
                    try {
                        var part = new Intl.DateTimeFormat(LOCALE, { timeZone: c.zone, timeZoneName: 'longGeneric' }).formatToParts(new Date())
                            .find(function (one) { return one.type === 'timeZoneName'; });
                        if (part) zone = part.value;
                    } catch (e) {}
                    return this.msg.soFar.clock.replace(':zone', zone).replace(':time', c.cut);
                },
                statusWord: function () {
                    return this.status === 'live' ? this.msg.live : (this.status === 'reconnecting' ? this.msg.reconnecting : this.msg.stopped);
                },
                lastUpdatedText: function () {
                    return this.msg.lastUpdated.replace(':time', this.ago(Math.round((this.nowMs - this.lastOk) / 1000), true));
                },
                // Derived from the state, not location.href, so it is reactive and carries the filters.
                pageHref: function () {
                    var query = this.urlParams().toString();
                    return CONFIG.pageUrl + (query ? '?' + query : '');
                },
                whoOptions: function () {
                    var counts = this.p.counts || { all: 0, signed_in: 0, anonymous: 0 };
                    return [
                        { value: 'all', label: this.msg.all, count: counts.all },
                        { value: 'signed_in', label: this.msg.signedIn, count: counts.signed_in },
                        { value: 'anonymous', label: this.msg.anonymous, count: counts.anonymous },
                    ];
                },
                filterChips: function () {
                    var self = this, labels = this.p.filter_labels || {};
                    var types = { surface: this.msg.filterSurface, page: this.msg.filterPage, source: this.msg.filterSource, country: this.msg.filterCountry };
                    return Object.keys(this.filters).map(function (key) {
                        var label = labels[key] || self.filters[key];
                        return { key: key, type: types[key] || key, label: key === 'country' ? self.countryName(label) : label };
                    });
                },
                // While the pointer or focus is in the list, or a row is open, values keep updating but
                // the order and the group a row sits in are held, so nothing jumps out from under a click.
                visitorRows: function () {
                    var groups = { now: (this.p.visitors && this.p.visitors.now) || [], earlier: (this.p.visitors && this.p.visitors.earlier) || [] };
                    if (!this.held) return groups;

                    var byId = {}, used = {}, out = { now: [], earlier: [] };
                    groups.now.concat(groups.earlier).forEach(function (person) {
                        byId[person.id] = person;
                        person.aliases.forEach(function (alias) { byId[alias] = byId[alias] || person; });
                    });
                    var self = this;
                    ['now', 'earlier'].forEach(function (group) {
                        self.held[group].forEach(function (id) {
                            var person = byId[id];
                            if (person && !used[person.id]) { used[person.id] = true; out[group].push(person); }
                        });
                    });
                    ['now', 'earlier'].forEach(function (group) {
                        groups[group].forEach(function (person) {
                            if (!used[person.id]) { used[person.id] = true; out[group].push(person); }
                        });
                    });
                    return out;
                },
                details: function () {
                    var data = this.p.expanded;
                    if (!data || !this.expanded) return null;
                    if (data.person_id === this.expanded) return data;
                    var person = this.findPerson(this.expanded);
                    return person && (person.id === data.person_id || person.aliases.indexOf(data.person_id) >= 0) ? data : null;
                },
                // The live half hour from the poll, or a longer range from the hourly totals
                // (fetchRangeCards), whose rows are counts only and filter nothing.
                cards: function () {
                    var live = this.cardsRange === '30m';
                    var b = live ? (this.p.breakdowns || {}) : (this.rangeCards || {});
                    var views = live ? this.msg.unitViews30 : this.msg.unitViews[this.cardsRange];
                    var visits = live ? this.msg.unitVisits30 : this.msg.unitVisits[this.cardsRange];
                    var note = !live && this.p.filtered ? ' · ' + this.msg.notFiltered : '';
                    var loading = !live && !this.rangeCards;
                    return [
                        { id: 'pages', title: this.msg.topPages, unit: views + note, filter: 'page', rows: b.pages || [], loading: loading },
                        { id: 'sources', title: this.msg.sources, unit: visits + note, filter: 'source', rows: b.sources || [], loading: loading },
                        { id: 'countries', title: this.msg.countries, unit: views + note, filter: 'country', rows: b.countries || [], loading: loading },
                    ];
                },
                cardsShown: function () {
                    return this.cardsRange !== '30m' || this.hasAnyone;
                },
                cardsRangeOptions: function () {
                    var self = this;
                    return ['30m', '24h', '7d', '30d'].map(function (value) { return { value: value, label: value === '30m' ? self.msg.range30m : self.msg.range[value] }; });
                },
                // "Counted from ..." while the totals began inside the range.
                cardsSince: function () {
                    if (this.cardsRange === '30m' || !this.rangeCards || !this.rangeCards.since) return '';
                    try {
                        return this.msg.trendSince.replace(':time', new Intl.DateTimeFormat(CONFIG.locale, { timeZone: CONFIG.timezone, dateStyle: 'medium', timeStyle: 'short' }).format(new Date(this.rangeCards.since)));
                    } catch (e) {
                        return '';
                    }
                },
                // The board's columns: one per part of the site, except Sign up & log in, a doorway
                // with a row or two, which stacks under the app. A fixed rule, never "the shortest",
                // so a column does not move between polls.
                boardColumns: function () {
                    var areas = (this.p.overview && this.p.overview.now_by_surface) || [], columns = [], door = null;
                    areas.forEach(function (area) {
                        if (area.key === 'auth') door = area; else columns.push([area]);
                    });
                    if (door) {
                        var app = columns.find(function (column) { return column[0].key === 'ap'; });
                        if (app) app.push(door); else columns.push([door]);
                    }
                    return columns;
                },
                boardHasAnyone: function () {
                    return ((this.p.overview && this.p.overview.now_by_surface) || []).some(function (area) { return area.count > 0; });
                },
                hasSignupMarks: function () {
                    return (this.p.minutes || []).some(function (minute) { return minute.signups && minute.signups.length; });
                },
                hasAnyone: function () {
                    return this.cards.some(function (card) { return card.rows.length > 0; }) || this.filterChips.length > 0;
                },
                signups: function () {
                    return (this.p.activity && this.p.activity.signups) || { total: 0, rows: [], steps: [], stage_titles: [], hours: [], upgrades: 0, upgrade_hours: [] };
                },
                // The server sends the filtered feed; this filters what is already loaded too, so
                // a press answers at once and the complete list replaces it a moment later.
                feedItems: function () {
                    var feed = this.feed, items = (this.p.activity && this.p.activity.items) || [];
                    return feed ? items.filter(function (item) { return item.type === feed; }) : items;
                },
                splitTotal: function () {
                    var o = this.p.overview || {};
                    return (o.win_views || 0) + (o.unidentified_views || 0);
                },
                splitShare: function () {
                    return this.splitTotal ? Math.round(100 * this.p.overview.win_views / this.splitTotal) : 0;
                },
                splitLabel: function () {
                    return this.msg.acceptedCookies + ': ' + this.fmt(this.p.overview.win_views) + ', '
                        + this.msg.notAccepted + ': ' + this.fmt(this.p.overview.unidentified_views);
                },
                // Seconds since the newest sign-up: the first row (newest first), or what the server
                // found further back when the day has none.
                lastSignupAgo: function () {
                    var rows = this.signups.rows || [];
                    if (rows.length) return rows[0].ago;
                    var ago = this.signups.last_ago;
                    return ago === null || ago === undefined ? null : ago;
                },
                // Two bars per rolling hour, oldest first: sign-ups and plan upgrades, on one scale
                // so a taller bar is always more. A lone one is half height, so a busier hour still
                // has somewhere to go.
                hourBars: function () {
                    var self = this, hours = this.signups.hours || [], upgrades = this.signups.upgrade_hours || [];
                    var most = function (m, n) { return Math.max(m, n); };
                    var max = Math.max(2, hours.reduce(most, 0), upgrades.reduce(most, 0));
                    return hours.map(function (count, index) {
                        var upgraded = upgrades[index] || 0;
                        return {
                            count: count,
                            height: Math.round(100 * count / max),
                            upgrades: upgraded,
                            upgradeHeight: Math.round(100 * upgraded / max),
                            title: self.msg.signups + ': ' + self.fmt(count) + ', ' + self.msg.upgrades + ': ' + self.fmt(upgraded)
                                + ' · ' + self.ago((hours.length - index) * 3600, true),
                        };
                    });
                },
                rangeOptions: function () {
                    var self = this;
                    return ['24h', '7d', '30d'].map(function (value) { return { value: value, label: self.msg.range[value] }; });
                },
                // One tile per figure, each against the same span before it. A comparison the hourly
                // counts cannot make yet (they began inside that span) says so instead of a number.
                trendTiles: function () {
                    var t = this.trends, self = this;
                    if (!t) return [];
                    var labels = { views: this.msg.views, visits: this.msg.visits, signup: this.msg.tileSignups, schedule: this.msg.tileSchedules, events: this.msg.tileEvents, order: this.msg.tileOrders };
                    // In the 24 hours, the four activity figures are the live counts the Activity
                    // chips show: the same rolling day, polled every ten seconds. This card is asked
                    // every five minutes, and its number ran a sign-up behind the chips beside it.
                    var live = {};
                    if (t.range === '24h') ((this.p.activity && this.p.activity.stats) || []).forEach(function (stat) { live[stat.type] = stat.count; });
                    return ['views', 'visits', 'signup', 'schedule', 'events', 'order'].map(function (key) {
                        var before = t.previous[key], fresh = live[key] !== undefined;
                        var value = fresh ? live[key] : t.totals[key];
                        // Said as the So far card says a gap (fairVerdict): nothing but the counts
                        // under 5, "+3" under 20, and coloured only when it is more than chance.
                        var fair = before === null || value === null ? null : fairVerdict(value, before, 1);
                        return {
                            key: key,
                            label: labels[key],
                            value: value,
                            verdict: fair ? fair.verdict : null,
                            // A rise from nothing has no size to give, so it says so in words.
                            changeText: fair && fair.change ? (verdictArrow(fair.verdict) ? verdictArrow(fair.verdict) + '\u00a0' : '') + changeText(fair.change)
                                : (fair && fair.verdict === 'new' ? verdictArrow('new') + '\u00a0' + self.msg.verdict.new : ''),
                            verdictWords: fair ? self.msg.verdict[fair.verdict] : '',
                            before: before === null ? self.msg.noComparison : self.msg.before[t.range].replace(':count', self.fmt(before)),
                        };
                    });
                },
                trendIsTraffic: function () {
                    return this.trendMetric === 'views' || this.trendMetric === 'visits';
                },
                trendChartLabel: function () {
                    var metric = this.trendMetric, tile = this.trendTiles.find(function (t) { return t.key === metric; });
                    return (tile ? tile.label : '') + ', ' + (this.msg.range[this.trendRange] || '');
                },
                chartSummary: function () {
                    var total = (this.p.minutes || []).reduce(function (sum, m) { return sum + m.consented + m.unidentified; }, 0);
                    return this.msg.viewsPerMinute + ': ' + this.fmt(total);
                },
                // The MRR chart said in words: where the year began and where it is now.
                mrrSummary: function () {
                    var h = this.revenue && this.revenue.mrr_history;
                    if (!h || !h.formatted.length) return 'MRR';
                    return 'MRR, ' + this.msg.last3Months + ': ' + h.titles[0] + ' ' + h.formatted[0] + ', ' + h.titles[h.titles.length - 1] + ' ' + h.formatted[h.formatted.length - 1];
                },
            },

            methods: {
                fmt: function (n) { return numberFormat.format(n || 0); },
                nMore: function (n) { return this.msg.nMore.replace(':count', this.fmt(n)); },
                ago: function (secs, exact) {
                    secs = Math.max(0, secs || 0);
                    var format = exact ? relativeExact : relative;
                    if (!format) return this.duration(secs);
                    var text;
                    if (secs < 45) text = exact ? format.format(-Math.max(1, secs), 'second') : format.format(0, 'second');
                    else if (secs < 3600) text = format.format(-Math.round(secs / 60), 'minute');
                    else if (secs < 86400) text = format.format(-Math.round(secs / 3600), 'hour');
                    else text = format.format(-Math.round(secs / 86400), 'day');
                    // Hebrew's short forms carry the number again in brackets ("לפני שע׳ (1)").
                    return text.replace(/\s*[\u200e\u200f]?\(\d+\)[\u200e\u200f]?\s*$/, '');
                },
                duration: function (secs) {
                    secs = Math.max(0, secs || 0);
                    if (secs < 60) return unit(secs, 'second');
                    if (secs < 3600) return unit(Math.floor(secs / 60), 'minute');
                    return unit(Math.floor(secs / 3600), 'hour');
                },
                clock: function (atAgo) {
                    var date = new Date(Date.now() - atAgo * 1000);
                    return clockFormat ? clockFormat.format(date) : date.toLocaleTimeString();
                },
                countryName: function (code) {
                    if (!code) return '';
                    try { return (regionNames && regionNames.of(code)) || code; } catch (e) { return code; }
                },
                deviceLine: function (person) {
                    return [person.os, person.browser].filter(function (v) { return v && v !== 'Other'; }).join(' · ');
                },
                badgeLabel: function (badge) {
                    return { new: this.msg.badgeNew, demo: this.msg.badgeDemo, pro: this.msg.badgePro, enterprise: this.msg.badgeEnterprise }[badge] || badge;
                },
                activityTone: function (type) {
                    var tones = {
                        blue: { bg: 'bg-blue-50 dark:bg-blue-500/10', text: 'text-blue-600 dark:text-blue-400' },
                        green: { bg: 'bg-green-50 dark:bg-green-500/10', text: 'text-green-600 dark:text-green-400' },
                        amber: { bg: 'bg-amber-50 dark:bg-amber-500/10', text: 'text-amber-600 dark:text-amber-400' },
                        gray: { bg: 'bg-gray-100 dark:bg-gray-700', text: 'text-gray-500 dark:text-gray-400' },
                    };
                    if (['order', 'gift_card', 'upgrade', 'resume', 'boost'].indexOf(type) >= 0) return tones.green;
                    if (['cancel', 'deleted', 'schedule_deleted', 'account_deleted'].indexOf(type) >= 0) return tones.gray;
                    if (type === 'support') return tones.amber;
                    return tones.blue;
                },
                // Which part of the site: one colour and icon each, used wherever a person or a page
                // is shown. Checked as a set (every pair, light and dark, normal vision and simulated
                // red-green colour blindness) and kept clear of the colours this page already gives a
                // meaning: green is live, amber is stuck, blue is the brand. Sign up & log in is a
                // doorway between two of them, so it stays grey. The label is always beside it.
                surfaceTone: function (surface) {
                    return {
                        wp: { bg: 'bg-cyan-50 dark:bg-cyan-500/10', text: 'text-cyan-600' },
                        gp: { bg: 'bg-pink-50 dark:bg-pink-500/10', text: 'text-pink-700 dark:text-pink-600' },
                        ap: { bg: 'bg-purple-50 dark:bg-purple-500/10', text: 'text-purple-600 dark:text-purple-500' },
                    }[surface] || { bg: 'bg-gray-100 dark:bg-gray-700', text: 'text-gray-500 dark:text-gray-400' };
                },
                // The Right now board: the pages of one part of the site, and the "N more pages" line.
                boardPages: function (surface) {
                    var board = this.p.overview && this.p.overview.now_board;
                    return (board && board[surface] && board[surface].pages) || [];
                },
                boardMore: function (surface) {
                    var board = this.p.overview && this.p.overview.now_board;
                    return (board && board[surface] && board[surface].more_text) || '';
                },
                faceTitle: function (face) {
                    return face.kind === 'user' ? (face.name || '') : (this.countryName(face.country) || this.msg.anonymous);
                },
                rowLabel: function (card, row) {
                    return card.id === 'countries' ? this.countryName(row.key) : row.label;
                },
                barWidth: function (card, row) {
                    var max = card.rows.reduce(function (m, r) { return Math.max(m, r.views); }, 0);
                    return Math.max(2, max ? (row.views / max) * 100 : 0) + '%';
                },
                isActive: function (filter, key) { return this.filters[filter] === key; },
                allPeople: function (payload) {
                    return payload && payload.visitors ? payload.visitors.now.concat(payload.visitors.earlier) : [];
                },
                // The exact id before an alias: a user keeps v:{key} as an alias while their browsing
                // after signing out is its own v:{key} person (RealtimeDashboard's class docblock).
                matchPerson: function (people, id) {
                    return people.find(function (person) { return person.id === id; })
                        || people.find(function (person) { return person.aliases.indexOf(id) >= 0; })
                        || null;
                },
                findPerson: function (id) {
                    return this.matchPerson(this.allPeople(this.p), id);
                },
                stepShare: function (step) {
                    var total = this.signups.total || 0;
                    return total ? Math.round(100 * step.count / total) : 0;
                },
                // "On the site now" in the feed and the sign-ups opens that person's row, when the
                // Visitors list holds one for them (it may be filtered, or past its row cap).
                canShow: function (id) {
                    return !!(id && this.findPerson(id));
                },
                showPerson: function (id) {
                    var person = id && this.findPerson(id);
                    if (!person) return;
                    if (this.expanded !== person.id) this.toggleExpand(person);
                    var section = document.getElementById('realtime-visitors'), still = false;
                    try { still = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
                    if (section) section.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
                },
                setFeed: function (type) {
                    if (this.feed === type) return;
                    this.toggleFeed(type === null ? this.feed : type);
                },
                // At xl the feed and the sign-ups keep their height: count the rows out of sight, for
                // the fade and "N more". Measured again once when the count changes, because the
                // button it brings takes room from the list.
                measureOverflow: function (again) {
                    var wide = false;
                    try { wide = window.matchMedia('(min-width: 1280px)').matches; } catch (e) {}
                    var below = function (list) {
                        if (!wide || !list || list.offsetParent === null) return 0;
                        var bottom = list.getBoundingClientRect().bottom + 1, n = 0;
                        Array.prototype.forEach.call(list.children, function (child) {
                            if (child.offsetParent !== null && child.getBoundingClientRect().bottom > bottom) n++;
                        });
                        return n;
                    };
                    var next = {
                        feed: this.activityAll ? 0 : below(this.$refs.feedList),
                        signups: this.signupsAll ? 0 : below(this.$refs.signupList),
                    };
                    if (next.feed === this.hiddenBelow.feed && next.signups === this.hiddenBelow.signups) return;
                    this.hiddenBelow = next;
                    if (!again) this.$nextTick(function () { this.measureOverflow(true); });
                },
                // Unlike changed(), this leaves an open visitor row alone: the feed is another card.
                toggleFeed: function (type) {
                    this.feed = this.feed === type ? null : type;
                    this.activityAll = false;
                    this.syncUrl();
                    clearTimeout(this.debounce);
                    this.debounce = setTimeout(this.poll, 0);
                },

                toggleFilter: function (filter, key) {
                    if (this.filters[filter] === key) {
                        delete this.filters[filter];
                    } else {
                        this.filters[filter] = key;
                    }
                    this.changed();
                },
                clearFilter: function (key) { delete this.filters[key]; this.changed(); },
                clearFilters: function () { this.filters = {}; this.changed(); },
                setWho: function (value) { this.who = value; this.changed(); },
                showAllVisitors: function () { this.all = true; this.changed(); },
                toggleAdmins: function () { this.admins = !this.admins; this.changed(); },
                changed: function () {
                    this.held = null;
                    this.expanded = null;
                    this.syncUrl();
                    clearTimeout(this.debounce);
                    this.debounce = setTimeout(this.poll, 300);
                },
                params: function () {
                    var params = new URLSearchParams(), self = this;
                    Object.keys(this.filters).forEach(function (key) { params.set(key, self.filters[key]); });
                    if (this.who !== 'all') params.set('who', this.who);
                    if (this.all) params.set('all', '1');
                    if (this.admins) params.set('admins', '1');
                    if (this.feed) params.set('feed', this.feed);
                    return params;
                },
                // The page's own address also keeps the Trends range, which the poll does not need.
                urlParams: function () {
                    var params = this.params();
                    if (this.trendRange !== '24h') params.set('trend', this.trendRange);
                    if (this.cardsRange !== '30m') params.set('cards', this.cardsRange);
                    return params;
                },
                setCardsRange: function (range) {
                    if (range === this.cardsRange) return;
                    this.cardsRange = range;
                    this.rangeCards = null;
                    this.blockMenu = null;
                    this.syncUrl();
                    if (range !== '30m') this.fetchRangeCards();
                },
                // Its own address, like Trends: the totals move by the hour, so a range change asks
                // at once and otherwise the cards are refreshed every five minutes.
                fetchRangeCards: function () {
                    var self = this, range = this.cardsRange;
                    if (range === '30m' || !CONFIG.breakdownsUrl) return;
                    fetch(CONFIG.breakdownsUrl + '?range=' + encodeURIComponent(range), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    }).then(function (r) {
                        if (!r.ok) throw r;
                        return r.json();
                    }).then(function (data) {
                        if (data && data.range === self.cardsRange) self.rangeCards = data;
                    }).catch(function () {
                        // The cards keep what they have; the poll's status line says when the page
                        // has lost its connection.
                    });
                },
                syncUrl: function () {
                    var query = this.urlParams().toString();
                    try { history.replaceState(null, '', CONFIG.pageUrl + (query ? '?' + query : '')); } catch (e) {}
                },

                // The order is held while a mouse pointer OR keyboard focus is in the list, or a row
                // is open. Two flags, so clicking blank space (a focusout) does not release a hold the
                // pointer still needs. Touch and pen are ignored (a tap fires an enter that no leave
                // ever clears), and so is the focus a mouse click leaves on a row's button, or one
                // click would freeze the order until the admin clicked somewhere else.
                holdSnapshot: function () {
                    if (this.held) return;
                    this.held = {
                        now: this.visitorRows.now.map(function (p) { return p.id; }),
                        earlier: this.visitorRows.earlier.map(function (p) { return p.id; }),
                    };
                },
                releaseHold: function () {
                    if (!this.pointerIn && !this.focusIn && !this.expanded) this.held = null;
                },
                onPointer: function (inside, event) {
                    if (event && event.pointerType && event.pointerType !== 'mouse') return;
                    this.pointerIn = inside;
                    if (inside) this.holdSnapshot(); else this.releaseHold();
                },
                onFocusIn: function (event) {
                    var keyboard = true;
                    try { keyboard = event.target.matches(':focus-visible'); } catch (e) {}
                    if (!keyboard) return;
                    this.focusIn = true;
                    this.holdSnapshot();
                },
                onFocusOut: function (event) {
                    if (!event.currentTarget.contains(event.relatedTarget)) {
                        this.focusIn = false;
                        this.releaseHold();
                    }
                },
                panelId: function (person) {
                    return 'realtime-person-' + person.id.replace(/[^A-Za-z0-9]/g, '');
                },
                // "Until Nov 2, 2026" in the page's clock, or "Until removed".
                refusedUntil: function (row) {
                    if (!row.blocked_until) return this.msg.refusedForever;
                    try {
                        return this.fill(this.msg.refusedUntil, new Intl.DateTimeFormat(CONFIG.locale, { timeZone: CONFIG.timezone, dateStyle: 'medium' }).format(new Date(row.blocked_until)));
                    } catch (e) {
                        return this.fill(this.msg.refusedUntil, row.blocked_until.slice(0, 10));
                    }
                },
                closeBlockMenu: function (key) {
                    this.blockMenu = null;
                    this.$nextTick(function () {
                        var toggle = document.querySelector('[aria-controls="realtime-block-' + key + '"]');
                        if (toggle) toggle.focus();
                    });
                },
                fill: function (template, label) {
                    // A function, so a "$&" in a page title or source is not a replacement pattern.
                    return template.replace(':label', function () { return label; });
                },
                toggleExpand: function (person) {
                    if (this.expanded === person.id) {
                        this.expanded = null;
                        this.releaseHold();
                        return;
                    }
                    this.holdSnapshot();
                    this.expanded = person.id;
                    clearTimeout(this.debounce);
                    this.debounce = setTimeout(this.poll, 0);
                },

                poll: function () {
                    var self = this;
                    if (this.status === 'reauth' || this.status === 'stopped') return;
                    // A 429 holds every poll, including the ones a filter change or tab return asks for.
                    if (this.retryAt > Date.now()) { this.schedule(); return; }
                    if (this.inflight) { this.queued = true; return; }
                    this.inflight = true;
                    clearTimeout(this.timer);

                    var params = this.params();
                    var asked = params.toString();
                    if (this.expanded) params.set('expand', this.expanded);

                    fetch(CONFIG.url + '?' + params.toString(), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    }).then(function (r) {
                        if (r.status === 423) { self.status = 'reauth'; document.title = BASE_TITLE; throw null; }
                        if (r.status === 401 || r.status === 403) {
                            self.status = 'stopped';
                            document.title = BASE_TITLE;
                            // A 401 is Laravel's untranslated "Unauthenticated." (signed out in another
                            // tab), so it gets the generic stopped text. EnsureUserIsAdmin's 403s carry
                            // their translated reason under `error`.
                            if (r.status === 401) { self.stopMessage = null; throw null; }
                            return r.json().catch(function () { return {}; }).then(function (body) {
                                self.stopMessage = (body && (body.error || body.message)) || null;
                                throw null;
                            });
                        }
                        if (r.status === 429) {
                            // Back off without crying wolf: the data is just a little older.
                            self.retryAt = Date.now() + 1000 * (parseInt(r.headers.get('Retry-After') || '30', 10) || 30);
                            throw null;
                        }
                        if (!r.ok) throw r;
                        return r.json();
                    }).then(function (data) {
                        // Answered for filters that have changed since: a queued poll, or the debounced
                        // one changed() is about to send, will bring the right data.
                        if (self.queued || self.params().toString() !== asked) return;
                        self.apply(data);
                        self.status = 'live';
                        self.failures = 0;
                        self.lastOk = Date.now();
                        self.ping();
                    }).catch(function (error) {
                        if (error === null) return;
                        self.failures++;
                        self.status = 'reconnecting';
                    }).finally(function () {
                        self.inflight = false;
                        if (self.queued) {
                            self.queued = false;
                            self.poll();
                        } else {
                            self.schedule();
                        }
                    });
                },
                schedule: function () {
                    clearTimeout(this.timer);
                    if (this.status === 'reauth' || this.status === 'stopped') return;
                    var delay = document.hidden ? 60000 : 10000;
                    if (this.failures) delay = [10000, 20000, 40000, 60000][Math.min(this.failures - 1, 3)];
                    if (this.retryAt > Date.now()) delay = Math.max(delay, this.retryAt - Date.now());
                    this.timer = setTimeout(this.poll, delay);
                },
                ping: function () {
                    var self = this;
                    this.pinging = false;
                    this.$nextTick(function () {
                        self.pinging = true;
                        setTimeout(function () { self.pinging = false; }, 1000);
                    });
                },
                apply: function (data) {
                    var self = this, before = {}, fresh = {};

                    this.allPeople(this.p).forEach(function (person) {
                        before[person.id] = true;
                        person.aliases.forEach(function (alias) { before[alias] = true; });
                    });
                    var added = this.allPeople(data).filter(function (person) {
                        return !before[person.id] && !person.aliases.some(function (alias) { return before[alias]; });
                    });
                    // A burst of arrivals would turn the list into a light show; only a few get the fade.
                    if (added.length && added.length <= 3) added.forEach(function (person) { fresh[person.id] = true; });

                    // A changed feed filter brings a different list: nothing in it is news. A sign-up
                    // row and its feed item share a key, so one entry here highlights both.
                    var refiltered = ((data.activity && data.activity.feed) || null) !== ((this.p.activity && this.p.activity.feed) || null);
                    var seenItems = {};
                    ((this.p.activity && this.p.activity.items) || []).forEach(function (item) { seenItems[item.key] = true; });
                    ((this.p.activity && this.p.activity.signups && this.p.activity.signups.rows) || []).forEach(function (row) { seenItems[row.key] = true; });
                    if (this.p.activity) {
                        if (!refiltered) ((data.activity && data.activity.items) || []).forEach(function (item) { if (!seenItems[item.key]) fresh[item.key] = true; });
                        ((data.activity && data.activity.signups && data.activity.signups.rows) || []).forEach(function (row) { if (!seenItems[row.key]) fresh[row.key] = true; });
                    }

                    // A count that grew gives its button one pulse.
                    var counted = {}, bumped = {};
                    ((this.p.activity && this.p.activity.stats) || []).forEach(function (stat) { counted[stat.type] = stat.count; });
                    ((data.activity && data.activity.stats) || []).forEach(function (stat) {
                        if (counted[stat.type] !== undefined && stat.count > counted[stat.type]) bumped[stat.type] = true;
                    });
                    this.bumped = bumped;
                    clearTimeout(this.bumpTimer);
                    this.bumpTimer = setTimeout(function () { self.bumped = {}; }, 700);

                    // A filter whose kind has aged out of the window has nothing left to show.
                    var feed = this.feed;
                    if (feed && data.activity && !(data.activity.stats || []).some(function (stat) { return stat.type === feed && stat.count > 0; })) {
                        this.feed = null;
                        this.syncUrl();
                    }

                    if (document.hidden && data.activity && data.activity.cursor && this.seenCursor && data.activity.cursor > this.seenCursor) {
                        var newest = data.activity.items[0];
                        if (newest && (newest.type === 'signup' || newest.type === 'order')) this.titleDot = true;
                    }
                    if (!document.hidden && data.activity) this.seenCursor = data.activity.cursor;

                    if (this.expanded) {
                        var match = this.matchPerson(this.allPeople(data), this.expanded);
                        if (match) {
                            this.expanded = match.id;
                        } else {
                            // Filtered out or gone from the window: close it, or the held order
                            // would stay frozen with nothing on screen able to release it.
                            this.expanded = null;
                            this.releaseHold();
                        }
                    }

                    var first = this.p.state === 'loading';
                    this.p = data;
                    this.fresh = fresh;
                    clearTimeout(this.freshTimer);
                    this.freshTimer = setTimeout(function () { self.fresh = {}; }, 2100);
                    this.$nextTick(function () {
                        self.measureOverflow();
                        self.watchTrends();
                        if (!self.soFarAsked && (self.p.state === 'ok' || self.p.state === 'waiting')) self.fetchSoFar();
                        if (first) self.announceDrawn();
                        if (self.$refs.trendChart && (!self.trendChart || self.trendChart.canvas !== self.$refs.trendChart)) self.initTrendChart();
                        // The canvas exists only while tracking is on: build the chart the first time
                        // it appears, and again if switching off and on replaced the element.
                        var canvas = self.$refs.chart;
                        if (canvas && (!self.chart || self.chart.canvas !== canvas)) {
                            if (self.chart) { try { self.chart.destroy(); } catch (e) {} }
                            self.chart = null;
                            // Only a new canvas gets a fresh retry budget: resetting it on every poll
                            // meant a chart.min.js that never loads was retried forever.
                            if (self.chartCanvas !== canvas) { self.chartCanvas = canvas; self.chartTries = 0; }
                            self.initChart();
                        } else {
                            self.updateChart();
                        }
                    });
                    this.updateTitle();
                },
                setRange: function (range) {
                    if (range === this.trendRange) return;
                    this.trendRange = range;
                    this.syncUrl();
                    this.fetchTrends();
                },
                setMetric: function (metric) {
                    this.trendMetric = metric;
                    this.updateTrendChart();
                },
                // So far today: asked once the live part is drawn, then once a minute (its cut moves
                // with the clock). A failure keeps what the card has.
                setSoFarPeriod: function (period) {
                    if (period === this.soFarPeriod) return;
                    this.soFarPeriod = period;
                    try { localStorage.setItem('admin-so-far-period', period); } catch (e) {}
                    this.fetchSoFar(true);
                },
                fetchSoFar: function (loud) {
                    // Only the latest request is drawn: a slow answer from before a switch (or
                    // a refresh that overtook it) never replaces a newer one.
                    var self = this, period = this.soFarPeriod, seq = (this.soFarSeq = (this.soFarSeq || 0) + 1);
                    if (!CONFIG.soFarUrl) return;
                    this.soFarAsked = true;
                    if (loud) this.soFarLoading = true;
                    fetch(CONFIG.soFarUrl + '?period=' + encodeURIComponent(period), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    }).then(function (r) {
                        if (!r.ok) throw r;
                        return r.json();
                    }).then(function (data) {
                        // An answer for a period no longer chosen is dropped.
                        if (seq === self.soFarSeq && data && data.metrics && data.period === self.soFarPeriod) self.soFar = data;
                    }).catch(function () {}).finally(function () {
                        if (seq === self.soFarSeq) self.soFarLoading = false;
                    });
                },
                // Its own address and its own pace: the figures move by the hour, so a range change
                // asks at once and otherwise the card is refreshed every five minutes.
                fetchTrends: function (quietly) {
                    var self = this, range = this.trendRange;
                    if (!CONFIG.trendsUrl) return;
                    if (!quietly) this.trendsLoading = true;
                    fetch(CONFIG.trendsUrl + '?range=' + encodeURIComponent(range), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    }).then(function (r) {
                        if (!r.ok) throw r;
                        return r.json();
                    }).then(function (data) {
                        if (!data || data.range !== self.trendRange) return;
                        self.trends = data;
                        self.$nextTick(function () { self.initTrendChart(); });
                    }).catch(function () {
                        // The card keeps what it has; the poll's own status line says when the page
                        // has lost its connection.
                    }).finally(function () {
                        if (range === self.trendRange) self.trendsLoading = false;
                    });
                },
                // The cards under the live part wait for it to be drawn (the cards, at the end of this file):
                // while it is a skeleton the page is short, and every panel looked near the screen.
                announceDrawn: function () {
                    window.adminDashboardLiveDrawn = true;
                    window.dispatchEvent(new CustomEvent('admin-dashboard:live-drawn'));
                },
                // Trends is asked the first time its card comes near the viewport,
                // not with the page: the card exists once the first poll has answered, so this
                // runs after each one until it has an observer to hand the card to.
                watchTrends: function () {
                    var self = this, card = this.$refs.trendsCard;
                    if (this.trendsWatched || !card) return;
                    this.trendsWatched = true;
                    if (!('IntersectionObserver' in window)) { this.trendsAsked = true; this.fetchTrends(); return; }
                    var observer = new IntersectionObserver(function (entries) {
                        if (!entries.some(function (entry) { return entry.isIntersecting; })) return;
                        observer.disconnect();
                        self.trendsAsked = true;
                        self.fetchTrends();
                    }, { rootMargin: '0px 0px 200px 0px' });
                    observer.observe(card);
                },
                // The corner card (hosted). A failure keeps what it had, or says so if it had nothing.
                fetchRevenue: function () {
                    var self = this;
                    if (!CONFIG.revenueUrl) return;
                    fetch(CONFIG.revenueUrl, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    }).then(function (r) {
                        if (!r.ok) throw r;
                        return r.json();
                    }).then(function (data) {
                        // A refresh that could not be read keeps the figures already shown.
                        if (data && data.failed && self.revenue && !self.revenue.failed) {
                            if (data.active) { self.revenue = Object.assign({}, self.revenue, { active: data.active }); self.$nextTick(self.drawActiveChart); }
                            return;
                        }
                        self.revenue = data;
                        self.$nextTick(function () { self.drawActiveChart(); self.drawMrrChart(); });
                    }).catch(function () {
                        if (!self.revenue) self.revenue = { failed: true };
                    });
                },
                // The corner card's active users chart (hosted): the line of the growth panel's
                // card on the operator's own server, which stands here instead. The weeks seeded
                // from the security log run low, so they are a dashed line never joined to the
                // exact one, or the step between them reads as growth. Drawn afresh each time:
                // it changes every five minutes at most.
                drawActiveChart: function () {
                    var self = this, canvas = this.$refs.activeChart, active = this.revenue && this.revenue.active;
                    if (this.activeChart) { try { this.activeChart.destroy(); } catch (e) {} this.activeChart = null; }
                    if (!active || !canvas) return;
                    if (typeof Chart === 'undefined') {
                        if ((this.activeTries = (this.activeTries || 0) + 1) < 100) setTimeout(function () { self.drawActiveChart(); }, 50);
                        return;
                    }
                    var colors = chartColors();
                    var soft = function (color) {
                        var hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec((color || '').trim());
                        if (!hex) return 'transparent';
                        var digits = hex[1].length === 3 ? hex[1].replace(/./g, '$&$&') : hex[1];
                        return 'rgba(' + [0, 2, 4].map(function (at) { return parseInt(digits.substr(at, 2), 16); }).join(',') + ', 0.12)';
                    };
                    var exact = active.exact, last = exact.length - 1;
                    this.activeChart = new Chart(canvas, {
                        type: 'line',
                        data: {
                            labels: active.labels,
                            datasets: [
                                { label: this.msg.estimate, data: active.estimate, borderColor: colors.gray, borderWidth: 2, borderDash: [5, 4], pointRadius: 0, pointHoverRadius: 4, tension: 0.3, fill: false },
                                { label: this.msg.exact, data: exact, borderColor: colors.blue, backgroundColor: soft(colors.blue), fill: true, borderWidth: 2, pointRadius: exact.map(function (value, index) { return index === last && value !== null ? 3 : 0; }), pointBackgroundColor: colors.blue, pointHoverRadius: 4, tension: 0.3 },
                            ],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: false,
                            interaction: { mode: 'index', intersect: false },
                            layout: { padding: { top: 4, right: 4 } },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    rtl: CONFIG.rtl,
                                    filter: function (item) { return item.raw !== null && item.raw !== undefined; },
                                    callbacks: { label: function (item) { return item.dataset.label + ': ' + numberFormat.format(item.raw || 0); } },
                                },
                            },
                            scales: {
                                x: {
                                    reverse: CONFIG.rtl,
                                    grid: { display: false },
                                    border: { display: false },
                                    ticks: { color: colors.ink, font: { size: 11 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 4 },
                                },
                                y: {
                                    beginAtZero: true,
                                    suggestedMax: 5,
                                    position: CONFIG.rtl ? 'right' : 'left',
                                    grid: { color: colors.grid },
                                    border: { display: false },
                                    ticks: { color: colors.ink, font: { size: 11 }, precision: 0, maxTicksLimit: 4 },
                                },
                            },
                        },
                    });
                },
                // The Revenue panel's MRR line: a month-end each, now last. Money on the axis and in
                // the tooltip as the server formats it, never a symbol written here.
                drawMrrChart: function () {
                    var self = this, canvas = this.$refs.mrrChart, h = this.revenue && this.revenue.mrr_history;
                    if (this.mrrChart) { try { this.mrrChart.destroy(); } catch (e) {} this.mrrChart = null; }
                    if (!h || !canvas) return;
                    if (typeof Chart === 'undefined') {
                        if ((this.mrrTries = (this.mrrTries || 0) + 1) < 100) setTimeout(function () { self.drawMrrChart(); }, 50);
                        return;
                    }
                    var colors = chartColors(), last = h.values.length - 1;
                    // The main series is the brand blue (2026-11: it was green, which on this page
                    // means live), with the same colour at an eighth for the fill under the line. The
                    // token is a hex in every palette; an rgb() is taken too.
                    var hex = /^#([0-9a-f]{6})$/i.exec(colors.blue || ''), rgb = /^rgba?\(([^,]+),([^,]+),([^,)]+)/.exec((colors.blue || '').replace(/\s/g, ''));
                    var fill = hex ? '#' + hex[1] + '1f' : (rgb ? 'rgba(' + rgb[1] + ',' + rgb[2] + ',' + rgb[3] + ',0.12)' : 'transparent');
                    // The axis in the platform's currency, as the server prints a whole amount.
                    var money = function (value) { return (h.axis || '7').replace('7', numberFormat.format(Math.round(value))); };
                    this.mrrChart = new Chart(canvas, {
                        type: 'line',
                        data: {
                            labels: h.labels,
                            datasets: [{ label: 'MRR', data: h.values, borderColor: colors.blue, backgroundColor: fill, fill: true, borderWidth: 2, tension: 0.3,
                                pointRadius: h.values.map(function (value, index) { return index === last ? 3 : 0; }), pointBackgroundColor: colors.blue, pointHoverRadius: 4 }],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: false,
                            interaction: { mode: 'index', intersect: false },
                            layout: { padding: { top: 4, right: 4 } },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    rtl: CONFIG.rtl,
                                    callbacks: {
                                        title: function (items) { return items.length ? h.titles[items[0].dataIndex] : ''; },
                                        label: function (item) { return 'MRR: ' + h.formatted[item.dataIndex]; },
                                    },
                                },
                            },
                            scales: {
                                x: {
                                    reverse: CONFIG.rtl,
                                    grid: { display: false },
                                    border: { display: false },
                                    ticks: { color: colors.ink, font: { size: 11 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 4 },
                                },
                                y: {
                                    beginAtZero: true,
                                    position: CONFIG.rtl ? 'right' : 'left',
                                    grid: { color: colors.grid },
                                    border: { display: false },
                                    ticks: { color: colors.ink, font: { size: 11 }, maxTicksLimit: 3, callback: function (value) { return money(value); } },
                                },
                            },
                        },
                    });
                },
                // "+16%", with one decimal only when there is one, as the growth panel prints it.
                signedPct: function (value) {
                    var text = String(Math.round(Math.abs(value) * 10) / 10);
                    return (value >= 0 ? '+' : '-') + text + '%';
                },
                activeLine: function (active) {
                    return this.msg.organizers + ' ' + this.msg.countOfTotal.replace(':count', this.fmt(active.organizers_7d)).replace(':total', this.fmt(active.active_7d));
                },
                trendColors: function () {
                    var self = this, colors = { blue: chartColors().blue };
                    ['wp', 'gp', 'ap', 'auth'].forEach(function (surface) {
                        colors[surface] = surface === 'auth' ? probe('text-gray-400 dark:text-gray-500', 'color') : probe(self.surfaceTone(surface).text, 'color');
                    });
                    return colors;
                },
                initTrendChart: function () {
                    var self = this, canvas = this.$refs.trendChart;
                    if (!this.trends) return;
                    if (typeof Chart === 'undefined' || !canvas) {
                        if (this.trendTries++ < 100) setTimeout(this.initTrendChart, 50);
                        return;
                    }
                    if (this.trendChart && this.trendChart.canvas === canvas) { this.updateTrendChart(); return; }
                    if (this.trendChart) { try { this.trendChart.destroy(); } catch (e) {} }
                    var colors = chartColors();
                    this.trendChart = new Chart(canvas, {
                        type: 'bar',
                        data: { labels: [], datasets: [] },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: false,
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    filter: function (item) { return item.raw !== null && item.raw !== undefined; },
                                    callbacks: {
                                        title: function (items) {
                                            var bucket = self.trends && self.trends.buckets[items[0].dataIndex];
                                            return bucket ? bucket.title : '';
                                        },
                                        label: function (item) {
                                            return (item.dataset.label ? item.dataset.label + ': ' : '') + numberFormat.format(item.raw || 0);
                                        },
                                    },
                                },
                            },
                            scales: {
                                x: {
                                    stacked: true,
                                    reverse: CONFIG.rtl,
                                    grid: { display: false },
                                    border: { display: false },
                                    ticks: { color: colors.ink, font: { size: 11 }, maxRotation: 0, autoSkip: true, autoSkipPadding: 14 },
                                },
                                y: {
                                    stacked: true,
                                    beginAtZero: true,
                                    suggestedMax: 5,
                                    position: CONFIG.rtl ? 'right' : 'left',
                                    grid: { color: colors.grid },
                                    border: { display: false },
                                    ticks: { color: colors.ink, font: { size: 11 }, precision: 0, maxTicksLimit: 4 },
                                },
                            },
                        },
                    });
                    this.updateTrendChart();
                },
                // Page views and visits are stacked by part of the site, the rest is one bar. The
                // bar still filling (this hour, today) is drawn lighter, so it is not read as a drop.
                updateTrendChart: function () {
                    var chart = this.trendChart, t = this.trends, self = this;
                    if (!chart || !t) return;
                    var colors = this.trendColors(), metric = this.trendMetric;
                    var last = t.buckets.length - 1;
                    // The brand blue arrives as hex, the area colours as rgb().
                    var fade = function (color) {
                        var value = (color || '').trim(), match = /^rgba?\(([^)]+)\)$/.exec(value);
                        if (match) return 'rgba(' + match[1].split(',').slice(0, 3).join(',') + ', 0.45)';
                        var hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(value);
                        if (!hex) return value;
                        var digits = hex[1].length === 3 ? hex[1].replace(/./g, '$&$&') : hex[1];
                        var rgb = [0, 2, 4].map(function (at) { return parseInt(digits.substr(at, 2), 16); });
                        return 'rgba(' + rgb.join(',') + ', 0.45)';
                    };
                    var shade = function (color) {
                        return t.buckets.map(function (bucket, index) { return index === last && bucket.current ? fade(color) : color; });
                    };
                    var bar = { borderRadius: 3, borderSkipped: 'start', barPercentage: 0.85, categoryPercentage: 0.9, maxBarThickness: 28 };
                    chart.data.labels = t.buckets.map(function (bucket) { return bucket.label; });
                    if (metric === 'views' || metric === 'visits') {
                        chart.data.datasets = t.surfaces.map(function (surface) {
                            return Object.assign({
                                label: self.msg.surface[surface],
                                backgroundColor: shade(colors[surface]),
                                data: t.buckets.map(function (bucket) { return bucket[metric] ? bucket[metric][surface] : null; }),
                            }, bar);
                        });
                    } else {
                        var tile = this.trendTiles.find(function (one) { return one.key === metric; });
                        chart.data.datasets = [Object.assign({
                            label: tile ? tile.label : '',
                            backgroundColor: shade(colors.blue),
                            data: t.buckets.map(function (bucket) { return bucket[metric]; }),
                        }, bar)];
                    }
                    var ink = chartColors();
                    chart.options.scales.x.ticks.color = ink.ink;
                    chart.options.scales.y.ticks.color = ink.ink;
                    chart.options.scales.y.grid.color = ink.grid;
                    chart.update();
                },
                updateTitle: function () {
                    // A stopped page shows no count: it is no longer live, and returning to the tab
                    // would otherwise put the last one back.
                    if (!this.p.overview || this.status === 'reauth' || this.status === 'stopped') { document.title = BASE_TITLE; return; }
                    document.title = '(' + this.fmt(this.p.overview.now) + ') ' + (this.titleDot ? '● ' : '') + BASE_TITLE;
                },

                // Bucket i is (29 - i) whole minutes ago: RealtimeDashboard::minutes() ends on the
                // current minute.
                axisLabels: function () {
                    var labels = [];
                    for (var i = 0; i < 30; i++) {
                        labels.push(i === 29 ? this.msg.axisNow : (i === 0 || i === 14 ? unit(-(29 - i), 'minute') : ''));
                    }
                    return labels;
                },
                initChart: function () {
                    var self = this;
                    if (typeof Chart === 'undefined' || !this.$refs.chart) {
                        // Bounded: if chart.min.js never loads, stop asking after five seconds.
                        // While the first poll is out there is no canvas yet; apply() builds it.
                        if (this.p.state !== 'off' && this.p.state !== 'loading' && this.chartTries++ < 100) setTimeout(this.initChart, 50);
                        return;
                    }
                    var colors = chartColors();
                    var bar = { borderRadius: 3, borderSkipped: 'start', barPercentage: 0.8, categoryPercentage: 0.9, maxBarThickness: 16, stack: 'views' };
                    // A sign-up is marked on the minute it happened in: a dot in the band above the
                    // plot (layout.padding.top), a dashed line down to that minute's bar, and the
                    // number in the dot when two or more people signed up in the one minute.
                    var signupMarks = {
                        id: 'realtimeSignupMarks',
                        afterDatasetsDraw: function (chart) {
                            var marks = chart.$signupMarks;
                            if (!marks) return;
                            var ctx = chart.ctx, area = chart.chartArea, lower = chart.getDatasetMeta(0).data, upper = chart.getDatasetMeta(1).data;
                            var tint = chart.$markColors || colors, radius = 7, cy = area.top - 11;
                            marks.forEach(function (list, index) {
                                if (!list || !list.length || !lower[index]) return;
                                var x = lower[index].x, barTop = Math.min(lower[index].y, upper[index] ? upper[index].y : area.bottom);
                                ctx.save();
                                ctx.strokeStyle = tint.green; ctx.globalAlpha = 0.55; ctx.lineWidth = 1; ctx.setLineDash([2, 3]);
                                ctx.beginPath(); ctx.moveTo(x, cy + radius + 1); ctx.lineTo(x, Math.max(cy + radius + 1, barTop - 2)); ctx.stroke();
                                ctx.restore();
                                ctx.save();
                                ctx.fillStyle = tint.green; ctx.beginPath(); ctx.arc(x, cy, radius, 0, Math.PI * 2); ctx.fill();
                                ctx.strokeStyle = tint.white; ctx.fillStyle = tint.white; ctx.lineWidth = 1.6; ctx.lineCap = 'round';
                                if (list.length > 1) {
                                    ctx.font = '600 10px ' + (getComputedStyle(document.body).fontFamily || 'sans-serif');
                                    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
                                    ctx.fillText(numberFormat.format(list.length), x, cy + 0.5);
                                } else {
                                    ctx.beginPath(); ctx.moveTo(x - 3, cy); ctx.lineTo(x + 3, cy); ctx.moveTo(x, cy - 3); ctx.lineTo(x, cy + 3); ctx.stroke();
                                }
                                ctx.restore();
                            });
                        },
                    };
                    this.chart = new Chart(this.$refs.chart, {
                        type: 'bar',
                        plugins: [signupMarks],
                        data: {
                            labels: this.axisLabels(),
                            datasets: [
                                Object.assign({ label: this.msg.acceptedCookies, data: [], backgroundColor: colors.blue }, bar),
                                Object.assign({ label: this.msg.notAccepted, data: [], backgroundColor: colors.gray }, bar),
                            ],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: { duration: 400 },
                            layout: { padding: { top: 22 } },
                            // The whole column answers, not just the bar: a sign-up can fall in a
                            // minute with no page view, and its marker still has to explain itself.
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    callbacks: {
                                        title: function (items) {
                                            var index = items[0].dataIndex;
                                            return index === 29 ? self.msg.thisMinute : unit(-(29 - index), 'minute');
                                        },
                                        afterBody: function (items) {
                                            var list = (self.chart && self.chart.$signupMarks || [])[items[0].dataIndex];
                                            return list && list.length ? [''].concat(list) : [];
                                        },
                                    },
                                },
                            },
                            scales: {
                                x: {
                                    stacked: true,
                                    reverse: CONFIG.rtl,
                                    grid: { display: false },
                                    border: { display: false },
                                    // inner: the first and last labels sit inside the plot, or
                                    // "now" is clipped at the edge (in RTL it is the left edge).
                                    ticks: { color: colors.ink, font: { size: 11 }, autoSkip: false, maxRotation: 0, align: 'inner' },
                                },
                                y: {
                                    stacked: true,
                                    beginAtZero: true,
                                    suggestedMax: 5,
                                    position: CONFIG.rtl ? 'right' : 'left',
                                    grid: { color: colors.grid },
                                    border: { display: false },
                                    ticks: { color: colors.ink, font: { size: 11 }, precision: 0, maxTicksLimit: 3 },
                                },
                            },
                        },
                    });
                    this.updateChart();
                    this.chart.options.animation = false;
                },
                updateChart: function () {
                    if (!this.chart || !this.p.minutes) return;
                    this.chart.data.datasets[0].data = this.p.minutes.map(function (m) { return m.consented; });
                    this.chart.data.datasets[1].data = this.p.minutes.map(function (m) { return m.unidentified; });
                    this.chart.$signupMarks = this.p.minutes.map(function (m) { return m.signups || []; });
                    this.chart.update('none');
                },
                recolorChart: function () {
                    this.drawActiveChart();
                    this.drawMrrChart();
                    if (!this.chart) return;
                    var colors = chartColors();
                    this.chart.data.datasets[0].backgroundColor = colors.blue;
                    this.chart.data.datasets[1].backgroundColor = colors.gray;
                    this.chart.options.scales.x.ticks.color = colors.ink;
                    this.chart.options.scales.y.ticks.color = colors.ink;
                    this.chart.options.scales.y.grid.color = colors.grid;
                    this.chart.$markColors = colors;
                    // Not update('none'): in that mode Chart.js keeps each bar's shared options, so
                    // the new colours never reached the bars and they stayed in the old palette.
                    this.chart.update();
                    this.updateTrendChart();
                },
            },

            mounted: function () {
                var self = this;
                this.initChart();
                this.updateTitle();
                this.fetchRevenue();
                // The live part is not in the page: ask for it at once, then every ten seconds.
                // With tracking off there is nothing to ask, and the page is drawn already.
                if (this.p.state === 'loading') this.poll(); else { this.schedule(); this.$nextTick(this.announceDrawn); }
                this.$nextTick(function () { self.measureOverflow(); });
                window.addEventListener('resize', function () { self.measureOverflow(); });
                this.$watch('activityAll', function () { self.$nextTick(function () { self.measureOverflow(); }); });
                this.$watch('signupsAll', function () { self.$nextTick(function () { self.measureOverflow(); }); });

                if (this.cardsRange !== '30m') this.fetchRangeCards();

                // A click anywhere but the open block menu closes it (the menu stops its own clicks).
                document.addEventListener('click', function () { self.blockMenu = null; });

                setInterval(function () { self.nowMs = Date.now(); }, 5000);
                setInterval(function () {
                    if (document.hidden || self.status !== 'live' || !self.soFarAsked) return;
                    self.fetchSoFar();
                }, 60000);
                setInterval(function () {
                    if (document.hidden || self.status !== 'live') return;
                    // A card asked once and refused (a 429, a blip) is asked again here, or it would
                    // stay a skeleton until somebody pressed a range.
                    if (self.trends || self.trendsAsked) self.fetchTrends(!!self.trends);
                    if (self.cardsRange !== '30m') self.fetchRangeCards();
                    self.fetchRevenue();
                }, 300000);

                document.addEventListener('visibilitychange', function () {
                    if (!document.hidden) {
                        self.titleDot = false;
                        self.seenCursor = self.p.activity ? self.p.activity.cursor : self.seenCursor;
                        self.updateTitle();
                        if (Date.now() - self.lastOk > 10000) {
                            self.poll();
                            return;
                        }
                    }
                    self.schedule();
                });

                new MutationObserver(function () { self.recolorChart(); })
                    .observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });
            },
        }).mount('#realtime-app');
    });

/* The cards under the live part of /admin/dashboard. They hold people's, schedules' and events'
     names, so there is no Vue mount over them: Vue would compile those names as a template. What
     moves is plain DOM script, the pattern partials/form-kit-script uses for the same reason:

     - Each panel (data-dash-panel) is fetched the first time it comes within a screen's reach of
       the viewport, never with the page: the old dashboard ran every card's queries before it
       could send a byte. A panel that fails says so with a Retry; one refused because the admin
       re-auth window lapsed (423) links to the password prompt.
     - Then, on what came back: "Show more", the marks on what is new since the last visit, and
       the two charts, whose numbers ride in the fragment's JSON block. */
    (function () {
        var root = document.getElementById('admin-dashboard');

        if (!root) {
            return;
        }

        var DATA = null;
        var TEXT = {};
        var charts = [];
        var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        /* ---- Show more: both lists at once ---- */
        root.addEventListener('click', function (event) {
            var button = event.target.closest('[data-show-more]');
            if (!button) {
                return;
            }

            var open = button.getAttribute('aria-expanded') !== 'true';
            root.querySelectorAll('[data-more-row]').forEach(function (row) { row.classList.toggle('hidden', !open); });
            root.querySelectorAll('[data-show-more]').forEach(function (each) {
                each.setAttribute('aria-expanded', open ? 'true' : 'false');
                each.querySelector('[data-show-more-label]').textContent = each.getAttribute(open ? 'data-less' : 'data-more');
                each.querySelector('svg').style.transform = open ? 'rotate(180deg)' : '';
            });
        });

        /* ---- New since the last visit, remembered in this browser only ---- */
        function markNew(fragment) {
            if (!fragment.querySelector('[data-new-list]')) {
                return;
            }

            try {
                var KEY = 'adminDashboardSeenAt';
                var seen = parseInt(window.localStorage.getItem(KEY) || '', 10);

                if (seen) {
                    fragment.querySelectorAll('[data-new-list]').forEach(function (list) {
                        var count = 0;
                        list.querySelectorAll('[data-created]').forEach(function (row) {
                            if (parseInt(row.getAttribute('data-created'), 10) * 1000 > seen) {
                                count++;
                                var dot = row.querySelector('[data-new-dot]');
                                if (dot) { dot.classList.remove('hidden'); }
                            }
                        });

                        var chip = list.querySelector('[data-new-chip]');
                        if (chip && count > 0) {
                            chip.textContent = chip.getAttribute('data-label') + ' ' + count;
                            chip.classList.remove('hidden');
                        }
                    });
                }

                /* The server's time, as the rows carry: a browser clock five minutes fast would
                   otherwise hide the next five minutes of rows. Written once the lists are marked,
                   so a visit that never scrolled down to them does not count as having seen them. */
                var now = parseInt(fragment.getAttribute('data-now') || '', 10) * 1000;
                window.localStorage.setItem(KEY, String(now || Date.now()));
            } catch (e) {
                /* No storage: nothing is marked, and nothing else depends on it. */
            }
        }

        /* ---- Charts ---- */
        function probe(className, property) {
            var el = document.createElement('span');
            el.className = className;
            el.style.position = 'absolute';
            el.style.visibility = 'hidden';
            document.body.appendChild(el);
            var value = getComputedStyle(el)[property];
            el.remove();

            return value;
        }

        /* Read off the page, so the charts follow whichever of the six palettes is active. */
        function colors() {
            return {
                blue: getComputedStyle(document.documentElement).getPropertyValue('--brand-blue').trim() || '#4E81FA',
                gray: probe('bg-gray-400 dark:bg-gray-500', 'backgroundColor'),
                grid: probe('border-gray-200 dark:border-gray-700', 'borderTopColor'),
                ink: probe('text-gray-500 dark:text-gray-400', 'color'),
                surface: probe('bg-white dark:bg-gray-800', 'backgroundColor')
            };
        }

        function soft(color) {
            var match = color.match(/^#([0-9a-f]{6})$/i);

            return match ? color + '1f' : color.replace(/^rgb\((.+)\)$/, 'rgba($1, 0.12)');
        }

        function axes(c, stacked) {
            return {
                x: {
                    stacked: stacked, reverse: DATA.rtl, grid: { display: false }, border: { display: false },
                    ticks: { color: c.ink, font: { size: 11 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 6 }
                },
                y: {
                    stacked: stacked, beginAtZero: true, suggestedMax: 4, position: DATA.rtl ? 'right' : 'left',
                    grid: { color: c.grid }, border: { display: false },
                    ticks: { color: c.ink, font: { size: 11 }, maxTicksLimit: 4, precision: 0 }
                }
            };
        }

        function build() {
            charts.forEach(function (chart) { chart.destroy(); });
            charts = [];

            if (!DATA || typeof Chart === 'undefined') {
                return;
            }

            var c = colors();
            var base = {
                responsive: true, maintainAspectRatio: false, animation: still ? false : { duration: 300 },
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: { padding: 10, cornerRadius: 8, boxPadding: 4, usePointStyle: true, rtl: DATA.rtl } }
            };

            var signups = root.querySelector('#dash-signups-chart');
            if (signups) {
                charts.push(new Chart(signups, {
                    type: 'bar',
                    data: {
                        labels: DATA.signups.labels,
                        datasets: [
                            { label: TEXT.organizers, data: DATA.signups.organizers, backgroundColor: c.blue, borderRadius: 3, borderSkipped: false, maxBarThickness: 18, borderColor: c.surface, borderWidth: { top: 0, bottom: 1 } },
                            { label: TEXT.others, data: DATA.signups.others, backgroundColor: c.gray, borderRadius: 3, borderSkipped: false, maxBarThickness: 18 }
                        ]
                    },
                    options: Object.assign({}, base, { scales: axes(c, true) })
                }));
            }

            var active = root.querySelector('#dash-active-chart');
            if (active) {
                var exact = DATA.active.exact;
                var last = exact.length - 1;
                var firstExact = exact.findIndex(function (value) { return value !== null; });

                /* A rule where the exact count begins. The two lines are never joined: the
                   estimate runs low, and a riser between them would read as growth. */
                var marker = {
                    id: 'exactFrom',
                    afterDatasetsDraw: function (chart) {
                        if (firstExact <= 0 || !TEXT.exactFrom) {
                            return;
                        }

                        var scale = chart.scales.x, area = chart.chartArea, ctx = chart.ctx;
                        var x = (scale.getPixelForValue(firstExact - 1) + scale.getPixelForValue(firstExact)) / 2;
                        var before = DATA.rtl ? 1 : -1;

                        ctx.save();
                        ctx.strokeStyle = c.ink;
                        ctx.globalAlpha = 0.45;
                        ctx.lineWidth = 1;
                        ctx.beginPath();
                        ctx.moveTo(x, area.top);
                        ctx.lineTo(x, area.bottom);
                        ctx.stroke();
                        ctx.globalAlpha = 1;
                        ctx.fillStyle = c.ink;
                        ctx.font = '11px Inter, system-ui, sans-serif';
                        ctx.textAlign = DATA.rtl ? 'left' : 'right';
                        ctx.fillText(TEXT.exactFrom, x + before * 6, area.bottom - 6);
                        ctx.restore();
                    }
                };

                charts.push(new Chart(active, {
                    type: 'line',
                    data: {
                        labels: DATA.active.labels,
                        datasets: [
                            { label: TEXT.estimate, data: DATA.active.estimate, borderColor: c.gray, borderWidth: 2, borderDash: [5, 4], pointRadius: 0, pointHoverRadius: 4, tension: 0.3, fill: false },
                            { label: TEXT.exact, data: exact, borderColor: c.blue, backgroundColor: soft(c.blue), fill: true, borderWidth: 2, pointRadius: exact.map(function (value, index) { return index === last && value !== null ? 4 : 0; }), pointBackgroundColor: c.blue, pointBorderColor: c.surface, pointBorderWidth: 2, pointHoverRadius: 4, tension: 0.3 }
                        ]
                    },
                    options: Object.assign({}, base, { scales: axes(c, false), layout: { padding: { right: 6, top: 4 } } }),
                    plugins: [marker]
                }));
            }
        }

        /* A palette or light/dark switch repaints the charts; rebuilding is cheaper to get right
           than recolouring in place (Chart.js keeps the old element colours on update('none')). */
        new MutationObserver(build).observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });

        /* ---- Loading the panels ---- */
        var panelUrl = root.getAttribute('data-panel-url');
        var sample = root.hasAttribute('data-sample');

        /* Retry is pressed inside the slot it replaces: keep keyboard focus in the slot, on the
           first thing in it that takes focus, rather than dropping it to the top of the page. */
        function swap(slot, content) {
            var focused = slot.hasAttribute('data-keep-focus') || slot.contains(document.activeElement);
            slot.removeAttribute('data-keep-focus');
            slot.replaceChildren(content);
            if (focused) {
                var target = content.querySelector('a[href], button');
                if (target) {
                    target.focus({ preventScroll: true });
                }
            }
        }

        function settle(slot, fragment) {
            /* The placeholder's height and columns were for the skeleton. */
            slot.className = '';
            slot.removeAttribute('style');
            slot.removeAttribute('aria-busy');
            slot.removeAttribute('aria-label');
            swap(slot, fragment);
            markNew(fragment);

            var json = fragment.querySelector('script[data-dash-charts]');
            if (json) {
                try {
                    var parsed = JSON.parse(json.textContent);
                    DATA = parsed.data;
                    TEXT = parsed.text;
                } catch (e) {
                    DATA = null;
                }
                build();
            }

            /* A new install has one card to show, and charts of nothing under it would say
               "nothing yet" four more times. */
            if (fragment.hasAttribute('data-first-run')) {
                root.querySelectorAll('[data-dash-panel="growth"]').forEach(function (other) { other.remove(); });
            }
        }

        function trouble(slot, reauth) {
            slot.className = '';
            slot.removeAttribute('style');
            slot.removeAttribute('aria-busy');
            slot.removeAttribute('aria-label');
            var box = document.createElement('div');
            box.className = 'ap-card rounded-xl p-4 flex flex-wrap items-center justify-between gap-3';
            var text = document.createElement('p');
            text.className = 'text-sm text-gray-700 dark:text-gray-300';
            text.textContent = root.getAttribute(reauth ? 'data-reauth' : 'data-failed');
            box.appendChild(text);

            var action;
            if (reauth) {
                action = document.createElement('a');
                /* The address the page is on, which keeps its filters and its Trends range. */
                action.href = window.location.href;
            } else {
                action = document.createElement('button');
                action.type = 'button';
                action.addEventListener('click', function () {
                    /* A flag, not `disabled`: a button that is disabled while it has focus loses it. */
                    if (action.hasAttribute('aria-disabled')) {
                        return;
                    }
                    action.setAttribute('aria-disabled', 'true');
                    slot.setAttribute('data-keep-focus', '');
                    load(slot);
                });
            }
            action.className = 'text-sm font-medium text-[var(--brand-blue)] hover:underline rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]';
            action.textContent = root.getAttribute(reauth ? 'data-reauth-action' : 'data-retry');
            box.appendChild(action);
            swap(slot, box);
        }

        function load(slot) {
            var name = slot.getAttribute('data-dash-panel');
            slot.setAttribute('aria-busy', 'true');

            /* Accept anything: with text/html the admin middleware takes this for a page and
               answers a lapsed password confirmation with a redirect to its form, which fetch
               follows, and the form's page was put where the panel goes. As a script's request it
               gets the 423 the poll gets. X-Requested-With goes first: AdminJsFetchHeadersTest
               strips comments before it looks, and reads the slash-star inside the Accept value
               as one. */
            fetch(panelUrl.replace('__panel__', encodeURIComponent(name)) + (sample ? '?sample=1' : ''), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': '*/*' },
                credentials: 'same-origin'
            }).then(function (response) {
                if (!response.ok || response.redirected) {
                    trouble(slot, response.status === 423 || response.redirected);
                    return null;
                }

                return response.text();
            }).then(function (html) {
                if (html === null) {
                    return;
                }

                var template = document.createElement('template');
                template.innerHTML = html.trim();
                var fragment = template.content.firstElementChild;
                if (fragment && fragment.matches('[data-dash-fragment]')) {
                    settle(slot, fragment);
                } else {
                    trouble(slot, false);
                }
            }).catch(function () {
                trouble(slot, false);
            });
        }

        var slots = Array.prototype.slice.call(root.querySelectorAll('[data-dash-panel]'));

        if (!('IntersectionObserver' in window)) {
            slots.forEach(load);
            return;
        }

        /* A little ahead of the screen, so a panel is usually there by the time it is scrolled to. */
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    load(entry.target);
                }
            });
        }, { rootMargin: '0px 0px 200px 0px' });

        /* Not before the live part above is drawn (its script says when): until then it is a
           skeleton, the page is short, and every panel looked near the screen. A poll that never
           answers (a lapsed password confirmation) must not keep the cards away for good. */
        var started = false;
        function start() {
            if (started) {
                return;
            }
            started = true;
            slots.forEach(function (slot) { observer.observe(slot); });
        }

        if (window.adminDashboardLiveDrawn) {
            start();
        } else {
            window.addEventListener('admin-dashboard:live-drawn', start);
            setTimeout(start, 8000);
        }
    })();
