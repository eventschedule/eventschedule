// The schedule form's default category (Settings > New events in role/edit.blade.php): "Update all events" is
// offered for a category other than the one the page opened with (or gave last), gives it to every event of the
// schedule, and says beside the button how that went.
//
// What it starts from is App\View\Schedules\DefaultCategoryEditor's (`defaultCategorySetup` in the island). The
// entry calls init() where its code stood, in the handler that wires the form's buttons; nothing runs when the
// module is loaded.

export function init(setup) {
    // Default category: show/hide "Update all events" button
    if (setup.roleHasSubdomain) {
    (function() {
        var select = document.getElementById('default_category_id');
        var btn = document.getElementById('update-all-categories-btn');
        var resultSpan = document.getElementById('update-all-categories-result');
        if (!select || !btn) return;

        var originalValue = select.value;

        select.addEventListener('change', function() {
            if (this.value && this.value !== originalValue) {
                btn.style.display = '';
            } else {
                btn.style.display = 'none';
            }
            resultSpan.style.display = 'none';
        });

        btn.addEventListener('click', function() {
            var categoryId = select.value;
            if (!categoryId) return;

            btn.disabled = true;
            var originalText = btn.textContent;
            btn.textContent = '...';
            resultSpan.style.display = 'none';

            fetch(setup.updateAllCategoriesUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': setup.csrfToken
                },
                body: JSON.stringify({ category_id: categoryId })
            })
            .then(function(response) { return response.json(); })
            .then(function(data) {
                resultSpan.textContent = data.message;
                resultSpan.className = data.success ? 'ml-2 text-sm text-green-600 dark:text-green-400' : 'ml-2 text-sm text-red-600 dark:text-red-400';
                resultSpan.style.display = '';
                if (data.success) {
                    originalValue = categoryId;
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
