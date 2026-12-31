<?php

namespace Tests\Feature\RouteAccess;

use App\Models\CarpoolOffer;
use App\Models\EventPoll;
use App\Models\EventTemplate;
use App\Services\Events\FlyerHandoff;
use App\Services\Events\ToolHandoff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Tests\Support\RouteAccess\World;

/** What somebody with an account does on another's page: a shared ride, a vote, a follow, a claim; and signing in. */
class PeopleRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config(['services.facebook.client_id' => 'fb', 'services.facebook.client_secret' => 'fb', 'services.google.client_id' => 'google']);
    }

    protected function furnish(World $world): void
    {
        DB::table('roles')->whereIn('id', [$world->role->id, $world->curator->id])->update(['carpool_enabled' => true, 'accept_requests' => false]);
        DB::table('users')->update(['carpool_agreed_at' => now()]);
        $world->past = $this->createEvent($world->role, ['name' => 'Last week', 'creator_role_id' => $world->role->id, 'starts_at' => now()->subWeek()->format('Y-m-d H:i:s')]);
        $world->ride = $this->ride($world, $world->event->id, 'pending');
        $world->ridden = $this->ride($world, $world->past->id, 'approved');
        $world->asked = $world->ride->requests()->first();
        $world->poll = EventPoll::create(['event_id' => $world->event->id, 'question' => 'Which song?', 'options' => ['One', 'Two'], 'is_active' => true, 'allow_user_options' => true]);
        $world->template = EventTemplate::create(['role_id' => $world->role->id, 'user_id' => $world->owner->id, 'name' => 'Usual', 'template_data' => ['event' => ['name' => $world->secret('template')]]]);

        // Made for somebody, with their address on it, and nobody's yet.
        $world->waiting = $this->createRole($world->owner, 'talent', ['subdomain' => "waiting{$world->name}", 'name' => 'Waiting']);
        DB::table('role_user')->where('role_id', $world->waiting->id)->delete();
        DB::table('roles')->where('id', $world->waiting->id)->update(['user_id' => null, 'email' => $world->follower->email, 'email_verified_at' => null]);

        foreach ([$world->owner, $world->admin] as $who) {
            $read = $this->createEvent($world->role, ['name' => 'Read in', 'user_id' => $who->id, 'creator_role_id' => $world->role->id]);
            DB::table('events')->where('id', $read->id)->update(['import_batch' => 'abcdef012345']);
        }
    }

    private function ride(World $world, int $eventId, string $asked): CarpoolOffer
    {
        $ride = CarpoolOffer::create(['event_id' => $eventId, 'user_id' => $world->owner->id, 'role_id' => $world->role->id, 'direction' => 'to_event', 'city' => 'Porto', 'total_spots' => 3, 'status' => 'active']);
        $ride->requests()->create(['user_id' => $world->follower->id, 'status' => $asked]);

        return $ride;
    }

    public static function asks(): array
    {
        $on = fn (string $event, array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash($event)]] + $more;
        $ride = fn (string $which, array $more = []) => fn (World $at, World $its) => [
            'to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash($which === 'ride' ? 'event' : 'past'), 'offer_hash' => $its->hash($which), 'request_hash' => $its->hash('asked')],
        ] + $more;
        $driver = ['may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'admin', 'removed', 'rival']];
        $riders = ['may' => ['owner'], 'not' => ['guest', 'stranger', 'viewer', 'admin', 'removed', 'rival']];
        $poll = fn (array $with) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash('event'), 'poll_hash' => $its->hash('poll')], 'with' => $with, 'json' => true];
        $waiting = fn (array $more) => fn (World $at, World $its) => ['to' => ['subdomain' => $its->waiting->subdomain]] + $more;
        $leads = fn (string $where, array $more = []) => fn () => ['gives' => $where] + $more;
        $signedLink = function (World $its): array {
            parse_str((string) parse_url(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $its->owner->id, 'hash' => sha1($its->owner->email)], false), PHP_URL_QUERY), $query);

            return $query;
        };

        return [
            'POST /{subdomain}/carpool/{event_hash}/agree' => $on('event', ['with' => ['agree' => 1], 'first' => fn () => DB::table('users')->update(['carpool_agreed_at' => null])]),
            'POST /{subdomain}/carpool/{event_hash}/offer' => $on('event', ['with' => ['direction' => 'to_event', 'city' => 'Braga', 'total_spots' => 2]]),
            'POST /{subdomain}/carpool/{event_hash}/offer/{offer_hash}/request' => $ride('ride'),
            'POST /{subdomain}/carpool/{event_hash}/offer/{offer_hash}/cancel' => $ride('ride', $driver),
            'POST /{subdomain}/carpool/{event_hash}/offer/{offer_hash}/spots' => $ride('ride', ['with' => ['total_spots' => 5]] + $driver),
            'POST /{subdomain}/carpool/{event_hash}/offer/{offer_hash}/approve/{request_hash}' => $ride('ride', $driver),
            'POST /{subdomain}/carpool/{event_hash}/offer/{offer_hash}/decline/{request_hash}' => $ride('ride', $driver),
            'POST /{subdomain}/carpool/{event_hash}/request/{request_hash}/cancel' => $ride('ride', ['may' => ['follower'], 'not' => ['guest', 'stranger', 'viewer', 'admin', 'owner', 'removed', 'rival']]),
            'POST /{subdomain}/carpool/{event_hash}/offer/{offer_hash}/review' => fn (World $at, World $its) => $ride('ridden', ['with' => ['rating' => 5, 'reviewed_user_id' => $its->hash('follower')]] + $riders)($at, $its),
            'POST /{subdomain}/carpool/{event_hash}/offer/{offer_hash}/report/{user_hash}' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash('past'), 'offer_hash' => $its->hash('ridden'), 'user_hash' => $its->hash('follower')], 'with' => ['reason' => 'Late'],
            ] + $riders,

            'POST /{subdomain}/vote-poll/{event_hash}/{poll_hash}' => $poll(['option_index' => 1]),
            'POST /{subdomain}/suggest-poll-option/{event_hash}/{poll_hash}' => $poll(['label' => 'Three']),
            'POST /{subdomain}/follow' => fn (World $at) => ['to' => ['subdomain' => $at->sub()]],
            'POST /{subdomain}/claim' => $waiting(['may' => ['follower'], 'not' => ['guest', 'stranger', 'viewer', 'removed', 'rival', 'admin']]),
            'POST /{subdomain}/not-me' => $waiting(['may' => ['follower'], 'not' => ['guest', 'stranger', 'viewer', 'removed', 'rival', 'admin']]),
            'POST /{subdomain}/curate-event/{hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain, 'hash' => $its->hash('event')], 'ignores' => true],

            'GET /{subdomain}/templates/{hash}/apply' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('template')], 'gives' => 'add-event'],
            'POST /{subdomain}/import/undo' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'session' => ['import_last.'.$at->role->id => ['batch' => 'abcdef012345', 'finished_at' => now()->getTimestamp()]]],
            'GET /search-roles' => fn () => ['with' => ['type' => 'venue', 'search' => 'venue-of-birch@people.dev'], 'json' => true, 'gives' => 'Birch venue'],
            'GET /realtime' => $leads('tab=realtime'),
            'GET /api/documentation' => $leads('/docs/developer/api'),

            'GET /flyer-maker/image/{token}' => function () {
                Storage::put($path = FlyerHandoff::DIR.'/9999999999-'.str_repeat('a', 40).'.jpg', 'a picture');

                return ['to' => ['token' => $token = str_repeat('a', 40)], 'first' => fn () => ToolHandoff::put('flyer', ['title' => 'Jazz', 'image' => $path], $token), 'gives' => 'a picture'];
            },

            // Signing in, and proving who one is.
            'POST /logout' => fn () => ['gives' => 'eventschedule.test'] + ['may' => ['stranger'], 'not' => []],
            'POST /confirm-password' => fn () => ['with' => ['password' => 'password'], 'gives' => '/dashboard'],
            'GET /verify-email' => fn () => ['first' => fn () => DB::table('users')->update(['email_verified_at' => null]), 'gives' => 'verification'],
            'GET /verify-email/{id}/{hash}' => fn (World $at, World $its) => [
                'to' => ['id' => $its->owner->id, 'hash' => sha1($its->owner->email)], 'with' => $signedLink($its), 'first' => fn () => DB::table('users')->update(['email_verified_at' => null]),
            ] + $driver,
            'GET /auth/google/connect' => $leads('provider.test', ['first' => fn () => self::social()]),
            'GET /auth/facebook/connect' => $leads('provider.test', ['first' => fn () => self::social()]),
            'GET /auth/google/set-password' => $leads('provider.test', ['first' => fn () => self::social()]),
            'GET /auth/facebook/set-password' => $leads('provider.test', ['first' => fn () => self::social()]),
            'GET /auth/google/connect/callback' => fn () => ['first' => fn () => self::social()],
            'GET /auth/facebook/connect/callback' => fn () => ['first' => fn () => self::social()],
            'GET /auth/google/set-password/callback' => fn () => ['first' => fn () => self::social('google_oauth_id'), 'gives' => '#section-password'],
            'GET /auth/facebook/set-password/callback' => fn () => ['first' => fn () => self::social('facebook_id'), 'gives' => '#section-password'],
        ];
    }

    /** The provider says who it is; with a column, the account is already joined to them. */
    private static function social(?string $column = null): void
    {
        if ($column) {
            DB::table('users')->where('name', 'stranger-of-nobody')->update([$column => 'them-1']);
        }

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('scopes', 'redirectUrl')->andReturnSelf();
        $provider->shouldReceive('redirect')->andReturn(redirect('https://provider.test/ask'));
        $provider->shouldReceive('user')->andReturn((new SocialUser)->map(['id' => 'them-1', 'name' => 'Them', 'email' => 'them@people.dev']));
        Socialite::shouldReceive('driver')->andReturn($provider);
    }
}
