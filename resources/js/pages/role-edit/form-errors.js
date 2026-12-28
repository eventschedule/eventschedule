// What keeps the schedule form (role/edit.blade.php) from being saved, and where it is: a save the browser stops
// marks every tab with a field in the way, tells the save bar their names and shows the first; a page the server
// sent back marks the tabs with a message; and a tab put right is let go.

import { toggleSubdomainEdit } from './schedule-url.js';

// The tabs the save bar names after "Check: ...", as it was last told.
let pointedAt = [];
export function pointAt(sectionIds) {
    pointedAt = sectionIds;
    document.dispatchEvent(new CustomEvent('formkit:errors', { detail: { sections: sectionIds } }));
}

// Function to highlight section navigation link
function highlightSectionError(sectionId) {
    if (!sectionId) return;

    const sectionLink = document.querySelector(`.section-nav-link[data-section="${sectionId}"]`);
    if (sectionLink) {
        sectionLink.classList.add('validation-error');
    }
    const mobileHeader = document.querySelector(`.mobile-section-header[data-section="${sectionId}"]`);
    if (mobileHeader) {
        mobileHeader.classList.add('validation-error');
    }
}

// Function to clear section error highlight by section ID
function clearSectionErrorById(sectionId) {
    if (!sectionId) return;

    const sectionLink = document.querySelector(`.section-nav-link[data-section="${sectionId}"]`);
    if (sectionLink) {
        sectionLink.classList.remove('validation-error');
    }
    const mobileHeader = document.querySelector(`.mobile-section-header[data-section="${sectionId}"]`);
    if (mobileHeader) {
        mobileHeader.classList.remove('validation-error');
    }
}

export function init() {
    // Form validation error handling
    const form = document.getElementById('edit-form');
    if (form) {
        // Highlight sections with server-side validation errors
        document.querySelectorAll('.section-content').forEach(section => {
            const hasErrors = section.querySelectorAll('ul.text-red-600, ul.text-red-400').length > 0;
            if (hasErrors) {
                highlightSectionError(section.id);
            }
        });

        // Handle invalid event on ANY required field (including custom fields)
        form.addEventListener('invalid', function(e) {
            const field = e.target;
            const sectionContent = field.closest('.section-content');
            if (sectionContent) {
                highlightSectionError(sectionContent.id);
            }
        }, true); // Use capture phase since invalid doesn't bubble

        // The fields that are in the way of a save, in the page's order.
        //
        // Only the fields of the form's own tabs are checked. The form also wraps things that are
        // not fields of it (the Add Link dialog's address box, the box a sponsor's link is typed
        // in before it is added): a leftover value there used to fail the check with nothing to
        // show, so Save did nothing and said nothing. A control with no name is never sent, so it
        // is never checked.
        // And a field in a closed row, behind the address editor or in a block that is folded
        // away (the gift card settings while gift cards are off) cannot take focus or show its
        // message, which had the same result: whatever holds it is opened first (FormKit.reveal).
        function fieldsInTheWay() {
            return Array.from(form.querySelectorAll('input, select, textarea')).filter(function(field) {
                return field.name && field.closest('.section-content') && field.willValidate && ! field.validity.valid;
            });
        }

        // Form submit handler - check validity before submission.
        form.addEventListener('submit', function(e) {
            const invalidFields = fieldsInTheWay();

            if (invalidFields.length) {
                e.preventDefault();
                e.stopPropagation();

                const firstInvalidField = invalidFields[0];
                const invalidTabs = [];
                invalidFields.forEach(function(field) {
                    const tabId = field.closest('.section-content').id;
                    if (! invalidTabs.includes(tabId)) {
                        invalidTabs.push(tabId);
                        highlightSectionError(tabId);
                    }
                });
                pointAt(invalidTabs);

                window.FormKit.reveal(firstInvalidField);
                const addressEditor = firstInvalidField.closest('#subdomain-edit');
                if (addressEditor && addressEditor.classList.contains('hidden')) {
                    toggleSubdomainEdit();
                }

                setTimeout(() => {
                    firstInvalidField.focus();
                    firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    firstInvalidField.reportValidity();
                }, 100);
            } else {
                pointAt([]);
                document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: true } }));
            }
        });

        // A tab that is pointed at is let go once nothing in it is in the way of a save: its mark, and its name in
        // the bar. Asked of every field of the tab and not of its required ones alone, or an address put right
        // left its tab marked, and "Check: ..." in the bar, for as long as the page was open. A message of the
        // server's is let go by the next change in its tab, as on the event form; what the page writes in its
        // own fields as it starts is no such change. A required field that is emptied points at its tab at once.
        const letGo = function(e) {
            const section = e.target.closest ? e.target.closest('.section-content') : null;
            if (! section || ! window.FormKit.isArmed()) return;
            if (e.target.required && ! e.target.checkValidity()) return;
            const marked = document.querySelector(`.section-nav-link.validation-error[data-section="${section.id}"]`);
            if (! marked && ! pointedAt.includes(section.id)) return;
            if (fieldsInTheWay().some(field => section.contains(field))) return;
            clearSectionErrorById(section.id);
            if (pointedAt.includes(section.id)) {
                pointAt(pointedAt.filter(id => id !== section.id));
            }
        };
        form.addEventListener('input', letGo);
        form.addEventListener('change', letGo);
    }
}
