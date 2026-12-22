import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import pageVue from './tools/vite-page-vue.mjs';

export default defineConfig({
    server: {
        /*
        hmr: {
            host: "192.168.10.10",
        },
        host: "192.168.10.10",
        */
        cors: {
            origin: '*',
        },
        watch: {
            usePolling: true,
        },
    },
    plugins: [
        laravel({
            input: [
                'resources/js/app.js',
                'resources/js/guest.js',
                'resources/js/marketing.js',
                'resources/js/marketing-home.js',
                'resources/js/docs.js',
                'resources/js/newsletter-builder.js',
                'resources/js/color-picker.js',
                'resources/js/app-update.js',
                'resources/js/list-animation-picker.js',
                'resources/js/style-studio.js',
                'resources/js/seating-designer.js',
                'resources/js/seating-picker.js',
                'resources/js/seating-box-office.js',
                'resources/js/vendor-map-admin.js',
                'resources/js/vendor-map-designer.js',
                'resources/js/vendor-map-public.js',
                'resources/js/vendor-map-claim.js',
                'resources/js/agenda-maker.js',
                'resources/js/add-to-calendar.js',
                'resources/js/seating-chart-maker.js',
                'resources/js/flyer-maker.js',
                'resources/js/pages/homepage.js',
                'resources/js/pages/guest-lights.js',
                'resources/js/pages/event-edit.js',
                'resources/js/pages/role-edit.js',
                'resources/js/pages/schedule-calendar.js',
                'resources/js/pages/graphic.js',
                'resources/js/pages/event-import.js',
                'resources/js/pages/analytics.js',
                'resources/js/pages/analytics-realtime.js',
                'resources/js/pages/admin-dashboard.js',
                'resources/js/pages/admin-translations.js',
                'resources/js/pages/admin-translation-suggestions.js',
                'resources/js/pages/admin-users.js',
                'resources/js/pages/appointment-booking.js',
                'resources/js/pages/following.js',
                'resources/js/pages/newsletter-import.js',
                'resources/js/pages/eventbrite-import.js',
                'resources/js/pages/event-rsvp.js',
                'resources/js/pages/participant-booking.js',
                'resources/js/pages/attendee-import.js',
                'resources/js/pages/ticket-scan.js',
                'resources/js/pages/backup-restore.js',
                'resources/js/pages/profile-card.js',
                'resources/js/pages/settings-page.js',
                'resources/js/pages/embed-modal.js',
                'resources/js/pages/sales.js',
                'resources/js/pages/scan-agenda.js',
                'resources/js/pages/appointment-editor.js',
                'resources/js/pages/videos-tab.js',
                //'resources/js/leaflet.js',
                'resources/css/app.css',
                'resources/css/marketing-app.css',
                'resources/css/marketing.css',
                'resources/css/docs.css',
                //'resources/css/leaflet.css',
            ],
            refresh: true,
        }),
        // The event form's components run on the page's own Vue, not npm's.
        pageVue(),
        vue(),
    ],
});
