<?php

namespace App\View\Schedules;

use App\Services\Messaging\OneSignalService;

/**
 * What the script of the schedule form's push card starts from (Settings > Notifications in role/edit.blade.php,
 * resources/js/pages/role-edit/push.js): whether it runs (the card is drawn only where OneSignal is set up), and
 * there the two addresses it posts to (this device's subscription and a test push) and the six words it says.
 */
final class PushEditor
{
    public function on(): bool
    {
        return OneSignalService::isConfigured();
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        if (! $this->on()) {
            return ['pushOn' => false];
        }

        return [
            'pushOn' => true,
            'pushSubscribeUrl' => route('push.subscribe'),
            'pushTestUrl' => route('push.test'),
            't' => [
                'push_enabled_device_u' => __('messages.push_enabled_device'),
                'push_not_enabled_u' => __('messages.push_not_enabled'),
                'push_blocked_u' => __('messages.push_blocked'),
                'push_enable_device_u' => __('messages.push_enable_device'),
                'push_test_sent_u' => __('messages.push_test_sent'),
                'push_test_failed_u' => __('messages.push_test_failed'),
            ],
        ];
    }
}
