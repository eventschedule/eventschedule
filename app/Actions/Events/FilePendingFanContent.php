<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\FanContentLanding;
use App\Services\Events\FanContentRules;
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
        $event = $this->event($pending);
        if (! $event) {
            return new PendingFanContentFiled(null, []);
        }

        $back = $this->wayBack($pending['return_url'] ?? null);

        if ($pending['type'] === FanContentRules::PHOTO && $this->isOverPhotoLimit($pending)) {
            $this->throwAway($pending);

            return new PendingFanContentFiled($back, ['error' => __('messages.photo_limit_reached')]);
        }

        $content = match ($pending['type']) {
            FanContentRules::VIDEO => $this->video($pending),
            FanContentRules::COMMENT => $pending['comment'] ?? null,
            FanContentRules::PHOTO => $this->photo($pending),
            default => null,
        };

        return filled($content) ? $this->file($pending, $user, $event, $content, $back) : new PendingFanContentFiled($back, []);
    }

    private function event(array $pending): ?Event
    {
        $eventId = UrlUtils::decodeId($pending['event_hash'] ?? '');

        return $eventId ? Event::with(['parts', 'roles'])->find($eventId) : null;
    }

    /** The video's canonical watch address, so no guest-controlled query string is stored, or null when it is not YouTube's. */
    private function video(array $pending): ?string
    {
        return YouTubeLinks::getCanonicalYouTubeUrl($pending['youtube_url'] ?? '');
    }

    /** Whether the schedule's plan has no room for another photo, asked again now that the poster is back. */
    private function isOverPhotoLimit(array $pending): bool
    {
        $role = Role::where('subdomain', $pending['subdomain'] ?? '')->first();

        return $role && ! (new ScheduleLimits($role))->canUploadPhoto();
    }

    /** The name the upload is kept under, moved to its place from where it waited, or null when it is gone. */
    private function photo(array $pending): ?string
    {
        $tempFilename = $pending['temp_filename'] ?? '';
        $extension = $pending['extension'] ?? '';
        if (! $tempFilename || ! $extension) {
            $this->throwAway($pending);

            return null;
        }

        if (! Storage::exists('temp/'.$tempFilename)) {
            return null;
        }

        $filename = 'photo_'.Str::random(32).'.'.$extension;
        Storage::move('temp/'.$tempFilename, StoredFiles::path($filename));

        return $filename;
    }

    /** Deletes the upload that waited. */
    private function throwAway(array $pending): void
    {
        $tempFilename = $pending['temp_filename'] ?? '';
        if ($tempFilename) {
            Storage::delete('temp/'.$tempFilename);
        }
    }

    /** Stores the post and answers where its poster lands: on it, or where they came from for a video already there. */
    private function file(array $pending, User $user, Event $event, string $content, ?string $back): PendingFanContentFiled
    {
        // Another event's part is dropped, and the post kept.
        $eventPartId = (new FanContentRules($event))->partId($pending['event_part_id'] ?? null) ?: null;

        $post = app(AddFanContent::class)->handle(new AddFanContentInput(
            kind: $pending['type'],
            event: $event,
            eventPartId: $eventPartId,
            eventDate: $pending['event_date'] ?? null,
            user: $user,
            content: $content,
        ));

        if ($post instanceof AddFanContentRefused && $post->code === AddFanContentRefused::DROPPED) {
            $landing = FanContentLanding::dropped($event, $pending['subdomain'], $pending['event_date'] ?? null, $eventPartId);

            return new PendingFanContentFiled($landing->url, $landing->flash);
        }

        if ($post instanceof AddFanContentRefused) {
            return new PendingFanContentFiled($back, ['error' => __('messages.video_already_submitted')]);
        }

        $landing = FanContentLanding::of($post, $event, $pending['subdomain'], gallery: ($pending['return_to'] ?? null) === 'gallery');

        return new PendingFanContentFiled($landing->url, $landing->flash);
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
