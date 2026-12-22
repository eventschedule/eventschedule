// The schedule form's Feedback row (Engagement > Feedback in role/edit.blade.php): the delay, Show publicly and
// the test button go with the switch, and the line under the delay says when the mail for an event that ends at
// eight in the evening would go out, on the browser's own clock. The test button itself is test-mail.js.
//
// What it starts from is App\View\Schedules\FeedbackEditor's (`feedbackSetup` in the island). The entry calls the
// two where their code stood, at the top level while the module runs; nothing runs when the module is loaded.

export function initSwitch(setup) {
    // Toggle feedback delay dropdown and test button visibility
    var feedbackToggle = document.querySelector('input[name="feedback_enabled"][type="checkbox"]');
    var feedbackDelayWrapper = document.getElementById('feedback-delay-wrapper');
    var feedbackTestWrapper = document.getElementById('feedback-test-wrapper');
    var feedbackPublicWrapper = document.getElementById('feedback-public-wrapper');
    var feedbackDisabled = setup.feedbackDisabled;
    if (feedbackToggle && feedbackDelayWrapper) {
        feedbackToggle.addEventListener('change', function() {
            feedbackDelayWrapper.style.display = (this.checked && !feedbackDisabled) ? '' : 'none';
            if (feedbackTestWrapper) feedbackTestWrapper.style.display = (this.checked && !feedbackDisabled) ? '' : 'none';
            if (feedbackPublicWrapper) feedbackPublicWrapper.style.display = (this.checked && !feedbackDisabled) ? '' : 'none';
        });
    }
}

export function initDelayHint(setup) {
    // Feedback delay hint
    var feedbackDelaySelect = document.getElementById('feedback_delay_hours');
    var feedbackDelayHint = document.getElementById('feedback-delay-hint');
    if (feedbackDelaySelect && feedbackDelayHint) {
        function updateFeedbackHint() {
            var hours = parseInt(feedbackDelaySelect.value);
            var exampleEnd = new Date();
            exampleEnd.setHours(20, 0, 0, 0);
            var sendAt = new Date(exampleEnd.getTime() + hours * 3600000);
            var timeStr = sendAt.toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'});
            var dayNote = sendAt.getDate() !== exampleEnd.getDate() ? (' (+' + Math.ceil(hours / 24) + 'd)') : '';
            feedbackDelayHint.textContent = setup.feedbackDelayHint.replace('__TIME__', timeStr + dayNote);
        }
        updateFeedbackHint();
        feedbackDelaySelect.addEventListener('change', updateFeedbackHint);
    }
}
