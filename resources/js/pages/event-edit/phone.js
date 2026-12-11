// The event form's phone fields (event/edit): intl-tel-input on a field found by its id, kept in a
// map by that id so that it is wired once and can be unwired. The form's own script
// (resources/js/pages/event-edit.js) wires the venue's, and its Lineup (EventLineup.vue) the add
// form's and each row's; they moved here as they stood (docs/REFACTOR_PLAN.md, F1 stage B), each
// caller handing in its own map.
const EventEditConfig = window.EventEditConfig;

export function initPhoneInput(instances, inputId, callback, initialValue) {
    var input = document.getElementById(inputId);
    if (!input || instances[inputId]) return;
    var iti = window.intlTelInput(input, {
      utilsScript: EventEditConfig.utilsScript,
      initialCountry: EventEditConfig.initialCountry,
      separateDialCode: true,
      strictMode: true,
      nationalMode: false,
      autoPlaceholder: 'off',
    });
    var wrapper = input.closest('.iti');
    if (wrapper) {
      wrapper.style.setProperty('display', 'block', 'important');
      wrapper.style.setProperty('width', '100%', 'important');
    }
    if (initialValue) {
      iti.setNumber(initialValue);
    }
    var updateFn = function() {
      callback(iti.getNumber() || '');
    };
    input.addEventListener('change', updateFn);
    input.addEventListener('input', updateFn);
    input.addEventListener('countrychange', updateFn);
    instances[inputId] = { iti: iti, updateFn: updateFn };
}

export function destroyPhoneInput(instances, inputId) {
    var instance = instances[inputId];
    if (instance) {
      var input = document.getElementById(inputId);
      if (input && instance.updateFn) {
        input.removeEventListener('change', instance.updateFn);
        input.removeEventListener('input', instance.updateFn);
        input.removeEventListener('countrychange', instance.updateFn);
      }
      instance.iti.destroy();
      delete instances[inputId];
    }
}
