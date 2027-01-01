<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use App\Services\Federation\FederationService;
use Carbon\CarbonImmutable;

/**
 * Two defaults a selfhost install takes on after an update, and the one dashboard card that tells
 * its admins about them:
 * - the address without "/public" (SiteAddress), once proved;
 * - the only schedule at the site's own address (HomeSchedule::adoptIfAlone()).
 *
 * The card says only what is still true (an undo by any admin removes its line), to each admin until
 * they press Got it, for CARD_DAYS after the latest change. It is drawn after the address check has
 * settled, so it never names an address it is about to stop using.
 */
final class SiteDefaults
{
    /** {user id: when they pressed Got it} */
    public const DISMISSED = 'site_defaults_dismissed';

    public const CARD_DAYS = 30;

    /** The session key of the nonce the dashboard's browser check answers. */
    public const NONCE = 'site_address_nonce';

    /** The scheduler's step: the address check (once a day) and the home schedule. */
    public static function tick(): void
    {
        // Before setup, or with no database: nothing to decide, and nothing to report every minute.
        if (! HomeSchedule::available() || selfhost_needs_setup()) {
            return;
        }

        SiteAddress::tick();
        HomeSchedule::adoptIfAlone();
    }

    /**
     * What the dashboard needs: a nonce for the admin's browser to have answered when the address
     * check is due (the card then comes back with the answer), otherwise the card.
     *
     * @return array{nonce?: string, whoami?: string, check?: string, card?: array<string, mixed>}
     */
    public static function forDashboard(User $user): array
    {
        if (! HomeSchedule::available() || ! $user->isAdmin()) {
            return [];
        }

        try {
            HomeSchedule::adoptIfAlone();

            if (SiteAddress::browserCheckDue()) {
                $nonce = SiteAddress::nonce();
                session([self::NONCE => $nonce]);
                $short = (string) SiteAddress::shortOf(SiteAddress::configured());

                return [
                    'nonce' => $nonce,
                    // Asked from the page's own origin: the path is what is being proved, and the
                    // page's CSP allows only its own origin (APP_URL's host can differ from it).
                    'whoami' => rtrim((string) parse_url($short, PHP_URL_PATH), '/').SiteAddress::WHOAMI_PATH,
                    'check' => route('site_address.browser_check'),
                ];
            }

            $card = self::card($user);

            return $card ? ['card' => $card] : [];
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * The Site address card in Admin > Settings, or null where there is no "/public" to drop.
     *
     * @return array<string, mixed>|null
     */
    public static function forSettings(): ?array
    {
        try {
            if (! SiteAddress::eligible()) {
                return null;
            }

            $short = (string) SiteAddress::shortOf(SiteAddress::configured());
            $nonce = SiteAddress::nonce();
            session([self::NONCE => $nonce]);

            return [
                'state' => SiteAddress::state(),
                'in_use' => SiteAddress::inUse() !== null,
                'proved' => SiteAddress::proved(),
                'short' => self::bare($short),
                'long' => self::bare(SiteAddress::configured()),
                'whoami' => rtrim((string) parse_url($short, PHP_URL_PATH), '/').SiteAddress::WHOAMI_PATH,
                'nonce' => $nonce,
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The card's lines, or null when there is nothing to say to this admin.
     *
     * @return array<string, mixed>|null
     */
    public static function card(User $user): ?array
    {
        $since = now()->subDays(self::CARD_DAYS);
        $state = SiteAddress::state();
        $changes = [];
        $card = [];

        $short = SiteAddress::inUse();
        if ($short !== null && self::after($state['applied_at'] ?? null, $since)) {
            $card['address'] = ['short' => self::bare($short), 'long' => self::bare(SiteAddress::configured())];
            $changes[] = $state['applied_at'];

            if (app(FederationService::class)->isEnabled()) {
                $card['network'] = true;
            }
        }

        if ($short === null && ($state['status'] ?? null) === SiteAddress::FAILED && self::after($state['switched_back_at'] ?? null, $since)) {
            $card['switched_back'] = ['short' => self::bare((string) SiteAddress::shortOf(SiteAddress::configured())), 'long' => self::bare(SiteAddress::configured())];
            $changes[] = $state['switched_back_at'];
        }

        $auto = HomeSchedule::adopted();
        $role = $auto ? HomeSchedule::role() : null;
        if ($auto && $role && self::after($auto['at'] ?? null, $since)) {
            $root = SiteAddress::current();
            $card['home'] = [
                'name' => $role->name,
                'root' => self::bare($root),
                'login' => self::bare($root.route('login', [], false)),
                // Chosen as soon as the schedule was made: a new site, whose address never opened anything else.
                'new' => $role->created_at !== null && $role->created_at->diffInHours(CarbonImmutable::parse($auto['at']), true) < 24,
            ];
            $changes[] = $auto['at'];
        }

        if ($changes === []) {
            return null;
        }

        $dismissed = self::dismissed()[(string) $user->id] ?? null;
        $latest = max(array_map(fn ($at) => CarbonImmutable::parse($at), $changes));

        if ($dismissed !== null && CarbonImmutable::parse($dismissed)->gte($latest)) {
            return null;
        }

        return $card;
    }

    /** Got it: this admin is not shown the card again until something else changes. */
    public static function dismiss(User $user): void
    {
        $dismissed = self::dismissed();
        $dismissed[(string) $user->id] = now()->toIso8601String();

        Setting::set(self::DISMISSED, json_encode($dismissed));
    }

    /** @return array<string, string> */
    private static function dismissed(): array
    {
        $dismissed = json_decode((string) Setting::get(self::DISMISSED), true);

        return is_array($dismissed) ? $dismissed : [];
    }

    private static function after(?string $at, \DateTimeInterface $since): bool
    {
        return $at !== null && CarbonImmutable::parse($at)->gte($since);
    }

    /** An address as people say it: no scheme, no trailing slash. */
    private static function bare(string $url): string
    {
        return rtrim((string) preg_replace('#^https?://#i', '', $url), '/');
    }
}
