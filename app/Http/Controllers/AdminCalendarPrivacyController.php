<?php

namespace App\Http\Controllers;

use App\Actions\Calendars\HidePrivateCalendar;
use App\Actions\Calendars\MarkPrivateCalendarReviewed;
use App\Actions\Calendars\PauseCalendarReading;
use App\Actions\Calendars\PutBackPrivateCalendar;
use App\Actions\Calendars\ResumeCalendarReading;
use App\Actions\Calendars\TellOwnerOfPrivateCalendar;
use App\Models\CalendarExposureReview;
use App\Models\CalendarImportHold;
use App\Models\Role;
use App\Services\Calendars\CalendarExposureWatch;
use App\Services\Calendars\CalendarPrivacy;
use App\Services\Calendars\CalendarPrivacyNotice;
use App\Services\Ticketing\TicketPresets;
use App\Services\Venues\MeetingLinkVenues;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * /admin/private-calendars: schedules a calendar import made into somebody's private calendar.
 *
 * Two pages. The list shows the schedules CalendarExposureWatch found, most still public first.
 * A schedule's page shows the evidence first (what was found, in which events, read from the
 * calendar), then the decision as four steps an operator takes in order, each its own press and
 * each audited: hide what is public now, pause the sync, tell the owner, mark reviewed. Hide and
 * Pause can be undone from the same place. Nothing here is automatic: the watch only finds.
 */
class AdminCalendarPrivacyController extends Controller
{
    public function index(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $page = CalendarExposureWatch::schedules()->paginate(20)->withQueryString();

        // Mark reviewed on the last row of the last page comes back to a page that no longer exists.
        if ($page->isEmpty() && $page->currentPage() > 1) {
            return redirect()->to($page->url($page->lastPage()));
        }

        $roles = Role::with('user')->whereIn('id', collect($page->items())->pluck('role_id'))->get()->keyBy('id');
        $reviews = CalendarExposureReview::with(['hider', 'pauser', 'emailer'])->whereIn('role_id', $roles->keys())->get()->keyBy('role_id');

        $rows = collect($page->items())->map(function ($item) use ($roles, $reviews) {
            $role = $roles->get($item->role_id);
            if (! $role) {
                return null;
            }

            // The evidence whatever has been done since: after Hide the events are drafts, and a
            // row with nothing in "what was found" said nothing about why it was listed.
            $events = CalendarExposureWatch::eventsFor($role, false, 10);

            return [
                'role' => $role,
                'public_now' => (int) $item->public_now,
                'kinds' => array_values(array_intersect(CalendarPrivacy::FLAGS, $events->pluck('kinds')->flatten()->unique()->all())),
                'snippets' => CalendarExposureWatch::snippets($events, 2, 80),
                'syncs' => CalendarExposureWatch::syncs($role),
                'last' => $this->lastAction($reviews->get($role->id)),
            ];
        })->filter()->values();

        return view('admin.private-calendars', [
            'page' => $page,
            'rows' => $rows,
        ]);
    }

    public function show(Request $request, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = $this->role($hash);
        $events = CalendarExposureWatch::eventsFor($role);
        $review = CalendarExposureReview::with(['reviewer', 'hider', 'pauser', 'emailer'])->where('role_id', $role->id)->first();
        $syncs = CalendarExposureWatch::syncs($role);

        $public = $events->filter(fn ($item) => ! $item['event']->is_draft);
        // What Hide can take off: never an event people hold tickets to (CalendarArrival::hide()).
        $hideable = $public->filter(fn ($item) => TicketPresets::liveSaleCount($item['event']) === 0);
        $stubs = MeetingLinkVenues::among($events->pluck('event'));
        $heldByUs = CalendarImportHold::where('role_id', $role->id)->whereNotNull('held_by')->whereNull('decided_at')->count();
        $owner = $role->user;

        return view('admin.private-calendars-schedule', [
            'role' => $role,
            'hash' => $hash,
            'events' => $events,
            'kinds' => array_values(array_intersect(CalendarPrivacy::FLAGS, $events->pluck('kinds')->flatten()->unique()->all())),
            'snippets' => CalendarExposureWatch::snippets($events, 3, 120),
            'syncs' => $syncs,
            'review' => $review,
            'publicNow' => $public->count(),
            'publicCount' => $hideable->count(),
            'stubCount' => $stubs->count(),
            'heldByUs' => $heldByUs,
            'reading' => collect($syncs)->contains(fn ($sync) => ! $sync['paused']),
            'paused' => collect($syncs)->contains(fn ($sync) => $sync['paused']),
            'owner' => $owner,
            'canEmail' => $owner && filled($owner->email) && CalendarPrivacyNotice::canBeSent(),
            'emailAgainAt' => $review?->emailed_at?->copy()->addDays(TellOwnerOfPrivateCalendar::COOLDOWN_DAYS),
        ]);
    }

