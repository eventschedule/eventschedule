<?php

namespace App\Http\Controllers;

use App\Http\Requests\RoleVideoRemoveRequest;
use App\Http\Requests\RoleVideoSaveRequest;
use App\Http\Requests\RoleVideosSaveRequest;
use App\Models\Role;
use App\Queries\Schedules\VideoMatcherActs;
use App\Services\Admin\AuditService;
use App\Services\Outbound\YouTubeSearch;
use App\Services\Schedules\ActVideos;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\VideoUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Videos for the acts on a schedule's events: matching acts without one, the YouTube search (a
 * member's and a guest's), saving, skipping and taking a Skip back, and removing. Moved out of
 * RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleVideoController extends Controller
{
    /**
     * The Videos tab's list: the acts still to match, the ones skipped (so a Skip can be taken
     * back), and whether this install can search YouTube at all.
     */
    public function getTalentRolesWithoutVideos(Request $request, $subdomain)
    {
        if (! auth()->user()->isActiveMember($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $list = (new VideoMatcherActs($role))->load();

        return response()->json([
            'acts' => $list->acts,
            'skipped' => $list->skipped,
            'search_available' => (bool) config('services.google.backend'),
        ]);
    }

    public function searchYouTube(Request $request, $subdomain)
    {
        if (! auth()->user()->isActiveMember($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Any schedule type: the import page offers a video for each performer it reads on a
        // venue's or a talent's import too, and a curator-only guard answered those with a 403
        // that the page showed as "Error searching for videos." (the guest endpoint never had it).
        $role = Role::subdomain($subdomain)->firstOrFail();

        return $this->searchAnswer($request, $role, false);
    }

    public function guestSearchYouTube(Request $request, $subdomain)
    {
        // For guest users, we don't require authentication but we do validate the subdomain: a
        // deleted schedule, or an unpublished one to anybody outside it, answers as an unknown one.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        return $this->searchAnswer($request, $role, true);
    }

    /**
     * One search, answered for the page: the videos, or why there are none. "Not available" (no
     * key, or the day's quota spent) is said as such, never as "no videos found", because the
     * Videos tab offers Skip on an act with nothing found, and a Skip is for good.
     */
    private function searchAnswer(Request $request, Role $role, bool $guest)
    {
        // A string or nothing: `?q[]=` and `?name[]=` are arrays, which find() would refuse with a 500.
        $query = is_string($request->get('q')) ? trim($request->get('q')) : '';
        $name = is_string($request->get('name')) ? $request->get('name') : null;

        if ($query === '') {
            return response()->json(['success' => false, 'message' => __('messages.query_required')]);
        }

        try {
            $answer = YouTubeSearch::find($query, $role->country_code, $role->language_code, $name);
        } catch (\Exception $e) {
            report($e);
            $answer = ['status' => YouTubeSearch::FAILED, 'videos' => []];
        }

        $message = match ($answer['status']) {
            YouTubeSearch::OK => $guest && ! $answer['videos'] ? __('messages.no_videos_found') : null,
            YouTubeSearch::UNAVAILABLE => __('messages.youtube_search_unavailable'),
            YouTubeSearch::INVALID => __('messages.youtube_search_too_long'),
            default => __('messages.error_searching_videos'),
        };

        return response()->json($message === null
            ? ['success' => true, 'videos' => $answer['videos']]
            : ['success' => false, 'status' => $answer['status'], 'message' => $message]);
    }

    public function saveVideo(RoleVideoSaveRequest $request, $subdomain)
    {
        $act = $this->actFor($request, $subdomain);
        if (! $act instanceof Role) {
            return $act;
        }

        ActVideos::add($act, [['url' => $request->video_url, 'title' => $request->video_title]]);

        return response()->json([
            'success' => true,
            'message' => __('messages.video_saved_successfully'),
        ]);
    }

    /** The videos chosen for an act, or with none a Skip. */
    public function saveVideos(RoleVideosSaveRequest $request, $subdomain)
    {
        $act = $this->actFor($request, $subdomain);
        if (! $act instanceof Role) {
            return $act;
        }

        ActVideos::add($act, array_map(fn ($video) => ['url' => $video['url'], 'title' => $video['title']], $request->videos ?? []));

        return response()->json([
            'success' => true,
            'message' => __('messages.videos_saved_successfully'),
        ]);
    }

    /** Takes back a Skip: the act is offered on the Videos tab again. */
    public function restoreVideoAct(Request $request, $subdomain)
    {
        $act = $this->actFor($request, $subdomain);
        if (! $act instanceof Role) {
            return $act;
        }

        // False when it was not skipped (taken back in another tab, or given a video since): the
        // page then leaves its list alone.
        $restored = ActVideos::restore($act);

        return response()->json($restored ? ['success' => true] : ['success' => false, 'message' => __('messages.error_saving_videos')]);
    }

    /**
     * The act a curator's editor may write videos onto: one they run themselves, or one nobody
     * runs on one of the curator's accepted events (an act somebody else runs chooses its own, and
     * VideoUtils::canRemoveVideo() and clearVideos refuse it, so a video written here could never
     * be taken back). Otherwise the answer to send.
     */
    private function actFor(Request $request, string $subdomain): Role|JsonResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $act = Role::find((int) $request->input('role_id'));

        if (! $act || ! $act->isTalent()) {
            return response()->json(['success' => false, 'message' => __('messages.talent_role_not_found')]);
        }

        // The same two ways in as VideoUtils::canRemoveVideo(): an act this person runs, or one
        // nobody runs on one of the curator's accepted events.
        if (! auth()->user()->isEditor($act->subdomain)
            && (! VideoUtils::isPlaceholder($act) || ! VideoUtils::sharesAcceptedEvent($role, $act))) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        return $act;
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
