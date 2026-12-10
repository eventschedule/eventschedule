import { createApp } from 'vue';
import 'flatpickr/dist/flatpickr.min.css';
import AgendaMaker from './components/AgendaMaker.vue';

/**
 * Mounts the free agenda maker on /event-agenda-maker. The host is an element with no Vue
 * markup of its own (its server-rendered content is a no-script note, which the mount replaces),
 * so nothing on the page is compiled as a template.
 */
function mountAgendaMaker() {
    const host = document.querySelector('#event-agenda-maker[data-vue-root]');
    if (!host) {
        return;
    }
    createApp(AgendaMaker).mount(host);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountAgendaMaker);
} else {
    mountAgendaMaker();
}
