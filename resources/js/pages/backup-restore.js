// The settings page's backup tool (resources/views/profile/partials/backup-restore-form.blade.php:
// export schedules to a file, import one back), moved out of the page's inline <script> into the Vite
// build (lane I, the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim
// relocation). One Vue app (the global build, which the partial loads) over #backup-app.
//
// What the server wrote into the old inline code (the account's schedules, a running export or
// import, six addresses and nine sentences) is ONE nonce'd data island printed where the script
// was, window.BackupRestoreConfig, read where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed and registers its DOMContentLoaded
// listener, still before the event. But the settings page's own listener (profile/edit) is now
// registered AHEAD of it, and that one rewrites the address to the section's (showSection(),
// history.replaceState) before this app mounts. The app opens the row an address names
// (#backup-tab-export, #backup-tab-import: the Help map and the user guide), so the address it was
// opened with is kept by the island's own inline script as the page is parsed (`initialHash`) and
// read here in place of window.location.hash, which the inline script read when it still mounted
// first. Its names were the listener's own.

const BackupRestoreConfig = window.BackupRestoreConfig;

document.addEventListener('DOMContentLoaded', function() {
    if (typeof Vue === 'undefined') return;

    var backupEl = document.getElementById('backup-app');
    if (!backupEl) return;

    var roles = BackupRestoreConfig.roles;

    var initialExportJobId = BackupRestoreConfig.activeExportJobId;
    var initialImportJobId = BackupRestoreConfig.activeImportJobId;

    Vue.createApp({
        data: function() {
            return {
                // Neither row is open until one is pressed, or a job is running in it.
                activeTab: '',
                roles: roles,
                selectedRoleIds: roles.map(function(r) { return r.id; }),
                exportProcessing: false,
                exportJob: null,
                exportPollTimer: null,
                selectedFile: null,
                uploadProcessing: false,
                uploadError: null,
                importPreview: null,
                importFilePath: null,
                selectedImportIndices: [],
                importProcessing: false,
                importJob: null,
                importPollTimer: null,
                exportFailedMessage: BackupRestoreConfig.t.exportFailed,
                importFailedMessage: BackupRestoreConfig.t.importFailed,
                scheduleBaseUrl: BackupRestoreConfig.scheduleBaseUrl,
            };
        },
        mounted: function() {
            // An address can name one of the two rows (the Help map and the user guide do):
            // these rows are this app's own, so the page's row script cannot open them. The
            // address is also followed when it changes with the page already open (a link
            // pressed from another section): read from the event, because the page's own
            // listener has by then replaced the address with the section's.
            var self = this;
            var openNamedRow = function(hash) {
                if (hash === '#backup-tab-export') {
                    self.activeTab = 'export';
                } else if (hash === '#backup-tab-import') {
                    self.activeTab = 'import';
                }
            };
            openNamedRow(BackupRestoreConfig.initialHash);
            window.addEventListener('hashchange', function(event) {
                try {
                    openNamedRow(new URL(event.newURL).hash);
                } catch (e) {}
            });

            if (initialExportJobId) {
                this.activeTab = 'export';
                this.exportProcessing = true;
                this.pollExportStatus(initialExportJobId);
            }

            if (initialImportJobId) {
                this.activeTab = 'import';
                this.importProcessing = true;
                this.pollImportStatus(initialImportJobId);
            }
        },
        computed: {
            // A row says what it is for until a job is running, and then says that.
            exportBusy: function() {
                return !! this.exportJob && (this.exportJob.status === 'pending' || this.exportJob.status === 'processing');
            },
            importBusy: function() {
                return !! this.importJob && (this.importJob.status === 'pending' || this.importJob.status === 'processing');
            },
            importHasErrors: function() {
                if (!this.importJob || !this.importJob.report) return false;
                return this.importJob.report.some(function(s) { return s.error; });
            },
        },
        beforeUnmount: function() {
            if (this.exportPollTimer) clearInterval(this.exportPollTimer);
            if (this.importPollTimer) clearInterval(this.importPollTimer);
        },
        methods: {
            onExportSubmit: function() {
                var self = this;
                self.exportProcessing = true;
                self.exportJob = { status: 'pending' };

                fetch(BackupRestoreConfig.exportUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        role_ids: self.selectedRoleIds,
                        include_images: document.getElementById('include_images').checked,
                    }),
                })
                .then(function(r) {
                    if (!r.ok) return r.json().then(function(d) { throw new Error(d.error || self.exportFailedMessage); });
                    return r.json();
                })
                .then(function(data) {
                    self.pollExportStatus(data.job_id);
                })
                .catch(function(err) {
                    self.exportJob = { status: 'failed', error: err.message };
                    self.exportProcessing = false;
                });
            },
            pollExportStatus: function(jobId) {
                var self = this;
                self.exportPollTimer = setInterval(function() {
                    fetch(BackupRestoreConfig.statusUrl.replace('__JOB__', jobId), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) {
                        if (!r.ok) throw new Error('Request failed');
                        return r.json();
                    })
                    .then(function(data) {
                        self.exportJob = data;
                        if (data.status === 'completed' || data.status === 'failed') {
                            clearInterval(self.exportPollTimer);
                            self.exportProcessing = false;
                        }
                    })
                    .catch(function() {
                        clearInterval(self.exportPollTimer);
                        self.exportProcessing = false;
                        self.exportJob = { status: 'failed', error: self.exportFailedMessage };
                    });
                }, 2000);
            },
            onFileSelected: function(e) {
                this.selectedFile = e.target.files[0] || null;
                this.uploadError = null;
            },
            uploadFile: function() {
                if (!this.selectedFile) return;

                var self = this;
                self.uploadProcessing = true;
                self.uploadError = null;

                var formData = new FormData();
                formData.append('file', self.selectedFile);

                fetch(BackupRestoreConfig.uploadUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: formData,
                })
                .then(function(r) {
                    if (!r.ok) return r.json().then(function(d) { throw new Error(d.error || 'Upload failed'); });
                    return r.json();
                })
                .then(function(data) {
                    self.importPreview = data.preview;
                    self.importFilePath = data.file_path;
                    self.selectedImportIndices = data.preview.map(function(_, i) { return i; });
                    self.uploadProcessing = false;
                })
                .catch(function(err) {
                    self.uploadError = err.message;
                    self.uploadProcessing = false;
                });
            },
            startImport: function() {
                var self = this;
                self.importProcessing = true;
                self.importJob = { status: 'pending' };

                fetch(BackupRestoreConfig.confirmUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        file_path: self.importFilePath,
                        selected_indices: self.selectedImportIndices,
                    }),
                })
                .then(function(r) {
                    if (!r.ok) return r.json().then(function(d) { throw new Error(d.error || 'Import failed'); });
                    return r.json();
                })
                .then(function(data) {
                    self.importPreview = null;
                    self.pollImportStatus(data.job_id);
                })
                .catch(function(err) {
                    self.importPreview = null;
                    self.uploadError = err.message;
                    self.importProcessing = false;
                });
            },
            cancelImport: function() {
                if (this.importFilePath) {
                    fetch(BackupRestoreConfig.cancelUploadUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ file_path: this.importFilePath }),
                    });
                }
                this.importPreview = null;
                this.importFilePath = null;
                this.selectedImportIndices = [];
                this.selectedFile = null;
                if (this.$refs.fileInput) this.$refs.fileInput.value = '';
            },
            cancelJob: function(type) {
                var self = this;
                var job = type === 'export' ? self.exportJob : self.importJob;
                if (!job) return;

                fetch(BackupRestoreConfig.cancelUrl.replace('__JOB__', job.id), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                })
                .then(function(r) {
                    if (!r.ok) return r.json().then(function(d) { throw new Error(d.error || 'Cancel failed'); });
                    return r.json();
                })
                .then(function() {
                    if (type === 'export') {
                        if (self.exportPollTimer) clearInterval(self.exportPollTimer);
                        self.exportJob = null;
                        self.exportProcessing = false;
                    } else {
                        if (self.importPollTimer) clearInterval(self.importPollTimer);
                        self.importJob = null;
                        self.importProcessing = false;
                    }
                })
                .catch(function(err) {
                    if (type === 'export') {
                        self.exportJob = { status: 'failed', error: err.message };
                        self.exportProcessing = false;
                    } else {
                        self.importJob = { status: 'failed', error: err.message };
                        self.importProcessing = false;
                    }
                });
            },
            formatEntityName: function(key) {
                var names = {
                    schedules: BackupRestoreConfig.t.entities.schedules,
                    sub_schedules: BackupRestoreConfig.t.entities.sub_schedules,
                    events: BackupRestoreConfig.t.entities.events,
                    tickets: BackupRestoreConfig.t.entities.tickets,
                    sales: BackupRestoreConfig.t.entities.sales,
                    promo_codes: BackupRestoreConfig.t.entities.promo_codes,
                    newsletters: BackupRestoreConfig.t.entities.newsletters,
                };
                return names[key] || key;
            },
            pollImportStatus: function(jobId) {
                var self = this;
                self.importPollTimer = setInterval(function() {
                    fetch(BackupRestoreConfig.statusUrl.replace('__JOB__', jobId), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) {
                        if (!r.ok) throw new Error('Request failed');
                        return r.json();
                    })
                    .then(function(data) {
                        self.importJob = data;
                        if (data.status === 'completed' || data.status === 'failed') {
                            clearInterval(self.importPollTimer);
                            self.importProcessing = false;
                        }
                    })
                    .catch(function() {
                        clearInterval(self.importPollTimer);
                        self.importProcessing = false;
                        self.importJob = { status: 'failed', error: self.importFailedMessage };
                    });
                }, 2000);
            },
        },
    }).mount('#backup-app');
});
