// The sign-up page of a selfhost install (resources/views/auth/register-selfhost.blade.php): the
// setup wizard in two steps, or its second step alone where the database is already there.
//
// One form holds both steps, so Enter does what the step's own button does. Step 2 is a disabled
// fieldset until the database has answered: a required field that is hidden stops a submit without
// a word. Everything is posted with fetch, so a refusal is said in place and nothing typed is lost,
// the passwords among it (a browser fills neither in again).
//
// The server's words and addresses ride in one island, window.SelfhostSignupConfig.

const config = window.SelfhostSignupConfig;
const form = document.getElementById('selfhost-signup');
const databaseStep = document.getElementById('database-step');
const accountStep = document.getElementById('account-step');
const building = document.getElementById('setup-building');
const byId = (id) => document.getElementById(id);

// Kept in this tab, so a reload does not empty the form. Never a password: those are typed again.
const KEPT = ['database_name', 'database_username', 'database_host', 'database_port', 'name', 'email'];
const KEY = 'es_setup';

const DATABASE_FIELDS = { host: 'database_host', port: 'database_port', database: 'database_name', username: 'database_username', password: 'database_password' };

let step = config.connectsDatabase ? 1 : 2;
let busy = false;
// The tables are all made: a second press posts the form and builds nothing.
let migrated = ! config.connectsDatabase;

function keep() {
    if (! config.connectsDatabase) return;
    try {
        sessionStorage.setItem(KEY, JSON.stringify(Object.fromEntries(KEPT.map((id) => [id, byId(id).value]))));
    } catch (e) { /* a private window: a reload starts over */ }
}

function fillInAgain() {
    try {
        const kept = JSON.parse(sessionStorage.getItem(KEY) || 'null') || {};
        KEPT.forEach((id) => {
            if (typeof kept[id] === 'string' && kept[id] !== '') byId(id).value = kept[id];
        });
    } catch (e) { /* nothing was kept */ }
}

/** What the visitor's own settings say, for the account: its time zone and its language. */
function readBrowser() {
    const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    let language = config.language;
    if (! language) {
        // A browser set to Portugal's Portuguese gets pt-PT (its first Portuguese, when it lists
        // several); every other one its two letters.
        const own = navigator.language || 'en';
        const firstPortuguese = (navigator.languages || [own]).filter((l) => /^pt\b/i.test(l))[0] || '';
        language = /^pt/i.test(own) && /^pt-PT$/i.test(firstPortuguese) ? 'pt-PT' : own.substring(0, 2);
    }
    byId('timezone').value = timezone;
    byId('language_code').value = language;
    // A Google or Facebook sign-up never posts this form: SocialAuthController reads these.
    document.cookie = 'browser_timezone=' + timezone + ';path=/;max-age=3600;SameSite=Lax';
    document.cookie = 'browser_language=' + language + ';path=/;max-age=3600;SameSite=Lax';
}

function show(part) {
    [databaseStep, accountStep, building].forEach((el) => {
        if (el) el.hidden = el !== part;
    });
    window.scrollTo(0, 0);
}

function goTo(next, focus) {
    step = next;
    accountStep.disabled = next !== 2;
    show(next === 1 ? databaseStep : accountStep);
    if (byId('setup-guide-link')) byId('setup-guide-link').hash = next === 1 ? 'database' : 'environment';
    if (focus) byId(focus).focus();
}

/** What is wrong with a field is said in the step's own message, which the field then points at. */
function markWrong(input, messageId) {
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('aria-describedby', [...describedBy(input), messageId].join(' '));
}

function markRight(input) {
    input.removeAttribute('aria-invalid');
    const rest = describedBy(input);
    if (rest.length) {
        input.setAttribute('aria-describedby', rest.join(' '));
    } else {
        input.removeAttribute('aria-describedby');
    }
}

/** What describes the field of itself, its help, without either message. */
function describedBy(input) {
    return (input.getAttribute('aria-describedby') || '').split(' ').filter((id) => id && ! ['database-error', 'setup-error'].includes(id));
}

function say(box, text, title) {
    box.querySelector('[data-text]').textContent = text;
    const heading = box.querySelector('[data-title]');
    if (heading) heading.textContent = title || '';
    box.hidden = ! text;
    if (text) box.scrollIntoView({ block: 'nearest' });
}

