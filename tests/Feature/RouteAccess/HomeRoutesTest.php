<?php

namespace Tests\Feature\RouteAccess;

use App\Models\CarpoolOffer;
use App\Models\DismissedNextStep;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\Realtime\RealtimeTracker;
use App\Support\SiteDefaults;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\RouteAccess\World;

/** What an account opens first: its dashboard, its figures, its tickets, and making a schedule. */
class HomeRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'install@people.dev', 'queue.default' => 'database', 'services.google.backend' => 'test-key']);
    }

    protected function furnish(World $world): void
    {
        $world->offer = CarpoolOffer::create([
            'event_id' => $world->event->id, 'user_id' => $world->owner->id, 'role_id' => $world->role->id, 'event_date' => substr((string) $world->event->starts_at, 0, 10),
            'direction' => 'to_event', 'city' => $world->secret('ride'), 'total_spots' => 3, 'status' => 'active',
        ]);
        $talk = SupportConversation::create(['user_id' => $world->owner->id, 'status' => 'open', 'last_message_at' => now()]);
        $talk->messages()->create(['user_id' => $world->owner->id, 'body' => $world->secret('question'), 'is_from_admin' => false]);
        $talk->messages()->create(['body' => $world->secret('answer'), 'is_from_admin' => true]);
        DB::table('sales')->where('id', $world->sale->id)->update(['user_id' => $world->owner->id]);
    }

    public static function asks(): array
    {
        // A page of one's own things: whoever has none of these schedules opens it and finds none of them.
        $runs = ['mine' => true, 'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'closed', 'rival']];
        $runsOrMade = ['not' => ['guest', 'stranger', 'follower', 'viewer', 'rival']] + $runs; // and what one made oneself
        $edits = ['not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'rival']];
        $own = ['mine' => true, 'may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'admin', 'removed', 'rival']];
        $live = function (): void {
            Setting::set('realtime_enabled', '1');
            Setting::set('realtime_owner_view', '1');
            // Somebody is reading the first organizer's page.
            $seen = array_fill_keys(['started_at', 'last_seen_at', 'engaged_at'], RealtimeTracker::ts(now()));
            DB::table('realtime_hits')->insert($seen + ['hit_key' => str_repeat('a', 32), 'visitor_key' => str_repeat('b', 16), 'consented' => true, 'owner_visible' => true, 'surface' => 'gp', 'path' => '/aldervenue', 'role_id' => DB::table('roles')->where('subdomain', 'aldervenue')->value('id'), 'hb' => 60]);
        };
        $me = fn (array $with = [], array $more = []) => fn () => ['with' => $with] + $more;
        $step = fn (World $its) => ['schedule' => $its->hash('role'), 'type' => 'next_step_social'];
        $say = ['elements' => ['short_description'], 'name' => 'Hall', 'type' => 'venue'];
        $look = ['elements' => ['accent_color'], 'name' => 'Hall', 'type' => 'venue'];
        // The new schedule's AI costs the install money: on hosted it is the operator's to try.
        $ai = fn (array $ask) => fn () => ['on' => 'selfhost', 'json' => true] + $ask;
        $agent = fn () => ['json' => true, 'gives' => 'presence', 'on' => 'hosted'];

        return [
            'GET /dashboard' => fn () => ['gives' => 'buyer-of-alder'] + $runs,
            'GET /dashboard/api/calendar-events' => fn () => ['with' => ['month' => now()->addDays(7)->month, 'year' => now()->addDays(7)->year], 'gives' => 'Alder night'] + $runsOrMade,
            'GET /getting-started' => $me([], ['gives' => 'name="type"']),
            'POST /dashboard/config' => $me(['panels' => [['id' => 'views', 'visible' => true]]], ['json' => true]),
            'POST /dashboard/suggestions' => $me(['on' => 1], ['first' => fn () => DB::table('users')->update(['suggestions_off_at' => now()])]),
            'POST /dashboard/setup-guide' => fn (World $at, World $its) => ['with' => ['action' => 'dismiss'], 'first' => fn () => DB::table('users')->where('id', $its->owner->id)->update(['setup_guide' => json_encode(['role_id' => $its->role->id])]), 'may' => ['owner'], 'not' => ['guest']],
            'POST /dashboard/next-steps/dismiss' => fn (World $at, World $its) => ['with' => $step($its), 'json' => true] + $edits,
            'POST /dashboard/next-steps/dismiss-all' => fn (World $at, World $its) => ['json' => true, 'ignores' => true, 'mine' => true, 'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger', 'rival']],
            'POST /dashboard/next-steps/restore' => fn (World $at, World $its) => ['with' => ['rows' => [$step($its)]], 'json' => true, 'first' => fn () => DismissedNextStep::create(['user_id' => $its->owner->id, 'role_id' => $its->role->id, 'step_type' => 'next_step_social'])] + $own,
            'POST /dashboard/federation/list' => fn (World $at, World $its) => ['on' => 'selfhost', 'with' => ['schedules' => [$its->hash('role')]], 'first' => fn () => Setting::set('federation_enabled', '1')],
            'POST /dashboard/federation/list/dismiss' => fn (World $at, World $its) => ['with' => ['schedules' => [$its->hash('role')]]] + $edits,
            'POST /dashboard/federation-prompt/dismiss' => $me(),
            'POST /dashboard/federation-prompt/later' => fn () => ['on' => 'selfhost', 'first' => fn () => User::query()->update(['created_at' => now()->subMonths(3)])],
            'POST /dashboard/home-schedule-prompt/dismiss' => fn (World $at) => ['on' => 'selfhost', 'first' => fn () => Role::where('id', '!=', $at->role->id)->update(['is_deleted' => true])],
            'POST /dashboard/site-address/check' => fn () => ['on' => 'selfhost', 'json' => true, 'with' => ['error' => 'timeout'], 'session' => [SiteDefaults::NONCE => str_repeat('a', 32)], 'first' => fn () => config(['app.configured_url' => 'https://eventschedule.test/public'])],
            'POST /dashboard/site-address/dismiss' => $me(),
            'POST /dashboard/your-site' => $me(['do' => 'hide'], ['on' => 'selfhost']),

            'GET /analytics' => fn (World $at, World $its) => ['with' => ['tab' => 'revenue', 'role_id' => $its->hash('role')], 'gives' => 'Alder venue', 'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'rival']],
            'GET /analytics/realtime/data' => fn (World $at, World $its) => ['with' => ['schedule' => $its->hash('role')], 'json' => true, 'first' => $live, 'gives' => '"state":"ok"'],
            'GET /analytics/realtime/activity' => fn (World $at, World $its) => ['with' => ['schedule' => $its->hash('role')], 'json' => true, 'first' => $live, 'gives' => 'Alder night'],
            'GET /analytics/realtime/summary' => fn (World $at, World $its) => ['json' => true, 'first' => $live, 'gives' => '"'.$its->hash('role').'":'] + $runs,

            'GET /event' => fn (World $at) => ['first' => fn () => DB::table('users')->update(['default_role_id' => $at->role->id]), 'gives' => 'aldervenue/add-event', 'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'closed', 'rival']],
            'GET /new/{type}' => fn () => ['to' => ['type' => 'venue'], 'gives' => 'name="timezone"'],
            'POST /store' => $me(['name' => 'Mine', 'type' => 'talent', 'email' => 'mine@people.dev', 'timezone' => 'UTC']),
            'POST /validate_address' => $me(['address1' => '1 Main St', 'city' => 'Porto', 'country_code' => 'pt'], ['json' => true, 'http' => ['maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => [['formatted_address' => 'R. Main 1, Porto', 'place_id' => 'p', 'geometry' => ['location' => ['lat' => 41.1, 'lng' => -8.6]], 'address_components' => []]]])]]),
            'GET /search-subdomains' => $me(['q' => 'birch'], ['json' => true, 'gives' => 'birchvenue']),
            'GET /search-events/{subdomain}' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => ['q' => 'night'], 'json' => true, 'gives' => 'Alder night', 'may' => ['stranger'], 'not' => ['guest']],
            'GET /tickets' => fn () => ['gives' => 'Alder night'] + $own,
            'GET /my-carpools' => fn () => ['gives' => 'ride-of-alder'] + $own,

            'POST /generate-style' => $ai(['with' => $look, 'ai' => ['accent_color' => '#112233'], 'gives' => '#112233']),
            'POST /get-style-prompt' => $ai(['with' => $look, 'gives' => 'prompt']),
            'POST /generate-style-image' => $ai(['with' => $look + ['image_type' => 'profile_image', 'accent_color' => '#112233'], 'gives' => 'request_id']),
            'GET /generate-style-image/{requestId}' => fn () => ['to' => ['requestId' => 'one'], 'first' => fn () => Cache::put('ai_style_image_one', ['status' => 'processing']), 'gives' => 'processing'],
            'POST /generate-schedule-details' => $ai(['with' => $say, 'ai' => ['short_description' => 'Loud'], 'gives' => 'Loud']),
            'POST /get-schedule-details-prompt' => $ai(['with' => $say, 'gives' => 'prompt']),

            'GET /support-chat/status' => fn () => ['on' => 'hosted', 'json' => true, 'gives' => 'unread_count'],
            'GET /support-chat/messages' => fn () => ['on' => 'hosted', 'json' => true, 'gives' => 'answer-of-alder'] + $own,
            'POST /support-chat/messages' => $me(['body' => 'Hello'], ['on' => 'hosted', 'json' => true]),
            'POST /support-chat/mark-read' => fn () => ['on' => 'hosted', 'json' => true] + ['not' => ['guest']] + $own,
            'POST /support-chat/presence/ping' => $agent,
            'POST /support-chat/presence/confirm' => $agent,
            'POST /support-chat/presence/online' => $agent,
            'POST /support-chat/presence/offline' => $agent,
        ];
    }
}
