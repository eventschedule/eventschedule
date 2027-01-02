<?php

namespace App\View\Setups;

use App\Models\Role;
use App\Services\Setups\SetupKeys;

/**
 * Our words for what a request became, by the keys its `result` holds (App\Services\Setups\SetupKeys).
 * A model never writes a word of these: a key that is not on a list is not said at all.
 */
final class SetupSays
{
    /** What a part of somebody's request can become on the page, and the key of a line about it. */
    public const MADE = [
        'name' => 'name_line', 'about' => null, 'place' => null, 'look' => 'look_line', 'events' => null, 'times' => null,
        'signup' => 'signup_line', 'places' => 'places_line', 'price' => 'price_line', 'parts' => 'parts_line',
        'requests' => 'requests_line', 'logo' => null, 'photo' => null, 'flyer' => null,
    ];

    /** What only they can do and a paid plan is needed for. */
    private const PLANS = [
        'payments' => 'Pro', 'passes' => 'Pro', 'promo_codes' => 'Pro', 'gallery' => 'Pro',
        'domain' => 'Enterprise', 'team' => 'Enterprise', 'seating' => 'Enterprise', 'feeds' => 'Enterprise',
    ];

    public const STATES = ['done', 'you', 'not_yet'];

    /**
     * What a phrase became, or null for one we have no words for.
     *
     * @param  array{address?: string, events?: int}  $facts
     * @return array{title: string, line: string}|null
     */
    public static function phrase(string $state, string $ref, array $facts): ?array
    {
        return match (true) {
            $state === 'done' && array_key_exists($ref, self::MADE) => self::made($ref, $facts),
            $state === 'you' && $ref === 'places' => ['title' => __('messages.describe_check_no_booking'), 'line' => __('messages.describe_check_no_booking_line')],
            $state === 'you' && in_array($ref, SetupKeys::YOU, true) => self::you($ref),
            $state === 'not_yet' && in_array($ref, SetupKeys::TOPICS, true) => self::topic($ref),
            default => null,
        };
    }

    /** @return array{title: string, line: string} */
    public static function you(string $key): array
    {
        return ['title' => __("messages.describe_you_{$key}"), 'line' => __("messages.describe_you_{$key}_line")];
    }

    /**
     * Each plan that some of them need, said once under all of them.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function plans(array $keys): array
    {
        $needs = [];
        foreach ($keys as $key) {
            if ($plan = self::PLANS[$key] ?? null) {
                $needs[$plan][] = __("messages.describe_you_{$key}");
            }
        }

        return array_map(fn (string $plan, array $list) => __('messages.describe_plan_for', ['plan' => $plan, 'list' => implode(', ', $list)]), array_keys($needs), $needs);
    }

    /** Where each of them is done. */
    public static function youUrl(string $key, Role $role): string
    {
        $form = route('role.edit', ['subdomain' => $role->subdomain], false);
        $tab = fn (string $name) => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => $name], false);

        return app_url(match ($key) {
            'password' => route('profile.edit', [], false).'#section-password',
            'payments' => route('profile.edit', [], false).'#section-payment-methods',
            'calendar' => $form.'#integration-tab-google',
            'feeds' => $form.'#integration-tab-feeds',
            'embed' => $tab('schedule'),
            'appointments' => $tab('appointments'),
            'team' => $tab('team'),
            'seating' => $tab('seating'),
            'links' => $form.'#links-tab-social_links',
            'contact' => $form.'#details-tab-contact',
            'newsletter' => route('newsletter.index', [], false),
            'gallery' => $form.'#page-tab-gallery',
            'domain' => $form.'#section-address',
            'promo_codes' => $form.'#section-tickets',
            default => $tab('schedule'),
        });
    }

    /** @return array{title: string, line: string} */
    public static function topic(string $key): array
    {
        return ['title' => __("messages.describe_topic_{$key}"), 'line' => __("messages.describe_topic_{$key}_line")];
    }

    /** @param  array{key?: string, n?: int|null}  $step */
    public static function step(array $step): ?string
    {
        $key = $step['key'] ?? null;

        return in_array($key, SetupKeys::STEPS, true) ? __("messages.describe_step_{$key}", ['count' => (int) ($step['n'] ?? 0)]) : null;
    }

    public static function check(?string $key, string|int|null $value): ?string
    {
        $value = $key === 'timezone' ? str_replace('_', ' ', (string) $value) : $value;

        return in_array($key, SetupKeys::CHECKS, true) ? __("messages.describe_check_{$key}", ['value' => (string) $value]) : null;
    }

    /** @return array{title: string, line: string} */
    private static function made(string $ref, array $facts): array
    {
        // A flyer became an event, and says so.
        $title = match ($ref) {
            'parts' => __('messages.subschedules'),
            'events', 'flyer' => __('messages.describe_made_events', ['count' => $facts['events'] ?? 0]),
            'photo' => __(($facts['photo'] ?? '') === 'events' ? 'messages.describe_made_photo_events' : 'messages.describe_made_photo'),
            default => __("messages.describe_made_{$ref}"),
        };
        $line = self::MADE[$ref];
        if ($ref === 'places' && empty($facts['signup'])) {
            return ['title' => __('messages.describe_made_places_said'), 'line' => ''];
        }

        return ['title' => $title, 'line' => $line === null ? '' : __("messages.describe_made_{$line}", ['address' => $facts['address'] ?? ''])];
    }
}
