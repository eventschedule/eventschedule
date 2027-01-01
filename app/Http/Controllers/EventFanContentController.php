<?php

namespace App\Http\Controllers;

use App\Actions\Events\AddFanContent;
use App\Actions\Events\AddFanContentInput;
use App\Actions\Events\AddFanContentRefused;
use App\Actions\Schedules\Guest\GuestPageOutcome;
use App\Actions\Schedules\Guest\ResolveGuestPage;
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
use App\Services\Accounts\Blocklist;
use App\Services\Events\EventUrls;
use App\Services\Events\FanContentLanding;
use App\Services\Events\FanContentRules;
use App\Services\Links\YouTubeLinks;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\VideoUtils;
use App\Services\Storage\StoredFiles;
use App\Utils\HoneypotUtils;
use App\Utils\SlugUtils;
use App\Utils\UrlUtils;
use App\View\Events\PhotoGalleryPage;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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

    public function __construct(private ResolveGuestPage $resolveGuestPage) {}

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

        // Clear YouTube videos for an act on this event that nobody runs (VideoUtils::isPlaceholder():
        // an act whose owner's address is unverified is still theirs).
        foreach ($event->roles as $role) {
            if ($role->id == $role_id && $role->youtube_links && VideoUtils::isPlaceholder($role)) {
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
     * Back to the page a post came from with the reason it was not taken, said where its form was, and
     * with what was typed still in it. A photo has to be chosen again: a browser keeps no file.
     */
    private function refused(Request $request, string $kind, string $why): RedirectResponse
    {
        return redirect()->back()
            ->withFragment(FanContentLanding::ANSWER)
            ->withInput($request->only(['comment', 'youtube_url', 'guest_name', 'guest_email']))
            ->with('error', $why)
            ->with('fan_answer', ['kind' => $kind, 'part' => $request->input('event_part_id')]);
    }

    /**
     * Validate the name/email an anonymous visitor supplied for a fan-content submission.
     *
     * Returns the attributes to store on the new row, or a RedirectResponse to bail with.
     * These forms have no per-field error display, so a failure is answered where the form was
     * (refused()).
     */
    private function guestSubmitterAttributes(Request $request, string $kind)
    {
        // Honeypot. First, so submitPhoto bails before it writes the upload to temp.
        // This runs under exactly the condition that renders partials.fan-content-guest-fields,
        // so the field is always present when the check applies.
        if (HoneypotUtils::isTripped($request)) {
            return $this->refused($request, $kind, __('messages.invalid_request'));
        }

        $name = trim((string) $request->input('guest_name'));
        $email = trim((string) $request->input('guest_email'));

        if ($name === '' || mb_strlen($name) > 255
            || $email === '' || mb_strlen($email) > 255
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->refused($request, $kind, __('messages.fan_content_guest_details_required'));
        }

        // The operator's list (/admin/blocked): the address typed, its domain, or the network
        // posted from. The sentence says which of the two, as at sign-up (NotBlocklisted).
        if ($entry = Blocklist::postRefusal($email, $request)) {
            return $this->refused($request, $kind, __($entry->type === Blocklist::IP ? 'messages.fan_content_refused_address' : 'messages.signup_refused_email'));
        }

        $turnstile = new ValidTurnstile;
        if (! $turnstile->passes('cf-turnstile-response', $request->input('cf-turnstile-response'))) {
            return $this->refused($request, $kind, __('messages.turnstile_verification_failed'));
        }

        return [
            'guest_name' => $name,
            'guest_email' => mb_strtolower($email),
        ];
    }

    /**
     * The schedule and the event a post is for, or the way back for one they do not take. What is
     * not there for this visitor is a 404.
     *
     * @return array{Role, Event}|RedirectResponse
     */
    private function postedTo(Request $request, string $kind, $subdomain, $event_hash): array|RedirectResponse
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);
        if (is_demo_role($role)) {
            return $this->refused($request, $kind, __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($event_hash);
        $event = Event::with('parts', 'roles')->findOrFail($event_id);

        $passwordGiven = session()->has('event_password_'.$event->id);

        return match ((new FanContentRules($event))->refusal($role, $subdomain, $kind, auth()->user(), $passwordGiven)) {
            null => [$role, $event],
            FanContentRules::NOT_FOUND => abort(404),
            FanContentRules::NOT_TAKEN => $this->refused($request, $kind, __('messages.not_authorized')),
            FanContentRules::PHOTO_LIMIT => $this->refused($request, $kind, __('messages.photo_limit_reached')),
        };
    }

    /**
     * Who a post is from when nobody is signed in: the name and address to keep with it, none for
     * somebody signed in, or the answer that stops it here - the way back, or the way to an account
     * where the schedule asks for one.
     *
     * @param  Closure(): array<string, string|null>  $waiting  what waits in the session until there is an account
     */
    private function signedOutPoster(Request $request, string $kind, Role $role, Closure $waiting): array|RedirectResponse
    {
        if (auth()->check()) {
            return [];
        }

        if ($role->fan_content_require_account) {
            return $this->fanContentAuthRedirect($waiting());
        }

        return $this->guestSubmitterAttributes($request, $kind);
    }

    /** A post that waits for an account: what was posted ($content), and where. */
    private function waitingPost(Request $request, string $kind, $subdomain, $event_hash, array $content): array
    {
        return [
            'type' => $kind,
            'subdomain' => $subdomain,
            'event_hash' => $event_hash,
            'event_part_id' => $request->input('event_part_id'),
            'event_date' => $request->input('event_date'),
            'return_url' => url()->previous(),
        ] + $content;
    }

    /**
     * Stores a post its door let through and sends its poster to where it is shown.
     *
     * Posting a comment, photo or video does not make anyone a follower: followers get the
     * schedule's newsletters, and only an explicit Follow says they want them.
     *
     * @param  array<string, string>  $guest  a signed-out poster's name and address
     * @param  string|Closure(): string  $content  what is stored, or for a photo what puts its file away,
     *                                             run only once nothing refuses the post
     */
    private function storePost(Request $request, string $kind, $subdomain, Event $event, array $guest, string|Closure $content, bool $gallery = false): RedirectResponse
    {
        $eventPartId = (new FanContentRules($event))->partId($request->input('event_part_id'));
        if ($eventPartId === false) {
            return $this->refused($request, $kind, __('messages.not_authorized'));
        }

        $post = app(AddFanContent::class)->handle(new AddFanContentInput(
            kind: $kind,
            event: $event,
            eventPartId: $eventPartId,
            eventDate: $request->input('event_date'),
            user: $request->user(),
            content: value($content),
            guest: $guest,
        ));

        // A comment dropped as spam is answered as one that waits for approval.
        if ($post instanceof AddFanContentRefused && $post->code === AddFanContentRefused::DROPPED) {
            $landing = FanContentLanding::dropped($event, $subdomain, $request->input('event_date'), $eventPartId);

            return redirect()->to($landing->url)->with($landing->flash);
        }

        // The same video (by its YouTube id) is already on the event, its part and on a series its date.
        if ($post instanceof AddFanContentRefused) {
            return $this->refused($request, $kind, __('messages.video_already_submitted'));
        }

        $landing = FanContentLanding::of($post, $event, $subdomain, $gallery);

        return redirect()->to($landing->url)->with($landing->flash);
    }

    public function submitVideo(EventVideoSubmitRequest $request, $subdomain, $event_hash)
    {
        $to = $this->postedTo($request, FanContentRules::VIDEO, $subdomain, $event_hash);
        if ($to instanceof RedirectResponse) {
            return $to;
        }
        [$role, $event] = $to;

        // Store only the canonical watch URL so no guest-controlled query string is persisted
        $youtubeUrl = YouTubeLinks::getCanonicalYouTubeUrl(trim($request->input('youtube_url')));
        if (! $youtubeUrl) {
            return $this->refused($request, FanContentRules::VIDEO, __('messages.invalid_youtube_url'));
        }

        $guest = $this->signedOutPoster($request, FanContentRules::VIDEO, $role, fn () => $this->waitingPost($request, FanContentRules::VIDEO, $subdomain, $event_hash, [
            'youtube_url' => $youtubeUrl,
        ]));
        if ($guest instanceof RedirectResponse) {
            return $guest;
        }

        return $this->storePost($request, FanContentRules::VIDEO, $subdomain, $event, $guest, $youtubeUrl);
    }

    public function submitComment(EventCommentSubmitRequest $request, $subdomain, $event_hash)
    {
        $to = $this->postedTo($request, FanContentRules::COMMENT, $subdomain, $event_hash);
        if ($to instanceof RedirectResponse) {
            return $to;
        }
        [$role, $event] = $to;

        $comment = $request->input('comment');

        $guest = $this->signedOutPoster($request, FanContentRules::COMMENT, $role, fn () => $this->waitingPost($request, FanContentRules::COMMENT, $subdomain, $event_hash, [
            'comment' => $comment,
        ]));
        if ($guest instanceof RedirectResponse) {
            return $guest;
        }

        return $this->storePost($request, FanContentRules::COMMENT, $subdomain, $event, $guest, $comment);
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
        $to = $this->postedTo($request, FanContentRules::PHOTO, $subdomain, $event_hash);
        if ($to instanceof RedirectResponse) {
            return $to;
        }
        [$role, $event] = $to;

        $file = $request->file('photo');
        $extension = $this->photoExtension($file);
        if (! $extension) {
            return $this->refused($request, FanContentRules::PHOTO, __('messages.invalid_photo'));
        }

        // A visitor's name and address are checked before the upload is stored, so a bad submission
        // leaves no file behind.
        $guest = $this->signedOutPoster($request, FanContentRules::PHOTO, $role, function () use ($request, $subdomain, $event_hash, $file, $extension) {
            $tempFilename = 'photo_'.Str::random(32).'.'.$extension;
            $file->storeAs('temp', $tempFilename);

            return $this->waitingPost($request, FanContentRules::PHOTO, $subdomain, $event_hash, [
                'temp_filename' => $tempFilename,
                'extension' => $extension,
                'return_to' => $request->input('return_to'),
            ]);
        });
        if ($guest instanceof RedirectResponse) {
            return $guest;
        }

        $store = function () use ($file, $extension) {
            $filename = 'photo_'.Str::random(32).'.'.$extension;
            StoredFiles::store($file, $filename);

            return $filename;
        };

        return $this->storePost($request, FanContentRules::PHOTO, $subdomain, $event, $guest, $store, gallery: $request->input('return_to') === 'gallery');
    }

    /** The extension a photo is stored under, or null for an upload that is no picture. */
    private function photoExtension(UploadedFile $file): ?string
    {
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedExtensions)) {
            return null;
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (! in_array($file->getMimeType(), $allowedMimes)) {
            return null;
        }

        return @getimagesize($file->getPathname()) ? $extension : null;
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
        // A file of this download's own: two events can have one name, and be somebody else's.
        $zipPath = storage_path('app/temp/photos_'.Str::random(32).'.zip');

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
            }
        }

        $zip->close();

        return response()->download($zipPath, $zipFilename)->deleteFileAfterSend(true);
    }

    public function photoGallery(Request $request, $subdomain, $slug = '', $id = null, $date = null)
    {
        // The event page's own rule (ResolveGuestPage): a missing, deleted or unpublished schedule
        // is a 404, the platform's because the schedule's would name it, and an unpublished one
        // sends its own people into the app.
        $role = $this->resolveGuestPage->schedule($subdomain, auth()->user());
        if ($role instanceof GuestPageOutcome) {
            return $role->kind === 'redirect' ? redirect($role->url, $role->status) : $this->platformNotFound();
        }

        // A placeholder answers only at its root (viewGuestUnclaimed()), and sends every deeper
        // path into the app.
        if (! $role->isClaimed()) {
            return redirect(app_url());
        }

        if ($redirect = $this->galleryLocale($request, $role)) {
            return $redirect;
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

        $otherRole = $this->resolveGuestPage->shownBeside($role, $event, $subdomain, $slug);

        return response()->view('event/photo-gallery', app(PhotoGalleryPage::class)->build($role, $otherRole, $event, $subdomain, $date, $occurrenceDate, $user));
    }

    /**
     * The gallery's language: ?lang= (the translation language, remembered in the session, or
     * another, which forgets it), else the remembered translation, else the schedule's. Returns
     * the redirect that drops a ?lang= that is no language, or null. The event page's own
     * (RoleGuestController::applyGuestLanguage()) drops the schedule's language as well.
     */
    private function galleryLocale(Request $request, Role $role): ?RedirectResponse
    {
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

        return null;
    }
}
