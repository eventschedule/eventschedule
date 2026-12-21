// The schedule form's Merge venue section (drawn for a venue nobody has claimed, when the person editing it runs
// another venue): Merge asks for a venue first, then asks the server what the merge would move (the events,
// both names, and the events the two already share) and puts that in its question; yes submits the section's
// own form (#merge-venue-form, outside #edit-form), and a refusal or a failure is said in a message.
//
// What it starts from is App\View\Schedules\MergeVenueEditor's (`mergeVenueSetup` in the island). The entry
// calls init() where this code stood, at the top level while the module runs; nothing runs when the module
// is loaded.

// Merge venue: the preview asked before the merge.
export function init(setup) {
    if (setup.mergeVenueOn) {
        (function() {
            var form = document.getElementById('merge-venue-form');
            var button = document.getElementById('merge-venue-button');
            var select = document.getElementById('merge_target_subdomain');
            if (!form || !button || !select) return;

            button.addEventListener('click', function() {
                var targetSubdomain = select.value;
                if (!targetSubdomain) {
                    alert(setup.t.please_select);
                    return;
                }

                var previewUrl = setup.mergePreviewUrl + encodeURIComponent(targetSubdomain);
                fetch(previewUrl, {
                    headers: { 'Accept': 'application/json' },
                })
                .then(function(res) { return res.json().then(function(body) { return { ok: res.ok, body: body }; }); })
                .then(function(result) {
                    if (!result.ok) {
                        alert(result.body.error || setup.t.an_error_occurred);
                        return;
                    }
                    var msg = setup.t.confirm_merge_venue
                        .replace(':count', result.body.event_count)
                        .replace(':source', result.body.source_name)
                        .replace(':target', result.body.target_name);
                    if (result.body.overlap_count > 0) {
                        msg += '\n\n' + setup.t.merge_overlap_warning
                            .replace(':count', result.body.overlap_count);
                    }
                    if (confirm(msg)) {
                        form.submit();
                    }
                })
                .catch(function() {
                    alert(setup.t.an_error_occurred);
                });
            });
        })();
    }
}
