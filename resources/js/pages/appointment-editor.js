// The appointment type editor's script (resources/views/role/partials/appointment-editor.blade.php,
// the Appointments tab of a schedule's admin pages with ?new=1 or ?edit=), moved out of the page's
// inline <script> into the Vite build (lane I, the inline script budget: the stage-A recipe of
// docs/REFACTOR_PLAN.md F1, a verbatim relocation). One IIFE over #appt-editor-form: the duration
// chips, the weekly hours and date overrides (serialised into two hidden fields on submit), the
// host, location and price controls, and the unsaved-changes guard.
//
// The server wrote one value into the old inline code, the host placeholder its sentences carry
// (the same constant the partial's data-template attributes are built with); it rides in ONE
// nonce'd data island printed where the script was, window.AppointmentEditorConfig.
//
// Load order is part of the behaviour. The partial names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed and before those two, as the inline
// script did. The inline script ran WHILE the page was parsed, right after the editor's markup; it
// now runs after the inline scripts below it too (the admin shell's and the layouts'), none of which
// reads or writes anything of the editor: their listeners are on document and window, and the form
// carries neither data-confirm nor data-busy. flatpickr still arrives with app.js, after this
// module, so the dates a type already has get their picker on DOMContentLoaded, as they did (given
// it at once, they were left plain text boxes while a date added by hand had a calendar).

