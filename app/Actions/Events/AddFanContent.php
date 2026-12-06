<?php

namespace App\Actions\Events;

use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Services\Links\YouTubeLinks;

/**
 * A video, comment or photo posted on an event page, stored on the event: the duplicate check (a
 * video the event, its part and on a series its date already has) and the row. Its doors are
 * EventFanContentController's submitVideo(), submitComment() and submitPhoto(), and
 * FilePendingFanContent for a post that waited for sign-in; each decides whether the post is
 * approved at once (both ask whether the person edits the event), the part and date it accepts,
 * and its wording.
 */
final class AddFanContent
{
    /**
     * The new row, or AddFanContentRefused::DUPLICATE when the video is already there.
     */
    public function handle(AddFanContentInput $input): EventVideo|EventComment|EventPhoto|AddFanContentRefused
    {
        $row = [
            'event_id' => $input->event->id,
            'event_part_id' => $input->eventPartId,
            'event_date' => $input->eventDate,
            'user_id' => $input->userId,
        ];

        if ($input->kind === AddFanContentInput::VIDEO) {
            if ($this->hasVideo($input)) {
                return new AddFanContentRefused(AddFanContentRefused::DUPLICATE);
            }

            return EventVideo::create(array_merge($row + [
                'youtube_url' => $input->content,
                'is_approved' => $input->isApproved,
            ], $input->guest));
        }

        if ($input->kind === AddFanContentInput::COMMENT) {
            return EventComment::create(array_merge($row + [
                'comment' => $input->content,
                'is_approved' => $input->isApproved,
            ], $input->guest));
        }

        return EventPhoto::create(array_merge($row + [
            'photo_url' => $input->content,
            'is_approved' => $input->isApproved,
        ], $input->guest));
    }

    /**
     * Whether the event already has this video, by its YouTube id (one video has many addresses):
     * within the same part, or none, and on a series within the same date.
     */
    private function hasVideo(AddFanContentInput $input): bool
    {
        $submittedVideoId = basename(parse_url(YouTubeLinks::getYouTubeEmbed($input->content), PHP_URL_PATH));
        $query = EventVideo::where('event_id', $input->event->id);
        if ($input->eventPartId) {
            $query->where('event_part_id', $input->eventPartId);
        } else {
            $query->whereNull('event_part_id');
        }
        if ($input->eventDate) {
            $query->where('event_date', $input->eventDate);
        }

        return $query->get()->contains(function ($video) use ($submittedVideoId) {
            $existingEmbed = YouTubeLinks::getYouTubeEmbed($video->youtube_url);

            return $existingEmbed && basename(parse_url($existingEmbed, PHP_URL_PATH)) === $submittedVideoId;
        });
    }
}
