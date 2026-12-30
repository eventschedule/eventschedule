<?php

namespace Tests\Feature\RouteAccess;

use App\Models\Role;
use App\Models\RoleTransfer;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteAccess\World;

/** Who may use the routes about a schedule's people: its team, its owner, its followers, and which schedule is which. */
class TeamRoutesTest extends RouteAccessTestCase
{
    protected function furnish(World $world): void
    {
        $world->invited = User::factory()->create(['name' => "invited-of-{$world->name}", 'email' => "invited-of-{$world->name}@people.dev", 'password' => null]);
        $this->followRole($world->invited, $world->role, 'viewer');
        // The offer waits for the follower, who is the one person it is for.
        $world->transfer = RoleTransfer::create(['role_id' => $world->role->id, 'from_user_id' => $world->owner->id, 'to_email' => $world->follower->email, 'status' => 'pending', 'keep_previous_owner' => true]);

        // The same hall and the same act twice, by hand, which nobody runs: what merging is for.
        foreach (['hall' => 'venue', 'hallAgain' => 'venue', 'act' => 'talent', 'actAgain' => 'talent'] as $as => $type) {
            $world->{$as} = $this->nobodys($world, $as, $type);
        }
        foreach (['hall', 'hallAgain'] as $hall) {
            $event = $this->createEvent($world->curator, ['name' => "At the {$hall}", 'creator_role_id' => $world->curator->id]);
            $event->roles()->attach($world->{$hall}->id, ['is_accepted' => true]);
        }
    }

    /** A schedule made by naming it on an event: no owner, and the people who named it follow it. */
    private function nobodys(World $world, string $as, string $type): Role
    {
        $role = $this->createRole($world->owner, $type, ['subdomain' => strtolower($as).$world->name, 'name' => ucfirst($type).' '.$world->name, 'country_code' => 'il']);
        DB::table('role_user')->where('role_id', $role->id)->delete();
        DB::table('roles')->where('id', $role->id)->update(['user_id' => null, 'email' => null, 'email_verified_at' => null]);
        $this->followRole($world->owner, $role);
        $this->followRole($world->admin, $role);

        return $role->fresh();
    }

    public static function asks(): array
    {
        $at = fn (array $more = []) => fn (World $at) => ['to' => ['subdomain' => $at->sub()]] + $more;
        $person = fn (string $who, array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => UrlUtils::encodeId($its->{$who}->id)]] + $more;
        $offer = fn (World $at, World $its) => [
            'to' => ['token' => $its->transfer->token],
            // Whoever it was made to, and nobody else: not even the one who made it.
            'may' => ['follower'],
            'not' => ['guest', 'stranger', 'viewer', 'removed', 'admin', 'owner', 'rival'],
        ];
        $noOffer = fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => ['email' => 'heir@people.dev', 'email_confirmation' => 'heir@people.dev']];
        // The curator's own page, and one's own list of schedules: the same two halls.
        $halls = fn (World $its) => ['target_id' => $its->hash('hall'), 'source_ids' => [$its->hash('hallAgain')]];
        $acts = fn (World $its) => ['target_id' => $its->hash('act'), 'source_ids' => [$its->hash('actAgain')]];
        $curators = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain], 'with' => $halls($its)] + $more;
        $mine = fn (\Closure $which, array $more = []) => fn (World $at, World $its) => ['with' => $which($its), 'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger', 'follower', 'rival']] + $more;
        // Nobody runs either hall, so whoever put them there may fold one into the other, whatever the plan.
        $nobodys = ['not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'rival']];
        $pair = fn (string $one) => fn (World $its) => ['venue_ids' => [$its->hash($one), $its->hash($one.'Again')]];

        return [
            'GET /{subdomain}/team/add-member' => $at(['gives' => 'email']),
            'POST /{subdomain}/team/add-member' => $at(['with' => ['name' => 'New', 'email' => 'new@people.dev', 'level' => 'viewer']]),
            'POST /{subdomain}/resend-invite/{hash}' => $person('invited'),
            'DELETE /{subdomain}/team/remove-member/{hash}' => $person('invited'),
            'PATCH /{subdomain}/team/update-member-level/{hash}' => $person('invited', ['with' => ['level' => 'admin']]),

            'GET /{subdomain}/team/transfer' => $at(['gives' => 'follower-of-']),
            'POST /{subdomain}/team/transfer' => $noOffer,
            'POST /{subdomain}/team/transfer/cancel' => $at(),
            'POST /{subdomain}/team/transfer/resend' => $at(),
            'POST /schedule-transfer/{token}/accept' => $offer,
            'POST /schedule-transfer/{token}/decline' => $offer,

            'GET /following' => fn () => ['may' => ['stranger', 'owner', 'follower'], 'gives' => 'ollow'],
            'POST /{subdomain}/unfollow' => $at(['may' => ['follower'], 'not' => ['guest']]),
            'POST /following/bulk-unfollow' => fn (World $at, World $its) => ['with' => ['subdomains' => json_encode([$its->sub()])], 'may' => ['follower'], 'not' => ['guest']],
            'GET /{subdomain}/followers/qr-code' => $at(['gives' => 'PNG']),

            'POST /{subdomain}/merge' => fn (World $at, World $its) => ['to' => ['subdomain' => $its->hall->subdomain], 'with' => ['target_subdomain' => $its->hallAgain->subdomain]] + $nobodys,
            'GET /{subdomain}/merge-preview' => fn (World $at, World $its) => ['to' => ['subdomain' => $its->hall->subdomain], 'with' => ['target_subdomain' => $its->hallAgain->subdomain], 'gives' => 'event_count'] + $nobodys,
            'GET /{subdomain}/merge-venues' => fn (World $at) => ['to' => ['subdomain' => $at->curator->subdomain], 'gives' => 'enue'],
            'GET /{subdomain}/merge-venues/preview' => $curators(['gives' => 'total_events']),
            'POST /{subdomain}/merge-venues' => $curators(),
            'POST /{subdomain}/merge-venues/dismiss' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->curator->subdomain], 'with' => $pair('hall')($its)],
            'GET /following/merge-venues' => fn () => ['gives' => 'enue'],
            'GET /following/merge-venues/preview' => $mine($halls, ['gives' => 'total_events']),
            'POST /following/merge-venues' => $mine($halls),
            'POST /following/merge-venues/dismiss' => $mine($pair('hall')),
            'GET /following/merge-participants' => fn () => ['gives' => 'articipant'],
            'GET /following/merge-participants/preview' => $mine($acts, ['gives' => 'total_events']),
            'POST /following/merge-participants' => $mine($acts),
            'POST /following/merge-participants/dismiss' => $mine($pair('act')),
        ];
    }
}
