// The sign-up form's script on an event page (resources/views/event/rsvp.blade.php, which
// event/show-guest includes where an event takes sign-ups: the form, the guests' own forms, the
// waitlist once the event is full), moved out of the page's inline <script> into the Vite build
// (lane I, the inline script budget: the stage-A recipe of docs/REFACTOR_PLAN.md F1, a verbatim
// relocation). One Vue app (the global build, which the form's head slot loads) over #rsvp-form.
//
// What the server wrote into the old inline code (the form's first values, the event's settings,
// what is left of its places, the phone widget's two settings, the waitlist's address and two
// sentences) is ONE nonce'd data island printed where the script was, window.RsvpFormConfig, read
// where it was read. The phone widget's `@if` is a test of the island (`intlTel` is null when the
// event does not ask for a country code), and the Blade note inside the saved state is a comment.
//
// Load order is part of the behaviour. The view names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js, so it runs once the page is parsed, after every inline script and before
// those two. The inline script stood in the head and only registered a DOMContentLoaded listener;
// the module registers the same listener, still before the event. The listeners now registered
// ahead of it are the page's inline ones, and the one that touches the form (event/show-guest: a
// form that opens with the page hides the panels below it and the phone's bar again) reads only
// the form's own element, which the mount leaves in place. The form tells the page it was shown
// with `event-form-shown` from a timer, after the mount either way. Its names were the listener's own.

