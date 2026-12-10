import { createApp } from 'vue';
import 'flatpickr/dist/flatpickr.min.css';
import FlyerMaker from './components/FlyerMaker.vue';

/**
 * Mounts the free flyer maker on /event-flyer-maker. The host is an element with no Vue markup of
 * its own (its server-rendered content is a no-script note, which the mount replaces), so nothing
 * on the page is compiled as a template. The two values it needs from the server ride in data-*
 * attributes: where this site keeps its fonts, and the app's languages for the date.
 */
function mountFlyerMaker() {
    const host = document.querySelector('#event-flyer-maker[data-vue-root]');
    if (!host) {
        return;
    }
    let languages = [];
    try {
        languages = JSON.parse(host.dataset.languages || '[]');
    } catch (e) {
        languages = [];
    }
    createApp(FlyerMaker, { fontBase: host.dataset.fontBase || '/vendor/fonts', languages }).mount(host);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountFlyerMaker);
} else {
    mountFlyerMaker();
}