/** Posts JSON. Resolves with the status and what was answered, null where that is no JSON. */
function post(url, values) {
    return fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify(values),
    }).then((response) => response.json().catch(() => null).then((data) => ({ status: response.status, ok: response.ok, data })));
}

/** The reasons every address of this page shares. */
function refusedAtTheDoor(status) {
    // The cookie did not come back: the address (setup-address-notice says which), or the page's age.
    if (status === 419) return config.t.expired;
    if (status === 429) return config.t.tooMany;

    return '';
}

// Step 1

function connect() {
    const button = byId('connect-database');
    const label = button.textContent;
    const values = Object.fromEntries(Object.entries(DATABASE_FIELDS).map(([name, id]) => [name, byId(id).value]));

    busy = true;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.textContent = button.dataset.busy;
    say(byId('database-error'), '');
    byId('use-anyway').hidden = true;
    markDatabaseFields([]);

    post(config.urls.test, values).catch(() => ({ data: null })).then(({ status, data }) => {
        if (data && data.success) {
            openAccountStep();
            return;
        }
        refuseDatabase(data && data.error ? data : { error: refusedAtTheDoor(status) || config.t.notTested });
    }).finally(() => {
        busy = false;
        button.disabled = false;
        button.removeAttribute('aria-busy');
        button.textContent = label;
    });
}

function refuseDatabase(answer) {
    // The first of them gets the cursor.
    const asks = { login: ['database_password', 'database_username'], server: ['database_host', 'database_port'] }[answer.reason] || ['database_name'];

    databaseStep.classList.add('is-told');
    say(byId('database-error'), answer.error, answer.title);
    byId('use-anyway').hidden = ! answer.can_continue;
    if (! answer.reason || answer.reason === 'other') return;

    markDatabaseFields(asks);
    if (answer.reason === 'server') byId('database-elsewhere').open = true;
    byId(asks[0]).focus({ preventScroll: true });
}

function markDatabaseFields(ids) {
    Object.values(DATABASE_FIELDS).forEach((id) => {
        if (ids.includes(id)) {
            markWrong(byId(id), 'database-error');
        } else {
            markRight(byId(id));
        }
    });
}

function openAccountStep() {
    goTo(2, 'name');
    // The browser's Back goes to step 1, as the page's own does, and not off the page.
    if (! (history.state && history.state.setupStep === 2)) history.pushState({ setupStep: 2 }, '');
}

// Step 2

function createAccount() {
    busy = true;
    say(byId('setup-error'), '');
    offerLogIn(false);
    clearFieldErrors();
    if (building) {
        showProgress(migrated ? 1 : 0, 1);
        show(building);
        focusTitle(building);
    }
    accountStep.querySelector('button[type="submit"]').disabled = true;

    (migrated ? Promise.resolve() : migrate(-1))
        .then(() => {
            migrated = true;
            return waitForTurnstile();
        })
        .then(signUp)
        .catch(failAccount);
}

/**
 * Builds the database before the form is posted (issue #133).
 *
 * Run inside the one sign-up request, the migrations outlasted a shared host's request timeout and
 * the install ended on a bare 500. They run a slice per request here
 * (RegisteredUserController::migrateForSetup()), so store() finds nothing left to migrate. A slice
 * that fails or is cut off leaves the button live: pressing it again carries on from there.
 */
function migrate(lastCount) {
    const values = Object.fromEntries(Object.values(DATABASE_FIELDS).map((id) => [id, byId(id).value]));

    return post(config.urls.migrate, values).catch(() => {
        throw config.t.interrupted;
    }).then(({ status, ok, data }) => {
        const refused = refusedAtTheDoor(status);
        if (refused) throw refused;
        // Not JSON: the server or a proxy in front of it ended the request.
        if (data === null) throw config.t.interrupted;
        if (! ok) throw data.error || firstOf(data.errors) || config.t.failed;
        if (data.done) {
            showProgress(1, 1);
            return undefined;
        }
        // A slice that moved nothing on would ask again forever.
        if (data.migrated <= lastCount) throw config.t.failed;
        showProgress(data.migrated, data.total);

        return migrate(data.migrated);
    });
}

function showProgress(done, total) {
    const percent = total ? Math.floor((done / total) * 100) : 0;
    const bar = building.querySelector('[role="progressbar"]');
    const doing = percent === 100 ? config.t.creating : config.t.building;
    bar.setAttribute('aria-valuenow', percent);
    // An empty bar looks stuck, and the first slice can take a while.
    bar.firstElementChild.style.width = Math.max(4, percent) + '%';
    byId('setup-percent').textContent = percent + '%';
    if (byId('setup-doing').textContent !== doing) byId('setup-doing').textContent = doing;
}

