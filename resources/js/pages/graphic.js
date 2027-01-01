// The Events graphic page's script (resources/views/graphic/show.blade.php), moved out of the page's
// inline <script> into the Vite build (docs/REFACTOR_PLAN.md, F4 stage A: a verbatim relocation).
//
// The one value the server wrote into the old inline code, the settings and words the page boots
// with, is in ONE nonce'd data island the page prints where the script was, window.GraphicPageConfig.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script (the Vue
// loader among them: Vue is still the global build here) and before those two. The script was one
// IIFE whose names were its own, so nothing here is read by name from outside.

import ColorField from './graphic/ColorField.vue';
import GraphicHeader from './graphic/GraphicHeader.vue';
import GraphicPosters from './graphic/GraphicPosters.vue';

const GraphicPageConfig = window.GraphicPageConfig;

    (function () {
        var boot = GraphicPageConfig.boot;
        var clone = function (value) { return JSON.parse(JSON.stringify(value)); };
        var token = function () { var meta = document.querySelector('meta[name="csrf-token"]'); return meta ? meta.content : ''; };
        // Every request says it wants JSON, so a refused one answers with its reason and not a redirect.
        var ask = function (url, options) {
            options = options || {};
            options.headers = Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': token() }, options.headers || {});
            return fetch(url, options).then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (body) {
                    return { ok: response.ok, status: response.status, body: body || {} };
                });
            });
        };
        var reason = function (result, fallback) {
            var body = result.body || {};
            // Signed out, or the page sat open past its session: said in the page's own words.
            if (result.status === 401 || result.status === 419) { return boot.words.session; }
            if (body.errors) {
                for (var key in body.errors) { return [].concat(body.errors[key])[0]; }
            }
            return body.message || body.error || fallback;
        };
        var groups = {
            look: ['layout', 'image_size', 'max_per_row', 'border'],
            events: ['event_count', 'max_per_schedule', 'exclude_recurring', 'events_off'],
            flyers: ['date_position', 'date_style', 'date_color', 'overlay_text', 'qr_codes', 'number_events'],
            header: ['header_design', 'header_hidden', 'profile_image', 'header_text', 'footer_text'],
            caption: ['text_template', 'text_show_all', 'force_english', 'url_include_https', 'url_include_id', 'ai_prompt'],
            email: ['enabled', 'frequency', 'send_days', 'send_day', 'send_hour', 'recipient_emails'],
            link: ['link_enabled'],
        };
        var words = boot.words;
        // What is across the top: the header built here, the uploaded picture, or nothing.
        var kindOf = function (s, url) { return s.header_design && s.header_design.on ? 'built' : (url && ! s.header_hidden ? 'picture' : 'none'); };

        var app = Vue.createApp({
            data: function () {
                return {
                    s: clone(boot.settings),
                    saved: clone(boot.settings),
                    defaultTemplate: boot.defaultTemplate,
                    canEdit: boot.canEdit,
                    enterprise: boot.enterprise,
                    linkUrl: boot.linkUrl || '',
                    linkReady: !! boot.linkReady,
                    linkCopied: false,
                    days: boot.days,
                    open: '',
                    // The row's list is asked for when the row is first opened, and kept from then on.
                    postersOpened: false,
                    posterWords: boot.posterWords,
                    eventsUrl: boot.urls.events,
                    // What "Another color" goes back to after one of the named ones was tried.
                    lastBorder: /^#/.test(boot.settings.border) ? boot.settings.border : '#808080',
                    headerEditor: boot.headerEditor,
                    headerKind: kindOf(boot.settings, boot.headerUrl),
                    // The header's editor is open and holds changes of its own.
                    headerEditing: false,
                    // What "Automatic" comes to for the dates, as the picture was last drawn.
                    dateColor: '#ffffff',
                    // The events on the picture, as the server drew it last.
                    shown: null,
                    img: { state: 'loading', src: '', w: 0, h: 0, message: '' },
                    // state: loading, ready, none (nothing to write), error. Only a ready caption can be copied or shared.
                    cap: { state: 'loading', text: '', message: '', note: '', open: false, long: false, busy: false, height: 0 },
                    ai: { state: 'off', message: '' },
                    busy: false,
                    saveState: { busy: false, done: false, error: '', fields: {}, list: false },
                    copied: '',
                    note: { text: '', bad: false },
                    canShare: false,
                    peek: false,
                    fold: true,
                    header: { url: boot.headerUrl || '', busy: false, asking: false, error: '' },
                    test: { busy: false, message: '', ok: true },
                    turn: { image: 0, text: 0, ai: 0 },
                    aiReady: boot.aiReady,
                    filtered: false,
                    asking: false,
                    spoken: '',
                    firstText: true,
                };
            },
            computed: {
                // The header is the one built here, and not the uploaded picture.
                built: function () { return !! (this.s.header_design && this.s.header_design.on); },
                // The events the picture is of, for the built header's words.
                lineup: function () {
                    var s = this.s;
                    return { event_count: s.event_count, max_per_schedule: s.max_per_schedule, exclude_recurring: s.exclude_recurring ? '1' : '0', events_off: s.events_off.join(','), force_english: s.force_english ? '1' : '0' };
                },
                flyerOptions: function () { return this.s.layout !== 'list'; },
                // List writes the date beside the flyer, so it always has one to color.
                datesDrawn: function () { return this.s.layout === 'list' || !! this.s.date_position; },
                // Said where it was asked about: whether more events make the flyers smaller.
                sizeLine: function () {
                    if (this.s.image_size !== 'auto') { return words.smaller; }
                    return this.s.layout === 'row' ? words.longer : '';
                },
                // The colors this graphic has already, to be used again with one press.
                usedColors: function () {
                    var design = this.built ? this.s.header_design : { items: [] };
                    return [this.otherBorder ? this.s.border : '', this.s.date_color, boot.accent, design.color].concat([].concat.apply([], design.items.map(function (item) { return [item.color, item.mark, item.band, item.ring]; }))).filter(Boolean);
                },
                otherBorder: function () { return this.s.border.charAt(0) === '#'; },
                styledDate: function () { return this.s.layout === 'row' && this.s.date_position === 'above'; },
                // Nothing of a picture can be taken while it is loading or being replaced.
                off: function () { return this.img.state !== 'ready' || this.busy; },
                // A picture far longer one way than the other is scrolled, not squeezed.
                long: function () {
                    if (! this.img.w || this.img.state !== 'ready') { return ''; }
                    return this.img.w > this.img.h * 3.2 ? 'is-wide' : (this.img.h > this.img.w * 2.6 ? 'is-tall' : '');
                },
                // Text that would be lost: the one kind of unsaved change worth stopping a person for.
                typed: function () {
                    return this.headerEditing || JSON.stringify(this.s.header_design) !== JSON.stringify(this.saved.header_design) || ['text_template', 'ai_prompt', 'header_text', 'footer_text', 'overlay_text', 'recipient_emails'].some(function (key) {
                        return (key !== 'ai_prompt' && key !== 'recipient_emails' || this.enterprise) && this.s[key] !== this.saved[key];
                    }, this);
                },
                emailLine: function () {
                    var s = this.s;
                    var hour = boot.hours[s.send_hour] || '';
                    if (s.frequency === 'daily') { return words.daily.replace(':time', hour); }
                    if (s.frequency === 'monthly') { return words.monthly.replace(':day', s.send_day).replace(':time', hour); }
                    var names = s.send_days.slice().sort().map(function (day) { return boot.days[day]; });
                    return names.length ? words.weekly.replace(':days', names.join(', ')).replace(':time', hour) : words.no_day;
                },
                shapeSize: function () { return this.s.image_size === 'auto' ? '' : boot.px[this.s.image_size]; },
                // What the picture depends on, and what the caption depends on: a change to one
                // of them asks for that one again, and nothing else does.
                imageKey: function () {
                    var s = this.s;
                    return JSON.stringify([s.layout, s.image_size, this.flyerOptions ? [s.date_position, s.max_per_row, s.date_position ? s.overlay_text : '', this.styledDate ? s.date_style : ''] : 0, this.datesDrawn ? s.date_color : '', s.number_events, s.qr_codes, s.border,
                        s.header_text, s.footer_text, s.event_count, s.max_per_schedule, s.exclude_recurring, s.events_off, s.force_english, this.header.url, s.header_design, s.header_hidden, s.profile_image]);
                },
                textKey: function () {
                    var s = this.s;
                    return JSON.stringify([s.text_template, s.event_count, s.max_per_schedule, s.exclude_recurring, s.events_off, s.url_include_https, s.url_include_id,
                        s.text_show_all, s.number_events, s.force_english]);
                },
                dirtyGroups: function () {
                    var out = [];
                    for (var id in groups) {
                        if ((id === 'email' || id === 'link') && ! this.enterprise) { continue; }
                        var changed = groups[id].some(function (key) {
                            if (key === 'ai_prompt' && ! this.enterprise) { return false; }
                            return JSON.stringify(this.s[key]) !== JSON.stringify(this.saved[key]);
                        }, this);
                        if (changed) { out.push({ id: id, label: boot.groups[id] }); }
                    }
                    return out;
                },
                dirty: function () { return this.dirtyGroups.length > 0; },
                // A save that changes what the schedule's list says: the caption, where the list is worded with it.
                listChanged: function () {
                    return boot.listFollows && this.dirtyGroups.some(function (group) { return group.id === 'caption'; });
                },
                barHelp: function () {
                    var email = this.s.enabled && this.enterprise;
                    // A save that puts the image in public, or takes it out for good, says so first:
                    // the row that explains it is closed whenever another one is open.
                    var link = this.enterprise && this.s.link_enabled !== this.saved.link_enabled ? (this.s.link_enabled ? words.unsaved_link_on : words.unsaved_link_off) + ' ' : '';
                    if (this.listChanged) { return link + (email ? words.unsaved_email + ' ' : '') + words.unsaved_list; }
                    return link + (email ? words.unsaved_email : words.unsaved_plain);
                },
                listUrl: function () {
                    return boot.listUrl + (boot.listUrl.indexOf('?') === -1 ? '?' : '&') + 'lang=' + boot.lang;
                },
                barOn: function () { return this.canEdit && (this.dirty || this.saveState.done || !! this.saveState.error); },
                tip: function () { return boot.tips[this.s.layout]; },
                perRowLine: function () {
                    if (this.s.layout === 'list') { return words.per_row_list; }
                    if (this.s.max_per_row) { return words.per_row_count.replace(':count', this.s.max_per_row); }
                    return this.s.layout === 'row' ? words.per_row_rows : words.per_row;
                },
                captionStyle: function () {
                    var style = { opacity: this.cap.busy ? 0.45 : 1 };
                    if (this.cap.open && this.cap.height) { style.height = this.cap.height + 'px'; }
                    return style;
                },
                firstLine: function () { return this.cap.text.split('\n').filter(function (line) { return line.trim(); }).slice(0, 2).join('  ').replace(/\*/g, ''); },
                touch: function () { return !! (window.matchMedia && window.matchMedia('(pointer: coarse)').matches); },
                shapeLine: function () {
                    return this.s.image_size === 'auto' ? words.shape_auto : boot.sizes[this.s.image_size] + ' ' + words.shape_fitted;
                },
                ghost: function () {
                    var ratios = { auto: '10 / 9', square: '1 / 1', portrait: '4 / 5', story: '9 / 16', landscape: '1200 / 630' };
                    return { aspectRatio: ratios[this.s.image_size] || '1 / 1' };
                },
                sum: function () {
                    var s = this.s;
                    var events = [words.next.replace(':count', s.event_count || '20')];
                    if (s.max_per_schedule) { events.push(words.each.replace(':count', s.max_per_schedule)); }
                    if (s.exclude_recurring) { events.push(words.no_recurring); }
                    if (s.events_off[0] === 'only') { events.push(words.only_on.replace(':count', s.events_off.length - 1)); } else if (s.events_off.length) { events.push(words.left_off.replace(':count', s.events_off.length)); }
                    var flyers = this.flyerOptions ? [s.date_position === 'overlay' ? words.date_overlay : (s.date_position === 'above' ? words.date_above : words.flyers_only)] : [];
                    if (! s.qr_codes) { flyers.push(flyers.length ? words.no_qr : words.no_qr.charAt(0).toUpperCase() + words.no_qr.slice(1)); }
                    if (s.number_events) { flyers.push(flyers.length ? words.numbered : words.numbered.charAt(0).toUpperCase() + words.numbered.slice(1)); }
                    if (! flyers.length) { flyers.push(words.not_used); }
                    var header = [];
                    if (this.built) { header.push(words.built.charAt(0).toUpperCase() + words.built.slice(1)); } else if (this.header.url && ! s.header_hidden) { header.push(words.banner); }
                    if (s.profile_image && boot.hasProfile) { header.push(header.length ? words.profile : words.profile.charAt(0).toUpperCase() + words.profile.slice(1)); }
                    if (s.header_text) { header.push(header.length ? words.headline : words.headline.charAt(0).toUpperCase() + words.headline.slice(1)); }
                    if (s.footer_text) { header.push(header.length ? words.signoff : words.signoff.charAt(0).toUpperCase() + words.signoff.slice(1)); }
                    var caption = [s.text_template === this.defaultTemplate ? words.default : words.own];
                    if (s.text_show_all && ! s.number_events) { caption.push(words.all_events); }
                    if (s.force_english) { caption.push(words.english); }
                    if (boot.listFollows) { caption.push(words.on_list); }
                    if (this.enterprise && s.ai_prompt.trim()) { caption.push(words.ai); }
                    var email = this.enterprise ? (s.enabled ? words.email_waits || this.emailLine : words.off) : (s.enabled ? words.paused : words.locked_email);
                    return {
                        events: events.join(' · '),
                        flyers: flyers.join(' · '),
                        header: header.length ? header.join(' · ') : words.none,
                        headerSet: header.length > 0,
                        caption: caption.join(' · '),
                        email: email,
                        link: this.enterprise ? (s.link_enabled ? words.link_on : words.link_off) : (s.link_enabled ? words.paused : words.locked_link),
                    };
                },
            },
            watch: {
                open: function (row) { if (row === 'events') { this.postersOpened = true; } },
                's.border': function (border) { if (this.otherBorder) { this.lastBorder = border; } },
                imageKey: function () { this.later('image', 450); },
                barOn: function (on, was) {
                    // When the bar goes, the keyboard goes back to where it was working.
                    if (was && ! on) {
                        var self = this;
                        this.$nextTick(function () {
                            var at = document.activeElement;
                            if (self._last && (! at || at === document.body) && document.contains(self._last)) { self._last.focus({ preventScroll: true }); }
                        });
                    }
                },
                textKey: function () { this.later('text', 450); },
                // The instruction changed. What is in the box is either the plain caption (say so, and
                // offer the rewrite) or a rewrite made with the earlier instruction (say that). With
                // the instruction emptied, a rewrite in the box is no longer wanted: back to the plain one.
                's.ai_prompt': function (prompt) {
                    var had = this.ai.state === 'done' || this.ai.state === 'old';
                    this.turn.ai++;
                    if (! this.aiReady || this.cap.state !== 'ready') { this.ai.state = 'off'; return; }
                    if (! prompt.trim()) {
                        this.ai.state = 'off';
                        if (had) { this.later('text', 300); }
                        return;
                    }
                    this.ai.state = had ? 'old' : 'stale';
                },
                's.enabled': function (on) { if (on && ! this.s.recipient_emails.trim()) { this.s.recipient_emails = boot.userEmail; } },
                dirty: function (on) { if (on) { this.saveState.done = false; } },
            },
            methods: {
                ask: ask,
                // Each choice keeps what the others held. The editor opens by itself the first time, and from a link that says so.
                chooseHeader: function (kind, edit) {
                    var self = this;
                    var first = ! this.s.header_design;
                    var design = this.s.header_design || (kind === 'built' ? clone(this.headerEditor.start) : null);
                    this.headerKind = kind;
                    this.s.header_design = design && Object.assign(clone(design), { on: kind === 'built' });
                    this.s.header_hidden = kind === 'none' && !! this.header.url;
                    if (kind === 'built' && (first || edit)) { this.$nextTick(function () { self.$refs.builder.edit(); }); }
                },
                query: function (type) {
                    var s = this.s;
                    var q = new URLSearchParams();
                    q.set('layout', s.layout);
                    q.set('type', type);
                    if (s.exclude_recurring) { q.set('exclude_recurring', '1'); }
                    if (s.events_off.length) { q.set('events_off', s.events_off.join(',')); }
                    if (this.flyerOptions && s.date_position) { q.set('date_position', s.date_position); q.set('overlay_text', s.overlay_text); }
                    if (this.styledDate && s.date_style) { q.set('date_style', s.date_style); }
                    if (this.datesDrawn && s.date_color) { q.set('date_color', s.date_color); }
                    q.set('qr_codes', s.qr_codes ? '1' : '0');
                    if (s.border) { q.set('border', s.border); }
                    if (this.flyerOptions && s.max_per_row) { q.set('max_per_row', s.max_per_row); }
                    if (s.event_count) { q.set('event_count', s.event_count); }
                    if (s.max_per_schedule) { q.set('max_per_schedule', s.max_per_schedule); }
                    if (s.image_size !== 'auto') { q.set('image_size', s.image_size); }
                    q.set('profile_image', s.profile_image ? '1' : '0');
                    q.set('header_text', s.header_text);
                    q.set('footer_text', s.footer_text);
                    q.set('number_events', s.number_events ? '1' : '0');
                    q.set('force_english', s.force_english ? '1' : '0');
                    if (type === 'text') {
                        q.set('text_template', s.text_template);
                        q.set('ai_prompt', this.enterprise ? s.ai_prompt : '');
                        q.set('url_include_https', s.url_include_https ? '1' : '0');
                        q.set('url_include_id', s.url_include_id ? '1' : '0');
                        q.set('text_show_all', s.text_show_all ? '1' : '0');
                    }
                    if (type === 'image') { q.set('header_design', this.built ? JSON.stringify(s.header_design) : ''); q.set('header_hidden', s.header_hidden ? '1' : '0'); }
                    return q;
                },
                later: function (what, wait) {
                    var self = this;
                    // Dimmed at once: for the half second before the request leaves, the picture on
                    // screen is already not what the settings say, and must not be taken as if it were.
                    if (what === 'image' && this.img.state === 'ready') { this.busy = true; }
                    if (what === 'text' && this.cap.state === 'ready') { this.cap.busy = true; }
                    clearTimeout(this['_' + what]);
                    this['_' + what] = setTimeout(function () { what === 'image' ? self.loadImage() : self.loadText(); }, wait);
                },
                // The request before this one is dropped: a new picture is asked for on every
                // change, each one is seconds of work, and only the last can be shown.
                fresh: function (what) {
                    if (this['_' + what + 'Ask']) { this['_' + what + 'Ask'].abort(); }
                    this['_' + what + 'Ask'] = 'AbortController' in window ? new AbortController() : null;
                    return this['_' + what + 'Ask'] ? { signal: this['_' + what + 'Ask'].signal } : {};
                },
                loadImage: function () {
                    var self = this;
                    var turn = ++this.turn.image;
                    this.filtered = this.s.exclude_recurring;
                    this.spoken = words.say_updating;
                    if (this.img.src && this.img.state === 'ready') { this.busy = true; } else { this.img.state = 'loading'; }
                    ask(boot.urls.data, Object.assign({ method: 'POST', body: this.query('image') }, this.fresh('image'))).then(function (result) {
                        if (turn !== self.turn.image) { return; }
                        self.busy = false;
                        var body = result.body;
                        if (! result.ok) {
                            self.img.state = 'error';
                            self.img.message = reason(result, '');
                        } else if (body.error) {
                            self.img.state = { no_events_found: 'empty', graphic_unchosen_text: 'unchosen' }[body.error_type] || 'noflyers';
                            self.shown = [];
                            self.img.src = '';
                            self.img.w = 0;
                        } else {
                            // Kept as a file in memory with a short address: as a string it was
                            // megabytes, written into the page again on every keystroke.
                            self.shown = body.shown || [];
                            self.dateColor = body.date_color || self.dateColor;
                            var bytes = atob(body.image);
                            var raw = new Uint8Array(bytes.length);
                            for (var i = 0; i < bytes.length; i++) { raw[i] = bytes.charCodeAt(i); }
                            var address = URL.createObjectURL(new Blob([raw], { type: 'image/png' }));
                            var probe = new Image();
                            probe.onload = function () {
                                if (turn !== self.turn.image) { URL.revokeObjectURL(address); return; }
                                var old = self.img.src;
                                self.img.w = probe.naturalWidth;
                                self.img.h = probe.naturalHeight;
                                self.img.src = address;
                                self.img.state = 'ready';
                                self.spoken = words.say_updated.replace(':size', probe.naturalWidth + ' × ' + probe.naturalHeight);
                                if (old) { setTimeout(function () { URL.revokeObjectURL(old); }, 1000); }
                            };
                            probe.onerror = function () {
                                URL.revokeObjectURL(address);
                                if (turn !== self.turn.image) { return; }
                                self.img.state = 'error';
                                self.img.message = '';
                            };
                            probe.src = address;
                        }
                    }).catch(function (error) {
                        if (turn !== self.turn.image || (error && error.name === 'AbortError')) { return; }
                        self.busy = false;
                        self.img.state = 'error';
                        self.img.message = '';
                    });
                },
                loadText: function () {
                    var self = this;
                    var turn = ++this.turn.text;
                    // A rewrite still on its way is for the caption this one replaces.
                    this.turn.ai++;
                    this.cap.note = '';
                    if (this.cap.state === 'ready') { this.cap.busy = true; }
                    ask(boot.urls.data, Object.assign({ method: 'POST', body: this.query('text') }, this.fresh('text'))).then(function (result) {
                        if (turn !== self.turn.text) { return; }
                        var body = result.body;
                        self.cap.busy = false;
                        self.cap.open = false;
                        if (body.error_type === 'no_events_with_flyers' || body.error_type === 'no_events_found') {
                            // Nothing to write (with flyers numbered the caption follows the image).
                            self.cap.state = 'none';
                            self.cap.text = '';
                            self.ai.state = 'off';
                            return;
                        }
                        if (! result.ok || body.error || typeof body.text !== 'string') {
                            self.cap.state = 'error';
                            self.cap.text = '';
                            self.cap.message = reason(result, '');
                            self.ai.state = 'off';
                            return;
                        }
                        self.cap.text = body.text;
                        self.cap.state = 'ready';
                        self.cap.long = body.text.split('\n').length > 8;
                        if (! (self.aiReady && body.ai_prompt_enabled)) {
                            self.ai.state = 'off';
                        } else if (self.firstText) {
                            self.rewrite();
                        } else {
                            self.ai.state = 'stale';
                        }
                        self.firstText = false;
                    }).catch(function (error) {
                        if (turn !== self.turn.text || (error && error.name === 'AbortError')) { return; }
                        self.cap.busy = false;
                        self.cap.state = 'error';
                        self.cap.text = '';
                        self.cap.message = '';
                    });
                },
                again: function () {
                    this.loadImage();
                    this.loadText();
                },
                // AI rewrites once when the page opens; after that only when asked, because each
                // rewrite counts against the day's allowance. An answer is used only if nothing
                // it was written from has changed while it was on its way.
                rewrite: function () {
                    var self = this;
                    var s = this.s;
                    var mine = ++this.turn.ai;
                    var late = function () { return mine !== self.turn.ai; };
                    var failed = function (message) {
                        if (late()) { return; }
                        self.ai.state = 'failed';
                        self.ai.message = message || words.ai_failed;
                    };
                    this.ai.state = 'working';
                    ask(boot.urls.ai, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ text: this.cap.text, ai_prompt: s.ai_prompt, exclude_recurring: s.exclude_recurring, events_off: s.events_off.join(','), text_show_all: s.text_show_all,
                            event_count: s.event_count, max_per_schedule: s.max_per_schedule, number_events: s.number_events, force_english: s.force_english }),
                    }).then(function (result) {
                        if (late()) { return; }
                        if (! result.ok || ! result.body.request_id) { failed(reason(result, words.ai_failed)); return; }
                        var tries = 0;
                        var poll = function () {
                            if (late()) { return; }
                            ask(boot.urls.ai + '/' + result.body.request_id).then(function (answer) {
                                if (late()) { return; }
                                tries++;
                                if (answer.body.status === 'completed' && answer.body.text) {
                                    self.cap.text = answer.body.text;
                                    self.cap.long = answer.body.text.split('\n').length > 8;
                                    self.ai.state = 'done';
                                } else if (answer.body.status === 'processing' && tries < 40) {
                                    setTimeout(poll, 3000);
                                } else {
                                    failed();
                                }
                            }).catch(function () { failed(); });
                        };
                        setTimeout(poll, 1500);
                    }).catch(function () { failed(); });
                },
                toggle: function (row) {
                    var closing = this.open === row;
                    this.open = closing ? '' : row;
                    // The post shows what is being worked on: the caption while its settings are
                    // open, and the image again when they close or another row opens.
                    this.fold = this.open !== 'caption';
                    if (this.open) {
                        this.$nextTick(function () {
                            var pane = document.getElementById('graphic-pane-' + row);
                            var head = pane && pane.previousElementSibling;
                            if (head && (pane.getBoundingClientRect().bottom > window.innerHeight - 96 || head.getBoundingClientRect().top < 80)) {
                                head.scrollIntoView({ block: 'start', behavior: 'smooth' });
                            }
                        });
                    }
                },
                // Where the two sides start, for the card's height: a notice above them (the
                // timezone warning, a viewer's line) moves it, and a guess put Download below the fold.
                size: function () {
                    var root = document.querySelector('.gfx');
                    // Read where it stands NOW: once the page has scrolled and the card is held under
                    // the top bar, the room it left above becomes the card's.
                    if (root) { root.style.setProperty('--gfx-top', Math.max(88, Math.round(root.getBoundingClientRect().top)) + 'px'); }
                },
                // To a group named by the bar: its row is opened, brought into view and given the focus.
                go: function (group) {
                    this.open = group === 'look' ? '' : group;
                    if (this.open) { this.fold = this.open !== 'caption'; }
                    this.$nextTick(function () {
                        var pane = document.getElementById('graphic-pane-' + group);
                        var target = group === 'look' ? document.querySelector('.gfx-tile') : (pane && pane.previousElementSibling);
                        if (target) { target.scrollIntoView({ block: 'center', behavior: 'smooth' }); target.focus({ preventScroll: true }); }
                    });
                },
                insert: function (field, text) {
                    var el = document.getElementById(field);
                    var value = this.s[field] || '';
                    var start = el && el.selectionStart != null ? el.selectionStart : value.length;
                    var end = el && el.selectionEnd != null ? el.selectionEnd : value.length;
                    this.s[field] = value.slice(0, start) + text + value.slice(end);
                    this.$nextTick(function () { if (el) { el.focus(); el.setSelectionRange(start + text.length, start + text.length); } });
                },
                day_: function (index) {
                    var at = this.s.send_days.indexOf(index);
                    at === -1 ? this.s.send_days.push(index) : this.s.send_days.splice(at, 1);
                },
                payload: function () {
                    var s = this.s;
                    var out = {
                        layout: s.layout, image_size: s.image_size, max_per_row: s.max_per_row ? parseInt(s.max_per_row, 10) : null,
                        event_count: s.event_count ? parseInt(s.event_count, 10) : null, max_per_schedule: s.max_per_schedule ? parseInt(s.max_per_schedule, 10) : null,
                        exclude_recurring: s.exclude_recurring, events_off: s.events_off, date_position: s.date_position || null, date_style: s.date_style || null, date_color: s.date_color || null, qr_codes: s.qr_codes, border: s.border || null, overlay_text: s.overlay_text, number_events: s.number_events,
                        profile_image: s.profile_image, header_hidden: s.header_hidden, header_text: s.header_text, footer_text: s.footer_text, text_template: s.text_template, text_show_all: s.text_show_all,
                        force_english: s.force_english, url_include_https: s.url_include_https, url_include_id: s.url_include_id,
                    };
                    // Sent only where it was changed here: a page opened before the header was built
                    // would take it, and its pictures, away with any other save.
                    if (JSON.stringify(s.header_design) !== JSON.stringify(this.saved.header_design)) { out.header_design = s.header_design; }
                    // Only what this plan shows is sent: a part that is locked keeps what it holds.
                    if (this.enterprise) {
                        out.ai_prompt = s.ai_prompt;
                        out.enabled = s.enabled;
                        out.frequency = s.frequency;
                        var week = s.send_days.slice().sort();
                        out.send_days = week;
                        // As the page has always sent it: the month's day, or the week's first day.
                        out.send_day = s.frequency === 'monthly' ? s.send_day : (s.frequency === 'weekly' && week.length ? week[0] : 1);
                        out.send_hour = s.send_hour;
                        out.recipient_emails = s.recipient_emails;
                        out.link_enabled = s.link_enabled;
                    }
                    return out;
                },
                save: function () {
                    var self = this;
                    var s = this.s;
                    if (! this.canEdit || this.saveState.busy) { return Promise.resolve(false); }
                    this.asking = false;
                    this.saveState.error = '';
                    this.saveState.fields = {};
                    if (this.enterprise && s.enabled && ! s.recipient_emails.trim()) {
                        this.saveState.fields = { recipient_emails: words.recipients };
                    } else if (this.enterprise && s.enabled && s.frequency === 'weekly' && ! s.send_days.length) {
                        this.saveState.fields = { send_days: words.days };
                    }
                    if (Object.keys(this.saveState.fields).length) {
                        this.saveState.error = this.saveState.fields[Object.keys(this.saveState.fields)[0]];
                        this.go('email');
                        return Promise.resolve(false);
                    }
                    this.saveState.busy = true;
                    // What was sent is what was saved: a change made while the save was on its
                    // way is still unsaved when the answer comes.
                    var sent = clone(this.s);
                    var list = this.listChanged;
                    return ask(boot.urls.save, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(this.payload()) }).then(function (result) {
                        self.saveState.busy = false;
                        if (result.ok && result.body.success) {
                            self.saved = sent;
                            self.linkUrl = result.body.link_url || '';
                            self.linkReady = !! result.body.link_ready;
                            self.saveState.done = true;
                            // "Your list uses this wording now", with the way to see it, stays long enough to be pressed.
                            self.saveState.list = list;
                            setTimeout(function () { self.saveState.done = false; self.saveState.list = false; }, list ? 9000 : 2600);
                            return true;
                        }
                        self.saveState.error = reason(result, words.save_failed);
                        var errors = result.body.errors || {};
                        for (var key in errors) { self.saveState.fields[key.split('.')[0]] = [].concat(errors[key])[0]; }
                        if (self.saveState.fields.recipient_emails || self.saveState.fields.send_days) { self.go('email'); }
                        return false;
                    }).catch(function () {
                        self.saveState.busy = false;
                        self.saveState.error = words.save_failed;
                        return false;
                    });
                },
                reset: function () {
                    this.s = clone(this.saved);
                    this.headerKind = kindOf(this.s, this.header.url);
                    this.asking = false;
                    this.saveState.error = '';
                    this.saveState.fields = {};
                },
                sendTest: function () {
                    var self = this;
                    this.test = { busy: true, message: '', ok: true };
                    var first = this.dirty ? this.save() : Promise.resolve(true);
                    first.then(function (saved) {
                        if (! saved) { self.test = { busy: false, message: self.saveState.error, ok: false }; return; }
                        return ask(boot.urls.test, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' }).then(function (result) {
                            var ok = result.ok && result.body.success;
                            self.test = { busy: false, ok: !! ok, message: ok ? (result.body.message || words.test_sent) : reason(result, words.test_failed) };
                        });
                    }).catch(function () { self.test = { busy: false, message: words.test_failed, ok: false }; });
                },
                upload: function (event) {
                    var self = this;
                    var file = event.target.files[0];
                    if (! file) { return; }
                    var form = new FormData();
                    form.append('header_image', file);
                    this.header.busy = true;
                    this.header.error = '';
                    ask(boot.urls.header, { method: 'POST', body: form }).then(function (result) {
                        self.header.busy = false;
                        event.target.value = '';
                        if (result.ok && result.body.success) { self.header.url = result.body.url; self.saved.header_hidden = false; } else { self.header.error = reason(result, words.save_failed); }
                    }).catch(function () { self.header.busy = false; self.header.error = words.save_failed; });
                },
                removeHeader: function () {
                    var self = this;
                    this.header.asking = false;
                    ask(boot.urls.header, { method: 'DELETE' }).then(function (result) {
                        if (result.ok && result.body.success) { self.header.url = ''; } else { self.header.error = reason(result, words.failed); }
                    }).catch(function () { self.header.error = words.failed; });
                },
                blob: function () {
                    var image = this.$refs.image;
                    return new Promise(function (resolve) {
                        var canvas = document.createElement('canvas');
                        canvas.width = image.naturalWidth;
                        canvas.height = image.naturalHeight;
                        canvas.getContext('2d').drawImage(image, 0, 0);
                        canvas.toBlob(resolve, 'image/png');
                    });
                },
                flash: function (what) {
                    var self = this;
                    this.copied = what;
                    this.note = { text: '', bad: false };
                    setTimeout(function () { if (self.copied === what) { self.copied = ''; } }, 2000);
                },
                fail: function (text) { this.note = { text: text, bad: true }; },
                download: function () {
                    if (this.off) { return; }
                    this.blob().then(function (blob) {
                        var link = document.createElement('a');
                        link.href = URL.createObjectURL(blob);
                        link.download = boot.file;
                        document.body.appendChild(link);
                        link.click();
                        link.remove();
                        setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
                    });
                },
                copyLink: function () {
                    var self = this;
                    var done = function () { self.linkCopied = true; setTimeout(function () { self.linkCopied = false; }, 2000); };
                    // Refused (no permission, or a page not served over https): the address is selected, to be taken by hand.
                    var byHand = function () { if (self.$refs.link) { self.$refs.link.focus(); self.$refs.link.select(); } };
                    try { navigator.clipboard.writeText(this.linkUrl).then(done, byHand); } catch (error) { byHand(); }
                },
                copyImage: function () {
                    var self = this;
                    if (this.off) { return; }
                    try {
                        navigator.clipboard.write([new ClipboardItem({ 'image/png': this.blob() })]).then(function () { self.flash('image'); }, function () { self.fail(words.copy_failed); });
                    } catch (error) {
                        this.fail(words.copy_failed);
                    }
                },
                copyText: function () {
                    var self = this;
                    if (this.cap.state !== 'ready' || this.cap.busy) { return; }
                    var refused = function () {
                        // The words are still there to be taken by hand: selected, and said so beside them.
                        self.cap.note = words.copy_caption_failed;
                        if (self.$refs.caption) { self.$refs.caption.focus(); self.$refs.caption.select(); }
                    };
                    this.cap.note = '';
                    try {
                        navigator.clipboard.writeText(this.cap.text).then(function () { self.flash('text'); }, refused);
                    } catch (error) {
                        refused();
                    }
                },
                enlarge: function () {
                    if (! this.off && window.showLightbox) { window.showLightbox(this.img.src); }
                },
                unfold: function () {
                    this.cap.open = ! this.cap.open;
                    if (this.cap.open && this.$refs.caption) { this.cap.height = this.$refs.caption.scrollHeight + 2; }
                },
                share: function () {
                    var self = this;
                    if (this.off) { return; }
                    this.blob().then(function (blob) {
                        var what = { files: [new File([blob], boot.file, { type: 'image/png' })] };
                        if (self.cap.state === 'ready') { what.text = self.cap.text; }
                        return navigator.share(what);
                    }).then(function () { self.flash('share'); }).catch(function (error) { if (! error || error.name !== 'AbortError') { self.fail(words.share_failed); } });
                },
                toTop: function () {
                    document.querySelector('.gfx-stage').scrollIntoView({ block: 'start', behavior: 'smooth' });
                },
            },
            mounted: function () {
                var self = this;
                // A link that names a row's pane opens that row (the schedule form's Style tab links
                // to the caption's, where the list's wording is switched on).
                var hashRow = (location.hash || '').replace(/^#graphic-pane-/, '');
                if (hashRow && groups[hashRow]) { this.open = hashRow; }
                try {
                    var probe = new File([new Blob(['x'], { type: 'image/png' })], 'x.png', { type: 'image/png' });
                    this.canShare = !! (navigator.canShare && navigator.canShare({ files: [probe] }));
                } catch (error) {
                    this.canShare = false;
                }
                // The small copy in the corner is only for when the picture itself is out of sight.
                if ('IntersectionObserver' in window) {
                    new IntersectionObserver(function (entries) { self.peek = ! entries[0].isIntersecting; }, { threshold: 0.15 }).observe(document.querySelector('.gfx-stage'));
                }
                // Leaving asks only when typed text would be lost (a caption's wording, an address
                // list). A layout tried for one post and not saved is the page working as meant:
                // the bar itself says a download needs no save.
                window.addEventListener('beforeunload', function (event) {
                    if (self.typed && self.canEdit && ! window._skipUnsavedWarning) { event.preventDefault(); event.returnValue = ''; }
                });
                document.addEventListener('focusin', function (event) {
                    if (event.target.closest && event.target.closest('.gfx-controls')) { self._last = event.target; }
                });
                var waiting = false;
                window.addEventListener('scroll', function () {
                    if (waiting) { return; }
                    waiting = true;
                    requestAnimationFrame(function () { waiting = false; self.size(); });
                }, { passive: true });
                // What the page this one replaced kept in the browser: nothing reads it now.
                try {
                    ['graphic_page_tab', 'graphic_settings_tab', 'graphic_settings_open', 'textarea_height_text_template', 'textarea_height_text_template_mobile',
                        'textarea_height_ai_prompt', 'textarea_height_ai_prompt_mobile'].forEach(function (key) { localStorage.removeItem(key); });
                } catch (error) {}
                // Measured once the page is drawn: while it mounts it is still hidden (v-cloak) and
                // has no place on the screen to measure.
                window.addEventListener('resize', this.size);
                window.addEventListener('load', this.size);
                requestAnimationFrame(this.size);
                this.loadImage();
                this.loadText();
            },
        });
        // On the page's own Vue (tools/vite-page-vue.mjs): npm's would look right and lose every change.
        app.component('color-field', ColorField);
        app.component('graphic-posters', GraphicPosters);
        app.component('graphic-header', GraphicHeader);
        app.mount('#graphic-app');
    })();
