<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\RendersGuestNotFound;
use App\Http\Requests\EventCommentSubmitRequest;
use App\Http\Requests\EventPhotoSubmitRequest;
use App\Http\Requests\EventVideoSubmitRequest;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Models\Role;
use App\Models\User;
use App\Queries\Events\GuestEventLookup;
use App\Rules\ValidTurnstile;
use App\Services\Events\EventUrls;
use App\Services\Links\YouTubeLinks;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Storage\StoredFiles;
use App\Utils\HoneypotUtils;
use App\Utils\SlugUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fan videos, comments and photos: a visitor submits them, the event's editors approve or reject
 * them, and the photo gallery and its download show the approved ones.
 *
 * Moved verbatim out of EventController (docs/REFACTOR_PLAN.md, S2.8).
 */
class EventFanContentController extends Controller
{
    use RendersGuestNotFound;

    public function clearVideos(Request $request, $subdomain, $eventHash, $roleHash)
    {
        $event_id = UrlUtils::decodeId($eventHash);
        $role_id = UrlUtils::decodeId($roleHash);

        $event = Event::findOrFail($event_id);
        $user = $request->user();

        // Check if user can edit this event
        if ($user->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Clear YouTube videos for unclaimed roles in this event
        foreach ($event->roles as $role) {
            if (! $role->isClaimed() && $role->youtube_links && $role->id == $role_id) {
                $role->youtube_links = null;
                $role->save();
            }
        }

        return redirect()->back()->with('message', __('messages.videos_cleared'));
    }

    /**
     * Where to send an anonymous visitor when the schedule requires an account for fan content.
     *
     * Normally the sign-up page (which also offers "log in" for returning visitors). When this
     * install does not accept new registrations - a plain selfhost without ALLOW_REGISTRATION -
     * sign-up redirects straight to login, so send them there directly. Either way the pending
     * submission rides along in the session and is filed by FilePendingFanContent once they land.
     */
    private function fanContentAuthRedirect(array $pendingFanContent)
    {
        $route = public_registration_enabled() ? 'sign_up' : 'login';

        return redirect_with_pending_action(
            app_url(route($route, [], false)),
            ['pending_fan_content' => $pendingFanContent]
        );
    }

    /**
     * Validate the name/email an anonymous visitor supplied for a fan-content submission.
     *
     * Returns the attributes to store on the new row, or a RedirectResponse to bail with.
     * These forms have no per-field error display, so failures come back as a flash error
     * the guest page already renders.
     */
    private function guestSubmitterAttributes(Request $request)
    {
        // Honeypot. First, so submitPhoto bails before it writes the upload to temp.
        // This runs under exactly the condition that renders partials.fan-content-guest-fields,
        // so the field is always present when the check applies.
        if (HoneypotUtils::isTripped($request)) {
            return redirect()->back()->withInput()->with('error', __('messages.invalid_request'));
        }

        $name = trim((string) $request->input('guest_name'));
        $email = trim((string) $request->input('guest_email'));

        if ($name === '' || mb_strlen($name) > 255
            || $email === '' || mb_strlen($email) > 255
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->with('error', __('messages.fan_content_guest_details_required'));
        }

        $turnstile = new ValidTurnstile;
        if (! $turnstile->passes('cf-turnstile-response', $request->input('cf-turnstile-response'))) {
            return redirect()->back()->with('error', __('messages.turnstile_verification_failed'));
        }

        return [
            'guest_name' => $name,
            'guest_email' => mb_strtolower($email),
        ];
    }

    public function submitVideo(EventVideoSubmitRequest $request, $subdomain, $event_hash)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($event_hash);
        $event = Event::with('parts', 'roles')->findOrFail($event_id);

        if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            abort(404);
        }

