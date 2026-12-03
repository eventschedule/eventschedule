<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventPart;
use App\Models\EventPhoto;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What an event's fan-photo gallery page is given (EventFanContentController::photoGallery()),
 * from the view's data: the schedule shown beside the one in the address, the approved photos of
 * the night shown, the visitor's own photos still waiting, whether the schedule may take another,
 * the fonts, and the language it is drawn in. Written before those reads leave the door for a page view-model
 * (docs/REFACTOR_PLAN.md, lane 14i), against the code as it was. PhotoGalleryUrlTest holds the
 * addresses and the redirects.
 *
 * Two planted breaks cannot be caught: dropping the photos' eager load before they are read
 * (GuestEventLookup loads the same relations with the event, so there is nothing missing to
 * load), and dropping the door's own setLocale() of ?lang= (SetUserLanguage sets it first).
 */
class PhotoGalleryPageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function gallery(Role $role, Event $event, ?string $date = null)
    {
        return $this->get($this->guestEventUrl($role, $event, $date).'/photos')->assertOk();
    }

    private function unclaimed(string $type, array $attrs = []): Role
    {
        $role = new Role;
        $role->subdomain = $type.strtolower(Str::random(10));
        $role->type = $type;
        $role->name = $attrs['name'] ?? 'Placeholder';
        $role->timezone = 'America/New_York';
        foreach ($attrs as $key => $value) {
            $role->{$key} = $value;
        }
        $role->save();

        return $role->fresh();
    }

    private function photo(Event $event, array $attrs = []): EventPhoto
    {
        return EventPhoto::create($attrs + [
            'event_id' => $event->id,
            'user_id' => $event->user_id,
            'photo_url' => 'photos/'.Str::random(8).'.jpg',
            'is_approved' => true,
        ]);
    }

    private function eventOn(Role $role, array $attrs = []): Event
    {
        return $this->createEvent($role, $attrs + ['fan_photos_enabled' => true, 'creator_role_id' => $role->id]);
    }

    public function test_from_a_curator_the_first_claimed_performer_then_the_claimed_venue_then_the_curator(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');

        $withActs = $this->eventOn($curator, ['name' => 'Acts']);
        $withActs->roles()->attach($this->unclaimed('talent')->id, ['is_accepted' => true]);
        $claimedAct = $this->createRole($this->createOwner(), 'talent');
        $withActs->roles()->attach($claimedAct->id, ['is_accepted' => true]);
        $this->gallery($curator, $withActs)->assertViewHas('otherRole', fn ($r) => $r->id === $claimedAct->id);

        $atVenue = $this->eventOn($curator, ['name' => 'Venue']);
        $atVenue->roles()->attach($this->unclaimed('talent')->id, ['is_accepted' => true]);
        $venue = $this->createRole($this->createOwner(), 'venue');
        $atVenue->roles()->attach($venue->id, ['is_accepted' => true]);
        $this->gallery($curator, $atVenue)->assertViewHas('otherRole', fn ($r) => $r->id === $venue->id);

        $nobody = $this->eventOn($curator, ['name' => 'Nobody']);
        $nobody->roles()->attach($this->unclaimed('venue', ['name' => 'Hall']), ['is_accepted' => true]);
        $this->gallery($curator, $nobody)->assertViewHas('otherRole', fn ($r) => $r->id === $curator->id);
    }

    public function test_from_its_venue_the_performer_the_address_names_or_the_first_or_the_venue(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $first = $this->unclaimed('talent', ['name' => 'First']);
        $second = $this->unclaimed('talent', ['name' => 'Second']);

        $event = $this->eventOn($venue, ['name' => 'Double bill']);
        $event->roles()->attach($first->id, ['is_accepted' => true]);
        $event->roles()->attach($second->id, ['is_accepted' => true]);
        $this->gallery($venue, $event)->assertViewHas('otherRole', fn ($r) => $r->id === $first->id);

        $named = $this->eventOn($venue, ['name' => 'Named', 'slug' => $second->subdomain]);
        $named->roles()->attach($first->id, ['is_accepted' => true]);
        $named->roles()->attach($second->id, ['is_accepted' => true]);
        $this->gallery($venue, $named)->assertViewHas('otherRole', fn ($r) => $r->id === $second->id);

        $alone = $this->eventOn($venue, ['name' => 'Alone']);
        $this->gallery($venue, $alone)->assertViewHas('otherRole', fn ($r) => $r->id === $venue->id);
    }

    public function test_from_a_performer_the_venue_or_the_performer(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->createRole($this->createOwner(), 'venue');

        $atVenue = $this->eventOn($talent, ['name' => 'Out']);
        $atVenue->roles()->attach($venue->id, ['is_accepted' => true]);
        $this->gallery($talent, $atVenue)->assertViewHas('otherRole', fn ($r) => $r->id === $venue->id);

        $home = $this->eventOn($talent, ['name' => 'Home']);
        $this->gallery($talent, $home)->assertViewHas('otherRole', fn ($r) => $r->id === $talent->id);
    }

    public function test_the_approved_photos_of_the_parts_come_first_then_the_events_own(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->eventOn($role);
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Opening set']);
        $own = $this->photo($event);
        $ofPart = $this->photo($event, ['event_part_id' => $part->id]);
        $this->photo($event, ['is_approved' => false]);

        $this->gallery($role, $event)->assertViewHas('allPhotos', fn ($photos) => $photos->pluck('id')->all() === [$ofPart->id, $own->id]);
    }

    public function test_a_series_gallery_shows_the_nights_photos_and_those_of_no_night(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $sunday = now()->next('Sunday');
        $event = $this->createRecurringEvent($role, [
            'name' => 'Sunday Session', 'days_of_week' => '1000000', 'recurring_frequency' => 'weekly',
            'starts_at' => $sunday->copy()->setTime(18, 0)->format('Y-m-d H:i:s'), 'fan_photos_enabled' => true, 'creator_role_id' => $role->id,
        ]);
        $part = EventPart::create(['event_id' => $event->id, 'name' => 'Jam']);
        $night = $sunday->format('Y-m-d');
        $other = $sunday->copy()->subWeek()->format('Y-m-d');

        $partNight = $this->photo($event, ['event_part_id' => $part->id, 'event_date' => $night]);
        $this->photo($event, ['event_part_id' => $part->id, 'event_date' => $other]);
        $partAny = $this->photo($event, ['event_part_id' => $part->id]);
        $ownNight = $this->photo($event, ['event_date' => $night]);
        $this->photo($event, ['event_date' => $other]);
        $ownAny = $this->photo($event);

        $this->gallery($role, $event, $night)->assertViewHas('allPhotos',
            fn ($photos) => $photos->pluck('id')->all() === [$partNight->id, $partAny->id, $ownNight->id, $ownAny->id]);
    }

    public function test_the_visitor_sees_only_their_own_waiting_photos_of_this_event(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $event = $this->eventOn($role);
        $visitor = $this->createOwner();
        $mine = $this->photo($event, ['user_id' => $visitor->id, 'is_approved' => false]);
        $this->photo($event, ['user_id' => $visitor->id]);
        $this->photo($event, ['user_id' => $owner->id, 'is_approved' => false]);
        $this->photo($this->eventOn($role, ['name' => 'Another']), ['user_id' => $visitor->id, 'is_approved' => false]);

        $this->gallery($role, $event)->assertViewHas('myPendingPhotos', fn ($photos) => $photos->isEmpty());

        $this->actingAs($visitor);
        $this->gallery($role, $event)->assertViewHas('myPendingPhotos', fn ($photos) => $photos->pluck('id')->all() === [$mine->id]);
    }

    public function test_a_free_schedule_at_its_photo_limit_takes_no_more(): void
    {
        $free = $this->createFreeRole(null, 'talent');
        $event = $this->eventOn($free);
        $this->gallery($free, $event)->assertViewHas('photoLimitReached', false);

        for ($i = 0; $i < 25; $i++) {
            $this->photo($event, ['is_approved' => false]);
        }
        $this->gallery($free, $event)->assertViewHas('photoLimitReached', true);
    }

    public function test_the_fonts_are_the_venues_and_each_claimed_performers_once(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['font_family' => 'Lato']);
        $event = $this->eventOn($venue);
        $event->roles()->attach($this->createRole($this->createOwner(), 'talent', ['font_family' => 'Oswald'])->id, ['is_accepted' => true]);
        $event->roles()->attach($this->createRole($this->createOwner(), 'talent', ['font_family' => 'Lato'])->id, ['is_accepted' => true]);
        $event->roles()->attach($this->unclaimed('talent', ['font_family' => 'Pacifico'])->id, ['is_accepted' => true]);
        $event->roles()->attach($this->createRole($this->createOwner(), 'curator', ['font_family' => 'Roboto'])->id, ['is_accepted' => true]);

        $this->gallery($venue, $event)->assertViewHas('fonts', [0 => 'Lato', 1 => 'Oswald']);
    }

    public function test_the_gallery_speaks_the_language_asked_for_and_remembers_the_translation(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['language_code' => 'de', 'translation_language_code' => 'es']);
        $event = $this->eventOn($role);
        $url = $this->guestEventUrl($role, $event).'/photos';

        // The schedule's own language until one is asked for.
        $this->get($url)->assertOk()->assertSee('<html lang="de"', false);

        // The translation is remembered for the next page.
        $this->get($url.'?lang=es')->assertOk()->assertSee('<html lang="es"', false)->assertSessionHas('translate', true);
        $this->get($url)->assertOk()->assertSee('<html lang="es"', false);

        // Another language is spoken and forgets it; so does the schedule's own, with no redirect
        // here (the event page drops ?lang= from the address as well).
        $this->get($url.'?lang=fr')->assertOk()->assertSee('<html lang="fr"', false)->assertSessionMissing('translate');
        $this->get($url.'?lang=es')->assertOk();
        $this->get($url.'?lang=de')->assertOk()->assertSee('<html lang="de"', false)->assertSessionMissing('translate');

        // A schedule whose translation is its own language has nothing to remember.
        $same = $this->createRole($this->createOwner(), 'talent', ['language_code' => 'es', 'translation_language_code' => 'es']);
        $this->get($this->guestEventUrl($same, $this->eventOn($same)).'/photos?lang=es')->assertOk()->assertSessionMissing('translate');
    }
}
