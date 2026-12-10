// The suggested translations' review script (/admin/translations/suggestions,
// resources/views/admin/translations/suggestions.blade.php), moved out of the page's inline <script>
// into the Vite build (lane I, the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md
// F1, a verbatim relocation). One Vue app (the global build, which the page still loads) over
// #suggestions-app.
//
// What the server wrote into the old inline code (the words, the languages and files, and the five
// addresses) is ONE nonce'd data island the page prints where the script was,
// window.AdminTranslationSuggestionsConfig, read where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script (the Vue
// loader among them) and before those two. It only registers its DOMContentLoaded listener, still
// before the event; the only listeners now registered ahead of it are the inline ones the layout
// prints after the page, which touch nothing it draws. Its names were the listener's own.

const AdminTranslationSuggestionsConfig = window.AdminTranslationSuggestionsConfig;

        document.addEventListener('DOMContentLoaded', function () {
            var MSG = AdminTranslationSuggestionsConfig.msg;
            var LOCALES = AdminTranslationSuggestionsConfig.locales;
            var GROUPS = AdminTranslationSuggestionsConfig.groups;
            var URLS = {
                data: AdminTranslationSuggestionsConfig.urls.data,
                bulk: AdminTranslationSuggestionsConfig.urls.bulk,
                approve: AdminTranslationSuggestionsConfig.urls.approve,
                reject: AdminTranslationSuggestionsConfig.urls.reject,
                export: AdminTranslationSuggestionsConfig.urls.export,
            };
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
                        statusFilter: 'pending',
                        localeFilter: '',
                        groupFilter: '',
                        searchQuery: '',
                        activeQuery: '',
                        searchTimer: null,
                        groupsList: [],
                        selected: {},
                        editingHash: null,
                        editDraft: '',
                        loading: true,
                        loadError: false,
                        acting: false,
                        page: 1,
                        perPage: 50,
                        copiedPhp: false,
                    };
                },
                computed: {
                    filteredGroups() {
                        if (!this.activeQuery) return this.groupsList;
                        var q = this.activeQuery;
                        return this.groupsList.filter(function (r) { return r._search.indexOf(q) !== -1; });
                    },
                    pagedGroups() {
                        return this.filteredGroups.slice((this.page - 1) * this.perPage, this.page * this.perPage);
                    },
                    totalPages() {
                        return Math.max(1, Math.ceil(this.filteredGroups.length / this.perPage));
                    },
                    showingText() {
                        return this.msg.showingXOfY
                            .replace(':shown', this.pagedGroups.length)
                            .replace(':total', this.filteredGroups.length);
                    },
                    selectedHashes() {
                        var selected = this.selected;
                        return Object.keys(selected).filter(function (hash) { return selected[hash]; });
                    },
                    selectedCount() {
                        return this.selectedHashes.length;
                    },
                    selectablePending() {
                        return this.filteredGroups.filter(function (r) { return r.status === 'pending'; });
                    },
                    allVisibleSelected() {
                        var selected = this.selected;
                        return this.selectablePending.length > 0
                            && this.selectablePending.every(function (r) { return selected[r.hash]; });
                    },
                    canCopyApproved() {
                        // A lang file is per (locale, file), so both must be chosen
                        // to produce paste-ready lines for a single file.
                        return this.statusFilter === 'approved' && this.localeFilter !== '' && this.groupFilter !== '' && this.filteredGroups.length > 0;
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
                    selectedCount() {
                        this.syncIndeterminate();
                    },
                    // allVisibleSelected can change without selectedCount changing
                    // (e.g. broadening the search reveals more pending rows).
                    allVisibleSelected() {
                        this.syncIndeterminate();
                    },
                    filteredGroups() {
                        if (this.page > this.totalPages) this.page = this.totalPages;
                    },
                },
                mounted() {
                    this.loadData();
                },
                methods: {
                    loadData() {
                        var self = this;
                        this.loading = true;
                        this.loadError = false;
                        var params = new URLSearchParams();
                        if (this.statusFilter) params.set('status', this.statusFilter);
                        if (this.localeFilter) params.set('locale', this.localeFilter);
                        if (this.groupFilter) params.set('group', this.groupFilter);
                        fetch(URLS.data + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
                            .then(function (r) { if (!r.ok) throw r; return r.json(); })
                            .then(function (data) {
                                self.groupsList = Object.freeze(data.rows.map(function (r) {
                                    r._search = (r.key + '\n' + (r.suggested || '') + '\n' + (r.nexus_shipped || '') + '\n' + (r.shipped || '')).toLowerCase();
                                    return Object.freeze(r);
                                }));
                                self.selected = {};
                                self.editingHash = null;
                                self.page = 1;
                                self.loading = false;
                            })
                            .catch(function () {
                                self.loading = false;
                                self.loadError = true;
                            });
                    },
                    statusLabel(status) {
                        if (status === 'pending') return this.msg.pending;
                        if (status === 'approved') return this.msg.approved;
                        return this.msg.rejected;
                    },
                    hasQualityWarning(row) {
                        var quality = row.warnings.quality;
                        return quality && ((quality.placeholders && quality.placeholders.length) || quality.plural);
                    },
                    qualityWarningLabel(row) {
                        var quality = row.warnings.quality;
                        if (quality.placeholders && quality.placeholders.length) return quality.placeholders.join(', ');
                        return '| |';
                    },
                    qualityWarningText(row) {
                        var quality = row.warnings.quality;
                        var parts = [];
                        if (quality.placeholders && quality.placeholders.length) {
                            parts.push(this.msg.placeholderWarning.replace(':tokens', quality.placeholders.join(', ')));
                        }
                        if (quality.plural) {
                            parts.push(this.msg.pluralWarning);
                        }
                        return parts.join(' ');
                    },
                    isOutdated(row) {
                        return row.shipped !== null && row.nexus_shipped !== null && row.shipped !== row.nexus_shipped;
                    },
                    startEdit(row) {
                        var self = this;
                        this.editingHash = row.hash;
                        this.editDraft = row.suggested;
                        this.$nextTick(function () {
                            var area = self.$refs.editArea;
                            var el = Array.isArray(area) ? area[0] : area;
                            if (el) el.focus();
                        });
                    },
                    cancelEdit() {
                        this.editingHash = null;
                        this.editDraft = '';
                    },
                    applyLocalStatus(hashes, status) {
                        // When a status filter is active, reviewed rows leave the
                        // list; otherwise they stay with their new status.
                        var set = {};
                        hashes.forEach(function (hash) { set[hash] = true; });
                        if (this.statusFilter !== 'all') {
                            this.groupsList = Object.freeze(this.groupsList.filter(function (r) { return !set[r.hash]; }));
                        } else {
                            this.groupsList = Object.freeze(this.groupsList.map(function (r) {
                                return set[r.hash] ? Object.freeze(Object.assign({}, r, { status: status })) : r;
                            }));
                        }
                        var selected = this.selected;
                        hashes.forEach(function (hash) { delete selected[hash]; });
                    },
                    approveRow(row, editedValue) {
                        var self = this;
                        if (this.acting) return;
                        this.acting = true;
                        var body = editedValue !== undefined && editedValue !== row.suggested ? { value: editedValue } : {};
                        postJson(URLS.approve.replace('__HASH__', row.hash), body)
                            .then(function () {
                                self.acting = false;
                                self.cancelEdit();
                                self.applyLocalStatus([row.hash], 'approved');
                            })
                            .catch(function () {
                                self.acting = false;
                                alert(self.msg.actionFailed);
                            });
                    },
                    rejectRow(row) {
                        var self = this;
                        if (this.acting) return;
                        if (!confirm(this.msg.rejectConfirm.replace(':count', 1))) return;
                        this.acting = true;
                        postJson(URLS.reject.replace('__HASH__', row.hash), {})
                            .then(function () {
                                self.acting = false;
                                self.applyLocalStatus([row.hash], 'rejected');
                            })
                            .catch(function () {
                                self.acting = false;
                                alert(self.msg.actionFailed);
                            });
                    },
                    bulkReview(action) {
                        var self = this;
                        var hashes = this.selectedHashes;
                        if (!hashes.length || this.acting) return;
                        var confirmText = action === 'approve' ? this.msg.approveConfirm : this.msg.rejectConfirm;
                        if (!confirm(confirmText.replace(':count', hashes.length))) return;

                        // The server caps each request at 100, so process the full
                        // selection in sequential batches rather than silently dropping.
                        var batches = [];
                        for (var i = 0; i < hashes.length; i += 100) {
                            batches.push(hashes.slice(i, i + 100));
                        }
                        var status = action === 'approve' ? 'approved' : 'rejected';
                        this.acting = true;

                        var runBatch = function (index) {
                            if (index >= batches.length) {
                                self.acting = false;
                                return;
                            }
                            postJson(URLS.bulk, { action: action, hashes: batches[index] })
                                .then(function () {
                                    self.applyLocalStatus(batches[index], status);
                                    runBatch(index + 1);
                                })
                                .catch(function () {
                                    self.acting = false;
                                    alert(self.msg.actionFailed);
                                });
                        };
                        runBatch(0);
                    },
                    syncIndeterminate() {
                        var self = this;
                        this.$nextTick(function () {
                            if (self.$refs.selectAll) {
                                self.$refs.selectAll.indeterminate = self.selectedCount > 0 && !self.allVisibleSelected;
                            }
                        });
                    },
                    toggleSelectAll() {
                        var next = !this.allVisibleSelected;
                        var selected = this.selected;
                        this.selectablePending.forEach(function (r) {
                            if (next) {
                                selected[r.hash] = true;
                            } else {
                                delete selected[r.hash];
                            }
                        });
                    },
                    copyApprovedAsPhp() {
                        var self = this;
                        if (!this.canCopyApproved || !navigator.clipboard) return;
                        // Use the server endpoint: it scopes to the selected file,
                        // exports the live override value, and omits reverted keys -
                        // avoiding the group-mixing and stale-value pitfalls of
                        // rebuilding the lines client-side.
                        var url = URLS.export + '?locale=' + encodeURIComponent(this.localeFilter) + '&group=' + encodeURIComponent(this.groupFilter);
                        // r.redirected, not just r.ok: this asks for text/plain, so expectsJson()
                        // is false and a lapsed admin re-auth window answers with a 302 to the
                        // confirm-password page. fetch follows it and hands back a 200 full of
                        // HTML, which .blob() happily accepts - so without this guard the login
                        // page lands in the clipboard under a green "Copied", and gets pasted
                        // into a lang file. Adding X-Requested-With would NOT help: Accept is
                        // text/plain, so acceptsAnyContentType() and wantsJson() are both false.
                        var fetched = fetch(url, { headers: { 'Accept': 'text/plain' } })
                            .then(function (r) { if (!r.ok || r.redirected) throw r; return r.blob(); });
                        // Pass the fetch promise INTO the clipboard write (ClipboardItem
                        // deferred promise) so the write stays tied to the click gesture -
                        // a plain writeText after an awaited fetch is rejected on Safari.
                        var write;
                        if (window.ClipboardItem) {
                            write = navigator.clipboard.write([new ClipboardItem({ 'text/plain': fetched })]);
                        } else {
                            write = fetched.then(function (b) { return b.text(); })
                                .then(function (text) { return navigator.clipboard.writeText(text); });
                        }
                        write.then(function () {
                            self.copiedPhp = true;
                            setTimeout(function () { self.copiedPhp = false; }, 1500);
                        }).catch(function () {
                            // Was an empty catch, which is how a lapsed re-auth window managed to
                            // look like a successful copy. Same alert the other actions use.
                            alert(self.msg.actionFailed);
                        });
                    },
                },
            }).mount('#suggestions-app');
        });
