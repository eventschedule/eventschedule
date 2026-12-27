<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Schedules\ScheduleAccess;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ReportsGuestViews;
use Tests\TestCase;

/**
 * The public page for a schedule the app created while somebody entered an event, and the two
 * answers it offers the person it describes.
 */
class UnclaimedSchedulePageTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;
    use ReportsGuestViews;

    private function placeholder(array $attrs = []): Role
    {
        $role = new Role;
        $role->subdomain = $attrs['subdomain'] ?? 'act'.strtolower(Str::random(10));
        $role->type = $attrs['type'] ?? 'talent';
        $role->name = $attrs['name'] ?? 'The Wandering Few';
        $role->timezone = 'America/New_York';
        $role->plan_type = 'free';

        foreach ($attrs as $key => $value) {
            $role->{$key} = $value;
        }

        $role->save();

        return $role->fresh();
    }

    private function listedOn(Role $placeholder, string $curatorName = 'Ba-Be Bar'): array
    {
        $organizer = $this->createOwner();
        $curator = $this->createRole($organizer, 'venue', ['name' => $curatorName]);
        $event = $this->createEvent($curator, ['name' => 'Double Bill', 'creator_role_id' => $curator->id]);
        $event->roles()->attach($placeholder->id, ['is_accepted' => true]);

        return [$organizer, $curator, $event->fresh()];
    }

    private function url(Role $role): string
    {
        return route('role.view_guest', ['subdomain' => $role->subdomain]);
    }

    public function test_the_page_renders_and_says_where_it_came_from(): void
    {
        $placeholder = $this->placeholder(['name' => 'The Wandering Few']);
        [, $curator, $event] = $this->listedOn($placeholder);

        $response = $this->get($this->url($placeholder));

        $response->assertOk()
            ->assertSee('The Wandering Few')
            ->assertSee($curator->name)
            ->assertSee($event->name)
            ->assertSee(__('messages.claim_strip_not_me'));
    }

    public function test_a_page_whose_dates_have_all_passed_still_names_its_creator(): void
    {
        // The strip's first line is the whole point of the page, and the creator is derived from
        // the events on it. When they have all been and gone the upcoming query is empty and a
        // second lookup answers instead - a branch nothing else reaches, and a common one: an act
        // listed once, months ago.
        $placeholder = $this->placeholder(['name' => 'Second On']);
        $organizer = $this->createOwner();
        $curator = $this->createRole($organizer, 'venue', ['name' => 'Ba-Be Bar']);
        $past = $this->createEvent($curator, [
            'name' => 'Last Winter',
            'creator_role_id' => $curator->id,
            'starts_at' => now()->subMonths(4)->setTime(20, 0)->format('Y-m-d H:i:s'),
        ]);
        $past->roles()->attach($placeholder->id, ['is_accepted' => true]);

        $this->get($this->url($placeholder))
            ->assertOk()
            ->assertSee(__('messages.claim_strip_title', ['schedule' => 'Ba-Be Bar']))
            ->assertDontSee(__('messages.claim_strip_title_generic'))
            ->assertSee(__('messages.claim_strip_no_events'));
    }

    /**
     * The second lookup took the earliest event of ANY kind, so the strip named whoever was behind
     * a draft or a password event: a schedule, and an event, the visitor could not see. It now reads
     * the same events the page's list does. Listed first, the two hidden ones would win on date.
     */
    public function test_the_creator_it_names_is_behind_an_event_a_guest_could_see(): void
    {
        $placeholder = $this->placeholder(['name' => 'Second On']);

        $this->listedBy($placeholder, 'Draft Promoter', ['is_draft' => true], 6);
        $this->listedBy($placeholder, 'Locked Promoter', ['event_password' => 'hunter2'], 5);
        $this->listedBy($placeholder, 'Public Promoter', [], 4);

        $this->get($this->url($placeholder))
            ->assertOk()
            ->assertSee(__('messages.claim_strip_title', ['schedule' => 'Public Promoter']))
            ->assertDontSee('Draft Promoter')
            ->assertDontSee('Locked Promoter');
    }

    /**
     * Naming a deleted schedule, or an unpublished one, on a public page told the visitor it was
     * there, the thing their own addresses now refuse to say. The strip moves on to a creator a
     * guest could see, and with none left it names nobody.
     */
    public function test_it_names_only_a_creator_a_guest_could_see(): void
    {
        $placeholder = $this->placeholder(['name' => 'Second On']);

        $deleted = $this->listedBy($placeholder, 'Gone Promoter', [], 6);
        Role::whereKey($deleted->id)->update(['is_deleted' => true]);
        $unpublished = $this->listedBy($placeholder, 'Quiet Promoter', [], 5);
        Role::whereKey($unpublished->id)->update(['email_verified_at' => null]);

        $this->get($this->url($placeholder))
            ->assertOk()
            ->assertSee(__('messages.claim_strip_title_generic'))
            ->assertDontSee('Gone Promoter')
            ->assertDontSee('Quiet Promoter');

        $this->listedBy($placeholder, 'Public Promoter', [], 4);

        $this->get($this->url($placeholder))
            ->assertOk()
            ->assertSee(__('messages.claim_strip_title', ['schedule' => 'Public Promoter']))
            ->assertDontSee('Gone Promoter')
            ->assertDontSee('Quiet Promoter');
    }

    /**
     * A past event by a new schedule named $creator, listing the placeholder, created $monthsAgo
     * months ago - past, so the page's list is empty and the strip reads the second lookup.
     */
    private function listedBy(Role $placeholder, string $creator, array $attrs, int $monthsAgo): Role
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => $creator]);
        $event = $this->createEvent($role, $attrs + [
            'name' => 'Late Show',
            'creator_role_id' => $role->id,
            'starts_at' => now()->subMonths(3)->setTime(20, 0)->format('Y-m-d H:i:s'),
        ]);
        $event->roles()->attach($placeholder->id, ['is_accepted' => true]);
        Event::whereKey($event->id)->update(['created_at' => now()->subMonths($monthsAgo)]);

        return $role;
    }

    public function test_the_in_memory_and_query_claimable_predicates_agree(): void
    {
        // They did not. isClaimable() asked is_demo_role() - the demo ACCOUNT, false outright on
        // selfhost - while the scope excludes the demo SUBDOMAIN shapes, and placeholders created
        // before cleanSubdomain() reserved the demo- prefix still hold one ("Demo 4" was given
        // demo-4). Such a row rendered a page whose two buttons then bounced off claimTarget() to
        // the marketing home: the exact bug the shared predicate exists to prevent, in mirror image.
        $owner = $this->createOwner();
        $rows = [
            $this->placeholder(['subdomain' => 'demo-4']),
            $this->placeholder(['subdomain' => 'thewanderingfew']),
            $this->placeholder(['is_deleted' => true]),
            $this->createRole($owner, 'venue'),
            $this->createRole($owner, 'venue', ['email_verified_at' => null]),
        ];

        $byScope = Role::claimable()->pluck('id')->sort()->values()->all();
        $byMemory = collect($rows)->filter(fn ($r) => (new ScheduleAccess($r->fresh()))->isClaimable())->pluck('id')->sort()->values()->all();

        $this->assertSame($byScope, $byMemory);
        $this->assertContains($rows[1]->id, $byScope, 'an ordinary placeholder is claimable, or this proves nothing');
    }

    public function test_the_page_does_not_advertise_a_manifest_that_does_not_exist(): void
    {
        // WebManifest::forSchedule() gates on claimed() and the address answers 404, so the claim page
        // was asking every browser for a document that is not there.
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        $this->listedOn($placeholder);

        $this->get($this->url($placeholder))
            ->assertOk()
            ->assertDontSee('rel="manifest"', false);
    }

    public function test_viewing_a_claim_page_is_recorded(): void
    {
        // Otherwise the feature emits no signal at all: noindex, nofollow, and a schedule.claim
        // audit row that fires only on success - so "nobody sees it" and "people see it and do not
        // claim" would be indistinguishable.
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        $this->listedOn($placeholder);

        // Real browser headers: recordView() drops bots and anything that does not look like one.
        $page = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Accept' => 'text/html,application/xhtml+xml',
        ])->get($this->url($placeholder))->assertOk();
        $this->reportGuestView($page);

        $this->assertDatabaseHas('analytics_daily', ['role_id' => $placeholder->id]);
    }

    public function test_a_signed_out_report_comes_back_to_the_page_after_signing_up(): void
    {
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);

        $this->post(route('role.claim.not_me.submit', ['subdomain' => $placeholder->subdomain]))
            ->assertRedirect();
        $this->assertSame($placeholder->subdomain, session('pending_claim'));

        $this->post('/sign_up', [
            'terms' => '1',
            'name' => 'Someone',
            'email' => 'someone@gmail.com',
            'password' => 'password',
        ])->assertSessionHasNoErrors();

        $this->get(route('home'))
            ->assertRedirect(route('role.claim.start', ['subdomain' => $placeholder->subdomain]));
    }

    public function test_the_page_is_never_indexable(): void
    {
        // Two independent mechanisms hold this up and EITHER ONE is sufficient: the view passes
        // :no-index explicitly, and app-guest's own rule asks about user_id as well as the contact
        // columns. Reverting one and finding this test still green does NOT mean it pins nothing -
        // verified by removing each alone (still passes) and both together (fails). Keep both: the
        // explicit prop states the intent, the layout rule catches a view that forgets it.
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        $this->listedOn($placeholder);

        // The indexable form is 'index, follow, max-image-preview:large, ...', so the negative
        // half matches the tag's opening rather than the old exact 'index, follow"' - which the
        // longer directive list would have made pass on any page.
        $this->get($this->url($placeholder))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('<meta name="robots" content="index', false);
    }

    public function test_a_verified_contact_on_an_ownerless_row_withdraws_the_page_entirely(): void
    {
        // AdminScheduleController::verifyScheduleEmail() stamps a verified address on whatever row it is
        // handed, one click from the ?owner=unclaimed list, and RoleVerificationController::verify() does the
        // same for anyone holding the link. isClaimable() is what the page, getClaimUrl() and the
        // two buttons all now agree on, so such a row simply stops offering a claim page rather
        // than rendering one whose buttons bounce to the marketing home page.
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        $this->listedOn($placeholder);
        $this->get($this->url($placeholder))->assertOk();

        $placeholder->email_verified_at = now();
        $placeholder->saveQuietly();

        // Unpublished, with nobody behind it to send into the app: the schedule's 404.
        $this->get($this->url($placeholder))->assertNotFound();
        $this->assertSame('', $placeholder->fresh()->getClaimUrl());
    }

    public function test_the_page_carries_nothing_that_belongs_to_an_owner(): void
    {
        $placeholder = $this->placeholder(['email' => 'band@gmail.com', 'phone' => '+15551234567']);
        $this->listedOn($placeholder);

        $html = $this->get($this->url($placeholder))->assertOk()->getContent();

        $this->assertStringNotContainsString('band@gmail.com', $html, 'a third party typed that address about another third party');
        $this->assertStringNotContainsString('+15551234567', $html);
        $this->assertStringNotContainsString('adsbygoogle', $html);
        $this->assertStringNotContainsString('gp-subscribe', $html);
        $this->assertStringNotContainsString(route('role.follow', ['subdomain' => $placeholder->subdomain]), $html);
    }

    public function test_only_the_root_of_an_unclaimed_schedule_answers(): void
    {
        $placeholder = $this->placeholder();
        [, , $event] = $this->listedOn($placeholder);

        // The events belong to the schedules that published them; their canonical pages are there.
        $this->get($this->url($placeholder).'/'.$event->slug)->assertRedirect();
        $this->get($this->url($placeholder).'?embed=1')->assertRedirect();
        $this->get($this->url($placeholder).'?graphic=1')->assertRedirect();
    }

    public function test_a_schedule_somebody_runs_but_never_verified_is_not_a_claim_page(): void
    {
        // The population isClaimed() and hasRealOwner() disagree on. Printing "is this you?" on it
        // would be offering a stranger a page its owner is sitting in.
        $owner = $this->createOwner();
        $unverified = $this->createRole($owner, 'venue', ['email_verified_at' => null, 'name' => 'Not Yet Live']);

        $this->assertFalse($unverified->isClaimed());
        $this->assertTrue($unverified->hasRealOwner());

        // A visitor gets the 404 a missing schedule gets, which does not name it. It used to be a
        // 302 to the login page, which a crawler files as a soft 404 against the app host, and then
        // the schedule's own 404, which printed the name for anybody who guessed the address.
        $this->get($this->url($unverified))
            ->assertNotFound()
            ->assertSee(__('messages.guest_not_found_heading'))
            ->assertDontSee('Not Yet Live')
            ->assertDontSee(__('messages.claim_strip_cta'));

        // Its owner is still sent into the app, where verifying is one step away.
        $this->actingAs($owner)->get($this->url($unverified))->assertRedirect(app_url());
    }

    public function test_an_unclaimed_act_appears_on_the_event_that_listed_it(): void
    {
        // It used to be dropped from the page entirely, name and all, unless somebody had matched
        // a YouTube video to it - while an unclaimed VENUE has always rendered as plain text. This
        // link is also the only way anyone reaches a claim page without an invitation in hand.
        $placeholder = $this->placeholder(['name' => 'Second On']);
        [, $curator, $event] = $this->listedOn($placeholder);

        $this->get(route('role.view_guest', ['subdomain' => $curator->subdomain]).'/'.$event->slug.'?id='.UrlUtils::encodeId($event->id))
            ->assertOk()
            ->assertSee('Second On')
            ->assertSee($placeholder->getClaimUrl(), false)
            // The target is noindex,nofollow and these rows are unbounded. app-guest records five
            // demo schedules taking ~165k of 637k Googlebot requests in 89 days; do not hand the
            // crawler an unbounded new surface from every event page on the platform.
            ->assertSee('rel="nofollow"', false);
    }

    public function test_a_bill_of_bare_names_does_not_become_a_stack_of_empty_cards(): void
    {
        // Showing the whole lineup is the point, but a card is a poor container for a name and
        // nothing else: eight acts typed in by a promoter would be eight white boxes holding one
        // line each, which is a worse page than the one this replaced. Anything with something to
        // show keeps its card; the rest become one compact list, and every name still links to its
        // own page.
        $organizer = $this->createOwner();
        $curator = $this->createRole($organizer, 'venue', ['name' => 'Ba-Be Bar']);
        $event = $this->createEvent($curator, ['name' => 'Festival Night', 'creator_role_id' => $curator->id]);

        $withBio = $this->placeholder(['name' => 'Headliner', 'description' => 'A band with a bio.']);
        $event->roles()->attach($withBio->id, ['is_accepted' => true]);

        $bare = collect(range(1, 5))->map(function ($i) use ($event) {
            $act = $this->placeholder(['name' => "Support Act $i"]);
            $event->roles()->attach($act->id, ['is_accepted' => true]);

            return $act;
        });

        $html = $this->get(route('role.view_guest', ['subdomain' => $curator->subdomain]).'/'.$event->slug.'?id='.UrlUtils::encodeId($event->id))
            ->assertOk()
            ->getContent();

        $body = substr($html, strpos($html, '<body'));
        $cards = preg_match_all('/<div class="gk-card">/', $body);
        $this->assertSame(1, $cards, 'only the act with something to show gets a card of its own');

        foreach ($bare->push($withBio) as $act) {
            $this->assertStringContainsString($act->name, $body);
            $this->assertStringContainsString($act->getClaimUrl(), $body, 'every name on the bill reaches its own page');
        }
    }

    public function test_an_unclaimed_acts_picture_is_rendered_once_not_twice(): void
    {
        // $hasTalentImage gates the big square hero fallback, whose job is to supply an image when
        // no talent card carries one. Now that an unclaimed act gets a card, that flag has to
        // follow the widened list: computing it from the old narrower set renders the same file
        // both in the card and as the fallback above it.
        $placeholder = $this->placeholder(['name' => 'Second On', 'profile_image_url' => 'https://example.com/act.jpg']);
        [, $curator, $event] = $this->listedOn($placeholder);

        $html = $this->get(route('role.view_guest', ['subdomain' => $curator->subdomain]).'/'.$event->slug.'?id='.UrlUtils::encodeId($event->id))
            ->assertOk()
            ->getContent();

        // Count <img> tags only: og:image, twitter:image and the JSON-LD all legitimately name the
        // same file, and the JSON-LD block sits in the body.
        // Since the 2026-11 redesign an event with no flyer always has a picture in the poster
        // column (a performer's first), and the bill under About shows each act small beside its
        // name: the file twice, at two sizes, once as each. Never twice as the same thing.
        preg_match_all('/<img[^>]*act\\.jpg[^>]*>/', $html, $tags);
        $this->assertCount(2, $tags[0]);
        $this->assertSame(1, preg_match_all('/<img[^>]*act\\.jpg[^>]*class="gk-card-avatar"/', $html), 'small, in the act\'s own row');
    }

    public function test_a_deleted_placeholder_is_gone(): void
    {
        // No claim page for a deleted row: it 404s like any deleted schedule, ahead of the split.
        $this->get($this->url($this->placeholder(['is_deleted' => true])))->assertNotFound();
    }

    public function test_the_claim_button_is_absent_when_there_is_nothing_to_verify(): void
    {
        $withContact = $this->placeholder(['email' => 'band@gmail.com']);
        $this->listedOn($withContact);
        $this->get($this->url($withContact))->assertOk()->assertSee(__('messages.claim_strip_cta'));

        $without = $this->placeholder();
        $this->listedOn($without);
        $this->get($this->url($without))->assertOk()
            ->assertDontSee(__('messages.claim_strip_cta'))
            ->assertSee(__('messages.claim_strip_no_contact'));
    }

    public function test_holding_the_address_on_the_row_claims_the_schedule(): void
    {
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        // Not createOwner() then ->email = ...: changing users.email un-verifies the account, and
        // holding the address is the entire proof this door accepts.
        $claimant = User::factory()->create(['email' => 'band@gmail.com', 'email_verified_at' => now()]);

        // The GET only renders: ownership must not move because something fetched a URL, and the
        // act should be able to read the page before deciding.
        $this->actingAs($claimant)
            ->get(route('role.claim.start', ['subdomain' => $placeholder->subdomain]))
            ->assertOk()
            // The form's ACTION, not the button label: role/claim.blade.php passes
            // claim_strip_cta as its page-title too, so assertSee on the label matches the
            // <title> whether or not the confirm branch rendered.
            ->assertSee(route('role.claim.confirm', ['subdomain' => $placeholder->subdomain]), false);
        $this->assertNull($placeholder->fresh()->user_id, 'a GET must not transfer ownership');

        $this->actingAs($claimant)
            ->post(route('role.claim.confirm', ['subdomain' => $placeholder->subdomain]))
            ->assertRedirect();

        $placeholder->refresh();
        $this->assertSame($claimant->id, $placeholder->user_id);
        $this->assertTrue($placeholder->isClaimed());
        $this->assertDatabaseHas('audit_logs', ['action' => AuditService::SCHEDULE_CLAIM, 'model_id' => $placeholder->id]);
    }

    public function test_another_account_is_told_which_address_answers_without_being_shown_it(): void
    {
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        $stranger = $this->createOwner();

        $html = $this->actingAs($stranger)
            ->get(route('role.claim.start', ['subdomain' => $placeholder->subdomain]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('band@gmail.com', $html);
        $this->assertStringContainsString('b***@g***.com', $html);
        $this->assertNull($placeholder->fresh()->user_id);
    }

    public function test_a_page_with_nothing_to_verify_against_offers_no_claim_screen(): void
    {
        // role/claim.blade.php's entire content is the masked address, so rendering it for a row
        // that carries none produces "... is registered to . Sign in with that address to claim
        // it." The strip already hides the button here, but the URL is public and guessable.
        $placeholder = $this->placeholder();
        $visitor = $this->createOwner();

        $this->actingAs($visitor)
            ->get(route('role.claim.start', ['subdomain' => $placeholder->subdomain]))
            ->assertRedirect($placeholder->getClaimUrl());
    }

    public function test_a_signed_out_claim_comes_back_to_the_page_after_signing_up(): void
    {
        // Without this the journey ends on the dashboard: if the address matched, the schedule was
        // handed over at registration and nothing said so; if it did not, it was a dead end.
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);

        $this->get(route('role.claim.start', ['subdomain' => $placeholder->subdomain]))
            ->assertRedirect();
        $this->assertSame($placeholder->subdomain, session('pending_claim'));
        $this->assertSame('claim', signup_intent_from_session());

        // Follow the ACTUAL redirect chain. Substituting a hand-rolled GET / here is what let
        // post_signup_redirect_url() go untaught about pending_claim: this address does not match,
        // so the new account has no schedule tie and would otherwise land on /getting-started.
        $this->post('/sign_up', [
            'terms' => '1',
            'name' => 'Someone Else',
            'email' => 'nottheband@gmail.com',
            'password' => 'password',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home', absolute: false));

        $this->get(route('home'))
            ->assertRedirect(route('role.claim.start', ['subdomain' => $placeholder->subdomain]));
    }

    public function test_a_name_in_another_script_is_not_rendered_backwards(): void
    {
        // Page direction follows the SCHEDULE's language, and a name does not have to be in it: an
        // English-language promoter listing a Hebrew act is the ordinary case for this feature.
        $placeholder = $this->placeholder(['name' => 'להקת הנודדים']);
        $this->listedOn($placeholder);

        $html = $this->get($this->url($placeholder))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<h1[^>]*dir="rtl"/',
            $html,
            'the schedule name carries its own direction'
        );
    }

    public function test_holding_the_address_takes_the_page_down(): void
    {
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        $holder = User::factory()->create(['email' => 'band@gmail.com', 'email_verified_at' => now()]);
        $subdomain = $placeholder->subdomain;

        $this->actingAs($holder)
            ->post(route('role.claim.not_me.submit', ['subdomain' => $placeholder->subdomain]))
            ->assertRedirect();

        $placeholder->refresh();
        $this->assertTrue((bool) $placeholder->is_deleted);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditService::SCHEDULE_TAKEDOWN, 'model_id' => $placeholder->id]);

        // Through ScheduleDeletionService, not a bare is_deleted write: it is the only thing that
        // releases the name. Otherwise the tombstone held the act's own subdomain forever, so the
        // person who had just asked us to take their page down could never register it.
        $this->assertNotSame($subdomain, $placeholder->subdomain, 'the name is released');
        $this->assertSame($subdomain, $placeholder->subdomain_before_delete);
    }

    public function test_anyone_else_reporting_a_page_records_it_without_removing_it(): void
    {
        // Otherwise this is a takedown button anyone can aim at a competitor.
        $placeholder = $this->placeholder(['email' => 'band@gmail.com']);
        $stranger = $this->createOwner();

        $this->actingAs($stranger)
            ->post(route('role.claim.not_me.submit', ['subdomain' => $placeholder->subdomain]))
            ->assertRedirect();

        $this->assertFalse((bool) $placeholder->fresh()->is_deleted);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditService::SCHEDULE_TAKEDOWN_REQUESTED,
            'user_id' => $stranger->id,
            'model_id' => $placeholder->id,
        ]);
    }
}
