// The calendar's script (resources/views/role/partials/calendar.blade.php and the month partials it
// includes), moved out of the partial's inline <script> blocks into the Vite build
// (docs/REFACTOR_PLAN.md, F3 stage A: a verbatim relocation). One entry serves every page that
// draws the calendar: the dashboard, a schedule's guest page and its embed, and the Schedule and
// Availability tabs.
//
// Every value the server wrote into the old inline code is in ONE nonce'd data island that the
// partial prints itself, window.ScheduleCalendarConfig, so each page's include keeps its own
// parameters (route, tab, category ...) and the partial keeps owning its data. A block the
// partial printed only under a Blade @if runs here only when the island says so.
//
// Load order is part of the behaviour. The partial names this module on the request
// (`page_vite_entries`) and layouts/app prints it in the head, ahead of public/js/searchable-select.js
// and resources/js/app.js (or resources/js/guest.js), so it runs once the page is parsed, after
// every inline script and before those two. A module is strict mode and its top-level names are
// its own: anything another script or a browser test reads by name is put on window explicitly.

const ScheduleCalendarConfig = window.ScheduleCalendarConfig;

// The template picker in the Schedule tab's header ("Use a template"): opened and closed by
// delegated handlers, because its buttons are drawn inside the calendar's Vue app.
if (ScheduleCalendarConfig.templatePicker) {
        function openTemplatePickerModal() {
            var modal = document.getElementById('template-picker-modal');
            if (modal) modal.classList.remove('hidden');
        }
        function closeTemplatePickerModal() {
            var modal = document.getElementById('template-picker-modal');
            if (modal) modal.classList.add('hidden');
        }
        // Capture-phase delegation (replaces inline onclick; the buttons render inside the calendar Vue app).
        document.addEventListener('click', function (e) {
            if (! e.target.closest) return;
            if (e.target.closest('.js-template-picker-open')) { openTemplatePickerModal(); }
            else if (e.target.closest('.js-template-picker-close')) { closeTemplatePickerModal(); }
        }, true);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeTemplatePickerModal();
        });
}
