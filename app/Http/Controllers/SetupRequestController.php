<?php

namespace App\Http\Controllers;

use App\Actions\Setups\ConfirmSetup;
use App\Actions\Setups\ConfirmSetupInput;
use App\Actions\Setups\SendSetup;
use App\Actions\Setups\SendSetupInput;
use App\Http\Sessions\SignupVisit;
use App\Models\SetupRequest;
use App\Rules\NoFakeEmail;
use App\Rules\NotBlocklisted;
use App\Services\Accounts\Blocklist;
use App\Services\Marketing\HeroExperiment;
use App\Services\Setups\DescribeIt;
use App\Services\Setups\SetupCodes;
use App\Services\Setups\SetupLanguage;
use App\Services\Setups\SetupLimits;
use App\Services\Setups\SetupLinks;
use App\Services\Setups\SetupUploads;
use App\Utils\HoneypotUtils;
use App\Utils\TimezoneUtils;
use App\Utils\TurnstileUtils;
use App\View\Setups\SetupPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Describe it": a visitor says what their schedule should do, and it is set up for them.
 *
 * send() is posted by the homepage, one copy of which is kept at the edge with no session and no
 * token, so it is CSRF-exempt and in CacheableMarketingResponse::STATELESS_ROUTES like the homepage's
 * flyer; who may ask, how often and with what is settled before a file is opened. Everything after it
 * is the request's own page on the app's host, found by its secret: whoever has the link may look, and
 * only the account whose address was confirmed may act (App\Actions\Setups).
 *
 * No answer says why something was not taken, and none says whether an address has an account.
 */
