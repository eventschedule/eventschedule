<?php

namespace App\Http\Controllers;

use App\Models\Newsletter;
use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * The platform's newsletter segments: the list, each segment and its members, and the user search
 * a member is picked with.
 *
 * Moved verbatim out of AdminNewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class AdminNewsletterSegmentController extends Controller
{
    public function segments()
    {
        $segments = NewsletterSegment::whereNull('role_id')
            ->get();

        foreach ($segments as $segment) {
            $segment->recipient_count = $segment->recipientCount();
        }

        return view('admin.newsletters.segments', compact('segments'));
    }

    public function storeSegment(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            // plan_tier only where there are plans: on a plain selfhost every schedule is
            // enterprise whatever roles.plan_type says, so "Free" would reach everyone.
            'type' => 'required|in:all_users,'.(config('app.hosted') ? 'plan_tier,' : '').'signup_date,admins,manual',
            'filter_criteria' => 'nullable|array',
            'filter_criteria.plan_type' => 'nullable|string|in:free,pro,enterprise',
            'filter_criteria.date_from' => 'nullable|date',
            'filter_criteria.date_to' => 'nullable|date|after_or_equal:filter_criteria.date_from',
        ]);

        NewsletterSegment::create([
            'role_id' => null,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'filter_criteria' => $validated['filter_criteria'] ?? null,
        ]);

        return back()->with('status', __('messages.segment_created'));
    }

    public function deleteSegment(string $hash)
    {
        $segment = NewsletterSegment::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $inUse = Newsletter::admin()
            ->whereIn('status', ['draft', 'scheduled'])
            ->whereJsonContains('segment_ids', $segment->id)
            ->exists();

        if ($inUse) {
            return back()->with('error', __('messages.segment_in_use'));
        }

        $segment->delete();

        return back()->with('status', __('messages.segment_deleted'));
    }

    public function updateSegment(Request $request, string $hash)
    {
        $segment = NewsletterSegment::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $segment->update(['name' => $validated['name']]);

        return back()->with('status', __('messages.segment_updated'));
    }

    public function editSegment(string $hash)
    {
        $segment = NewsletterSegment::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($segment->type === 'manual') {
            $subscribers = $segment->segmentUsers()->orderBy('created_at', 'desc')->paginate(50);
            $recipientCount = $segment->segmentUsers()->count();
        } else {
            $recipients = $segment->resolveRecipients();
            $recipientCount = $recipients->unique('email')->count();
            $subscribers = $recipients->take(50);
        }

        return view('admin.newsletters.segment-edit', compact('segment', 'subscribers', 'recipientCount'));
    }

    public function storeSegmentUser(Request $request, string $hash)
    {
        $segment = NewsletterSegment::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->where('type', 'manual')
            ->firstOrFail();

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $user = User::findOrFail($validated['user_id']);

        $exists = $segment->segmentUsers()
            ->where('email', strtolower($user->email))
            ->exists();

        if ($exists) {
            return back()->with('error', __('messages.email_already_in_segment'));
        }

        NewsletterSegmentUser::create([
            'newsletter_segment_id' => $segment->id,
            'email' => strtolower($user->email),
            'name' => $user->name,
            'user_id' => $user->id,
            'created_at' => now(),
        ]);

        return back()->with('status', __('messages.subscriber_added'));
    }

    public function deleteSegmentUser(Request $request, string $hash, string $userHash)
    {
        $segment = NewsletterSegment::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->where('type', 'manual')
            ->firstOrFail();

        $segmentUser = $segment->segmentUsers()
            ->where('id', UrlUtils::decodeId($userHash))
            ->firstOrFail();

        $segmentUser->delete();

        return back()->with('status', __('messages.subscriber_removed'));
    }

    public function searchUsers(Request $request)
    {
        $request->validate([
            'q' => 'required|string|min:2',
        ]);

        $q = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('q'));

        $users = User::where(function ($query) use ($q) {
            $query->where('name', 'LIKE', "%{$q}%")
                ->orWhere('email', 'LIKE', "%{$q}%");
        })
            ->select('id', 'name', 'email')
            ->limit(10)
            ->get();

        return response()->json($users);
    }
}