    /** Step 1: what is public now goes to drafts, and the venues made out of meeting links go. */
    public function hide(Request $request, HidePrivateCalendar $hidePrivateCalendar, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = $this->role($hash);
        ['hidden' => $hidden, 'kept' => $kept, 'venues' => $venues] = $hidePrivateCalendar->handle($role, $request->user()->id);

        $message = __('messages.private_calendars_hidden_done', ['events' => $hidden, 'venues' => $venues]);
        if ($kept > 0) {
            $message .= ' '.trans_choice('messages.private_calendars_kept_with_tickets', $kept, ['count' => $kept]);
        }

        return redirect()->route('admin.private_calendars.show', ['hash' => $hash])->with('success', $message);
    }

    /** Undoes step 1 for the events (a venue taken down stays down). */
    public function putBack(Request $request, PutBackPrivateCalendar $putBackPrivateCalendar, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $restored = $putBackPrivateCalendar->handle($this->role($hash), $request->user()->id);

        return redirect()->route('admin.private_calendars.show', ['hash' => $hash])
            ->with('success', trans_choice('messages.private_calendars_put_back_done', $restored, ['count' => $restored]));
    }

    /** Step 2: stop reading the calendar. What the schedule pushes out goes on. */
    public function pause(Request $request, PauseCalendarReading $pauseCalendarReading, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $stopped = $pauseCalendarReading->handle($this->role($hash), $request->user()->id);

        return redirect()->route('admin.private_calendars.show', ['hash' => $hash])
            ->with($stopped ? 'success' : 'warning', $stopped ? __('messages.private_calendars_paused_done') : __('messages.private_calendars_nothing_to_pause'));
    }

    /** Undoes step 2, when the owner has not chosen a direction of their own since. */
    public function resume(Request $request, ResumeCalendarReading $resumeCalendarReading, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $resumed = $resumeCalendarReading->handle($this->role($hash), $request->user()->id);

        return redirect()->route('admin.private_calendars.show', ['hash' => $hash])
            ->with($resumed ? 'success' : 'warning', $resumed ? __('messages.private_calendars_resumed_done') : __('messages.private_calendars_not_resumed'));
    }

    /** The mail as the owner would receive it now, in their language, or in English with ?lang=en. */
    public function emailPreview(Request $request, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = $this->role($hash);
        abort_unless($role->user !== null, 404);

        $locale = $request->query('lang') === 'en' ? 'en' : CalendarPrivacyNotice::locale($role);

        return CalendarPrivacyNotice::mail($role)->locale($locale);
    }

    /** Step 3: tell the owner. Once a week at most. */
    public function email(Request $request, TellOwnerOfPrivateCalendar $tellOwner, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = $this->role($hash);
        $owner = $role->user;

        if (! $owner || blank($owner->email) || ! CalendarPrivacyNotice::canBeSent()) {
            return redirect()->route('admin.private_calendars.show', ['hash' => $hash])->with('error', __('messages.private_calendars_email_unavailable'));
        }

        if (! $tellOwner->handle($role, $request->user()->id)) {
            return redirect()->route('admin.private_calendars.show', ['hash' => $hash])->with('error', __('messages.private_calendars_email_too_soon'));
        }

        return redirect()->route('admin.private_calendars.show', ['hash' => $hash])->with('success', __('messages.private_calendars_email_done'));
    }

    /** Step 4: reviewed. Listed again only for a match newer than this. */
    public function reviewed(Request $request, MarkPrivateCalendarReviewed $markReviewed, string $hash)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = $this->role($hash);

        $markReviewed->handle($role, $request->user()->id);

        return redirect()->route('admin.private_calendars')
            ->with('message', __('messages.private_calendars_reviewed_done', ['name' => $role->name]));
    }

    private function role(string $hash): Role
    {
        return Role::findOrFail(UrlUtils::decodeId($hash));
    }

    /** The last thing done about a schedule, for the list: a step and when. */
    private function lastAction(?CalendarExposureReview $review): ?array
    {
        if (! $review) {
            return null;
        }

        $steps = array_filter([
            'hidden' => $review->hidden_at,
            'paused' => $review->paused_at,
            'emailed' => $review->emailed_at,
            'reviewed' => $review->reviewed_at,
        ]);

        if (! $steps) {
            return null;
        }

        arsort($steps);
        $step = array_key_first($steps);

        return ['label' => __('messages.private_calendars_step_done_'.$step), 'at' => $steps[$step]];
    }
}
