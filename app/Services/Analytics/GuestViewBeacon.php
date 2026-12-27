<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsDaily;
use App\Models\AnalyticsEventsDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\Setting;
use App\Utils\UrlUtils;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A guest page's view is counted when a browser says somebody has the page open, not when the page
 * is sent. The page carries what this visit would count as (context(), signed, so nobody can post
 * views for a schedule whose page they never loaded) and partials/guest-view posts it back once
 * the page has been in view for five seconds or has been touched, the rule the live view counts by
 * (partials/realtime-beacon), so Web Analytics and Realtime mean the same thing by a page view.
 *
 * Until 2026-12-28 the view was counted as the page was sent. A scraper that calls itself an
 * ordinary browser sends every header one does, and passed both filters (PageView::isBot() and
 * isSuspiciousRequest()) without a browser behind it.
 *
 * The page still decides WHO counts (RoleGuestController: never the schedule's own team, never a
 * calendar embed), because the post has no session and cannot tell. A link that leads straight to
 * a registration page elsewhere draws no page of ours, so that one is still counted as it is sent.
 */
class GuestViewBeacon
{
    /** The attribute of the request that carries the context from the controller to the layout. */
    public const ATTRIBUTE = 'guest_view';

    /** A tab opened in the background and first looked at later still counts, for a day. */
    private const MAX_AGE = 86400;

    /** Setting: the day counting changed here, or '' where there was nothing counted before it. */
    private const SINCE = 'guest_views_confirmed_since';

    /** What of the page's address a view is filed under (PageView::recordView()). */
    public const QUERY = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'promo'];

    /** What the page posts back. $source as PageView::recordView() takes it. */
    public static function context(Role $role, ?Event $event, ?string $source = null): array
    {
        $context = [
            'r' => (string) UrlUtils::encodeId($role->id),
            'e' => $event ? (string) UrlUtils::encodeId($event->id) : '',
            's' => (string) $source,
            't' => now()->timestamp,
        ];

        return $context + ['sig' => self::sign($context)];
    }

    /**
     * The schedule, the event and the source a posted context names, or null when it was not made
     * here, is too old, or its schedule or event is gone.
     *
     * @return array{role: Role, event: ?Event, source: ?string}|null
     */
    public static function read(mixed $context): ?array
    {
        if (! is_array($context) || ! is_int($context['t'] ?? null)) {
            return null;
        }

        foreach (['r', 'e', 's', 'sig'] as $field) {
            if (! is_string($context[$field] ?? null)) {
                return null;
            }
        }

        $age = now()->timestamp - $context['t'];
        if (! hash_equals(self::sign($context), $context['sig']) || $age > self::MAX_AGE || $age < -300) {
            return null;
        }

        $role = Role::where('is_deleted', false)->find(UrlUtils::decodeId($context['r']));
        $event = $context['e'] !== '' ? Event::find(UrlUtils::decodeId($context['e'])) : null;

        if (! $role || ($context['e'] !== '' && ! $event)) {
            return null;
        }

        return ['role' => $role, 'event' => $event, 'source' => $context['s'] ?: null];
    }

    /** The beacon's address without a host: it is same-origin on every host a guest page has. */
    public static function path(): string
    {
        return parse_url(url('/api/guest-view'), PHP_URL_PATH) ?: '/api/guest-view';
    }

    /** Remember the day the first view was counted this way, once (countedSince()). */
    public static function markStarted(): void
    {
        if (Setting::get(self::SINCE) !== null) {
            return;
        }

        $today = now()->toDateString();

        Setting::setOnce(self::SINCE, AnalyticsDaily::where('date', '<', $today)->exists() ? $today : '');
    }

    /**
     * The day this install began counting this way, or null when every view it holds was counted so
     * (or none has been yet): days before it hold views no browser confirmed.
     */
    public static function countedSince(): ?string
    {
        return Setting::get(self::SINCE) ?: null;
    }

    /**
     * Whether views from $start on were counted both ways, so that a change since then says
     * nothing. Only where these schedules (or this event) have views from before: one made after
     * the change has a single kind. The day of the change itself was counted both ways.
     */
    public static function mixedFrom(CarbonInterface $start, Collection $roleIds, ?int $eventId = null): bool
    {
        $since = self::countedSince();

        if ($since === null || $start->toDateString() > $since) {
            return false;
        }

        $views = $eventId ? AnalyticsEventsDaily::where('event_id', $eventId) : AnalyticsDaily::whereIn('role_id', $roleIds);

        return $views->whereBetween('date', [$start->toDateString(), $since])->exists();
    }

    private static function sign(array $context): string
    {
        return substr(hash_hmac('sha256', implode('|', ['guest-view', $context['r'], $context['e'], $context['s'], $context['t']]), (string) config('app.key')), 0, 32);
    }
}
