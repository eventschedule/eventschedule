// The App Update pages (Admin > System and Settings): the update that is running, watched
// (components/AppUpdateProgress.vue). The page prints the element with what it starts from.
import { createApp } from 'vue';
import AppUpdateProgress from './components/AppUpdateProgress.vue';

const el = document.getElementById('app-update-progress');

if (el) {
    createApp(AppUpdateProgress, JSON.parse(el.dataset.props)).mount(el);
}