        if (! $event->isFanVideosEnabled()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        if ($event->isMembersOnly() && ! $isMemberOrAdmin) {
            abort(404);
        }
        if ($event->is_private && ! $isMemberOrAdmin) {
            abort(404);
        }

        $youtubeUrl = trim($request->input('youtube_url'));
        $embedUrl = YouTubeLinks::getYouTubeEmbed($youtubeUrl);

        if (! $embedUrl) {
            return redirect()->back()->with('error', __('messages.invalid_youtube_url'));
        }

        // Store only the canonical watch URL so no guest-controlled query string is persisted
        $youtubeUrl = YouTubeLinks::getCanonicalYouTubeUrl($youtubeUrl);

        $guestAttributes = [];

        if (! auth()->check()) {
            if ($role->fan_content_require_account) {
                return $this->fanContentAuthRedirect([
                    'type' => 'video',
                    'subdomain' => $subdomain,
                    'event_hash' => $event_hash,
                    'youtube_url' => $youtubeUrl,
                    'event_part_id' => $request->input('event_part_id'),
                    'event_date' => $request->input('event_date'),
                    'return_url' => url()->previous(),
                ]);
            }

            $guestAttributes = $this->guestSubmitterAttributes($request);
            if (! is_array($guestAttributes)) {
                return $guestAttributes;
            }
        }

        $eventPartId = $request->input('event_part_id');
        if ($eventPartId) {
            $eventPartId = UrlUtils::decodeId($eventPartId);
            $part = $event->parts->firstWhere('id', $eventPartId);
            if (! $part) {
                return redirect()->back()->with('error', __('messages.not_authorized'));
            }
        }

        $eventDate = $event->days_of_week ? $request->input('event_date') : null;

        // Check for duplicate by video ID (normalizes different URL formats)
        $submittedVideoId = basename(parse_url($embedUrl, PHP_URL_PATH));
        $query = EventVideo::where('event_id', $event->id);
        if ($eventPartId) {
            $query->where('event_part_id', $eventPartId);
        } else {
            $query->whereNull('event_part_id');
        }
        if ($eventDate) {
            $query->where('event_date', $eventDate);
        }
        $exists = $query->get()->contains(function ($video) use ($submittedVideoId) {
            $existingEmbed = YouTubeLinks::getYouTubeEmbed($video->youtube_url);

            return $existingEmbed && basename(parse_url($existingEmbed, PHP_URL_PATH)) === $submittedVideoId;
        });

        if ($exists) {
            return redirect()->back()->with('error', __('messages.video_already_submitted'));
        }

        // Auto-approve if user is a member of any schedule associated with this event
        $isApproved = $request->user() ? $request->user()->canEditEvent($event) : false;

        $video = EventVideo::create(array_merge([
            'event_id' => $event->id,
            'event_part_id' => $eventPartId ?: null,
            'event_date' => $eventDate,
            'user_id' => $request->user()?->id,
            'youtube_url' => $youtubeUrl,
            'is_approved' => $isApproved,
        ], $guestAttributes));

        // Posting a comment, photo or video does not make anyone a follower: followers get the
        // schedule's newsletters, and only an explicit Follow says they want them.

        $message = $isApproved
            ? __('messages.video_submitted_approved')
            : __('messages.video_submitted');

        $redirect = redirect()->to((new EventUrls($event))->fanContentReturnUrl($subdomain, $eventDate))->with('message', $message);

        // The pending list on the guest page is keyed on the signed-in user, so a guest has
        // nothing to scroll to - the flash message is their confirmation.
        if ($isApproved) {
            $redirect = $redirect->with('scroll_to', 'gp-fan-content');
        } elseif ($request->user()) {
            $redirect = $redirect->with('scroll_to', 'pending-video-'.$video->id);
        }

        return $redirect;
    }

    public function submitComment(EventCommentSubmitRequest $request, $subdomain, $event_hash)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($event_hash);
        $event = Event::with('parts', 'roles')->findOrFail($event_id);

