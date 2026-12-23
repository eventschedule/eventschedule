<?php

namespace App\Services\Realtime;

use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\Accounts\BlockedAccounts;
use App\Services\Accounts\SignupSource;
use App\Services\Admin\AuditService;
use App\Services\Admin\PublicPageUrl;
use App\Services\Demo\DemoService;
use App\Services\Marketing\HeroExperiment;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

/**
 * The Activity and Sign-ups cards on /admin/realtime: what happened in the last 24 hours that a
 * founder cares about (sign-ups, new schedules and events, orders, plan changes, claimed schedules,
 * boosts, deleted schedules and accounts, support chats), and how far each person who signed up
 * has got since.
 *
 * It reads audit_logs, which the app keeps for security and operations whether or not anyone
 * accepted cookies, so it does not depend on the realtime beacon at all and ignores the page's
 * filters. Each rule below exists because the audit trail records more than the sentence claims:
 *
 *  - auth.register is also written for an account made by following a schedule or by a claim;
 *    only the sign-up form and the API pass model_type = 'User'. That form serves every intent
 *    (signup_intent_from_session(): follow, request, fan, team), so a "sign-up" is not always an
 *    organizer, and the Sign-ups card labels the ones that are not. A Google or Facebook sign-up is
 *    logged as a provider login with metadata 'new_account'.
 *  - event.create also fires for scheduler imports, which carry the console request's 'Symfony'
 *    user agent. Inbound calendar sync never audits.
 *  - sale.paid is also written for amount_mismatch, and gift_card.paid likewise, so the new status
 *    decides. Manually marked-paid sales are not audited, so the count says "orders", not revenue.
 *  - A schedule is deleted by four doors with three actions. The owner's delete, in the admin
 *    portal or through the API (App\Actions\Schedules\DeleteSchedule), writes schedule.delete with
 *    model_type 'Role' and the NAME in metadata, then removes the row, so that metadata is the only
 *    place the name survives. The API's delete kept the row until 2026-12-01, so older
 *    schedule.delete rows can still be of the kind below. A "not me" takedown and an admin's Mark
 *    deleted go through ScheduleDeletionService::markDeleted(), which keeps the row; called on a row that was already
 *    deleted it only releases the name, and says so with old_values.is_deleted = true, which is not
 *    a deletion.
 *  - profile.delete is written just before the account goes, and audit_logs.user_id is
 *    nullOnDelete, so the row has no user by the time it is read: it is the one item besides a sale
 *    that needs none, and it names nobody. The account's schedules go by a database cascade that
 *    audits nothing, which is why the row carries how many there were.
 *  - audit_logs.created_at is written with now() in APP_TIMEZONE, so this class compares in the
 *    app's zone, not UTC like the realtime table.
 *  - A blocked account is left out with everything that is its (BlockedAccounts): what it did,
 *    as an admin's own actions are, and what happened to its schedules and events, whoever did
 *    it (an order, a gift card).
 */
class RealtimeActivity
{
    private const ACTIONS = [
        AuditService::AUTH_REGISTER,
        AuditService::API_REGISTER,
        AuditService::AUTH_GOOGLE_LOGIN,
        AuditService::AUTH_FACEBOOK_LOGIN,
        AuditService::SCHEDULE_CREATE,
        AuditService::EVENT_CREATE,
        AuditService::SALE_PAID,
        AuditService::SUBSCRIPTION_CREATE,
        AuditService::SUBSCRIPTION_CANCEL,
        AuditService::TICKET_TRIAL_START,
        AuditService::GIFT_CARD_PAID,
        AuditService::SCHEDULE_DELETE,
        AuditService::SCHEDULE_TAKEDOWN,
        AuditService::ADMIN_SCHEDULE_DELETE,
        AuditService::PROFILE_DELETE,
        AuditService::SUBSCRIPTION_RESUME,
        AuditService::SUBSCRIPTION_SWAP,
        AuditService::SCHEDULE_CLAIM,
        AuditService::BOOST_CREATE,
    ];

    private const LIMIT = 20;

    /** The kinds a count button can filter the feed to. */
    public const FEEDS = ['signup', 'schedule', 'events', 'order', 'upgrade', 'deleted'];

    /** The item types a feed lists, where that is not just the type of the same name. */
    private const FEED_TYPES = ['deleted' => ['schedule_deleted', 'account_deleted']];

    /** The item types whose audit row's model_id is a schedule. */
    private const SCHEDULE_TYPES = ['schedule', 'upgrade', 'cancel', 'trial', 'schedule_deleted', 'resume', 'plan_change', 'claim'];

    /** The Sign-ups card lists this many people; its count, steps and hourly strip cover everyone. */
    private const SIGNUP_ROWS = 50;

    /** Event creations by one person on one schedule this close together read as one item. */
    private const BURST_SECONDS = 600;

