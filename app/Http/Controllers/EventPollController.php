<?php

namespace App\Http\Controllers;

use App\Actions\Polls\AddPolls;
use App\Actions\Polls\AnswerPollSuggestion;
use App\Actions\Polls\EditPoll;
use App\Actions\Polls\PollInput;
use App\Actions\Polls\PollRefused;
use App\Actions\Polls\SuggestPollOption;
use App\Actions\Polls\VoteOnPoll;
use App\Http\Requests\EventPollStoreRequest;
use App\Http\Requests\EventPollVoteRequest;
use App\Models\Event;
use App\Models\EventPoll;
use App\Models\Role;
use App\Services\Events\PollVotes;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Event polls: the organizer creates, edits, closes and deletes them and answers suggested choices;
 * a visitor votes and suggests. What each does is in App\Actions\Polls; the event form adds and edits
 * polls through the same two (SaveEventFormExtras).
 */
class EventPollController extends Controller
{
    public function storePoll(EventPollStoreRequest $request, $subdomain, $eventHash, AddPolls $addPolls)
    {
        $event = $this->editableEvent($request, $subdomain, $eventHash, $request->ajax());
        if (! $event instanceof Event) {
            return $event;
        }

        $poll = $addPolls->handle($event, [$this->typed($request)])[0] ?? null;

        if (! $poll) {
            return $request->ajax()
                ? response()->json(['error' => __('messages.max_polls_reached')], 422)
                : redirect()->to(url()->previous().'#section-polls')->with('error', __('messages.max_polls_reached'));
        }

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
                'poll_count' => $event->polls()->count(),
            ]);
        }

        return redirect()->to(url()->previous().'#section-polls')->with('message', __('messages.poll_created'));
    }

    public function updatePoll(EventPollStoreRequest $request, $subdomain, $eventHash, $pollHash, EditPoll $editPoll)
    {
        $event = $this->editableEvent($request, $subdomain, $eventHash, false);
        if (! $event instanceof Event) {
            return $event;
        }

        abort_unless($editPoll->handle($event, UrlUtils::decodeId($pollHash), $this->typed($request)), 404);

        return redirect()->to(url()->previous().'#section-polls')->with('message', __('messages.poll_updated'));
    }

    public function deletePoll(Request $request, $subdomain, $eventHash, $pollHash)
    {
        $event = $this->editableEvent($request, $subdomain, $eventHash, $request->ajax());
        if (! $event instanceof Event) {
            return $event;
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
        $event = $this->editableEvent($request, $subdomain, $eventHash, $request->ajax());
        if (! $event instanceof Event) {
            return $event;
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

    public function votePoll(EventPollVoteRequest $request, $subdomain, $eventHash, $pollHash, VoteOnPoll $voteOnPoll)
    {
        $event = $this->guestEvent($subdomain, $eventHash);
        if (! $event instanceof Event) {
            return $event;
        }

        $poll = EventPoll::where('event_id', $event->id)
            ->where('is_active', true)
            ->findOrFail(UrlUtils::decodeId($pollHash));

        $date = PollVotes::dateOf($event, $request->input('event_date'));
        $refused = $date === null ? PollRefused::NotItsDate
            : $voteOnPoll->handle($poll, $request->user(), (int) $request->input('option_index'), $date);

        if ($refused) {
            return $this->refusal($refused);
        }

        return response()->json([
            'success' => true,
            'options' => $poll->options,
            'results' => $poll->getResults($date),
            'total_votes' => $poll->votes()->when($date !== '', fn ($votes) => $votes->where('event_date', $date))->count(),
        ]);
    }

    public function suggestPollOption(Request $request, $subdomain, $eventHash, $pollHash, SuggestPollOption $suggestPollOption)
    {
        // The same gate as votePoll(), run before the label is validated so an anonymous caller
        // hears "sign in", or nothing at all about a hidden event, whatever it posted.
        $event = $this->guestEvent($subdomain, $eventHash);
        if (! $event instanceof Event) {
            return $event;
        }

        $request->validate([
            'label' => ['required', 'string', 'max:200'],
        ]);

        $poll = EventPoll::where('event_id', $event->id)
            ->where('is_active', true)
            ->where('allow_user_options', true)
            ->findOrFail(UrlUtils::decodeId($pollHash));

        $date = PollVotes::dateOf($event, $request->input('event_date'));
        $poll = $date === null ? PollRefused::NotItsDate
            : $suggestPollOption->handle($poll, $request->user(), trim($request->input('label')), $date);

        if ($poll instanceof PollRefused) {
            return $this->refusal($poll);
        }

        return response()->json($poll->require_option_approval
            ? ['success' => true, 'message' => __('messages.option_suggested_approval')]
            : ['success' => true, 'options' => $poll->options, 'message' => __('messages.option_suggested')]);
    }

    public function approvePollOption(Request $request, $subdomain, $eventHash, $pollHash, AnswerPollSuggestion $answerPollSuggestion)
    {
        $poll = $this->answered($request, $subdomain, $eventHash, $pollHash, $answerPollSuggestion, true);

        return $poll instanceof EventPoll ? response()->json([
            'success' => true,
            'message' => __('messages.option_approved'),
            'options' => $poll->options,
            'pending_options' => $poll->pending_options ?? [],
        ]) : $poll;
    }

    public function rejectPollOption(Request $request, $subdomain, $eventHash, $pollHash, AnswerPollSuggestion $answerPollSuggestion)
    {
        $poll = $this->answered($request, $subdomain, $eventHash, $pollHash, $answerPollSuggestion, false);

        return $poll instanceof EventPoll ? response()->json([
            'success' => true,
            'message' => __('messages.option_rejected'),
            'pending_options' => $poll->pending_options ?? [],
        ]) : $poll;
    }

    /** The poll once the suggestion is answered, or the refusal to return. */
    private function answered(Request $request, string $subdomain, string $eventHash, string $pollHash, AnswerPollSuggestion $action, bool $approve): EventPoll|JsonResponse|RedirectResponse
    {
        $event = $this->editableEvent($request, $subdomain, $eventHash, true);
        if (! $event instanceof Event) {
            return $event;
        }

        $request->validate([
            'option_index' => ['required', 'integer', 'min:0'],
        ]);

        $poll = EventPoll::where('event_id', $event->id)->findOrFail(UrlUtils::decodeId($pollHash));
        $poll = $action->handle($poll, (int) $request->input('option_index'), $approve);

        return $poll instanceof PollRefused ? $this->refusal($poll) : $poll;
    }

    private function typed(EventPollStoreRequest $request): PollInput
    {
        return new PollInput(
            question: $request->input('question'),
            options: array_values($request->input('options')),
            allowUserOptions: $request->boolean('allow_user_options'),
            requireOptionApproval: $request->boolean('require_option_approval'),
        );
    }

    private function refusal(PollRefused $refused): JsonResponse
    {
        [$message, $status] = match ($refused) {
            PollRefused::Closed => ['messages.poll_closed', 422],
            PollRefused::NotTaken => ['messages.not_authorized', 403],
            PollRefused::NoSuchOption => ['messages.invalid_option', 422],
            PollRefused::TooManyOptions => ['messages.max_options_reached', 422],
            PollRefused::SameOption => ['messages.duplicate_option', 422],
            PollRefused::NotItsDate => ['messages.invalid_request', 422],
        };

        return response()->json(['error' => __($message)], $status);
    }

    /** The event an organizer edits the polls of, on a schedule whose plan has them, or the refusal to return. */
    private function editableEvent(Request $request, string $subdomain, string $eventHash, bool $json): Event|JsonResponse|RedirectResponse
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! is_demo_role($role) && $role->isPro()) {
            $event = Event::with('roles')->findOrFail(UrlUtils::decodeId($eventHash));

            if ($request->user()->canEditEvent($event)) {
                return $event;
            }
        }

        return $json
            ? response()->json(['error' => __('messages.not_authorized')], 403)
            : redirect()->back()->with('error', __('messages.not_authorized'));
    }

    /** The event a guest may vote on the polls of, or the refusal to return. */
    private function guestEvent(string $subdomain, string $eventHash): Event|JsonResponse
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        if (is_demo_role($role) || ! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $event = Event::findOrFail(UrlUtils::decodeId($eventHash));

        return $this->pollParticipationRefusal($role, $event, $subdomain) ?? $event;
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
}
