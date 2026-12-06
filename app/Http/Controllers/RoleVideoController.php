<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoleVideoRemoveRequest;
use App\Http\Requests\RoleVideoSaveRequest;
use App\Http\Requests\RoleVideosSaveRequest;
use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Outbound\YouTubeSearch;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\VideoUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * Videos for the acts on a schedule's events: matching acts without one, the YouTube search (a
 * member's and a guest's), saving and removing. Moved verbatim out of RoleController
 * (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleVideoController extends Controller
{
    public function getTalentRolesWithoutVideos(Request $request, $subdomain)
    {
        if (! auth()->user()->isMember($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Get upcoming events for this curator. creatorRole is eager loaded because
        // getGuestUrl() below reads it through getGuestUrlData(); venue and role() both reuse the
        // already loaded roles collection, so they cost nothing extra.
        $upcomingEvents = Event::with(['roles', 'creatorRole'])
            ->upcomingOrOngoing()
            ->whereIn('id', function ($query) use ($role) {
                $query->select('event_id')
                    ->from('event_role')
                    ->where('role_id', $role->id)
                    ->where('is_accepted', true);
            })
            ->orderBy('starts_at')
            ->get();

        // Get talent roles from these events that don't have YouTube videos
        $talentRoles = collect();

        foreach ($upcomingEvents as $event) {
            foreach ($event->roles as $eventRole) {
                // Claimed acts curate their own profile: EventController::clearVideos and
                // VideoUtils::canRemoveVideo both refuse them, so offering them here would let a
                // curator attach a video they could never take back off.
                //
                // `'[]'` needs no test of its own - it is a non-empty string, so `! $x` already
                // excludes it. It is the tombstone the Skip button writes, meaning "a person looked
                // at this act and decided it gets no video"; do not "fix" this into `!== '[]'`,
                // which would invert Skip and offer those acts forever.
                if ($eventRole->isTalent() && ! $eventRole->isClaimed() && ! $eventRole->youtube_links) {
                    // Check if we already have this role
                    if (! $talentRoles->contains('id', $eventRole->id)) {
                        $talentRoles->push([
                            'id' => $eventRole->id,
                            'name' => $eventRole->name,
                            'description' => $eventRole->description,
                            'profile_image_url' => $eventRole->profile_image_url,
                            'event_name' => $event->name,
                            // Pretty, not the raw Y-m-d H:i:s: the matcher renders this now.
                            'event_date' => $event->localStartsAt(true),
                            // The booking is what tells a curator which of two identically named
                            // acts this is, so the matcher links out to it. The subdomain is passed
                            // explicitly because this is a schedule-scoped screen: without it the
                            // helper resolves the event's own home schedule, a different tenant.
                            'event_url' => $event->getGuestUrl($role->subdomain),
                        ]);
                    }
                }
            }
        }

        return response()->json($talentRoles->values());
    }

    public function searchYouTube(Request $request, $subdomain)
    {
        if (! auth()->user()->isMember($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Any schedule type: the import page offers a video for each performer it reads on a
        // venue's or a talent's import too, and a curator-only guard answered those with a 403
        // that the page showed as "Error searching for videos." (the guest endpoint never had it).
        Role::subdomain($subdomain)->firstOrFail();

        $query = $request->get('q');

        if (empty($query)) {
            return response()->json(['success' => false, 'message' => __('messages.query_required')]);
        }

        try {
            $videos = YouTubeSearch::searchYouTube($query);

            return response()->json([
                'success' => true,
                'videos' => $videos,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('messages.error_searching_videos'),
            ]);
        }
    }

    public function guestSearchYouTube(Request $request, $subdomain)
    {
        // For guest users, we don't require authentication but we do validate the subdomain: a
        // deleted schedule, or an unpublished one to anybody outside it, answers as an unknown one.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        $query = $request->get('q');

        if (empty($query)) {
            return response()->json(['success' => false, 'message' => __('messages.query_required')]);
        }

        // Check if YouTube API key is configured
        $apiKey = config('services.google.backend');
        if (! $apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'YouTube API key not configured. Please contact the administrator.',
            ]);
        }

        try {
            $videos = YouTubeSearch::searchYouTube($query);

            if (empty($videos)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.no_videos_found'),
                ]);
            }

            return response()->json([
                'success' => true,
                'videos' => $videos,
            ]);
        } catch (\Exception $e) {

            return response()->json([
                'success' => false,
                'message' => __('messages.error_searching_videos'),
            ]);
        }
    }

    public function saveVideo(RoleVideoSaveRequest $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $talentRole = Role::find($request->role_id);

        if (! $talentRole || ! $talentRole->isTalent()) {
            return response()->json(['success' => false, 'message' => __('messages.talent_role_not_found')]);
        }

        // A claimed act owns its own videos. Without this a curator could attach one here and then
        // have no way to remove it: VideoUtils::canRemoveVideo and EventController::clearVideos
        // both refuse claimed targets, so writes would reach a set removals cannot.
        if ($talentRole->isClaimed()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Verify this talent is in one of the curator's accepted events
        if (! VideoUtils::sharesAcceptedEvent($role, $talentRole)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Add the video to the talent role's YouTube links
        $existingLinks = $talentRole->youtube_links ? json_decode($talentRole->youtube_links, true) : [];

        $newLink = [
            'url' => $request->video_url,
            'title' => $request->video_title,
            'type' => 'youtube',
        ];

        $existingLinks[] = $newLink;

        $talentRole->youtube_links = json_encode($existingLinks);
        $talentRole->save();

        return response()->json([
            'success' => true,
            'message' => __('messages.video_saved_successfully'),
        ]);
    }

    public function saveVideos(RoleVideosSaveRequest $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $talentRole = Role::find($request->role_id);

        if (! $talentRole || ! $talentRole->isTalent()) {
            return response()->json(['success' => false, 'message' => __('messages.talent_role_not_found')]);
        }

        // See saveVideo(): a claimed act owns its own videos, and removals refuse claimed targets.
        if ($talentRole->isClaimed()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Verify this talent is in one of the curator's accepted events
        if (! VideoUtils::sharesAcceptedEvent($role, $talentRole)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Add the videos to the talent role's YouTube links
        $existingLinks = $talentRole->youtube_links ? json_decode($talentRole->youtube_links, true) : [];

        foreach ($request->videos as $video) {
            $newLink = [
                'url' => $video['url'],
                'title' => $video['title'],
                'type' => 'youtube',
            ];

            $existingLinks[] = $newLink;
        }

        $talentRole->youtube_links = json_encode($existingLinks);
        $talentRole->save();

        return response()->json([
            'success' => true,
            'message' => __('messages.videos_saved_successfully'),
        ]);
    }

    /**
     * Remove a single video from a schedule's youtube_links, from the guest pages.
     *
     * A full-page form POST rather than fetch(): these routes sit behind the app_subdomain
     * middleware, so a request from a guest host is 302'd to app.<domain>. fetch() would follow
     * that redirect as a bodyless GET, and an absolute cross-origin fetch is blocked because CORS
     * is scoped to api/*. The form posts to app_url() and redirects back.
     */
    public function removeVideo(RoleVideoRemoveRequest $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $targetId = UrlUtils::decodeId($request->role_hash);
        $target = $targetId ? Role::find($targetId) : null;

        if (! $target) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (! VideoUtils::canRemoveVideo(auth()->user(), $target, $role)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $links = $target->decodeLinks('youtube_links');
        $remaining = VideoUtils::removeByUrl($links, $request->video_url);

        // Nothing matched: a double submit, or the nightly re-check got there first. Not an error.
        if (count($remaining) === count($links)) {
            return redirect()->back()->with('message', __('messages.video_removed'));
        }

        // Direct assignment, not update(): youtube_links is not fillable, and fill() drops guarded
        // keys silently.
        $target->youtube_links = VideoUtils::encodeLinks($remaining);
        $target->save();

        // Filed against the VIEWED schedule, not the target. auditLog() only surfaces schedule.*
        // rows whose model_id is the schedule being viewed, and it requires isEditor on that
        // schedule - so a row filed against an unclaimed act lands somewhere with no team and no
        // reachable admin panel, where nobody can ever read it. The target is named in the
        // metadata, which audit-log.blade.php renders as the row's detail for schedule.* actions.
        AuditService::log(
            AuditService::SCHEDULE_VIDEO_REMOVE,
            auth()->id(),
            'Role',
            $role->id,
            ['url' => $request->video_url, 'schedule' => $target->name],
            null,
            $target->name
        );

        return redirect()->back()->with('message', __('messages.video_removed'));
    }
}
