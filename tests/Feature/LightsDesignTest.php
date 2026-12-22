<?php

namespace Tests\Feature;

use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Services\GuestPages\GuestTheme;
use App\Services\GuestPages\LightsDesign;
use App\Services\GuestPages\PageDesign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Style > Page design: Bold (App\Services\GuestPages\LightsDesign) puts a schedule's name up in
 * lights with its flyers under it; Calm is the page as every schedule had it, and stays the
 * default for all of them. The homepage's sign-ups start in the one they were looking at.
 */
class LightsDesignTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const LIT = '/class="[^"]*\bgk-lights\b/';

    private function page(Role $role, string $query = ''): string
    {
        return $this->get('/'.$role->subdomain.$query)->assertOk()->getContent();
    }

    public function test_no_schedule_changes_until_its_owner_chooses(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $this->createEvent($role, ['name' => 'First Night', 'creator_role_id' => $role->id]);

        $this->assertDoesNotMatchRegularExpression(self::LIT, $this->page($role));

        // The link beside the setting shows it, and saves nothing.
        $this->assertMatchesRegularExpression(self::LIT, $this->page($role, '?design=lights'));
        $this->assertDoesNotMatchRegularExpression(self::LIT, $this->page($role, '?design=neon'));
        $this->get('/'.$role->subdomain.'?design[]=lights')->assertOk();
        $this->assertFalse(PageDesign::of($role->fresh())->key === 'lights');
    }

    public function test_the_schedule_form_saves_it_only_when_it_is_sent(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $form = fn () => $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $this->assertStringContainsString('name="page_design" value="classic" checked', $form());

        $save = fn (array $extra) => $this->actingAs($owner)->put(route('role.update', ['subdomain' => $role->subdomain]), [
            'name' => $role->name, 'email' => $role->email, 'timezone' => $role->timezone, 'language_code' => 'en', 'new_subdomain' => $role->subdomain,
        ] + $extra);

        $save(['page_design' => 'lights'])->assertRedirect();
        $this->assertTrue(PageDesign::of($role->fresh())->key === 'lights');
        $this->assertStringContainsString('name="page_design" value="lights" checked', $form());

        $save(['page_design' => 'neon'])->assertSessionHasErrors('page_design');
        $save([])->assertRedirect();
        $this->assertTrue(PageDesign::of($role->fresh())->key === 'lights');
    }

    /** Every coming event is a poster, a flyer or not, and a name reaches the page as text. */
    public function test_the_posters_are_the_coming_events(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Room <b>One</b>']);
        GuestPageSetting::store($role, ['page_design' => 'lights']);
        $this->assertStringContainsString(__('messages.lights_empty'), $this->page($role));

        $this->createEvent($role, ['name' => 'With <i>Flyer</i>', 'creator_role_id' => $role->id, 'flyer_image_url' => 'flyer_one.png', 'starts_at' => now()->addDays(2)]);
        $this->createEvent($role, ['name' => 'Without', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(3)]);
        $this->createEvent($role, ['name' => 'Long Gone', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(30)]);
        $html = $this->page($role);
        preg_match_all('/<a [^>]*class="gk-poster\b[^"]*".*?<\/a>/s', $html, $posters);

        $this->assertCount(2, $posters[0]);
        $this->assertStringContainsString('With &lt;i&gt;Flyer&lt;/i&gt;', $posters[0][0]);
        $this->assertStringContainsString('gk-poster-made', $posters[0][1], 'an event with no flyer is given a poster');
        $this->assertStringNotContainsString('<b>One</b>', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertDoesNotMatchRegularExpression('/class="gk-posters[^"]*is-whole-bill/', $html, 'the list is hidden, and what has been cannot be reached');
    }

    /** The list is left out only where the posters are every event there is, and "nothing on yet" is said only then. */
    public function test_the_list_follows_whenever_it_holds_more(): void
    {
        $extra = [
            'past' => ['starts_at' => now()->subDays(30)],
            'on now' => ['starts_at' => now()->subHours(3), 'duration' => 48],
            'password' => ['starts_at' => now()->addDays(4), 'event_password' => 'secret'],
            'cancelled' => ['starts_at' => now()->addDays(4), 'is_cancelled' => true],
            'weekly' => ['starts_at' => now()->addDays(90), 'days_of_week' => '0100000'],
        ];
        foreach ($extra as $what => $attrs) {
            $role = $this->createRole($this->createOwner(), 'venue');
            GuestPageSetting::store($role, ['page_design' => 'lights']);
            $this->createEvent($role, ['name' => 'Extra', 'creator_role_id' => $role->id] + $attrs);
            $this->assertStringNotContainsString(e(__('messages.lights_empty')), $this->page($role), $what);

            $this->createEvent($role, ['name' => 'Next', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(2)]);
            $html = $this->page($role);
            $this->assertStringContainsString('gk-poster-made', $html);
            $this->assertDoesNotMatchRegularExpression('/class="gk-posters[^"]*is-whole-bill/', $html, $what);
        }

        $role = $this->createRole($this->createOwner(), 'venue');
        GuestPageSetting::store($role, ['page_design' => 'lights']);
        $this->createEvent($role, ['name' => 'Only', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(2)]);
        $this->assertMatchesRegularExpression('/class="gk-posters[^"]*is-whole-bill/', $this->page($role));
    }

    /** The calendar somebody put in their own site, and the picture made of it, are not a sign. */
    /**
     * Posters above a list go with it when a visitor narrows it (schedule-calendar.js hides
     * #gp-next-event), so their own `display` must not win over `hidden`. Posters that ARE the list
     * have no such id, or an owner's CSS that hides the cards would leave a page with no events.
     */
    public function test_the_posters_go_when_the_list_is_narrowed(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        GuestPageSetting::store($role, ['page_design' => 'lights']);
        $this->createEvent($role, ['name' => 'First Night', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(2)]);
        $html = $this->page($role);
        $this->assertMatchesRegularExpression('/class="gk-posters[^"]*is-whole-bill/', $html);
        $this->assertStringNotContainsString('id="gp-next-event"', $html);

        $this->createEvent($role, ['name' => 'Long Gone', 'creator_role_id' => $role->id, 'starts_at' => now()->subDays(30)]);
        $html = $this->page($role);
        $this->assertMatchesRegularExpression('/class="gk-posters[^>]*id="gp-next-event"/', $html);
        $this->assertStringContainsString('.gk-posters[hidden] { display: none; }', $html);
    }

    /** The light is drawn over the header, so whatever is pressed there stands in front of it: the way back to a curator too. */
    public function test_the_way_back_stands_in_front_of_the_light(): void
    {
        $curator = $this->createRole($this->createOwner(), 'curator');
        $role = $this->createRole($this->createOwner(), 'venue');
        GuestPageSetting::store($role, ['page_design' => 'lights']);
        $this->createEvent($role, ['name' => 'First Night', 'creator_role_id' => $role->id, 'starts_at' => now()->addDays(2)])->roles()->attach($curator->id, ['is_accepted' => true]);
        $html = $this->page($role, '?from='.$curator->subdomain);

        $this->assertStringContainsString('class="gk-came-from"', $html);
        $this->assertMatchesRegularExpression('/:is\([^)]*\.gk-came-from,[^)]*\.gk-head-about\) \{ position: relative; z-index: 1; \}/', $html);
    }

    public function test_an_embed_and_the_graphic_stay_as_they_are(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        GuestPageSetting::store($role, ['page_design' => 'lights']);

        $this->assertDoesNotMatchRegularExpression(self::LIT, $this->page($role, '?embed=true'));
        $this->assertDoesNotMatchRegularExpression(self::LIT, $this->page($role, '?graphic=true'));
    }

    public function test_the_page_asks_no_more_with_more_posters(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        GuestPageSetting::store($role, ['page_design' => 'lights']);
        $add = function (int $from, int $to) use ($role) {
            foreach (range($from, $to) as $i) {
                $this->createEvent($role, ['name' => 'Night '.$i, 'creator_role_id' => $role->id, 'flyer_image_url' => "flyer_{$i}.png", 'starts_at' => now()->addDays($i)]);
            }
        };
        $add(1, 2);
        $this->page($role);

        $this->assertQueriesDoNotGrow(fn () => $this->page($role), fn () => $add(3, 6));

        // A curator's posters are each another schedule's, whose plan says whether it sells.
        $curator = $this->createCurator($this->createOwner());
        GuestPageSetting::store($curator, ['page_design' => 'lights']);
        $list = function (int $from, int $to) use ($curator) {
            foreach (range($from, $to) as $i) {
                $by = $this->createRole($this->createOwner(), 'venue');
                $event = $this->createEvent($by, ['name' => 'Show '.$i, 'creator_role_id' => $by->id, 'starts_at' => now()->addDays($i), 'tickets_enabled' => true]);
                $this->createTicket($event, ['price' => 20]);
                $event->roles()->attach($curator->id, ['is_accepted' => true]);
            }
        };
        $list(1, 2);
        $this->page($curator);

        $this->assertQueriesDoNotGrow(fn () => $this->page($curator), fn () => $list(3, 4));
    }

    /**
     * A schedule that never chose is the page it always was, and saving its form or making another
     * writes nothing about it, so both work before the column is there (an update not yet migrated).
     */
    public function test_nothing_changes_for_a_schedule_that_never_chose(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $this->assertDoesNotMatchRegularExpression(self::LIT, $this->page($role));

        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^(insert|update)\b.*page_design/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $this->actingAs($owner)->put(route('role.update', ['subdomain' => $role->subdomain]), [
            'name' => $role->name, 'email' => $role->email, 'timezone' => 'UTC', 'language_code' => 'en', 'address1' => '1 Test St', 'new_subdomain' => $role->subdomain, 'page_design' => 'classic',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $new = $this->submitNewScheduleForm('venue', ['name' => 'Second Room']);

        $this->assertSame([], $writes);
        $this->assertFalse(PageDesign::of($new)->key === 'lights');
        $this->assertSame('auto', $new->guestPageSetting->page_mode);
    }

    /** At night by itself; a light page style is the same design by day, and a dark one its own night. */
    public function test_a_light_page_style_is_the_design_by_day(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        foreach (['auto' => 'dark', 'espresso' => 'dark', 'sand' => 'light', LightsDesign::DAY => 'light'] as $style => $mode) {
            GuestPageSetting::store($role, ['page_design' => 'lights', 'page_mode' => $style]);
            $this->assertSame($mode, GuestTheme::pageMode($role->fresh()), $style);
            $html = $this->page($role);
            $this->assertMatchesRegularExpression(self::LIT, $html);
            $this->assertStringContainsString('var FORCE_MODE = "'.$mode.'";', $html);
            $this->assertStringContainsString('--gk-stage: '.($style === 'auto' ? PageDesign::paletteOf('lights') : GuestTheme::PALETTES[$style])[1].';', $html);
        }
    }

    /** The homepage's preview is light where the site is, and the schedule made from it is too. */
    public function test_a_first_schedule_is_light_when_the_preview_was(): void
    {
        $style = function (array $query) {
            auth()->logout();
            $this->flushSession();
            $this->get(route('sign_up', ['design' => 'lights', 'style' => LightsDesign::DAY]))->assertOk();
            $this->get(route('sign_up', $query))->assertOk();
            $kept = session('signup_schedule_style');
            $this->actingAs($this->createOwner())->withSession(['signup_schedule_style' => $kept, 'signup_schedule_design' => 'lights']);

            return $this->submitNewScheduleForm('venue')->guestPageSetting->page_mode;
        };

        $this->assertSame(LightsDesign::DAY, $style(['design' => 'classic', 'style' => LightsDesign::DAY]));
        $this->assertSame('auto', $style(['design' => 'lights']), 'the site was dark by then');
        $this->assertSame('auto', $style(['design' => 'lights', 'style' => 'neon']));
        $this->assertSame(LightsDesign::DAY, $style([]), 'a plain visit to sign-up forgets nothing');
    }

    /** The page somebody was looking at when they pressed the button is the page they start with. */
    public function test_a_first_schedule_starts_in_the_design_that_was_shown(): void
    {
        foreach (array_keys(PageDesign::choices()) as $design) {
            auth()->logout();
            $this->flushSession();
            $this->get(route('sign_up', ['design' => $design]))->assertOk();
            $this->assertSame($design, session('signup_schedule_design'));

            $this->actingAs($this->createOwner())->withSession(['signup_schedule_design' => $design]);
            $this->assertSame($design === 'lights', PageDesign::of($this->submitNewScheduleForm('venue', ['name' => 'Room '.$design]))->key === 'lights');
        }

        auth()->logout();
        $this->flushSession();
        $this->get(route('sign_up').'?design=neon')->assertOk();
        $this->assertNull(session('signup_schedule_design'));
        $this->get(route('sign_up').'?design[]=lights')->assertOk();
        $this->assertNull(session('signup_schedule_design'));

        // From anywhere else a schedule is what it always was.
        $this->actingAs($this->createOwner());
        $this->assertFalse(PageDesign::of($this->submitNewScheduleForm('venue'))->key === 'lights');
    }
}