const RsvpFormConfig = window.RsvpFormConfig;

    window.addEventListener('DOMContentLoaded', function() {
        if (typeof Vue === 'undefined') return;
        const { createApp, ref } = Vue;

        const app = createApp({
            data() {
                return {
                    hasError: RsvpFormConfig.hasError,
                    createAccount: RsvpFormConfig.createAccount,
                    eventCustomFields: RsvpFormConfig.eventCustomFields,
                    eventCustomValues: RsvpFormConfig.eventCustomValues,
                    eventMultiselectValues: {},
                    name: RsvpFormConfig.name,
                    email: RsvpFormConfig.email,
                    phone: RsvpFormConfig.phone,
                    askPhone: RsvpFormConfig.askPhone,
                    requirePhone: RsvpFormConfig.requirePhone,
                    countryCodePhone: RsvpFormConfig.countryCodePhone,
                    password: RsvpFormConfig.password,
                    turnstileEnabled: RsvpFormConfig.turnstileEnabled,
                    turnstileSiteKey: RsvpFormConfig.turnstileSiteKey,
                    turnstileToken: '',
                    turnstileWidgetId: null,
                    problem: '',
                    isSubmitting: false,
                    rsvpFull: RsvpFormConfig.rsvpFull,
                    showPassword: false,
                    individualTickets: RsvpFormConfig.individualTickets,
                    rsvpQuantity: 1,
                    guests: [],
                    waitlistSubmitting: false,
                    waitlistMessage: '',
                    waitlistSuccess: false,
                    website: '',
                };
            },
            created() {
                Object.entries(this.eventCustomFields).forEach(([key, field]) => {
                    // Every question has an answer from the start: with none a dropdown stood empty,
                    // where its first choice says "Please select". After a refused sign-up the
                    // server hands back what was sent, the ticks of one question as "a, b".
                    const sent = String(this.eventCustomValues[key] ?? '');
                    if (field.type === 'multiselect') {
                        this.eventMultiselectValues[key] = sent.split(',').map(tick => tick.trim()).filter(Boolean);
                    } else {
                        this.eventCustomValues[key] = sent;
                    }
                });
                if (this.hasError) {
                    this.restoreFormState();
                }
            },
            mounted() {
                if (this.turnstileEnabled && this.turnstileSiteKey) {
                    const renderTurnstile = () => {
                        const checkTurnstile = () => {
                            if (typeof turnstile !== 'undefined') {
                                this.turnstileWidgetId = turnstile.render('#turnstile-rsvp-widget', {
                                    sitekey: this.turnstileSiteKey,
                                    size: 'flexible',
                                    'retry': 'auto',
                                    'refresh-expired': 'auto',
                                    callback: (token) => {
                                        this.turnstileToken = token;
                                        this.problem = '';
                                    },
                                    'error-callback': () => {
                                        this.turnstileToken = '';
                                        if (this.turnstileWidgetId !== null && typeof turnstile !== 'undefined') {
                                            turnstile.reset(this.turnstileWidgetId);
                                        }
                                        return true;
                                    },
                                });
                            } else {
                                setTimeout(checkTurnstile, 100);
                            }
                        };
                        checkTurnstile();
                    };
                    const el = document.getElementById('rsvp-form');
                    if (el && el.offsetParent !== null) {
                        renderTurnstile();
                    } else {
                        window.addEventListener('event-form-shown', () => renderTurnstile(), { once: true });
                    }
                }
                if (RsvpFormConfig.intlTel) {
                const initIntlTel = () => {
                    const input = document.getElementById('phone_input');
                    const hidden = document.getElementById('phone_hidden');
                    if (!input || !hidden) return;
                    const iti = window.intlTelInput(input, {
                        utilsScript: RsvpFormConfig.intlTel.utilsScript,
                        initialCountry: RsvpFormConfig.intlTel.initialCountry,
                        separateDialCode: true,
                        strictMode: true,
                        nationalMode: false,
                        autoPlaceholder: 'off',
                    });
                    const vm = this;
                    function updateHidden() {
                        var number = iti.getNumber();
                        hidden.value = number || '';
                        vm.phone = number || '';
                    }
                    input.addEventListener('change', updateHidden);
                    input.addEventListener('input', updateHidden);
                    input.addEventListener('countrychange', updateHidden);
                };
                const phoneEl = document.getElementById('phone_input');
                if (phoneEl && phoneEl.offsetParent !== null) {
                    initIntlTel();
                } else {
                    window.addEventListener('event-form-shown', () => this.$nextTick(() => initIntlTel()), { once: true });
                }
                }
            },
            computed: {
                storageKey() {
                    return 'rsvp_form_' + RsvpFormConfig.eventId;
                },
                hasEventCustomFields() {
                    return this.eventCustomFields && Object.keys(this.eventCustomFields).length > 0;
                },
                showGuestForms() {
                    return this.individualTickets && this.rsvpQuantity > 1;
                },
                maxRsvpQuantity() {
                    const remaining = RsvpFormConfig.rsvpRemaining;
                    const max = remaining !== null ? Math.min(20, remaining) : 20;
                    return Math.max(1, max);
                },
            },
            watch: {
                rsvpQuantity(val) {
                    this.rebuildGuests();
                },
            },
            methods: {
                hideForm() {
                    window.dispatchEvent(new CustomEvent('hide-event-form'));
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                },
                rebuildGuests() {
                    const qty = parseInt(this.rsvpQuantity) || 1;
                    const newGuests = [];
                    for (let i = 0; i < qty; i++) {
                        if (i < this.guests.length) {
                            newGuests.push({ name: this.guests[i].name, email: this.guests[i].email, phone: this.guests[i].phone });
                        } else {
                            newGuests.push({ name: i === 0 ? this.name : '', email: i === 0 ? this.email : '', phone: i === 0 ? this.phone : '' });
                        }
                    }
                    this.guests = newGuests;
                    // Sync guest[0] back to top-level fields when switching to single form
                    if (this.guests.length > 0) {
                        this.name = this.guests[0].name || this.name;
                        this.email = this.guests[0].email || this.email;
                        this.phone = this.guests[0].phone || this.phone;
                    }
                },
                validateForm(e) {
                    if (this.turnstileEnabled && !this.turnstileToken) {
                        e.preventDefault();
                        this.problem = RsvpFormConfig.t.turnstileFailed;
                        this.$nextTick(() => { const el = document.getElementById('rsvp-problem'); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } });
                        return;
                    }
                    this.saveFormState();
                    const url = new URL(window.location);
                    url.searchParams.set('rsvp', 'true');
                    history.replaceState(null, '', url);
                    this.isSubmitting = true;
                },
                saveFormState() {
                    try {
                        const state = {
                            name: this.name,
                            email: this.email,
                            phone: this.phone,
                            rsvpQuantity: this.rsvpQuantity,
                            guests: this.guests.map(g => ({
                                name: g.name,
                                email: g.email,
                                phone: g.phone,
                            })),
                            eventCustomValues: this.eventCustomValues,
                            eventMultiselectValues: this.eventMultiselectValues,
                            createAccount: this.createAccount,
                            // No password: this is written to sessionStorage, where any script on
                            // the page can read it and where it used to outlive a successful
                            // sign-up. It is the one field a person expects to retype.
                        };
                        sessionStorage.setItem(this.storageKey, JSON.stringify(state));
                    } catch (e) {}
                },
                restoreFormState() {
                    try {
                        const raw = sessionStorage.getItem(this.storageKey);
                        if (!raw) return;
                        const state = JSON.parse(raw);
                        sessionStorage.removeItem(this.storageKey);

                        if (state.name) this.name = state.name;
                        if (state.email) this.email = state.email;
                        if (state.phone) this.phone = state.phone;
                        if (state.createAccount !== undefined) this.createAccount = state.createAccount;

                        if (state.eventCustomValues) {
                            Object.assign(this.eventCustomValues, state.eventCustomValues);
                        }
                        if (state.eventMultiselectValues) {
                            Object.assign(this.eventMultiselectValues, state.eventMultiselectValues);
                        }

                        if (state.rsvpQuantity) {
                            this.rsvpQuantity = Math.min(state.rsvpQuantity, this.maxRsvpQuantity);
                        }

                        this.rebuildGuests();

                        if (state.guests && state.guests.length) {
                            state.guests.forEach((saved, i) => {
                                if (i < this.guests.length) {
                                    this.guests[i].name = saved.name || '';
                                    this.guests[i].email = saved.email || '';
                                    this.guests[i].phone = saved.phone || '';
                                }
                            });
                        }

                        if (this.guests.length > 0) {
                            this.name = this.guests[0].name || this.name;
                            this.email = this.guests[0].email || this.email;
                            this.phone = this.guests[0].phone || this.phone;
                        }
                    } catch (e) {}
                },
                joinWaitlist() {
                    if (!this.name.trim() || !this.email.trim() || this.waitlistSubmitting) return;
                    this.waitlistSubmitting = true;
                    this.waitlistMessage = '';

                    fetch(RsvpFormConfig.waitlistUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            event_id: RsvpFormConfig.eventId,
                            event_date: RsvpFormConfig.eventDate,
                            name: this.name.trim(),
                            email: this.email.trim(),
                            website: this.website,
                            lang: RsvpFormConfig.lang,
                        }),
                    })
                    .then(async response => {
                        // A refused field is said in its own words ("Error" was all it said).
                        if (response.status === 422) {
                            return { success: false, message: Object.values((await response.json()).errors)[0][0] };
                        }
                        if (!response.ok) throw new Error('Request failed');
                        return response.json();
                    })
                    .then(data => {
                        this.waitlistSubmitting = false;
                        this.waitlistMessage = data.message;
                        this.waitlistSuccess = data.success;
                    })
                    .catch(() => {
                        this.waitlistSubmitting = false;
                        this.waitlistMessage = RsvpFormConfig.t.error;
                        this.waitlistSuccess = false;
                    });
                },
            },
        }).mount('#rsvp-form[data-vue-root]');
    });
