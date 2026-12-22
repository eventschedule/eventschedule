// The schedule form's request switches (Engagement > Requests in role/edit.blade.php): accepting requests brings
// its settings; the AI import or booking form choice is there while no account is asked for, and the booking
// form's options with it (always on an event schedule); "Field required" under the phone number only while the
// number is asked for; the approved schedules only while requests wait for approval. An event schedule's row has
// no account, approval or form choice, so each part asks whether it is on the page.
//
// The server draws every section and init() puts away what does not apply, so a refused save comes back right
// with no more than its switches. The entry calls it as the page is ready, ahead of the schedule pickers; nothing
// runs when the module is loaded.

export function init() {
    // Handle accept_requests checkbox
    const acceptRequestsCheckbox = document.querySelector('input[name="accept_requests"][type="checkbox"]');
    const requireAccountSection = document.getElementById('require_account_section');
    const requireApprovalSection = document.getElementById('require_approval_section');
    const requestTermsSection = document.getElementById('request_terms_section');

    if (acceptRequestsCheckbox && requireAccountSection) {
        requireAccountSection.style.display = acceptRequestsCheckbox.checked ? 'block' : 'none';
        acceptRequestsCheckbox.addEventListener('change', function() {
            requireAccountSection.style.display = this.checked ? 'block' : 'none';
        });
    }

    if (acceptRequestsCheckbox && requireApprovalSection) {
        requireApprovalSection.style.display = acceptRequestsCheckbox.checked ? 'block' : 'none';
        acceptRequestsCheckbox.addEventListener('change', function() {
            requireApprovalSection.style.display = this.checked ? 'block' : 'none';
        });
    }

    if (acceptRequestsCheckbox && requestTermsSection) {
        requestTermsSection.style.display = acceptRequestsCheckbox.checked ? 'block' : 'none';
        acceptRequestsCheckbox.addEventListener('change', function() {
            requestTermsSection.style.display = this.checked ? 'block' : 'none';
        });
    }

    const eventRequestFormSection = document.getElementById('event_request_form_section');
    const requireAccountCheckbox = document.querySelector('input[name="require_account"][type="checkbox"]');
    if (acceptRequestsCheckbox && eventRequestFormSection) {
        function toggleEventRequestForm() {
            const show = acceptRequestsCheckbox.checked && !(requireAccountCheckbox && requireAccountCheckbox.checked);
            eventRequestFormSection.style.display = show ? 'block' : 'none';
        }
        toggleEventRequestForm();
        acceptRequestsCheckbox.addEventListener('change', toggleEventRequestForm);
        if (requireAccountCheckbox) {
            requireAccountCheckbox.addEventListener('change', toggleEventRequestForm);
        }
    }

    // The nested "required" row only makes sense while the phone field is asked for at all.
    // Its own listener, not toggleBookingFormSection() below: that one governs the whole
    // section and is bound to accept_requests / require_account / the form radios.
    const bookingAskPhone = document.getElementById('booking_ask_phone');
    const bookingRequirePhoneRow = document.getElementById('booking-require-phone-row');
    if (bookingAskPhone && bookingRequirePhoneRow) {
        bookingAskPhone.addEventListener('change', function () {
            bookingRequirePhoneRow.classList.toggle('hidden', !bookingAskPhone.checked);
        });
    }

    // The booking form options only matter while guests get the booking form: always on a
    // talent, otherwise with Require Account off and Booking Form picked (RoleController::request()).
    // Hidden, the section still posts its values, so they are saved back unchanged.
    const bookingFormSection = document.getElementById('booking_form_section');
    if (acceptRequestsCheckbox && bookingFormSection) {
        // With Require Account off the booking form is in use on either choice: picked, or
        // behind "Fill in the details yourself" under the AI box (BookingForm::bookingFormOpens()).
        function toggleBookingFormSection() {
            const usesBookingForm = bookingFormSection.dataset.alwaysBooking === '1'
                || !(requireAccountCheckbox && requireAccountCheckbox.checked);
            bookingFormSection.style.display = acceptRequestsCheckbox.checked && usesBookingForm ? 'block' : 'none';
        }
        toggleBookingFormSection();
        acceptRequestsCheckbox.addEventListener('change', toggleBookingFormSection);
        if (requireAccountCheckbox) {
            requireAccountCheckbox.addEventListener('change', toggleBookingFormSection);
        }
        document.querySelectorAll('input[name="event_request_form"]').forEach(function (radio) {
            radio.addEventListener('change', toggleBookingFormSection);
        });
    }

    const requireApprovalCheckbox = document.querySelector('input[name="require_approval"][type="checkbox"]');
    const approvedSubdomainsSection = document.getElementById('approved_subdomains_section');

    if (acceptRequestsCheckbox && requireApprovalCheckbox && approvedSubdomainsSection) {
        function toggleApprovedSubdomains() {
            approvedSubdomainsSection.style.display = (acceptRequestsCheckbox.checked && requireApprovalCheckbox.checked) ? 'block' : 'none';
        }
        toggleApprovedSubdomains();
        acceptRequestsCheckbox.addEventListener('change', toggleApprovedSubdomains);
        requireApprovalCheckbox.addEventListener('change', toggleApprovedSubdomains);
    }
}
