<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Links\ShortLinks;
use App\Services\Links\SocialPlatforms;

/**
 * What the links of the schedule form's Page content tab start from (the social links and the videos in
 * role/edit.blade.php, resources/js/pages/role-edit/links.js): where an address is looked up, the names a short
 * link may not take, and the words of a row added without a page load.
 *
 * `$schedulePathBase` is the page's own, which its rows are drawn with: short links hang off it, never off the
 * address a home schedule shows at the root.
 */
final class LinksEditor
{
    public function __construct(private Role $role, private string $schedulePathBase) {}

    /**
     * @return array{schedulePathBase: string, linkSlugMax: int, previewLinkUrl: string, csrfToken: string|null, reservedSlugs: array<int, string>, platformSlugs: array<int, string>, groupSlugs: array<int, string>, shortLinkInvalid: string, shortLinkReserved: string, shortLinkTaken: string, t: array<string, string>}
     */
    public function setup(): array
    {
        return [
            'schedulePathBase' => $this->schedulePathBase,
            'linkSlugMax' => ShortLinks::LINK_SLUG_MAX,
            'previewLinkUrl' => $this->role->subdomain ? route('role.preview_link', ['subdomain' => $this->role->subdomain]) : '',
            'csrfToken' => csrf_token(),
            'reservedSlugs' => ShortLinks::reservedPathSlugs(),
            'platformSlugs' => SocialPlatforms::getUniquePlatforms(),
            'groupSlugs' => $this->role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->values()->all(),
            'shortLinkInvalid' => __('messages.short_link_invalid', ['slug' => '']),
            'shortLinkReserved' => __('messages.short_link_reserved', ['slug' => ':slug']),
            'shortLinkTaken' => __('messages.short_link_taken', ['slug' => ':slug']),
            't' => $this->words(),
        ];
    }

    /** @return array<string, string> */
    private function words(): array
    {
        $words = [];
        foreach ([
            'save', 'add_link', 'remove', 'copy', 'edit', 'add', 'cancel', 'short_link_help', 'link_hide_from_page',
            'link_show_on_page', 'link_hidden_from_page', 'field_required', 'social_link_handle_required', 'checking',
            'error_occurred',
        ] as $key) {
            $words[$key] = __('messages.'.$key);
        }

        return $words;
    }
}
