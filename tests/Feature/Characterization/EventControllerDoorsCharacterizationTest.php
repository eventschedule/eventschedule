<?php

namespace Tests\Feature\Characterization;

use App\Mail\EventChanged;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Ai\ImageGenerator;
use App\Services\Events\EventUrls;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Doors of the event form that were still long when EventController was divided by what each is
 * about (docs/REFACTOR_PLAN.md, lane C2): the preview of a change mail, the flyer AI draws from a
 * form nobody has saved, a picture uploaded ahead of it, and the .ics file's own words.
 */
class EventControllerDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $venue;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->owner = $this->createOwner();
        $this->venue = $this->createRole($this->owner, 'venue', ['name' => 'Corner Hall', 'timezone' => 'America/New_York', 'address1' => '1 Side St', 'city' => 'Haifa']);
        $this->event = $this->createEvent($this->venue, ['name' => 'Jazz', 'starts_at' => '2030-06-01 23:00:00', 'duration' => 2, 'creator_role_id' => $this->venue->id]);
    }

    // ---- the preview of a change mail --------------------------------------------------------

    private function preview(array $form)
    {
        return $this->actingAs($this->owner)->post(route('event.notify_preview', ['subdomain' => $this->venue->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]), $form);
    }

    /** The mail this preview should be: these attributes over the stored ones, these changes. */
    private function mail(array $attributes, array $changes, ?string $note = null): string
    {
        $event = Event::with('roles')->find($this->event->id);
        $new = clone $event;
        foreach ($attributes as $key => $value) {
            $new->{$key} = $value;
        }

        return (new EventChanged($new, $event->getRoleWithEmailSettings(), $changes, $event->getGuestUrl(false, null, true), $note, (new EventUrls($event))->getAppleCalendarUrl(), $this->owner->name))->render();
    }

    public function test_the_change_mail_is_previewed_as_the_form_stands(): void
    {
        $here = ['venue_name' => 'Corner Hall', 'venue_id' => UrlUtils::encodeId($this->venue->id)];
        $moved = ['old_starts_at' => '2030-06-01 23:00:00', 'old_duration' => $this->event->fresh()->duration, 'old_timezone' => $this->event->fresh()->timezone];

        $same = $this->preview($here)->assertOk()->getContent();
        $this->assertSame($this->mail([], []), $same);

        // The clock is the schedule's: 8 pm in New York is midnight in UTC.
        $this->assertSame($this->mail(['starts_at' => '2030-06-03 00:00:00'], ['date' => $moved]), $this->preview($here + ['event_date' => '2030-06-02', 'start_time' => '20:00'])->getContent());
        $this->assertSame($same, $this->preview($here + ['event_date' => '2030-06-02'])->getContent());
        $this->assertSame($same, $this->preview($here + ['event_date' => 'the ides', 'start_time' => 'of March'])->getContent());
        $this->assertSame($this->mail(['duration' => 3.5], ['date' => $moved]), $this->preview($here + ['duration' => '3.5'])->getContent());
        $this->assertSame($this->mail(['name' => 'Blues'], [], 'Bring a horn'), $this->preview($here + ['name' => 'Blues', 'notify_message' => 'Bring a horn'])->getContent());

        // Another venue, one that is not saved yet, and online.
        $other = $this->createRole($this->owner, 'venue', ['name' => 'The Annex']);
        $location = fn (string $variant, ?string $new) => ['location' => ['variant' => $variant, 'old_venue' => 'Corner Hall', 'new_venue' => $new]];
        $annex = $this->preview(['venue_name' => 'The Annex', 'venue_id' => UrlUtils::encodeId($other->id)])->getContent();
        $this->assertSame($this->mail([], $location('venue', 'The Annex')), $annex);
        $this->assertNotSame($same, $annex);
        $this->assertSame($this->mail([], $location('venue', 'Somewhere New')), $this->preview(['venue_name' => 'Somewhere New'])->getContent());
        $this->assertSame($this->mail(['event_url' => 'https://example.com/live'], $location('moved_online', null)), $this->preview(['event_url' => 'https://example.com/live'])->getContent());
        $this->assertSame($this->mail(['event_url' => 'https://example.com/live'], $location('online_updated', 'Corner Hall')), $this->preview($here + ['event_url' => 'https://example.com/live'])->getContent());

        // A link taken off the form.
        DB::table('events')->where('id', $this->event->id)->update(['event_url' => 'https://example.com/live']);
        $this->assertSame($this->mail([], []), $this->preview($here)->getContent(), 'a form that does not mention the link keeps it');
        $this->assertSame($this->mail(['event_url' => null], $location('moved_in_person', 'Corner Hall')), $this->preview($here + ['event_url' => ''])->getContent());
    }

    public function test_who_may_preview_it(): void
    {
        $this->preview(['notify_message' => str_repeat('x', 281)])->assertSessionHasErrors('notify_message');

        DB::table('events')->where('id', $this->event->id)->update(['is_cancelled' => true]);
        $this->preview([])->assertForbidden();
        DB::table('events')->where('id', $this->event->id)->update(['is_cancelled' => false]);

        $this->owner = $this->createOwner();
        $this->preview([])->assertForbidden();
    }

    // ---- what AI draws -----------------------------------------------------------------------

    /** The event the flyer would be drawn from. */
    private function drawnFrom(array $fields): array
    {
        Bus::fake();
        config(['services.google.gemini_key' => 'test-key']);
        $this->actingAs($this->owner)->postJson(route('event.generate_flyer', ['subdomain' => $this->venue->subdomain]), $fields)->assertOk();

        $handed = null;
        Bus::assertDispatchedAfterResponse(CallQueuedClosure::class, function ($job) use (&$handed) {
            $handed = (new \ReflectionFunction($job->closure->getClosure()))->getStaticVariables();

            return true;
        });

        return $handed;
    }

    public function test_a_flyer_is_drawn_from_the_form_as_it_stands(): void
    {
        $typed = ['name' => 'Blues', 'starts_at' => '2030-07-01 20:00:00', 'duration' => 4, 'short_description' => 'All night', 'category_id' => 3];
        $handed = $this->drawnFrom($typed + ['style_instructions' => 'Loud', 'custom_prompt' => 'My own words']);

        $this->assertFalse($handed['event']->exists);
        $this->assertSame($typed, array_map(fn ($key) => $handed['event']->getAttributes()[$key] ?? null, array_combine(array_keys($typed), array_keys($typed))));
        $this->assertCount(0, $handed['event']->roles);
        $this->assertCount(0, $handed['event']->tickets);
        $this->assertSame(['Loud', 'My own words', $this->venue->id, $this->owner->id, $this->venue->subdomain], [$handed['styleInstructions'], $handed['customPrompt'], $handed['roleId'], $handed['userId'], $handed['subdomain']]);

        $placed = $this->drawnFrom($typed + ['venue_name' => 'The Annex', 'venue_address1' => '2 Back Rd', 'venue_city' => 'Jaffa'])['event'];
        $this->assertSame([['venue', 'The Annex', '2 Back Rd', 'Jaffa']], $placed->roles->map(fn ($r) => [$r->type, $r->name, $r->address1, $r->city])->all());
        $this->assertSame([['venue', '', '2 Back Rd', '']], $this->drawnFrom(['venue_address1' => '2 Back Rd'])['event']->roles->map(fn ($r) => [$r->type, (string) $r->name, $r->address1, (string) $r->city])->all());
    }

    public function test_a_saved_events_flyer_is_drawn_from_it_at_the_place_the_form_names(): void
    {
        $act = $this->createRole($this->owner, 'talent', ['name' => 'The Trio']);
        $this->event->roles()->attach($act->id, ['is_accepted' => true]);
        $id = UrlUtils::encodeId($this->event->id);

        $stored = $this->drawnFrom(['event_id' => $id, 'name' => 'Not the stored name']);
        $this->assertSame('Jazz', $stored['event']->name);
        $this->assertSame($this->event->id, $stored['eventId']);
        $this->assertEqualsCanonicalizing(['Corner Hall', 'The Trio'], $stored['event']->roles->pluck('name')->all());

        $moved = $this->drawnFrom(['event_id' => $id, 'venue_name' => 'The Annex'])['event'];
        $this->assertEqualsCanonicalizing(['The Annex', 'The Trio'], $moved->roles->pluck('name')->all());

        // Somebody else's event, and one of the owner's that is not on this schedule.
        $theirs = $this->createEvent($this->createRole($this->createOwner(), 'venue'));
        $this->postJson(route('event.generate_flyer', ['subdomain' => $this->venue->subdomain]), ['event_id' => UrlUtils::encodeId($theirs->id)])->assertStatus(403);
        $elsewhere = $this->createEvent($this->createRole($this->owner, 'venue'));
        $this->postJson(route('event.generate_flyer', ['subdomain' => $this->venue->subdomain]), ['event_id' => UrlUtils::encodeId($elsewhere->id)])->assertStatus(404)->assertExactJson(['error' => __('messages.not_authorized')]);
    }

    public function test_the_flyers_prompt_is_the_one_it_would_be_drawn_with(): void
    {
        $prompt = fn (array $fields) => $this->actingAs($this->owner)->postJson(route('event.get_event_details_prompt', ['subdomain' => $this->venue->subdomain]), ['elements' => ['flyer_image'], 'name' => 'Blues'] + $fields)->assertOk()->json('image_prompts.flyer_image');
        $expected = function (array $attributes, array $place = [], ?string $style = null) {
            $event = new Event;
            foreach (['name' => 'Blues'] + $attributes as $key => $value) {
                $event->{$key} = $value;
            }
            $venue = new Role;
            $venue->type = 'venue';
            foreach ($place as $key => $value) {
                $venue->{$key} = $value;
            }
            $event->setRelation('roles', collect($place ? [$venue] : []));
            $event->setRelation('tickets', collect());

            return ImageGenerator::buildFlyerPrompt($event, $style, ImageGenerator::buildStyleContext($this->venue), $this->venue);
        };

        $this->assertSame($expected([]), $prompt([]));
        $typed = ['starts_at' => '2030-07-01 20:00:00', 'duration' => 4, 'short_description' => 'All night', 'category_id' => 3];
        $this->assertSame($expected($typed, [], 'Loud'), $prompt($typed + ['style_instructions' => 'Loud']));
        $this->assertSame($expected([], ['name' => 'The Annex', 'address1' => '2 Back Rd', 'city' => 'Jaffa']), $prompt(['venue_name' => 'The Annex', 'venue_address1' => '2 Back Rd', 'venue_city' => 'Jaffa']));
    }

    // ---- a picture uploaded ahead of the form --------------------------------------------------

    private function file(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_only_a_picture_is_kept_ahead_of_the_form(): void
    {
        $picture = UploadedFile::fake()->image('a.png', 20, 20);
        $png = file_get_contents($picture->getPathname());
        // Enough of a picture to be called one, and not enough to be one.
        $torn = 'GIF89a';

        foreach ([
            [null, 'No file uploaded', 'error_uploading_image'],
            [$this->file('a.svg', '<svg/>'), 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp', 'image_type_not_supported'],
            [$this->file('a.png', 'plain words'), 'Invalid file type', 'image_type_not_supported'],
            [$this->file('a.gif', $torn), 'File is not a valid image', 'image_type_not_supported'],
        ] as [$file, $error, $words]) {
            $sent = $file ? ['image' => $file] : [];

            $this->actingAs($this->owner)->post(route('event.upload_image', ['subdomain' => $this->venue->subdomain]), $sent)
                ->assertStatus(400)->assertExactJson(['success' => false, 'error' => $error]);
            $this->post(route('event.guest_upload_image', ['subdomain' => $this->venue->subdomain]), $sent)
                ->assertStatus(400)->assertExactJson(['success' => false, 'error' => $error, 'message' => __('messages.'.$words)]);
        }

        foreach (['event.upload_image', 'event.guest_upload_image'] as $door) {
            $kept = $this->post(route($door, ['subdomain' => $this->venue->subdomain]), ['image' => $this->file('A.PNG', $png)])->assertOk()->json();
            $this->assertTrue($kept['success']);
            $this->assertMatchesRegularExpression('/^event_[a-z0-9]{32}\.png$/', $kept['filename']);
            @unlink(storage_path('app/temp/'.$kept['filename']));
        }
    }

    // ---- the calendar file ---------------------------------------------------------------------

    private function ics(string $query = '', string $date = ''): array
    {
        $file = $this->get('/'.$this->venue->subdomain.'/'.$this->event->slug.'/'.UrlUtils::encodeId($this->event->id).$date.'/ical'.$query)->assertOk();
        $this->assertSame('inline; filename="event.ics"', $file->headers->get('Content-Disposition'));

        return explode("\r\n", $file->getContent());
    }

    public function test_what_the_calendar_file_says(): void
    {
        $host = parse_url(config('app.url'), PHP_URL_HOST);
        $base = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Event Schedule//EN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:event-'.$this->event->id.'@'.$host, 'SEQUENCE:0', 'SUMMARY:'.str_replace(',', '\\,', (new EventUrls($this->event))->getTitle()), 'DESCRIPTION:',
            'DTSTART:20300601T230000Z', 'DTEND:20300602T010000Z', 'LOCATION:'.str_replace(',', '\\,', $this->venue->bestAddress()),
            'END:VEVENT', 'END:VCALENDAR',
        ];
        $this->assertSame($base, $this->ics());

        DB::table('events')->where('id', $this->event->id)->update(['is_cancelled' => true, 'ical_sequence' => 3, 'duration' => 0, 'description_html' => "<p>One; two, three</p>\nback\\slash"]);
        $lines = $this->ics();
        $this->assertContains('STATUS:CANCELLED', $lines);
        $this->assertContains('SEQUENCE:3', $lines);
        $this->assertContains('DTEND:20300602T010000Z', $lines, 'an event with no length is two hours long');
        $this->assertContains('DESCRIPTION:One\\; two\\, three\\nback\\\\slash', $lines);

        // With no words of its own, the act's.
        $act = $this->createRole($this->owner, 'talent', ['name' => 'The Trio']);
        DB::table('roles')->where('id', $act->id)->update(['description_html' => '<p>Three friends</p>']);
        $this->event->roles()->attach($act->id, ['is_accepted' => true]);
        DB::table('events')->where('id', $this->event->id)->update(['description_html' => null]);
        $this->assertContains('DESCRIPTION:Three friends', $this->ics());
    }

    public function test_a_night_of_a_series_is_its_own_entry(): void
    {
        DB::table('events')->where('id', $this->event->id)->update(['days_of_week' => '1111111', 'recurring_frequency' => 'daily']);
        $host = parse_url(config('app.url'), PHP_URL_HOST);

        $lines = $this->ics('', '/2030-12-05');
        $this->assertContains('UID:event-'.$this->event->id.'-2030-12-05@'.$host, $lines);
        // Seven in the evening there, after the clocks went back.
        $this->assertContains('DTSTART:20301206T000000Z', $lines);
        $this->assertContains('DTEND:20301206T020000Z', $lines);
    }

    public function test_the_file_is_read_in_the_schedules_translation(): void
    {
        DB::table('roles')->where('id', $this->venue->id)->update(['language_code' => 'he', 'translation_language_code' => 'en', 'name_en' => 'The Corner']);
        DB::table('events')->where('id', $this->event->id)->update(['name_en' => 'English Jazz', 'description_html' => '<p>he</p>', 'description_html_en' => '<p>en</p>']);

        $this->assertContains('DESCRIPTION:he', $this->ics());
        $this->assertContains('DESCRIPTION:en', $this->ics('?lang=en'));
        $this->assertContains('DESCRIPTION:he', $this->ics('?lang=fr'));
        $this->assertContains('DESCRIPTION:he', $this->ics('?lang[]=en'));
        $this->assertStringContainsString('English Jazz', implode("\n", $this->ics('?lang=en')));
    }
}
