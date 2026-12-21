// The schedule form's photo gallery (Page content > Gallery in role/edit.blade.php): the gallery editor
// (partials/gallery-editor, window.EsGallery) started as an island of its own inside the form, which is not a
// Vue app, so its hidden gallery_images field is posted with everything else. Every photo is uploaded the moment
// it is added, as a draft; a change marks the Page content tab and redraws the row's line; and Save waits for a
// photo still on its way (the save bar says so), then saves, or, when one could not be uploaded, says so and
// opens Page content > Gallery instead of saving without it.
//
// What it starts from is App\View\Schedules\GalleryEditor's (`gallerySetup` in the island). The entry calls
// init() where this code stood, at the top level while the module runs, so the editor is started and its submit
// listener is added (in the capture phase, ahead of the form's own) in the same order as before; nothing runs
// when the module is loaded. It uses the page's Vue (window.Vue, the global build), as the inline code did.

// The Gallery section's editor, an island of its own inside the form (the page prints it on a
// saved schedule whose plan does not lock the gallery).
export function init(setup) {
    if (setup.galleryOn) {
        (function () {
            var mountEl = document.getElementById('gallery-editor-app');
            var form = document.getElementById('edit-form');

            if (! mountEl || ! form || ! window.EsGallery) {
                return;
            }

            var store = window.EsGallery.createStore({
                uploadUrl: setup.uploadUrl,
                fanPhotosUrl: null,
                target: 'schedule',
                eventHash: null,
                draftToken: setup.draftToken,
                csrf: setup.csrf,
                max: setup.max,
                maxBytes: setup.maxBytes,
                initialImages: setup.initialImages,
                knownIds: setup.knownIds,
                onChange: function () {
                    if (window._markFormDirty) { window._markFormDirty(); }
                    window.FormKit.markDirty('section-page');
                    // The editor fires no input event, so its row's line is drawn again here: on the next
                    // tick, because this runs inside the store's own change and the tiles are redrawn after.
                    if (window.FormKit.refresh) { Vue.nextTick(function () { window.FormKit.refresh(); }); }
                },
            });

            Vue.createApp({
                data: function () {
                    return { galleryStore: store, galleryUnsavedLabel: setup.t.gallery_unsaved_schedule };
                },
            }).component('gallery-editor', window.EsGallery.component).mount(mountEl);
            // From here the tiles on the page are the count, none included (the row's line reads it).
            mountEl.dataset.mounted = '1';

            // Photos still uploading would be missing from what this save commits, so the save waits for
            // them. In the capture phase, so it runs before the form's other submit listeners - the one
            // that clears the leave-page warning and the one that turns every button into "Saving...".
            var waiting = false;
            var finishing = setup.t.gallery_finishing;
            form.addEventListener('submit', function (e) {
                if (store.pendingCount() === 0) {
                    return;
                }

                e.preventDefault();
                e.stopImmediatePropagation();

                if (waiting) {
                    return;
                }

                waiting = true;
                // The save bar's button is Vue's: it is told, never rewritten.
                document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: true, waiting: finishing.replace(':count', store.pendingCount()) } }));

                store.whenIdle().then(function () {
                    waiting = false;
                    document.dispatchEvent(new CustomEvent('formkit:saving', { detail: { saving: false } }));

                    // Some photos did not make it: saving now would leave them out without a word.
                    if (store.failedCount() > 0) {
                        store.reportFailedBeforeSave();
                        var row = document.querySelector('button[aria-controls="page-tab-gallery"]');
                        window.FormKit.showSection('section-page');
                        window.FormKit.openRow('page', 'gallery');
                        if (row) { row.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                        return;
                    }

                    form.requestSubmit();
                });
            }, true);
        })();
    }
}
