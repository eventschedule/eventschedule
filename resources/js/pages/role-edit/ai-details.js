// What the AI details dialog (components/ai-generate-modal, printed by role/edit.blade.php) asks of the schedule form and
// hands to it: the name and the words it starts from, which of the two texts are written already, and the short
// description and description it came back with. The dialog calls all three by name on window, so init() puts them
// there; the entry calls it only where the page prints the dialog (`ai` in the island). Nothing runs when the module is
// loaded.

export function init() {
    window.getScheduleDetailsExtraData = function() {
        var descTextarea = document.getElementById('description');
        var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
        return {
            name: document.getElementById('name').value,
            short_description: document.getElementById('short_description').value,
            type: document.querySelector('input[name="type"]') ? document.querySelector('input[name="type"]').value : (document.querySelector('select[name="type"]') ? document.querySelector('select[name="type"]').value : ''),
            description: descValue
        };
    };

    window.getScheduleDetailsCurrentValues = function() {
        var values = [];
        var shortDesc = document.getElementById('short_description');
        if (shortDesc && shortDesc.value.trim()) values.push('short_description');
        var descTextarea = document.getElementById('description');
        var descValue = descTextarea && descTextarea._easyMDE ? descTextarea._easyMDE.value() : (descTextarea ? descTextarea.value : '');
        if (descValue.trim()) values.push('description');
        return values;
    };

    window.handleAiScheduleDetailsResults = function(data) {
        if (data.short_description) {
            var el = document.getElementById('short_description');
            el.value = data.short_description;
            el.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (data.description) {
            var textarea = document.getElementById('description');
            if (textarea._easyMDE) {
                textarea._easyMDE.value(data.description);
            } else {
                textarea.value = data.description;
            }
        }
    };
}
