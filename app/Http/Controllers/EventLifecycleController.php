<?php

namespace App\Http\Controllers;

use App\Actions\Events\DeleteEvent;
use App\Actions\Events\DeleteEventInput;
use App\Actions\Events\DeleteEventOutcome;
use App\Actions\Events\DeleteEventRefused;
use App\Models\Event;
use App\Models\Role;
use App\Services\Events\EventLifecycleService;
use App\Support\CurrentSetupGuide;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Deleting an event, cancelling it, bringing it back and publishing it (DeleteEvent,
 * EventLifecycleService).
 */
class EventLifecycleController extends Controller
{
    public function delete(Request $request, $subdomain, $hash)
    {
        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::findOrFail($event_id);

        if ($request->user()->cannot('delete', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // A booking is cancelled rather than deleted, an event with sales is refused, a feed's item
        // is dismissed: DeleteEvent holds the rules, and this door its words.
        $result = app(DeleteEvent::class)->handle(new DeleteEventInput(
            event: $event,
            actorUserId: $user->id,
        ));

        if ($result instanceof DeleteEventOutcome && $result->kind === DeleteEventOutcome::BOOKING_CANCELLED) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'appointments']))
                ->with('message', __('messages.appointments_cancelled_by_schedule'));
        }

        if ($result instanceof DeleteEventRefused) {
            return redirect()->back()->with('error', __('messages.cannot_delete_event_with_sales'));
        }

        $data = [
            'subdomain' => $subdomain,
            'tab' => 'schedule',
        ];

        return redirect(route('role.view_admin', $data))
            ->with('message', __('messages.event_deleted'));
    }

    /**
     * Soft-cancel an event: retain the row (and its sales / refund trail), mark it cancelled, stop
     * advertising it, remove it from synced calendars, and optionally notify registered attendees.
     * What that involves, and in which order, is EventLifecycleService::cancel().
     */
    public function cancel(Request $request, $subdomain, $hash)
    {
        $user = $request->user();
        $event = Event::findOrFail(UrlUtils::decodeId($hash));

        if ($user->cannot('delete', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // An appointment booking is cancelled through its sale, so the slot frees and the guest is
        // emailed. An event that is already cancelled is left as it is. Both answer the same way.
        app(EventLifecycleService::class)->cancel(
            $event,
            $user->id,
            notifyAttendees: $request->boolean('notify_attendees'),
            note: $request->input('notify_message'),
        );

        return redirect()->back()->with('message', __('messages.event_cancelled_flash'));
    }

    /**
     * Restore a previously cancelled event: clear the cancelled state, re-open sales, and re-add it to
     * synced calendars. Does not re-email attendees (avoids a second surprise blast).
     */
    public function restore(Request $request, $subdomain, $hash)
    {
        $user = $request->user();
        $event = Event::findOrFail(UrlUtils::decodeId($hash));

        // Restore reverses a cancellation, so it requires the same authority as cancelling (delete).
        if ($user->cannot('delete', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (app(EventLifecycleService::class)->restore($event, $user->id) === EventLifecycleService::NOT_CANCELLED) {
            return redirect()->back();
        }

        return redirect()->back()->with('message', __('messages.event_restored'));
    }

    public function publish(Request $request, $subdomain, $hash)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::with('roles')->findOrFail($event_id);

        if ($user->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Internal events are intentionally never public, so the quick-publish route must not flip one
        // (the UI never offers Publish for them; this also blocks crafted requests), and a cancelled
        // event is not put back on calendars by being published. Publishing means "make fully
        // public": EventLifecycleService::publish() normalizes the whole visibility state, pushes
        // to the calendars this schedule is connected to, and sends the webhook.
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (app(EventLifecycleService::class)->publish($event, $user->id, $role) === EventLifecycleService::NOT_PUBLISHABLE) {
            return redirect()->back();
        }

        // The publish that takes a setup guide's schedule live lands on its Schedule tab, in the
        // event's month, where the "Your page" panel answers it. This action is reached from the
        // guest page, the guide and the draft panel; sent back to any of those, the one moment
        // the guide celebrates would be spent on a page that cannot show it.
        if (CurrentSetupGuide::of($request)->shouldCelebrate($role)) {
            $date = $event->starts_at ? Carbon::parse($event->saleEventDateFromStartsAt()) : Carbon::now();

            return redirect(route('role.view_admin', [
                'subdomain' => $subdomain,
                'tab' => 'schedule',
                'month' => $date->month,
                'year' => $date->year,
            ]))->with('message', __('messages.event_published'))
                // The panel says it; SetupGuideOnPage::speaksForToast() reads this to know the toast is its own.
                ->with('setup_guide_saved', true);
        }

        return redirect()->back()->with('message', __('messages.event_published'));
    }
}
