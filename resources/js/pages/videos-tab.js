// The Videos tab of a curator schedule (resources/views/role/show-admin-videos.blade.php): one Vue
// app (the global build the view loads) over #videos-app, whose template is the view's markup. Its
// words and addresses are the view's data island, window.VideosTabConfig.
//
// An act is searched when its row comes into view, two at a time, never all at once on load: each
// search costs 100 of the install's 10,000 daily YouTube quota units (the server keeps an answer a
// week). The candidates come in YouTube's order of relevance, each marked with how well its channel
// names the act; only a 'strong' one is chosen in advance, because the most-viewed video for a
// common name was somebody else's. "Search unavailable" (no key, or the day's quota spent) is never
// shown as "no videos found", and no Skip is offered for it: a Skip takes the act off the list until
// it is offered again from Skipped.

const Config = window.VideosTabConfig;
const t = Config.t;
const SEARCHING_AT_ONCE = 2;

function csrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

async function postJson(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
        body: JSON.stringify(body),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.success) {
        throw new Error(data.message || t.errorSaving);
    }
    return data;
}

function mount() {
    const el = document.querySelector('#videos-app[data-vue-root]');
    if (!el || !window.Vue) {
        return;
    }

    window.Vue.createApp({
        data() {
            return {
                t,
                isViewer: Config.isViewer,
                loading: true,
                loadFailed: false,
                searchAvailable: true,
                acts: [],
                skipped: [],
                previewing: null,
                busy: false,
                said: '',
            };
        },
        computed: {
            readyCount() {
                return this.acts.filter((act) => act.chosen).length;
            },
            countText() {
                return t.count.replace(':count', this.acts.length);
            },
            saveAllText() {
                return t.saveAll.replace(':count', this.readyCount);
            },
            skippedHeading() {
                return t.skippedHeading.replace(':count', this.skipped.length);
            },
            unavailableText() {
                return this.searchAvailable ? t.unavailable : t.notSetUp;
            },
        },
        mounted() {
            this.queue = [];
            this.running = 0;
            this.load();
        },
        beforeUnmount() {
            if (this.observer) {
                this.observer.disconnect();
            }
        },
        methods: {
            async load() {
                this.loading = true;
                this.loadFailed = false;
                try {
                    const response = await fetch(Config.urls.list, { headers: { 'Accept': 'application/json' } });
                    if (!response.ok) {
                        throw new Error('list');
                    }
                    const data = await response.json();
                    this.searchAvailable = !!data.search_available;
                    this.acts = (data.acts || []).map((act) => this.fresh(act));
                    this.skipped = data.skipped || [];
                } catch (e) {
                    this.loadFailed = true;
                } finally {
                    this.loading = false;
                }
                this.$nextTick(() => this.watchRows());
            },
            fresh(act) {
                return Object.assign({}, act, {
                    state: this.searchAvailable ? 'waiting' : 'unavailable',
                    message: this.searchAvailable ? '' : t.notSetUp,
                    query: act.name,
                    triedEventName: false,
                    videos: [],
                    chosen: null,
                    suggested: false,
                    expanded: false,
                    saving: false,
                    error: '',
                });
            },
            // Each row asks for its videos when it scrolls into view.
            watchRows() {
                if (this.observer) {
                    this.observer.disconnect();
                }
                if (!this.searchAvailable) {
                    return;
                }
                if (!('IntersectionObserver' in window)) {
                    this.acts.forEach((act) => this.enqueue(act));
                    return;
                }
                this.observer = new IntersectionObserver((entries) => {
                    entries.forEach((entry) => {
                        if (!entry.isIntersecting) {
                            return;
                        }
                        this.observer.unobserve(entry.target);
                        const act = this.acts.find((a) => String(a.id) === entry.target.dataset.actId);
                        if (act && act.state === 'waiting') {
                            this.enqueue(act);
                        }
                    });
                }, { rootMargin: '200px 0px' });
                document.querySelectorAll('#videos-app [data-act-id]').forEach((row) => this.observer.observe(row));
            },
            enqueue(act) {
                this.queue.push(act);
                this.next();
            },
            next() {
                while (this.running < SEARCHING_AT_ONCE && this.queue.length) {
                    const act = this.queue.shift();
                    this.running++;
                    this.search(act).finally(() => {
                        this.running--;
                        this.next();
                    });
                }
            },
            async search(act) {
                const query = (act.query || '').trim() || act.name;
                act.state = 'searching';
                act.error = '';
                try {
                    const params = new URLSearchParams({ q: query, name: act.name });
                    const response = await fetch(Config.urls.search + '?' + params.toString(), { headers: { 'Accept': 'application/json' } });
                    const data = await response.json().catch(() => ({}));
                    if (response.ok && data.success && !(data.videos || []).length && this.retryWithEventName(act, query)) {
                        return this.search(act);
                    }
                    if (response.ok && data.success) {
                        act.videos = data.videos || [];
                        act.chosen = act.videos.find((video) => video.match === 'strong') || null;
                        act.suggested = !!act.chosen;
                        act.expanded = !!act.chosen && act.videos.indexOf(act.chosen) > 2;
                        act.state = 'done';
                    } else if (data.status === 'unavailable') {
                        act.state = 'unavailable';
                        act.message = data.message || t.unavailable;
                    } else {
                        act.state = 'failed';
                        act.message = data.message || t.searchFailed;
                    }
                } catch (e) {
                    act.state = 'failed';
                    act.message = t.searchFailed;
                }
            },
            // Nothing for the act's own name (a list of the players' names, a misspelling): try the
            // event's title once, without its trailing colon or dash, which usually names the act.
            retryWithEventName(act, query) {
                const title = (act.event_name || '').replace(/[\s:\-–]+$/u, '').trim();
                if (act.triedEventName || !title || query !== act.name || title === act.name) {
                    return false;
                }
                act.triedEventName = true;
                act.query = title;
                return true;
            },
            shownVideos(act) {
                return act.expanded ? act.videos : act.videos.slice(0, 3);
            },
            isChosen(act, video) {
                return !!act.chosen && act.chosen.id === video.id;
            },
            choose(act, video) {
                if (this.isViewer) {
                    return;
                }
                act.chosen = this.isChosen(act, video) ? null : video;
            },
            initial(name) {
                return (name || '?').trim().charAt(0).toUpperCase();
            },
            formatViews(num) {
                if (!num) {
                    return '';
                }
                try {
                    return new Intl.NumberFormat(document.documentElement.lang || undefined, { notation: 'compact' }).format(num);
                } catch (e) {
                    return String(num);
                }
            },
            drop(act, sentence) {
                this.acts = this.acts.filter((a) => a.id !== act.id);
                this.said = sentence.replace(':name', act.name);
            },
            async save(act) {
                if (!act.chosen || act.saving) {
                    return false;
                }
                act.saving = true;
                act.error = '';
                try {
                    await postJson(Config.urls.save, { role_id: act.id, videos: [{ url: act.chosen.url, title: act.chosen.title }] });
                    this.drop(act, t.saved);
                    return true;
                } catch (e) {
                    act.error = e.message || t.errorSaving;
                    return false;
                } finally {
                    act.saving = false;
                }
            },
            async saveAll() {
                this.busy = true;
                try {
                    for (const act of this.acts.filter((a) => a.chosen)) {
                        await this.save(act);
                    }
                } finally {
                    this.busy = false;
                }
            },
            async skip(act) {
                if (act.saving) {
                    return;
                }
                act.saving = true;
                act.error = '';
                try {
                    await postJson(Config.urls.save, { role_id: act.id, videos: [] });
                    this.drop(act, t.skipped);
                    this.skipped.push({ id: act.id, name: act.name, profile_image_url: act.profile_image_url, event_name: act.event_name, event_date: act.event_date, event_url: act.event_url });
                } catch (e) {
                    act.error = e.message || t.errorSaving;
                } finally {
                    act.saving = false;
                }
            },
            async restore(act) {
                try {
                    await postJson(Config.urls.restore, { role_id: act.id });
                    this.skipped = this.skipped.filter((a) => a.id !== act.id);
                    const row = this.fresh(act);
                    this.acts.push(row);
                    this.said = t.restored.replace(':name', act.name);
                    if (this.searchAvailable) {
                        this.enqueue(this.acts[this.acts.length - 1]);
                    }
                } catch (e) {
                    this.said = e.message || t.errorSaving;
                }
            },
        },
    }).mount('#videos-app[data-vue-root]');
}

mount();
