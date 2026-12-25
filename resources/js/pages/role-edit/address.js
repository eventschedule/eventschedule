// The check of the address on the schedule form (role/edit.blade.php). On a venue's Address tab: View map opens a map
// search for what is typed; Validate asks the server about it and says the answer under the buttons; Accept takes
// that answer into the fields, and marks the tab. Validate and Accept are drawn only where a Google key is set. On
// every schedule: the country the picker shows is written into the field that is posted, as the page gets ready
// (onChangeCountry, which the entry's first DOMContentLoaded handler calls in its place among the others).
//
// What it starts from is App\View\Schedules\AddressCheckEditor's (`addressCheckSetup` in the island). The entry calls
// init() where it wired the three buttons, and keeps window.onValidateClick and window.viewMap for the browser
// tests; nothing runs when the module is loaded.

var setup = null;

export function init(config) {
    setup = config;

    // View map button
    var viewMapBtn = document.getElementById('view_map_button');
    if (viewMapBtn) {
        viewMapBtn.addEventListener('click', function() { viewMap(); });
    }

    // Validate address button
    var validateBtn = document.getElementById('validate_button');
    if (validateBtn) {
        validateBtn.addEventListener('click', function() { onValidateClick(); });
    }

    // Accept address button
    var acceptBtn = document.getElementById('accept_button');
    if (acceptBtn) {
        acceptBtn.addEventListener('click', function(e) { acceptAddress(e); });
    }
}

export function onChangeCountry() {
    var ci = window.getCountryInput('country_code');
    if (ci) {
        var selected = ci.getSelectedCountryData();
        esSetVal(document.getElementById('country_code'), selected.iso2);
    }
}

export function onValidateClick() {
    var answer = document.getElementById('address_response');
    if (answer) {
        answer.textContent = setup.t.searching_u + '...';
    }
    esShow(answer);
    esHide(document.getElementById('accept_button'));
    var ci = window.getCountryInput('country_code');
    var country = ci ? ci.getSelectedCountryData() : null;
    // The server answers 400 to an address it cannot place and to one that is empty but for its country.
    var typed = ['address1', 'city', 'state', 'postal_code'].some(function(id) {
        return String(esVal(document.getElementById(id)) || '').trim() !== '';
    });
    esPost(setup.validateAddressUrl, {
        _token: setup.csrfToken,
        address1: esVal(document.getElementById('address1')),
        city: esVal(document.getElementById('city')),
        state: esVal(document.getElementById('state')),
        postal_code: esVal(document.getElementById('postal_code')),
        country_code: country ? country.iso2 : '',
    }, function(response) {
        var answer = document.getElementById('address_response');
        if (response) {
            var address = response['data']['formatted_address'];
            if (answer && address !== undefined) {
                answer.textContent = address;
            }
            esShow(document.getElementById('accept_button'));
            if (answer) {
                answer.esValidatedAddress = response['data'];
            }
        } else if (answer) {
            answer.textContent = setup.t.address_not_found_u;
        }
    }, function(xhr, status, error) {
        var answer = document.getElementById('address_response');
        if (answer) {
            var unplaced = typed ? setup.t.address_not_found_u : setup.t.please_enter_address_u;
            answer.textContent = xhr && xhr.status === 400 ? unplaced : setup.t.an_error_occurred_u;
        }
    });
}

export function viewMap() {
    var address = [
        esVal(document.getElementById('address1')),
        esVal(document.getElementById('city')),
        esVal(document.getElementById('state')),
        esVal(document.getElementById('postal_code')),
        (window.getCountryInput('country_code') ? window.getCountryInput('country_code').getSelectedCountryData().name : '')
    ].filter(Boolean).join(', ');

    if (address) {
        var url = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address);
        window.open(url, '_blank');
    } else {
        // Said under the address, where the answer goes, and not in a dialog.
        var note = document.getElementById('address_note');
        if (note) {
            note.textContent = setup.t.please_enter_address_u;
        }
        var street = document.getElementById('address1');
        if (street) {
            street.focus();
        }
    }
}

function acceptAddress(event) {
    event.preventDefault();
    var answer = document.getElementById('address_response');
    var validatedAddress = answer ? answer.esValidatedAddress : undefined;
    if (validatedAddress) {
        esSetVal(document.getElementById('address1'), validatedAddress['address1']);
        esSetVal(document.getElementById('city'), validatedAddress['city']);
        esSetVal(document.getElementById('state'), validatedAddress['state']);
        esSetVal(document.getElementById('postal_code'), validatedAddress['postal_code']);
        // The picker writes the country that is posted, and leaves an empty or unknown one alone.
        var ci = window.getCountryInput('country_code');
        if (ci) {
            ci.setCountry(validatedAddress['country']);
        }

        // A field written here fires no input event: the tab is marked by hand, and its
        // line and the save bar follow.
        if (window.FormKit) {
            window.FormKit.markDirty('section-address');
            window.FormKit.refresh();
        }

        // Hide the address response and accept button after accepting
        esHide(answer);
        esHide(document.getElementById('accept_button'));
    }
}
