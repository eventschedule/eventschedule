// The event form's date pickers on the rows of a list (event/edit): a ticket type's sales dates
// and a promo code's expiry. Vue draws the rows and flatpickr the calendars, so a row's field is
// found by its list's class and its place in the list, and the date picked is handed back to the
// row. The form's own script (resources/js/pages/event-edit.js) and the Tickets tab's promo codes
// (EventPromoCodes.vue) share them; the three copies that stood in the form's script are one here
// (docs/REFACTOR_PLAN.md, F1 stage B).

// The date field of one row: the list's class, and the row's place in an attribute of its own.
export function rowDateField(selector, attribute, index) {
    var inputs = document.querySelectorAll(selector);
    var input = null;
    inputs.forEach(function(el) {
        if (el.getAttribute(attribute) == index) input = el;
    });
    return input;
}

// A calendar on a row's date field, opened on the date it holds; a date picked is handed to onPick
// as "Y-m-d". The field it shows takes no keys.
export function initRowDatePicker(input, defaultDate, onPick) {
    if (defaultDate) input.removeAttribute('value');
    var fpLocale = window.flatpickrLocales ? window.flatpickrLocales[window.appLocale] : null;
    var localeConfig = fpLocale ? { locale: fpLocale } : {};
    var f = flatpickr(input, Object.assign({
        allowInput: true,
        enableTime: false,
        altInput: true,
        altFormat: "M j, Y",
        dateFormat: "Y-m-d",
        defaultDate: defaultDate,
        onChange: function(selectedDates, dateStr) {
            onPick(dateStr);
        },
    }, localeConfig));
    if (f._input) f._input.onkeydown = () => false;
}

// A calendar taken off its field. flatpickr's destroy() (4.6.13) leaves the dead instance on the
// field, and a list's pickers are built again only on a field that has none: kept, every row left
// after one was removed had no calendar (b03f7c408).
export function forgetDatePicker(input) {
    if (input._flatpickr) { input._flatpickr.destroy(); input._flatpickr = undefined; }
}
