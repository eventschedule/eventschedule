<?php

namespace App\Http\Controllers;

use App\Actions\Ticketing\ImportAttendees;
use App\Actions\Ticketing\ImportAttendeesInput;
use App\Http\Requests\ImportAttendeesRequest;
use App\Models\Event;
use App\Models\Sale;
use App\Services\Mail\EmailService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class SaleImportController extends Controller
{
    public function importAttendees(Request $request)
    {
        $user = auth()->user();

        // Same set the POST authorizes against (importAttendeesStore -> canViewEventData). The
        // old level != 'follower' included viewers, who got through a CSV upload and a column
        // mapping step only to hit a bare abort(403).
        $roles = $user->manageableRoles();

        if ($roles->isEmpty()) {
            abort(403);
        }

        $selectedRoleId = $request->role_id ? UrlUtils::decodeId($request->role_id) : null;
        if ($selectedRoleId && ! $roles->pluck('id')->contains($selectedRoleId)) {
            $selectedRoleId = null;
        }
        if (! $selectedRoleId) {
            $selectedRoleId = $roles->first()->id;
        }

        $selectedRole = $selectedRoleId ? $roles->firstWhere('id', $selectedRoleId) : null;

        if ($selectedRole && ! $selectedRole->isPro()) {
            return view('ticket.import_attendees', [
                'roles' => $roles,
                'selectedRoleId' => $selectedRoleId,
                'events' => collect(),
                'event' => null,
                'tickets' => collect(),
                'eventDates' => [],
                'hasEmailSettings' => false,
                'emailSettingsRole' => null,
                'requiresPro' => true,
            ]);
        }

        $events = collect();
        if ($selectedRoleId) {
            $events = Event::with(['creatorRole', 'roles'])
                ->whereHas('roles', fn ($q) => $q->where('roles.id', $selectedRoleId))
                ->where('is_draft', false)
                ->orderBy('starts_at', 'desc')
                ->get()
                ->map(fn ($e) => [
                    'id' => UrlUtils::encodeId($e->id),
                    'raw_id' => $e->id,
                    'name' => $e->translatedName(),
                    'starts_at' => $e->getShortDateRangeDisplay('D, M j, Y'),
                    'image_url' => $e->getImageUrl(),
                ]);
        }

        $selectedEventId = $request->event_id ? UrlUtils::decodeId($request->event_id) : null;
        if ($selectedEventId && ! $events->pluck('raw_id')->contains($selectedEventId)) {
            $selectedEventId = null;
        }
        if (! $selectedEventId && $events->isNotEmpty()) {
            $selectedEventId = $events->first()['raw_id'];
        }

        $event = null;
        $tickets = collect();
        $eventDates = [];

        $hasEmailSettings = false;
        $emailSettingsRole = null;

        if ($selectedEventId) {
            $event = Event::with(['tickets', 'creatorRole', 'roles'])->find($selectedEventId);
            if ($event) {
                $emailSettingsRole = $event->getRoleWithEmailSettings();
                // Transactional, like the checkout confirmation it sends: on hosted it falls back to
                // the platform mailer, so only a selfhost install without a real mailer is refused.
                $hasEmailSettings = EmailService::canSendScheduleMail($emailSettingsRole, true);
                $tickets = $event->tickets->where('is_addon', false)->values();

                // Offer venue-local occurrence dates: these land in sales.event_date, and the
                // scanner rebuilds its check-in window from that column in the venue's timezone.
                // A UTC date here puts an imported ticket's window a day out.
                $eventTz = $event->scheduleTimezone();

                if ($event->days_of_week) {
                    $end = now()->addYear();
                    $cursor = now()->setTimezone($eventTz)->startOfDay();
                    while ($cursor->lte($end) && count($eventDates) < 60) {
                        if ($event->matchesDate($cursor, $eventTz)) {
                            $eventDates[] = $cursor->format('Y-m-d');
                        }
                        $cursor->addDay();
                    }
                } elseif ($event->starts_at) {
                    $eventDates[] = $event->saleEventDateFromStartsAt();
                }
            }
        }

        return view('ticket.import_attendees', [
            'roles' => $roles,
            'selectedRoleId' => $selectedRoleId,
            'events' => $events,
            'event' => $event,
            'tickets' => $tickets,
            'eventDates' => $eventDates,
            'hasEmailSettings' => $hasEmailSettings,
            'emailSettingsRole' => $emailSettingsRole,
            'requiresPro' => false,
        ]);
    }

    public function importAttendeesStore(ImportAttendeesRequest $request)
    {
        $user = auth()->user();

        $event = Event::with(['tickets', 'roles', 'creatorRole'])
            ->findOrFail(UrlUtils::decodeId($request->event_id));

        // canViewEventData(), not canEditEvent(): the latter has no curator exception, so a
        // curator's admin could act on a sale for an event the curator merely lists and whose
        // money settles into somebody else's account.
        if (! $user->canViewEventData($event)) {
            abort(403);
        }

        if (! $event->isPro()) {
            abort(403);
        }

        $fallbackTicketId = UrlUtils::decodeId($request->ticket_id);
        $fallbackTicket = $event->tickets->firstWhere('id', $fallbackTicketId);
        if (! $fallbackTicket || $fallbackTicket->is_addon) {
            return back()->withInput()->with('error', __('messages.ticket_not_found'));
        }

        $eventDate = $request->event_date;
        $defaultStatus = $request->default_status;
        $sendEmails = $request->boolean('send_emails');

        if ($eventDate && ! $event->matchesDate(Carbon::parse($eventDate), $event->scheduleTimezone())) {
            return back()->withInput()->with('error', __('messages.invalid_event_date'));
        }

        $outcome = app(ImportAttendees::class)->handle(new ImportAttendeesInput(
            $event, $fallbackTicket, $eventDate, $defaultStatus, $request->entries, $sendEmails,
        ));

        if ($outcome->failed) {
            return back()->withInput()->with('error', __('messages.error'));
        }

        if ($outcome->refused !== null) {
            return back()->withInput()->with('error', $outcome->refused);
        }

        $statusMessage = __('messages.imported_n_attendees', ['count' => $outcome->imported]);
        if (! empty($outcome->skipped)) {
            $statusMessage .= ' '.__('messages.skipped_n_rows', ['count' => count($outcome->skipped)]);
        }

        return redirect()->route('sales')->with('status', $statusMessage);
    }
}
