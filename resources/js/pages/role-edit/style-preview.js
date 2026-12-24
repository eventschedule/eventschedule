// How the rest of the schedule form tells the Style tab that a field of it has changed (role/edit.blade.php): the
// tab's preview and its pickers are islands of their own (resources/js/style-studio.js), and they hear one event.
// The entry calls watchTheme() where its code stood, in the handler that wires the form; nothing runs when the
// module is loaded.

// The Style tab's preview and pickers are drawn by its islands (resources/js/style-studio.js),
// which read the fields when they hear this. The name is the one a dozen places in this
// page already call whenever a field of the tab has changed; the HTML it used to build by
// joining strings, the schedule's name and the picture addresses among them, is gone.
export function updatePreview() {
    document.dispatchEvent(new CustomEvent('style:sync'));
}

// Re-render preview when dark mode changes
export function watchTheme() {
    new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.attributeName === 'class') {
                updatePreview();
            }
        });
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
}