/** What was pressed is gone with its part of the page: the title of what took its place is read out. */
function focusTitle(part) {
    part.querySelector('h1').focus({ preventScroll: true });
}

/** The widget's token arrives on its own a moment after load; past eight seconds the server answers. */
function waitForTurnstile() {
    const token = () => form.querySelector('input[name="cf-turnstile-response"]')?.value;
    if (! form.querySelector('.cf-turnstile') || token()) return Promise.resolve();

    return new Promise((resolve) => {
        let waited = 0;
        const poll = setInterval(() => {
            waited += 250;
            if (! token() && waited < 8000) return;
            clearInterval(poll);
            resolve();
        }, 250);
    });
}

function signUp() {
    return post(form.action, Object.fromEntries(new FormData(form))).catch(() => {
        throw config.t.wrong;
    }).then(({ status, ok, data }) => {
        if (ok && data && data.redirect) {
            try {
                sessionStorage.removeItem(KEY);
            } catch (e) { /* nothing was kept */ }
            window.location.href = data.redirect;
            return;
        }
        // Each Turnstile token is good for one try.
        if (window.turnstile) window.turnstile.reset();
        if (data && data.errors) throw data.errors;
        throw refusedAtTheDoor(status) || config.t.wrong;
    });
}

/** @param reason a sentence, or the server's messages by field */
function failAccount(reason) {
    busy = false;
    accountStep.querySelector('button[type="submit"]').disabled = false;

    if (typeof reason !== 'object' || reason instanceof Error) {
        goTo(2);
        focusTitle(accountStep);
        say(byId('setup-error'), typeof reason === 'string' ? reason : config.t.wrong);
        return;
    }

    const field = Object.keys(reason)[0];
    if (config.connectsDatabase && Object.values(DATABASE_FIELDS).includes(field)) {
        goTo(1);
        say(byId('database-error'), reason[field][0]);
        markDatabaseFields([field]);
        if (byId(field).closest('details')) byId('database-elsewhere').open = true;
        byId(field).focus({ preventScroll: true });
        return;
    }

    goTo(2);
    // Somebody who has an account already is on the wrong page: the way to the right one, with the address.
    const taken = firstOf({ email: reason.email }) === config.t.taken;
    say(byId('setup-error'), taken ? config.t.hasAccount : firstOf(reason));
    offerLogIn(taken);
    Object.keys(reason).forEach((name) => {
        const input = accountStep.querySelector('[name="' + CSS.escape(name) + '"]:not([type="hidden"])');
        if (input) markWrong(input, 'setup-error');
    });
    const wrong = accountStep.querySelector('[aria-invalid="true"]');
    if (wrong) {
        wrong.focus({ preventScroll: true });
    } else {
        focusTitle(accountStep);
    }
}

function offerLogIn(offered) {
    byId('setup-log-in').hidden = ! offered;
    if (offered) byId('setup-log-in').href = config.urls.login + '?email=' + encodeURIComponent(byId('email').value);
}

function firstOf(errors) {
    return errors ? [].concat(Object.values(errors)[0])[0] : '';
}

function clearFieldErrors() {
    accountStep.querySelectorAll('[aria-invalid="true"]').forEach(markRight);
}

form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (busy) return;
    keep();
    if (step === 1) {
        connect();
    } else {
        createAccount();
    }
});

// The browser cannot point at a field inside a closed row, and then says nothing at all.
form.addEventListener('invalid', (e) => {
    const row = e.target.closest('details');
    if (row) row.open = true;
}, true);

form.addEventListener('input', (e) => {
    markRight(e.target);
    keep();
});

if (config.connectsDatabase) {
    fillInAgain();
    byId('use-anyway').addEventListener('click', openAccountStep);
    byId('setup-back').addEventListener('click', () => history.back());
    window.addEventListener('popstate', () => {
        if (busy) return;
        if (history.state && history.state.setupStep === 2) {
            // Forward again: the database is asked once more, its password may have been changed.
            form.requestSubmit();
        } else {
            goTo(1, 'database_name');
        }
    });
    // A reload of step 2 opens on step 1: the database's password is gone with the page.
    if (history.state && history.state.setupStep === 2) history.replaceState(null, '');
}
readBrowser();
