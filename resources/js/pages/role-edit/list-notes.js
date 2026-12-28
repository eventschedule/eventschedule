// Two notes of the schedule form (Engagement > Mailing list and Settings > Notifications in role/edit.blade.php),
// each about the other's switch.

export function init() {
    // Mailing list and Notifications each say how the other's switch stands: turning off the
    // sign-up panel takes it off the pages and does not stop the emails to the people already on the list.
    function syncListNotes() {
        [['mailing-list-note', 'announce_new_events'], ['announce-list-note', 'show_subscribe_panel']].forEach(function(pair) {
            var note = document.getElementById(pair[0]);
            var text = note ? note.querySelector('[data-note-text]') : null;
            if (text) {
                text.textContent = window.FormKit.on(pair[1]) ? note.dataset.on : note.dataset.off;
            }
        });
    }
    document.addEventListener('change', function(e) {
        if (e.target && (e.target.name === 'announce_new_events' || e.target.name === 'show_subscribe_panel')) {
            syncListNotes();
        }
    });
    // Once at load as well: a browser that restores a form on reload ticks a switch silently.
    syncListNotes();
}
