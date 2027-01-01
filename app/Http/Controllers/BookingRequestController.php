<?php

namespace App\Http\Controllers;

use App\Actions\Events\SubmitBookingRequest;
use App\Actions\Events\SubmitBookingRequestInput;
use App\Exceptions\EventCreationLimitException;
use App\Http\Controllers\Traits\SpeaksRequestLanguage;
use App\Models\Role;
use App\Models\User;
use App\Services\Analytics\RequestFormFunnel;
use App\Services\Mail\InstallMail;
use App\Services\Schedules\BookingForm;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Schedules\ScheduleLimits;
use App\Support\GuestAccountDoor;
use App\Support\GuestVisits;
use App\Utils\HoneypotUtils;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Request;

/**
 * The booking request form: a visitor asks a schedule for a date, with the questions its owner
 * chose (Engagement > Requests), and may make an account beside it.
 */
class BookingRequestController extends Controller
{
    use SpeaksRequestLanguage;

    public function showBookingRequest(Request $request, $subdomain)
    {
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (! (new BookingForm($role))->bookingFormOpens() || ! (new ScheduleAccess($role))->acceptEventRequests()) {
            abort(404);
        }

        // A venue or curator that requires an account never shows guests this form -
        // RoleGuestController::request() sends them through sign-up instead - so a typed or stale link
        // takes the same route. Before the session writes below, which would label the pending
        // request as a booking-form one. ?lang= can arrive as an array, so narrow it first.
        if (! auth()->check() && (new BookingForm($role))->bookingFormRequiresAccount()) {
            $lang = is_string($request->lang) && is_valid_language_code($request->lang) ? $request->lang : null;

            return redirect(route('role.request', array_filter([
                'subdomain' => $role->subdomain,
                'lang' => $lang,
            ])));
        }

        if (! auth()->check()) {
            session()->put('pending_request', $subdomain);
            session()->put('pending_request_form', 'booking');
        }

        if ($elsewhere = $this->speakRequestLanguage($role, $request->lang)) {
            return $elsewhere;
        }

        RequestFormFunnel::count('booking_request_views', 'booking_request_view', GuestVisits::of($request));

        return view('event.booking-request', [
            'role' => $role,
            // Offer an account only where creating one can succeed: GuestAccountService::createAtOnce() refuses on
            // a selfhost that has not opened registration.
            // ...and where its address can be proved. On hosted that is the emailed code, whose bot
            // check is registered for our own hosts: on a schedule's custom domain it cannot run,
            // so the form there takes requests without offering an account.
            'offerAccount' => ! auth()->check() && public_registration_enabled()
                && ! (config('app.hosted') && $request->attributes->get('custom_domain_host')),
            'requiredFields' => (new BookingForm($role))->bookingFormRequiredFields(),
            'allowOnline' => (new BookingForm($role))->bookingFormAllowsOnline(),
            'askPhone' => (new BookingForm($role))->bookingFormAsksPhone(),
        ]);
    }

