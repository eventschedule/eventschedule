// The schedule form's translation switch and its glossary (Details in role/edit.blade.php): turning translation
// off asks first when the schedule had it on when the page opened (it discards every stored translation), and
// puts the language and the glossary row away; turning it on chooses a language that is still offered; the
// "Translate into" picker never offers the language the schedule is written in, and a choice that is no longer
// offered goes back to the suggestion, else to "Choose a language". The glossary row is shown only while
// translation is on; its second column, every second box and the row template are named after the language
// chosen, before Save too; the hint under the switch opens it; terms are added (named after the rows drawn,
// never reusing a name) up to the limit, removed, and Save is told (`formkit:says`) when what is listed
// differs from what the page opened with, because what uses a changed term is translated again.
//
// What it starts from is App\View\Schedules\TranslationEditor's (`translationSetup` in the island). The entry
// calls initSwitch() and then initGlossary() where their code stood, at the top level while the module runs:
// each adds its own DOMContentLoaded listener, in that order, so the switch's change listener is heard before
// the glossary's. Nothing runs when the module is loaded.

// The translation switch (Details): turning it off asks first, and the target never offers the
// language the schedule is written in.
export function initSwitch(setup) {
    document.addEventListener('DOMContentLoaded', function () {
        var toggle = document.getElementById('translation_enabled');
        var wrapper = document.getElementById('translation-language-wrapper');
        var authored = document.getElementById('language_code');
        var target = document.getElementById('translation_language_code');
        if (!toggle || !wrapper || !target) return;

        // A choice that is no longer offered (the language it is written in)
        // goes back to the suggestion, else to "Choose a language": never to
        // the first language in the list.
        function ensureValidTarget() {
            var sel = target.options[target.selectedIndex];
            if (!sel || sel.disabled) {
                var suggested = target.dataset.suggested
                    ? Array.from(target.options).find(function (o) { return o.value === target.dataset.suggested && !o.disabled; })
                    : null;
                target.value = suggested ? suggested.value : '';
                target.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        // Turning translation off sets the target back to the authored language,
        // which discards every stored translation for this schedule (including
        // hand-written custom field / label overrides). Confirm before losing them.
        var disableWarning = setup.t.translation_disable_warning_u;
        var wasEnabled = toggle.checked;

        toggle.addEventListener('change', function () {
            if (wasEnabled && !this.checked && !window.confirm(disableWarning)) {
                this.checked = true;

                return;
            }
            wrapper.classList.toggle('hidden', !this.checked);
            if (this.checked) ensureValidTarget();
        });

        // The target picker must never offer the authored language (can't translate X->X).
        if (authored) {
            authored.addEventListener('change', function () {
                var val = this.value;
                Array.from(target.options).forEach(function (o) {
                    var isAuthored = (o.value === val);
                    o.hidden = isAuthored;
                    o.disabled = isAuthored;
                });
                ensureValidTarget();
            });
        }
    });
}

// The glossary row (Details): add and remove terms, and what Save will translate again.
export function initGlossary(setup) {
    document.addEventListener('DOMContentLoaded', function () {
        var row = document.querySelector('button[data-row-group="details"][data-tab="glossary"]');
        var pane = document.getElementById('details-tab-glossary');
        var list = document.getElementById('glossary-items');
        var add = document.getElementById('add-glossary-term');
        var template = document.getElementById('glossary-row-template');
        var toggle = document.getElementById('translation_enabled');
        if (! row || ! pane || ! list || ! add || ! template) return;

        // The second box names the language "Translate into" shows, before Save too.
        var picker = document.getElementById('translation_language_code');
        function languageChanged() {
            var option = picker && picker.options[picker.selectedIndex];
            var name = option && option.value ? option.textContent.trim() : '';
            if (! name) {
                return;
            }
            var head = document.querySelector('[data-glossary-language]');
            if (head) {
                head.textContent = name;
            }
            var label = (list.dataset.label || '').replace('__LANGUAGE__', name);
            document.querySelectorAll('#glossary-items [name$="[translation]"], #glossary-row-template').forEach(function (node) {
                (node.content ? node.content.querySelectorAll('[data-glossary-field="translation"]') : [node]).forEach(function (input) {
                    input.setAttribute('aria-label', label);
                });
            });
        }
        if (picker) {
            picker.addEventListener('change', languageChanged);
        }

        // The hint under the translation switch opens this row.
        var hint = document.querySelector('[data-open-glossary]');
        if (hint) {
            hint.addEventListener('click', function (event) {
                event.preventDefault();
                if (window.FormKit && window.FormKit.openFromHash) {
                    window.FormKit.openFromHash('#details-tab-glossary');
                }
                row.scrollIntoView({ block: 'start', behavior: 'smooth' });
            });
        }

        // Only while the schedule offers a second language. Heard after the
        // switch's own listener above, which may put it back on.
        if (toggle) {
            toggle.addEventListener('change', function () {
                row.hidden = ! toggle.checked;
                if (! toggle.checked) {
                    pane.hidden = true;
                    row.setAttribute('aria-expanded', 'false');
                }
            });
        }

        function rows() {
            return Array.prototype.slice.call(list.querySelectorAll('[data-list-row]'));
        }
        function state() {
            return JSON.stringify(rows().map(function (item) {
                return Array.prototype.slice.call(item.querySelectorAll('input')).map(function (input) { return input.value.trim(); });
            }).filter(function (pair) { return pair[0] !== ''; }));
        }
        function syncAdd() {
            add.hidden = rows().length >= Number(add.dataset.max || 100);
        }

        // Save says what it will do: what uses a changed term is translated again.
        var saved = state();
        var says = setup.t.glossary_says_retranslate_u;
        function tell() {
            document.dispatchEvent(new CustomEvent('formkit:says', { detail: { key: 'glossary', text: state() === saved ? '' : says } }));
        }

        var next = Number(list.dataset.glossaryNext || 0);
        add.addEventListener('click', function () {
            var item = template.content.firstElementChild.cloneNode(true);
            item.querySelectorAll('[data-glossary-field]').forEach(function (input) {
                input.name = 'glossary[' + next + '][' + input.dataset.glossaryField + ']';
            });
            next++;
            list.appendChild(item);
            item.querySelector('input').focus();
            syncAdd();
        });
        list.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-action="remove-glossary-term"]');
            if (remove) {
                remove.closest('[data-list-row]').remove();
                syncAdd();
                tell();
            }
        });
        list.addEventListener('input', tell);
        syncAdd();
    });
}
