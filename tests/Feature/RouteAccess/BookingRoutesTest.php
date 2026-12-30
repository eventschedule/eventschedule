<?php

namespace Tests\Feature\RouteAccess;

use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Services\Appointments\AppointmentService;
use App\Services\Participants\ParticipantBookings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\RouteAccess\World;

/** What a schedule keeps about the people it books, and the appointments people book with it. */
class BookingRoutesTest extends RouteAccessTestCase
{
    protected function furnish(World $world): void
    {
        // An act that played here and is coming again, a booking of it with a contact and files, and a
        // booking made by name.
        $world->act = $this->createRole($this->createOwner(), 'talent', ['name' => $world->secret('act'), 'subdomain' => $world->name.'act']);
        $world->act->users()->detach();
        $this->followRole($world->owner, $world->act);
        $this->followRole($world->admin, $world->act);
        foreach ([$world->event, $world->gone = $this->createEvent($world->role, ['name' => 'Last spring', 'creator_role_id' => $world->role->id, 'starts_at' => now()->subMonths(3)->format('Y-m-d H:i:s')])] as $event) {
            $event->roles()->attach($world->act->id, ['is_accepted' => true]);
        }
        $world->booking = ParticipantBookings::forParticipant($world->role, $world->act);
        $world->booking->forceFill(['notes' => $world->secret('notes')])->save();
        (new ParticipantBookingContact)->forceFill(['participant_booking_id' => $world->booking->id, 'name' => $world->secret('agent'), 'email_address' => $world->secret('agent').'@people.dev', 'organisation' => $world->secret('agency')])->save();
        $world->byname = ParticipantBookings::createByName($world->role, $world->secret('byname'));

        Storage::disk(config('filesystems.default'))->put($path = 'participant-files/'.str_pad($world->name, 40, '0').'.pdf', $world->secret('contract'));
        foreach (['file' => false, 'shared' => true] as $as => $shown) {
            $world->{$as} = $item = new ParticipantBookingItem;
            $item->forceFill(['participant_booking_id' => $world->booking->id, 'kind' => 'file', 'label' => 'Contract', 'path' => $path, 'thumb_path' => $path, 'mime' => 'application/pdf', 'original_name' => 'contract.pdf', 'size' => 20, 'viewers_can_see' => $shown])->save();
        }

        $world->type = $this->createAppointmentType($world->role, ['name' => $world->secret('type'), 'weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']])]);
        $slots = app(AppointmentService::class)->availableSlots($world->type, Carbon::now($world->type->timezone())->addDays(5)->format('Y-m-d'), 1)['days'];
        [$first, $second] = array_column(reset($slots), 'utc');
        $world->otherSlot = $second;
        $world->appointment = app(AppointmentService::class)->book($world->type, $world->role, ['name' => $world->secret('guest'), 'email' => $world->secret('guest').'@people.dev', 'slot' => $first, 'guest_timezone' => 'America/New_York']);
    }

    public static function asks(): array
    {
        $act = fn (array $more = [], string $by = 'p') => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'by' => $by, 'ref' => $its->hash($by === 'p' ? 'act' : 'byname')]] + $more;
        $file = fn (string $which, array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'by' => 'p', 'ref' => $at->hash('act'), 'item' => $its->hash($which)]] + $more;
        $type = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('type')]] + $more;
        $booked = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'saleHash' => $its->hash('appointment')]] + $more;
        $fields = ['name' => 'Consultation', 'duration_minutes' => 45, 'location_type' => 'phone', 'weekly_windows' => json_encode(['1' => [['start' => '10:00', 'end' => '12:00']]]), 'is_active' => 1];

        return [
            'POST /{subdomain}/participants' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => ['name' => 'New act']],
            'POST /{subdomain}/participants/remove-past' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['participants' => [$its->hash('act')]], 'ignores' => true],
            'POST /{subdomain}/participants/{by}/{ref}' => $act(['with' => ['notes' => 'Changed', 'contacts_submitted' => 1, 'contacts' => [['name' => 'New agent']]]]),
            'DELETE /{subdomain}/participants/{by}/{ref}' => $act(),
            'POST /{subdomain}/participants/{by}/{ref}/{action}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'by' => 'p', 'ref' => $its->hash('act'), 'action' => 'hide']],
            'POST /{subdomain}/participants/{by}/{ref}/items' => $act(['with' => ['kind' => 'link', 'label' => 'Press kit', 'url' => 'https://example.com/kit']]),
            'POST /{subdomain}/participants/{by}/{ref}/items/{item}' => $file('file', ['with' => ['label' => 'Renamed', 'viewers_can_see' => 1]]),
            'DELETE /{subdomain}/participants/{by}/{ref}/items/{item}' => $file('file'),

            'POST /{subdomain}/appointments' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => $fields],
            'PUT /{subdomain}/appointments/{hash}' => $type(['with' => $fields]),
            'DELETE /{subdomain}/appointments/{hash}' => $type(),
            'POST /{subdomain}/appointments/{hash}/toggle' => $type(),
            'POST /{subdomain}/appointments/{hash}/duplicate' => $type(),
            'POST /{subdomain}/appointments/bookings/{saleHash}/cancel' => $booked(),
            'POST /{subdomain}/appointments/bookings/{saleHash}/reschedule' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'saleHash' => $its->hash('appointment')], 'with' => ['slot' => $its->otherSlot], 'json' => true],

            'GET /{subdomain}/participants/{by}/{ref}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'by' => 'p', 'ref' => $its->hash('act')], 'gives' => $its->secret('act')],
            // A viewer is given what an owner or admin ticked for them, and the other one below is not theirs.
            'GET /{subdomain}/participants/{by}/{ref}/items/{item}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'by' => 'p', 'ref' => $at->hash('act'), 'item' => $its->hash('shared')], 'gives' => $its->secret('contract')],
            'GET /{subdomain}/participants/{by}/{ref}/items/{item}/thumb' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub(), 'by' => 'p', 'ref' => $at->hash('act'), 'item' => $its->hash('file')], 'gives' => $its->secret('contract'),
                'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'rival', 'closed', 'closedViewer'],
            ],
            // A count: it posts the ticked rows and writes nothing.
            'POST /{subdomain}/participants/remove-past/count' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub()], 'with' => ['participants' => [$its->hash('act')]], 'gives' => '"participants":1', 'json' => true, 'no' => '"participants":0'],
            'GET /{subdomain}/appointments/bookings/{saleHash}/reschedule' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'saleHash' => $its->hash('appointment')], 'gives' => $its->secret('type')],
            'GET /{subdomain}/appointments/bookings/{saleHash}/reschedule/slots' => $booked(['gives' => '"days"']),
        ];
    }

    /** The page a viewer may open keeps the contacts and the notes to the people who run the schedule. */
    public function test_a_viewer_reads_no_contact_and_no_note(): void
    {
        Storage::fake(config('filesystems.default'));
        $world = new World('alder');
        foreach (['owner', 'admin', 'viewer'] as $who) {
            $world->{$who} = $this->createOwner();
        }
        $world->role = $this->createRole($world->owner, 'venue', ['subdomain' => 'aldervenue']);
        $this->followRole($world->admin, $world->role, 'admin');
        $this->followRole($world->viewer, $world->role, 'viewer');
        $world->event = $this->createEvent($world->role, ['creator_role_id' => $world->role->id]);
        $this->furnish($world);
        $url = "/{$world->sub()}/participants/p/{$world->hash('act')}";

        foreach (['agent', 'agency', 'notes'] as $what) {
            $this->actingAs($world->admin->fresh())->get($url)->assertOk()->assertSee($world->secret($what));
            $this->actingAs($world->viewer->fresh())->get($url)->assertOk()->assertDontSee($world->secret($what));
        }
    }
}
