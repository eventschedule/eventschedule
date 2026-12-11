// The attendee import page's script (resources/views/ticket/import_attendees.blade.php: rows typed,
// or read from a CSV through a column mapping, posted as sales of an event), moved out of the page's
// inline <script> into the Vite build (lane I, the inline script budget: the stage-A recipe of
// docs/REFACTOR_PLAN.md F1, a verbatim relocation). One Vue app (the global build, which the page's
// head slot loads) over #import-attendees-app.
//
// What the server wrote into the old inline code (the ticket types and the event's custom fields as
// the page shapes them, the dates, three of the event's settings, the phone widget's country and
// script, the page's token, the address it posts to, the event's id and nine sentences) is ONE
// nonce'd data island printed where the script was, window.ImportAttendeesConfig, read where it was
// read. The page prints both only for an event the schedule's plan may import to, as before.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script and before
// those two. The inline script mounted at once from the foot of the page; the module mounts the
// same markup a moment later, still before DOMContentLoaded. The only other script that reads what
// it sets (window._importAttendeesIsDirty, by the schedule and event pickers above it) reads it
// when a choice is changed. Its names were the IIFE's own.

const ImportAttendeesConfig = window.ImportAttendeesConfig;

        (function() {
            const { createApp } = Vue;

            const TICKETS = ImportAttendeesConfig.tickets;
            const EVENT_CUSTOM_FIELDS = ImportAttendeesConfig.eventCustomFields;
            const EVENT_DATES = ImportAttendeesConfig.eventDates;
            const IS_RECURRING = ImportAttendeesConfig.isRecurring;
            const EVENT_HAS_PHONE = ImportAttendeesConfig.eventHasPhone;
            const HAS_EMAIL_SETTINGS = ImportAttendeesConfig.hasEmailSettings;
            const INITIAL_COUNTRY = ImportAttendeesConfig.initialCountry;
            const UTILS_SCRIPT = ImportAttendeesConfig.utilsScript;

            const CSRF = ImportAttendeesConfig.csrf;
            const SUBMIT_URL = ImportAttendeesConfig.submitUrl;
            const EVENT_ID = ImportAttendeesConfig.eventId;

            let keyCounter = 0;
            function newKey() { return ++keyCounter; }

            function emptyEntry(defaultTicketId, defaultStatus) {
                return {
                    _key: newKey(),
                    name: '',
                    email: '',
                    phone: '',
                    ticket_id: defaultTicketId,
                    quantity: 1,
                    amount: '',
                    status: defaultStatus,
                    custom_values: {},
                    ticket_custom_values: {},
                };
            }

            createApp({
                data() {
                    return {
                        tab: 'form',
                        tickets: TICKETS,
                        eventCustomFields: EVENT_CUSTOM_FIELDS,
                        eventDates: EVENT_DATES,
                        isRecurring: IS_RECURRING,
                        eventHasPhone: EVENT_HAS_PHONE,
                        hasEmailSettings: HAS_EMAIL_SETTINGS,
                        fallbackTicketId: TICKETS[0] ? TICKETS[0].id : '',
                        eventDate: EVENT_DATES[0] || '',
                        defaultStatus: 'paid',
                        sendEmails: false,
                        entries: [emptyEntry(TICKETS[0] ? TICKETS[0].id : '', 'paid')],
                        expanded: [],
                        formErrors: [],
                        csvErrors: [],
                        csvHeaders: [],
                        csvRows: [],
                        csvFilename: '',
                        columnMappings: [],
                        csvHasPhone: false,
                        csvHasAmount: false,
                        csvDragOver: false,
                        submitting: false,
                        itiInstances: {},
                        isDirty: false,
                        commaSeparatedLabel: ImportAttendeesConfig.t.commaSeparated,
                    };
                },
                computed: {
                    hasAnyCustomFields() {
                        if (this.eventCustomFields.length) return true;
                        return this.tickets.some(t => t.custom_fields.length);
                    },
                    uniqueTicketCustomFields() {
                        const seen = new Set();
                        const out = [];
                        for (const t of this.tickets) {
                            for (const cf of t.custom_fields) {
                                const key = cf.index + '::' + cf.name.toLowerCase();
                                if (!seen.has(key)) {
                                    seen.add(key);
                                    out.push(cf);
                                }
                            }
                        }
                        return out;
                    },
                    showPhone() {
                        return this.eventHasPhone || this.csvHasPhone || this.entries.some(e => e.phone);
                    },
                    showAmount() {
                        return this.csvHasAmount || this.entries.some(e => e.amount !== '' && e.amount !== null && e.amount !== undefined && Number(e.amount) !== 0);
                    },
                    visibleColSpan() {
                        // name + email + qty + (status OR amount, always 1) + (phone?) + (ticket?) + custom fields + actions
                        let n = 5;
                        if (this.showPhone) n++;
                        if (this.tickets.length > 1) n++;
                        n += this.eventCustomFields.length;
                        return n;
                    },
                    validCount() {
                        return this.entries.filter(e => e.email && this.isValidEmail(e.email)).length;
                    },
                },
                watch: {
                    showPhone(v) {
                        if (v) {
                            this.$nextTick(() => this.refreshPhoneInputs());
                        }
                    },
                    entries: {
                        deep: true,
                        handler() {
                            this.markDirty();
                            if (this.showPhone) {
                                this.$nextTick(() => this.refreshPhoneInputs());
                            }
                        },
                    },
                    fallbackTicketId() { this.markDirty(); },
                    eventDate() { this.markDirty(); },
                    defaultStatus() { this.markDirty(); },
                    sendEmails() { this.markDirty(); },
                },
                methods: {
                    markDirty() {
                        this.isDirty = true;
                        window._importAttendeesIsDirty = true;
                    },
                    isValidEmail(s) {
                        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((s || '').trim());
                    },
                    ticketCustomFieldsFor(ticketId) {
                        const t = this.tickets.find(x => x.id === ticketId);
                        return t ? t.custom_fields : [];
                    },
                    multiselectContains(csv, opt) {
                        if (!csv) return false;
                        return String(csv).split(',').map(s => s.trim()).includes(opt);
                    },
                    normalizePhone(val) {
                        if (!val) return '';
                        const cleaned = String(val).trim();
                        const hasPlus = cleaned.startsWith('+');
                        const digits = cleaned.replace(/\D/g, '');
                        return hasPlus ? '+' + digits : digits;
                    },
                    normalizeCustomValue(cf, val) {
                        if (!cf || val == null) return val;
                        const v = String(val).trim();
                        if (!v) return '';
                        if (cf.type === 'switch') {
                            const lc = v.toLowerCase();
                            if (['yes', 'y', 'true', '1'].includes(lc)) return 'Yes';
                            if (['no', 'n', 'false', '0'].includes(lc)) return 'No';
                            return v;
                        }
                        return v;
                    },
                    toggleMultiselect(bag, idx, opt, checked) {
                        const current = bag[idx] ? String(bag[idx]).split(',').map(s => s.trim()).filter(Boolean) : [];
                        const pos = current.indexOf(opt);
                        if (checked && pos < 0) current.push(opt);
                        if (!checked && pos >= 0) current.splice(pos, 1);
                        bag[idx] = current.join(', ');
                    },
                    toggleExpand(i) {
                        const pos = this.expanded.indexOf(i);
                        if (pos >= 0) this.expanded.splice(pos, 1);
                        else this.expanded.push(i);
                    },
                    addRow() {
                        this.entries.push(emptyEntry(this.fallbackTicketId, this.defaultStatus));
                    },
                    removeRow(i) {
                        const removed = this.entries[i];
                        if (removed && this.itiInstances[removed._key]) {
                            try { this.itiInstances[removed._key].destroy(); } catch (e) {}
                            delete this.itiInstances[removed._key];
                        }
                        this.entries.splice(i, 1);
                        this.expanded = this.expanded.filter(x => x !== i).map(x => x > i ? x - 1 : x);
                    },
                    setPhoneRef(el) {
                        // Vue function refs call with `null` on unmount. When that happens,
                        // sweep any iti instances whose input is no longer in the DOM.
                        if (!el) {
                            this.$nextTick(() => this.pruneDetachedItiInstances());
                            return;
                        }
                        if (!window.intlTelInput) return;
                        const key = el.getAttribute('data-key');
                        if (!key || this.itiInstances[key]) return;
                        const entry = this.entries.find(e => String(e._key) === String(key));
                        if (!entry) return;
                        const iti = window.intlTelInput(el, {
                            utilsScript: UTILS_SCRIPT,
                            initialCountry: INITIAL_COUNTRY,
                            separateDialCode: true,
                            strictMode: true,
                            nationalMode: false,
                            autoPlaceholder: 'off',
                            dropdownContainer: document.body,
                        });
                        const sync = () => { entry.phone = iti.getNumber() || ''; };
                        el.addEventListener('change', sync);
                        el.addEventListener('input', sync);
                        el.addEventListener('countrychange', sync);
                        if (entry.phone) iti.setNumber(entry.phone);
                        this.itiInstances[key] = iti;
                        iti._input = el;
                    },
                    pruneDetachedItiInstances() {
                        for (const [key, iti] of Object.entries(this.itiInstances)) {
                            const input = iti && iti._input;
                            if (!input || !document.body.contains(input)) {
                                try { iti && iti.destroy(); } catch (e) {}
                                delete this.itiInstances[key];
                            }
                        }
                    },
                    refreshPhoneInputs() {
                        // For existing entries that already have iti, re-sync values
                        for (const entry of this.entries) {
                            const iti = this.itiInstances[entry._key];
                            if (iti && entry.phone && iti.getNumber() !== entry.phone) {
                                iti.setNumber(entry.phone);
                            }
                        }
                    },
                    handleCsvFileInput(event) {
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
                    clearCsv() {
                        this.csvFilename = '';
                        this.csvHeaders = [];
                        this.csvRows = [];
                        this.columnMappings = [];
                        this.csvErrors = [];
                        this.csvHasPhone = false;
                        this.csvHasAmount = false;
                        if (this.$refs.csvFileInput) this.$refs.csvFileInput.value = '';
                    },
                    readCsvFile(file) {
                        if (file.size > 5 * 1024 * 1024) {
                            alert(ImportAttendeesConfig.t.fileTooLarge);
                            return;
                        }
                        this.csvFilename = file.name;
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            const rows = this.parseCsv(e.target.result);
                            if (rows.length < 2) {
                                this.csvErrors = [ImportAttendeesConfig.t.noValidEmails];
                                return;
                            }
                            this.csvErrors = [];
                            const rawHeaders = rows[0];
                            const rawRows = rows.slice(1).filter(r => r.some(c => c && c.trim()));
                            // Drop columns whose header is blank AND every data row is blank.
                            const keep = rawHeaders.map((h, i) => {
                                if (h && h.trim()) return true;
                                return rawRows.some(r => (r[i] || '').trim());
                            });
                            this.csvHeaders = rawHeaders.filter((_, i) => keep[i]);
                            this.csvRows = rawRows.map(r => r.filter((_, i) => keep[i]));
                            this.columnMappings = this.csvHeaders.map(h => this.autoDetect(h));
                        };
                        reader.readAsText(file);
                    },
                    autoDetect(header) {
                        const h = (header || '').toLowerCase().trim();
                        if (!h) return 'skip';
                        if (h === 'email' || h === 'e-mail' || h.includes('email')) return 'email';
                        if (h === 'name' || h.includes('name')) return 'name';
                        if (h === 'phone' || h === 'tel' || h.includes('phone')) return 'phone';
                        if (h === 'ticket' || h === 'ticket type' || h.includes('ticket type')) return 'ticket_type';
                        if (h === 'quantity' || h === 'qty') return 'quantity';
                        if (h === 'amount' || h === 'price' || h === 'paid') return 'amount';
                        if (h === 'status') return 'status';
                        for (const cf of this.eventCustomFields) {
                            if (cf.name && h === cf.name.toLowerCase()) return 'custom:' + cf.index;
                        }
                        for (const cf of this.uniqueTicketCustomFields) {
                            if (cf.name && h === cf.name.toLowerCase()) return 'ticket_custom:' + cf.index;
                        }
                        return 'skip';
                    },
                    parseCsv(text) {
                        // Strip UTF-8 BOM (Excel's default CSV export).
                        text = text.replace(/^\uFEFF/, '');
                        // Auto-detect delimiter: sample the first line and pick whichever
                        // character appears most often outside quoted runs among , ; and tab.
                        const firstNewline = text.search(/\r?\n/);
                        const sample = firstNewline >= 0 ? text.slice(0, firstNewline) : text;
                        const count = (needle) => {
                            let n = 0, q = false;
                            for (const ch of sample) {
                                if (ch === '"') q = !q;
                                else if (!q && ch === needle) n++;
                            }
                            return n;
                        };
                        const counts = { ',': count(','), ';': count(';'), '\t': count('\t') };
                        const delim = Object.entries(counts).sort((a, b) => b[1] - a[1])[0][0];
                        const rows = [];
                        let current = [];
                        let cell = '';
                        let inQuotes = false;
                        for (let i = 0; i < text.length; i++) {
                            const ch = text[i];
                            const next = text[i + 1];
                            if (inQuotes) {
                                if (ch === '"' && next === '"') { cell += '"'; i++; }
                                else if (ch === '"') inQuotes = false;
                                else cell += ch;
                            } else {
                                if (ch === '"') inQuotes = true;
                                else if (ch === delim) { current.push(cell.trim()); cell = ''; }
                                else if (ch === '\n' || (ch === '\r' && next === '\n')) {
                                    current.push(cell.trim());
                                    if (current.some(c => c)) rows.push(current);
                                    current = []; cell = '';
                                    if (ch === '\r') i++;
                                } else cell += ch;
                            }
                        }
                        if (cell || current.length) {
                            current.push(cell.trim());
                            if (current.some(c => c)) rows.push(current);
                        }
                        return rows;
                    },
                    applyCsvToForm() {
                        this.csvErrors = [];
                        // Clear existing iti instances; refs will re-init on new inputs
                        Object.values(this.itiInstances).forEach(iti => {
                            try { iti.destroy(); } catch (e) {}
                        });
                        this.itiInstances = {};
                        this.csvHasPhone = this.columnMappings.includes('phone');
                        this.csvHasAmount = this.columnMappings.includes('amount');
                        const entries = [];
                        for (const row of this.csvRows) {
                            const entry = emptyEntry(this.fallbackTicketId, this.defaultStatus);
                            let ticketTypeName = '';
                            for (let i = 0; i < this.columnMappings.length; i++) {
                                const target = this.columnMappings[i];
                                const val = (row[i] || '').trim();
                                if (!target || target === 'skip' || !val) continue;
                                if (target === 'name') entry.name = val;
                                else if (target === 'email') entry.email = val.toLowerCase();
                                else if (target === 'phone') entry.phone = this.normalizePhone(val);
                                else if (target === 'ticket_type') ticketTypeName = val;
                                else if (target === 'quantity') entry.quantity = Math.max(1, parseInt(val, 10) || 1);
                                else if (target === 'amount') { const n = parseFloat(val.replace(/[^0-9.\-]/g, '')); entry.amount = isNaN(n) ? '' : n; }
                                else if (target === 'status') {
                                    const lc = val.toLowerCase();
                                    if (lc === 'paid' || lc === 'free') entry.status = 'paid';
                                    else if (lc === 'unpaid') entry.status = 'unpaid';
                                }
                                else if (target.startsWith('custom:')) {
                                    const idx = target.slice(7);
                                    const cf = this.eventCustomFields.find(f => String(f.index) === String(idx));
                                    entry.custom_values[idx] = this.normalizeCustomValue(cf, val);
                                }
                                else if (target.startsWith('ticket_custom:')) {
                                    const idx = target.slice(14);
                                    const cf = this.uniqueTicketCustomFields.find(f => String(f.index) === String(idx));
                                    entry.ticket_custom_values[idx] = this.normalizeCustomValue(cf, val);
                                }
                            }
                            if (ticketTypeName) {
                                const match = this.tickets.find(t => t.type.toLowerCase() === ticketTypeName.toLowerCase());
                                if (match) entry.ticket_id = match.id;
                            }
                            entries.push(entry);
                        }
                        if (!entries.length) {
                            this.csvErrors = [ImportAttendeesConfig.t.noValidEmails];
                            return;
                        }
                        this.entries = entries;
                        this.tab = 'form';
                        this.clearCsv();
                    },
                    submit() {
                        this.formErrors = [];
                        const valid = [];
                        const seen = {};
                        const pushErr = (rowNum, msg) => this.formErrors.push(ImportAttendeesConfig.t.rowError.replace(':row', rowNum).replace(':error', msg));
                        this.entries.forEach((entry, i) => {
                            const email = (entry.email || '').trim().toLowerCase();
                            if (!email) return;
                            const rowNum = i + 1;
                            if (!this.isValidEmail(email)) {
                                pushErr(rowNum, ImportAttendeesConfig.t.invalidEmail);
                                return;
                            }
                            if (seen[email]) {
                                pushErr(rowNum, ImportAttendeesConfig.t.duplicateEmail);
                                return;
                            }
                            if (this.eventHasPhone && !(entry.phone || '').trim()) {
                                pushErr(rowNum, ImportAttendeesConfig.t.phoneRequired);
                                return;
                            }
                            const ticketCfs = this.ticketCustomFieldsFor(entry.ticket_id);
                            const missingCf = [
                                ...this.eventCustomFields.filter(cf => cf.required && !(String(entry.custom_values[cf.index] || '').trim())),
                                ...ticketCfs.filter(cf => cf.required && !(String(entry.ticket_custom_values[cf.index] || '').trim())),
                            ];
                            if (missingCf.length) {
                                pushErr(rowNum, missingCf[0].name + ' ' + ImportAttendeesConfig.t.required);
                                return;
                            }
                            seen[email] = true;
                            valid.push({ ...entry, email });
                        });

                        if (this.formErrors.length) return;
                        if (!valid.length) return;

                        this.submitting = true;

                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = SUBMIT_URL;
                        form.style.display = 'none';

                        const add = (n, v) => {
                            const i = document.createElement('input');
                            i.type = 'hidden';
                            i.name = n;
                            i.value = v;
                            form.appendChild(i);
                        };

                        add('_token', CSRF);
                        add('event_id', EVENT_ID);
                        add('event_date', this.eventDate);
                        add('ticket_id', this.fallbackTicketId);
                        add('default_status', this.defaultStatus);
                        add('send_emails', this.sendEmails ? '1' : '0');

                        valid.forEach((entry, i) => {
                            add(`entries[${i}][name]`, entry.name || '');
                            add(`entries[${i}][email]`, entry.email);
                            add(`entries[${i}][phone]`, entry.phone || '');
                            add(`entries[${i}][ticket_id]`, entry.ticket_id || this.fallbackTicketId);
                            add(`entries[${i}][quantity]`, entry.quantity || 1);
                            add(`entries[${i}][amount]`, entry.amount === '' || entry.amount === null ? '' : entry.amount);
                            add(`entries[${i}][status]`, entry.status || this.defaultStatus);
                            Object.entries(entry.custom_values || {}).forEach(([k, v]) => {
                                if (v !== '' && v !== null && v !== undefined) add(`entries[${i}][custom_values][${k}]`, v);
                            });
                            Object.entries(entry.ticket_custom_values || {}).forEach(([k, v]) => {
                                if (v !== '' && v !== null && v !== undefined) add(`entries[${i}][ticket_custom_values][${k}]`, v);
                            });
                        });

                        window._skipUnsavedWarning = true;
                        document.body.appendChild(form);
                        form.submit();
                    },
                },
                mounted() {
                    // A recurring event's date gets its picker. This app mounts before app.js has
                    // brought flatpickr (layouts/app loads a page's module first), so it is given
                    // on DOMContentLoaded when it is not there yet; it used to be skipped, the box
                    // stayed plain text nothing read, and every import went to the first date.
                    if (this.isRecurring && this.$refs.eventDatePicker) {
                        const vm = this;
                        const picker = () => {
                            if (! window.flatpickr || ! vm.$refs.eventDatePicker || vm.$refs.eventDatePicker._flatpickr) {
                                return;
                            }
                            window.flatpickr(vm.$refs.eventDatePicker, {
                                dateFormat: 'Y-m-d',
                                altInput: true,
                                altFormat: 'M j, Y',
                                defaultDate: vm.eventDate,
                                enable: vm.eventDates.length ? vm.eventDates : undefined,
                                onChange(dates, str) {
                                    vm.eventDate = str;
                                },
                            });
                        };
                        if (window.flatpickr) {
                            picker();
                        } else {
                            document.addEventListener('DOMContentLoaded', picker, { once: true });
                            window.addEventListener('load', picker, { once: true });
                        }
                    }
                    // Initialize iti for already-rendered phone inputs
                    if (this.showPhone) {
                        this.$nextTick(() => {
                            document.querySelectorAll('#import-attendees-app input[type=tel][data-key]').forEach(el => {
                                this.setPhoneRef(el);
                            });
                        });
                    }
                    // Warn on navigation with unsaved changes
                    window._importAttendeesIsDirty = false;
                    window.addEventListener('beforeunload', (e) => {
                        if (this.isDirty && !window._skipUnsavedWarning) {
                            e.preventDefault();
                            e.returnValue = '';
                        }
                    });
                    // Absorb any watcher fires from initial setup (deep entries watcher,
                    // sendEmails watcher, iti sync writing entry.phone) so the dirty flag
                    // starts clean.
                    this.$nextTick(() => {
                        this.$nextTick(() => {
                            this.isDirty = false;
                            window._importAttendeesIsDirty = false;
                        });
                    });
                },
            }).mount('#import-attendees-app');
        })();
