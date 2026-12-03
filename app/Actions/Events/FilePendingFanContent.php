<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Models\Role;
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
 * Moved verbatim out of HomeController (lane 12e): it still reads auth() and flashes to the session.
 */
final class FilePendingFanContent
{
    public function handle(array $pending): ?string
    {
        $eventId = UrlUtils::decodeId($pending['event_hash'] ?? '');
        if (! $eventId) {
            return null;
        }

        $event = Event::with(['parts', 'roles'])->find($eventId);
        if (! $event) {
            return null;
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

        if ($pending['type'] === 'video') {
            $youtubeUrl = $pending['youtube_url'] ?? '';
            $embedUrl = YouTubeLinks::getYouTubeEmbed($youtubeUrl);
            if (! $embedUrl) {
                return $returnUrl;
            }

            // Store only the canonical watch URL so no guest-controlled query string is persisted
            $youtubeUrl = YouTubeLinks::getCanonicalYouTubeUrl($youtubeUrl);

            // Check for duplicate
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

            if (! $exists) {
                $video = EventVideo::create([
                    'event_id' => $event->id,
                    'event_part_id' => $eventPartId ?: null,
                    'event_date' => $eventDate,
                    'user_id' => auth()->id(),
                    'youtube_url' => $youtubeUrl,
                    'is_approved' => false,
                ]);
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
                session()->flash('scroll_to', 'pending-video-'.$video->id);
            }

            session()->flash('message', __('messages.video_submitted'));
        } elseif ($pending['type'] === 'comment') {
            $commentText = $pending['comment'] ?? '';
            if (! $commentText) {
                return $returnUrl;
            }

            $comment = EventComment::create([
                'event_id' => $event->id,
                'event_part_id' => $eventPartId ?: null,
                'event_date' => $eventDate,
                'user_id' => auth()->id(),
                'comment' => $commentText,
                'is_approved' => false,
            ]);
            $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
            session()->flash('scroll_to', 'pending-comment-'.$comment->id);

            session()->flash('message', __('messages.comment_submitted'));
        } elseif ($pending['type'] === 'photo') {
            if ($role && ! (new ScheduleLimits($role))->canUploadPhoto()) {
                $tempFilename = $pending['temp_filename'] ?? '';
                if ($tempFilename) {
                    Storage::delete('temp/'.$tempFilename);
                }
                session()->flash('error', __('messages.photo_limit_reached'));

                return $returnUrl;
            }

            $tempFilename = $pending['temp_filename'] ?? '';
            $extension = $pending['extension'] ?? '';
            if (! $tempFilename || ! $extension) {
                if ($tempFilename) {
                    Storage::delete('temp/'.$tempFilename);
                }

                return $returnUrl;
            }

            if (! Storage::exists('temp/'.$tempFilename)) {
                return $returnUrl;
            }

            $filename = 'photo_'.Str::random(32).'.'.$extension;
            Storage::move('temp/'.$tempFilename, StoredFiles::path($filename));

            $photo = EventPhoto::create([
                'event_id' => $event->id,
                'event_part_id' => $eventPartId ?: null,
                'event_date' => $eventDate,
                'user_id' => auth()->id(),
                'photo_url' => $filename,
                'is_approved' => false,
            ]);

            if (($pending['return_to'] ?? null) === 'gallery') {
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate, gallery: true);
            } else {
                $returnUrl = (new EventUrls($event))->fanContentReturnUrl($pending['subdomain'], $eventDate);
                session()->flash('scroll_to', 'pending-photo-'.$photo->id);
            }

            session()->flash('message', __('messages.photo_submitted'));
        }

        return $returnUrl;
    }
}
