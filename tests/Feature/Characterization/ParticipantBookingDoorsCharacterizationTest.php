<?php

namespace Tests\Feature\Characterization;

use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Participants\ParticipantBookings;
use App\Services\Participants\ParticipantFiles;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What each press on a participant's card writes: the text and the contacts, hiding, a link, a
 * file, a photo, its label and who may see it. Written before the writes left
 * ParticipantBookingController; who may press is ParticipantBookingsGuardsTest's.
 */
class ParticipantBookingDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $venue;

    private Role $act;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));

        $this->owner = $this->createOwner();
        $this->venue = $this->createRole($this->owner, 'venue');
        $this->act = $this->createRole($this->createOwner(), 'talent', ['name' => 'The Band']);
        $this->act->forceFill(['email' => 'band@band.test', 'show_email' => true])->saveQuietly();
        $this->createEvent($this->venue, ['creator_role_id' => $this->venue->id])->roles()->attach($this->act->id, ['is_accepted' => null]);

        $this->actingAs($this->owner);
    }

    private function url(string $name, array $extra = [], ?ParticipantBooking $byName = null): string
    {
        return route('participant_booking.'.$name, [
            'subdomain' => $this->venue->subdomain,
            'by' => $byName ? 'b' : 'p',
            'ref' => UrlUtils::encodeId($byName ? $byName->id : $this->act->id),
        ] + $extra);
    }

    private function booking(): ParticipantBooking
    {
        return ParticipantBooking::where('role_id', $this->venue->id)->where('participant_id', $this->act->id)->sole();
    }

    private function addLink(string $label = 'Press kit')
    {
        return $this->postJson($this->url('add_item'), ['kind' => 'link', 'label' => $label, 'url' => 'https://files.test/kit']);
    }

    public function test_a_first_save_makes_the_booking_from_what_was_posted_and_nothing_else(): void
    {
        $this->post($this->url('save'), [
            'contacts_submitted' => '1',
            'contacts' => [
                '1700' => ['label' => ' Agent ', 'name' => 'Dana'],
                '1701' => ['label' => '  ', 'name' => ''],
                '1702' => ['organisation' => 'Big Agency', 'participant_booking_id' => 99],
            ],
            'notes' => '  Fee 500 ',
            'promo_text' => '   ',
        ])->assertRedirect($this->url('show'))->assertSessionHas('message', __('messages.participant_booking_saved'));

        $booking = $this->booking();
        $this->assertSame(['The Band', 'Fee 500', null], [$booking->name, $booking->notes, $booking->promo_text]);
        // An empty row is not a contact, and the public address is not added to what was posted.
        $this->assertSame([['Agent', 'Dana', null, 0], [null, null, 'Big Agency', 1]],
            $booking->contacts->map(fn ($contact) => [$contact->label, $contact->name, $contact->organisation, $contact->position])->all());
    }

    public function test_a_save_that_carried_no_contacts_keeps_them_and_one_that_did_replaces_them(): void
    {
        $booking = ParticipantBookings::forParticipant($this->venue, $this->act);
        $this->assertSame(1, $booking->contacts()->count());
        $booking->forceFill(['name' => 'An old name', 'hidden_at' => now()])->save();

        $this->post($this->url('save'), ['notes' => 'x'])->assertRedirect();
        $this->assertSame(1, $booking->contacts()->count());
        $this->assertSame('The Band', $booking->fresh()->name);
        $this->assertNotNull($booking->fresh()->hidden_at);

        $this->post($this->url('save'), ['contacts_submitted' => '1'])->assertRedirect();
        $this->assertSame(0, $booking->contacts()->count());
        $this->assertNull($booking->fresh()->notes);
        $this->assertSame(1, ParticipantBooking::count());
    }

    /** What another schedule keeps about the same act is that schedule's: neither read nor written here. */
    public function test_another_schedules_booking_of_the_same_act_is_left_alone(): void
    {
        $elsewhere = $this->createRole($this->createOwner(), 'venue');
        $theirs = ParticipantBookings::forParticipant($elsewhere, $this->act);
        $theirs->update(['notes' => 'Their fee']);

        $this->post($this->url('save'), ['notes' => 'Our fee'])->assertSessionHas('message', __('messages.participant_booking_saved'));

        $this->assertSame(['Their fee', 'Our fee'], [$theirs->fresh()->notes, $this->booking()->notes]);
    }

    public function test_a_booking_made_by_name_keeps_its_name(): void
    {
        $booking = ParticipantBookings::createByName($this->venue, 'Not on yet');

        $this->post($this->url('save', [], $booking), ['notes' => 'Ask in May'])->assertRedirect($this->url('show', [], $booking));

        $this->assertSame(['Not on yet', 'Ask in May', null], [$booking->fresh()->name, $booking->fresh()->notes, $booking->fresh()->participant_id]);
    }

    public function test_hiding_somebody_with_no_details_makes_the_row_that_remembers_it(): void
    {
        $this->post($this->url('act', ['action' => 'hide']))
            ->assertRedirect(route('role.view_admin', ['subdomain' => $this->venue->subdomain, 'tab' => 'participants']))
            ->assertSessionHas('message', __('messages.participant_booking_hidden'));
        $this->assertNotNull($this->booking()->hidden_at);
        $this->assertSame('band@band.test', $this->booking()->contacts()->sole()->email_address);

        $this->post($this->url('act', ['action' => 'unhide']))
            ->assertRedirect($this->url('show'))->assertSessionHas('message', __('messages.participant_booking_shown'));
        $this->assertNull($this->booking()->hidden_at);
    }

    public function test_a_link_is_kept_for_the_team_alone_until_it_is_shared(): void
    {
        $this->addLink(' Press kit ')->assertOk()->assertJsonPath('item.label', 'Press kit')->assertJsonPath('item.viewers_can_see', false);
        $this->addLink('Second')->assertOk();

        // The first thing added makes the booking, with the contact the public page shows.
        $this->assertSame(1, $this->booking()->contacts()->count());
        $this->assertSame([['link', 'Press kit', 'https://files.test/kit', false, 0], ['link', 'Second', 'https://files.test/kit', false, 1]],
            $this->booking()->items->map(fn ($item) => [$item->kind, $item->label, $item->url, $item->viewers_can_see, $item->position])->all());

        $item = UrlUtils::encodeId($this->booking()->items[0]->id);
        $this->postJson($this->url('update_item', ['item' => $item]), ['viewers_can_see' => '1'])
            ->assertOk()->assertJsonPath('item.viewers_can_see', true)->assertJsonPath('item.label', 'Press kit');
        $this->postJson($this->url('update_item', ['item' => $item]), ['label' => ' New name '])
            ->assertOk()->assertJsonPath('item.viewers_can_see', true)->assertJsonPath('item.label', 'New name');
        foreach (['  ', str_repeat('x', 101)] as $label) {
            $this->postJson($this->url('update_item', ['item' => $item]), ['label' => $label, 'viewers_can_see' => '0'])
                ->assertStatus(422)->assertJsonPath('error', __('messages.participant_booking_label_required'));
        }
        $this->assertTrue($this->booking()->items[0]->viewers_can_see);

        $this->deleteJson($this->url('delete_item', ['item' => $item]))->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame(['Second'], $this->booking()->items->pluck('label')->all());
        // Taking a link away is not in the trail: only a file is.
        $this->assertDatabaseMissing('audit_logs', ['action' => 'schedule.participant_file_remove']);
    }

    public function test_a_photo_is_shown_to_the_team_and_has_no_label(): void
    {
        $this->postJson($this->url('add_item'), ['kind' => 'photo', 'label' => 'Ignored', 'file' => UploadedFile::fake()->image("Tour/20:26\x07.png", 40, 30)])
            ->assertOk()->assertJsonPath('item.viewers_can_see', true)->assertJsonPath('item.label', '');

        $photo = ParticipantBookingItem::sole();
        $this->assertSame([null, 'image/png', 40, 30, true], [$photo->label, $photo->mime, $photo->width, $photo->height, $photo->viewers_can_see]);
        $this->assertStringEndsWith('.png', $photo->original_name);
        $this->assertGreaterThan(0, $photo->size);
        Storage::disk(config('filesystems.default'))->assertExists([$photo->path, $photo->thumb_path]);

        $this->postJson($this->url('update_item', ['item' => UrlUtils::encodeId($photo->id)]), ['label' => 'x', 'viewers_can_see' => '0'])->assertOk();
        $this->assertSame([null, true], [$photo->fresh()->label, $photo->fresh()->viewers_can_see]);
    }

    /** A photo that could not be written down leaves neither itself nor its small copy on the disk. */
    public function test_a_file_that_is_not_kept_leaves_nothing_behind(): void
    {
        $stored = [];
        ParticipantBookingItem::creating(function () use (&$stored) {
            $stored = Storage::disk(config('filesystems.default'))->allFiles();
            throw new \RuntimeException('no room');
        });

        $this->postJson($this->url('add_item'), ['kind' => 'photo', 'file' => UploadedFile::fake()->image('a.png', 40, 30)])->assertServerError();

        $this->assertCount(2, $stored);
        $this->assertSame([], Storage::disk(config('filesystems.default'))->allFiles());
    }

    public function test_there_is_room_for_so_many_and_photos_are_counted_apart(): void
    {
        $this->addLink()->assertOk();
        $booking = $this->booking();
        foreach (range(2, ParticipantBookingItem::MAX_FILES_AND_LINKS) as $n) {
            $booking->items()->make(['kind' => 'link', 'label' => "L{$n}", 'url' => 'https://x.test'])->save();
        }

        $this->addLink()->assertStatus(422)->assertJsonPath('error', __('messages.participant_booking_too_many', ['count' => ParticipantBookingItem::MAX_FILES_AND_LINKS]));
        $this->postJson($this->url('add_item'), ['kind' => 'photo', 'file' => UploadedFile::fake()->image('a.jpg', 20, 20)])->assertOk();
        $this->assertSame(0, ParticipantBookingItem::where('kind', 'photo')->value('position'));
    }

    public function test_what_is_not_an_item_is_refused_and_makes_no_booking(): void
    {
        $this->postJson($this->url('add_item'), ['kind' => 'note', 'label' => 'x'])->assertStatus(422)->assertJsonPath('error', __('messages.participant_booking_invalid_request'));
        $this->postJson($this->url('add_item'), ['kind' => 'link', 'label' => ' ', 'url' => 'https://x.test'])->assertStatus(422);
        $this->postJson($this->url('add_item'), ['kind' => 'link', 'label' => 'x', 'url' => 'ftp://x.test'])->assertStatus(422)->assertJsonPath('error', __('messages.participant_booking_link_invalid'));
        $this->postJson($this->url('add_item'), ['kind' => 'file', 'label' => 'x'])->assertStatus(422)
            ->assertJsonPath('error', __('messages.participant_booking_too_large', ['size' => round(ParticipantFiles::maxUploadBytes() / 1048576, 1).' MB']));

        $this->assertSame(0, ParticipantBooking::count());
        $this->assertSame(0, ParticipantBookingContact::count());
    }

    /** Save pressed twice on somebody with no details yet: both are saved, into one booking. */
    public function test_two_first_saves_at_once_are_both_kept_in_one_booking(): void
    {
        $other = false;
        DB::listen(function ($query) use (&$other) {
            if (! $other && str_ends_with($query->sql, 'for update')) {
                $other = true;
                ParticipantBookings::forParticipant($this->venue, $this->act)->update(['promo_text' => 'The first press']);
            }
        });

        $this->post($this->url('save'), ['notes' => 'The second press'])->assertSessionHas('message', __('messages.participant_booking_saved'));

        $this->assertTrue($other, 'nothing was locked');
        $this->assertSame('The second press', $this->booking()->notes);
    }
}
