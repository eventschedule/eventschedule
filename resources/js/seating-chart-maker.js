import { createApp } from 'vue';
import SeatingChartMaker from './components/SeatingChartMaker.vue';

/**
 * Mounts the free seating chart maker on /seating-chart-maker. The host is an element with no Vue
 * markup of its own (its server-rendered content is a no-script note, which the mount replaces),
 * so nothing on the page is compiled as a template.
 */
function mountSeatingChartMaker() {
    const host = document.querySelector('#seating-chart-maker[data-vue-root]');
    if (!host) {
        return;
    }
    createApp(SeatingChartMaker).mount(host);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountSeatingChartMaker);
} else {
    mountSeatingChartMaker();
}
