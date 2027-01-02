<?php

namespace App\View\Setups;

use App\Models\Role;
use App\Services\Media\QrCodeUtils;

/** What to do with a schedule in the minute after it went live: tell people, and go on with it. */
final class SetupNext
{
    /** @return array{whatsapp: string, mail: string, qr: string, links: list<array{title: string, line: string, url: string}>} */
    public static function of(Role $role): array
    {
        $url = SetupPreview::url($role);
        $admin = fn (string $name) => app_url(route($name, ['subdomain' => $role->subdomain] + ($name === 'role.view_admin' ? ['tab' => 'schedule'] : []), false));

        return [
            'whatsapp' => 'https://wa.me/?text='.rawurlencode("{$role->name}\n{$url}"),
            'mail' => 'mailto:?subject='.rawurlencode((string) $role->name).'&body='.rawurlencode($url),
            'qr' => QrCodeUtils::dataUri($url, 480, 20),
            'links' => [
                ['title' => __('messages.describe_next_event'), 'line' => __('messages.describe_next_event_line'), 'url' => $admin('event.create')],
                ['title' => __('messages.describe_you_embed'), 'line' => __('messages.describe_you_embed_line'), 'url' => $admin('role.view_admin')],
                ['title' => __('messages.describe_next_manage'), 'line' => __('messages.describe_next_manage_line'), 'url' => $admin('role.view_admin')],
            ],
        ];
    }
}
