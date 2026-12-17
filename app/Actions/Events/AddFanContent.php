<?php

namespace App\Actions\Events;

use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Services\Accounts\SpamWatch;
use App\Services\Events\FanContentRules;
use App\Services\Links\YouTubeLinks;
use Illuminate\Support\Facades\Log;

/**
 * A video, comment or photo posted on an event page, stored on the event: the night it is for and
 * whether it is approved at once (FanContentRules), the duplicate check (a video the event, its part
 * and on a series its date already has) and the row. Its doors are EventFanContentController's
 * submitVideo(), submitComment() and submitPhoto(), and FilePendingFanContent for a post that waited
 * for sign-in; each decides the part it accepts, and its wording.
 *
 * A comment that carries a link beside a watched word or the payment-proof sign
 * (SpamWatch::commentSpamRule()) is dropped here, for every door: nothing is stored, so nobody is
 * told of it, and the door answers as it answers a comment that waits for approval, so the poster
 * learns nothing. Whoever edits the event is not read: what they post is up at once anyway.
 */
final class AddFanContent
{
    /**
     * The new row, AddFanContentRefused::DUPLICATE when the video is already there, or
     * AddFanContentRefused::DROPPED for a comment that reads as spam.
     */
    public function handle(AddFanContentInput $input): EventVideo|EventComment|EventPhoto|AddFanContentRefused
    {
        $rules = new FanContentRules($input->event);
        $eventDate = $rules->night($input->eventDate);

        if ($input->kind === FanContentRules::VIDEO && $this->hasVideo($input, $eventDate)) {
            return new AddFanContentRefused(AddFanContentRefused::DUPLICATE);
        }

        if ($input->kind === FanContentRules::COMMENT && ! $rules->approvedAtOnce($input->user)
            && ($rule = SpamWatch::commentSpamRule($input->content)) !== null) {
            // Which event and which rule, never who sent it or what it said.
            Log::info('Fan content dropped as spam', ['event_id' => $input->event->id, 'rule' => $rule]);

            return new AddFanContentRefused(AddFanContentRefused::DROPPED);
        }

        $row = [
            'event_id' => $input->event->id,
            'event_part_id' => $input->eventPartId,
            'event_date' => $eventDate,
            'user_id' => $input->user?->id,
            'is_approved' => $rules->approvedAtOnce($input->user),
        ] + $input->guest;

        return match ($input->kind) {
            FanContentRules::VIDEO => EventVideo::create($row + ['youtube_url' => $input->content]),
            FanContentRules::COMMENT => EventComment::create($row + ['comment' => $input->content]),
            FanContentRules::PHOTO => EventPhoto::create($row + ['photo_url' => $input->content]),
        };
    }

    /**
     * Whether the event already has this video, by its YouTube id (one video has many addresses):
     * within the same part, or none, and on a series within the same date.
     */
    private function hasVideo(AddFanContentInput $input, ?string $eventDate): bool
    {
        $submittedVideoId = basename(parse_url(YouTubeLinks::getYouTubeEmbed($input->content), PHP_URL_PATH));
        $query = EventVideo::where('event_id', $input->event->id);
        if ($input->eventPartId) {
            $query->where('event_part_id', $input->eventPartId);
        } else {
            $query->whereNull('event_part_id');
        }
        if ($eventDate) {
            $query->where('event_date', $eventDate);
        }

        return $query->get()->contains(function ($video) use ($submittedVideoId) {
            $existingEmbed = YouTubeLinks::getYouTubeEmbed($video->youtube_url);

            return $existingEmbed && basename(parse_url($existingEmbed, PHP_URL_PATH)) === $submittedVideoId;
        });
    }
}
