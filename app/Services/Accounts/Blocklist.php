<?php

namespace App\Services\Accounts;

use App\Models\BlocklistEntry;
use App\Models\User;
use App\Services\Analytics\GeoIpService;
use App\Services\Realtime\RealtimeTracker;
use App\Utils\CountryUtils;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * The operator's list of what a NEW account is refused for (/admin/blocked): an email address,
 * a whole email domain, a network address, or a country. Any entry may have an end
 * (expires_at), after which it refuses nobody; a country usually does, because it is the answer
 * to one person making account after account from there this week.
 *
 * A country is the one entry wider than WIDEST_V4 on purpose: the operator chose it from a
 * list, and the page says how many accounts came from there lately before it is added. It is
 * read where the request is (RealtimeTracker::country(): Cloudflare's header on hosted, the
 * bundled DB-IP database elsewhere), and a visitor whose country cannot be told is not refused.
 *
 * It is asked where an account a person can sign in to is made (the sign-up form and its code,
 * Google and Facebook, the API's register, the account the guest forms offer) and where an
 * account changes its address. It is not asked at sign-in: an account that already exists is
 * shut out by blocking it (AccountBlockService), and a list entry never touches one. It is not
 * asked at checkout or on a newsletter form either, where no such account is made. It is asked
 * where somebody signed out posts a comment, photo or video to an event (postRefusal(), from
 * EventFanContentController), for the address they typed and the network, never the country:
 * that post is mailed to an owner beside the name and address it gives.
 *
 * Three things here are load-bearing:
 *
 * - The address a visitor comes from is RealtimeTracker::clientIp(), never a bare
 *   $request->ip() and never audit_logs.ip_address. Behind Cloudflare the socket's peer can be
 *   an edge address that thousands of visitors share, and refusing one refuses them all.
 * - An address is compared in its canonical form (canonicalEmail()): a "+tag", and for Gmail a
 *   dot or the googlemail.com spelling, do not make a new address. A domain entry covers its
 *   subdomains.
 * - A lookup that cannot be made (the tables are not there yet in the middle of an update)
 *   refuses nobody. Sign-up must not depend on this list being readable.
 */
class Blocklist
{
    public const EMAIL = 'email';

    public const DOMAIN = 'domain';

    public const IP = 'ip';

    public const COUNTRY = 'country';

    public const TYPES = [self::EMAIL, self::DOMAIN, self::IP, self::COUNTRY];

    /** How long an entry refuses, in days; null is until removed. */
    public const DURATIONS = ['1d' => 1, '7d' => 7, '30d' => 30, 'forever' => null];

    /** A later end within this many hours of the one an entry has is the same length asked for again. */
    private const RENEWAL_SLACK_HOURS = 1;

    /**
     * Codes the country names file holds that are not a place a visitor can be in today: regions
     * and unions (EU, UN, ZZ "Unknown"), territories listed under another code (AC, TA, IC ...)
     * and retired codes (SU, YU, DD, UK ...). DB-IP and Cloudflare never answer with them, so an
     * entry naming one would say "Russia" and refuse nobody: SU is in the file beside RU.
     */
    private const NOT_COUNTRIES = [
        'AC', 'AN', 'BU', 'CP', 'CQ', 'CS', 'DD', 'DG', 'DY', 'EA', 'EU', 'EZ', 'FX', 'HV', 'IC',
        'NH', 'QO', 'RH', 'SU', 'TA', 'TP', 'UK', 'UN', 'VD', 'XA', 'XB', 'YD', 'YU', 'ZR', 'ZZ',
    ];

    /** How far back the page counts the accounts a country entry would have refused. */
    public const RECENT_DAYS = 30;

    /** The widest range one entry may name. Wider, a single line refuses a whole provider. */
    private const WIDEST_V4 = 16;

    private const WIDEST_V6 = 32;

    /** An IPv6 visitor is handed a /64 and moves about inside it, so that is what is refused. */
    private const V6_VISITOR = 64;

    /**
     * The entry that refuses this sign-up, or null. A refusal is counted on the entry.
     *
     * Pass the request where the account is being made from a browser or an API call, so the
     * address it comes from is checked too; leave it out where only the email is in question
     * (an account changing its address).
     */
    public static function refusal(?string $email, ?Request $request = null): ?BlocklistEntry
    {
        return self::counted(fn () => (is_string($email) && $email !== '' ? self::forEmail($email) : null)
            ?? ($request ? self::forAddress(self::address($request)) : null)
            ?? ($request ? self::forCountry(RealtimeTracker::country($request)) : null));
    }

    /**
     * The entry that refuses a comment, photo or video posted by somebody signed out, or null: the
     * address they typed, its domain, or the network the post comes from. Not the country, which
     * is the answer to accounts made one after another. A refusal is counted on the entry.
     */
    public static function postRefusal(string $email, Request $request): ?BlocklistEntry
    {
        return self::counted(fn () => ($email !== '' ? self::forEmail($email) : null)
            ?? self::forAddress(self::address($request)));
    }

    /**
     * The entry a lookup finds, counted, or null when it finds none or cannot be made: a list
     * that cannot be read refuses nobody.
     *
     * @param  \Closure(): ?BlocklistEntry  $lookup
     */
    private static function counted(\Closure $lookup): ?BlocklistEntry
    {
        try {
            $entry = $lookup();
        } catch (QueryException $e) {
            report($e);

            return null;
        }

        if ($entry) {
            self::count($entry);
        }

        return $entry;
    }

    /** The address a request comes from, as every check and every record here reads it. */
    public static function address(Request $request): ?string
    {
        $ip = RealtimeTracker::clientIp($request);

        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }

    public static function forEmail(string $email): ?BlocklistEntry
    {
        $canonical = self::canonicalEmail($email);

        if ($canonical === null) {
            return null;
        }

        $domains = self::domainChain(self::asciiDomain(substr(strrchr(mb_strtolower(trim($email)), '@'), 1)));

        return BlocklistEntry::query()
            ->active()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('type', self::EMAIL)->where('match_key', $canonical))
                ->orWhere(fn ($q) => $q->where('type', self::DOMAIN)->whereIn('match_key', $domains)))
            ->orderBy('id')
            ->first();
    }

    public static function forCountry(?string $code): ?BlocklistEntry
    {
        if (! is_string($code) || preg_match('/^[A-Za-z]{2}$/', $code) !== 1) {
            return null;
        }

        return BlocklistEntry::active()->where('type', self::COUNTRY)->where('match_key', strtoupper($code))->first();
    }

    /**
     * The country an address stored earlier is in (users.signup_ip), from the bundled database:
     * the request it came with, and Cloudflare's header on it, are long gone.
     */
    public static function countryOf(?string $ip): ?string
    {
        if (! $ip || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        try {
            $code = app(GeoIpService::class)->lookup($ip);
        } catch (\Throwable) {
            return null;
        }

        return is_string($code) && preg_match('/^[A-Za-z]{2}$/', $code) === 1 ? strtoupper($code) : null;
    }

    /**
     * How many accounts were made from a country in the last RECENT_DAYS days: what a country
     * entry would have refused, which is how a spammer's week is told from a whole market.
     *
     * Read from users.signup_ip, which is kept 90 days, so the window stays inside it. The
     * country cannot be asked in SQL, but a month of sign-ups is a short walk over one column.
     */
    public static function recentSignupsFrom(string $code): int
    {
        $code = strtoupper($code);

        // Ten minutes is fresh enough for a figure that is about a month, and keeps a walk over a
        // month of sign-ups off every view of an account's page.
        return Cache::remember('blocklist:recent-signups:'.$code, 600, fn () => self::countRecentSignupsFrom($code));
    }

    private static function countRecentSignupsFrom(string $code): int
    {
        $count = 0;

        foreach (User::query()
            ->whereNotNull('signup_ip')
            ->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->select('signup_ip')
            ->toBase()
            ->cursor() as $row) {
            if (self::countryOf($row->signup_ip) === $code) {
                $count++;
            }
        }

        return $count;
    }

    /** When an entry added now for this long ends, or null for until removed. */
    public static function expiryFor(?string $duration): ?CarbonInterface
    {
        $days = self::DURATIONS[$duration] ?? null;

        return $days ? now()->addDays($days) : null;
    }

    /**
     * The countries an entry can name, code => name in the page's language, by name.
     *
     * @return array<string, string>
     */
    public static function countries(): array
    {
        $countries = [];

        foreach (array_keys(array_diff_key(CountryUtils::getCountries(), array_flip(self::NOT_COUNTRIES))) as $code) {
            $countries[$code] = self::countryName($code);
        }

        class_exists(\Collator::class)
            ? (new \Collator(app()->getLocale()))->asort($countries)
            : asort($countries, SORT_NATURAL | SORT_FLAG_CASE);

        return $countries;
    }

    /**
     * What a country entry is shown as: its name in the page's language (intl), else the English
     * name, else the code. A Hebrew page reads "מרוסיה", not "מRussia".
     */
    public static function countryName(string $code): string
    {
        $code = strtoupper($code);

        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, app()->getLocale());

            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return CountryUtils::getName($code);
    }

    /** Whether a code is one an entry can name (countries()). */
    public static function isCountry(?string $code): bool
    {
        return is_string($code)
            && preg_match('/^[A-Z]{2}$/', $code) === 1
            && ! in_array($code, self::NOT_COUNTRIES, true)
            && array_key_exists($code, CountryUtils::getCountries());
    }

    public static function forAddress(?string $ip): ?BlocklistEntry
    {
        if (! $ip || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        // Ranges cannot be matched in SQL without storing them as numbers, and the list is an
        // operator's, a few hundred lines at most, read only when an account is being made.
        foreach (BlocklistEntry::active()->where('type', self::IP)->orderBy('id')->get() as $entry) {
            // An entry stored before RealtimeTracker::clientIp() read App Platform's header is a
            // Cloudflare edge, and refusing it refuses everyone that edge serves.
            if (EdgeAddress::rangeTouchesCloudflare($entry->match_key)) {
                continue;
            }

            if (IpUtils::checkIp($ip, $entry->match_key)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * The form two spellings of one mailbox share: lower case, without a "+tag", and for Gmail
     * without dots and under gmail.com. Null for something that is not an address.
     */
    public static function canonicalEmail(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        $at = strrpos($email, '@');

        if ($at === false || $at === 0 || $at === strlen($email) - 1) {
            return null;
        }

        $local = substr($email, 0, $at);
        $domain = self::asciiDomain(substr($email, $at + 1));

        $plus = strpos($local, '+');
        if ($plus !== false && $plus > 0) {
            $local = substr($local, 0, $plus);
        }

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local === '' ? null : $local.'@'.$domain;
    }

    /**
     * What to refuse so that the visitor behind this address is refused: the address itself, or
     * for IPv6 the /64 it sits in.
     */
    public static function visitorRange(?string $ip): ?string
    {
        $packed = is_string($ip) ? @inet_pton($ip) : false;

        // A Cloudflare edge is nobody's address (an account made before clientIp() read App
        // Platform's header has one as its signup_ip): there is no visitor to refuse.
        if ($packed === false || EdgeAddress::isCloudflare($ip)) {
            return null;
        }

        return strlen($packed) === 16
            ? inet_ntop(self::mask($packed, self::V6_VISITOR)).'/'.self::V6_VISITOR
            : inet_ntop($packed);
    }

    /**
     * Put something on the list, until $expiresAt when there is one.
     *
     * An entry that is already there is returned as it is, unless it has ended (then it starts
     * over: `renewal` is 'renewed') or the new end is later by more than RENEWAL_SLACK (until
     * removed is the latest; `renewal` is 'extended'). Adding a country again when its week is up
     * must refuse again, not answer "already listed"; the same length asked for again a moment
     * later is "already listed", not a change.
     *
     * @throws \InvalidArgumentException whose message is the key of the sentence to show
     */
    public static function add(string $type, string $value, ?string $note = null, ?int $createdBy = null, ?int $accountBlockId = null, ?CarbonInterface $expiresAt = null): BlocklistEntry
    {
        $normal = self::normalize($type, $value);

        $entry = BlocklistEntry::firstOrCreate(
            ['type' => $type, 'match_key' => $normal['match_key']],
            [
                'value' => $normal['value'],
                'note' => ($note = trim((string) $note)) !== '' ? mb_substr($note, 0, 255) : null,
                'created_by' => $createdBy,
                'account_block_id' => $accountBlockId,
                'expires_at' => $expiresAt,
            ],
        );

        // Who owns an entry decides what Unblock takes off. Whoever revives an ended entry owns
        // it from then on (a hand renewal is the operator's, a block's is that block's), and its
        // run starts again, which is what Unblock's heir rule measures from. A block never
        // stretches a running entry the operator typed in: it would become the block's request
        // and nobody's to take off, so it keeps its end and the block says so ('kept').
        $longer = $entry->expires_at !== null
            && ($expiresAt === null || $expiresAt->greaterThan($entry->expires_at->copy()->addHours(self::RENEWAL_SLACK_HOURS)));

        $renewal = match (true) {
            $entry->wasRecentlyCreated || $entry->expires_at === null => null,
            $entry->hasEnded() => 'renewed',
            $longer && $accountBlockId !== null && $entry->account_block_id === null => 'kept',
            $longer => 'extended',
            default => null,
        };

        if ($renewal === 'renewed' || $renewal === 'extended') {
            $entry->expires_at = $expiresAt; // @phpstan-ignore assign.propertyType (a datetime column, which takes any CarbonInterface)
            if ($renewal === 'renewed' || $accountBlockId === null) {
                $entry->account_block_id = $accountBlockId;
            }
            if ($renewal === 'renewed') {
                $entry->created_at = now();
            }
        }

        // Asked for by hand, an entry a block added is the operator's from now on, whatever its
        // length: letting that account back in must not take off what was just asked for.
        if (! $entry->wasRecentlyCreated && $accountBlockId === null) {
            $entry->account_block_id = null;
        }

        if ($entry->isDirty()) {
            $entry->save();
        }

        $entry->renewal = $renewal;

        return $entry;
    }

    /**
     * What is stored for something an operator typed.
     *
     * @return array{value: string, match_key: string}
     *
     * @throws \InvalidArgumentException whose message is the key of the sentence to show
     */
    public static function normalize(string $type, string $value): array
    {
        $value = trim($value);

        return match ($type) {
            self::EMAIL => self::normalizeEmail($value),
            self::DOMAIN => self::normalizeDomain($value),
            self::IP => self::normalizeAddress($value),
            self::COUNTRY => self::normalizeCountry($value),
            default => throw new \InvalidArgumentException('messages.invalid_request'),
        };
    }

    /**
     * How many accounts already match an entry. They are not touched by it (the list is asked
     * only when an account is made), which is why the operator is told the number: a domain
     * with thousands of accounts is a mail provider, not a spammer.
     *
     * Null for a range of addresses and for a country, which cannot be counted in SQL (a
     * country's recent sign-ups are recentSignupsFrom()).
     */
    public static function existingAccounts(string $type, string $matchKey): ?int
    {
        return match ($type) {
            self::DOMAIN => User::where(function ($q) use ($matchKey) {
                $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $matchKey);
                $q->where('email', 'like', '%@'.$like)->orWhere('email', 'like', '%.'.$like);
            })->count(),
            self::IP => str_contains($matchKey, '/') ? null : User::where('signup_ip', $matchKey)->count(),
            self::EMAIL => User::where('email', $matchKey)->count(),
            default => null,
        };
    }

    private static function normalizeEmail(string $value): array
    {
        if ($value === '' || mb_strlen($value) > 255 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('messages.blocklist_invalid_email');
        }

        return ['value' => mb_strtolower($value), 'match_key' => self::canonicalEmail($value)];
    }

    private static function normalizeDomain(string $value): array
    {
        $domain = mb_strtolower($value);
        // What gets pasted: a link, an address, "@domain", "*.domain".
        $domain = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $domain);
        $domain = explode('/', $domain, 2)[0];
        if (str_contains($domain, '@')) {
            $domain = substr(strrchr($domain, '@'), 1);
        }
        $domain = self::asciiDomain(ltrim($domain, '*.'));

        if (strlen($domain) > 253 || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $domain)) {
            throw new \InvalidArgumentException('messages.blocklist_invalid_domain');
        }

        return ['value' => $domain, 'match_key' => $domain];
    }

    private static function normalizeCountry(string $value): array
    {
        $code = strtoupper($value);

        if (! self::isCountry($code)) {
            throw new \InvalidArgumentException('messages.blocklist_invalid_country');
        }

        return ['value' => $code, 'match_key' => $code];
    }

    private static function normalizeAddress(string $value): array
    {
        [$ip, $prefix] = array_pad(explode('/', $value, 2), 2, null);
        $packed = @inet_pton(trim($ip));

        if ($packed === false) {
            throw new \InvalidArgumentException('messages.blocklist_invalid_ip');
        }

        $v6 = strlen($packed) === 16;
        $bits = $v6 ? 128 : 32;

        if ($prefix === null) {
            $prefix = $bits;
        } elseif (! ctype_digit($prefix) || (int) $prefix > $bits) {
            throw new \InvalidArgumentException('messages.blocklist_invalid_ip');
        } elseif ((int) $prefix < ($v6 ? self::WIDEST_V6 : self::WIDEST_V4)) {
            throw new \InvalidArgumentException('messages.blocklist_range_too_wide');
        }

        $prefix = (int) $prefix;
        $text = inet_ntop(self::mask($packed, $prefix));
        $entry = $prefix === $bits ? $text : $text.'/'.$prefix;

        if (EdgeAddress::rangeTouchesCloudflare($entry)) {
            throw new \InvalidArgumentException('messages.blocklist_edge_address');
        }

        return ['value' => $entry, 'match_key' => $entry];
    }

    /** The first $prefix bits of an address, the rest cleared. */
    private static function mask(string $packed, int $prefix): string
    {
        $masked = '';

        foreach (str_split($packed) as $i => $byte) {
            $keep = max(0, min(8, $prefix - $i * 8));
            $masked .= chr(ord($byte) & (0xFF << (8 - $keep)) & 0xFF);
        }

        return $masked;
    }

    /** A domain and every domain above it, never the last label alone. */
    private static function domainChain(string $domain): array
    {
        $labels = explode('.', $domain);
        $chain = [];

        for ($i = 0; $i < count($labels) - 1; $i++) {
            $chain[] = implode('.', array_slice($labels, $i));
        }

        return $chain ?: [$domain];
    }

    /** A domain as it is written on the wire, so the two spellings of one name are one entry. */
    private static function asciiDomain(string $domain): string
    {
        $domain = rtrim(trim($domain), '.');

        if ($domain !== '' && function_exists('idn_to_ascii') && preg_match('/[^\x00-\x7F]/', $domain)) {
            $ascii = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

            return $ascii !== false ? strtolower($ascii) : $domain;
        }

        return $domain;
    }

    /** Not through Eloquent: counting a refusal must not move the entry's updated_at. */
    private static function count(BlocklistEntry $entry): void
    {
        try {
            DB::table('blocklist_entries')->where('id', $entry->id)->update([
                'refused_count' => DB::raw('refused_count + 1'),
                'last_refused_at' => now(),
            ]);
        } catch (QueryException $e) {
            report($e);
        }
    }
}
