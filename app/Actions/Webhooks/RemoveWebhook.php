<?php

namespace App\Actions\Webhooks;

use App\Models\User;
use App\Models\Webhook;
use App\Services\Admin\AuditService;

/**
 * A webhook taken off an account, from the settings page or the API, with its delivery log. The
 * door has checked that it is $user's.
 */
final class RemoveWebhook
{
    public function handle(User $user, Webhook $webhook): void
    {
        $webhookId = $webhook->id;
        $webhookUrl = $webhook->url;
        $webhook->delete();

        AuditService::log(AuditService::WEBHOOK_DELETE, $user->id, 'Webhook', $webhookId, null, null, $webhookUrl);
    }
}
