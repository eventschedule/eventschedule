// The schedule form's push card (Settings > Notifications in role/edit.blade.php, drawn only where OneSignal is
// set up): the line that says whether this device gets push notifications (on, not yet, or blocked in the
// browser), Enable, which asks the browser and, once it is on, tells the server this device is subscribed, and
// Send test, which asks the server for a test push and says how that went under the buttons. The device is
// asked through window.esPush (partials/onesignal, in the layout's head), and nothing runs without it.
//
// What it starts from is App\View\Schedules\PushEditor's (`pushSetup` in the island). The entry calls init()
// where its code stood, at the top level while the module runs; nothing runs when the module is loaded.

// Push notifications on this device (printed where OneSignal is set up).
export function init(setup) {
    if (setup.pushOn) {
        (function () {
            var statusEl = document.getElementById('push-status');
            var enableBtn = document.getElementById('push-enable-btn');
            var testBtn = document.getElementById('push-test-btn');
            var resultEl = document.getElementById('push-result');
            if (!statusEl || !enableBtn || !window.esPush) return;

            var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            var T = {
                enabled: setup.t.push_enabled_device_u,
                notEnabled: setup.t.push_not_enabled_u,
                blocked: setup.t.push_blocked_u,
                enable: setup.t.push_enable_device_u,
                testSent: setup.t.push_test_sent_u,
                testFailed: setup.t.push_test_failed_u,
            };

            function render(status) {
                statusEl.classList.remove('text-green-600', 'dark:text-green-400', 'text-amber-600', 'dark:text-amber-400', 'text-gray-500', 'dark:text-gray-400');
                if (status === 'enabled') {
                    statusEl.textContent = T.enabled;
                    statusEl.classList.add('text-green-600', 'dark:text-green-400');
                    enableBtn.classList.add('hidden');
                    testBtn.classList.remove('hidden');
                } else if (status === 'blocked') {
                    statusEl.textContent = T.blocked;
                    statusEl.classList.add('text-amber-600', 'dark:text-amber-400');
                    enableBtn.classList.add('hidden');
                    testBtn.classList.add('hidden');
                } else {
                    statusEl.textContent = T.notEnabled;
                    statusEl.classList.add('text-gray-500', 'dark:text-gray-400');
                    enableBtn.classList.remove('hidden');
                    testBtn.classList.add('hidden');
                }
            }

            function post(url) {
                return fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                });
            }

            window.esPush.status().then(render);

            enableBtn.addEventListener('click', function () {
                enableBtn.disabled = true;
                window.esPush.enable().then(function (status) {
                    enableBtn.disabled = false;
                    if (status === 'enabled') {
                        post(setup.pushSubscribeUrl);
                    }
                    render(status);
                });
            });

            testBtn.addEventListener('click', function () {
                testBtn.disabled = true;
                resultEl.classList.add('hidden');
                post(setup.pushTestUrl).then(function (r) {
                    testBtn.disabled = false;
                    resultEl.classList.remove('hidden');
                    if (r.ok) {
                        resultEl.className = 'mt-2 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-800 dark:text-green-200';
                        resultEl.textContent = T.testSent;
                    } else {
                        resultEl.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                        resultEl.textContent = T.testFailed;
                    }
                }).catch(function () {
                    testBtn.disabled = false;
                    resultEl.classList.remove('hidden');
                    resultEl.className = 'mt-2 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-800 dark:text-red-200';
                    resultEl.textContent = T.testFailed;
                });
            });
        })();
    }
}
