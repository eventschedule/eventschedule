<?php

namespace App\Http\Controllers;

use App\Http\Requests\EventPollStoreRequest;
use App\Http\Requests\EventPollVoteRequest;
use App\Models\Event;
use App\Models\EventPoll;
use App\Models\EventPollVote;
use App\Models\Role;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Event polls: the organizer creates, edits, closes and deletes them and moderates suggested
 * choices; a visitor votes and suggests.
 *
 * Moved verbatim out of EventController (docs/REFACTOR_PLAN.md, S2.8).
 */
class EventPollController extends Controller
{
    public function storePoll(EventPollStoreRequest $request, $subdomain, $eventHash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        if (is_demo_role($role)) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        if (! $role->isPro()) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($eventHash));
        if (! $request->user()->canEditEvent($event)) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $pollCount = $event->polls()->count();
        if ($pollCount >= 5) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.max_polls_reached')], 422);
            }

            return redirect()->to(url()->previous().'#section-polls')->with('error', __('messages.max_polls_reached'));
        }

        $maxSort = $event->polls()->max('sort_order') ?? 0;

        $poll = EventPoll::create([
            'event_id' => $event->id,
            'question' => $request->input('question'),
            'options' => $request->input('options'),
            'sort_order' => $maxSort + 1,
            'allow_user_options' => $request->boolean('allow_user_options'),
            'require_option_approval' => $request->boolean('require_option_approval'),
        ]);

        if ($request->ajax()) {
            return response()->json([
                'hash' => UrlUtils::encodeId($poll->id),
                'question' => $poll->question,
                'options' => $poll->options,
                'is_active' => $poll->is_active,
                'allow_user_options' => $poll->allow_user_options,
                'require_option_approval' => $poll->require_option_approval,
                'pending_options' => $poll->pending_options ?? [],
                'votes_count' => 0,
                'results' => [],
                'poll_count' => $pollCount + 1,
            ]);
        }

        return redirect()->to(url()->previous().'#section-polls')->with('message', __('messages.poll_created'));
    }

    public function updatePoll(EventPollStoreRequest $request, $subdomain, $eventHash, $pollHash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        if (! $role->isPro()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($eventHash));
        if (! $request->user()->canEditEvent($event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $poll = EventPoll::where('event_id', $event->id)->findOrFail(UrlUtils::decodeId($pollHash));

        DB::transaction(function () use ($poll, $request) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);

            if (! $poll) {
                return;
            }

            $data = [
                'question' => $request->input('question'),
                'allow_user_options' => $request->boolean('allow_user_options'),
                'require_option_approval' => $request->boolean('require_option_approval'),
            ];

            if (! $poll->votes()->exists()) {
                $data['options'] = $request->input('options');
            }

            $poll->update($data);
        });

        return redirect()->to(url()->previous().'#section-polls')->with('message', __('messages.poll_updated'));
    }

    public function deletePoll(Request $request, $subdomain, $eventHash, $pollHash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        if (is_demo_role($role)) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        if (! $role->isPro()) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($eventHash));
        if (! $request->user()->canEditEvent($event)) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $poll = EventPoll::where('event_id', $event->id)->findOrFail(UrlUtils::decodeId($pollHash));
        $poll->delete();

        if ($request->ajax()) {
            return response()->json([
                'message' => __('messages.poll_deleted'),
                'poll_count' => $event->polls()->count(),
            ]);
        }

        return redirect()->to(url()->previous().'#section-polls')->with('message', __('messages.poll_deleted'));
    }

    public function togglePoll(Request $request, $subdomain, $eventHash, $pollHash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        if (is_demo_role($role)) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        if (! $role->isPro()) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($eventHash));
        if (! $request->user()->canEditEvent($event)) {
            if ($request->ajax()) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $poll = EventPoll::where('event_id', $event->id)->findOrFail(UrlUtils::decodeId($pollHash));
        $poll->update(['is_active' => ! $poll->is_active]);

        $message = $poll->is_active ? __('messages.poll_reopened') : __('messages.poll_closed');

        if ($request->ajax()) {
            return response()->json([
                'is_active' => $poll->is_active,
                'message' => $message,
            ]);
        }

        return redirect()->to(url()->previous().'#section-polls')->with('message', $message);
    }

    /**
     * Whether the caller may vote on, or suggest a choice for, a poll on this event: null to go
     * ahead, or the JSON refusal to return. Shared by votePoll() and suggestPollOption() so the
     * two cannot drift, and ordered on purpose:
     *
     * 1. The event must be on the schedule in the URL, and accepted there.
     * 2. Draft and Internal (both is_draft), and appointment bookings, are members-only
     *    (Event::isMembersOnly()). Thrown as the ModelNotFoundException Event::findOrFail()
     *    throws for an id that matches nothing, so the answer is that one's, body and all: a
     *    JSON refusal of our own was a 404 too, but a different one, which told the event apart.
     * 3. A password gates everyone but members until it has been entered this session, on any
     *    event that has one: isPasswordProtected() does not read is_private. Also a 404.
     * 4. Unlisted (is_private) without a password is open to anyone holding the link, as its
     *    guest page is. It used to be gated like a draft, so a signed-in guest saw the poll and
     *    every vote came back 404.
     * 5. Only then is an anonymous caller told that voting needs an account.
     *
     * Membership is checked the way photoGallery() and the guest page check it: a member of the
     * schedule in the URL, or a site admin.
     */
    private function pollParticipationRefusal(Role $role, Event $event, string $subdomain): ?JsonResponse
    {
        if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            return response()->json(['error' => __('messages.not_authorized')], 404);
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        if ($event->isMembersOnly() && ! $isMemberOrAdmin) {
            throw (new ModelNotFoundException)->setModel(Event::class, [$event->id]);
        }

        if ($event->isPasswordProtected() && ! $isMemberOrAdmin
            && ! session()->has('event_password_'.$event->id)) {
            return response()->json(['error' => __('messages.not_authorized')], 404);
        }

        if (! $user) {
            return response()->json(['error' => __('messages.sign_in_to_vote')], 401);
        }

        return null;
    }

    public function votePoll(EventPollVoteRequest $request, $subdomain, $eventHash, $pollHash)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        if (is_demo_role($role)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $event = Event::findOrFail(UrlUtils::decodeId($eventHash));

        if ($refusal = $this->pollParticipationRefusal($role, $event, $subdomain)) {
            return $refusal;
        }

        $poll = EventPoll::where('event_id', $event->id)
            ->where('is_active', true)
            ->findOrFail(UrlUtils::decodeId($pollHash));

        $optionIndex = $request->input('option_index');
        $eventDate = $event->days_of_week ? ($request->input('event_date') ?: '') : '';

        $result = DB::transaction(function () use ($poll, $optionIndex, $eventDate) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);

            if (! $poll || ! $poll->is_active) {
                return ['error' => __('messages.poll_closed'), 'status' => 422];
            }

            if ($optionIndex >= count($poll->options)) {
                return ['error' => __('messages.invalid_option'), 'status' => 422];
            }

            try {
                EventPollVote::create([
                    'event_poll_id' => $poll->id,
                    'user_id' => auth()->id(),
                    'option_index' => $optionIndex,
                    'event_date' => $eventDate,
                ]);
            } catch (QueryException $e) {
                if ($e->errorInfo[1] !== 1062) {
                    throw $e;
                }
                // Duplicate vote - return current results
            }

            return null;
        });

        if ($result) {
            return response()->json(['error' => $result['error']], $result['status']);
        }

        $results = $poll->getResults($eventDate);
        $totalVotes = $eventDate !== ''
            ? $poll->votes()->where('event_date', $eventDate)->count()
            : $poll->votes()->count();

        return response()->json([
            'success' => true,
            'options' => $poll->options,
            'results' => $results,
            'total_votes' => $totalVotes,
        ]);
    }

    public function suggestPollOption(Request $request, $subdomain, $eventHash, $pollHash)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        if (is_demo_role($role)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $event = Event::findOrFail(UrlUtils::decodeId($eventHash));

        // The same gate as votePoll(), run before the label is validated so an anonymous caller
        // hears "sign in", or nothing at all about a hidden event, whatever it posted.
        if ($refusal = $this->pollParticipationRefusal($role, $event, $subdomain)) {
            return $refusal;
        }

        $request->validate([
            'label' => ['required', 'string', 'max:200'],
        ]);

        $poll = EventPoll::where('event_id', $event->id)
            ->where('is_active', true)
            ->where('allow_user_options', true)
            ->findOrFail(UrlUtils::decodeId($pollHash));

        $label = trim($request->input('label'));
        $eventDate = $event->days_of_week ? ($request->input('event_date') ?: '') : '';

        $result = DB::transaction(function () use ($poll, $label, $eventDate) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);

            if (! $poll || ! $poll->is_active || ! $poll->allow_user_options) {
                return ['error' => __('messages.not_authorized'), 'status' => 403];
            }

            $options = $poll->options ?? [];
            $pendingOptions = $poll->pending_options ?? [];

            // Check total options limit (existing + pending)
            if (count($options) + count($pendingOptions) >= 10) {
                return ['error' => __('messages.max_options_reached'), 'status' => 422];
            }

            // Check for duplicate in existing options
            $existingLabels = array_map('strtolower', $options);
            if (in_array(strtolower($label), $existingLabels)) {
                return ['error' => __('messages.duplicate_option'), 'status' => 422];
            }

            // Check for duplicate in pending options
            $pendingLabels = array_map(function ($p) {
                return strtolower($p['label']);
            }, $pendingOptions);
            if (in_array(strtolower($label), $pendingLabels)) {
                return ['error' => __('messages.duplicate_option'), 'status' => 422];
            }

            if (! $poll->require_option_approval) {
                // Add directly to options
                $options[] = $label;
                $poll->update(['options' => $options]);

                // Auto-vote for the suggested option
                $optionIndex = count($options) - 1;
                try {
                    EventPollVote::create([
                        'event_poll_id' => $poll->id,
                        'user_id' => auth()->id(),
                        'option_index' => $optionIndex,
                        'event_date' => $eventDate,
                    ]);
                } catch (QueryException $e) {
                    if ($e->errorInfo[1] !== 1062) {
                        throw $e;
                    }
                }

                return ['success' => true, 'options' => $options, 'message' => __('messages.option_suggested')];
            }

            // Add to pending
            $pendingOptions[] = [
                'label' => $label,
                'user_id' => auth()->id(),
                'event_date' => $eventDate,
                'created_at' => now()->toIso8601String(),
            ];
            $poll->update(['pending_options' => $pendingOptions]);

            return ['success' => true, 'message' => __('messages.option_suggested_approval')];
        });

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], $result['status']);
        }

        return response()->json($result);
    }

    public function approvePollOption(Request $request, $subdomain, $eventHash, $pollHash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        if (is_demo_role($role)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }
        if (! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($eventHash));
        if (! $request->user()->canEditEvent($event)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'option_index' => ['required', 'integer', 'min:0'],
        ]);

        $poll = EventPoll::where('event_id', $event->id)->findOrFail(UrlUtils::decodeId($pollHash));
        $optionIndex = $request->input('option_index');

        $result = DB::transaction(function () use ($poll, $optionIndex) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);
            if (! $poll) {
                return ['error' => __('messages.not_authorized'), 'status' => 403];
            }

            $pendingOptions = $poll->pending_options ?? [];
            if (! isset($pendingOptions[$optionIndex])) {
                return ['error' => __('messages.invalid_option'), 'status' => 422];
            }

            $options = $poll->options ?? [];
            if (count($options) >= 10) {
                return ['error' => __('messages.max_options_reached'), 'status' => 422];
            }

            $approved = $pendingOptions[$optionIndex];
            $options[] = $approved['label'];
            array_splice($pendingOptions, $optionIndex, 1);

            $poll->update([
                'options' => $options,
                'pending_options' => empty($pendingOptions) ? null : array_values($pendingOptions),
            ]);

            // Auto-vote for the user who suggested this option
            if (! empty($approved['user_id'])) {
                $newOptionIndex = count($options) - 1;
                $approvedEventDate = $approved['event_date'] ?? '';
                try {
                    EventPollVote::create([
                        'event_poll_id' => $poll->id,
                        'user_id' => $approved['user_id'],
                        'option_index' => $newOptionIndex,
                        'event_date' => $approvedEventDate,
                    ]);
                } catch (QueryException $e) {
                    if ($e->errorInfo[1] !== 1062) {
                        throw $e;
                    }
                }
            }

            return [
                'success' => true,
                'message' => __('messages.option_approved'),
                'options' => $options,
                'pending_options' => array_values($pendingOptions),
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], $result['status']);
        }

        return response()->json($result);
    }

    public function rejectPollOption(Request $request, $subdomain, $eventHash, $pollHash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        if (is_demo_role($role)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }
        if (! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($eventHash));
        if (! $request->user()->canEditEvent($event)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'option_index' => ['required', 'integer', 'min:0'],
        ]);

        $poll = EventPoll::where('event_id', $event->id)->findOrFail(UrlUtils::decodeId($pollHash));
        $optionIndex = $request->input('option_index');

        $result = DB::transaction(function () use ($poll, $optionIndex) {
            $poll = EventPoll::lockForUpdate()->find($poll->id);
            if (! $poll) {
                return ['error' => __('messages.not_authorized'), 'status' => 403];
            }

            $pendingOptions = $poll->pending_options ?? [];
            if (! isset($pendingOptions[$optionIndex])) {
                return ['error' => __('messages.invalid_option'), 'status' => 422];
            }

            array_splice($pendingOptions, $optionIndex, 1);

            $poll->update([
                'pending_options' => empty($pendingOptions) ? null : array_values($pendingOptions),
            ]);

            return [
                'success' => true,
                'message' => __('messages.option_rejected'),
                'pending_options' => array_values($pendingOptions),
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], $result['status']);
        }

        return response()->json($result);
    }
}
