// A participant's booking card's script (resources/views/role/participant-booking.blade.php: the
// contacts a team keeps about one of the people on its events, the promo text, and the files and
// links), moved out of the page's inline <script> into the Vite build (lane I, the inline script
// budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim relocation). Plain DOM for the
// contacts and the promo text, and one Vue app (the global build, which the layout loads) over
// #participant-items-app for the files and links.
//
// What the server wrote into the old inline code (the most contacts a booking keeps, the other
// bookings' agencies, two sentences and the files app's own settings, which were one @json already)
// is ONE nonce'd data island printed where the script was, window.ParticipantBookingConfig, read
// where it was read.
//
// Load order is part of the behaviour. The page names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script and before
// those two. It only registers its DOMContentLoaded listener, still before the event. The inline
// scripts that now run ahead of the listener's registration are the save bar's
// (partials/form-save-bar-script, which sets window._markFormDirty at once) and the bar's Cancel,
// both of which ran before the event anyway, and this script reads _markFormDirty only when a row
// is added or removed. Its names were the listener's own.

const ParticipantBookingConfig = window.ParticipantBookingConfig;

    document.addEventListener('DOMContentLoaded', function () {
        // Contacts: add a row from the template, unfold the folded ones, and fill an agency's
        // details from another participant that has it. Plain DOM: nothing here is a Vue mount.
        var list = document.getElementById('participant-contacts');
        var template = document.getElementById('participant-contact-template');
        var add = document.getElementById('participant-contact-add');
        var max = ParticipantBookingConfig.maxContacts;
        var organisations = ParticipantBookingConfig.organisations;
        var filled = document.getElementById('participant-org-filled');
        var filledText = ParticipantBookingConfig.t.filledFrom;
        var form = document.getElementById('participant-booking-form');

        var countRows = function () {
            return list ? list.querySelectorAll('.participant-contact').length : 0;
        };
        // "Contact 1", "Contact 2"... for a screen reader, kept in order as rows come and go.
        var contactWord = ParticipantBookingConfig.t.contact;
        var renumber = function () {
            if (! list) {
                return;
            }
            list.querySelectorAll('.participant-contact').forEach(function (row, index) {
                var legend = row.querySelector('legend');
                if (legend) {
                    legend.textContent = contactWord + ' ' + (index + 1);
                }
            });
        };
        // At the limit the button says so by being off, never by doing nothing.
        var syncAdd = function () {
            if (add) {
                add.disabled = countRows() >= max;
            }
        };
        var unfoldAll = function () {
            if (list) {
                list.classList.add('participant-contacts-open');
            }
            var unfoldButton = document.getElementById('participant-contacts-unfold');
            if (unfoldButton) {
                unfoldButton.remove();
            }
            list && list.querySelectorAll('.participant-contact.is-folded').forEach(function (row) {
                row.classList.remove('is-folded');
            });
        };

        if (list && template && add) {
            syncAdd();
            add.addEventListener('click', function () {
                if (countRows() >= max) {
                    return;
                }
                unfoldAll();
                var index = Date.now();
                var html = template.innerHTML.split('__INDEX__').join(String(index));
                var wrap = document.createElement('div');
                wrap.innerHTML = html.trim();
                var row = wrap.firstElementChild;
                list.appendChild(row);
                syncAdd();
                renumber();
                if (window._markFormDirty) {
                    window._markFormDirty();
                }
                var first = row.querySelector('input');
                if (first) {
                    first.focus();
                }
            });

            list.addEventListener('click', function (e) {
                var button = e.target.closest('[data-contact-remove]');
                if (! button) {
                    return;
                }
                var row = button.closest('.participant-contact');
                if (! row) {
                    return;
                }
                // Focus goes to the next contact shown, or to Add contact, never to the page.
                var next = row.nextElementSibling || row.previousElementSibling;
                if (next && next.classList.contains('is-folded')) {
                    unfoldAll();
                }
                row.remove();
                syncAdd();
                renumber();
                if (window._markFormDirty) {
                    window._markFormDirty();
                }
                var target = next ? next.querySelector('input') : add;
                if (target) {
                    target.focus();
                }
            });

            list.addEventListener('change', function (e) {
                var input = e.target;
                if (! input.matches('[data-contact-organisation]')) {
                    return;
                }
                var value = input.value.trim().toLowerCase();
                var found = organisations.find(function (o) { return o.organisation.toLowerCase() === value; });
                if (! found) {
                    return;
                }
                var row = input.closest('.participant-contact');
                var did = false;
                ['email_address', 'phone', 'website'].forEach(function (field) {
                    var target = row.querySelector('[data-contact-field="' + field + '"]');
                    if (target && ! target.value && found[field]) {
                        target.value = found[field];
                        did = true;
                    }
                });
                if (did && filled) {
                    filled.textContent = filledText;
                }
            });
        }

        var unfold = document.getElementById('participant-contacts-unfold');
        if (unfold) {
            unfold.addEventListener('click', unfoldAll);
        }

        if (form) {
            // A field the browser refuses inside a folded contact would stop Save with nothing
            // on screen: open the fold first.
            form.addEventListener('invalid', function (e) {
                if (e.target.closest && e.target.closest('.participant-contact.is-folded')) {
                    unfoldAll();
                }
            }, true);
            // A save that got past the browser's checks is not "leaving with unsaved changes".
            form.addEventListener('submit', function () {
                document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: true } }));
            });
        }

        var promo = document.getElementById('participant-promo');
        var promoOpen = document.getElementById('participant-promo-open');
        var promoBody = document.getElementById('participant-promo-body');
        if (promoOpen && promoBody && promo) {
            promoOpen.addEventListener('click', function () {
                promoBody.hidden = false;
                promoOpen.remove();
                promo.focus();
            });
        }

        var copy = document.getElementById('participant-promo-copy');
        if (promo && copy) {
            if (! navigator.clipboard) {
                copy.remove();
            } else {
                var copyLabel = copy.textContent;
                copy.addEventListener('click', function () {
                    navigator.clipboard.writeText(promo.value).then(function () {
                        copy.textContent = copy.getAttribute('data-copied');
                        setTimeout(function () { copy.textContent = copyLabel; }, 2000);
                    });
                });
            }
        }
        var fromPage = document.getElementById('participant-promo-from-page');
        if (promo && fromPage) {
            fromPage.addEventListener('click', function () {
                // Text already there is the team's own: asked before it is replaced.
                if (promo.value.trim() !== '' && ! window.confirm(fromPage.getAttribute('data-confirm-text'))) {
                    return;
                }
                promo.value = fromPage.getAttribute('data-text');
                promo.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        // Files, links and photos: a Vue island, mounted only on its own data-vue-root element.
        var config = ParticipantBookingConfig.files;
        var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        var root = document.querySelector('#participant-items-app[data-vue-root]');
        if (! root || typeof Vue === 'undefined') {
            return;
        }

        Vue.createApp({
            data: function () {
                return {
                    config: config,
                    items: config.items.slice(),
                    adding: '',
                    draft: { label: '', url: '', file: null },
                    busy: false,
                    error: '',
                    // Which card the error belongs to ('files' or 'photos'): it is shown there,
                    // beside what went wrong, not at the foot of the page.
                    errorAt: '',
                    announce: '',
                    pending: null,
                    leaving: false,
                };
            },
            computed: {
                files: function () {
                    var pending = this.pending;
                    return this.items.filter(function (i) { return i.kind !== 'photo' && (! pending || pending.item.id !== i.id); });
                },
                photos: function () {
                    var pending = this.pending;
                    return this.items.filter(function (i) { return i.kind === 'photo' && (! pending || pending.item.id !== i.id); });
                },
                labels: function () {
                    return this.adding === 'link' ? this.config.linkLabels : this.config.fileLabels;
                },
            },
            methods: {
                size: function (bytes) {
                    if (bytes >= 1048576) {
                        return (bytes / 1048576).toFixed(1) + ' MB';
                    }
                    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
                },
                host: function (url) {
                    try {
                        return new URL(url).host;
                    } catch (e) {
                        return url;
                    }
                },
                fail: function (where, message) {
                    this.errorAt = where;
                    this.error = message;
                },
                // A live region says a sentence again only when it changes: cleared first.
                say: function (text) {
                    var self = this;
                    self.announce = '';
                    self.$nextTick(function () { self.announce = text; });
                },
                startAdd: function (kind) {
                    var self = this;
                    self.adding = kind;
                    self.error = '';
                    self.draft = { label: '', url: '', file: null };
                    self.$nextTick(function () {
                        var label = document.getElementById('participant-item-label');
                        if (label) {
                            label.focus();
                        }
                    });
                },
                cancelAdd: function () {
                    this.adding = '';
                    this.error = '';
                    this.focusAddLink();
                },
                focusAddLink: function () {
                    this.$nextTick(function () {
                        var button = document.getElementById('participant-add-link');
                        if (button) {
                            button.focus();
                        }
                    });
                },
                pick: function (event) {
                    this.draft.file = event.target.files[0] || null;
                },
                tooLarge: function (file) {
                    return this.config.strings.tooLarge.replace(':name', file.name).replace(':size', this.config.maxLabel);
                },
                // One request. Resolves to { ok, item, error }; it never sets the page's error
                // itself, so a batch can say what failed after the last one.
                send: function (form) {
                    var self = this;
                    self.busy = true;
                    return fetch(self.config.addUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: form,
                        credentials: 'same-origin',
                    }).then(function (response) {
                        return response.json().catch(function () {
                            // A body PHP or the web server refused before the app saw it (413).
                            return { success: false, error: response.status === 413 ? null : self.config.strings.failed, tooLarge: response.status === 413 };
                        });
                    }).then(function (data) {
                        self.busy = false;
                        if (! data.success) {
                            return { ok: false, error: data.error, tooLarge: !! data.tooLarge };
                        }
                        self.items.push(data.item);
                        return { ok: true, item: data.item };
                    }).catch(function () {
                        self.busy = false;
                        return { ok: false, error: self.config.strings.failed };
                    });
                },
                submitItem: function () {
                    var self = this;
                    self.error = '';
                    var label = (self.draft.label || '').trim();
                    if (! label) {
                        self.fail('files', self.config.strings.labelRequired);
                        return;
                    }
                    var form = new FormData();
                    form.append('kind', self.adding);
                    form.append('label', label);
                    if (self.adding === 'link') {
                        form.append('url', (self.draft.url || '').trim());
                    } else {
                        if (! self.draft.file) {
                            self.fail('files', self.config.strings.failed);
                            return;
                        }
                        if (self.draft.file.size > self.config.maxBytes) {
                            self.fail('files', self.tooLarge(self.draft.file));
                            return;
                        }
                        form.append('file', self.draft.file);
                    }
                    var file = self.draft.file;
                    self.send(form).then(function (result) {
                        if (! result.ok) {
                            self.fail('files', result.tooLarge && file ? self.tooLarge(file) : (result.error || self.config.strings.failed));
                            return;
                        }
                        self.adding = '';
                        self.say(self.config.strings.uploaded.replace(':name', label));
                        self.focusAddLink();
                    });
                },
                // Several photos, one after another. Every one that could not be added is named
                // at the end: a later success no longer wipes an earlier failure.
                uploadPhotos: function (event) {
                    var self = this;
                    var files = Array.prototype.slice.call(event.target.files || []);
                    event.target.value = '';
                    self.error = '';
                    var failures = [];
                    var added = [];
                    var chain = Promise.resolve();
                    files.forEach(function (file) {
                        chain = chain.then(function () {
                            if (file.size > self.config.maxBytes) {
                                failures.push(self.tooLarge(file));
                                return null;
                            }
                            var form = new FormData();
                            form.append('kind', 'photo');
                            form.append('file', file);
                            return self.send(form).then(function (result) {
                                if (result.ok) {
                                    added.push(file.name);
                                } else {
                                    failures.push(result.tooLarge ? self.tooLarge(file) : file.name + ': ' + (result.error || self.config.strings.failed));
                                }
                            });
                        });
                    });
                    chain.then(function () {
                        if (failures.length) {
                            self.fail('photos', failures.join(' '));
                        }
                        if (added.length) {
                            self.say(self.config.strings.uploaded.replace(':name', added.join(', ')));
                        }
                    });
                },
                toggleViewers: function (item) {
                    var self = this;
                    var next = ! item.viewers_can_see;
                    item.viewers_can_see = next;
                    var form = new FormData();
                    form.append('viewers_can_see', next ? '1' : '0');
                    fetch(item.update_url, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: form,
                        credentials: 'same-origin',
                    }).then(function (r) { return r.json(); }).then(function (data) {
                        if (! data.success) {
                            item.viewers_can_see = ! next;
                            self.fail('files', data.error || self.config.strings.failed);
                        }
                    }).catch(function () {
                        item.viewers_can_see = ! next;
                        self.fail('files', self.config.strings.failed);
                    });
                },
                // Remove with Undo: the DELETE waits for the undo window to close, so nothing is
                // ever restored on the server. A second remove sends the first one at once.
                // Focus moves to Undo, which is what can be pressed next.
                remove: function (item) {
                    var self = this;
                    if (self.pending) {
                        self.commit();
                    }
                    self.pending = { item: item, at: item.kind === 'photo' ? 'photos' : 'files', timer: setTimeout(function () { self.commit(); }, 6000) };
                    self.$nextTick(function () {
                        if (self.$refs.undoButton) {
                            self.$refs.undoButton.focus();
                        }
                    });
                },
                undo: function () {
                    if (this.pending) {
                        clearTimeout(this.pending.timer);
                        this.pending = null;
                        this.focusAddLink();
                    }
                },
                commit: function () {
                    var self = this;
                    var pending = self.pending;
                    if (! pending) {
                        return;
                    }
                    clearTimeout(pending.timer);
                    // The toast goes with the pending removal: focus moves on before it does.
                    var hadFocus = self.$refs.undoButton && document.activeElement === self.$refs.undoButton;
                    self.pending = null;
                    if (hadFocus && ! self.leaving) {
                        self.focusAddLink();
                    }
                    var index = self.items.findIndex(function (i) { return i.id === pending.item.id; });
                    self.items = self.items.filter(function (i) { return i.id !== pending.item.id; });
                    var putBack = function () {
                        // The page is still here and the item is still on the server: say so,
                        // and show it again where it was.
                        if (self.leaving) {
                            return;
                        }
                        self.items.splice(Math.max(0, Math.min(index, self.items.length)), 0, pending.item);
                        self.fail(pending.at, self.config.strings.removeFailed);
                    };
                    fetch(pending.item.delete_url, {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        credentials: 'same-origin',
                        keepalive: true,
                    }).then(function (response) {
                        // 404: a teammate removed it first, which is what was asked for.
                        if (! response.ok && response.status !== 404) {
                            putBack();
                        }
                    }).catch(putBack);
                },
            },
            mounted: function () {
                var self = this;
                // Leaving the page inside the undo window still removes it.
                window.addEventListener('pagehide', function () {
                    self.leaving = true;
                    self.commit();
                });
            },
        }).mount('#participant-items-app[data-vue-root]');
    });
