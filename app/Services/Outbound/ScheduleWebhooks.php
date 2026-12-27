<?php

namespace App\Services\Outbound;

use App\Models\Event;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\User;
use App\Services\CustomFields\CustomFieldDisplay;
use App\Services\Events\RequestSummary;
use App\Services\Mail\NotificationEmailService;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The webhooks about a SCHEDULE rather than about an event or a sale of its owner's: somebody
 * asked to be listed on it, followed it, or joined its email list. They go to the account that
 * owns the schedule (WebhookService::dispatchForSchedule()), which can read all of it in the
 * admin portal: a follower was told so when they followed.
 *
 * Whoever writes the row calls this once, right after writing it. Everything here runs after the
 * transaction the row was written in, if there is one (a checkout is), and never throws: a webhook
 * must not cost anybody their ticket or their request.
 */
final class ScheduleWebhooks
{
    /**
     * Somebody followed $role with the Follow button, or by sending it an event. Told once a day
     * for each person: following and unfollowing by turns sent the owner's address a request every
     * time, and an automation tool charges its customer for each.
     */
    public static function followed(Role $role, User $user): void
    {
        self::send('follower.created', $role, fn () => Cache::add("follow_webhook:{$role->id}:{$user->id}", 1, now()->addDay()) ? [
            'name' => $user->name ?: null,
            'email' => $user->email,
            'followed_at' => now()->toIso8601String(),
        ] : null);
    }

    /** An address on $role's email list was confirmed: by its owner's button, or at a checkout. */
    public static function subscribed(Role $role, RoleSubscriber $subscriber): void
    {
        self::send('subscriber.confirmed', $role, fn () => [
            'name' => $subscriber->name ?: null,
            'email' => $subscriber->email,
            'language' => $subscriber->locale,
            'source' => $subscriber->source,
            'confirmed_at' => $subscriber->confirmed_at?->toIso8601String(),
        ]);
    }

    /**
     * $event was put on $role and waits there for an answer. Asked again when the payload is
     * built, because a door that attaches an event may accept it in the same breath. A booking
     * is not a request here: it is a sale, and sale.created says who booked.
     */
    public static function requested(Role $role, Event $event): void
    {
        self::send('event.requested', $role, function () use ($role, $event) {
            $waits = DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)
                ->whereNull('is_accepted')->exists();

            if (! $waits || $event->appointment_type_id) {
                return null;
            }

            // This runs in the visitor's own request. A date or a Yes in the payload is written in
            // the schedule's language, whoever asked.
            $locale = app()->getLocale();
            app()->setLocale(NotificationEmailService::locale($role));

            try {
                return self::request($role, $event);
            } finally {
                app()->setLocale($locale);
            }
        });
    }

    /**
     * What the owner's request mail says (RequestSummary), so who is asking follows its rule: the
     * person who filled a form in is named only to the schedule whose form it was.
     *
     * @return array<string, mixed>
     */
    private static function request(Role $role, Event $event): array
    {
        $event->unsetRelation('roles');
        $summary = RequestSummary::describe($event, $role);
        $venue = $event->venue;

        return [
            'event_id' => UrlUtils::encodeId($event->id),
            'name' => $event->name,
            // As everywhere in the API: UTC, Y-m-d H:i:s.
            'starts_at' => $event->starts_at,
            'duration' => $event->duration,
            'timezone' => $event->scheduleTimezone(),
            'venue_name' => $venue && $venue->id !== $role->id ? $venue->ownName() : null,
            'sub_schedule' => $summary['sub_schedule'],
            'requested_by' => [
                'name' => $summary['from'],
                'email' => $summary['email'],
                'phone' => $summary['phone'],
            ],
            'answers' => array_map(fn (array $answer) => ['label' => $answer['label'], 'value' => $answer['value']], CustomFieldDisplay::forRequest($event, $role)),
            'message' => $summary['note'] !== null ? trim((string) $event->description) : null,
            'review_url' => app_url(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'requests'], false)),
        ];
    }

    /** @param  callable(): (array<string, mixed>|null)  $data  null: nothing to tell after all */
    private static function send(string $type, Role $role, callable $data): void
    {
        DB::afterCommit(function () use ($type, $role, $data) {
            try {
                WebhookService::dispatchForSchedule($type, $role, $data);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
