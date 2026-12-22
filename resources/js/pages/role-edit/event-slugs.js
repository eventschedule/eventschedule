// The schedule form's event URL pattern (Settings > New events in role/edit.blade.php): "Update all events" is
// offered for a pattern other than the one the page opened with (or gave last), gives it to every event of the
// schedule, and says beside the button how that went. default-category.js does the same for the category below it.
//
// What it starts from is App\View\Schedules\EventSlugsEditor's (`eventSlugsSetup` in the island). The entry calls
// init() where its code stood, in the handler that wires the form's buttons; nothing runs when the module is loaded.

export function init(setup) {
    if (setup.roleHasSubdomain) {
    // Slug pattern: show/hide "Update all slugs" button
    (function() {
        var input = document.getElementById('slug_pattern');
        var btn = document.getElementById('update-all-slugs-btn');
        var resultSpan = document.getElementById('update-all-slugs-result');
        if (!input || !btn) return;

        var originalValue = input.value;

        input.addEventListener('input', function() {
            if (this.value !== originalValue) {
                btn.style.display = '';
            } else {
                btn.style.display = 'none';
            }
            resultSpan.style.display = 'none';
        });

        btn.addEventListener('click', function() {
            var pattern = input.value;

            btn.disabled = true;
            var originalText = btn.textContent;
            btn.textContent = '...';
            resultSpan.style.display = 'none';

            fetch(setup.updateAllSlugsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': setup.csrfToken
                },
                body: JSON.stringify({ slug_pattern: pattern })
            })
            .then(function(response) { return response.json(); })
            .then(function(data) {
                resultSpan.textContent = data.message;
                resultSpan.className = data.success ? 'ml-2 text-sm text-green-600 dark:text-green-400' : 'ml-2 text-sm text-red-600 dark:text-red-400';
                resultSpan.style.display = '';
                if (data.success) {
                    originalValue = pattern;
                    btn.style.display = 'none';
                }
            })
            .catch(function(error) {
                resultSpan.textContent = error.message;
                resultSpan.className = 'ml-2 text-sm text-red-600 dark:text-red-400';
                resultSpan.style.display = '';
            })
            .finally(function() {
                btn.disabled = false;
                btn.textContent = originalText;
            });
        });
    })();
    }
}
