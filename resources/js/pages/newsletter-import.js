// The newsletter import page's script (resources/views/newsletter/import.blade.php: addresses typed,
// pasted or read from a CSV into a segment), moved out of the page's inline <script> into the Vite
// build (lane I, the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim
// relocation). One Vue app (the global build, which the layout loads) over #import-emails-app.
//
// What the server wrote into the old inline code (the schedule's manual segments, the address it
// posts to, the page's token and eight sentences) is ONE nonce'd data island the page prints where
// the script was, window.NewsletterImportConfig, read where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script and before
// those two. It only registers its DOMContentLoaded listener, still before the event; the only
// listeners now registered ahead of it are the inline ones the layout prints after the page, which
// touch nothing it draws. Its names were the listener's own.

const NewsletterImportConfig = window.NewsletterImportConfig;

        document.addEventListener('DOMContentLoaded', function() {
            Vue.createApp({
                data() {
                    return {
                        tab: 'form',
                        segmentTarget: 'new',
                        segmentName: '',
                        segmentId: '',
                        // The schedule's manual segments, as data: a name printed into the mount
                        // would be compiled as a template.
                        manualSegments: NewsletterImportConfig.manualSegments,
                        pasteText: '',
                        csvHeaders: [],
                        csvPreview: [],
                        csvAllRows: [],
                        csvTotalRows: 0,
                        csvFilename: '',
                        csvDragOver: false,
                        columnMappings: [],
                        submitting: false,
                        formEntries: [{ name: '', email: '' }],
                        formErrors: [],
                        csvErrors: [],
                        segmentError: '',
                    };
                },
                methods: {
                    handleCsvFile(event) {
                        const file = event.target.files[0];
                        if (file) this.readCsvFile(file);
                    },
                    handleCsvDrop(event) {
                        this.csvDragOver = false;
                        const file = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0];
                        if (!file) return;
                        if (!/\.csv$/i.test(file.name) && file.type !== 'text/csv') return;
                        this.readCsvFile(file);
                    },
                    readCsvFile(file) {
                        if (file.size > 10 * 1024 * 1024) {
                            alert(NewsletterImportConfig.t.fileTooLarge);
                            return;
                        }
                        this.csvFilename = file.name;
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            const text = e.target.result;
                            const rows = this.parseCsv(text);
                            if (rows.length < 2) return;

                            this.csvHeaders = rows[0];
                            this.csvAllRows = rows.slice(1).filter(row => row.some(cell => cell.trim()));
                            this.csvTotalRows = this.csvAllRows.length;
                            this.csvPreview = this.csvAllRows.slice(0, 5);

                            // Auto-detect column mappings
                            this.columnMappings = this.csvHeaders.map(header => {
                                const h = header.toLowerCase().trim();
                                if (h.includes('email') || h === 'e-mail') return 'email';
                                if (h.includes('name') || h === 'first_name' || h === 'last_name') return 'name';
                                return 'skip';
                            });
                        };
                        reader.readAsText(file);
                    },

                    parseCsv(text) {
                        const rows = [];
                        let current = [];
                        let cell = '';
                        let inQuotes = false;

                        for (let i = 0; i < text.length; i++) {
                            const ch = text[i];
                            const next = text[i + 1];

                            if (inQuotes) {
                                if (ch === '"' && next === '"') {
                                    cell += '"';
                                    i++;
                                } else if (ch === '"') {
                                    inQuotes = false;
                                } else {
                                    cell += ch;
                                }
                            } else {
                                if (ch === '"') {
                                    inQuotes = true;
                                } else if (ch === ',') {
                                    current.push(cell.trim());
                                    cell = '';
                                } else if (ch === '\n' || (ch === '\r' && next === '\n')) {
                                    current.push(cell.trim());
                                    if (current.some(c => c)) rows.push(current);
                                    current = [];
                                    cell = '';
                                    if (ch === '\r') i++;
                                } else {
                                    cell += ch;
                                }
                            }
                        }
                        // Last row
                        if (cell || current.length) {
                            current.push(cell.trim());
                            if (current.some(c => c)) rows.push(current);
                        }

                        return rows;
                    },

                    hasEmailColumn() {
                        return this.columnMappings.includes('email');
                    },

                    addFormRow() {
                        this.formEntries.push({ name: '', email: '' });
                    },

                    removeFormRow(index) {
                        this.formEntries.splice(index, 1);
                    },

                    submitForm() {
                        this.formErrors = [];
                        const entries = [];
                        const seen = {};

                        this.formEntries.forEach((entry, i) => {
                            const email = (entry.email || '').trim().toLowerCase();
                            const name = (entry.name || '').trim();

                            // Skip completely empty rows
                            if (!email && !name) return;

                            const rowNum = i + 1;
                            if (!email) {
                                this.formErrors.push(NewsletterImportConfig.t.rowError.replace(':row', rowNum).replace(':error', NewsletterImportConfig.t.emailRequired));
                            } else if (!this.isValidEmail(email)) {
                                this.formErrors.push(NewsletterImportConfig.t.rowError.replace(':row', rowNum).replace(':error', NewsletterImportConfig.t.invalidEmail));
                            } else if (seen[email]) {
                                this.formErrors.push(NewsletterImportConfig.t.rowError.replace(':row', rowNum).replace(':error', NewsletterImportConfig.t.duplicateEmail));
                            }

                            if (email && this.isValidEmail(email) && !seen[email]) {
                                seen[email] = true;
                                entries.push({ email, name });
                            }
                        });

                        if (this.formErrors.length > 0) return;
                        if (entries.length === 0) {
                            alert(NewsletterImportConfig.t.noValidEmails);
                            return;
                        }

                        this.doSubmit(entries);
                    },

                    isValidEmail(str) {
                        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(str);
                    },

                    getValidEntryCount() {
                        return this.formEntries.filter(e =>
                            e.email && this.isValidEmail(e.email.trim())
                        ).length;
                    },

                    parsePaste() {
                        const entries = [];
                        const seen = {};
                        const lines = this.pasteText.split(/\r?\n/);

                        for (const line of lines) {
                            const trimmed = line.trim();
                            if (!trimmed) continue;

                            let email = null;
                            let name = '';

                            // Try "Name <email>" format
                            const angleMatch = trimmed.match(/^(.+?)\s*<([^>]+)>/);
                            if (angleMatch) {
                                name = angleMatch[1].trim();
                                email = angleMatch[2].trim().toLowerCase();
                            } else {
                                // Split by comma - try "email, Name" format
                                const parts = trimmed.split(',').map(p => p.trim());
                                if (parts.length === 2 && this.isValidEmail(parts[0]) && !this.isValidEmail(parts[1])) {
                                    email = parts[0].toLowerCase();
                                    name = parts[1];
                                } else if (this.isValidEmail(parts[0])) {
                                    email = parts[0].toLowerCase();
                                    name = '';
                                }
                            }

                            if (email && !seen[email]) {
                                seen[email] = true;
                                entries.push({ email, name });
                            }
                        }

                        if (entries.length === 0) {
                            alert(NewsletterImportConfig.t.noValidEmails);
                            return;
                        }

                        // Populate Form tab and switch to it
                        this.formEntries = entries;
                        this.formErrors = [];
                        this.tab = 'form';
                    },

                    loadCsvIntoForm() {
                        this.csvErrors = [];

                        if (!this.hasEmailColumn()) {
                            this.csvErrors.push(NewsletterImportConfig.t.emailRequired);
                            return;
                        }

                        const emailIdx = this.columnMappings.indexOf('email');
                        const nameIndices = this.columnMappings.reduce((acc, val, idx) => {
                            if (val === 'name') acc.push(idx);
                            return acc;
                        }, []);

                        const entries = [];
                        this.csvAllRows.forEach(row => {
                            const email = (row[emailIdx] || '').trim().toLowerCase();
                            const name = nameIndices.map(idx => (row[idx] || '').trim()).filter(Boolean).join(' ');
                            if (!email && !name) return;
                            entries.push({ name, email });
                        });

                        if (!entries.length) {
                            alert(NewsletterImportConfig.t.noValidEmails);
                            return;
                        }

                        this.formEntries = entries;
                        this.formErrors = [];
                        this.tab = 'form';
                        this.clearCsvFile();
                    },

                    async doSubmit(entries) {
                        if (!this.validateSegment()) return;

                        this.submitting = true;

                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = NewsletterImportConfig.storeUrl;
                        form.style.display = 'none';

                        const csrf = document.createElement('input');
                        csrf.type = 'hidden';
                        csrf.name = '_token';
                        csrf.value = NewsletterImportConfig.csrfToken;
                        form.appendChild(csrf);

                        const addField = (name, value) => {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = name;
                            input.value = value;
                            form.appendChild(input);
                        };

                        addField('segment_target', this.segmentTarget);
                        if (this.segmentTarget === 'new') {
                            addField('segment_name', this.segmentName);
                        } else {
                            addField('segment_id', this.segmentId);
                        }

                        // One field for the whole list: PHP reads only so many fields of a form and
                        // drops the rest (App\Support\PostedRows).
                        addField('entries', JSON.stringify(entries.map(({ email, name }) => ({ email, name }))));

                        document.body.appendChild(form);
                        form.submit();
                    },

                    validateSegment() {
                        this.segmentError = '';
                        if (this.segmentTarget === 'new' && !this.segmentName.trim()) {
                            this.segmentError = NewsletterImportConfig.t.nameRequired;
                            return false;
                        }
                        if (this.segmentTarget === 'existing' && !this.segmentId) {
                            this.segmentError = NewsletterImportConfig.t.selectSegment;
                            return false;
                        }
                        return true;
                    },

                    clearCsvFile() {
                        this.$refs.csvFileInput.value = '';
                        this.csvFilename = '';
                        this.csvHeaders = [];
                        this.csvPreview = [];
                        this.csvAllRows = [];
                        this.csvTotalRows = 0;
                        this.columnMappings = [];
                        this.csvErrors = [];
                    }
                },
            }).mount('#import-emails-app');
        });
