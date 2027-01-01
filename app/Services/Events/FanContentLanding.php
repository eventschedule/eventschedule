<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventPhoto;
use App\Models\EventVideo;
use App\Utils\UrlUtils;

/**
 * Where somebody who posted a comment, video or photo lands, and what the door flashes there: the
 * page of the night posted from, or its gallery, saying that the post is up or waits for approval.
 */
final readonly class FanContentLanding
{
    /** The id of the note that answers a post, in the place of its form (event/partials/fan-answer). */
    public const ANSWER = 'fan-post-answer';

    /** @param  array<string, string|array<string, string|null>>  $flash */
    private function __construct(public string $url, public array $flash) {}

    public static function of(EventVideo|EventComment|EventPhoto $post, Event $event, string $subdomain, bool $gallery = false): self
    {
        [$kind, $said, $approved, $row] = match (true) {
            $post instanceof EventVideo => [FanContentRules::VIDEO, 'messages.video_submitted', 'messages.video_submitted_approved', 'pending-video-'],
            $post instanceof EventComment => [FanContentRules::COMMENT, 'messages.comment_submitted', 'messages.comment_submitted_approved', 'pending-comment-'],
            $post instanceof EventPhoto => [FanContentRules::PHOTO, 'messages.photo_submitted', 'messages.photo_submitted_approved', 'pending-photo-'],
        };

        $flash = ['message' => __($post->is_approved ? $approved : $said), 'fan_answer' => self::answers($kind, $post->event_part_id)];

        // The pending list on the guest page is keyed on the signed-in user, so a guest has
        // nothing to scroll to - the flash message is their confirmation. The gallery has no list.
        if ($post->is_approved && ! $gallery) {
            $flash['scroll_to'] = 'gp-fan-content';
        } elseif ($post->user_id && ! $gallery) {
            $flash['scroll_to'] = $row.$post->id;
        }

        return new self((new EventUrls($event))->fanContentReturnUrl($subdomain, $post->event_date, $gallery), $flash);
    }

    /**
     * Where a comment AddFanContent dropped as spam lands: where a guest's comment that waits for
     * approval lands, saying the same, so whoever sent it cannot tell.
     */
    public static function dropped(Event $event, string $subdomain, ?string $postedDate, ?int $eventPartId): self
    {
        $night = (new FanContentRules($event))->night($postedDate);

        return new self((new EventUrls($event))->fanContentReturnUrl($subdomain, $night), [
            'message' => __('messages.comment_submitted'),
            'fan_answer' => self::answers(FanContentRules::COMMENT, $eventPartId),
        ]);
    }

    /**
     * Which form is being answered: what was sent, and the part of the event it was sent to (none: the
     * event itself), as its form posts it.
     *
     * @return array{kind: string, part: ?string}
     */
    private static function answers(string $kind, ?int $eventPartId): array
    {
        return ['kind' => $kind, 'part' => $eventPartId ? UrlUtils::encodeId($eventPartId) : null];
    }
}
