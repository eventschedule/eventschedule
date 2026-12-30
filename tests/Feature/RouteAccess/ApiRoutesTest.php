<?php

namespace Tests\Feature\RouteAccess;

use App\Models\EventComment;
use App\Models\EventFeedback;
use App\Models\Webhook;
use App\Services\Appointments\AppointmentService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Tests\Support\RouteAccess\World;

/** The API: the same people, each with a key of their own. A key gives what its account may do and no more. */
class ApiRoutesTest extends RouteAccessTestCase
{
    protected function furnish(World $world): void
    {
        $world->group = $world->role->groups()->create(['name' => $world->secret('stage'), 'slug' => 'stage']);
        // Nobody bought this one, so it can be deleted.
        $world->bare = $this->createEvent($world->role, ['name' => $world->secret('bare'), 'creator_role_id' => $world->role->id, 'user_id' => $world->removed->id]);
        $world->past = $this->createEvent($world->role, ['name' => 'Last night', 'creator_role_id' => $world->role->id, 'tickets_enabled' => true, 'starts_at' => now()->subDays(2)->format('Y-m-d H:i:s')]);
        $sale = $this->createSale($world->past, $world->role, ['name' => $world->secret('critic'), 'email' => $world->secret('critic').'@people.dev'], $this->createTicket($world->past, ['price' => 10]));
        EventFeedback::create(['event_id' => $world->past->id, 'sale_id' => $sale->id, 'event_date' => $sale->event_date, 'rating' => 5, 'comment' => $world->secret('praise')]);
        EventComment::create(['event_id' => $world->past->id, 'user_id' => $world->follower->id, 'comment' => $world->secret('fan'), 'is_approved' => true]);

        $world->type = $this->createAppointmentType($world->role, ['name' => $world->secret('type'), 'weekly_windows' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']])]);
        $slots = app(AppointmentService::class)->availableSlots($world->type, Carbon::now($world->type->timezone())->addDays(5)->format('Y-m-d'), 1)['days'];
        $world->slot = array_column(reset($slots), 'utc')[0];

        $world->hook = (new Webhook)->forceFill(['user_id' => $world->owner->id, 'url' => 'https://'.$world->secret('hook').'.dev/in', 'secret' => 'shh', 'is_active' => true, 'event_types' => null]);
        $world->hook->save();
    }

    public static function asks(): array
    {
        $schedule = fn (array $more = []) => fn (World $at) => ['to' => ['subdomain' => $at->sub()]] + $more;
        $group = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'group_id' => $its->hash('group')]] + $more;
        $event = fn (string $what, array $more = []) => fn (World $at, World $its) => ['to' => ['id' => $its->hash($what), 'event_id' => $its->hash($what)]] + $more;
        $sale = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['id' => $its->hash('sale')]] + $more;
        $type = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['id' => $its->hash('type')]] + $more;
        $own = fn (string $secret) => fn (World $at, World $its) => ['mine' => true, 'gives' => $its->secret($secret)];

        return [
            'GET /api/schedules' => fn (World $at, World $its) => ['mine' => true, 'gives' => $its->sub()],
            'GET /api/schedules/{subdomain}' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'gives' => $at->secret('stage')],
            'POST /api/schedules' => fn () => ['with' => ['name' => 'New', 'type' => 'venue']],
            'PUT /api/schedules/{subdomain}' => $schedule(['with' => ['name' => 'Renamed']]),
            'DELETE /api/schedules/{subdomain}' => $schedule(),

            'GET /api/schedules/{subdomain}/groups' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'gives' => $at->secret('stage')],
            'POST /api/schedules/{subdomain}/groups' => $schedule(['with' => ['name' => 'New']]),
            'PUT /api/schedules/{subdomain}/groups/{group_id}' => $group(['with' => ['name' => 'Renamed']]),
            'DELETE /api/schedules/{subdomain}/groups/{group_id}' => $group(),

            'GET /api/events' => $own('bare'),
            'GET /api/events/{id}' => fn (World $at, World $its) => ['to' => ['id' => $its->hash('bare')], 'gives' => $its->secret('bare')],
            'POST /api/events/{subdomain}' => $schedule(['with' => ['name' => 'New', 'starts_at' => now()->addDays(9)->format('Y-m-d H:i:s')]]),
            'PUT /api/events/{id}' => $event('event', ['with' => ['name' => 'Renamed']]),
            'DELETE /api/events/{id}' => $event('bare', ['also' => ['billed']]),
            'POST /api/events/{id}/cancel' => $event('event', ['also' => ['billed']]),
            'POST /api/events/{id}/restore' => fn (World $at, World $its) => ['to' => ['id' => $its->hash('event')], 'also' => ['billed'], 'first' => fn () => $its->event->newQuery()->whereKey($its->event->id)->update(['is_cancelled' => true])],
            'POST /api/events/flyer/{event_id}' => fn (World $at, World $its) => ['to' => ['event_id' => $its->hash('event')], 'files' => ['flyer_image' => UploadedFile::fake()->image('f.png', 40, 40)]],

            'GET /api/feedback' => $own('praise'),
            'GET /api/fan-content' => $own('fan'),

            'GET /api/sales' => $own('buyer'),
            'GET /api/sales/{id}' => fn (World $at, World $its) => ['to' => ['id' => $its->hash('sale')], 'gives' => $its->secret('buyer')],
            'POST /api/sales' => fn (World $at, World $its) => ['with' => ['event_id' => $its->hash('event'), 'event_date' => $its->sale->event_date, 'name' => 'New', 'email' => 'new@people.dev', 'tickets' => [$its->hash('ticket') => 1]]],
            'PUT /api/sales/{id}' => $sale(['with' => ['action' => 'cancel']]),
            'DELETE /api/sales/{id}' => $sale(),

            'GET /api/schedules/{subdomain}/appointment-types' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'gives' => $at->secret('type')],
            'GET /api/appointment-types/{id}/slots' => $type(['gives' => 'appointment_type_id']),
            'POST /api/appointment-types/{id}/bookings' => fn (World $at, World $its) => ['to' => ['id' => $its->hash('type')], 'with' => ['slot' => $its->slot, 'name' => 'New', 'email' => 'new@people.dev']],

            'GET /api/webhooks' => fn (World $at, World $its) => ['mine' => true, 'gives' => $its->secret('hook'), 'may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'admin', 'rival']],
            'POST /api/webhooks' => fn () => ['with' => ['url' => 'https://1.1.1.1/in'], 'may' => ['owner', 'admin']],
            'DELETE /api/webhooks/{id}' => fn (World $at, World $its) => ['to' => ['id' => $its->hash('hook')], 'may' => ['owner'], 'not' => ['guest', 'stranger', 'follower', 'viewer', 'removed', 'admin', 'rival']],
        ];
    }
}
