<?php

namespace Tests\Feature\RouteAccess;

use App\Models\Event;
use App\Models\EventPoll;
use App\Models\EventTemplate;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteAccess\World;

/** Who may use the routes about one event: its life, its place on a schedule, its polls and its template. */
class EventRoutesTest extends RouteAccessTestCase
{
    protected function furnish(World $world): void
    {
        $world->draft = $this->createEvent($world->role, ['name' => 'Draft', 'user_id' => $world->removed->id, 'creator_role_id' => $world->role->id, 'is_draft' => true]);
        $world->request = $this->createEvent($world->role, ['name' => 'Request', 'user_id' => $world->follower->id, 'is_accepted' => null]);
        DB::table('event_role')->where('event_id', $world->request->id)->update(['is_accepted' => null]);
        $world->elsewhere = $this->createEvent($world->talent, ['name' => 'Elsewhere', 'creator_role_id' => $world->talent->id]);
        $world->poll = EventPoll::create(['event_id' => $world->event->id, 'question' => 'Encore?', 'options' => ['Yes', 'No'], 'pending_options' => [['label' => 'Maybe', 'user_id' => $world->follower->id]], 'allow_user_options' => true, 'is_active' => true]);
        // An act the event was put on before anybody ran it.
        $world->late = $this->createRole($this->createOwner(), 'talent', ['name' => 'Late']);
        $world->event->roles()->attach($world->late->id, ['is_accepted' => true]);
        DB::table('event_role')->where('role_id', $world->late->id)->update(['gives_rights' => 0]);
        $world->template = EventTemplate::create(['role_id' => $world->role->id, 'user_id' => $world->removed->id, 'name' => 'Usual', 'template_data' => ['event' => ['name' => $world->secret('template')]]]);
    }

    public static function asks(): array
    {
        $event = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('event')]] + $more;
        $poll = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash('event'), 'poll_hash' => $its->hash('poll')]] + $more;
        $template = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('template')]] + $more;
        $request = fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('request')]];

        return [
            'DELETE /{subdomain}/delete-event/{hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('draft')], 'also' => ['billed']],
            'POST /{subdomain}/cancel-event/{hash}' => $event(['also' => ['billed'], 'with' => ['notify_attendees' => 1, 'notify_message' => 'Sorry']]),
            'POST /{subdomain}/restore-event/{hash}' => fn (World $at, World $its) => $event(['also' => ['billed'], 'first' => fn () => Event::whereKey($its->event->id)->update(['is_cancelled' => true])])($at, $its),
            'POST /{subdomain}/publish-event/{hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('draft')]],

            'POST /{subdomain}/requests/accept-event/{hash}' => $request,
            'POST /{subdomain}/requests/decline-event/{hash}' => $request,
            'POST /{subdomain}/give-access/{hash}/{schedule_hash}' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('event'), 'schedule_hash' => $its->hash('late')],
                'also' => ['billed'],
            ],
            'POST /{subdomain}/requests/accept-all' => fn (World $at) => ['to' => ['subdomain' => $at->sub()]],
            'DELETE /{subdomain}/uncurate-event/{hash}' => fn (World $at, World $its) => [
                'to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('event')],
                // Taking it off one's own list is the lister's right; the event is left as it was.
                'ignores' => true,
            ],

            'POST /{subdomain}/save-as-template/{hash}' => $event(['with' => ['name' => 'Usual']]),
            'PUT /{subdomain}/templates/{hash}' => $template(['with' => ['name' => 'Renamed']]),
            'DELETE /{subdomain}/templates/{hash}' => $template(),

            'POST /{subdomain}/polls/{event_hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'event_hash' => $its->hash('event')], 'with' => ['question' => 'Which song?', 'options' => ['One', 'Two']]],
            'PUT /{subdomain}/polls/{event_hash}/{poll_hash}' => $poll(['with' => ['question' => 'Which song?', 'options' => ['One', 'Two']]]),
            'DELETE /{subdomain}/polls/{event_hash}/{poll_hash}' => $poll(),
            'POST /{subdomain}/polls/{event_hash}/{poll_hash}/toggle' => $poll(),
            'POST /{subdomain}/polls/{event_hash}/{poll_hash}/approve-option' => $poll(['with' => ['option_index' => 0]]),
            'POST /{subdomain}/polls/{event_hash}/{poll_hash}/reject-option' => $poll(['with' => ['option_index' => 0]]),
        ];
    }
}
