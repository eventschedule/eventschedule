<?php

namespace App\Http\Controllers;

use App\Actions\Admin\SaveInstallMail;
use App\Http\Requests\SaveInstallMailRequest;
use App\Services\Mail\InstallMailSettings;
use App\Services\Mail\InstallMailTest;
use App\View\Admin\EmailPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * How a selfhost install sends email (/admin/email): an account or a service its admin picks, tried
 * before it is kept (App\Services\Mail\InstallMailSettings). Registered everywhere, and not there on
 * the hosted service or the nexus, whose mail is set up where they are deployed.
 */
class AdminEmailController extends Controller
{
    /** Tests an admin may send in a minute: each one opens a connection and waits for it. */
    private const TESTS_A_MINUTE = 6;

    public function show(Request $request): View
    {
        $this->onlyHere();

        return view('admin.email', (new EmailPage)->load($request->user()));
    }

    /** Try what was typed, and keep it once the mail server has accepted the test. */
    public function save(SaveInstallMailRequest $request, SaveInstallMail $action): RedirectResponse
    {
        $this->onlyHere();

        if ($refused = $this->refused($request)) {
            return $refused;
        }

        // What .env says is used, so there is nothing to save here (the page has no form then).
        if (InstallMailSettings::envSends()) {
            return redirect()->route('admin.email');
        }

        $settings = $request->settings();
        $problem = $action->tryAndKeep($request->user(), $settings, $request->input('password'));
        $with = ['server' => $settings['host'], 'port' => $settings['port'], 'from' => $settings['from_address'], 'provider' => $settings['provider'], 'email' => $request->user()->email];

        return $problem
            ? redirect()->route('admin.email')->withInput($request->except('password'))
                ->with('site_email_problem', ['text' => EmailPage::problem($problem, $with), 'nothing_saved' => true])
            : redirect()->route('admin.email')->with('success', __('messages.site_email_done', $with));
    }

    /** Try what is in force, from .env or from this page. */
    public function test(Request $request, InstallMailTest $test): RedirectResponse
    {
        $this->onlyHere();

        if ($refused = $this->refused($request)) {
            return $refused;
        }

        if (InstallMailSettings::source() === null) {
            return redirect()->route('admin.email');
        }

        return $test->inForce($request->user())
            ? redirect()->route('admin.email')->with('site_email_tested', true)
            : redirect()->route('admin.email')->with('success', __('messages.site_email_test_ok', ['server' => InstallMailTest::server(), 'email' => $request->user()->email]));
    }

    public function forget(Request $request, SaveInstallMail $action): RedirectResponse
    {
        $this->onlyHere();

        if (is_demo_mode()) {
            return redirect()->route('admin.email')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $action->forget($request->user());

        return redirect()->route('admin.email')->with('success', __('messages.site_email_stopped'));
    }

    private function onlyHere(): void
    {
        abort_unless(InstallMailSettings::offered(), 404);
    }

    private function refused(Request $request): ?RedirectResponse
    {
        $key = 'site-email-test:'.$request->user()->id;

        $why = match (true) {
            is_demo_mode() => __('messages.demo_mode_settings_disabled'),
            RateLimiter::tooManyAttempts($key, self::TESTS_A_MINUTE) => __('messages.too_many_attempts'),
            default => null,
        };

        if ($why === null) {
            RateLimiter::hit($key);

            return null;
        }

        return redirect()->route('admin.email')->withInput($request->except('password'))->with('error', $why);
    }
}