    /** What a schedule is read with here: its name, and what PublicPageUrl::schedule() reads. */
    private const SCHEDULE_COLUMNS = ['id', 'user_id', 'name', 'subdomain', 'is_deleted', 'email_verified_at', 'phone_verified_at'];

    private BlockedAccounts $blocked;

    /** @var array<int, string> schedule id => name, for a schedule deleted in the window whose row is gone (deletedNames()) */
    private array $deletedNames = [];

    public function __construct(?BlockedAccounts $blocked = null)
    {
        $this->blocked = $blocked ?? new BlockedAccounts;
    }

    /**
     * @param  array<int, array{now: bool, ago: int, stuck: ?int, surface: string}>  $onSite  user id => presence, for the "On the site" note
     * @param  ?string  $feed  one of FEEDS, to list only that kind
     * @return array{stats: list<array>, feed: ?string, items: list<array>, signups: array, cursor: ?int}
     */
    public function build(bool $showAdmins, array $onSite = [], ?string $feed = null): array
    {
        $feed = in_array($feed, self::FEEDS, true) ? $feed : null;
        $since = now()->subDay();

        $rows = DB::table('audit_logs')
            ->whereIn('action', self::ACTIONS)
            ->where('created_at', '>=', $since)
            // Scheduler imports, in SQL so they never spend the 2,000-row budget. orWhereNull: a
            // bare `user_agent != 'Symfony'` would also drop every row whose user agent is NULL.
            ->where(fn ($query) => $query->where('action', '!=', AuditService::EVENT_CREATE)
                ->orWhereNull('user_agent')
                ->orWhere('user_agent', '!=', 'Symfony'))
            // An ordinary Google or Facebook login is the same action as a sign-up through one. Only
            // the sign-ups are wanted, and the logins would otherwise spend the row budget too.
            ->where(fn ($query) => $query->whereNotIn('action', [AuditService::AUTH_GOOGLE_LOGIN, AuditService::AUTH_FACEBOOK_LOGIN])
                ->orWhere('metadata', 'new_account'))
            // A blocked account's own rows, for the same reason: a spammer's import of the morning
            // spent the whole budget, and the cards read zero for everybody else's day.
            ->when($this->blocked->any(), fn ($query) => $query->where(fn ($q) => $q->whereNull('user_id')
                ->orWhereNotIn('user_id', $this->blocked->userIds())))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(2000)
            ->get(['id', 'user_id', 'action', 'model_type', 'model_id', 'old_values', 'new_values', 'user_agent', 'metadata', 'created_at']);

        $excludedUsers = User::where('email', DemoService::DEMO_EMAIL)->pluck('id')->merge($this->blocked->userIds());
        if (! $showAdmins) {
            $excludedUsers = $excludedUsers->merge(User::where('is_admin', true)->pluck('id'));
        }
        $excludedUsers = $excludedUsers->flip();

        $items = collect();

        foreach ($rows as $row) {
            if ($row->user_id && $excludedUsers->has($row->user_id)) {
                continue;
            }

            $type = $this->classify($row);
            if ($type === null) {
                continue;
            }

            // The no-user rule: a sale may have none (guest checkout), and a deleted account has
            // none by the time it is read; everything else must.
            if (! $row->user_id && ! in_array($type, ['order', 'gift_card', 'account_deleted'], true)) {
                continue;
            }

            $items->push(['type' => $type, 'row' => $row, 'at' => Carbon::parse($row->created_at)]);
        }

        $items = $this->withoutBlockedThings($items)
            ->merge($this->supportChats($since, $excludedUsers))
            ->sortByDesc(fn ($item) => $item['at']->getTimestamp())
            ->values();

        $counts = $this->counts($items);

        // Filtered before the cap, so a count button always lists everything it counted (an order
        // from this morning sits well outside the newest 20 items by the evening).
        $listed = $this->collapseEventBursts($feed ? $items->whereIn('type', self::FEED_TYPES[$feed] ?? [$feed])->values() : $items);

        return [
            'stats' => $this->stats($counts, $feed),
            'feed' => $feed,
            'items' => $this->render($listed->take(self::LIMIT), $onSite, $this->deletedNames($items)),
            'signups' => $this->signups($items->where('type', 'signup')->values(), $onSite, $excludedUsers)
                + $this->upgradesByHour($items->where('type', 'upgrade')),
            'cursor' => $items->isNotEmpty() ? $items->first()['at']->getTimestamp() : null,
        ];
    }

