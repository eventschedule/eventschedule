<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\EventUrls;
use App\Services\Links\YouTubeLinks;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A comment, video or photo that waited in the session (`pending_fan_content`) while its poster signed
 * in, because the schedule asks for an account first (EventFanContentController): filed once they land
 * on the dashboard (HomeController::home()). Answers where to send the browser, or null to go on.
 *
 * The person is the one who just signed in; what to tell them comes back with where to send them, and
 * the door flashes it (PendingFanContentFiled). The duplicate check and the row are AddFanContent's, as
 * on the event page, and so is the rest since 2026-12-06 (the owner's decision): what someone who edits
 * the event posted is approved at once, and a video the event already has is told so. One thing differs
 * on purpose: a post naming a part of another event is kept, without the part, where the event page
 * refuses it, because here the person has already signed up to send it.
 */
final class FilePendingFanContent
{
    public function handle(array $pending, User $user): PendingFanContentFiled
    {
        $flash = [];

        $eventId = UrlUtils::decodeId($pending['event_hash'] ?? '');
        if (! $eventId) {
            return new PendingFanContentFiled(null, $flash);
        }

        $event = Event::with(['parts', 'roles'])->find($eventId);
        if (! $event) {
            return new PendingFanContentFiled(null, $flash);
        }

        $role = Role::where('subdomain', $pending['subdomain'] ?? '')->first();

        $eventPartId = $pending['event_part_id'] ?? null;
        if ($eventPartId) {
            $eventPartId = UrlUtils::decodeId($eventPartId);
            $part = $event->parts->firstWhere('id', $eventPartId);
            if (! $part) {
                $eventPartId = null;
            }
        }

        $eventDate = $event->days_of_week ? ($pending['event_date'] ?? null) : null;
        $returnUrl = $pending['return_url'] ?? null;
        $returnUrl = $this->wayBack($returnUrl);

        // As on the event page: whoever edits the event does not wait for themselves.
        $isApproved = $user->canEditEvent($event);

        if ($pending['type'] === 'video') {
            $youtubeUrl = $pending['youtube_url'] ?? '';
            $embedUrl = YouTubeLinks::getYouTubeEmbed($youtubeUrl);
            if (! $embedUrl) {
                return new PendingFanContentFiled($returnUrl, $flash);
            }

            // Store only the canonical watch URL so no guest-controlled query string is persisted
            $youtubeUrl = YouTubeLinks::getCanonicalYouTubeUrl($youtubeUrl);

            $video = app(AddFanContent::class)->handle(new AddFanContentInput(
                kind: AddFanContentInput::VIDEO,
                event: $event,
                eventPartId: $eventPartId ?: null,
                eventDate: $eventDate,
                userId: $user->id,
                isApproved: $isApproved,
                content: $youtubeUrl,
            ));

            if ($video instanceof AddFanContentRefused) {
                $flash['error'] = __('messages.video_already_submitted');

                return new PendingFanContentFiled($returnUrl, $flash);
            }

            $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
            $flash['scroll_to'] = $isApproved ? 'gp-fan-content' : 'pending-video-'.$video->id;
            $flash['message'] = $isApproved ? __('messages.video_submitted_approved') : __('messages.video_submitted');
        } elseif ($pending['type'] === 'comment') {
            $commentText = $pending['comment'] ?? '';
            if (! $commentText) {
                return new PendingFanContentFiled($returnUrl, $flash);
            }

            $comment = app(AddFanContent::class)->handle(new AddFanContentInput(
                kind: AddFanContentInput::COMMENT,
                event: $event,
                eventPartId: $eventPartId ?: null,
                eventDate: $eventDate,
                userId: $user->id,
                isApproved: $isApproved,
                content: $commentText,
            ));
            $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
            $flash['scroll_to'] = $isApproved ? 'gp-fan-content' : 'pending-comment-'.$comment->id;

            $flash['message'] = $isApproved ? __('messages.comment_submitted_approved') : __('messages.comment_submitted');
        } elseif ($pending['type'] === 'photo') {
            if ($role && ! (new ScheduleLimits($role))->canUploadPhoto()) {
                $tempFilename = $pending['temp_filename'] ?? '';
                if ($tempFilename) {
                    Storage::delete('temp/'.$tempFilename);
                }
                $flash['error'] = __('messages.photo_limit_reached');

                return new PendingFanContentFiled($returnUrl, $flash);
            }

            $tempFilename = $pending['temp_filename'] ?? '';
            $extension = $pending['extension'] ?? '';
            if (! $tempFilename || ! $extension) {
                if ($tempFilename) {
                    Storage::delete('temp/'.$tempFilename);
                }

                return new PendingFanContentFiled($returnUrl, $flash);
            }

            if (! Storage::exists('temp/'.$tempFilename)) {
                return new PendingFanContentFiled($returnUrl, $flash);
            }

            $filename = 'photo_'.Str::random(32).'.'.$extension;
            Storage::move('temp/'.$tempFilename, StoredFiles::path($filename));

            $photo = app(AddFanContent::class)->handle(new AddFanContentInput(
                kind: AddFanContentInput::PHOTO,
                event: $event,
                eventPartId: $eventPartId ?: null,
                eventDate: $eventDate,
                userId: $user->id,
                isApproved: $isApproved,
                content: $filename,
            ));

            if (($pending['return_to'] ?? null) === 'gallery') {
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate, gallery: true);
            } else {
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
                $flash['scroll_to'] = $isApproved ? 'gp-fan-content' : 'pending-photo-'.$photo->id;
            }

            $flash['message'] = $isApproved ? __('messages.photo_submitted_approved') : __('messages.photo_submitted');
        }

        return new PendingFanContentFiled($returnUrl, $flash);
    }

    /**
     * The address the post was made from, kept only when it is this install's own (its host, a
     * subdomain of it, or a schedule's custom domain that answers) and not a script.
     */
    private function wayBack($returnUrl)
    {
        if ($returnUrl) {
            $parsedUrl = parse_url($returnUrl);
            $appHost = parse_url(config('app.url'), PHP_URL_HOST);
            if (isset($parsedUrl['host']) && $parsedUrl['host'] !== $appHost && ! str_ends_with($parsedUrl['host'], '.'.$appHost)) {
                // Allow return URLs on valid custom domains
                $isCustomDomain = Role::where('custom_domain_host', $parsedUrl['host'])
                    ->where('custom_domain_mode', 'direct')
                    ->where('custom_domain_status', 'active')
                    ->exists();
                if (! $isCustomDomain) {
                    $returnUrl = null;
                }
            }
            $lowerUrl = strtolower(trim($returnUrl ?? ''));
            if (str_starts_with($lowerUrl, 'javascript:') || str_starts_with($lowerUrl, 'data:')) {
                $returnUrl = null;
            }
        }

        return $returnUrl;
    }
}
