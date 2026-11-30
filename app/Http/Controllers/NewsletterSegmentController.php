<?php

namespace App\Http\Controllers;

use App\Models\Newsletter;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\User;
use App\Utils\UrlUtils;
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
            $segment->recipient_count = $segment->recipientCount();
        }

        $groups = $role->groups()->orderBy('name')->get();

        $eventsData = $role->events()
            ->with('creatorRole')
            ->where('event_role.is_accepted', true)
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

    public function storeSegment(Request $request)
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

        // Add manual users if provided
        if ($validated['type'] === 'manual' && ! empty($validated['emails'])) {
            $emails = array_filter(array_map('trim', explode("\n", $validated['emails'])));
            $seen = [];
            foreach ($emails as $line) {
                $parts = array_map('trim', explode(',', $line));
                $email = strtolower($parts[0] ?? '');
                $name = $parts[1] ?? null;
                if (filter_var($email, FILTER_VALIDATE_EMAIL) && ! in_array($email, $seen)) {
                    $seen[] = $email;
                    NewsletterSegmentUser::create([
                        'newsletter_segment_id' => $segment->id,
                        'email' => $email,
                        'name' => $name,
                        'created_at' => now(),
                    ]);
                }
            }
        }

        return back()->with('status', __('messages.segment_created'));
    }

    public function updateSegment(Request $request, string $hash)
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

        $changes = ['name' => $validated['name']];

        // The filter changes only when the page sent one, and only the one this type has. A
        // rename used to post no filter and so wiped the event a ticket buyers segment was
        // narrowed to, which then reached the buyers of every event.
        if ($request->has('filter_criteria')) {
            $criteria = $validated['filter_criteria'] ?? [];
            // Whatever else the segment is narrowed by (a date range) stays as it was.
            $kept = is_array($segment->filter_criteria) ? $segment->filter_criteria : [];

            if (in_array($segment->type, ['ticket_buyers', 'waitlist'], true)) {
                $eventId = filled($criteria['event_id'] ?? null) ? UrlUtils::decodeId($criteria['event_id']) : null;
                // One of this schedule's events, or the one the segment already had.
                if ($eventId && $eventId !== (int) ($kept['event_id'] ?? 0) && ! $role->events()->where('events.id', $eventId)->exists()) {
                    return back()->withErrors(['filter_criteria.event_id' => __('messages.not_authorized')]);
                }
                unset($kept['event_id']);
                if ($eventId) {
                    $kept['event_id'] = $eventId;
                }
                $changes['filter_criteria'] = $kept ?: null;
            } elseif ($segment->type === 'group') {
                $groupId = (int) ($criteria['group_id'] ?? 0);
                if (! $role->groups()->where('id', $groupId)->exists()) {
                    return back()->withErrors(['filter_criteria.group_id' => __('messages.not_authorized')]);
                }
                $changes['filter_criteria'] = ['group_id' => $groupId] + $kept;
            }
        }

        $segment->update($changes);

        return back()->with('status', __('messages.segment_updated'));
    }

    public function deleteSegment(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $inUse = Newsletter::where('role_id', $role->id)
            ->whereIn('status', ['draft', 'scheduled'])
            ->whereJsonContains('segment_ids', $segment->id)
            ->exists();

        if ($inUse) {
            return back()->with('error', __('messages.segment_in_use'));
        }

        $segment->delete();

        return back()->with('status', __('messages.segment_deleted'));
    }

    public function editSegment(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segment = NewsletterSegment::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $recipientCount = $segment->recipientCount();

        $sortBy = 'created_at';
        $sortDir = 'desc';

        if ($segment->type === 'manual') {
            $sortBy = $request->get('sort_by', 'created_at');
            $sortDir = strtolower($request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            $allowedSortColumns = ['name', 'email', 'created_at'];
            if (! in_array($sortBy, $allowedSortColumns)) {
                $sortBy = 'created_at';
            }

            $subscribers = $segment->segmentUsers()
                ->orderBy($sortBy, $sortDir)
                ->paginate(50)
                ->withQueryString();
        } else {
            $subscribers = $segment->resolveRecipients()->take(50);
        }

        // The choices for the one filter this type has, so it can be changed here: before, a
        // segment of the wrong event had to be deleted and made again.
        $filterEvents = [];
        if (in_array($segment->type, ['ticket_buyers', 'waitlist'], true)) {
            $filterEvents = $role->events()
                ->with('creatorRole')
                ->where('event_role.is_accepted', true)
                ->where('is_draft', false)
                ->where('name', '!=', '')
                ->whereNotNull('name')
                ->orderBy('starts_at', 'desc')
                ->get()
                ->map(fn ($event) => [
                    'id' => $event->id,
                    'hash' => UrlUtils::encodeId($event->id),
                    'name' => $event->translatedName(),
                    'date' => $event->starts_at ? $event->getShortDateRangeDisplay('M j, Y') : null,
                ])
                ->all();

            // The event the segment is narrowed to stays a choice even when it is no longer one of
            // the list's (a draft now, or turned down): otherwise the select would open on "All
            // events", and saving a new name would widen the segment to every buyer.
            $currentEventId = (int) ($segment->filter_criteria['event_id'] ?? 0);
            if ($currentEventId && ! collect($filterEvents)->contains('id', $currentEventId)) {
                $current = $role->events()->where('events.id', $currentEventId)->first();
                array_unshift($filterEvents, [
                    'id' => $currentEventId,
                    'hash' => UrlUtils::encodeId($currentEventId),
                    'name' => $current?->translatedName() ?: '#'.UrlUtils::encodeId($currentEventId),
                    'date' => $current?->starts_at ? $current->getShortDateRangeDisplay('M j, Y') : null,
                ]);
            }
        }
        $groups = $segment->type === 'group' ? $role->groups()->orderBy('name')->get() : collect();

        return view('newsletter.segment-edit', [
            'role' => $role,
            'segment' => $segment,
            'subscribers' => $subscribers,
            'recipientCount' => $recipientCount,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'filterEvents' => $filterEvents,
            'groups' => $groups,
        ]);
    }

    public function storeSegmentUser(Request $request, string $hash)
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

        $email = strtolower(trim($validated['email']));

        $exists = $segment->segmentUsers()->where('email', $email)->exists();
        if ($exists) {
            return back()->with('error', __('messages.email_already_in_segment'));
        }

        // A manual segment is a list of addresses (NewsletterSegment::resolveManual()), so adding
        // one creates no account for that person and makes them nobody's follower: they never
        // signed up for either. An existing account is linked only so its opt-outs apply.
        NewsletterSegmentUser::create([
            'newsletter_segment_id' => $segment->id,
            'user_id' => User::where('email', $email)->value('id'),
            'email' => $email,
            'name' => $validated['name'] ?? '',
            'created_at' => now(),
        ]);

        return back()->with('status', __('messages.subscriber_added'));
    }

    public function updateSegmentUser(Request $request, string $hash, string $userHash)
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

        $email = strtolower(trim($validated['email']));

        if ($email !== strtolower($segmentUser->email)) {
            $exists = $segment->segmentUsers()->where('email', $email)->exists();
            if ($exists) {
                return back()->with('error', __('messages.email_already_in_segment'));
            }
        }

        $segmentUser->update([
            'email' => $email,
            'name' => $validated['name'] ?? '',
        ]);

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

    public function importStore(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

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

        $result = DB::transaction(function () use ($segment, $validated) {
            $existingEmails = $segment->segmentUsers()
                ->pluck('email')
                ->map(fn ($e) => strtolower($e))
                ->toArray();

            // Addresses only, as in storeSegmentUser(): an import creates no accounts and no
            // follower links for people who never signed up. Existing accounts are linked so their
            // opt-outs apply.
            $allEmails = collect($validated['entries'])->pluck('email')->map(fn ($e) => strtolower(trim($e)))->unique();
            $existingUsers = User::whereIn('email', $allEmails)->get()->keyBy(fn ($u) => strtolower($u->email));

            $imported = 0;
            $duplicates = 0;
            $seen = [];
            foreach ($validated['entries'] as $entry) {
                $email = strtolower(trim($entry['email']));
                if (in_array($email, $seen) || in_array($email, $existingEmails)) {
                    $duplicates++;

                    continue;
                }
                $seen[] = $email;

                NewsletterSegmentUser::create([
                    'newsletter_segment_id' => $segment->id,
                    'user_id' => $existingUsers->get($email)?->id,
                    'email' => $email,
                    'name' => $entry['name'] ?? '',
                    'created_at' => now(),
                ]);
                $imported++;
            }

            return ['imported' => $imported, 'duplicates' => $duplicates];
        });

        if ($result['imported'] === 0) {
            $message = $result['duplicates'] > 0
                ? __('messages.emails_already_in_segment')
                : __('messages.no_valid_emails');

            return back()->with('error', $message);
        }

        return redirect()->route('newsletter.segments', $this->roleIdParam($role))
            ->with('status', __('messages.emails_imported', ['count' => $result['imported']]));
    }
}
