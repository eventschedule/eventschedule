<?php

namespace App\Services\Outbound;

use App\Jobs\SendWebhook;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Webhook;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WebhookService
{
    /**
     * Each owner's webhook rows as they were read, while readingEachOwnerOnce() runs; null
     * otherwise.
     *
     * @var array<int, list<object>>|null
     */
    private static ?array $readAhead = null;

    /**
     * Runs $work with each owner's webhooks read from the database once, however many events it
     * publishes (EventLifecycleService::publishingTogether()). Every dispatch() still gets models
     * of its own, made from the rows as they were read: nothing $work does writes a webhook row,
     * because the deliveries dispatch() starts are sent after the response, so the rows are the
     * ones each dispatch() would have read.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function readingEachOwnerOnce(callable $work): mixed
    {
        $before = self::$readAhead;
        self::$readAhead ??= [];

        try {
            return $work();
        } finally {
            self::$readAhead = $before;
        }
    }

    public static function dispatch(string $eventType, $model, ?array $prebuiltPayload = null, ?array $extraData = null): void
    {
        // Resolve the event owner's user_id
        if ($model instanceof Sale) {
            $model->loadMissing('event.roles');
            $userId = $model->event?->user_id;
        } elseif ($model instanceof Event) {
            $userId = $model->user_id;
        } else {
            return;
        }

        if (! $userId) {
            return;
        }

        // Pro gate: check if the event belongs to a Pro schedule
        if ($model instanceof Event) {
            $model->loadMissing('roles');
            if (! $model->isPro()) {
                return;
            }
        } elseif ($model instanceof Sale) {
            if (! $model->event?->isPro()) {
                return;
            }
        }

        $webhooks = self::subscribed($userId, $eventType);

        if ($webhooks->isEmpty()) {
            return;
        }

        // Build payload
        if ($prebuiltPayload) {
            $payload = $prebuiltPayload;
        } else {
            if ($model instanceof Sale) {
                $model->loadMissing(['saleTickets.ticket', 'event']);
                $data = $model->toApiData(true);
            } else {
                $data = $model->toApiData();
            }

            if ($extraData) {
                // toApiData() returns a stdClass, and array_merge() rejects an object outright on
                // PHP 8 - so every dispatch carrying $extraData threw a TypeError. It went
                // unnoticed because dispatch() returns early when nobody is subscribed, which is
                // the case in every test, so the line was never reached under test.
                //
                // The blast radius was worst on the installment path: the throw landed after the
                // payment had already committed, was swallowed by the cron's catch, and rewrote a
                // just-settled row as awaiting_reconciliation - money taken, ticket eventually put
                // on hold. ticket.booked and ticket.booking_cancelled pass $extraData the same way.
                $data = (object) array_merge((array) $data, $extraData);
            }

            $payload = [
                'event' => $eventType,
                'timestamp' => now()->toIso8601String(),
                'data' => $data,
            ];
        }

        self::deliver($webhooks, $payload, $eventType);
    }

    /**
     * A webhook about a schedule itself (a request, a follower, a subscriber), sent to the account
     * that owns it. ScheduleWebhooks says what each one carries. $data is asked for only when
     * somebody listens, and may answer null to send nothing.
     *
     * @param  callable(): (array<string, mixed>|null)  $data
     */
    public static function dispatchForSchedule(string $eventType, Role $role, callable $data): void
    {
        if (! $role->user_id || $role->is_deleted) {
            return;
        }

        $webhooks = self::subscribed($role->user_id, $eventType);

        // The plan and the owner are asked second: most have no webhook, and each can cost a query.
        // A venue a calendar import made holds its importer's id, who only follows it.
        if ($webhooks->isEmpty() || ! $role->isPro() || ! $role->hasRealOwner()) {
            return;
        }

        $data = $data();
        if ($data === null) {
            return;
        }

        self::deliver($webhooks, [
            'event' => $eventType,
            'timestamp' => now()->toIso8601String(),
            'data' => $data + ['schedule' => [
                'id' => UrlUtils::encodeId($role->id),
                'subdomain' => $role->subdomain,
                'name' => $role->name,
                'type' => $role->type,
            ]],
        ], $eventType);
    }

    /**
     * The account's active webhooks that listen for $eventType.
     *
     * @return Collection<int, Webhook>
     */
    private static function subscribed(int $userId, string $eventType): Collection
    {
        $query = Webhook::where('user_id', $userId)
            ->where('is_active', true);

        return (self::$readAhead === null
            ? $query->get()
            : Webhook::hydrate(self::$readAhead[$userId] ??= $query->toBase()->get()->all()))
            ->filter(fn ($webhook) => $webhook->subscribesTo($eventType));
    }

    /** @param  Collection<int, Webhook>  $webhooks */
    private static function deliver(Collection $webhooks, array $payload, string $eventType): void
    {
        $dispatchFn = function () use ($webhooks, $payload, $eventType) {
            foreach ($webhooks as $webhook) {
                SendWebhook::dispatchAfterResponse($webhook, $payload, $eventType);
            }
        };

        // If inside a transaction, defer dispatch until after commit
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($dispatchFn);
        } else {
            $dispatchFn();
        }
    }
}