class SetupRequestController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'same-origin'];

    /** The whole post, before it is read: ten pictures as the page shrinks them. */
    private const MAX_BYTES = 19_000_000;

    public function send(Request $request, SendSetup $send): JsonResponse
    {
        if (! DescribeIt::on() || $this->isUnwelcome($request)) {
            return $this->refuse(422, __('messages.describe_wrong'));
        }

        $address = Blocklist::address($request);
        if (SetupLimits::visitorHasHadTheirs($address)) {
            return $this->refuse(429, __('messages.describe_too_many'));
        }
        if (SetupLimits::full()) {
            return $this->refuse(429, __('messages.describe_full'));
        }

        $input = $this->sent($request, $address);
        if (! $this->passesCaptcha($request)) {
            return $this->refuse(422, __('messages.describe_wrong'));
        }
        SetupLimits::count($address);

        try {
            $setup = $send->run($input);
        } catch (ValidationException $e) {
            return $this->refuse(422, collect($e->errors())->flatten()->first());
        } catch (\Throwable $e) {
            report($e);

            return $this->refuse(503, __('messages.describe_wrong'));
        }

        return response()->json(['url' => SetupLinks::page($setup)], 200, self::HEADERS);
    }

    public function show(Request $request, string $secret): Response
    {
        $setup = $this->find($secret);
        app()->setLocale($setup->language_code);

        return response()->view(...SetupPage::for($setup, $request->user(), fromMail: $request->has('mail')))->withHeaders(self::HEADERS);
    }

    /** The code that was mailed, or a press by whoever is signed in with that address already. */
    public function confirm(Request $request, string $secret, ConfirmSetup $confirm): RedirectResponse
    {
        $setup = $this->find($secret);
        app()->setLocale($setup->language_code);
        $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'else' => ['nullable', 'string', 'max:1000'],
        ]);

        $signedIn = $confirm->run($setup, new ConfirmSetupInput(
            code: preg_replace('/\D/', '', $request->string('code')->toString()),
            more: array_values(array_filter([$request->string('else')->trim()->toString()])),
            by: $request->user(),
            ip: Blocklist::address($request),
            // The box stands on one homepage only, and its link may be opened on another device.
            arrival: SignupVisit::read($request, $setup->door === 'words' ? HeroExperiment::DESCRIBE_KEY : null),
        ));
        if ($signedIn?->accountMade) {
            SignupVisit::forgetAttribution();
        }

        return redirect()->to(SetupLinks::page($setup))->withHeaders(self::HEADERS);
    }

    /** The code once more, and to another address when the first was mistyped. */
    public function again(Request $request, string $secret, SetupCodes $codes): RedirectResponse
    {
        $setup = $this->find($secret);
        app()->setLocale($setup->language_code);
        $email = $request->validate(['email' => ['nullable', ...$this->emailRules()]])['email'] ?? null;

        $codes->sendAgain($setup, $email, Blocklist::address($request));

        return redirect()->to(SetupLinks::page($setup))->with('setup_sent', true)->withHeaders(self::HEADERS);
    }

    /** Behind the sign-in page, which brings its visitor back here. */
    public function signIn(string $secret): RedirectResponse
    {
        return redirect()->to(SetupLinks::page($this->find($secret)))->withHeaders(self::HEADERS);
    }

    /** One of the pictures that came with the request, for whoever has its page open. */
    public function picture(Request $request, string $secret, string $picture): StreamedResponse
    {
        $path = SetupUploads::pathOf($this->find($secret), $picture);
        $stream = $path ? rescue(fn () => SetupUploads::disk()->readStream($path)) : null;
        abort_unless((bool) $stream, 404);

        $request->attributes->set('csp_override', "sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, ['Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg', 'X-Content-Type-Options' => 'nosniff'] + self::HEADERS);
    }

    private function find(string $secret): SetupRequest
    {
        // An emptied one (the pruning) has no page left.
        return SetupRequest::where('secret', $secret)->whereNotNull('email')->firstOrFail();
    }

    /** What was posted, as the action takes it. */
    private function sent(Request $request, ?string $address): SendSetupInput
    {
        $request->validate([
            'email' => ['required', ...$this->emailRules()],
            'words' => ['nullable', 'string', 'max:'.DescribeIt::MAX_WORDS, 'required_without:pictures'],
            'pictures' => ['nullable', 'array', 'max:'.DescribeIt::MAX_PICTURES],
            'pictures.*' => ['file', 'max:'.DescribeIt::MAX_PICTURE_KB],
            'door' => ['nullable', 'string', Rule::in(SetupRequest::DOORS)],
            'language' => ['nullable', 'string', 'max:35'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ], ['words.required_without' => __('messages.describe_needs_words')]);

        $pictures = array_values($request->file('pictures') ?? []);
        if (! SetupUploads::areFine($pictures)) {
            throw ValidationException::withMessages(['pictures' => [__('messages.describe_picture_not_opened')]]);
        }

        $words = trim($request->string('words')->toString());

        return new SendSetupInput(
            email: $request->string('email')->trim()->toString(),
            words: $words,
            pictures: $pictures,
            door: $request->string('door')->toString() ?: 'words',
            language: SetupLanguage::of($words, $request->string('language')->toString()),
            timezone: TimezoneUtils::canonicalize($request->string('timezone')->toString()) ?: null,
            address: $address,
        );
    }

    /** @return list<mixed> */
    private function emailRules(): array
    {
        return ['string', 'email', 'max:255', new NoFakeEmail, new NotBlocklisted];
    }

    /** A bot in the hidden field, another site's page posting here, a blocked network, or far too much. */
    private function isUnwelcome(Request $request): bool
    {
        return HoneypotUtils::isTripped($request)
            || ! in_array($request->header('Sec-Fetch-Site', 'same-origin'), ['same-origin', 'same-site'], true)
            || (int) $request->server('CONTENT_LENGTH') > self::MAX_BYTES
            || Blocklist::postRefusal('', $request) !== null;
    }

    private function passesCaptcha(Request $request): bool
    {
        return ! TurnstileUtils::isEnabled() || config('app.is_testing')
            || TurnstileUtils::verify($request->string('cf-turnstile-response')->toString());
    }

    private function refuse(int $status, ?string $message): JsonResponse
    {
        return response()->json(['message' => $message ?: __('messages.describe_wrong')], $status, self::HEADERS);
    }
}