    private function classify(object $row): ?string
    {
        $newValues = json_decode((string) $row->new_values, true) ?: [];
        $oldValues = json_decode((string) $row->old_values, true) ?: [];

        return match ($row->action) {
            AuditService::AUTH_REGISTER, AuditService::API_REGISTER => $row->model_type === 'User' ? 'signup' : null,
            AuditService::AUTH_GOOGLE_LOGIN, AuditService::AUTH_FACEBOOK_LOGIN => $row->metadata === 'new_account' ? 'signup' : null,
            AuditService::SCHEDULE_CREATE => 'schedule',
            AuditService::EVENT_CREATE => $row->user_agent === 'Symfony' ? null : 'events',
            AuditService::SALE_PAID => ($newValues['status'] ?? null) === 'paid' ? 'order' : null,
            AuditService::SUBSCRIPTION_CREATE => $row->model_type === 'Role' ? 'upgrade' : null,
            AuditService::SUBSCRIPTION_CANCEL => $row->model_type === 'Role' ? 'cancel' : null,
            AuditService::TICKET_TRIAL_START => 'trial',
            AuditService::GIFT_CARD_PAID => ($newValues['status'] ?? null) === 'active' ? 'gift_card' : null,
            // A schedule that was already deleted only had its name released.
            AuditService::SCHEDULE_DELETE, AuditService::SCHEDULE_TAKEDOWN, AuditService::ADMIN_SCHEDULE_DELETE => ($oldValues['is_deleted'] ?? false) ? null : 'schedule_deleted',
            AuditService::PROFILE_DELETE => $row->model_type === 'User' ? 'account_deleted' : null,
            AuditService::SUBSCRIPTION_RESUME => $row->model_type === 'Role' ? 'resume' : null,
            AuditService::SUBSCRIPTION_SWAP => $row->model_type === 'Role' ? 'plan_change' : null,
            AuditService::SCHEDULE_CLAIM => 'claim',
            AuditService::BOOST_CREATE => 'boost',
            default => null,
        };
    }

    /**
     * What happened to a blocked account's schedules and events while somebody else did it: a
     * guest's order, a gift card, a plan change made by a team member. What the account did itself
     * has already gone with its user id.
     *
     * @param  Collection<int, array>  $items  the classified audit items, before the support chats
     */
    private function withoutBlockedThings(Collection $items): Collection
    {
        if (! $this->blocked->any() || $items->isEmpty()) {
            return $items;
        }

        $ids = fn (string ...$types) => $items->whereIn('type', $types)->map(fn ($item) => $item['row']->model_id)->filter()->unique()->values()->all();

        $schedules = array_flip($this->blocked->scheduleIds());
        $saleEvents = ($saleIds = $ids('order')) ? DB::table('sales')->whereIn('id', $saleIds)->pluck('event_id', 'id') : collect();
        $cardSchedules = ($cardIds = $ids('gift_card')) ? DB::table('gift_cards')->whereIn('id', $cardIds)->pluck('role_id', 'id') : collect();
        $boostSchedules = ($boostIds = $ids('boost')) ? DB::table('boost_campaigns')->whereIn('id', $boostIds)->pluck('role_id', 'id') : collect();
        $events = $this->blocked->eventsAmong(array_merge($ids('events'), $saleEvents->values()->all()));

        return $items->reject(function ($item) use ($schedules, $events, $saleEvents, $cardSchedules, $boostSchedules) {
            $id = (int) $item['row']->model_id;

            return match (true) {
                in_array($item['type'], self::SCHEDULE_TYPES, true) => isset($schedules[$id]),
                $item['type'] === 'events' => isset($events[$id]),
                $item['type'] === 'order' => isset($events[(int) ($saleEvents[$id] ?? 0)]),
                $item['type'] === 'gift_card' => isset($schedules[(int) ($cardSchedules[$id] ?? 0)]),
                $item['type'] === 'boost' => isset($schedules[(int) ($boostSchedules[$id] ?? 0)]),
                default => false,
            };
        })->values();
    }

