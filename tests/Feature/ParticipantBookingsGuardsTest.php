<?php

namespace Tests\Feature;

use App\Http\Controllers\RoleMergeController;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Services\AccountDeletionService;
use App\Services\DemoService;
use App\Services\Participants\ParticipantBookings;
use App\Services\Participants\ParticipantDirectory;
use App\Services\Participants\ParticipantFiles;
use App\Utils\UrlUtils;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Participants tab's guards and wiring, each one a rule the ship review found no test for:
 * what a viewer may not do or learn, the plan and the demo, the file checks, the event form's
 * linking, merges, erasure, the private cache header, the audit trail and paging.
 */
class ParticipantBookingsGuardsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
    }

    private function placeholder(string $name): Role
    {
        $role = new Role;
        $role->subdomain = 'act'.strtolower(Str::random(10));
        $role->type = 'talent';
        $role->name = $name;
        $role->timezone = 'America/New_York';
        $role->save();

        return $role->fresh();
    }

    /** A venue whose own event names an act, with a viewer on its team. */
    private function venueWithAct(string $actName = 'The Band', array $eventAttrs = []): array
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $act = $this->placeholder($actName);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id] + $eventAttrs);
        $event->roles()->attach($act->id, ['is_accepted' => null]);
        $viewer = $this->createOwner();
        $this->followRole($viewer, $venue, 'viewer');

        return [$owner, $venue, $act, $event, $viewer];
    }

    private function params(Role $venue, Role $act, array $extra = []): array
    {
        return ['subdomain' => $venue->subdomain, 'by' => 'p', 'ref' => UrlUtils::encodeId($act->id)] + $extra;
    }

    private function item(ParticipantBooking $booking, array $attrs): ParticipantBookingItem
    {
        $item = new ParticipantBookingItem($attrs);
        $item->participant_booking_id = $booking->id;
        $item->save();

        return $item;
    }

    /** A stored private file, as an upload leaves it. */
    private function storedFile(ParticipantBooking $booking, bool $viewersCanSee, string $label = 'Contract'): ParticipantBookingItem
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, "%PDF-1.4\n%%EOF");
        $path = ParticipantFiles::store($tmp, 'pdf');

        return $this->item($booking, ['kind' => 'file', 'label' => $label, 'path' => $path, 'mime' => 'application/pdf', 'original_name' => 'x.pdf', 'size' => 15, 'viewers_can_see' => $viewersCanSee]);
    }

    private function pdf(int $kilobytes = 0): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('rider.pdf', "%PDF-1.4\n".str_repeat('x', $kilobytes * 1024)."\n%%EOF");
    }

    public function test_a_viewer_can_change_nothing_and_cannot_open_an_unshared_file(): void
    {
        [$owner, $venue, $act, , $viewer] = $this->venueWithAct();
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $secret = $this->storedFile($booking, false);
        $shared = $this->storedFile($booking, true, 'Stage plot');

        $this->actingAs($viewer)->delete(route('participant_booking.clear', $this->params($venue, $act)))->assertForbidden();
        $this->actingAs($viewer)->postJson(route('participant_booking.add_item', $this->params($venue, $act)), ['kind' => 'link', 'label' => 'X', 'url' => 'https://x.test'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('participant_booking.update_item', $this->params($venue, $act, ['item' => UrlUtils::encodeId($secret->id)])), ['viewers_can_see' => 1])->assertForbidden();
        $this->actingAs($viewer)->post(route('participant_booking.act', $this->params($venue, $act, ['action' => 'hide'])))->assertForbidden();
        $this->actingAs($viewer)->post(route('participant_booking.act', $this->params($venue, $act, ['action' => 'unlink'])))->assertForbidden();

        $this->actingAs($viewer)->get(route('participant_booking.item', $this->params($venue, $act, ['item' => UrlUtils::encodeId($secret->id)])))->assertNotFound();
        $this->actingAs($viewer)->get(route('participant_booking.item', $this->params($venue, $act, ['item' => UrlUtils::encodeId($shared->id)])))->assertOk();

        $this->assertSame(1, ParticipantBooking::count());
        $this->assertFalse($secret->fresh()->viewers_can_see);
    }

    public function test_a_viewer_is_told_only_of_shared_files_in_the_list_and_the_coming_up_strip(): void
    {
        [$owner, $venue, $act, , $viewer] = $this->venueWithAct('Tonight Band', [
            'starts_at' => now('America/New_York')->setTime(20, 0)->setTimezone('UTC')->format('Y-m-d H:i:s'),
        ]);
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $this->item($booking, ['kind' => 'link', 'label' => 'Secret contract', 'url' => 'https://x.test/c', 'viewers_can_see' => false]);
        $this->item($booking, ['kind' => 'link', 'label' => 'Stage plot', 'url' => 'https://x.test/p', 'viewers_can_see' => true]);

        $row = ParticipantDirectory::page($venue, '', 'next', 1, false, true)['rows'][0];
        $this->assertSame(1, $row['files'], 'a viewer counts only what they may open');
        $this->assertSame(2, ParticipantDirectory::page($venue)['rows'][0]['files']);

        $html = $this->actingAs($viewer)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'participants']))->assertOk()->getContent();
        $this->assertStringContainsString('Stage plot', $html);
        $this->assertStringNotContainsString('Secret contract', $html);

        $html = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'participants']))->assertOk()->getContent();
        $this->assertStringContainsString('Secret contract', $html, 'an owner sees every file on the strip');
    }

    public function test_a_viewer_on_a_plan_without_teams_is_refused(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createFreeRole($owner, 'venue');
        $act = $this->placeholder('Act');
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id]);
        $event->roles()->attach($act->id, ['is_accepted' => null]);
        $viewer = $this->createOwner();
        $this->followRole($viewer, $venue, 'viewer');

        $this->actingAs($viewer)->get(route('participant_booking.show', $this->params($venue, $act)))->assertForbidden();
    }

    public function test_the_participant_itself_never_sees_the_booking(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $artist = $this->createOwner();
        $act = $this->createRole($artist, 'talent', ['name' => 'Real Band']);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id]);
        $event->roles()->attach($act->id, ['is_accepted' => true]);
        ParticipantBookings::forParticipant($venue, $act);

        $this->actingAs($artist)->get(route('participant_booking.show', $this->params($venue, $act)))->assertForbidden();
    }

    public function test_a_removed_team_member_loses_a_file_they_could_open(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $admin = $this->createOwner();
        $this->followRole($admin, $venue, 'admin');
        $file = $this->storedFile(ParticipantBookings::forParticipant($venue, $act), false);
        $url = route('participant_booking.item', $this->params($venue, $act, ['item' => UrlUtils::encodeId($file->id)]));

        $response = $this->actingAs($admin)->get($url)->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), 'a rider or a contract is not kept by the browser');
        $venue->users()->detach($admin->id);
        $this->actingAs($admin->fresh())->get($url)->assertForbidden();
    }

    public function test_files_stay_downloadable_after_a_downgrade_and_uploads_stop(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $file = $this->storedFile(ParticipantBookings::forParticipant($venue, $act), false);
        config(['app.hosted' => true]);
        $venue->forceFill(['plan_type' => 'free', 'plan_expires' => now()->subYear()->format('Y-m-d'), 'trial_ends_at' => null])->save();

        $this->actingAs($owner)->get(route('participant_booking.item', $this->params($venue, $act, ['item' => UrlUtils::encodeId($file->id)])))->assertOk();
        $this->actingAs($owner)->postJson(route('participant_booking.add_item', $this->params($venue, $act)), ['kind' => 'file', 'label' => 'Rider', 'file' => $this->pdf()])->assertForbidden();

        // The owner of a Free schedule is offered the plan by a link that is one well-formed tag:
        // a broken class attribute there stopped the files and photos from drawing at all.
        $card = $this->actingAs($owner)->get(route('participant_booking.show', $this->params($venue, $act)))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<a v-else class="ap-btn-sm [^"]*" :href="config\.subscribeUrl">/', $card));
        $this->assertStringNotContainsString('class=""', $card);
    }

    public function test_a_photo_over_the_limit_is_refused_and_never_resized(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $limitKb = (int) ceil(ParticipantFiles::maxUploadBytes() / 1024);
        $big = UploadedFile::fake()->create('huge.jpg', $limitKb + 10, 'image/jpeg');

        $this->actingAs($owner)->postJson(route('participant_booking.add_item', $this->params($venue, $act)), ['kind' => 'photo', 'file' => $big])
            ->assertStatus(422);
        $this->assertSame(0, ParticipantBookingItem::count());
    }

    public function test_old_office_files_and_documents_with_macros_are_refused(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $url = route('participant_booking.add_item', $this->params($venue, $act));

        $doc = UploadedFile::fake()->createWithContent('rider.doc', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 512));
        $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Rider', 'file' => $doc])->assertStatus(422);

        foreach ([false => 200, true => 422] as $macros => $status) {
            $path = tempnam(sys_get_temp_dir(), 'docx');
            $zip = new \ZipArchive;
            $zip->open($path, \ZipArchive::OVERWRITE);
            $zip->addFromString('[Content_Types].xml', '<Types><Override ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $zip->addFromString('word/document.xml', '<w:document/>');
            if ($macros) {
                $zip->addFromString('word/vbaProject.bin', 'macro');
            }
            $zip->close();
            $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Rider', 'file' => new UploadedFile($path, 'rider.docx', null, null, true)])
                ->assertStatus($status);
        }
    }

    public function test_the_storage_ceiling_and_demo_mode_refuse_uploads(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $url = route('participant_booking.add_item', $this->params($venue, $act));

        config(['app.hosted' => true]);
        $this->item(ParticipantBookings::forParticipant($venue, $act), ['kind' => 'link', 'label' => 'Old', 'url' => 'https://x.test', 'size' => ParticipantFiles::HOSTED_SCHEDULE_BYTES - 10]);
        $this->actingAs($owner)->postJson($url, ['kind' => 'file', 'label' => 'Rider', 'file' => $this->pdf(1)])->assertStatus(422);

        config(['app.hosted' => false]);
        $owner->forceFill(['email' => DemoService::DEMO_EMAIL])->save();
        $this->actingAs($owner->fresh())->postJson($url, ['kind' => 'file', 'label' => 'Rider', 'file' => $this->pdf()])->assertForbidden();
    }

    public function test_a_failed_write_saves_nothing(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->andReturn(false);
        $disk->shouldReceive('delete')->andReturn(true);
        Storage::shouldReceive('disk')->andReturn($disk);

        $this->actingAs($owner)->postJson(route('participant_booking.add_item', $this->params($venue, $act)), ['kind' => 'file', 'label' => 'Rider', 'file' => $this->pdf()])
            ->assertStatus(500);
        $this->assertSame(0, ParticipantBookingItem::count());
    }

    public function test_every_private_write_says_private_and_no_store(): void
    {
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('writeStream')->once()
            ->withArgs(fn ($path, $stream, $options) => $options === ['visibility' => 'private', 'CacheControl' => 'private, no-store'])
            ->andReturn(true);
        Storage::shouldReceive('disk')->andReturn($disk);

        $tmp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, '%PDF-1.4');
        $this->assertTrue(ParticipantFiles::isPrivatePath(ParticipantFiles::store($tmp, 'pdf')));
    }

    public function test_the_event_form_links_a_picked_booking_to_the_participant_its_row_became(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $booking = ParticipantBookings::createByName($venue, 'Picked Band');
        $booking->notes = 'Fee 300';
        $booking->save();

        // Renamed in the picker before the save, so only the posted key can link it (a name
        // matching the booking would link it on its own).
        $this->postCreateEvent($owner, $venue, [
            'members' => [ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($booking->id) => ['name' => 'Picked Band (Live)', 'email' => '', 'phone' => '']],
        ])->assertRedirect();

        $act = Role::where('type', 'talent')->where('name', 'Picked Band (Live)')->firstOrFail();
        $this->assertSame($act->id, $booking->fresh()->participant_id);
        $this->assertNull($act->email);
    }

    public function test_the_event_form_links_a_name_typed_again(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $booking = ParticipantBookings::createByName($venue, 'Typed Band');

        $this->postCreateEvent($owner, $venue, ['members' => ['new_1' => ['name' => 'Typed Band', 'email' => '', 'phone' => '']]])->assertRedirect();

        $this->assertNotNull($booking->fresh()->participant_id);
    }

    public function test_a_linked_booking_is_never_pointed_somewhere_else(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $other = $this->placeholder('Other');

        $this->assertFalse(ParticipantBookings::link($venue, $booking->id, $other->id));
        $this->assertSame($act->id, $booking->fresh()->participant_id);
    }

    public function test_a_schedule_merge_carries_bookings_and_logs_one_it_drops(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $duplicate = $this->placeholder('The Band');
        $kept = ParticipantBookings::forParticipant($venue, $act);
        // The duplicate's own booking about the act it is merged into has nowhere to go.
        $self = new ParticipantBooking(['name' => 'The Band']);
        $self->role_id = $duplicate->id;
        $self->participant_id = $act->id;
        $self->save();

        $controller = app(RoleMergeController::class);
        (fn ($source, $target) => $this->performMerge($source, $target))->call($controller, $duplicate, $act);

        $this->assertSame($act->id, $kept->fresh()->participant_id);
        $this->assertNull(ParticipantBooking::find($self->id));
        $this->assertTrue(AuditLog::where('action', 'schedule.participant_booking_clear')->where('model_id', $act->id)->exists());
    }

    public function test_clearing_and_removing_leave_a_trail(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $file = $this->storedFile($booking, false);

        $this->actingAs($owner)->deleteJson(route('participant_booking.delete_item', $this->params($venue, $act, ['item' => UrlUtils::encodeId($file->id)])))->assertOk();
        $this->actingAs($owner)->delete(route('participant_booking.clear', $this->params($venue, $act)))->assertRedirect();

        $this->assertTrue(AuditLog::where('action', 'schedule.participant_file_remove')->where('model_id', $venue->id)->exists());
        $this->assertTrue(AuditLog::where('action', 'schedule.participant_booking_clear')->where('model_id', $venue->id)->exists());
    }

    public function test_erasing_the_owners_account_purges_the_files(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $file = $this->storedFile(ParticipantBookings::forParticipant($venue, $act), false);

        app(AccountDeletionService::class)->prepare($owner);
        $owner->delete();

        $this->assertFalse(Storage::disk(config('filesystems.default'))->exists($file->path));
        $this->assertSame(0, ParticipantBooking::count());
    }

    public function test_paging_continues_the_order_and_search_spans_every_page(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        foreach (range(1, 35) as $i) {
            ParticipantBookings::createByName($venue, sprintf('Act %02d', $i));
        }

        $first = array_column(ParticipantDirectory::page($venue, '', 'name', 1)['rows'], 'name');
        $second = ParticipantDirectory::page($venue, '', 'name', 2);
        $this->assertCount(30, $first);
        $this->assertSame(['Act 31', 'Act 32', 'Act 33', 'Act 34', 'Act 35'], array_column($second['rows'], 'name'));
        $this->assertSame(2, $second['pages']);
        $this->assertSame(['Act 34'], array_column(ParticipantDirectory::page($venue, 'Act 34', 'name', 1)['rows'], 'name'));

        $html = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'participants', 'sort' => 'name', 'page' => 2]))->assertOk()->getContent();
        $this->assertStringContainsString('Act 35', $html);
        $this->assertStringNotContainsString('Act 01', $html);
    }

    public function test_a_booking_address_cannot_reach_a_participant_route(): void
    {
        [$owner, $venue] = $this->venueWithAct();

        $this->actingAs($owner)->get('/'.$venue->subdomain.'/participants/b/hide')->assertNotFound();
    }

    public function test_the_directory_per_schedule_type(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');

        // Another schedule's event the venue ACCEPTED counts; one waiting for its answer does not.
        $promoter = $this->createRole($this->createOwner(), 'talent', ['name' => 'Promoter']);
        $accepted = $this->createEvent($promoter, ['creator_role_id' => $promoter->id]);
        $accepted->roles()->attach($venue->id, ['is_accepted' => true]);
        $accepted->roles()->attach($this->placeholder('Accepted Act')->id, ['is_accepted' => null]);
        $pending = $this->createEvent($promoter, ['creator_role_id' => $promoter->id]);
        $pending->roles()->attach($venue->id, ['is_accepted' => null]);
        $pending->roles()->attach($this->placeholder('Pending Act')->id, ['is_accepted' => null]);

        // An appointment is named after its guest, never a participant here.
        $type = $this->createAppointmentType($venue);
        $appointment = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'appointment_type_id' => $type->id]);
        $appointment->roles()->attach($this->placeholder('Appointment Guest')->id, ['is_accepted' => null]);

        $names = array_column(ParticipantDirectory::page($venue)['rows'], 'name');
        $this->assertContains('Accepted Act', $names);
        $this->assertNotContains('Pending Act', $names);
        $this->assertNotContains('Appointment Guest', $names);
        // The event schedule that made its own night at the venue is that night's act.
        $this->assertContains('Promoter', $names);

        // An event schedule counts only the events it made: the promoter lists its own acts.
        $promoterNames = array_column(ParticipantDirectory::page($promoter)['rows'], 'name');
        $this->assertSame(['Accepted Act', 'Pending Act'], collect($promoterNames)->sort()->values()->all());
    }

    public function test_the_card_names_the_soonest_coming_event(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct('Busy Band', [
            'name' => 'Far night',
            'starts_at' => now()->addDays(40)->setTime(12, 0)->format('Y-m-d H:i:s'),
        ]);
        $soon = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'name' => 'Soon night', 'starts_at' => now()->addDays(3)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $soon->roles()->attach($act->id, ['is_accepted' => null]);

        $html = $this->actingAs($owner)->get(route('participant_booking.show', $this->params($venue, $act)))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/participant-sub mb-4">(.*?)<\/p>/s', $html, $line));
        $this->assertStringContainsString('Soon night', $line[1]);
        $this->assertStringNotContainsString('Far night', $line[1]);
    }

    public function test_names_are_text_on_the_card_and_the_coming_up_strip_and_never_reach_a_guest_page(): void
    {
        [$owner, $venue, $act, $event] = $this->venueWithAct('{{ 7*7 }}', [
            'starts_at' => now('America/New_York')->setTime(20, 0)->setTimezone('UTC')->format('Y-m-d H:i:s'),
        ]);
        $booking = ParticipantBookings::forParticipant($venue, $act);
        $booking->notes = 'PRIVATE-NOTE-123';
        $booking->promo_text = 'PRIVATE-PROMO-456';
        $booking->save();

        $card = $this->actingAs($owner)->get(route('participant_booking.show', $this->params($venue, $act)))->assertOk()->getContent();
        $this->assertStringNotContainsString('>49<', $card);
        $this->assertMatchesRegularExpression('/v-pre><bdi>\{\{ 7\*7 \}\}<\/bdi>/', $card);

        $tab = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => 'participants']))->assertOk()->getContent();
        $this->assertSame(2, substr_count($tab, '<bdi v-pre>{{ 7*7 }}</bdi>'), 'in the strip and in the list');

        auth()->logout();
        $page = $this->get($this->guestEventUrl($venue, $event))->getContent();
        $this->assertStringNotContainsString('PRIVATE-NOTE-123', $page);
        $this->assertStringNotContainsString('PRIVATE-PROMO-456', $page);
    }

    public function test_the_lineup_row_links_only_participants_on_the_list(): void
    {
        [$owner, $venue, $act, $event] = $this->venueWithAct();
        $links = ParticipantDirectory::bookingLinksForEvent($venue, $event->fresh());
        $this->assertArrayHasKey(UrlUtils::encodeId($act->id), $links);

        // Another schedule's event the venue has not accepted: no link, the card would 404.
        $promoter = $this->createRole($this->createOwner(), 'talent');
        $theirs = $this->createEvent($promoter, ['creator_role_id' => $promoter->id]);
        $theirs->roles()->attach($venue->id, ['is_accepted' => null]);
        $guest = $this->placeholder('Their Act');
        $theirs->roles()->attach($guest->id, ['is_accepted' => null]);
        $this->assertArrayNotHasKey(UrlUtils::encodeId($guest->id), ParticipantDirectory::bookingLinksForEvent($venue, $theirs->fresh()));
    }

    public function test_a_contact_refused_is_named_by_its_field_and_shown_on_its_row(): void
    {
        [$owner, $venue, $act] = $this->venueWithAct();
        $card = route('participant_booking.show', $this->params($venue, $act));

        $response = $this->actingAs($owner)->from($card)->post(route('participant_booking.save', $this->params($venue, $act)), [
            'contacts_submitted' => '1',
            'contacts' => ['1732800000000' => ['name' => 'Dana', 'email_address' => 'not-an-email']],
        ]);
        $response->assertSessionHasErrors('contacts.1732800000000.email_address');
        $message = session('errors')->first('contacts.1732800000000.email_address');
        $this->assertStringNotContainsString('1732800000000', $message);

        // A row posted as a string instead of fields is refused, not a 500.
        $this->actingAs($owner)->from($card)->post(route('participant_booking.save', $this->params($venue, $act)), [
            'contacts_submitted' => '1', 'contacts' => ['x'],
        ])->assertSessionHasErrors('contacts.0');
        $this->assertSame(0, DB::table('participant_booking_contacts')->count());
    }

    public function test_adding_from_the_dialog_fills_the_contact_the_public_page_shows(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $act = $this->placeholder('Shown Band');
        $act->forceFill(['email' => 'hello@shownband.test', 'show_email' => true])->save();
        $this->followRole($owner, $act);

        $this->actingAs($owner)->post(route('participant_booking.add', ['subdomain' => $venue->subdomain]), ['participant' => UrlUtils::encodeId($act->id)])->assertRedirect();

        $booking = ParticipantBooking::where('role_id', $venue->id)->where('participant_id', $act->id)->firstOrFail();
        $this->assertSame('hello@shownband.test', $booking->contacts()->first()?->email_address);
    }

    public function test_a_series_counts_by_its_next_date_and_not_when_declined(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $act = $this->placeholder('Weekly Act');
        $series = $this->createRecurringEvent($venue, ['creator_role_id' => $venue->id, 'starts_at' => now()->subMonths(6)->setTime(12, 0)->format('Y-m-d H:i:s')]);
        $series->roles()->attach($act->id, ['is_accepted' => null]);

        $row = collect(ParticipantDirectory::page($venue)['rows'])->firstWhere('name', 'Weekly Act');
        $this->assertNotNull($row['next']);
        $this->assertTrue($row['next']->isAfter(now()->subDay()), 'the next date, not the series\' first');
        $this->assertNull($row['last'], 'a series\' first date is not a "last played"');

        DB::table('event_role')->where('event_id', $series->id)->where('role_id', $act->id)->update(['is_accepted' => false]);
        $this->assertNull(collect(ParticipantDirectory::page($venue)['rows'])->firstWhere('name', 'Weekly Act'));
    }

    protected function tearDown(): void
    {
        \Mockery::close();
        parent::tearDown();
    }
}
