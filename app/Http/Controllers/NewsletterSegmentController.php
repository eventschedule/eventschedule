<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\AddSegmentAddresses;
use App\Actions\Newsletters\DeleteSegment;
use App\Actions\Newsletters\SegmentRefused;
use App\Actions\Newsletters\UpdateSegment;
use App\Actions\Newsletters\UpdateSegmentAddress;
use App\Actions\Newsletters\UpdateSegmentInput;
use App\Models\NewsletterSegment;
use App\Services\Events\LinkRights;
use App\Support\PostedRows;
use App\Utils\UrlUtils;
use App\View\Newsletters\SegmentEditPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A schedule's newsletter segments: the list, each segment and its members, and importing
 * addresses into one.
 *
 * Moved verbatim out of NewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class NewsletterSegmentController extends Controller
{
    use Traits\ScopesNewsletterToSchedule;

    public function segments(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segments = NewsletterSegment::where('role_id', $role->id)
            ->withCount('segmentUsers')
            ->get();

        // Add recipient counts
        foreach ($segments as $segment) {
            $segment->recipient_count = $segment->recipientCount(); // @phpstan-ignore property.notFound (set on the row for the page, not a column)
        }

        $groups = $role->groups()->orderBy('name')->get();

        $eventsData = $role->events()
            ->with(['creatorRole', 'roles'])
            ->where('event_role.is_accepted', true)
            ->tap(fn ($events) => LinkRights::constrainListOf($role, $events))
            ->where('is_draft', false)
            ->where('name', '!=', '')
            ->whereNotNull('name')
            ->orderBy('starts_at', 'desc')
            ->get()
            ->map(fn ($event) => [
                'id' => UrlUtils::encodeId($event->id),
                'name' => $event->translatedName(),
                'starts_at' => $event->starts_at ? $event->getShortDateRangeDisplay('D, M j, Y') : null,
                'image_url' => $event->getImageUrl(),
            ]);

        return view('newsletter.segments', compact('role', 'segments', 'groups', 'eventsData'));
    }

    public function storeSegment(Request $request, AddSegmentAddresses $addSegmentAddresses)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:all_followers,all_subscribers,ticket_buyers,manual,group,waitlist',
            'filter_criteria' => 'nullable|array',
            'emails' => 'nullable|string',
        ]);

        $filterCriteria = $validated['filter_criteria'] ?? null;
        if (! empty($filterCriteria['event_id'])) {
            $filterCriteria['event_id'] = UrlUtils::decodeId($filterCriteria['event_id']);
        }

        $segment = NewsletterSegment::create([
            'role_id' => $role->id,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'filter_criteria' => $filterCriteria,
        ]);

        if ($validated['type'] === 'manual' && ! empty($validated['emails'])) {
            $addSegmentAddresses->handle($segment, $this->pastedAddresses($validated['emails']));
        }

        return back()->with('status', __('messages.segment_created'));
    }

    /**
     * A pasted list: an address a line, a name after a comma. A line with no address is left out.
     *
     * @return list<array{email: string, name: ?string}>
     */
    private function pastedAddresses(string $pasted): array
    {
        $entries = [];
        foreach (explode("\n", $pasted) as $line) {
            [$email, $name] = array_map('trim', explode(',', $line)) + [1 => null];
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $entries[] = ['email' => $email, 'name' => $name];
            }
        }

        return $entries;
    }

    public function updateSegment(Request $request, string $hash, UpdateSegment $updateSegment)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'filter_criteria' => 'nullable|array',
            'filter_criteria.event_id' => 'nullable|string',
            'filter_criteria.group_id' => 'nullable|integer',
        ]);

        $criteria = $validated['filter_criteria'] ?? [];
        $refused = $updateSegment->handle(new UpdateSegmentInput(
            segment: $segment->setRelation('role', $role),
            name: $validated['name'],
            filterSent: $request->has('filter_criteria'),
            eventId: filled($criteria['event_id'] ?? null) ? UrlUtils::decodeId($criteria['event_id']) : null,
            groupId: (int) ($criteria['group_id'] ?? 0),
        ));

        if ($refused) {
            return back()->withErrors([$refused === SegmentRefused::NotYourEvent ? 'filter_criteria.event_id' : 'filter_criteria.group_id' => __('messages.not_authorized')]);
        }

        return back()->with('status', __('messages.segment_updated'));
    }

    public function deleteSegment(Request $request, string $hash, DeleteSegment $deleteSegment)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if (! $deleteSegment->handle($segment)) {
            return back()->with('error', __('messages.segment_in_use'));
        }

        return back()->with('status', __('messages.segment_deleted'));
    }

    public function editSegment(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        return view('newsletter.segment-edit', (new SegmentEditPage)->forSchedule($role, $segment, $request->get('sort_by', 'created_at'), $request->get('sort_dir', 'desc')));
    }

    public function storeSegmentUser(Request $request, string $hash, AddSegmentAddresses $addSegmentAddresses)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->where('type', 'manual')
            ->firstOrFail();

        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'name' => 'nullable|string|max:255',
        ]);

        if (! $addSegmentAddresses->handle($segment, [['email' => $validated['email'], 'name' => $validated['name'] ?? '']])) {
            return back()->with('error', __('messages.email_already_in_segment'));
        }

        return back()->with('status', __('messages.subscriber_added'));
    }

    public function updateSegmentUser(Request $request, string $hash, string $userHash, UpdateSegmentAddress $updateSegmentAddress)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->where('type', 'manual')
            ->firstOrFail();

        $segmentUser = $segment->segmentUsers()
            ->where('id', UrlUtils::decodeId($userHash))
            ->firstOrFail();

        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'name' => 'nullable|string|max:255',
        ]);

        if (! $updateSegmentAddress->handle($segmentUser, $validated['email'], $validated['name'] ?? '')) {
            return back()->with('error', __('messages.email_already_in_segment'));
        }

        return back()->with('status', __('messages.subscriber_updated'));
    }

    public function deleteSegmentUser(Request $request, string $hash, string $userHash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->where('type', 'manual')
            ->firstOrFail();

        $segment->segmentUsers()
            ->where('id', UrlUtils::decodeId($userHash))
            ->firstOrFail()
            ->delete();

        return back()->with('status', __('messages.subscriber_removed'));
    }

    public function importForm(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $manualSegments = NewsletterSegment::where('role_id', $role->id)
            ->where('type', 'manual')
            ->get();

        return view('newsletter.import', compact('role', 'manualSegments'));
    }

    public function importStore(Request $request, AddSegmentAddresses $addSegmentAddresses)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $request->merge(['entries' => PostedRows::read($request->input('entries'))]);

        $validated = $request->validate([
            'segment_target' => 'required|in:new,existing',
            'segment_name' => 'required_if:segment_target,new|nullable|string|max:255',
            'segment_id' => 'required_if:segment_target,existing|nullable|string',
            'entries' => 'required|array|min:1|max:10000',
            'entries.*.email' => 'required|email',
            'entries.*.name' => 'nullable|string|max:255',
        ], [
            'entries.*.email.required' => __('messages.row_error', ['row' => ':index', 'error' => __('messages.email_required')]),
            'entries.*.email.email' => __('messages.row_error', ['row' => ':index', 'error' => __('messages.invalid_email')]),
        ]);

        if ($validated['segment_target'] === 'new') {
            $segment = NewsletterSegment::create([
                'role_id' => $role->id,
                'name' => $validated['segment_name'],
                'type' => 'manual',
            ]);
        } else {
            $segment = NewsletterSegment::where('role_id', $role->id)
                ->where('id', UrlUtils::decodeId($validated['segment_id']))
                ->where('type', 'manual')
                ->firstOrFail();
        }

        $imported = DB::transaction(fn () => $addSegmentAddresses->handle(
            $segment,
            array_map(fn (array $entry) => ['email' => $entry['email'], 'name' => $entry['name'] ?? ''], $validated['entries'])
        ));

        if (! $imported) {
            return back()->with('error', __('messages.emails_already_in_segment'));
        }

        return redirect()->route('newsletter.segments', $this->roleIdParam($role))
            ->with('status', __('messages.emails_imported', ['count' => $imported]));
    }
}