    public function bookingRequest(Request $request, $subdomain)
    {
        // Honeypot. Before the cap check and before the account below, so a bot
        // can neither burn the schedule's daily allowance nor mint an account. The form posts
        // over fetch and reads a JSON body: a redirect would be followed to an HTML page it cannot
        // parse, leaving only the generic error, so answer in kind (as guestImport() does).
        if (HoneypotUtils::isTripped($request)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('messages.invalid_request')], 422);
            }

            return back()->withInput()->with('error', __('messages.invalid_request'));
        }

        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (! (new BookingForm($role))->bookingFormOpens() || ! (new ScheduleAccess($role))->acceptEventRequests()) {
            abort(403, __('messages.not_authorized'));
        }

        // Anti-abuse: this guest vector writes an event directly (bypassing SaveEvent),
        // so it enforces the daily creation cap itself. Guests key on the target schedule's cap.
        if (! (new ScheduleLimits($role))->canCreateEvent(auth()->user())) {
            throw new EventCreationLimitException;
        }

        $isGuest = ! auth()->check();
        $creatingAccount = $isGuest && $request->boolean('create_account');
        $allowOnline = (new BookingForm($role))->bookingFormAllowsOnline();
        $askPhone = (new BookingForm($role))->bookingFormAsksPhone();

        $rules = $this->bookingRules($role, $isGuest, $creatingAccount, $allowOnline, $askPhone);

        // Custom fields the schedule opted to ask here. The page posts JSON (and once posted
        // FormData): either way a multiselect already arrives as an array and needs no normalizing.
        $requestCustomFields = $role->isPro() ? (new ScheduleCustomFields($role))->getRequestFormCustomFields() : [];
        $customFieldAttributes = [];
        if ($requestCustomFields) {
            $rules = array_merge($rules, (new ScheduleCustomFields($role))->getEventCustomFieldValidationRules($requestCustomFields));
            $customFieldAttributes = (new ScheduleCustomFields($role))->getEventCustomFieldValidationAttributes($requestCustomFields, forGuest: true);
        }

        $validator = $this->bookingValidator($request, $role, $rules, $customFieldAttributes, $allowOnline);

        $validator->validate();

        // Handle user creation if requested
        if ($creatingAccount) {
            $this->createBookingAccount($request, $role);
        }

        $user = auth()->user();

        // Everything from the place it names to the schedule's curators is SubmitBookingRequest's;
        // the session, the funnel and the answer are this door's.
        $filed = app(SubmitBookingRequest::class)->handle($this->bookingRequestInput($request, $role, $user, $requestCustomFields));

        // Clear the pending request session
        session()->forget('pending_request');
        session()->forget('pending_request_allow_guest');
        session()->forget('pending_request_form');

        RequestFormFunnel::count('booking_request_submissions', 'booking_request_submission', GuestVisits::of($request, document: true));

        return response()->json([
            'success' => true,
            // live: on the schedule now. pending: waiting for the schedule's answer.
            'status' => $filed->isAccepted ? 'live' : 'pending',
            // Whether an answer will be emailed by the app (EventAccepted / EventDeclined go to an
            // account, never to a typed contact address: see RequestDecisionNotice::recipient()).
            'emails_you' => ! $filed->isGuestSubmission && InstallMail::sends(),
            'message' => __('messages.booking_request_submitted'),
            // For a page loaded before this answer had a status: it still goes somewhere.
            'redirect_url' => $role->getGuestUrl(),
        ]);
    }

    /**
     * What the booking form asks of this visitor: the schedule's own choices of what is required,
     * the guest's contact details, and the account they asked for.
     */
    private function bookingRules(Role $role, bool $isGuest, bool $creatingAccount, bool $allowOnline, bool $askPhone): array
    {
        // The default fields are optional unless the owner required them (Engagement > Requests).
        // One thing overrides that: an event that will appear at once is a public listing the
        // moment it is sent, so it needs a name and a time whatever was left optional for requests
        // the owner reads first. It used to go up as "Booking Request", with no date.
        $appearsAtOnce = (new ScheduleAccess($role))->autoAcceptsEventFrom(auth()->user());
        $presence = fn (string $field) => ((new BookingForm($role))->bookingFormRequires($field) || ($appearsAtOnce && in_array($field, ['event_name', 'date_time'], true)))
            ? 'required'
            : 'nullable';

        $rules = [
            'event_name' => [$presence('event_name'), 'string', 'max:255'],
            // starts_at is only built from a date AND a time (below), so each needs the other or the
            // date is silently dropped. date_format rather than date: the date rule also passes
            // "15-09-2026", which createFromFormat('Y-m-d H:i') then throws on.
            'date' => [$presence('date_time'), 'required_with:start_time', 'date_format:Y-m-d'],
            'start_time' => [$presence('date_time'), 'required_with:date', 'required_with:end_time', 'date_format:H:i'],
            // Optional, and only ever the length of the event: it is stored as a duration.
            'end_time' => ['nullable', 'date_format:H:i'],
            'description' => [$presence('description'), 'string', 'max:5000'],
            'is_online' => ['nullable'],
            'venue_name' => ['nullable', 'string', 'max:255'],
            'venue_country_code' => ['nullable', 'string', 'max:2'],
            'venue_address1' => ['nullable', 'string', 'max:255'],
            'venue_city' => ['nullable', 'string', 'max:255'],
            'venue_state' => ['nullable', 'string', 'max:255'],
            'venue_postal_code' => ['nullable', 'string', 'max:20'],
        ];

        // With Online switched off the form has no URL field and nothing posted here is used.
        if ($allowOnline) {
            $rules['event_url'] = ['nullable', 'url', 'max:500'];
        }

        // Outside the $isGuest branch below, deliberately: the form asks a signed-in visitor for a
        // phone too, because their account supplies a name and an email but never this. A
        // requirement the form cannot ask for is a requirement that cannot be met.
        if ($askPhone) {
            $rules['contact_phone'] = [$presence('phone'), 'string', 'max:255'];
        }

        if ($isGuest) {
            $rules['contact_name'] = ['required', 'string', 'max:255'];
            $rules['contact_email'] = ['required', 'string', 'email', 'max:255'];

            // showBookingRequest() already sends these guests to sign up. This catches a page that
            // was open when the owner switched Require Account on, and a direct post.
            //
            // The same rule where nobody owns the schedule: an anonymous request is filed under the
            // owner (events.user_id is NOT NULL), and a placeholder nobody has claimed has none to
            // stand in, so its form's optional account is required. It used to be a server error.
            if ((new BookingForm($role))->bookingFormRequiresAccount() || ! $role->user) {
                $rules['create_account'] = ['accepted'];
            }

            // In the same pass as the event fields, so a request that fails validation never leaves
            // an account behind. GuestAccountService::createAtOnce() re-checks the password and the email.
            if ($creatingAccount) {
                $rules['password'] = ['required', 'string', 'min:8'];
                $rules['terms'] = ['accepted'];
            }
        }

        return $rules;
    }

    /**
     * The validator for those rules, with the form's words for each field and the place a request
     * must name where the schedule asks for one.
     */
    private function bookingValidator(Request $request, Role $role, array $rules, array $customFieldAttributes, bool $allowOnline): Validator
    {
        $validator = validator($request->all(), $rules, [
            // "Reload" where the owner turned Require Account on, because the reloaded page sends
            // the visitor to sign up. A placeholder's page cannot, so there the form's own account
            // option is the way through.
            'create_account.accepted' => __((new BookingForm($role))->bookingFormRequiresAccount()
                ? 'messages.booking_request_account_required'
                : 'messages.request_needs_account'),
        ], array_merge([
            'event_name' => __('messages.event_name'),
            'date' => __('messages.date'),
            'start_time' => __('messages.start_time'),
            'end_time' => __('messages.end_time'),
            'description' => __('messages.description'),
            'venue_name' => __('messages.venue_name'),
            'event_url' => __('messages.event_url'),
            'contact_name' => __('messages.name'),
            'contact_email' => __('messages.email'),
            'contact_phone' => __('messages.phone'),
            'password' => __('messages.password'),
            'terms' => __('messages.terms_of_service'),
        ], $customFieldAttributes));

        // Satisfied by any venue detail, or by the Online box where the form offers it. The page
        // clears the venue fields when In person is unticked, so a venue detail means in person.
        // Never asked on a venue schedule, which is its own location (see bookingFormRequires()).
        if ((new BookingForm($role))->bookingFormRequires('location')) {
            $validator->after(function ($validator) use ($request, $allowOnline) {
                $hasVenue = $request->filled('venue_name') || $request->filled('venue_address1') || $request->filled('venue_city');

                if (! $hasVenue && ! ($allowOnline && $request->boolean('is_online'))) {
                    $validator->errors()->add('location', __($allowOnline ? 'messages.booking_location_required' : 'messages.booking_venue_required'));
                }
            });
        }

        return $validator;
    }

    /**
     * The account a guest asked for, made from the contact fields they typed, and signed in: with
     * the emailed code where sign-up asks for one, at once elsewhere.
     */
    private function createBookingAccount(Request $request, Role $role): void
    {
        if (! $request->has('name') || ! $request->input('name')) {
            $request->merge(['name' => $request->input('contact_name')]);
        }
        if (! $request->has('email') || ! $request->input('email')) {
            $request->merge(['email' => $request->input('contact_email')]);
        }

        if (config('app.hosted')) {
            // Where sign-up and the submit page ask for the emailed code, so does this form
            // (GuestAccountService::createWithCode() checks it, hosted and not under test, exactly as the
            // submit page's account does). It used to make the account on the spot and mail a
            // link afterwards: anyone could register an address that was not theirs, and the
            // person signed in "unverified" was sent to the verify-your-email wall instead of
            // the page they were promised.
            $request->merge([
                'account_name' => $request->input('name'),
                'account_email' => $request->input('email'),
                'account_password' => $request->input('password'),
            ]);
            GuestAccountDoor::makeWithCode($request, $role, 'request');
        } else {
            GuestAccountDoor::makeAtOnce($request);
        }
    }

    /**
     * The input SubmitBookingRequest files from: what the form sent, each optional value only when
     * it was filled, and the contact details only from a guest.
     */
    private function bookingRequestInput(Request $request, Role $role, ?User $user, array $requestCustomFields): SubmitBookingRequestInput
    {
        return new SubmitBookingRequestInput(
            role: $role,
            submitter: $user,
            eventName: $request->input('event_name'),
            date: $request->input('date'),
            startTime: $request->input('start_time'),
            endTime: $request->filled('end_time') ? $request->input('end_time') : null,
            description: $request->input('description'),
            wantsOnline: $request->boolean('is_online'),
            eventUrl: $request->input('event_url'),
            venueName: $request->input('venue_name'),
            venueNameEn: $request->input('venue_name_en'),
            venueAddress1: $request->input('venue_address1'),
            venueCity: $request->input('venue_city'),
            venueState: $request->input('venue_state'),
            venuePostalCode: $request->input('venue_postal_code'),
            venueCountryCode: $request->input('venue_country_code'),
            contactName: $user ? null : $request->input('contact_name'),
            contactEmail: $user ? null : $request->input('contact_email'),
            contactPhone: $request->filled('contact_phone') ? $request->input('contact_phone') : null,
            requestFields: $requestCustomFields,
            customFieldValues: $request->input('custom_field_values', []),
        );
    }
}
