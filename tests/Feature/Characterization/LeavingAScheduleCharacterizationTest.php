<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Mail\UnsubscribeLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Leaving a schedule, by each door: unfollowing one from its page or several from the Following page
 * (App\Actions\Schedules\UnfollowSchedule), and stopping the mail to a schedule's own address from
 * the page, a signed link or a mail app's one click (StopScheduleMail).
 */
class LeavingAScheduleCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->user = $this->createOwner();
    }

    /** A page about somebody nobody runs, which the person follows. */
    private function placeholder(array $attrs = []): Role
    {
        $role = $this->createRole($this->createOwner(), 'talent', $attrs);
        $role->users()->detach();
        Role::whereKey($role->id)->update(['user_id' => null, 'email' => $attrs['email'] ?? null]);
        $role->users()->attach($this->user->id, ['level' => 'follower']);

        return $role->fresh();
    }

    private function unfollow(string $door, Role ...$roles): TestResponse
    {
        $this->actingAs($this->user->fresh());

        return $door === 'one'
            ? $this->post(route('role.unfollow', ['subdomain' => $roles[0]->subdomain]))
            : $this->post(route('following.bulk-unfollow'), ['subdomains' => json_encode(array_map(fn ($role) => $role->subdomain, $roles))]);
    }

    public static function unfollowDoors(): array
    {
        return ['its page' => ['one'], 'the Following page' => ['bulk']];
    }

    #[DataProvider('unfollowDoors')]
    public function test_a_follower_leaves_and_a_page_nobody_is_left_on_goes(string $door): void
    {
        $schedule = $this->createRole($this->createOwner(), 'venue');
        $schedule->users()->attach($this->user->id, ['level' => 'follower']);
        $alone = $this->placeholder();
        $withEmail = $this->placeholder(['email' => 'act@example.com']);
        $shared = $this->placeholder();
        $shared->users()->attach($this->createOwner()->id, ['level' => 'follower']);

        foreach ([[$schedule, false], [$alone, true], [$withEmail, false], [$shared, false]] as [$role, $goes]) {
            $this->unfollow($door, $role)->assertRedirect(route('following'))->assertSessionHas('message', $door === 'one'
                ? str_replace(':name', $role->name, __('messages.unfollowed_role'))
                : str_replace(':count', '1', __('messages.unfollowed_roles_count')));
            $this->assertFalse($this->user->fresh()->isConnected($role->subdomain));
            $this->assertSame($goes, (bool) $role->fresh()->is_deleted);
        }
    }

    #[DataProvider('unfollowDoors')]
    public function test_whoever_is_on_the_team_stays_on_it(string $door): void
    {
        foreach (['owner', 'admin', 'viewer'] as $level) {
            $role = $this->createRole($this->createOwner(), 'venue');
            $role->users()->attach($this->user->id, ['level' => $level]);

            $this->unfollow($door, $role)->assertRedirect(route('following'));

            $this->assertSame($level, $role->users()->whereKey($this->user->id)->first()->pivot->level);
            $this->assertFalse((bool) $role->fresh()->is_deleted);
        }
    }

    public function test_several_are_counted_and_a_list_that_is_none_does_nothing(): void
    {
        $roles = [$this->placeholder(), $this->placeholder(['email' => 'act@example.com']), $this->createRole($this->createOwner(), 'venue')];

        $this->unfollow('bulk', ...$roles)->assertSessionHas('message', str_replace(':count', '2', __('messages.unfollowed_roles_count')));

        // Until 2026-12-29 each of these was a 500.
        foreach (['null', 'not json', '"venue"', '[["venue"], null, 5]'] as $sent) {
            $this->actingAs($this->user->fresh())->post(route('following.bulk-unfollow'), ['subdomains' => $sent])
                ->assertRedirect(route('following'))->assertSessionHas('message', str_replace(':count', '0', __('messages.unfollowed_roles_count')));
        }
    }

    public static function mailDoors(): array
    {
        return ['the page' => ['page'], 'a signed link' => ['link'], 'one click in a mail app' => ['one_click']];
    }

    private function stopMail(string $door, string $email, ?string $signature = null): TestResponse
    {
        $encoded = base64_encode($email);
        $signed = ['email' => $encoded, 'sig' => $signature ?? UnsubscribeLinks::signEmail($encoded)];

        return match ($door) {
            'page' => $this->post(route('role.unsubscribe'), ['email' => $email]),
            'link' => $this->post(route('role.unsubscribe'), $signed),
            'one_click' => $this->post(route('role.unsubscribe.one_click', $signed)),
        };
    }

    /** Until 2026-12-29 it was a save of the whole schedule, which told the sitemap its page had changed. */
    #[DataProvider('mailDoors')]
    public function test_mail_to_a_schedules_address_stops_and_nothing_else_about_it_changes(string $door): void
    {
        $roles = [$this->createRole($this->user, 'venue', ['email' => 'hall@example.com']), $this->createRole($this->user, 'curator', ['email' => 'hall@example.com'])];
        $other = $this->createRole($this->user, 'venue', ['email' => 'other@example.com']);
        Role::query()->toBase()->update(['is_subscribed' => true, 'updated_at' => '2026-01-01 00:00:00']);

        $response = $this->stopMail($door, 'hall@example.com');

        $door === 'one_click' ? $response->assertNoContent() : $response->assertRedirect(route('role.show_unsubscribe'))->assertSessionHas('role_unsubscribed', true);
        foreach ($roles as $role) {
            $this->assertSame([false, '2026-01-01 00:00:00'], [(bool) $role->fresh()->is_subscribed, $role->fresh()->updated_at->toDateTimeString()]);
        }
        $this->assertTrue((bool) $other->fresh()->is_subscribed);
    }

    /** Until 2026-12-29 the link's refusal was flashed under a key its page never prints, and an array was a 500. */
    public function test_a_link_that_is_not_ours_stops_nothing_and_says_so(): void
    {
        $role = $this->createRole($this->user, 'venue', ['email' => 'hall@example.com']);
        Role::query()->toBase()->update(['is_subscribed' => true]);

        $this->stopMail('link', 'hall@example.com', 'forged')->assertRedirect()->assertSessionHasErrors(['email' => __('messages.invalid_unsubscribe_link')]);
        $this->post(route('role.unsubscribe'), ['email' => ['x'], 'sig' => ['y']])->assertRedirect()->assertSessionHasErrors('email');
        $this->stopMail('one_click', 'hall@example.com', 'forged')->assertNoContent();

        $this->assertTrue((bool) $role->fresh()->is_subscribed);
    }
}
