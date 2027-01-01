// A form with more fields than this server reads is not sent: the page says so and keeps what was typed.
//
// PHP reads `max_input_vars` fields of a post and drops the rest. The server refuses a form that was
// cut off (App\Http\Middleware\RefuseCutOffForm); asked here first, the person never leaves the page.
// The number and the sentence are in the head of every page of the portal (layouts/app-admin). A page
// without them, and a form sent by script (form.submit() raises no event), is left to the server.
//
// Heard on window in the capture phase, ahead of every other listener: one that ran first could switch
// off the leave-page warning, or show the page as saving.
window.addEventListener('submit', (event) => {
    const meta = document.querySelector('meta[name="form-field-limit"]');
    const limit = Number(meta?.content);
    const form = event.target;

    if (! (limit > 0) || (event.submitter?.formMethod || form.method) !== 'post') {
        return;
    }

    // As PHP counts them: every field that is sent, the button pressed among them, files apart.
    let count = event.submitter?.name ? 1 : 0;
    new FormData(form).forEach((value) => { count += value instanceof File ? 0 : 1; });

    if (count <= limit) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    alert(meta.dataset.message.replace(':count', count).replace(':limit', limit));
}, true);
