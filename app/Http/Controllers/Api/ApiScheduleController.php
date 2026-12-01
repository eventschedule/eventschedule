<?php

namespace App\Http\Controllers\Api;

use App\Actions\Schedules\DeleteSchedule;
use App\Actions\Schedules\DeleteScheduleInput;
use App\Actions\Schedules\ScheduleForm;
use App\Actions\Schedules\UpdateSchedule;
use App\Actions\Schedules\UpdateScheduleInput;
use App\Actions\Schedules\UpdateScheduleRefused;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Rules\UsableTimezone;
use App\Services\AuditService;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Services\Schedules\Subdomains;
use App\Utils\Aurora;
use App\Utils\ColorUtils;
use App\Utils\TimezoneUtils;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ApiScheduleController extends Controller
{
    protected const MAX_PER_PAGE = 500;

    protected const DEFAULT_PER_PAGE = 100;

    public function index(Request $request)
    {
        $perPage = min(
            (int) $request->input('per_page', self::DEFAULT_PER_PAGE),
            self::MAX_PER_PAGE
        );

        // subscriptions: each schedule's data says what its plan includes (isPro()).
        // manageableRoles(): owner or admin, and on hosted somebody else's schedule only while
        // it is Enterprise, as on the web (User::isEditor()).
        $schedules = auth()->user()->roles()
            ->with(['groups', 'subscriptions'])
            ->wherePivotIn('level', ['owner', 'admin'])
            ->whereIn('roles.id', auth()->user()->manageableRoles()->pluck('id'))
            ->where('is_deleted', false)
            ->wherePro();

        if ($request->has('subdomain')) {
            $schedules->where('subdomain', $request->subdomain);
        }

        if ($request->has('name')) {
            $name = str_replace(['%', '_'], ['\\%', '\\_'], $request->name);
            $schedules->where('name', 'like', '%'.$name.'%');
        }

        if ($request->has('type')) {
            $schedules->where('type', $request->type);
        }

        $schedules = $schedules->paginate($perPage);

        return response()->json([
            'data' => collect($schedules->items())->map(function ($schedule) {
                return $schedule->toApiData();
            })->values(),
            'meta' => [
                'current_page' => $schedules->currentPage(),
                'from' => $schedules->firstItem(),
                'last_page' => $schedules->lastPage(),
                'per_page' => $schedules->perPage(),
                'to' => $schedules->lastItem(),
                'total' => $schedules->total(),
                'path' => $request->url(),
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function show(Request $request, $subdomain)
    {
        $role = auth()->user()->roles()
            ->with('groups')
            ->where('subdomain', $subdomain)
            ->where('is_deleted', false)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();

        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        // On hosted a team belongs to the Enterprise plan, as on the web (User::isEditor()).
        if (! auth()->user()->planAllowsTeamAccess($role)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        return response()->json([
            'data' => $role->toApiData(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function store(Request $request)
    {
        $this->canonicalizeTimezone($request);

        try {
            $request->validate([
                'name' => 'required|string|max:255',
                'type' => 'required|string|in:venue,talent,curator',
                'email' => 'nullable|email|max:255',
                'description' => 'nullable|string|max:10000',
                'short_description' => 'nullable|string|max:200',
                'timezone' => ['nullable', 'string', 'max:100', new UsableTimezone],
                'language_code' => 'nullable|string|in:'.implode(',', array_keys(config('app.supported_languages', ['en' => 'english']))),
                'website' => 'nullable|string|max:255',
                'address1' => 'nullable|string|max:255',
                'city' => 'nullable|string|max:255',
                'state' => 'nullable|string|max:255',
                'postal_code' => 'nullable|string|max:20',
                'country_code' => 'nullable|string|max:10',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $user = auth()->user();

        if (config('app.hosted') && $user->owner()->count() >= 50) {
            return response()->json(['error' => __('messages.schedule_limit')], 422);
        }

        $role = new Role;
        $role->fill($request->only([
            'name', 'type', 'email', 'description', 'short_description',
            'timezone', 'language_code', 'website', 'address1', 'city',
            'state', 'postal_code', 'country_code',
        ]));

        if (! $role->timezone) {
            $role->timezone = $user->timezone;
        }
        if (! $role->language_code) {
            $role->language_code = $user->language_code ?? 'en';
        }

        // A hosted schedule has to have an address to verify, or its public page never opens.
        // The new-schedule form posts the account's own (a hidden field); a call that named none
        // went on to mail a verification link to nobody, which threw after the row was saved:
        // a 500, and a schedule left behind with no owner attached to it.
        if (config('app.hosted') && ! $role->email) {
            $role->email = $user->email;
        }

        $role->subdomain = Subdomains::generateSubdomain($request->name);
        $role->user_id = $user->id;
        $role->background_colors = ColorUtils::randomGradient();
        // An Aurora on a random palette, its accent the palette's, as the new-schedule form makes
        // (RoleController::create()). The row with the palette needs the id, below.
        $auroraStart = Aurora::randomStart();
        $role->background = 'aurora';
        $role->accent_color = $auroraStart['accent'];

        // Handle email verification
        if (! config('app.hosted')) {
            $role->email_verified_at = now();
        } elseif ($role->email == $user->email) {
            $role->email_verified_at = $user->email_verified_at;
        }

        $role->save();

        Aurora::saveSettings($role, $auroraStart['palette'], null, $auroraStart['seed'], true);

        $user->roles()->attach($role->id, ['created_at' => now(), 'level' => 'owner']);

        if (! $user->default_role_id) {
            $user->default_role_id = $role->id;
            $user->save();
        }

        AuditService::log(AuditService::SCHEDULE_CREATE, $user->id, 'Role', $role->id, null, null, $role->name);

        // Mirrors the email half of RoleController::store(). RoleObserver's created hook
        // sends no mail, so without this an API-created schedule sits unverified with no email ever
        // sent, and a schedule with neither a verified email nor a verified phone is not
        // claimed, so its public page answers visitors as an unknown address does
        // (RoleGuestController::viewGuest()). The guard skips the rows the block above already
        // verified: selfhost, or the owner's own address when the owner has verified it. Last, as
        // the form sends it: the mail is sent while the request waits, and a mail server that
        // refused it used to leave a schedule nobody owned.
        if (! $role->email_verified_at) {
            $role->sendEmailVerificationNotification();
        }

        $role->load('groups');

        return response()->json([
            // Whatever the plan: a schedule made here starts on Free, and the caller has to be
            // told what it made. Every other endpoint still needs Pro.
            'data' => $role->toApiData(whateverThePlan: true),
        ], 201, [], JSON_PRETTY_PRINT);
    }

    public function update(Request $request, $subdomain, UpdateSchedule $updateSchedule)
    {
        $role = auth()->user()->roles()
            ->where('subdomain', $subdomain)
            ->where('is_deleted', false)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();

        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        // On hosted a team belongs to the Enterprise plan, as on the web (User::isEditor()).
        if (! auth()->user()->planAllowsTeamAccess($role)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        $this->canonicalizeTimezone($request);

        try {
            $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'email' => 'nullable|email|max:255',
                'description' => 'nullable|string|max:10000',
                'short_description' => 'nullable|string|max:200',
                'timezone' => ['nullable', 'string', 'max:100', new UsableTimezone],
                'language_code' => 'nullable|string|in:'.implode(',', array_keys(config('app.supported_languages', ['en' => 'english']))),
                'website' => 'nullable|string|max:255',
                'address1' => 'nullable|string|max:255',
                'city' => 'nullable|string|max:255',
                'state' => 'nullable|string|max:255',
                'postal_code' => 'nullable|string|max:20',
                'country_code' => 'nullable|string|max:10',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        // The schedule form's own save (docs/REFACTOR_PLAN.md S2.10), with only the fields the API
        // accepts: ScheduleSaveGuard holds the plan, owner and demo rules for it as for the form,
        // and the save audits itself. A refusal is answered as the API's validation is.
        $result = $updateSchedule->handle($this->scheduleInput($role, $request));
        if ($result instanceof UpdateScheduleRefused) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $result->errors,
            ], 422);
        }

        $role = $result->role;
        $role->load('groups');

        return response()->json([
            'data' => $role->toApiData(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    /** The fields the API accepts, and nothing it was not sent: every other part of the save is left alone. */
    private const UPDATE_FIELDS = [
        'name', 'email', 'description', 'short_description',
        'timezone', 'language_code', 'website', 'address1', 'city',
        'state', 'postal_code', 'country_code',
    ];

    /**
     * UpdateSchedule's input for an API update, built here and not through RoleUpdateRequest: the
     * form holds only the fields the API accepts, as sent, and every typed field keeps its default,
     * which is "not sent" (no rename, no list, no switch). ScheduleSaveGuard runs over it first, as
     * RoleUpdateRequest::toInput() runs it over the post.
     */
    private function scheduleInput(Role $role, Request $request): UpdateScheduleInput
    {
        $user = $request->user();
        $isOwner = (int) $user->id === (int) $role->user_id;
        $demoMode = is_demo_mode();
        $form = new ScheduleForm($request->only(self::UPDATE_FIELDS));
        ScheduleSaveGuard::apply($form, $role, $isOwner, $demoMode);

        return new UpdateScheduleInput(role: $role, user: $user, isOwner: $isOwner, form: $form, demoMode: $demoMode);
    }

    public function destroy(Request $request, $subdomain)
    {
        $user = auth()->user();

        $role = $user->roles()
            ->where('subdomain', $subdomain)
            ->where('is_deleted', false)
            ->wherePivotIn('level', ['owner'])
            ->first();

        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        $refused = app(DeleteSchedule::class)->handle(new DeleteScheduleInput(
            role: $role,
            user: $user,
        ));

        if ($refused) {
            return response()->json(['error' => __('messages.delete_subscription_cancel_failed')], 502);
        }

        return response()->json([
            'data' => [
                'message' => 'Schedule deleted successfully',
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    /**
     * Store the listed name for a backward-compat alias (Asia/Calcutta -> Asia/Kolkata), so the
     * schedule's timezone matches an option in the web form's timezone select. Anything that is not a timezone at all is left for the `timezone` rule to refuse: it used
     * to be stored as-is, and setTimezone() throws on it at render.
     */
    private function canonicalizeTimezone(Request $request): void
    {
        if (is_string($request->input('timezone')) && ($canonical = TimezoneUtils::canonicalize($request->input('timezone')))) {
            $request->merge(['timezone' => $canonical]);
        }
    }
}
