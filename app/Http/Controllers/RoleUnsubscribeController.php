<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\Mail\UnsubscribeLinks;
use App\Utils\HoneypotUtils;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Leaving a schedule's mail and the platform's: the unsubscribe pages and the one-click
 * unsubscribe. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleUnsubscribeController extends Controller
{
    public function showUnsubscribe(Request $request)
    {
        // The claim invites still link here with an unsigned ?email=. It is not proof of anything,
        // so it only prefills the form; the CSRF-protected button is still what unsubscribes.
        $prefill = null;
        $email = $request->query('email');

        if (is_string($email)) {
            $decoded = base64_decode($email, true);

            if (is_string($decoded) && filter_var($decoded, FILTER_VALIDATE_EMAIL)) {
                $prefill = $decoded;
            }
        }

        return view('role/unsubscribe', ['prefill' => $prefill]);
    }

    public function unsubscribe(Request $request)
    {
        if ($request->has('sig')) {
            // Link-based unsubscription (from email) - verify HMAC
            if (! UnsubscribeLinks::verifyEmailSignature($request->email, $request->sig)) {
                return redirect()->route('role.show_unsubscribe')->with('error', 'Invalid unsubscribe link.');
            }
            $email = base64_decode($request->email);
        } else {
            // Form-based unsubscription (manual entry, CSRF-protected).
            // Honeypot as a ValidationException, not a flash error: the page uses
            // x-auth-layout, which renders only per-field errors.
            if (HoneypotUtils::isTripped($request)) {
                throw ValidationException::withMessages([
                    'email' => __('messages.invalid_request'),
                ]);
            }

            $request->validate(['email' => 'required|email']);
            $email = $request->email;
        }

        $roles = Role::where('email', $email)->get();

        foreach ($roles as $role) {
            $role->is_subscribed = false;
            $role->save();
        }

        // A session flag, not ?email=: the view used to treat the mere presence of ?email= as
        // success, so every unsigned footer link that carried one reported an unsubscribe that
        // never happened.
        return redirect()->route('role.show_unsubscribe')->with('role_unsubscribed', true);
    }

    /**
     * The account-wide opt-out's confirm page. Renders a button and writes nothing; the POST below
     * is what acts. See the route in routes/web/mail-links.php for why a mutating GET is not an option.
     */
    public function showUnsubscribeUser(Request $request)
    {
        $this->applyUnsubscribeLocale($request);

        if (! $this->signedUnsubscribeEmail($request)) {
            return $this->invalidUnsubscribeLink();
        }

        return view('user.unsubscribe', [
            'done' => false,
            'action' => route('user.unsubscribe.confirm', $request->only(['email', 'sig', 'lang'])),
        ]);
    }

    /**
     * Sets users.is_subscribed = false for the signed address. CSRF-exempt, because a mail
     * client's RFC 8058 one-click POST carries no session and no token; the HMAC authorises it.
     * The query string carries email and sig on both paths - the one-click POST goes to the
     * List-Unsubscribe URL itself, and the confirm form posts back to the same URL.
     */
    public function unsubscribeUser(Request $request)
    {
        $this->applyUnsubscribeLocale($request);

        // Only the confirm page renders the field, so a one-click POST never trips it.
        if (HoneypotUtils::isTripped($request)) {
            return $this->invalidUnsubscribeLink();
        }

        $email = $this->signedUnsubscribeEmail($request);

        if (! $email) {
            return $this->invalidUnsubscribeLink();
        }

        User::where('email', $email)->update(['is_subscribed' => false]);

        return view('user.unsubscribe', ['done' => true, 'action' => null]);
    }

    /**
     * A mail client's RFC 8058 one-click POST from a claim invitation or a schedule verification
     * email: stop mailing that schedule contact address. Only a correctly signed address writes
     * anything, which is what makes the CSRF exemption safe. Answers 2xx either way, as the RFC
     * asks, so the response says nothing about which addresses exist.
     */
    public function unsubscribeOneClick(Request $request)
    {
        $email = $this->signedUnsubscribeEmail($request);

        if ($email !== null) {
            foreach (Role::where('email', $email)->get() as $role) {
                $role->is_subscribed = false;
                $role->save();
            }
        }

        return response()->noContent();
    }

    /**
     * The one-click link opened in a browser rather than POSTed by a mail app (List-Unsubscribe
     * without List-Unsubscribe-Post support). A GET must not unsubscribe anyone, since link
     * scanners fetch every URL in a message, so it goes to the unsubscribe page, where the button
     * does it.
     */
    public function showUnsubscribeOneClick(Request $request)
    {
        $email = $request->query('email');

        return redirect()->route('role.show_unsubscribe', is_string($email) ? ['email' => $email] : []);
    }

    /**
     * The decoded address, or null when the link is missing, malformed or not ours.
     *
     * is_string() first: ?email[]= arrives as an array, and verifyEmailSignature() is typed
     * string, so an array would be a TypeError and a 500 rather than a refusal.
     */
    private function signedUnsubscribeEmail(Request $request): ?string
    {
        $email = $request->query('email');
        $sig = $request->query('sig');

        if (! is_string($email) || ! is_string($sig) || ! UnsubscribeLinks::verifyEmailSignature($email, $sig)) {
            return null;
        }

        $decoded = base64_decode($email, true);

        return is_string($decoded) && $decoded !== '' ? $decoded : null;
    }

    /**
     * The link carries the recipient's language. The signature covers only the email, so this is
     * cosmetic and safe to take from the query string.
     */
    private function applyUnsubscribeLocale(Request $request): void
    {
        $lang = $request->query('lang');

        if (is_string($lang) && is_valid_language_code($lang)) {
            app()->setLocale($lang);
        }
    }

    /**
     * Back to the manual form with a field error: x-auth-layout renders per-field errors only, so
     * a session('error') flash - which is what this used to send, in hardcoded English - never
     * reached the screen.
     */
    private function invalidUnsubscribeLink()
    {
        // Carry the language along, or a Hebrew error lands inside an English page.
        // applyUnsubscribeLocale() has already validated it into the app locale.
        return redirect()->route('role.show_unsubscribe', ['lang' => app()->getLocale()])
            ->withErrors(['email' => __('messages.invalid_unsubscribe_link')]);
    }
}
