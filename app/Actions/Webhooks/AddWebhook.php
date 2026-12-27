<?php

namespace App\Actions\Webhooks;

use App\Models\User;
use App\Models\Webhook;
use App\Services\Admin\AuditService;

/**
 * A new webhook on an account, from the settings page or the API. The door has validated the
 * address (SafeFetch, and that it is not one of this app's own incoming webhooks) and the types.
 */
final class AddWebhook
{
    /**
     * @param  list<string>|null  $eventTypes  none, or every one there is, means all of them, the ones added later included
     * @return array{0: Webhook, 1: string} the webhook, and its signing secret, which is shown once
     */
    public function handle(User $user, string $url, ?string $description, ?array $eventTypes): array
    {
        $secret = bin2hex(random_bytes(32));

        $webhook = $user->webhooks()->create([
            'url' => $url,
            'secret' => $secret,
            'description' => $description,
            'event_types' => Webhook::typesToStore($eventTypes),
        ]);

        AuditService::log(AuditService::WEBHOOK_CREATE, $user->id, 'Webhook', $webhook->id, null, null, $url);

        return [$webhook, $secret];
    }
}
