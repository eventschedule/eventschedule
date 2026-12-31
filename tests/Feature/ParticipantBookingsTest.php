<?php

namespace Tests\Feature;

use App\Actions\Events\SaveEventFormExtras;
use App\Models\BackupJob;
use App\Models\Event;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use App\Services\Participants\ParticipantBookings;
use App\Services\Participants\ParticipantDirectory;
use App\Services\Participants\ParticipantFiles;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDOException;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Participants tab (issue #142): a schedule's private booking details about the people on its
 * events. Who may see and change them, who is on the list, linking a name to a participant, files,
 * and what happens to them when schedules merge or go.
 */
class ParticipantBookingsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
    }

    /** A venue with one of its own events naming a placeholder act its owner follows. */
    private function venueWithAct(array $actAttrs = []): array
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['name' => 'The Club']);
        $act = $this->placeholder($actAttrs['name'] ?? 'The Band', $actAttrs);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id]);
        $event->roles()->attach($act->id, ['is_accepted' => null]);
        $this->followRole($owner, $act);

        return [$owner, $venue, $act, $event];
    }

    private function placeholder(string $name, array $attrs = []): Role
    {
        $role = new Role;
        $role->subdomain = 'act'.strtolower(Str::random(10));
        $role->type = 'talent';
        $role->name = $name;
        $role->timezone = 'America/New_York';
        foreach ($attrs as $key => $value) {
            if ($key !== 'name') {
                $role->{$key} = $value;
            }
        }
        $role->save();

        return $role->fresh();
    }

    private function cardUrl(Role $venue, Role $act, array $extra = []): string
    {
        return route('participant_booking.show', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)] + $extra);
    }

    private function pdf(string $name = 'rider.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    public function test_the_owner_opens_the_card_of_a_participant_on_their_event_and_saves_it(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();

        $this->actingAs($owner)->get($this->cardUrl($venue, $act))->assertOk()->assertSee('The Band');

        $this->actingAs($owner)->post(route('participant_booking.save', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]), [
            'contacts_submitted' => '1',
            'contacts' => [['label' => 'Agent', 'name' => 'Dana', 'organisation' => 'Big Agency', 'email_address' => 'dana@agency.test', 'phone' => '+1 555 0100', 'website' => 'https://agency.test']],
            'notes' => 'Fee 500, set at 21:00',
            'promo_text' => 'Loud and lovely.',
        ])->assertRedirect();

        $booking = ParticipantBooking::where('role_id', $venue->id)->where('participant_id', $act->id)->firstOrFail();
        $this->assertSame('Fee 500, set at 21:00', $booking->notes);
        $this->assertSame('Big Agency', $booking->contacts()->first()->organisation);

        // Nothing was written onto the participant's own row.
        $this->assertNull($act->fresh()->email);
        $this->assertSame('The Band', $act->fresh()->name);
    }

    public function test_a_viewer_reads_files_marked_for_them_and_never_contacts_or_notes(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $booking->notes = 'SECRET FEE 900';
        $booking->save();
        $contact = new ParticipantBookingContact(['name' => 'Agent Smith', 'email_address' => 'smith@agency.test']);
        $contact->participant_booking_id = $booking->id;
        $contact->save();
        $shared = $this->item($booking, ['kind' => 'link', 'label' => 'Stage plot', 'url' => 'https://files.test/plot', 'viewers_can_see' => true]);
        $private = $this->item($booking, ['kind' => 'link', 'label' => 'Contract terms', 'url' => 'https://files.test/contract', 'viewers_can_see' => false]);

        $viewer = $this->createOwner();
        $this->followRole($viewer, $venue, 'viewer');

        $html = $this->actingAs($viewer)->get($this->cardUrl($venue, $act))->assertOk()->getContent();
        // The card's script is a Vite module the page names on the request, its values one island (lane I).
        $this->assertContains('resources/js/pages/participant-booking.js', app('request')->attributes->get('page_vite_entries', []));
        $this->assertStringContainsString('window.ParticipantBookingConfig = {', $html);
        $this->assertStringContainsString('Stage plot', $html);
        $this->assertStringNotContainsString('Contract terms', $html);
        $this->assertStringNotContainsString('SECRET FEE 900', $html);
        $this->assertStringNotContainsString('smith@agency.test', $html);

        // And every write is refused.
        $this->actingAs($viewer)->post(route('participant_booking.save', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]), ['notes' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->deleteJson(route('participant_booking.delete_item', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id), 'item' => UrlUtils::encodeId($shared->id)]))->assertForbidden();

        // A viewer's search never matches a contact's name.
        $page = ParticipantDirectory::page($venue, 'Agent Smith', 'next', 1, false, true);
        $this->assertSame(0, $page['total']);
        $this->assertSame(1, ParticipantDirectory::page($venue, 'Agent Smith', 'next', 1, false, false)['total']);
        $this->assertNotNull($private);
    }

    public function test_nobody_outside_the_team_gets_in(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        ParticipantBookings::forParticipant($venue, $act);

        $otherOwner = $this->createOwner();
        $this->createRole($otherOwner, 'venue');

        // A follower of the placeholder (who may edit its public page) is nobody here.
        $follower = $this->createOwner();
        $this->followRole($follower, $act);

        foreach ([$otherOwner, $follower] as $stranger) {
            $this->actingAs($stranger)->get($this->cardUrl($venue, $act))->assertForbidden();
        }
    }

    public function test_an_item_of_another_schedules_booking_is_not_found(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        [$owner2, $venue2, $act2] = $this->venueWithAct(['name' => 'Other Band']);
        $foreign = $this->item(ParticipantBookings::forParticipant($venue2, $act2), ['kind' => 'link', 'label' => 'X', 'url' => 'https://x.test']);
        ParticipantBookings::forParticipant($venue, $act);

        $this->actingAs($owner)->get(route('participant_booking.item', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id), 'item' => UrlUtils::encodeId($foreign->id)]))->assertNotFound();
    }

    /** Two venues book the same act, and each keeps a card of its own about it. */
    public function test_two_schedules_of_one_act_each_open_their_own_card(): void
    {
        [$first, $venue, $act] = $this->venueWithAct();
        [$second, $other, , $event] = $this->venueWithAct();
        $event->roles()->attach($act->id, ['is_accepted' => null]);
        foreach ([[$venue, 'FEE OF THE FIRST'], [$other, 'FEE OF THE SECOND']] as [$schedule, $notes]) {
            ParticipantBookings::forParticipant($schedule, $act)->forceFill(['notes' => $notes])->save();
        }

        $this->actingAs($first)->get($this->cardUrl($venue, $act))->assertOk()->assertSee('FEE OF THE FIRST')->assertDontSee('FEE OF THE SECOND');
        $this->actingAs($second)->get($this->cardUrl($other, $act))->assertOk()->assertSee('FEE OF THE SECOND')->assertDontSee('FEE OF THE FIRST');

        $this->actingAs($second)->post(route('participant_booking.save', ['subdomain' => $other->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]), ['notes' => 'Changed'])->assertRedirect();
        $this->assertSame(['FEE OF THE FIRST', 'Changed'], ParticipantBooking::where('participant_id', $act->id)->orderBy('id')->pluck('notes')->all());
    }

    public function test_a_participant_not_on_the_list_is_not_found(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $stranger = $this->placeholder('Somebody Else');

        $this->actingAs($owner)->get($this->cardUrl($venue, $stranger))->assertNotFound();
    }

    public function test_the_directory_counts_own_events_only(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();

        // A curator lists the venue's event: listing is not running it.
        $curator = $this->createCurator($this->createOwner());
        $listed = Event::first();
        $listed->roles()->attach($curator->id, ['is_accepted' => true]);
        $this->assertSame(0, ParticipantDirectory::page($curator)['total']);
        $this->assertFalse(ParticipantDirectory::hasAny($curator));

        // A declined act and an appointment are left out; the venue itself is not its own act.
        $declined = $this->placeholder('Said No');
        $listed->roles()->attach($declined->id, ['is_accepted' => false]);

        $names = array_column(ParticipantDirectory::page($venue)['rows'], 'name');
        $this->assertSame(['The Band'], $names);
        $this->assertTrue(ParticipantDirectory::hasAny($venue));
    }

    public function test_the_tab_shows_only_where_there_are_participants(): void
    {
        $owner = $this->createOwner();
        $quiet = $this->createRole($owner, 'venue');
        $html = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $quiet->subdomain, 'tab' => 'schedule']))->assertOk()->getContent();
        $this->assertStringNotContainsString('/'.$quiet->subdomain.'/participants"', $html);

        // Its address still opens.
        $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $quiet->subdomain, 'tab' => 'participants']))->assertOk();

        [$owner2, $venue] = $this->venueWithAct();
        $html = $this->actingAs($owner2)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'schedule']))->assertOk()->getContent();
        $this->assertStringContainsString('/'.$venue->subdomain.'/participants"', $html);

        $this->actingAs($owner2)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'participants']))->assertOk()->assertSee('The Band');
    }

    public function test_a_name_added_makes_no_public_page_and_links_when_put_on_an_event(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $schedules = Role::count();

        $this->actingAs($owner)->post(route('participant_booking.add', ['subdomain' => $venue->subdomain]), ['name' => 'New Act'])->assertRedirect();
        $this->assertSame($schedules, Role::count(), 'no schedule is made for a name');

        $booking = ParticipantBooking::where('role_id', $venue->id)->firstOrFail();
        $this->assertNull($booking->participant_id);

        $act = $this->placeholder('New Act');
        ParticipantBookings::linkByName($venue, [$act->id]);
        $this->assertSame($act->id, $booking->fresh()->participant_id);
    }

    public function test_linking_by_name_needs_one_match_and_a_participant_nobody_runs(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        ParticipantBookings::createByName($venue, 'Twin');
        ParticipantBookings::createByName($venue, 'Twin');
        ParticipantBookings::linkByName($venue, [$this->placeholder('Twin')->id]);
        $this->assertSame(0, ParticipantBooking::whereNotNull('participant_id')->count(), 'two bookings of one name link nothing');

        ParticipantBookings::createByName($venue, 'Famous');
        $runner = $this->createOwner();
        $claimed = $this->createRole($runner, 'talent', ['name' => 'Famous']);
        ParticipantBookings::linkByName($venue, [$claimed->id]);
        $this->assertSame(0, ParticipantBooking::whereNotNull('participant_id')->count(), 'a schedule somebody runs is never linked by name');
    }

    public function test_a_picked_booking_links_to_what_its_row_became_and_never_to_another_schedules(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $mine = ParticipantBookings::createByName($venue, 'Picked');
        [$owner2, $venue2] = $this->venueWithAct(['name' => 'Elsewhere']);
        $theirs = ParticipantBookings::createByName($venue2, 'Theirs');
        $newAct = $this->placeholder('Picked');

        ParticipantBookings::linkPicked($venue, [
            ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($mine->id) => $newAct->id,
            ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($theirs->id) => $newAct->id,
        ]);

        $this->assertSame($newAct->id, $mine->fresh()->participant_id);
        $this->assertNull($theirs->fresh()->participant_id);
    }

    /** Two bookings of one name, so linking by name links neither: only the pick can. */
    private function pickedTwin(Role $venue): ParticipantBooking
    {
        ParticipantBookings::createByName($venue, 'Twin Act');

        return ParticipantBookings::createByName($venue, 'Twin Act');
    }

    public function test_a_booking_picked_on_the_new_event_form_links_to_the_participant_the_save_made(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $picked = $this->pickedTwin($venue);

        $this->postCreateEvent($owner, $venue, [
            'members' => [ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($picked->id) => ['name' => 'Twin Act']],
            'members_submitted' => '1',
        ])->assertRedirect();

        $act = Role::where('type', 'talent')->where('name', 'Twin Act')->sole();
        $this->assertSame($act->id, $picked->fresh()->participant_id);
    }

    public function test_a_booking_picked_on_the_edit_form_links_to_the_participant_the_save_made(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id]);
        $picked = $this->pickedTwin($venue);

        $this->putUpdateEvent($owner, $venue, $event, [
            'members' => [ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($picked->id) => ['name' => 'Twin Act']],
            'members_submitted' => '1',
        ])->assertRedirect();

        $act = Role::where('type', 'talent')->where('name', 'Twin Act')->sole();
        $this->assertSame($act->id, $picked->fresh()->participant_id);
    }

    /** A link that fails is no reason to lose the event; a lost transaction has taken the event with it. */
    public function test_a_link_that_fails_is_passed_over_and_a_lost_transaction_is_not(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $picked = $this->pickedTwin($venue);
        Exceptions::fake();
        $failure = 'Incorrect string value';
        $link = fn () => (new \ReflectionMethod(SaveEventFormExtras::class, 'linkParticipantBookings'))->invoke(
            app(SaveEventFormExtras::class), $venue, $this->createEvent($venue), [],
            [ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($picked->id) => $this->createRole($owner, 'talent')->id], $owner,
        );
        DB::listen(function ($query) use (&$failure) {
            if (str_starts_with($query->sql, 'update `participant_bookings`')) {
                throw new QueryException('mysql', $query->sql, [], new PDOException($failure));
            }
        });

        $this->assertSame([], $link());
        Exceptions::assertReported(QueryException::class);

        $failure = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction';
        $this->expectException(QueryException::class);
        $link();
    }

    public function test_the_picker_entries_carry_no_notes_or_contacts(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $booking = ParticipantBookings::createByName($venue, 'Quiet Act');
        $booking->notes = 'PRIVATE NOTE';
        $booking->save();

        $entries = ParticipantDirectory::pickerBookings($venue);
        $this->assertCount(1, $entries);
        $this->assertSame(['id', 'name', 'email', 'phone', 'youtube_url', 'user_id', 'url', 'is_booking'], array_keys($entries[0]));
        $this->assertStringNotContainsString('PRIVATE NOTE', json_encode($entries));
    }

    public function test_uploads_are_private_sniffed_and_pro(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $url = route('participant_booking.add_item', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]);

        $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Tech rider', 'file' => $this->pdf()])->assertOk()->assertJson(['success' => true]);
        $item = ParticipantBookingItem::firstOrFail();
        $this->assertTrue(ParticipantFiles::isPrivatePath($item->path));
        $this->assertSame('private', Storage::disk(config('filesystems.default'))->getVisibility($item->path));

        // A renamed executable and a plain zip calling itself a document are refused.
        $exe = UploadedFile::fake()->createWithContent('rider.pdf', "MZ\x90\x00 not a pdf");
        $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Tech rider', 'file' => $exe])->assertStatus(422);
        $zip = new \ZipArchive;
        $zipPath = tempnam(sys_get_temp_dir(), 'z');
        $zip->open($zipPath, \ZipArchive::OVERWRITE);
        $zip->addFromString('hello.txt', 'hi');
        $zip->close();
        $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Contract', 'file' => new UploadedFile($zipPath, 'contract.docx', null, null, true)])->assertStatus(422);

        // A link that is not http(s) is refused; one that is works on every plan.
        $this->actingAs($owner)->postJson($url, ['kind' => 'link', 'label' => 'Press kit', 'url' => 'javascript:alert(1)'])->assertStatus(422);

        $free = $this->createFreeRole($owner, 'venue');
        $freeEvent = $this->createEvent($free, ['creator_role_id' => $free->id]);
        $freeEvent->roles()->attach($act->id, ['is_accepted' => null]);
        $freeUrl = route('participant_booking.add_item', ['subdomain' => $free->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]);
        $this->actingAs($owner)->postJson($freeUrl, ['kind' => 'file', 'label' => 'Tech rider', 'file' => $this->pdf()])->assertForbidden();
        $this->actingAs($owner)->postJson($freeUrl, ['kind' => 'link', 'label' => 'Tech rider', 'url' => 'https://files.test/rider'])->assertOk();
    }

    public function test_a_removed_file_goes_from_the_disk_and_a_cleared_booking_takes_its_files(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $url = route('participant_booking.add_item', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]);
        $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Rider', 'file' => $this->pdf()])->assertOk();
        $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Contract', 'file' => $this->pdf('contract.pdf')])->assertOk();
        [$first, $second] = ParticipantBookingItem::orderBy('id')->get()->all();
        $disk = Storage::disk(config('filesystems.default'));

        $this->actingAs($owner)->deleteJson(route('participant_booking.delete_item', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id), 'item' => UrlUtils::encodeId($first->id)]))->assertOk();
        $this->assertFalse($disk->exists($first->path));

        $this->actingAs($owner)->delete(route('participant_booking.clear', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]))->assertRedirect();
        $this->assertFalse($disk->exists($second->path));
        $this->assertSame(0, ParticipantBooking::count());
    }

    public function test_a_participant_deleting_their_schedule_keeps_the_venues_booking(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $act->delete();

        $booking->refresh();
        $this->assertNull($booking->participant_id);
        $this->assertSame('The Band', $booking->name);
    }

    public function test_deleting_the_owning_schedule_purges_its_files(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $this->actingAs($owner)->postJson(route('participant_booking.add_item', ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)]), ['kind' => 'file', 'label' => 'Rider', 'file' => $this->pdf()])->assertOk();
        $path = ParticipantBookingItem::firstOrFail()->path;

        $venue->delete();

        $this->assertFalse(Storage::disk(config('filesystems.default'))->exists($path));
        $this->assertSame(0, ParticipantBooking::count());
    }

    public function test_a_merge_moves_bookings_on_both_sides_and_folds_a_duplicate(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $duplicate = $this->placeholder('The Band');
        $a = ParticipantBookings::forParticipant($venue, $act);
        $a->notes = 'From the first';
        $a->save();
        $b = new ParticipantBooking(['name' => 'The Band', 'notes' => 'From the second', 'promo_text' => 'Promo']);
        $b->role_id = $venue->id;
        $b->participant_id = $duplicate->id;
        $b->save();

        ParticipantBookings::mergeSchedules($duplicate->id, $act->id);

        $this->assertSame(1, ParticipantBooking::where('role_id', $venue->id)->count());
        $kept = ParticipantBooking::where('role_id', $venue->id)->firstOrFail();
        $this->assertSame($act->id, $kept->participant_id);
        $this->assertStringContainsString('From the first', $kept->notes);
        $this->assertStringContainsString('From the second', $kept->notes);
        $this->assertSame('Promo', $kept->promo_text);

        // The owner side: a venue merged into another hands over its bookings.
        $otherVenue = $this->createRole($owner, 'venue');
        ParticipantBookings::mergeSchedules($venue->id, $otherVenue->id);
        $this->assertSame($otherVenue->id, $kept->fresh()->role_id);
    }

    public function test_prefill_takes_only_what_the_public_page_shows(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $act->email = 'hidden@band.test';
        $act->show_email = false;
        $act->save();

        $booking = ParticipantBookings::forParticipant($venue, $act->fresh());
        $this->assertSame(0, $booking->contacts()->count());
    }

    public function test_a_taken_down_participant_shows_no_public_fields(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        ParticipantBookings::forParticipant($venue, $act);
        $act->website = 'https://spam.test';
        $act->is_deleted = true;
        $act->save();

        $html = $this->actingAs($owner)->get($this->cardUrl($venue, $act))->assertOk()->getContent();
        $this->assertStringNotContainsString('spam.test', $html);
        $this->assertStringContainsString(__('messages.participant_booking_state_taken_down'), $html);
    }

    public function test_a_name_is_printed_as_text_never_as_a_template(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct(['name' => '{{ 7*7 }}']);
        ParticipantBookings::forParticipant($venue, $act);

        $html = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'participants']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<bdi v-pre>\{\{ 7\*7 \}\}<\/bdi>/', $html);
    }

    public function test_a_backup_brings_back_the_text_contacts_and_links_unlinked(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $booking->notes = 'Fee 500';
        $booking->save();
        $contact = new ParticipantBookingContact(['label' => 'Agent', 'name' => 'Dana', 'email_address' => 'dana@agency.test']);
        $contact->participant_booking_id = $booking->id;
        $contact->save();
        $this->item($booking, ['kind' => 'link', 'label' => 'Rider', 'url' => 'https://files.test/rider']);

        $job = BackupJob::create(['user_id' => $owner->id, 'type' => 'export', 'status' => 'processing']);
        $data = json_decode(json_encode(app(BackupExporter::class)->exportSchedules([$venue->fresh()], false, $job)['json']), true);
        $job = BackupJob::create(['user_id' => $owner->id, 'type' => 'import', 'status' => 'processing']);
        app(BackupImporter::class)->importSchedules($data, [0], $owner->id, $job);

        $restored = Role::where('user_id', $owner->id)->where('id', '!=', $venue->id)->latest('id')->firstOrFail();
        $copy = ParticipantBooking::where('role_id', $restored->id)->firstOrFail();
        $this->assertNull($copy->participant_id);
        $this->assertSame('The Band', $copy->name);
        $this->assertSame('Fee 500', $copy->notes);
        $this->assertSame('dana@agency.test', $copy->contacts()->first()->email_address);
        $this->assertSame('https://files.test/rider', $copy->items()->first()->url);
    }

    private function item(ParticipantBooking $booking, array $attrs): ParticipantBookingItem
    {
        $item = new ParticipantBookingItem($attrs);
        $item->participant_booking_id = $booking->id;
        $item->save();

        return $item;
    }
}
