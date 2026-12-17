// The schedule form's two test mail buttons: "Send test email" under Integrations > Email settings
// (drawn on hosted only, for a saved schedule: it sends a mail through the settings as typed, so
// nothing has to be saved first) and "Send test feedback email" under Engagement > Feedback (it asks
// first, then sends a sample feedback request to the person signed in). Each posts to the schedule's
// own address and says what happened in the line under it.
//
// What they start from is App\View\Schedules\TestMailButtons's (`testMailSetup` in the island): the
// two addresses (null for a schedule not saved yet, so neither button does anything), the page's
// token, the question and the words. The entry calls each init from the DOMContentLoaded handler
// that ran its code before, so the two are wired in the order they were. Nothing here runs when the
// module is loaded.

export function initTestEmail(setup) {
    const sendTestEmailBtn = document.getElementById('send-test-email-btn');
    const testEmailResult = document.getElementById('test-email-result');
    
    const testEmailUrl = setup.testEmailUrl;
    
    if (sendTestEmailBtn && testEmailResult && testEmailUrl) {
        sendTestEmailBtn.addEventListener('click', function() {
            const fromAddressInput = document.getElementById('email_settings_from_address');
            const email = fromAddressInput ? fromAddressInput.value.trim() : '';
            
            if (!email) {
                testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testEmailResult.textContent = setup.t.please_enter_from_address_u;
                testEmailResult.classList.remove('hidden');
                return;
            }
            
            // Validate email format
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testEmailResult.textContent = setup.t.invalid_email_address_u;
                testEmailResult.classList.remove('hidden');
                return;
            }
            
            const emailSettings = {
                host: document.getElementById('email_settings_host')?.value.trim() || '',
                port: document.getElementById('email_settings_port')?.value.trim() || '',
                encryption: document.getElementById('email_settings_encryption')?.value.trim() || '',
                username: document.getElementById('email_settings_username')?.value.trim() || '',
                password: document.getElementById('email_settings_password')?.value.trim() || '',
                from_address: email,
                from_name: document.getElementById('email_settings_from_name')?.value.trim() || ''
            };
            
            // Remove empty values
            Object.keys(emailSettings).forEach(key => {
                if (emailSettings[key] === '') {
                    delete emailSettings[key];
                }
            });
            
            // Disable button and show loading
            sendTestEmailBtn.disabled = true;
            sendTestEmailBtn.textContent = setup.t.sending_u + '...';
            testEmailResult.classList.add('hidden');
            
            // Send AJAX request
            fetch(testEmailUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': setup.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    email: email,
                    email_settings: emailSettings
                })
            })
            .then(response => response.json())
            .then(data => {
                sendTestEmailBtn.disabled = false;
                sendTestEmailBtn.textContent = setup.t.send_test_email_u;
                
                if (data.success) {
                    testEmailResult.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
                    testEmailResult.textContent = data.message || setup.t.test_email_sent_u;
                } else {
                    testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                    testEmailResult.textContent = data.error || setup.t.failed_to_send_test_email_u;
                    if (data.details) {
                        testEmailResult.textContent += '\n\n' + data.details;
                        testEmailResult.style.whiteSpace = 'pre-wrap';
                    }
                }
                testEmailResult.classList.remove('hidden');
            })
            .catch(error => {
                sendTestEmailBtn.disabled = false;
                sendTestEmailBtn.textContent = setup.t.send_test_email_u;
                testEmailResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testEmailResult.textContent = setup.t.failed_to_send_test_email_u;
                testEmailResult.classList.remove('hidden');
                console.error('Error:', error);
            });
        });
    }
}

export function initTestFeedback(setup) {
    const sendTestFeedbackBtn = document.getElementById('send-test-feedback-btn');
    const testFeedbackResult = document.getElementById('test-feedback-result');

    const testFeedbackUrl = setup.testFeedbackUrl;

    if (sendTestFeedbackBtn && testFeedbackResult && testFeedbackUrl) {
        sendTestFeedbackBtn.addEventListener('click', function() {
            if (!confirm(setup.feedbackTestConfirm)) {
                return;
            }

            sendTestFeedbackBtn.disabled = true;
            sendTestFeedbackBtn.style.opacity = '0.5';
            testFeedbackResult.classList.add('hidden');

            fetch(testFeedbackUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': setup.csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.json().then(data => ({ok: response.ok, data})))
            .then(({ok, data}) => {
                sendTestFeedbackBtn.disabled = false;
                sendTestFeedbackBtn.style.opacity = '';

                if (ok && data.success) {
                    testFeedbackResult.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
                    testFeedbackResult.textContent = data.message;
                } else {
                    testFeedbackResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                    testFeedbackResult.textContent = data.error || setup.t.test_email_failed;
                    if (data.details) {
                        testFeedbackResult.textContent += '\n\n' + data.details;
                        testFeedbackResult.style.whiteSpace = 'pre-wrap';
                    }
                }
                testFeedbackResult.classList.remove('hidden');
            })
            .catch(error => {
                sendTestFeedbackBtn.disabled = false;
                sendTestFeedbackBtn.style.opacity = '';
                testFeedbackResult.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                testFeedbackResult.textContent = setup.t.test_email_failed;
                testFeedbackResult.classList.remove('hidden');
            });
        });
    }
}