const AppointmentEditorConfig = window.AppointmentEditorConfig;

    (function () {
        var form = document.getElementById('appt-editor-form');
        if (!form) return;
        var tpl = document.getElementById('range-template');
        var overrideTpl = document.getElementById('override-template');
        var overridesList = document.getElementById('date-overrides');

        // Flatpickr for override dates (native date inputs are not used anywhere in this app).
        function initOverrideDate(el) {
            if (!el || el._fpDone || typeof flatpickr === 'undefined') return;
            el._fpDone = true;
            var fpLocale = window.flatpickrLocales ? window.flatpickrLocales[window.appLocale] : null;
            flatpickr(el, Object.assign({
                allowInput: true,
                enableTime: false,
                altInput: true,
                altFormat: "M j, Y",
                dateFormat: "Y-m-d",
            }, fpLocale ? { locale: fpLocale } : {}));
        }
        document.addEventListener('DOMContentLoaded', function () { form.querySelectorAll('.appt-override-date').forEach(initOverrideDate); });

        // A day can only be copied FROM when it actually has hours in effect. Otherwise the copy is
        // both meaningless and destructive - it would clear every other day - so the control is
        // disabled rather than left to no-op silently.
        function syncCopyButtons() {
            form.querySelectorAll('.day-row').forEach(function (row) {
                var btn = row.querySelector('.copy-to-days');
                if (!btn) return;
                var enabled = row.querySelector('.day-enabled');
                btn.disabled = ! (enabled && enabled.checked) || row.querySelectorAll('.range-row').length === 0;
            });
        }
        syncCopyButtons();

        form.addEventListener('click', function (e) {
            // closest(), not classList on e.target: the row buttons are icons now, so a click lands
            // on the <svg> or its <path> rather than on the button itself.
            var target = e.target.closest('button');
            if (!target || !form.contains(target)) return;

            if (target.classList.contains('add-range')) {
                // Weekly rows and override rows share the range markup.
                var row = target.closest('.day-row, .override-row');
                var ranges = row.querySelector('.ranges');
                ranges.classList.remove('hidden');
                ranges.appendChild(tpl.content.cloneNode(true));
                var enabled = row.querySelector('.day-enabled');
                if (enabled) enabled.checked = true;
                syncCopyButtons();
                return;
            }

            if (target.classList.contains('remove-range')) {
                target.closest('.range-row').remove();
                syncCopyButtons();
                return;
            }

            if (target.classList.contains('remove-override')) {
                target.closest('.override-row').remove();
                return;
            }

            // Copy this day's hours onto every other day - setting a week one dropdown pair at a time
            // is the slowest part of this form. It enables the other days as it goes, rather than
            // skipping the disabled ones, which used to make the button a silent no-op on a fresh
            // type where every other day is still off.
            if (target.classList.contains('copy-to-days')) {
                var source = target.closest('.day-row');
                var sourceRanges = [];
                source.querySelectorAll('.range-row').forEach(function (rr) {
                    sourceRanges.push([rr.querySelector('.range-start').value, rr.querySelector('.range-end').value]);
                });
                // Never propagate an empty day. syncCopyButtons() disables the control in that case,
                // but a keyboard or scripted activation must not be able to wipe the whole week -
                // there is no confirmation and no undo behind this button.
                if (! sourceRanges.length) return;
                form.querySelectorAll('.day-row').forEach(function (row) {
                    if (row === source) return;
                    row.querySelector('.day-enabled').checked = true;
                    var container = row.querySelector('.ranges');
                    container.innerHTML = '';
                    sourceRanges.forEach(function (pair) {
                        container.appendChild(tpl.content.cloneNode(true));
                        var added = container.lastElementChild;
                        added.querySelector('.range-start').value = pair[0];
                        added.querySelector('.range-end').value = pair[1];
                    });
                });
                syncCopyButtons();
                return;
            }

            if (target.id === 'add-override') {
                overridesList.appendChild(overrideTpl.content.cloneNode(true));
                initOverrideDate(overridesList.lastElementChild.querySelector('.appt-override-date'));
            }
        });

        form.addEventListener('change', function (e) {
            // Unchecking a day leaves its ranges in the DOM but takes them out of effect, so it can
            // no longer be a copy source.
            if (e.target.classList.contains('day-enabled')) {
                syncCopyButtons();
                return;
            }

            // "Unavailable" hides the hours for that date; the serializer posts [] for it.
            if (!e.target.classList.contains('override-closed')) return;
            var row = e.target.closest('.override-row');
            var closed = e.target.checked;
            row.querySelector('.ranges').classList.toggle('hidden', closed);
            row.querySelector('.add-range').classList.toggle('hidden', closed);
        });

        // Duration chips drive the number input, and typing keeps the chip state honest.
        var durationInput = document.getElementById('duration_minutes');
        function syncDurationChips() {
            form.querySelectorAll('.duration-chip').forEach(function (chip) {
                var on = chip.dataset.duration === String(parseInt(durationInput.value, 10));
                chip.classList.toggle('bg-white', on);
                chip.classList.toggle('dark:bg-gray-900', on);
                chip.classList.toggle('text-gray-900', on);
                chip.classList.toggle('dark:text-white', on);
                chip.classList.toggle('shadow-sm', on);
                chip.classList.toggle('text-gray-500', !on);
                chip.classList.toggle('dark:text-gray-400', !on);
                chip.style.boxShadow = on ? 'inset 0 2px 4px rgba(0, 0, 0, 0.08)' : '';
            });
        }
        form.addEventListener('click', function (e) {
            var chip = e.target.closest('.duration-chip');
            if (!chip) return;
            durationInput.value = chip.dataset.duration;
            syncDurationChips();
        });
        durationInput.addEventListener('input', syncDurationChips);

        // The host select drives three lines of text: the help under it, what guests see, and the
        // Weekly hours heading ("Sam's hours"). Names are put in as text, never as markup.
        var hostSelect = document.getElementById('host_user_id');
        if (hostSelect) {
            var hostPlaceholder = AppointmentEditorConfig.hostPlaceholder;
            var fill = function (el, name) {
                if (!el) return;
                if (name) {
                    el.textContent = (el.dataset.template || '').split(hostPlaceholder).join(name);
                } else {
                    el.textContent = el.dataset.none !== undefined ? el.dataset.none : (el.dataset.default || '');
                }
            };
            var syncHost = function () {
                var option = hostSelect.options[hostSelect.selectedIndex];
                var name = option ? (option.dataset.hostName || '') : '';
                fill(document.getElementById('appt-host-help'), name);
                fill(document.getElementById('appt-host-guests'), name);
                fill(document.getElementById('appt-hours-heading'), name);
                var more = document.getElementById('appt-host-more');
                if (more) more.classList.toggle('hidden', !name);
            };
            hostSelect.addEventListener('change', syncHost);
        }

        // "Require a phone number" only applies while the field is asked for at all. x-toggle uses
        // the field name as the element id.
        var askPhone = document.getElementById('ask_phone');
        var requirePhoneRow = document.getElementById('require-phone-row');
        if (askPhone && requirePhoneRow) {
            askPhone.addEventListener('change', function () {
                requirePhoneRow.classList.toggle('hidden', !askPhone.checked);
            });
        }

        // Show/hide location fields by type.
        function currentLocType() {
            var checked = form.querySelector('input[name="location_type"]:checked');
            return checked ? checked.value : 'in_person';
        }
        function syncLoc() {
            form.querySelectorAll('.loc-group').forEach(function (g) {
                g.style.display = 'none';
                g.querySelectorAll('input').forEach(function (f) { f.disabled = true; });
            });
            form.querySelectorAll('.loc-' + currentLocType()).forEach(function (g) {
                g.style.display = 'block';
                g.querySelectorAll('input').forEach(function (f) { f.disabled = false; });
            });
        }
        form.querySelectorAll('input[name="location_type"]').forEach(function (r) {
            r.addEventListener('change', syncLoc);
        });
        syncLoc();

        // Free/paid drives the amount, the currency and the payment methods together.
        var priceInput = document.getElementById('price_input');
        var priceFields = document.getElementById('price-fields');
        var pm = document.getElementById('payment-methods');
        var priceMode = parseFloat(priceInput.value) > 0 ? 'paid' : 'free';
        var paidGate = document.getElementById('appt-paid-gate');
        function syncPrice() {
            var paid = priceMode === 'paid';
            priceFields.style.display = paid ? '' : 'none';
            pm.style.display = paid ? '' : 'none';
            // Only rendered when the schedule may not charge, so its presence is the condition.
            if (paidGate) paidGate.classList.toggle('hidden', !paid);
            form.querySelectorAll('.price-mode-chip').forEach(function (chip) {
                var on = chip.dataset.priceMode === priceMode;
                chip.classList.toggle('bg-white', on);
                chip.classList.toggle('dark:bg-gray-900', on);
                chip.classList.toggle('text-gray-900', on);
                chip.classList.toggle('dark:text-white', on);
                chip.classList.toggle('shadow-sm', on);
                chip.classList.toggle('text-gray-500', !on);
                chip.classList.toggle('dark:text-gray-400', !on);
                chip.style.boxShadow = on ? 'inset 0 2px 4px rgba(0, 0, 0, 0.08)' : '';
            });
        }
        form.addEventListener('click', function (e) {
            var chip = e.target.closest('.price-mode-chip');
            if (!chip) return;
            priceMode = chip.dataset.priceMode;
            // Free has to post a real zero, not just hide the box.
            if (priceMode === 'free') priceInput.value = 0;
            syncPrice();
        });
        syncPrice();

        form.addEventListener('submit', function () {
            var windows = {};
            form.querySelectorAll('.day-row').forEach(function (row) {
                var day = row.dataset.day;
                if (!row.querySelector('.day-enabled').checked) { windows[day] = []; return; }
                var ranges = [];
                row.querySelectorAll('.range-row').forEach(function (rr) {
                    ranges.push({ start: rr.querySelector('.range-start').value, end: rr.querySelector('.range-end').value });
                });
                windows[day] = ranges;
            });
            document.getElementById('weekly_windows_input').value = JSON.stringify(windows);

            var overrides = {};
            form.querySelectorAll('.override-row').forEach(function (row) {
                var date = row.querySelector('.override-date').value;
                if (!date) return;
                if (row.querySelector('.override-closed').checked) { overrides[date] = []; return; }
                var ranges = [];
                row.querySelectorAll('.range-row').forEach(function (rr) {
                    ranges.push({ start: rr.querySelector('.range-start').value, end: rr.querySelector('.range-end').value });
                });
                overrides[date] = ranges;
            });
            // Always posted, so clearing the last override stores {} -> no overrides.
            document.getElementById('date_overrides_input').value = JSON.stringify(overrides);
        });

        // Unsaved-changes guard, same shape as the schedule editor's. A whole week of hours is a lot
        // to lose to a stray click, and Cancel carries js-cancel-btn so it opts out.
        var isDirty = false;
        form.addEventListener('input', function () { isDirty = true; });
        form.addEventListener('change', function () { isDirty = true; });
        form.addEventListener('submit', function (e) {
            if (!e.defaultPrevented) { isDirty = false; }
        });
        window.addEventListener('beforeunload', function (e) {
            if (isDirty && !window._skipUnsavedWarning) { e.preventDefault(); e.returnValue = ''; }
        });
    })();
