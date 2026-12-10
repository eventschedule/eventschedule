<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleLimits;
use App\Utils\UrlUtils;

/**
 * The rules a comment, video or photo posted on an event is held to, each written once for the four
 * doors one comes in by: EventFanContentController's submitComment(), submitVideo() and submitPhoto(),
 * and FilePendingFanContent for one finished after signing in.
 *
 * What a door does with an answer is its own: the event page refuses a post that names another
 * event's part, and one that waited for sign-in is kept without it. refusal() is asked when a post is
 * made, so one that waits passed it before it waited.
 */
final class FanContentRules
{
    public const VIDEO = 'video';

    public const COMMENT = 'comment';

    public const PHOTO = 'photo';

    /** refusal(): the event is not there for this visitor, and the door answers that it is not. */
    public const NOT_FOUND = 'not_found';

    /** refusal(): the event does not take this kind of post. */
    public const NOT_TAKEN = 'not_taken';

    /** refusal(): the schedule's plan has no room for another photo. */
    public const PHOTO_LIMIT = 'photo_limit';

    public function __construct(private Event $event) {}

    /**
     * Why a visitor may not post this kind of thing on the event's page at $role, whose subdomain is
     * the one in the address, or null if they may.
     *
     * @param  self::VIDEO|self::COMMENT|self::PHOTO  $kind
     * @param  bool  $passwordGiven  whether they have entered the event's password, where it has one
     * @return self::NOT_FOUND|self::NOT_TAKEN|self::PHOTO_LIMIT|null
     */
    public function refusal(Role $role, string $subdomain, string $kind, ?User $user, bool $passwordGiven): ?string
    {
        if (! $this->event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
            return self::NOT_FOUND;
        }

        if (! $this->takes($kind)) {
            return self::NOT_TAKEN;
        }

        if ($kind === self::PHOTO && ! (new ScheduleLimits($role))->canUploadPhoto()) {
            return self::PHOTO_LIMIT;
        }

        return $this->isOpenTo($user, $subdomain, $passwordGiven) ? null : self::NOT_FOUND;
    }

    /**
     * Whether the event, or the schedule it leaves that to, has this kind of post switched on.
     *
     * @param  self::VIDEO|self::COMMENT|self::PHOTO  $kind
     */
    private function takes(string $kind): bool
    {
        return match ($kind) {
            self::VIDEO => $this->event->isFanVideosEnabled(),
            self::COMMENT => $this->event->isFanCommentsEnabled(),
            self::PHOTO => $this->event->isFanPhotosEnabled(),
        };
    }

    /**
     * Whether the event is open to this visitor, as its page is (ResolveGuestPage) and its polls are
     * (EventPollController). A draft and a booking are for the schedule's own people, a password for
     * them and whoever entered it. An unlisted event with no password is open to anybody with the link.
     */
    private function isOpenTo(?User $user, string $subdomain, bool $passwordGiven): bool
    {
        if (! $this->event->isMembersOnly() && (! $this->event->isPasswordProtected() || $passwordGiven)) {
            return true;
        }

        return $user && ($user->isMember($subdomain) || $user->isAdmin());
    }

    /**
     * The part of the event a post names: its id, null where it names none, and false where the one it
     * names is not the event's.
     */
    public function partId(?string $posted): int|false|null
    {
        if (! $posted) {
            return null;
        }

        return $this->event->parts->firstWhere('id', UrlUtils::decodeId($posted))->id ?? false;
    }

    /**
     * The words of a comment, without the tags typed into it. A "<" that opens no tag stays:
     * strip_tags() reads "<3" as a tag, and kept "I " of "I <3 this band".
     */
    public static function words(string $comment): string
    {
        $comment = preg_replace('/<(?=[\d=-]|$)/', "\x02", str_replace("\x02", '', $comment));

        return trim(str_replace("\x02", '<', strip_tags($comment)));
    }

    /** The night a post is for, which only a series has. */
    public function night(?string $posted): ?string
    {
        return $this->event->days_of_week ? $posted : null;
    }

    /** Whether a post is up at once: whoever edits the event does not wait for themselves. */
    public function approvedAtOnce(?User $user): bool
    {
        return $user ? $user->canEditEvent($this->event) : false;
    }
}
