import { createApp } from 'vue';
import 'flatpickr/dist/flatpickr.min.css';
import AddToCalendarGenerator from './components/AddToCalendarGenerator.vue';

/**
 * Mounts the free add to calendar generator on /add-to-calendar-generator. The host is an element
 * with no Vue markup of its own (its server-rendered content is a no-script note, which the mount
 * replaces), so nothing on the page is compiled as a template.
 */
function mountAddToCalendar() {
    const host = document.querySelector('#add-to-calendar-generator[data-vue-root]');
    if (!host) {
        return;
    }
    createApp(AddToCalendarGenerator).mount(host);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountAddToCalendar);
} else {
    mountAddToCalendar();
}
