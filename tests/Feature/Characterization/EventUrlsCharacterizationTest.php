<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\EventUrls;
use App\Services\GuestPages\GuestSeo;
use App\Services\Schedules\ScheduleUrls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Event's URLs, called directly, where the planted breaks of the nets for moving them out of the
 * model found nothing holding them (REFACTOR_PLAN.md P-B). The guest-page, canonical, sitemap and
 * shadowed-slug tests hold the rest.
 */
class EventUrlsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_an_event_on_no_schedule_has_no_guest_url_and_no_canonical(): void
    {
        $owner = $this->createOwner();
        $event = new Event;
        $event->user_id = $owner->id;
        $event->name = 'Nowhere';
        $event->slug = 'nowhere';
        $event->starts_at = now()->addDays(3)->format('Y-m-d H:i:s');
        $event->save();
        $event = $event->fresh();

        Log::spy();
        $this->assertSame('', $event->getGuestUrl());
        Log::shouldHaveReceived('error')->with('No subdomain found for event '.$event->id)->once();

        $this->assertSame('', $event->getCanonicalUrl());
        Log::shouldHaveReceived('error')->with('No subdomain found for event '.$event->id)->twice();

        $this->assertNull((new EventUrls($event))->getCanonicalUrlOrNull());
        $this->assertSame('', (new EventUrls($event))->getPhotoGalleryUrl());
        $this->assertSame('', (new EventUrls($event))->getAppleCalendarUrl());
    }

    public function test_an_event_whose_own_schedule_serves_no_page_lives_on_one_that_does(): void
    {
        $owner = $this->createOwner();
        $placeholder = $this->unclaimed($owner, 'venue');
        $curator = $this->createCurator($owner);
        $event = $this->createEvent($placeholder, ['creator_role_id' => $placeholder->id, 'user_id' => $owner->id]);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $data = (new EventUrls($event->fresh()))->getGuestUrlData();
        $this->assertSame($curator->subdomain, $data['subdomain']);
        $this->assertSame($event->slug, $data['slug']);
        $this->assertTrue((new EventUrls($event->fresh()))->canonicalTarget()[1]?->is($curator));
    }

    public function test_an_unclaimed_venue_or_act_does_not_name_the_url(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->unclaimed($owner, 'venue');
        $event = $this->createEvent($talent, ['creator_role_id' => $talent->id]);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $data = (new EventUrls($event->fresh()))->getGuestUrlData();
        $this->assertSame($talent->subdomain, $data['subdomain']);
        $this->assertSame($event->slug, $data['slug'], 'an unclaimed venue is not the slug of an act\'s page');

        $act = $this->unclaimed($owner, 'talent');
        $claimedVenue = $this->createRole($owner, 'venue');
        $other = $this->createEvent($claimedVenue, ['creator_role_id' => $claimedVenue->id]);
        $other->roles()->attach($act->id, ['is_accepted' => true]);

        $data = (new EventUrls($other->fresh()))->getGuestUrlData();
        $this->assertSame($claimedVenue->subdomain, $data['subdomain']);
        $this->assertSame($other->slug, $data['slug'], 'an unclaimed act is not the slug of a venue\'s page');
    }

    public function test_the_home_is_an_act_first_then_the_lowest_id(): void
    {
        $owner = $this->createOwner();
        $placeholder = $this->unclaimed($owner, 'venue');
        $first = $this->createCurator($owner);
        $second = $this->createCurator($owner);
        $event = $this->createEvent($placeholder, ['creator_role_id' => $placeholder->id, 'user_id' => $owner->id]);
        $event->roles()->attach($second->id, ['is_accepted' => true]);
        $event->roles()->attach($first->id, ['is_accepted' => true]);

        $fresh = $event->fresh();
        $fresh->setRelation('roles', $fresh->roles->sortByDesc('id')->values());
        $this->assertSame($first->subdomain, (new EventUrls($fresh))->getGuestUrlData()['subdomain'], 'lowest id, whatever order the roles came in');

        $placeholderAct = $this->unclaimed($owner, 'talent');
        $act = $this->createRole($owner, 'talent');
        $event->roles()->attach($placeholderAct->id, ['is_accepted' => true]);
        $event->roles()->attach($act->id, ['is_accepted' => true]);

        $fresh = $event->fresh();
        $fresh->setRelation('roles', $fresh->roles->sortBy(fn ($role) => $role->id === $placeholderAct->id ? 0 : $role->id)->values());
        $this->assertSame($act->subdomain, (new EventUrls($fresh))->getGuestUrlData()['subdomain'], 'an act before any curator');
    }

    public function test_a_creator_the_event_is_not_on_gives_way_to_a_claimed_schedule_it_is_on(): void
    {
        $owner = $this->createOwner();
        $elsewhere = $this->createRole($owner, 'venue');
        $curator = $this->createCurator($owner);
        $event = $this->createEvent($curator, ['creator_role_id' => $elsewhere->id, 'is_accepted' => false]);

        $this->assertSame($curator->subdomain, (new EventUrls($event->fresh()))->getGuestUrlData()['subdomain']);
    }

    public function test_the_meta_description_is_in_the_viewing_schedules_language(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['language_code' => 'en', 'translation_language_code' => 'es']);
        $curator = $this->createCurator($owner, ['language_code' => 'es']);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'name' => 'Jazz', 'description' => 'Live jazz all night.', 'starts_at' => '2026-12-12 20:00:00']);
        Event::whereKey($event->id)->update(['description_en' => 'Jazz en vivo toda la noche.', 'description_html_en' => '<p>Jazz en vivo toda la noche.</p>']);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);
        $event = $event->fresh();

        $spanish = GuestSeo::eventDescription($event, null, $curator->displayLanguageCode(), $curator);
        $this->assertNotSame(GuestSeo::eventDescription($event, null, 'en', $curator), $spanish, 'fixture: the two languages differ');
        $this->assertSame($spanish, (new EventUrls($event))->getMetaDescription(null, null, $curator));
    }

    public function test_without_a_viewing_schedule_the_meta_description_follows_the_translation_switch(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['language_code' => 'en', 'translation_language_code' => 'es']);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'name' => 'Jazz', 'description' => 'Live jazz all night.', 'starts_at' => '2026-12-12 20:00:00']);
        Event::whereKey($event->id)->update(['description_en' => 'Jazz en vivo toda la noche.', 'description_html_en' => '<p>Jazz en vivo toda la noche.</p>']);
        $event = $event->fresh();

        $this->assertSame(GuestSeo::eventDescription($event, null, $event->getLanguageCode(), null), (new EventUrls($event))->getMetaDescription());

        session(['translate' => true]);
        $translated = GuestSeo::eventDescription($event, null, $event->getTranslationLanguageCode(), null);
        $this->assertNotSame(GuestSeo::eventDescription($event, null, 'en', null), $translated, 'fixture: the two languages differ');
        $this->assertSame($translated, (new EventUrls($event))->getMetaDescription());
    }

    public function test_the_add_to_calendar_links_span_the_event_at_its_venue(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createVenueWithAddress($owner, ['name' => 'Hall']);
        $event = $this->createEvent($venue, [
            'creator_role_id' => $venue->id,
            'name' => 'Late show',
            'description' => 'Doors at eight.',
            'starts_at' => '2026-12-12 20:00:00',
            'duration' => 3,
        ])->fresh();
        $address = urlencode($venue->fresh()->bestAddress());

        $google = (new EventUrls($event))->getGoogleCalendarUrl();
        $this->assertStringContainsString('&dates=20261212T200000Z/20261212T230000Z', $google);
        $this->assertStringContainsString('&location='.$address, $google);
        $this->assertStringContainsString('&details='.urlencode('Doors at eight.'), $google);

        $outlook = (new EventUrls($event))->getMicrosoftCalendarUrl();
        $this->assertStringContainsString('&startdt=2026-12-12T20:00:00Z&enddt=2026-12-12T23:00:00Z', $outlook);
        $this->assertStringContainsString('&body='.urlencode('Doors at eight.'), $outlook);
        $this->assertStringContainsString('&location='.$address, $outlook);
        $this->assertStringEndsWith('&allday=false', $outlook);

        // With no description of its own, the act's describes it.
        $act = $this->createRole($owner, 'talent', ['description' => 'A trio from Lisbon.']);
        $event->roles()->attach($act->id, ['is_accepted' => true]);
        Event::whereKey($event->id)->update(['description' => null, 'description_html' => null]);
        $this->assertStringContainsString('&details='.urlencode(strip_tags($act->fresh()->description_html)), (new EventUrls($event->fresh()))->getGoogleCalendarUrl());

        // A length-less event is given two hours.
        Event::whereKey($event->id)->update(['duration' => 0]);
        $this->assertStringContainsString('&dates=20261212T200000Z/20261212T220000Z', (new EventUrls($event->fresh()))->getGoogleCalendarUrl());
    }

    public function test_an_event_named_by_no_schedule_is_canonical_on_its_homes_custom_domain(): void
    {
        $owner = $this->createOwner();
        $act = $this->unclaimed($owner, 'talent');
        $curator = $this->createCurator($owner, [
            'custom_domain' => 'https://home-direct.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'active',
        ]);
        $this->assertTrue((new ScheduleUrls($curator->fresh()))->mainAddressIsCustomDomain(), 'fixture: the curator lives on its own domain');

        // No creator, an act nobody claimed: nothing names the URL, so the home does.
        $event = $this->createEvent($act, ['user_id' => $owner->id]);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        [$url, $home] = (new EventUrls($event->fresh()))->canonicalTarget();
        $this->assertTrue($home?->is($curator));
        $this->assertStringStartsWith('https://home-direct.test/', $url);
    }

    public function test_with_no_schedule_serving_it_the_url_still_takes_the_named_ones_custom_domain(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner, [
            'custom_domain' => 'https://waiting-direct.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'active',
        ]);
        // Created by the curator and still waiting on it: nothing serves the event yet.
        $event = $this->createEvent($curator, ['creator_role_id' => $curator->id, 'is_accepted' => false]);

        [$url, $home] = (new EventUrls($event->fresh()))->canonicalTarget();
        $this->assertNull($home);
        $this->assertStringStartsWith('https://waiting-direct.test/', $url);
    }

    /** A placeholder schedule: no owner and nothing verified, like the ones the app invents. */
    private function unclaimed(User $owner, string $type): Role
    {
        $role = $this->createRole($owner, $type, ['email_verified_at' => null]);
        Role::whereKey($role->id)->update(['user_id' => null]);

        return $role->fresh();
    }
}
