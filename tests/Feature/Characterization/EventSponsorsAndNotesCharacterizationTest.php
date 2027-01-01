<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\Role;
use App\View\Events\EventSponsors;
use App\View\Events\TicketNotes;
use Tests\TestCase;

/**
 * An event's sponsors and its ticket notes, called directly, where the planted breaks of the nets
 * for moving them out of the model found nothing holding them (REFACTOR_PLAN.md P-B). The
 * sponsor, ticket page and mail tests hold the rest. Built in memory.
 */
class EventSponsorsAndNotesCharacterizationTest extends TestCase
{
    private function sponsored(?string $json): Event
    {
        $event = new Event;
        $event->sponsor_logos = $json;

        return $event;
    }

    /** A schedule with a sponsor of its own, its sponsors section switched on or off. */
    private function schedule(bool $shown = true): Role
    {
        $role = new Role;
        $role->sponsor_logos = json_encode([['name' => 'The schedule\'s']]);
        $role->show_sponsors = $shown;

        return $role;
    }

    public function test_a_sponsor_has_a_logo_address_and_a_display_name(): void
    {
        config(['app.hosted' => false, 'filesystems.default' => 'public']);
        $event = $this->sponsored(json_encode([
            ['name' => 'Acme', 'name_en' => 'Acme in English', 'logo' => 'demo_acme.png'],
            ['name' => 'Local', 'logo' => 'local.png'],
            ['logo' => ''],
        ]));

        $logos = (new EventSponsors($event))->getSponsorLogos();
        $this->assertSame([url('/images/demo/demo_acme.png'), url('/storage/local.png'), ''], array_column($logos, 'logo_url'));
        $this->assertSame(['Acme', 'Local', ''], array_column($logos, 'display_name'));

        session()->put('translate', true);
        $this->assertSame('Acme in English', (new EventSponsors($event))->getSponsorLogos()[0]['display_name']);

        config(['filesystems.default' => 's3']);
        $this->assertSame('local.png', (new EventSponsors($event))->getSponsorLogos()[1]['logo_url'], 'another disk: as stored');
        config(['app.hosted' => true, 'filesystems.default' => 'do_spaces']);
        $this->assertSame('https://eventschedule.nyc3.cdn.digitaloceanspaces.com/local.png', (new EventSponsors($event))->getSponsorLogos()[1]['logo_url']);

        $this->assertSame([], (new EventSponsors($this->sponsored(null)))->getSponsorLogos());
        $this->assertSame([], (new EventSponsors($this->sponsored('"not a list"')))->getSponsorLogos());
    }

    public function test_the_list_is_the_events_own_the_schedules_or_none(): void
    {
        $own = json_encode([['name' => 'Own']]);
        $with = function (?string $mode) use ($own) {
            $event = $this->sponsored($own);
            $event->sponsor_mode = $mode;

            return $event;
        };

        $this->assertSame([], (new EventSponsors($with('none')))->getEffectiveSponsorLogos($this->schedule()));
        $this->assertSame(['Own'], array_column((new EventSponsors($with('custom')))->getEffectiveSponsorLogos($this->schedule()), 'name'));
        $this->assertSame(['The schedule\'s'], array_column((new EventSponsors($with(null)))->getEffectiveSponsorLogos($this->schedule()), 'name'));
        $this->assertSame(['The schedule\'s'], array_column((new EventSponsors($with(null)))->getEffectiveSponsorLogos($this->schedule(shown: false)), 'name'), 'unswitched');

        $this->assertSame([], (new EventSponsors($with('none')))->guestSponsorLogos($this->schedule()));
        $this->assertSame(['Own'], array_column((new EventSponsors($with('custom')))->guestSponsorLogos($this->schedule()), 'name'));
        $this->assertSame(['The schedule\'s'], array_column((new EventSponsors($with(null)))->guestSponsorLogos($this->schedule()), 'name'));
        $this->assertSame([], (new EventSponsors($with(null)))->guestSponsorLogos($this->schedule(shown: false)), 'as shown: switched off');
    }

    public function test_ticket_notes_read_their_variables_in_html_and_in_text(): void
    {
        $event = new Event;
        $event->name = 'Tom & Jerry';
        $event->starts_at = '2026-07-10 21:00:00';
        $event->ticket_notes_html = '<p>Doors at {event_name}.<br>Bring &amp; show ID.</p><ul><li>One</li><li>Two</li></ul>';
        $event->setRelation('roles', collect());
        $event->setRelation('creatorRole', new Role(['timezone' => 'UTC']));
        $role = new Role(['timezone' => 'UTC']);
        $role->name = 'The Hall';

        $this->assertSame('<p>Doors at Tom &amp; Jerry.<br>Bring &amp; show ID.</p><ul><li>One</li><li>Two</li></ul>', (new TicketNotes($event))->parsedTicketNotesHtml('2026-07-10', $role));
        $this->assertSame("Doors at Tom & Jerry.\nBring & show ID.\nOne\nTwo", (new TicketNotes($event))->parsedTicketNotesText('2026-07-10', $role));

        $this->assertSame($event->ticket_notes_html, (new TicketNotes($event))->parsedTicketNotesHtml(), 'no schedule: as written');
        $this->assertSame("Doors at {event_name}.\nBring & show ID.\nOne\nTwo", (new TicketNotes($event))->parsedTicketNotesText(), 'no schedule: the text as written');

        $event->ticket_notes_html = '<p>A</p><p></p><p></p><p>B</p>';
        $this->assertSame("A\n\nB", (new TicketNotes($event))->parsedTicketNotesText('2026-07-10', $role), 'blank lines squeezed to one');

        // With no schedule named, the mail's schedule: the venue here, whose clock the time is read on.
        $event->ticket_notes_html = '<p>{date_dmy} {day_name}</p>';
        $act = new Role(['timezone' => 'UTC']);
        $act->type = 'talent';
        $venue = new Role(['timezone' => 'Asia/Tokyo']);
        $venue->type = 'venue';
        $act->id = $event->creator_role_id = 1;
        $venue->id = 2;
        $venue->setRelation('pivot', (new EventRole)->forceFill(['is_accepted' => true, 'gives_rights' => 1]));
        $event->setRelation('roles', collect([$act, $venue]));
        $this->assertSame((new TicketNotes($event))->parsedTicketNotesHtml(null, $venue), (new TicketNotes($event))->parsedTicketNotesHtml());
        $this->assertNotSame((new TicketNotes($event))->parsedTicketNotesHtml(null, $act), (new TicketNotes($event))->parsedTicketNotesHtml());
        $this->assertNotSame((new TicketNotes($event))->parsedTicketNotesHtml('2026-07-17', $venue), (new TicketNotes($event))->parsedTicketNotesHtml(null, $venue), 'the occurrence date');

        $event->ticket_notes_html = null;
        $this->assertNull((new TicketNotes($event))->parsedTicketNotesHtml('2026-07-10', $role));
        $this->assertNull((new TicketNotes($event))->parsedTicketNotesText('2026-07-10', $role));
    }
}
