// The translation manager's script (/admin/translations, resources/views/admin/translations/index.blade.php),
// moved out of the page's inline <script> into the Vite build (lane I, the inline script budget: the
// stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation). One Vue app (the global build,
// which the page still loads) over #translations-app.
//
// What the server wrote into the old inline code (the words, the languages and files, the six
// addresses, whether this is the nexus, the auto-share switch and the waiting suggestions) is ONE
// nonce'd data island the page prints where the script was, window.AdminTranslationsConfig, read
// where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script (the Vue
// loader among them) and before those two. It only registers its DOMContentLoaded listener, still
// before the event; the only listeners now registered ahead of it are the inline ones the layout
// prints after the page, which touch nothing it draws. Its names were the listener's own.

const AdminTranslationsConfig = window.AdminTranslationsConfig;

        document.addEventListener('DOMContentLoaded', function () {
            var MSG = AdminTranslationsConfig.msg;
            var LOCALES = AdminTranslationsConfig.locales;
            var GROUPS = AdminTranslationsConfig.groups;
            var URLS = {
                data: AdminTranslationsConfig.urls.data,
                save: AdminTranslationsConfig.urls.save,
                revert: AdminTranslationsConfig.urls.revert,
                unshared: AdminTranslationsConfig.urls.unshared,
                share: AdminTranslationsConfig.urls.share,
                autoShare: AdminTranslationsConfig.urls.autoShare,
            };
            var IS_NEXUS = AdminTranslationsConfig.isNexus;
            var CSRF = document.querySelector('meta[name="csrf-token"]').content;

            function postJson(url, body) {
                return fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                    body: JSON.stringify(body || {}),
                }).then(function (r) {
                    if (!r.ok) throw r;
                    return r.json();
                });
            }

            Vue.createApp({
                data() {
                    return {
                        msg: MSG,
                        locales: LOCALES,
                        groups: GROUPS,
                        isNexus: IS_NEXUS,
                        isDemo: false,
                        locale: 'en',
                        group: 'messages',
                        prevLocale: 'en',
                        prevGroup: 'messages',
                        rows: [],
                        drafts: {},
                        warnings: {},
                        searchQuery: '',
                        activeQuery: '',
                        searchTimer: null,
                        statusFilter: 'all',
                        page: 1,
                        perPage: 50,
                        loading: true,
                        loadError: false,
                        saving: false,
                        saveError: false,
                        autoShare: AdminTranslationsConfig.autoShare,
                        unsharedCount: 0,
                        pendingSuggestions: AdminTranslationsConfig.pendingSuggestions,
                        lastSavedCount: 0,
                        lastSavedHashes: [],
                        promptVisible: false,
                        promptDismissed: sessionStorage.getItem('es-tr-share-not-now') === '1',
                        notice: null,
                        noticeTimer: null,
                        showShareModal: false,
                        shareRows: [],
                        shareLoading: false,
                        sharing: false,
                        shareError: false,
                        copiedPhp: false,
                    };
                },
                computed: {
                    filteredRows() {
                        var self = this;
                        var list = this.rows;
                        if (this.statusFilter === 'customized') {
                            list = list.filter(function (r) { return r.override !== null || self.isDirtyKey(r.key); });
                        } else if (this.statusFilter === 'missing') {
                            list = list.filter(function (r) { return self.isMissing(r); });
                        }
                        if (this.activeQuery) {
                            var q = this.activeQuery;
                            list = list.filter(function (r) {
                                if (r._search.indexOf(q) !== -1) return true;
                                var current = self.drafts[r.key] !== undefined ? self.drafts[r.key] : (r.override || '');
                                return current.toLowerCase().indexOf(q) !== -1;
                            });
                        }
                        return list;
                    },
                    pagedRows() {
                        return this.filteredRows.slice((this.page - 1) * this.perPage, this.page * this.perPage);
                    },
                    totalPages() {
                        return Math.max(1, Math.ceil(this.filteredRows.length / this.perPage));
                    },
                    showingText() {
                        return this.msg.showingXOfY
                            .replace(':shown', this.pagedRows.length)
                            .replace(':total', this.filteredRows.length);
                    },
                    customizedCount() {
                        var self = this;
                        return this.rows.filter(function (r) { return r.override !== null || self.isDirtyKey(r.key); }).length;
                    },
                    missingCount() {
                        var self = this;
                        return this.rows.filter(function (r) { return self.isMissing(r); }).length;
                    },
                    hasOverrides() {
                        return this.rows.some(function (r) { return r.override !== null; });
                    },
                    unsavedCount() {
                        var self = this;
                        return Object.keys(this.drafts).filter(function (key) { return self.isDirtyKey(key); }).length;
                    },
                    checkedShareCount() {
                        return this.shareRows.filter(function (r) { return r.checked; }).length;
                    },
                    dockState() {
                        if (this.unsavedCount > 0) return 'save';
                        if (this.promptVisible) return 'prompt';
                        if (this.notice) return 'notice';
                        return null;
                    },
                    dockVisible() {
                        return this.dockState !== null;
                    },
                },
                watch: {
                    searchQuery(value) {
                        var self = this;
                        clearTimeout(this.searchTimer);
                        this.searchTimer = setTimeout(function () {
                            self.activeQuery = value.toLowerCase();
                            self.page = 1;
                        }, 150);
                    },
                    statusFilter() {
                        this.page = 1;
                    },
                    filteredRows(rows) {
                        if (this.page > this.totalPages) this.page = this.totalPages;
                    },
                },
                mounted() {
                    var self = this;
                    this.loadData();
                    window.addEventListener('beforeunload', function (e) {
                        if (self.unsavedCount > 0) {
                            e.preventDefault();
                            e.returnValue = '';
                        }
                    });
                    document.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape' && self.showShareModal) self.closeShareModal();
                    });
                },
                methods: {
                    loadData() {
                        var self = this;
                        this.loading = true;
                        this.loadError = false;
                        fetch(URLS.data + '?locale=' + encodeURIComponent(this.locale) + '&group=' + encodeURIComponent(this.group), {
                            headers: { 'Accept': 'application/json' },
                        })
                            .then(function (r) { if (!r.ok) throw r; return r.json(); })
                            .then(function (data) {
                                self.rows = Object.freeze(data.rows.map(function (r) {
                                    r._search = (r.key + '\n' + (r.en || '') + '\n' + (r.shipped || '')).toLowerCase();
                                    return Object.freeze(r);
                                }));
                                self.drafts = {};
                                self.warnings = {};
                                self.page = 1;
                                self.searchQuery = '';
                                self.activeQuery = '';
                                self.autoShare = data.autoShare;
                                self.unsharedCount = data.unsharedCount;
                                self.isDemo = data.isDemo;
                                if (data.pendingSuggestions !== null) self.pendingSuggestions = data.pendingSuggestions;
                                self.prevLocale = self.locale;
                                self.prevGroup = self.group;
                                self.loading = false;
                            })
                            .catch(function () {
                                self.loading = false;
                                self.loadError = true;
                            });
                    },
                    onScopeChange() {
                        if (this.unsavedCount > 0 && !confirm(this.msg.unsavedConfirm)) {
                            this.locale = this.prevLocale;
                            this.group = this.prevGroup;
                            return;
                        }
                        this.loadData();
                    },
                    savedValueOf(key) {
                        var row = this.rows.find(function (r) { return r.key === key; });
                        return row && row.override !== null ? row.override : '';
                    },
                    isDirtyKey(key) {
                        return this.drafts[key] !== undefined && this.drafts[key] !== this.savedValueOf(key);
                    },
                    draftValue(row) {
                        return this.drafts[row.key] !== undefined ? this.drafts[row.key] : (row.override !== null ? row.override : '');
                    },
                    setDraft(key, value) {
                        this.drafts[key] = value;
                        if (this.warnings[key]) delete this.warnings[key];
                    },
                    isUnsaved(row) {
                        return this.isDirtyKey(row.key);
                    },
                    isMissing(row) {
                        return this.locale !== 'en' && !row.shipped;
                    },
                    rowsFor(row) {
                        var value = this.draftValue(row) || row.shipped || row.en || '';
                        // A line holds about 30 letters; the shipped text in an empty box is read too.
                        return Math.min(8, value.split('\n').reduce((lines, line) => lines + Math.max(1, Math.ceil(line.length / 30)), 0));
                    },
                    warningText(key) {
                        var warning = this.warnings[key];
                        if (!warning) return '';
                        var parts = [];
                        if (warning.placeholders && warning.placeholders.length) {
                            parts.push(this.msg.placeholderWarning.replace(':tokens', warning.placeholders.join(', ')));
                        }
                        if (warning.plural) {
                            parts.push(this.msg.pluralWarning);
                        }
                        return parts.join(' ');
                    },
                    rebuildRows(applied) {
                        // Mirror the server's self-cleaning rule: empty or
                        // shipped-equal values remove the override.
                        this.rows = Object.freeze(this.rows.map(function (r) {
                            if (applied[r.key] === undefined) return r;
                            var value = applied[r.key];
                            var next = Object.assign({}, r, {
                                override: (value === '' || value === r.shipped) ? null : value,
                                shared_at: null,
                            });
                            next._search = (next.key + '\n' + (next.en || '') + '\n' + (next.shipped || '')).toLowerCase();
                            return Object.freeze(next);
                        }));
                    },
                    save() {
                        var self = this;
                        if (this.saving || this.unsavedCount === 0) return;
                        var values = {};
                        Object.keys(this.drafts).forEach(function (key) {
                            if (self.isDirtyKey(key)) values[key] = self.drafts[key];
                        });
                        this.saving = true;
                        this.saveError = false;
                        postJson(URLS.save, { locale: this.locale, group: this.group, values: values })
                            .then(function (data) {
                                self.saving = false;
                                self.rebuildRows(values);
                                Object.keys(values).forEach(function (key) { delete self.drafts[key]; });
                                self.warnings = data.warnings || {};
                                self.unsharedCount = data.unsharedCount;
                                self.lastSavedCount = data.saved + data.removed;
                                self.lastSavedHashes = data.savedHashes || [];
                                self.afterSave(data);
                            })
                            .catch(function () {
                                self.saving = false;
                                self.saveError = true;
                            });
                    },
                    afterSave(data) {
                        if (this.isNexus || data.saved === 0) {
                            this.showNotice(this.msg.savedNChanges.replace(':count', this.lastSavedCount));
                        } else if (this.autoShare) {
                            this.showNotice(this.msg.savedAndShared.replace(':count', this.lastSavedCount));
                            this.unsharedCount = 0;
                        } else if (!this.promptDismissed) {
                            this.promptVisible = true;
                        } else {
                            this.showNotice(this.msg.savedNChanges.replace(':count', this.lastSavedCount));
                        }
                    },
                    revertRow(row) {
                        var self = this;
                        if (!confirm(this.msg.revertConfirm)) return;
                        postJson(URLS.revert, { locale: this.locale, group: this.group, keys: [row.key] })
                            .then(function () {
                                self.rebuildRows(Object.fromEntries([[row.key, '']]));
                                delete self.drafts[row.key];
                                delete self.warnings[row.key];
                            })
                            .catch(function () {
                                self.showNotice(self.msg.saveFailed, 'error');
                            });
                    },
                    showNotice(text, tone, retry) {
                        var self = this;
                        this.promptVisible = false;
                        this.notice = { text: text, tone: tone || 'success', retry: retry || null };
                        clearTimeout(this.noticeTimer);
                        if (!retry) {
                            this.noticeTimer = setTimeout(function () { self.notice = null; }, 5000);
                        }
                    },
                    retryNotice() {
                        var retry = this.notice && this.notice.retry;
                        this.notice = null;
                        if (retry) retry();
                    },
                    shareRequest(hashes) {
                        var body = hashes && hashes.length ? { hashes: hashes } : {};
                        return postJson(URLS.share, body);
                    },
                    shareNow() {
                        var self = this;
                        var hashes = this.lastSavedHashes;
                        this.promptVisible = false;
                        this.shareRequest(hashes)
                            .then(function (data) { self.handleShareResult(data); })
                            .catch(function () {
                                self.showNotice(self.msg.shareUnreachable, 'error', function () { self.shareNow(); });
                            });
                    },
                    alwaysShare() {
                        var self = this;
                        this.promptVisible = false;
                        postJson(URLS.autoShare, { enabled: true })
                            .then(function () {
                                self.autoShare = true;
                                return self.shareRequest(null);
                            })
                            .then(function (data) { self.handleShareResult(data); })
                            .catch(function () {
                                self.showNotice(self.msg.shareUnreachable, 'error', function () { self.alwaysShare(); });
                            });
                    },
                    notNow() {
                        sessionStorage.setItem('es-tr-share-not-now', '1');
                        this.promptDismissed = true;
                        this.promptVisible = false;
                        this.showNotice(this.msg.savedNChanges.replace(':count', this.lastSavedCount));
                    },
                    handleShareResult(data) {
                        this.unsharedCount = data.remaining;
                        if (data.failed) {
                            var self = this;
                            this.showNotice(this.msg.shareUnreachable, 'error', function () { self.shareNow(); });
                        } else {
                            this.showNotice(this.msg.sharedThankYou.replace(':count', data.shared));
                        }
                    },
                    openShareModal() {
                        var self = this;
                        this.showShareModal = true;
                        this.shareError = false;
                        this.shareLoading = true;
                        this.shareRows = [];
                        fetch(URLS.unshared, { headers: { 'Accept': 'application/json' } })
                            .then(function (r) { if (!r.ok) throw r; return r.json(); })
                            .then(function (data) {
                                self.shareRows = data.rows.map(function (r) {
                                    r.checked = true;
                                    return r;
                                });
                                self.shareLoading = false;
                                self.$nextTick(function () {
                                    if (self.$refs.shareModalClose) self.$refs.shareModalClose.focus();
                                });
                            })
                            .catch(function () {
                                self.shareLoading = false;
                                self.shareError = true;
                            });
                    },
                    closeShareModal() {
                        this.showShareModal = false;
                        this.shareError = false;
                    },
                    shareSelected() {
                        var self = this;
                        var hashes = this.shareRows.filter(function (r) { return r.checked; }).map(function (r) { return r.hash; });
                        if (!hashes.length || this.sharing) return;
                        this.sharing = true;
                        this.shareError = false;
                        this.shareRequest(hashes)
                            .then(function (data) {
                                self.sharing = false;
                                // Keep the count in sync even on a mid-way failure:
                                // already-sent chunks were stamped shared. Retrying
                                // is safe - the server skips ids already shared.
                                self.unsharedCount = data.remaining;
                                if (data.failed) {
                                    self.shareError = true;
                                    return;
                                }
                                self.closeShareModal();
                                self.handleShareResult(data);
                            })
                            .catch(function () {
                                self.sharing = false;
                                self.shareError = true;
                            });
                    },
                    toggleAutoShare() {
                        var self = this;
                        var next = !this.autoShare;
                        this.autoShare = next;
                        postJson(URLS.autoShare, { enabled: next })
                            .catch(function () {
                                self.autoShare = !next;
                                self.showNotice(self.msg.saveFailed, 'error');
                            });
                    },
                    phpEscape(value) {
                        return String(value).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                    },
                    copyAsPhp() {
                        var self = this;
                        var lines = this.rows
                            .filter(function (r) { return r.override !== null; })
                            .map(function (r) { return "    '" + self.phpEscape(r.key) + "' => '" + self.phpEscape(r.override) + "',"; });
                        if (!lines.length || !navigator.clipboard) return;
                        navigator.clipboard.writeText(lines.join('\n')).then(function () {
                            self.copiedPhp = true;
                            setTimeout(function () { self.copiedPhp = false; }, 1500);
                        }).catch(function () {});
                    },
                    clearFilters() {
                        this.searchQuery = '';
                        this.activeQuery = '';
                        this.statusFilter = 'all';
                        this.page = 1;
                    },
                    prevPage() {
                        if (this.page > 1) this.page--;
                    },
                    nextPage() {
                        if (this.page < this.totalPages) this.page++;
                    },
                },
            }).mount('#translations-app');
        });