    private function supportChats(Carbon $since, Collection $excludedUsers): Collection
    {
        if (! Route::has('admin.support')) {
            return collect();
        }

        return SupportConversation::where('created_at', '>=', $since)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'user_id', 'support_install_id', 'guest_name', 'created_at'])
            ->reject(fn ($conversation) => $conversation->user_id && $excludedUsers->has($conversation->user_id))
            ->map(fn ($conversation) => ['type' => 'support', 'row' => $conversation, 'at' => Carbon::parse($conversation->created_at)])
            ->values();
    }

    private function counts(Collection $items): array
    {
        $counts = $items->countBy('type')->all();

        return [
            'signups' => $counts['signup'] ?? 0,
            'schedules' => $counts['schedule'] ?? 0,
            'events' => $counts['events'] ?? 0,
            'orders' => $counts['order'] ?? 0,
            'upgrades' => $counts['upgrade'] ?? 0,
            'deletions' => ($counts['schedule_deleted'] ?? 0) + ($counts['account_deleted'] ?? 0),
        ];
    }

    /**
     * The count chips that filter the feed. Upgrades and deletions are rare enough that a permanent
     * zero would be noise, so each of those appears with the first one (or while the feed is
     * filtered to it).
     */
    private function stats(array $counts, ?string $feed): array
    {
        $stats = [
            ['type' => 'signup', 'label' => __('messages.realtime_signups'), 'count' => $counts['signups']],
            ['type' => 'schedule', 'label' => __('messages.schedules'), 'count' => $counts['schedules']],
            ['type' => 'events', 'label' => __('messages.events'), 'count' => $counts['events']],
            ['type' => 'order', 'label' => __('messages.realtime_orders'), 'count' => $counts['orders']],
        ];

        if ($counts['upgrades'] > 0 || $feed === 'upgrade') {
            $stats[] = ['type' => 'upgrade', 'label' => __('messages.realtime_upgrades'), 'count' => $counts['upgrades']];
        }

        if ($counts['deletions'] > 0 || $feed === 'deleted') {
            $stats[] = ['type' => 'deleted', 'label' => __('messages.realtime_deletions'), 'count' => $counts['deletions']];
        }

        return $stats;
    }

    /**
     * The Sign-ups card: everyone who signed up in the window, newest first, with how far each has
     * got. Same audit rows as the feed's sign-up items (and the same keys, so one highlight covers
     * both), which is what keeps the count button and this list in step.
     *
     * The three steps follow GrowthExportService::signupRows(), so this card and Insights never
     * disagree about one person: a deleted schedule still counts as saved, and an add-on or a
     * deleted type is not a ticket. They are cumulative (a later step implies the earlier ones),
     * or "saved an event" could exceed "saved a schedule". An anonymous guest submission is not the
     * person's own event.
     *
     * @param  Collection<int, array>  $items  the classified sign-up items, newest first
     */
    private function signups(Collection $items, array $onSite, Collection $excludedUsers): array
    {
        $labels = [
            __('messages.funnel_stage_account'),
            __('messages.funnel_stage_saved_schedule'),
            __('messages.funnel_stage_saved_event'),
            __('messages.funnel_stage_saved_ticket'),
        ];
        $hours = array_fill(0, 24, 0);

        if ($items->isEmpty()) {
            return [
                'total' => 0, 'steps' => [], 'stage_titles' => array_slice($labels, 1), 'hours' => $hours,
                'rows' => [], 'marks' => [], 'more_text' => null, 'last_ago' => $this->lastSignupAgo($excludedUsers),
            ];
        }

        $nowTs = now()->getTimestamp();
        $userIds = $items->map(fn ($item) => $item['row']->user_id)->filter()->unique()->values();

        $users = User::with('referredBy:id,name')->whereIn('id', $userIds)
            // Every column SignupSource::forUser() reads. Leave one out and this page and the admin
            // dashboard name different sources for the same person, with no error.
            ->get(['id', 'name', 'email', 'signup_intent', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer_url', 'landing_page', 'referred_by_user_id', 'hero_variant'])
            ->keyBy('id');

        // Models, for the guest page's address; every column PublicPageUrl::schedule() reads.
        $schedules = Role::whereIn('user_id', $userIds)->orderBy('id')
            ->get(self::SCHEDULE_COLUMNS)->groupBy('user_id');
        $events = DB::table('events')->whereIn('user_id', $userIds)->where('is_guest_submission', false)
            ->selectRaw('user_id, COUNT(*) as total')->groupBy('user_id')->pluck('total', 'user_id');
        $tickets = DB::table('events')->join('tickets', 'tickets.event_id', '=', 'events.id')
            ->whereIn('events.user_id', $userIds)
            ->where('tickets.is_deleted', false)
            ->where('tickets.is_addon', false)
            ->distinct()->pluck('events.user_id')->flip();

        $stageOf = fn (?int $userId): int => match (true) {
            $userId === null || ! $users->has($userId) => 0,
            $tickets->has($userId) => 3,
            (int) ($events[$userId] ?? 0) > 0 => 2,
            $schedules->has($userId) => 1,
            default => 0,
        };

        $reached = [0, 0, 0, 0];
        $marks = [];

        foreach ($items as $item) {
            $ago = max(0, $nowTs - $item['at']->getTimestamp());
            $stage = $stageOf($item['row']->user_id);

            for ($step = 0; $step <= $stage; $step++) {
                $reached[$step]++;
            }

            $hours[self::hourSlot($ago)]++;

            // The per-minute chart marks the ones inside its own window.
            if ($ago < RealtimeDashboard::WINDOW_MINUTES * 60) {
                $name = $users->get($item['row']->user_id)?->name ?: __('messages.realtime_someone');
                $marks[] = ['ago' => $ago, 'text' => $this->signupText($item['row'], $name)];
            }
        }

        $rows = $items->take(self::SIGNUP_ROWS)->map(function ($item) use ($users, $schedules, $events, $stageOf, $labels, $onSite, $nowTs) {
            $row = $item['row'];
            $user = $users->get($row->user_id);
            $stage = $stageOf($row->user_id);
            $eventCount = $user ? (int) ($events[$user->id] ?? 0) : 0;
            $schedule = $user ? ($schedules->get($user->id) ?? collect())->firstWhere('is_deleted', 0) : null;
            $presence = $user ? ($onSite[$user->id] ?? null) : null;
            // "No event yet" is about people who have not created one.
            $stuck = $presence && $eventCount === 0 ? ($presence['stuck'] ?? null) : null;
            $intent = $user?->signup_intent;

            return [
                'key' => 'signup:'.$row->id,
                'name' => $user ? ($user->name ?: $user->email) : __('messages.realtime_someone'),
                'email' => $user?->email,
                'initials' => RealtimeDashboard::initials($user ? ($user->name ?: $user->email) : '?'),
                'ago' => max(0, $nowTs - $item['at']->getTimestamp()),
                'source' => $user ? $this->signupSource($user) : null,
                'homepage' => HeroExperiment::homepageOf($user?->hero_variant),
                'schedule' => $schedule ? [
                    'name' => $schedule->name,
                    'url' => route('admin.schedules.edit', ['role' => UrlUtils::encodeId($schedule->id)]),
                    'public_url' => PublicPageUrl::schedule($schedule),
                ] : null,
                'stage' => $stage,
                'stage_label' => $labels[$stage],
                'status_text' => match (true) {
                    $eventCount > 0 => trans_choice('messages.realtime_count_events', $eventCount, ['count' => number_format($eventCount)]),
                    $stage >= 1 => __('messages.realtime_no_events_yet'),
                    default => __('messages.realtime_no_schedule_yet'),
                },
                // Someone who signed up to follow or to join a team was never going to create a
                // schedule: say what they came for instead of showing an empty meter.
                'intent_label' => $stage === 0 && $intent && $intent !== 'organizer'
                    ? (Lang::has('messages.signup_intent_'.$intent) ? __('messages.signup_intent_'.$intent) : $intent)
                    : null,
                'person_id' => $presence ? 'u:'.UrlUtils::encodeId($user->id) : null,
                'on_site' => $presence ? ($presence['now'] ? 'now' : 'recent') : null,
                'stuck_text' => $stuck ? trans_choice('messages.realtime_stuck', $stuck, ['count' => $stuck]) : null,
            ] + $this->where($presence);
        })->values()->all();

        $total = $items->count();

        return [
            'total' => $total,
            'steps' => collect(['account', 'schedule', 'event', 'ticket'])->map(fn ($key, $index) => [
                'key' => $key, 'label' => $labels[$index], 'count' => $reached[$index],
            ])->all(),
            'stage_titles' => array_slice($labels, 1),
            'homepages' => $this->homepages($items, $users),
            'hours' => $hours,
            'rows' => $rows,
            'marks' => $marks,
            'more_text' => $total > count($rows)
                ? __('messages.realtime_showing_newest', ['shown' => number_format(count($rows)), 'total' => number_format($total)])
                : null,
            'last_ago' => null,
        ];
    }

    /**
     * How many of them each homepage sent, while two homepages are tested against each other, and
     * the rest of them, so the three add up to the total. Empty with no such test.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    private function homepages(Collection $items, Collection $users): array
    {
        if (! HeroExperiment::isFixed()) {
            return [];
        }

        $counts = $items->countBy(fn ($item) => HeroExperiment::homepageOf($users->get($item['row']->user_id)?->hero_variant) ?? 'other');

        return [
            ['key' => HeroExperiment::PAGE_NEW, 'label' => __('messages.realtime_homepage_new'), 'count' => $counts[HeroExperiment::PAGE_NEW] ?? 0],
            ['key' => HeroExperiment::PAGE_FULL, 'label' => __('messages.realtime_homepage_old'), 'count' => $counts[HeroExperiment::PAGE_FULL] ?? 0],
            ['key' => 'other', 'label' => __('messages.other'), 'count' => $counts['other'] ?? 0],
        ];
    }

    /**
     * The Sign-ups card's second series: plan upgrades in the same 24 rolling hours as its sign-ups,
     * bucketed the same way so the two line up. An upgrade is the feed's own (classify()): a new
     * Pro or Enterprise subscription on a schedule, the one the Upgrades chip counts, so the chip
     * and the bars always agree, and a blocked account's or an admin's is left out with the rest.
     *
     * @param  Collection<int, array>  $items  the classified upgrade items
     * @return array{upgrades: int, upgrade_hours: list<int>}
     */
    private function upgradesByHour(Collection $items): array
    {
        $hours = array_fill(0, 24, 0);
        $nowTs = now()->getTimestamp();

        foreach ($items as $item) {
            $hours[self::hourSlot(max(0, $nowTs - $item['at']->getTimestamp()))]++;
        }

        return ['upgrades' => $items->count(), 'upgrade_hours' => $hours];
    }

    /** Which of the 24 rolling hours, oldest first, something this many seconds ago falls in. */
    private static function hourSlot(int $ago): int
    {
        return 23 - min(23, intdiv($ago, 3600));
    }

    /**
     * Where a new account came from: App\Services\Accounts\SignupSource, the one classifier the admin dashboard
     * uses too. Null when nothing was recorded, which is the usual case for a visitor who never
     * accepted cookies: calling that "Direct" would be a guess.
     *
     * @return ?array{primary: string, secondary: ?string, channel: string}
     */
    private function signupSource(User $user): ?array
    {
        return SignupSource::display($user, $user->referred_by_user_id ? $user->referredBy?->name : null);
    }

    /**
     * How long ago the newest sign-up before the window was, for the empty card.
     */
    private function lastSignupAgo(Collection $excludedUsers): ?int
    {
        $last = DB::table('audit_logs')
            ->where(fn ($query) => $query
                ->where(fn ($form) => $form->whereIn('action', [AuditService::AUTH_REGISTER, AuditService::API_REGISTER])->where('model_type', 'User'))
                ->orWhere(fn ($social) => $social->whereIn('action', [AuditService::AUTH_GOOGLE_LOGIN, AuditService::AUTH_FACEBOOK_LOGIN])->where('metadata', 'new_account')))
            ->when($excludedUsers->isNotEmpty(), fn ($query) => $query->whereNotIn('user_id', $excludedUsers->keys()))
            ->max('created_at');

        return $last ? max(0, now()->getTimestamp() - Carbon::parse($last)->getTimestamp()) : null;
    }

    /**
     * Consecutive event creations (newest first) by the same person on the same schedule within
     * BURST_SECONDS of each other become one item carrying a count.
     */
    private function collapseEventBursts(Collection $items): Collection
    {
        $eventIds = $items->where('type', 'events')->map(fn ($item) => $item['row']->model_id)->filter()->all();
        $roleOf = $eventIds ? Event::whereIn('id', $eventIds)->pluck('creator_role_id', 'id') : collect();

        $collapsed = collect();

        foreach ($items as $item) {
            if ($item['type'] === 'events') {
                $item['role_id'] = $roleOf[$item['row']->model_id] ?? null;
                $item['count'] = 1;

                $last = $collapsed->last();
                if ($last && $last['type'] === 'events'
                    && $last['row']->user_id === $item['row']->user_id
                    && $last['role_id'] === $item['role_id']
                    && $last['oldest']->getTimestamp() - $item['at']->getTimestamp() <= self::BURST_SECONDS) {
                    $last['count']++;
                    $last['oldest'] = $item['at'];
                    $collapsed->put($collapsed->keys()->last(), $last);

                    continue;
                }

                $item['oldest'] = $item['at'];
            }

            $collapsed->push($item);
        }

        return $collapsed;
    }

    /**
     * The names of the schedules deleted in the window whose row is gone: the owner's delete in the
     * admin portal writes the name into the audit row's metadata and then removes the schedule. Any
     * item about such a schedule (the plan cancelled as it went, the schedule made the same day)
     * names it from here. A schedule deleted any other way keeps its row and its name.
     *
     * @param  Collection<int, array>  $items  every classified item of the window
     * @return array<int, string> schedule id => name
     */
    private function deletedNames(Collection $items): array
    {
        return $items->where('type', 'schedule_deleted')
            ->filter(fn ($item) => $item['row']->action === AuditService::SCHEDULE_DELETE
                && $item['row']->model_type === 'Role'
                && $item['row']->model_id
                && $item['row']->metadata)
            ->mapWithKeys(fn ($item) => [(int) $item['row']->model_id => (string) $item['row']->metadata])
            ->all();
    }

    private function render(Collection $items, array $onSite, array $deletedNames = []): array
    {
        $rows = $items->pluck('row');
        $userIds = $rows->pluck('user_id')->filter()->unique();
        $users = User::whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');

        $roleIds = $items->map(fn ($item) => match (true) {
            in_array($item['type'], self::SCHEDULE_TYPES, true) => $item['row']->model_id,
            $item['type'] === 'events' => $item['role_id'] ?? null,
            default => null,
        })->filter();

        $sales = Sale::with(['event:id,name,creator_role_id,ticket_currency_code', 'saleTickets.ticket'])
            ->whereIn('id', $items->where('type', 'order')->map(fn ($item) => $item['row']->model_id)->filter())
            ->get()->keyBy('id');
        $giftCards = GiftCard::whereIn('id', $items->where('type', 'gift_card')->map(fn ($item) => $item['row']->model_id)->filter())
            ->get(['id', 'role_id', 'amount', 'currency_code'])->keyBy('id');
        $boosts = BoostCampaign::whereIn('id', $items->where('type', 'boost')->map(fn ($item) => $item['row']->model_id)->filter())
            ->get(['id', 'role_id', 'event_id', 'user_budget', 'currency_code'])->keyBy('id');

        $roleIds = $roleIds
            ->merge($sales->map(fn ($sale) => $sale->event?->creator_role_id))
            ->merge($giftCards->pluck('role_id'))
            ->merge($boosts->pluck('role_id'))
            ->filter()->unique();
        $roles = Role::whereIn('id', $roleIds)->get(self::SCHEDULE_COLUMNS)->keyBy('id');

        // A sign-up links to the person's first schedule, if they made one: there is no per-user admin page.
        $firstSchedules = Role::whereIn('user_id', $items->where('type', 'signup')->map(fn ($item) => $item['row']->user_id)->filter())
            ->where('is_deleted', false)
            ->orderBy('id')
            ->get(self::SCHEDULE_COLUMNS)
            ->unique('user_id')
            ->keyBy('user_id');

        // The events an item opens on the guest portal: the one event added (a burst opens its
        // schedule), the event an order was for and the event a boost promotes. Whole, with their
        // schedules, which is what PublicPageUrl::event() reads.
        $publicEventIds = $items->filter(fn ($item) => $item['type'] === 'events' && ($item['count'] ?? 1) === 1)
            ->map(fn ($item) => $item['row']->model_id)
            ->merge($sales->pluck('event_id'))
            ->merge($boosts->pluck('event_id'))
            ->filter()->unique()->values();
        $events = $publicEventIds->isEmpty() ? collect() : Event::with(['roles', 'creatorRole'])->whereIn('id', $publicEventIds)->get()->keyBy('id');

        $nowTs = now()->getTimestamp();
        $this->deletedNames = $deletedNames;

        return $items->map(function ($item) use ($users, $roles, $sales, $giftCards, $boosts, $firstSchedules, $events, $onSite, $nowTs) {
            $row = $item['row'];
            $user = $row->user_id ? $users->get($row->user_id) : null;
            $name = $user?->name ?: __('messages.realtime_someone');
            $roleId = null;
            $newValues = json_decode((string) $row->new_values, true) ?: [];

            $text = match ($item['type']) {
                'signup' => $this->signupText($row, $name),
                'schedule' => __('messages.realtime_activity_created_schedule', ['name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id)]),
                'events' => trans_choice('messages.realtime_activity_added_events', $item['count'], [
                    'name' => $name, 'count' => number_format($item['count']), 'schedule' => $this->roleName($roles, $roleId = $item['role_id']),
                ]),
                'order' => $this->orderText($sales->get($row->model_id), $roleId),
                'upgrade' => __('messages.realtime_activity_upgraded', [
                    'name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id),
                    'plan' => ucfirst((string) (json_decode((string) $row->new_values, true)['plan_type'] ?? 'pro')),
                ]),
                'cancel' => __('messages.realtime_activity_canceled', ['name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id)]),
                'trial' => __('messages.realtime_activity_trial', ['name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id)]),
                'gift_card' => $this->giftCardText($giftCards->get($row->model_id), $roles, $roleId),
                'schedule_deleted' => __(match ($row->action) {
                    AuditService::SCHEDULE_TAKEDOWN => 'messages.realtime_activity_schedule_not_theirs',
                    AuditService::ADMIN_SCHEDULE_DELETE => 'messages.realtime_activity_schedule_taken_down',
                    default => 'messages.realtime_activity_schedule_deleted',
                }, ['name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id)]),
                'account_deleted' => (int) ($newValues['schedules'] ?? 0) > 0
                    ? __('messages.realtime_activity_account_deleted_schedules', ['count' => number_format((int) $newValues['schedules'])])
                    : __('messages.realtime_activity_account_deleted'),
                'resume' => __('messages.realtime_activity_resumed', ['name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id)]),
                'plan_change' => __('messages.realtime_activity_switched', [
                    'name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id),
                    'plan' => ucfirst((string) ($newValues['plan_type'] ?? 'pro')),
                    'term' => ($newValues['plan_term'] ?? null) === 'yearly' ? __('messages.yearly') : __('messages.monthly'),
                ]),
                'claim' => __('messages.realtime_activity_claimed', ['name' => $name, 'schedule' => $this->roleName($roles, $roleId = $row->model_id)]),
                'boost' => $this->boostText($boosts->get($row->model_id), $events, $roles, $name, $roleId),
                'support' => match (true) {
                    (bool) $row->user_id => __('messages.realtime_activity_support_user', ['name' => $name]),
                    (bool) $row->support_install_id => __('messages.realtime_activity_support_install'),
                    default => __('messages.realtime_activity_support'),
                },
                default => '',
            };

            if ($item['type'] === 'signup' && $firstSchedules->has($row->user_id)) {
                $roleId = $firstSchedules->get($row->user_id)->id;
            }

            $url = match (true) {
                $item['type'] === 'support' => route('admin.support', ['c' => UrlUtils::encodeId($row->id)]),
                $roleId && $roles->has($roleId) || ($item['type'] === 'signup' && $roleId) => route('admin.schedules.edit', ['role' => UrlUtils::encodeId($roleId)]),
                default => null,
            };

            $ago = max(0, $nowTs - $item['at']->getTimestamp());
            $presence = $row->user_id ? ($onSite[$row->user_id] ?? null) : null;

            // What the item is about, on the guest portal: the event when it names one that has a
            // page there, otherwise the schedule the sentence names (a draft added to a schedule
            // opens the schedule).
            $event = match ($item['type']) {
                'events' => ($item['count'] ?? 1) === 1 ? $events->get($row->model_id) : null,
                'order' => $events->get($sales->get($row->model_id)?->event_id),
                'boost' => $events->get($boosts->get($row->model_id)?->event_id),
                default => null,
            };
            $schedule = match ($item['type']) {
                'signup' => $firstSchedules->get($row->user_id),
                'support', 'order', 'account_deleted' => null,
                default => $roleId ? $roles->get($roleId) : null,
            };
            $publicUrl = PublicPageUrl::event($event);
            $publicLabel = $event?->name;
            if ($publicUrl === null && ($publicUrl = PublicPageUrl::schedule($schedule)) !== null) {
                $publicLabel = $schedule->name;
            }

            return [
                'key' => $item['type'].':'.$row->id,
                'type' => $item['type'],
                'ago' => $ago,
                'text' => $text,
                'url' => $url,
                'public_url' => $publicUrl,
                'public_label' => $publicUrl ? $publicLabel : null,
                'recent' => $ago <= 1800,
                'person_id' => $presence ? 'u:'.UrlUtils::encodeId($row->user_id) : null,
                'on_site' => $presence ? ($presence['now'] ? 'now' : 'recent') : null,
            ] + $this->where($presence);
        })->values()->all();
    }

    /**
     * Which part of the site a person is in, for the note beside "On the site now". Only while they
     * are there: where someone was before they left says nothing about now.
     *
     * @return array{surface: ?string, surface_label: ?string}
     */
    private function where(?array $presence): array
    {
        $surface = $presence && $presence['now'] ? ($presence['surface'] ?? null) : null;

        return [
            'surface' => $surface,
            'surface_label' => $surface ? __('messages.realtime_surface_'.$surface) : null,
        ];
    }

    private function signupText(object $row, string $name): string
    {
        return match ($row->action) {
            AuditService::AUTH_GOOGLE_LOGIN => __('messages.realtime_activity_signed_up_with', ['name' => $name, 'provider' => 'Google']),
            AuditService::AUTH_FACEBOOK_LOGIN => __('messages.realtime_activity_signed_up_with', ['name' => $name, 'provider' => 'Facebook']),
            default => __('messages.realtime_activity_signed_up', ['name' => $name]),
        };
    }

    private function orderText(?Sale $sale, ?int &$roleId): string
    {
        if (! $sale) {
            return trans_choice('messages.realtime_activity_order_unknown', 1);
        }

        $roleId = $sale->event?->creator_role_id;
        $quantity = max(1, (int) $sale->quantity());
        $event = $sale->event?->name ?: __('messages.realtime_deleted_event');
        $amount = (float) $sale->payment_amount;

        if ($amount <= 0) {
            return trans_choice('messages.realtime_activity_order_free', $quantity, ['count' => $quantity, 'event' => $event]);
        }

        return trans_choice('messages.realtime_activity_order', $quantity, [
            'count' => $quantity,
            'event' => $event,
            'amount' => MoneyUtils::format($amount, $sale->event?->ticket_currency_code),
        ]);
    }

    private function giftCardText(?GiftCard $giftCard, Collection $roles, ?int &$roleId): string
    {
        $roleId = $giftCard?->role_id;

        return __('messages.realtime_activity_gift_card', [
            'schedule' => $this->roleName($roles, $roleId),
            'amount' => $giftCard ? MoneyUtils::format((float) $giftCard->amount, $giftCard->currency_code) : '',
        ]);
    }

    private function boostText(?BoostCampaign $boost, Collection $events, Collection $roles, string $name, ?int &$roleId): string
    {
        $roleId = $boost?->role_id;

        return __('messages.realtime_activity_boost', [
            'name' => $name,
            'event' => $events->get($boost?->event_id)?->name ?: $this->roleName($roles, $roleId),
            'amount' => $boost ? MoneyUtils::format((float) $boost->user_budget, $boost->currency_code) : '',
        ]);
    }

    private function roleName(Collection $roles, ?int $roleId): string
    {
        return ($roleId ? ($roles->get($roleId)?->name ?: ($this->deletedNames[$roleId] ?? null)) : null)
            ?: __('messages.realtime_deleted_schedule');
    }
}