        if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            abort(404);
        }

        if (! $event->isFanCommentsEnabled()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        if ($event->isMembersOnly() && ! $isMemberOrAdmin) {
            abort(404);
        }
        if ($event->is_private && ! $isMemberOrAdmin) {
            abort(404);
        }

        $comment = strip_tags(trim($request->input('comment')));

        $guestAttributes = [];

        if (! auth()->check()) {
            if ($role->fan_content_require_account) {
                return $this->fanContentAuthRedirect([
                    'type' => 'comment',
                    'subdomain' => $subdomain,
                    'event_hash' => $event_hash,
                    'comment' => $comment,
                    'event_part_id' => $request->input('event_part_id'),
                    'event_date' => $request->input('event_date'),
                    'return_url' => url()->previous(),
                ]);
            }

            $guestAttributes = $this->guestSubmitterAttributes($request);
            if (! is_array($guestAttributes)) {
                return $guestAttributes;
            }
        }

        $eventPartId = $request->input('event_part_id');
        if ($eventPartId) {
            $eventPartId = UrlUtils::decodeId($eventPartId);
            $part = $event->parts->firstWhere('id', $eventPartId);
            if (! $part) {
                return redirect()->back()->with('error', __('messages.not_authorized'));
            }
        }

        $eventDate = $event->days_of_week ? $request->input('event_date') : null;

        // Auto-approve if user is a member of any schedule associated with this event
        $isApproved = $request->user() ? $request->user()->canEditEvent($event) : false;

        $eventComment = EventComment::create(array_merge([
            'event_id' => $event->id,
            'event_part_id' => $eventPartId ?: null,
            'event_date' => $eventDate,
            'user_id' => $request->user()?->id,
            'comment' => $comment,
            'is_approved' => $isApproved,
        ], $guestAttributes));

        // Posting a comment, photo or video does not make anyone a follower: followers get the
        // schedule's newsletters, and only an explicit Follow says they want them.

        $message = $isApproved
            ? __('messages.comment_submitted_approved')
            : __('messages.comment_submitted');

        $redirect = redirect()->to((new EventUrls($event))->fanContentReturnUrl($subdomain, $eventDate))->with('message', $message);

        // The pending list on the guest page is keyed on the signed-in user, so a guest has
        // nothing to scroll to - the flash message is their confirmation.
        if ($isApproved) {
            $redirect = $redirect->with('scroll_to', 'gp-fan-content');
        } elseif ($request->user()) {
            $redirect = $redirect->with('scroll_to', 'pending-comment-'.$eventComment->id);
        }

        return $redirect;
    }

    public function approveVideo(Request $request, $subdomain, $hash)
    {
        $id = UrlUtils::decodeId($hash);
        $video = EventVideo::with('event')->findOrFail($id);

        if ($request->user()->cannot('update', $video->event)) {
            return redirect()->to(url()->previous().'#section-fan-content')->with('error', __('messages.not_authorized'));
        }

        $video->is_approved = true;
        $video->save();

        return redirect()->to(url()->previous().'#section-fan-content')->with('message', __('messages.video_approved'));
    }

    public function rejectVideo(Request $request, $subdomain, $hash)
    {
        $id = UrlUtils::decodeId($hash);
        $video = EventVideo::with('event')->findOrFail($id);

        if ($request->user()->cannot('update', $video->event)) {
            return redirect()->to(url()->previous().'#section-fan-content')->with('error', __('messages.not_authorized'));
        }

        $video->delete();

        return redirect()->to(url()->previous().'#section-fan-content')->with('message', __('messages.video_rejected'));
    }

    public function approveComment(Request $request, $subdomain, $hash)
    {
        $id = UrlUtils::decodeId($hash);
        $comment = EventComment::with('event')->findOrFail($id);

        if ($request->user()->cannot('update', $comment->event)) {
            return redirect()->to(url()->previous().'#section-fan-content')->with('error', __('messages.not_authorized'));
        }

        $comment->is_approved = true;
        $comment->save();

        return redirect()->to(url()->previous().'#section-fan-content')->with('message', __('messages.comment_approved'));
    }

    public function rejectComment(Request $request, $subdomain, $hash)
    {
        $id = UrlUtils::decodeId($hash);
        $comment = EventComment::with('event')->findOrFail($id);

        if ($request->user()->cannot('update', $comment->event)) {
            return redirect()->to(url()->previous().'#section-fan-content')->with('error', __('messages.not_authorized'));
        }

        $comment->delete();

        return redirect()->to(url()->previous().'#section-fan-content')->with('message', __('messages.comment_rejected'));
    }

    public function submitPhoto(EventPhotoSubmitRequest $request, $subdomain, $event_hash)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($event_hash);
        $event = Event::with('parts', 'roles')->findOrFail($event_id);

        if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            abort(404);
        }

        if (! $event->isFanPhotosEnabled()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (! (new ScheduleLimits($role))->canUploadPhoto()) {
            return redirect()->back()->with('error', __('messages.photo_limit_reached'));
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        if ($event->isMembersOnly() && ! $isMemberOrAdmin) {
            abort(404);
        }
        if ($event->is_private && ! $isMemberOrAdmin) {
            abort(404);
        }

        $file = $request->file('photo');
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedExtensions)) {
            return redirect()->back()->with('error', __('messages.invalid_photo'));
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (! in_array($file->getMimeType(), $allowedMimes)) {
            return redirect()->back()->with('error', __('messages.invalid_photo'));
        }

        if (! @getimagesize($file->getPathname())) {
            return redirect()->back()->with('error', __('messages.invalid_photo'));
        }

        $guestAttributes = [];

        if (! auth()->check()) {
            if ($role->fan_content_require_account) {
                $tempFilename = 'photo_'.Str::random(32).'.'.$extension;
                $file->storeAs('temp', $tempFilename);

                return $this->fanContentAuthRedirect([
                    'type' => 'photo',
                    'subdomain' => $subdomain,
                    'event_hash' => $event_hash,
                    'temp_filename' => $tempFilename,
                    'extension' => $extension,
                    'event_part_id' => $request->input('event_part_id'),
                    'event_date' => $request->input('event_date'),
                    'return_url' => url()->previous(),
                    'return_to' => $request->input('return_to'),
                ]);
            }

            // Validated before the upload is stored, so a bad submission leaves no file behind.
            $guestAttributes = $this->guestSubmitterAttributes($request);
            if (! is_array($guestAttributes)) {
                return $guestAttributes;
            }
        }

        $eventPartId = $request->input('event_part_id');
        if ($eventPartId) {
            $eventPartId = UrlUtils::decodeId($eventPartId);
            $part = $event->parts->firstWhere('id', $eventPartId);
            if (! $part) {
                return redirect()->back()->with('error', __('messages.not_authorized'));
            }
        }

        $eventDate = $event->days_of_week ? $request->input('event_date') : null;

        $filename = 'photo_'.Str::random(32).'.'.$extension;
        StoredFiles::store($file, $filename);

        $isApproved = $request->user() ? $request->user()->canEditEvent($event) : false;

        $photo = EventPhoto::create(array_merge([
            'event_id' => $event->id,
            'event_part_id' => $eventPartId ?: null,
            'event_date' => $eventDate,
            'user_id' => $request->user()?->id,
            'photo_url' => $filename,
            'is_approved' => $isApproved,
        ], $guestAttributes));

        // Posting a comment, photo or video does not make anyone a follower: followers get the
        // schedule's newsletters, and only an explicit Follow says they want them.

        $message = $isApproved
            ? __('messages.photo_submitted_approved')
            : __('messages.photo_submitted');

        if ($request->input('return_to') === 'gallery') {
            $redirect = redirect()->to((new EventUrls($event))->fanContentReturnUrl($subdomain, $eventDate, gallery: true))->with('message', $message);
        } else {
            $redirect = redirect()->to((new EventUrls($event))->fanContentReturnUrl($subdomain, $eventDate))->with('message', $message);

            // The pending list on the guest page is keyed on the signed-in user, so a guest has
            // nothing to scroll to - the flash message is their confirmation.
            if ($isApproved) {
                $redirect = $redirect->with('scroll_to', 'gp-fan-content');
            } elseif ($request->user()) {
                $redirect = $redirect->with('scroll_to', 'pending-photo-'.$photo->id);
            }
        }

        return $redirect;
    }

    public function approvePhoto(Request $request, $subdomain, $hash)
    {
        $id = UrlUtils::decodeId($hash);
        $photo = EventPhoto::with('event')->findOrFail($id);

        if ($request->user()->cannot('update', $photo->event)) {
            return redirect()->to(url()->previous().'#section-fan-content')->with('error', __('messages.not_authorized'));
        }

        $photo->is_approved = true;
        $photo->save();

        return redirect()->to(url()->previous().'#section-fan-content')->with('message', __('messages.photo_approved'));
    }

    public function rejectPhoto(Request $request, $subdomain, $hash)
    {
        $id = UrlUtils::decodeId($hash);
        $photo = EventPhoto::with('event')->findOrFail($id);

        if ($request->user()->cannot('update', $photo->event)) {
            return redirect()->to(url()->previous().'#section-fan-content')->with('error', __('messages.not_authorized'));
        }

        $photo->delete();

        return redirect()->to(url()->previous().'#section-fan-content')->with('message', __('messages.photo_rejected'));
    }

    public function downloadPhotos(Request $request, $subdomain, $event_hash)
    {
        $role = Role::where('subdomain', $subdomain)->firstOrFail();

        if (! $role->isPro()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($event_hash);
        $event = Event::findOrFail($event_id);

        if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            abort(404);
        }

        if (! $request->user()->canEditEvent($event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $photos = EventPhoto::where('event_id', $event->id)
            ->where('is_approved', true)
            ->get();

        if ($photos->isEmpty()) {
            return redirect()->back()->with('error', __('messages.no_photos_to_download'));
        }

        // Romanized so a non-Latin event name does not download as "photos--2026-08-07.zip".
        $zipFilename = 'photos-'.SlugUtils::slugOrRomanize($event->name, 'event').'-'.now()->format('Y-m-d').'.zip';
        $zipPath = storage_path('app/temp/'.$zipFilename);

        if (! is_dir(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }

        $zip = new \ZipArchive;
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return redirect()->back()->with('error', __('messages.something_went_wrong'));
        }

        foreach ($photos as $index => $photo) {
            $rawPath = $photo->getAttributes()['photo_url'];
            if (! $rawPath) {
                continue;
            }

            $storagePath = StoredFiles::path($rawPath);

            try {
                $contents = Storage::get($storagePath);
                if ($contents) {
                    $extension = pathinfo($rawPath, PATHINFO_EXTENSION) ?: 'jpg';
                    $zip->addFromString(($index + 1).'-'.SlugUtils::slugOrRomanize($event->name, 'event').'.'.$extension, $contents);
                }
            } catch (\Exception $e) {
                report($e);

                continue;
            }
        }

        $zip->close();

        return response()->download($zipPath, $zipFilename)->deleteFileAfterSend(true);
    }

    public function photoGallery(Request $request, $subdomain, $slug = '', $id = null, $date = null)
    {
        $role = Role::subdomain($subdomain)->first();

        // The same answers viewGuest() gives. is_deleted for its reason: the API delete, unfollow
        // and merge paths soft-delete without renaming, and the event page already stopped serving
        // those rows. And a 404 rather than the old redirect to the app, which a crawler read as a
        // soft 404 on the app host. platformNotFound() for both this and the unpublished answer
        // below, so the two stay the same answer even with ?embed=1 on the address.
        if (! $role || $role->is_deleted) {
            return $this->platformNotFound();
        }

        if (! $role->isClaimed()) {
            $user = auth()->user();

            // A placeholder answers only at its root (viewGuestUnclaimed()), and sends every deeper
            // path into the app; so does an unpublished schedule, for its own people. Anybody else
            // gets what an address matching no schedule gets: the schedule's own 404 would name it.
            if ((new ScheduleAccess($role))->isClaimable() || ($user && ($user->isMember($role->subdomain) || $user->isAdmin()))) {
                return redirect(app_url());
            }

            return $this->platformNotFound();
        }

        // Locale handling. ?lang[]=x is an array, which is_valid_language_code()'s ?string
        // signature cannot take, so only a string is honoured (as in viewGuest()).
        $lang = is_string($request->lang) ? $request->lang : null;

        if ($lang) {
            if (is_valid_language_code($lang)) {
                app()->setLocale($lang);

                if ($lang == $role->translation_language_code && $lang != $role->language_code) {
                    session()->put('translate', true);
                } else {
                    session()->forget('translate');
                }
            } else {
                // Drop only ?lang=. url() would strip the whole query string with it.
                return redirect(request()->fullUrlWithoutQuery('lang'));
            }
        } elseif (session()->has('translate')) {
            app()->setLocale($role->translation_language_code);
        } elseif (is_valid_language_code($role->language_code)) {
            app()->setLocale($role->language_code);
        }

        // The route only constrains {date} to \d{4}-\d{2}-\d{2}, which 2026-13-45 satisfies and
        // Carbon::parse() throws on. Null it before anything parses it; $routeDate remembers that
        // the URL carried one, so it can be redirected once the event is known.
        $routeDate = $date;
        if ($date && ! Event::isOccurrenceDate($date)) {
            $date = null;
        }

        $eventIdParam = $id ? UrlUtils::decodeId($id) : null;
        $event = $slug ? app(GuestEventLookup::class)->getEvent($subdomain, $slug, $date, $eventIdParam, $role) : null;

        if (! $event) {
            // Same reasoning as viewGuest's bottom rung: a gallery address that names nothing must
            // say so rather than bounce, or the two surfaces disagree about what a dead link is.
            return $this->guestNotFound($role, $slug);
        }

        // Privacy check
        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        // An appointment booking answers like an event that is not there, as its page does. See
        // Event::isMembersOnly().
        if ($event->isAppointment() && ! $isMemberOrAdmin) {
            return $this->guestNotFound($role, $slug);
        }

        // Draft and internal events (both is_draft=true) are members-only - a non-member must not
        // reach the fan-photo gallery by direct link, matching the guest event page guard.
        if ($event->is_draft && ! $isMemberOrAdmin) {
            return redirect($role->getGuestUrl());
        }

        // Unlisted (is_private, no password) events are reachable by direct link, so their fan-photo
        // gallery is too. Password-protected ones still hit the password gate below.

        // Only a real occurrence survives, so the two redirects below never send the visitor to a
        // dated event URL that would bounce them a second time.
        if ($date && ! $event->matchesDate($date, $event->scheduleTimezone())) {
            $date = null;
        }

        // Password gate. `?: false`, never null: getGuestUrl() reads null as "the series' first
        // date", which need not be an occurrence.
        $bypassPassword = $isMemberOrAdmin || session()->has('event_password_'.$event->id);
        if ($event->isPasswordProtected() && ! $bypassPassword) {
            return redirect($event->getGuestUrl($subdomain, $date ?: false));
        }

        // Redirect if fan photos are disabled
        if (! $event->isFanPhotosEnabled()) {
            return redirect($event->getGuestUrl($subdomain, $date ?: false));
        }

        // The event page's rule (RoleGuestController::viewGuest()): a date in the URL has to be a real
        // occurrence, or every well-formed date is another 200, self-canonical gallery. A path date
        // that is not one - or that isOccurrenceDate() already nulled - goes to the UNDATED gallery,
        // keeping the query, as a 302 because an owner can re-include an excluded date. reflash()
        // keeps a flash from the previous request alive across the extra hop.
        if ($routeDate && ! $date) {
            session()->reflash();

            $target = (new EventUrls($event))->getUndatedGuestUrl($subdomain).'/photos';

            if ($query = $request->getQueryString()) {
                $target .= '?'.$query;
            }

            return redirect($target, 302);
        }

        // The occurrence the URL asked for, taken before the fill-in below puts a date the visitor
        // did NOT ask for in its place (RoleGuestController::viewGuest()'s $requestedOccurrence). A
        // dated gallery shows that night's photos and is its own canonical; the undated one is the
        // series gallery, which names no date, and whose next-occurrence fill-in moves every week.
        $occurrenceDate = $date;

        // An undated gallery of a series shows its next REAL occurrence. This used to scan
        // days_of_week in an unbounded `while (true)`, which never ended on '0000000' and answered
        // TODAY for a monthly or yearly event (saveEvent() stores '1111111' for those). Null when
        // nothing occurs within a year, which the photo filter and the view both take as "no
        // date": every photo shows, and uploads are not pinned to an occurrence.
        if (! $date && $event->days_of_week) {
            $date = $event->nextOccurrenceFrom();
        }

        // Load photos
        $event->loadMissing(['approvedPhotos.user', 'parts.approvedPhotos.user']);

        // Determine otherRole (same logic as viewGuest)
        $otherRole = null;
        if ($role->isCurator()) {
            $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
            $claimedTalent = $talentRoles->first(fn ($r) => $r->isClaimed());
            if ($claimedTalent) {
                $otherRole = $claimedTalent;
            } elseif ($event->venue && $event->venue->isClaimed()) {
                $otherRole = $event->venue;
            } else {
                $otherRole = $role;
            }
        } elseif ($event->venue) {
            if ($event->venue->subdomain == $subdomain) {
                $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
                $otherRole = $talentRoles->count() > 0
                    ? ($talentRoles->firstWhere('subdomain', $slug) ?? $talentRoles->first())
                    : $role;
            } else {
                $otherRole = $event->venue;
            }
        } else {
            $otherRole = $role;
        }

        // Collect all approved photos
        $allPhotos = collect();
        foreach ($event->parts as $part) {
            $partPhotos = $part->approvedPhotos;
            if ($event->days_of_week && $date) {
                $partPhotos = $partPhotos->filter(fn ($p) => $p->event_date === $date || $p->event_date === null);
            }
            foreach ($partPhotos as $photo) {
                $allPhotos->push($photo);
            }
        }
        $eventPhotos = $event->approvedPhotos->whereNull('event_part_id');
        if ($event->days_of_week && $date) {
            $eventPhotos = $eventPhotos->filter(fn ($p) => $p->event_date === $date || $p->event_date === null);
        }
        foreach ($eventPhotos as $photo) {
            $allPhotos->push($photo);
        }

        // User's pending photos
        $myPendingPhotos = collect();
        if (auth()->check()) {
            $myPendingPhotos = EventPhoto::where('event_id', $event->id)
                ->where('user_id', auth()->id())
                ->where('is_approved', false)
                ->get();
        }

        $photoLimitReached = ! (new ScheduleLimits($role))->canUploadPhoto();

        // Fonts
        $fonts = [];
        if ($event->venue) {
            $fonts[] = $event->venue->font_family;
        }
        foreach ($event->roles as $each) {
            if ($each->isClaimed() && $each->isTalent()) {
                $fonts[] = $each->font_family;
            }
        }
        $fonts = array_unique($fonts);

        return response()->view('event/photo-gallery', compact(
            'subdomain',
            'role',
            'otherRole',
            'event',
            'date',
            'occurrenceDate',
            'fonts',
            'allPhotos',
            'myPendingPhotos',
            'photoLimitReached',
        ));
    }
}
