<?php

namespace Tests\Feature;

use App\Http\Middleware\CacheableMarketingResponse;
use App\Models\Event;
use App\Models\User;
use App\Services\Events\AgendaHandoff;
use App\Services\Events\ToolHandoff;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Publish as a live event" on the free agenda maker (/event-agenda-maker): the tool posts the
 * agenda, the server keeps it two hours under a token (AgendaHandoff), and the address it answers
 * with leads a signed-in person to a filled event form and anybody else through sign-up and their
 * first schedule to the same form. The token is the only thing in any address.
 */
class AgendaMakerPublishTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function agenda(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Community Planning Morning',
            'date' => '2027-05-08',
            'days' => 1,
            'layout' => 'agenda',
            'items' => [
                ['day' => 1, 'start' => '09:00', 'duration' => 30, 'title' => 'Doors open', 'who' => '', 'where' => 'Front hall', 'note' => ''],
                ['day' => 1, 'start' => null, 'duration' => 45, 'title' => 'What the neighborhood asked for', 'who' => 'Priya Shah', 'where' => 'Main room', 'note' => 'Slides on the shared drive'],
                ['day' => 1, 'start' => null, 'duration' => 15, 'title' => 'Break', 'who' => '', 'where' => '', 'note' => ''],
            ],
        ], $overrides);
    }

    private function publish(array $payload = []): string
    {
        $url = $this->postJson(route('agenda_maker.publish'), $payload ?: $this->agenda())
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('url');

        $this->assertMatchesRegularExpression('~/agenda-maker/start/[A-Za-z0-9]{40}$~', $url);
        $this->assertStringNotContainsString('Doors', $url, 'the agenda itself never rides in an address');

        return substr($url, -40);
    }

    /** The EventEditConfig island's parts, as the form's Agenda tab starts from them. */
    private function formParts(string $html): array
    {
        $this->assertMatchesRegularExpression('/eventParts: (\[.*\]),\n/', $html);
        preg_match('/eventParts: (\[.*\]),\n/', $html, $m);

        return json_decode($m[1], true);
    }

    private function hiddenValue(string $html, string $name): string
    {
        preg_match('/<input type="hidden" name="'.$name.'" id="'.$name.'" value="([^"]*)"/', $html, $m);

        return html_entity_decode($m[1] ?? '', ENT_QUOTES);
    }

    // ---- The endpoint ------------------------------------------------------------------------

    public function test_publish_keeps_the_agenda_and_answers_with_an_app_address(): void
    {
        $token = $this->publish();

        $kept = AgendaHandoff::find($token);
        $this->assertSame('Community Planning Morning', $kept['name']);
        $this->assertCount(3, $kept['items']);
        $this->assertSame('Priya Shah', $kept['items'][1]['who']);
    }

    public function test_publish_is_a_post_and_the_start_address_a_get(): void
    {
        // A GET of the publish address reaches no handler of it (a schedule catch-all answers 404).
        $this->assertContains($this->get('/event-agenda-maker/publish')->status(), [404, 405]);
        $this->assertSame(['POST'], Route::getRoutes()->getByName('agenda_maker.publish')->methods());
        $this->post('/agenda-maker/start/'.str_repeat('a', 40))->assertStatus(405);
    }

    /** The marketing page is cached without a token, so the post cannot carry one. */
    public function test_publish_needs_no_csrf_token_and_starts_no_session(): void
    {
        $route = Route::getRoutes()->getByName('agenda_maker.publish');
        $this->assertContains(ValidateCsrfToken::class, $route->excludedMiddleware());
        $this->assertContains('agenda_maker.publish', CacheableMarketingResponse::STATELESS_ROUTES);
    }

    public function test_publish_refuses_what_the_tool_would_never_send(): void
    {
        $cases = [
            'date' => ['date' => '08/05/2027'],
            'days' => ['days' => 15],
            'items' => ['items' => []],
            'items.0.start' => ['items' => [['day' => 1, 'start' => '25:00', 'title' => 'A']]],
            'items.0.title' => ['items' => [['day' => 1, 'title' => str_repeat('a', 201)]]],
            'items.0.note' => ['items' => [['day' => 1, 'title' => 'A', 'note' => str_repeat('a', 1001)]]],
            'items.0.duration' => ['items' => [['day' => 1, 'title' => 'A', 'duration' => 2000]]],
        ];
        foreach ($cases as $field => $override) {
            $this->postJson(route('agenda_maker.publish'), $this->agenda($override))
                ->assertStatus(422)
                ->assertJsonValidationErrors($field);
        }

        $tooMany = array_fill(0, AgendaHandoff::MAX_ITEMS + 1, ['day' => 1, 'title' => 'A']);
        $this->postJson(route('agenda_maker.publish'), $this->agenda(['items' => $tooMany]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        // Rows, and none with a name: nothing to make agenda parts of.
        $this->postJson(route('agenda_maker.publish'), $this->agenda(['items' => [['day' => 1, 'start' => '09:00', 'duration' => 30, 'title' => '']]]))
            ->assertStatus(422)
            ->assertJsonMissing(['url']);
    }

    public function test_publish_refuses_an_oversized_body_before_reading_it(): void
    {
        $this->postJson(route('agenda_maker.publish'), $this->agenda(['name' => str_repeat('x', AgendaHandoff::MAX_BYTES)]))
            ->assertStatus(413)
            ->assertJsonMissing(['url']);
    }

    public function test_the_honeypot_stops_a_bot(): void
    {
        $this->postJson(route('agenda_maker.publish'), $this->agenda(['website' => 'https://spam.example']))
            ->assertStatus(422)
            ->assertJsonMissing(['url']);
    }

    public function test_publish_is_limited_per_visitor(): void
    {
        for ($i = 0; $i < AgendaHandoff::PER_HOUR; $i++) {
            $this->postJson(route('agenda_maker.publish'), $this->agenda())->assertOk();
        }

        $this->postJson(route('agenda_maker.publish'), $this->agenda())->assertStatus(429)->assertJsonMissing(['url']);
    }

    public function test_a_token_is_kept_two_hours(): void
    {
        $token = $this->publish();

        $this->travel(AgendaHandoff::TTL_MINUTES - 1)->minutes();
        $this->assertNotNull(AgendaHandoff::find($token));

        $this->travel(2)->minutes();
        $this->assertNull(AgendaHandoff::find($token));
    }

    // ---- Signed in -------------------------------------------------------------------------

    /**
     * "Nobody runs this schedule" is ! hasRealOwner(), never ! isClaimed() (CLAUDE.md): on hosted every
     * change of email clears the schedule's stamp, and its owner was sent to make a second schedule.
     */
    public function test_the_owner_of_a_schedule_whose_email_is_unverified_is_sent_to_its_form(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['email_verified_at' => null]);
        $token = $this->publish();

        $this->actingAs($owner)->get('/agenda-maker/start/'.$token)
            ->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]));
    }

    public function test_signed_in_it_opens_the_event_form_filled_in(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'Europe/London']);
        $token = $this->publish();

        $this->actingAs($owner)->get('/agenda-maker/start/'.$token)
            ->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]));

        $html = $this->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]))
            ->assertOk()
            ->assertSee('value="Community Planning Morning"', false)
            ->assertSee('data-handoff-guide="agenda"', false)
            ->assertSee(__('messages.agenda_guide_step_where'))
            ->assertSee(__('messages.agenda_guide_step_tickets'))
            ->assertDontSee('data-agenda-guide-days', false)
            ->getContent();

        // 9:00 to 10:30 on May 8, in the schedule's own clock.
        $this->assertSame('2027-05-08 09:00:00', $this->hiddenValue($html, 'starts_at'));
        $this->assertSame('1.5', $this->hiddenValue($html, 'duration'));
        $this->assertStringContainsString('handoffGuide: true', $html);

        $parts = $this->formParts($html);
        $this->assertSame(['Doors open', 'What the neighborhood asked for', 'Break'], array_column($parts, 'name'));
        $this->assertSame(['09:00', '09:30', '10:15'], array_column($parts, 'start_time'));
        $this->assertSame(['09:30', '10:15', '10:30'], array_column($parts, 'end_time'));
        $this->assertSame("Priya Shah, Main room\n\nSlides on the shared drive", $parts[1]['description']);
        $this->assertSame('Front hall', $parts[0]['description']);
    }

    public function test_the_filled_form_saves_an_event_with_the_agenda(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'America/New_York']);
        $token = $this->publish();

        $html = $this->actingAs($owner)
            ->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]))
            ->assertOk()->getContent();

        $this->post(route('event.store', ['subdomain' => $role->subdomain]), [
            'name' => 'Community Planning Morning',
            'starts_at' => $this->hiddenValue($html, 'starts_at'),
            'duration' => $this->hiddenValue($html, 'duration'),
            'schedule_type' => 'one_time',
            'agenda_show_times' => '1',
            'event_parts' => array_map(fn ($part) => array_intersect_key($part, array_flip(['id', 'name', 'description', 'start_time', 'end_time'])), $this->formParts($html)),
        ])->assertRedirect();

        $event = Event::where('name', 'Community Planning Morning')->firstOrFail();
        $this->assertSame('2027-05-08 13:00:00', $event->getAttributes()['starts_at'], 'nine in New York, kept in UTC');
        $this->assertEquals(1.5, $event->duration);
        $this->assertSame(
            [['Doors open', '09:00', '09:30'], ['What the neighborhood asked for', '09:30', '10:15'], ['Break', '10:15', '10:30']],
            $event->parts->map(fn ($part) => [$part->name, $part->start_time, $part->end_time])->all()
        );
    }

    /** One event across the days, and each part says its day: parts have a time and no date. */
    public function test_a_multi_day_agenda_is_one_event_with_its_days_in_the_names(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'UTC']);
        $token = $this->publish($this->agenda([
            'days' => 3,
            'items' => [
                ['day' => 2, 'start' => '10:00', 'duration' => 60, 'title' => 'Hike'],
                ['day' => 1, 'start' => '15:00', 'duration' => 120, 'title' => 'Check in'],
                ['day' => 3, 'start' => '09:00', 'duration' => 90, 'title' => 'Brunch and goodbyes'],
            ],
        ]));

        $html = $this->actingAs($owner)
            ->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]))
            ->assertOk()
            ->assertSee('data-agenda-guide-days', false)
            ->getContent();

        $this->assertSame(
            [__('messages.agenda_handoff_day_item', ['day' => 1, 'name' => 'Check in']), __('messages.agenda_handoff_day_item', ['day' => 2, 'name' => 'Hike']), __('messages.agenda_handoff_day_item', ['day' => 3, 'name' => 'Brunch and goodbyes'])],
            array_column($this->formParts($html), 'name')
        );
        // Saturday 15:00 to Monday 10:30.
        $this->assertSame('2027-05-08 15:00:00', $this->hiddenValue($html, 'starts_at'));
        $this->assertSame('43.5', $this->hiddenValue($html, 'duration'));
        $this->assertStringContainsString('isMultiDay: true', $html);
        $this->assertMatchesRegularExpression('/id="event_end_date"\s+class="[^"]*"\s+value="2027-05-10"/', $html);
    }

    /** Two days under 24 hours apart are still two days: the Multi-day switch says so. */
    public function test_an_overnight_agenda_over_two_days_is_multi_day(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'UTC']);
        $token = $this->publish($this->agenda([
            'days' => 2,
            'items' => [
                ['day' => 1, 'start' => '15:00', 'duration' => 60, 'title' => 'Check in'],
                ['day' => 2, 'start' => '13:00', 'duration' => 60, 'title' => 'Picnic lunch'],
            ],
        ]));

        $html = $this->actingAs($owner)
            ->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]))
            ->assertOk()->getContent();

        $this->assertSame('23', $this->hiddenValue($html, 'duration'));
        $this->assertStringContainsString('isMultiDay: true', $html);

        // One day whose run of show passes midnight stays one day.
        $token = $this->publish($this->agenda(['items' => [['day' => 1, 'start' => '22:00', 'duration' => 180, 'title' => 'Late set']]]));
        $html = $this->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]))->assertOk()->getContent();
        $this->assertSame('3', $this->hiddenValue($html, 'duration'));
        $this->assertStringContainsString('isMultiDay: false', $html);
        $this->assertSame([['22:00', '01:00']], array_map(fn ($p) => [$p['start_time'], $p['end_time']], $this->formParts($html)));
    }

    public function test_a_stale_foreign_or_made_up_token_opens_an_ordinary_form(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $expired = $this->publish();
        $this->travel(AgendaHandoff::TTL_MINUTES + 1)->minutes();

        foreach ([$expired, str_repeat('Z', 40), '../../etc', 'x'] as $token) {
            $this->actingAs($owner)
                ->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]))
                ->assertOk()
                ->assertDontSee('data-handoff-guide="agenda"', false)
                ->assertDontSee('Community Planning Morning');
        }

        $this->get('/agenda-maker/start/'.$expired)->assertRedirect(route('home'))->assertSessionHas('error', __('messages.agenda_handoff_expired'));
        $this->assertSame(0, Event::count(), 'opening a form saves nothing');
    }

    public function test_a_stale_token_sends_a_visitor_back_to_the_tool(): void
    {
        $this->get('/agenda-maker/start/'.str_repeat('Q', 40))->assertRedirect(marketing_url('/event-agenda-maker'));
    }

    /** Somebody else's token only ever fills a form; their own schedules are not involved. */
    public function test_a_token_fills_only_the_form_of_whoever_opens_it(): void
    {
        $token = $this->publish();
        $other = $this->createOwner();
        $theirs = $this->createRole($other, 'talent');

        $this->actingAs($other)->get('/agenda-maker/start/'.$token)
            ->assertRedirect(route('event.create', ['subdomain' => $theirs->subdomain, 'agenda' => $token]));
        $this->assertSame(0, Event::count());
    }

    /** Signed in with no schedule of their own: the schedule first, then the form. */
    public function test_signed_in_without_a_schedule_the_schedule_comes_first(): void
    {
        $user = $this->createOwner();
        $token = $this->publish();

        $this->actingAs($user)->get('/agenda-maker/start/'.$token)
            ->assertRedirect(route('new', ['type' => 'talent']))
            ->assertSessionHas(AgendaHandoff::SESSION_KEY, $token);

        $role = $this->submitNewScheduleForm('talent', ['name' => 'Planning Group']);

        $this->scheduleStoreResponse->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]));
        $this->assertFalse(session()->has(AgendaHandoff::SESSION_KEY));
    }

    // ---- Signed out: through sign-up ----------------------------------------------------------

    /**
     * The whole way for somebody new, with the hosted sign-up's emailed code: the token rides the
     * session from the sign-up page, sign-up skips the type chooser to an event schedule, and the
     * first schedule's save opens the first-event form filled in.
     */
    public function test_signed_out_the_agenda_survives_sign_up_and_fills_the_first_event(): void
    {
        $token = $this->publish();

        $this->get('/agenda-maker/start/'.$token)->assertRedirect(route('sign_up', ['agenda' => $token]));
        config(['app.hosted' => true]);
        $this->get(route('sign_up', ['agenda' => $token]))
            ->assertOk()
            ->assertSee(__('messages.agenda_signup_note'));
        $this->assertSame($token, session(AgendaHandoff::SESSION_KEY));

        config(['app.hosted' => true, 'app.is_testing' => false]);
        Notification::fake();
        Cache::put('signup_code_email_654321', 'agenda@eventschedule-test.org', now()->addMinutes(10));

        $this->post(app_url('/sign_up'), [
            'name' => 'Agenda Person',
            'email' => 'agenda@eventschedule-test.org',
            'password' => 'correct-horse-battery',
            'verification_code' => '654321',
            'terms' => '1',
        ], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120 Safari/537.36'])
            ->assertRedirect(route('new', ['type' => 'talent'], false));

        config(['app.is_testing' => true]);
        $user = User::where('email', 'agenda@eventschedule-test.org')->firstOrFail();
        $this->actingAs($user);

        $role = $this->submitNewScheduleForm('talent', ['name' => 'Planning Group']);
        $this->scheduleStoreResponse->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]));

        $html = $this->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]))
            ->assertOk()
            ->assertSee(__('messages.next_step_add_first_event'))
            ->assertSee('data-handoff-guide="agenda"', false)
            ->assertSee('value="Community Planning Morning"', false)
            ->getContent();
        $this->assertSame(['Doors open', 'What the neighborhood asked for', 'Break'], array_column($this->formParts($html), 'name'));
        $this->assertStringNotContainsString('<section class="import-options', $html, 'the import band stands aside for an agenda already brought in');
    }

    /** Somebody with an account who signs in from the sign-up page's link instead. */
    public function test_signing_in_on_the_way_goes_to_the_form_of_their_schedule(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $token = $this->publish();

        $this->get(route('sign_up', ['agenda' => $token]))->assertOk();

        $this->actingAs($owner)->get(route('home'))
            ->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $token]));
        $this->assertFalse(session()->has(AgendaHandoff::SESSION_KEY));
    }

    public function test_the_sign_up_page_keeps_only_a_token_shaped_value(): void
    {
        foreach (['short', str_repeat('a', 41), '<script>', ''] as $value) {
            $this->flushSession();
            $this->get(route('sign_up', ['agenda' => $value]))->assertOk();
            $this->assertNull(session(AgendaHandoff::SESSION_KEY), var_export($value, true).' was kept');
        }
    }

    /** Two tools' links in one address: one waits, the agenda's, as the form reads them. */
    public function test_with_both_kinds_in_the_address_the_agenda_is_the_one_that_waits(): void
    {
        $agenda = $this->publish();
        $flyer = ToolHandoff::put('flyer', ['title' => 'Harbor Soul Night']);

        $this->get(route('sign_up', ['agenda' => $agenda, 'flyer' => $flyer]))->assertOk()->assertSee(__('messages.agenda_signup_note'));
        $this->assertSame($agenda, session(AgendaHandoff::SESSION_KEY));
    }

    /** A token opens the form only under its own kind's name. */
    public function test_a_flyers_token_is_no_agenda_to_the_form(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $flyer = ToolHandoff::put('flyer', ['title' => 'Harbor Soul Night']);

        $this->actingAs($owner)->get(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $flyer]))
            ->assertOk()
            ->assertDontSee('data-handoff-guide', false)
            ->assertDontSee('Harbor Soul Night');
    }

    /** What a session from before the flyer maker holds, and one that holds no token at all. */
    public function test_an_older_sessions_agenda_still_waits_and_text_that_is_no_token_does_not(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        [$older, $newer] = [$this->publish(), ToolHandoff::put('flyer', ['title' => 'Harbor Soul Night'])];

        $this->withSession(['pending_agenda' => $older])->get(route('sign_up'))->assertOk()->assertSee(__('messages.agenda_signup_note'));
        $this->withSession([ToolHandoff::SESSION_KEY => $newer])->get(route('sign_up'))->assertOk()
            ->assertSee(__('messages.flyer_signup_note'))->assertDontSee(__('messages.agenda_signup_note'));

        $this->actingAs($owner)->get(route('home'))->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $newer]));
        $this->get(route('home'))->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'agenda' => $older]));
        $this->assertFalse(session()->has('pending_agenda'));

        $this->withSession([ToolHandoff::SESSION_KEY => 'not a token']);
        $this->assertStringNotContainsString('add-event', (string) $this->get(route('home'))->headers->get('Location'));
    }

    public function test_a_type_picked_on_the_way_is_kept_with_an_agenda_waiting(): void
    {
        session([AgendaHandoff::SESSION_KEY => $this->publish(), 'signup_role_type' => 'venue']);
        $this->assertSame(route('new', ['type' => 'venue'], false), post_signup_redirect_url($this->createOwner()));

        $this->assertSame(route('new', ['type' => 'talent'], false), post_signup_redirect_url($this->createOwner()));
    }

    public function test_the_tool_offers_publish_and_says_what_it_sends(): void
    {
        $this->get('/event-agenda-maker')
            ->assertOk()
            ->assertSee('data-publish-url="'.route('agenda_maker.publish').'"', false)
            ->assertSee('unless you press Publish as a live event')
            ->assertDontSee('nothing you type leaves your browser.', false);

        // A quiet line under the preview, the same action in More, and the nudge after a first PDF.
        $vue = file_get_contents(resource_path('js/components/AgendaPublish.vue'));
        $this->assertStringContainsString('Publish it as a free event page', $vue);
        $this->assertStringContainsString('defineExpose({ publish })', $vue);
        $maker = file_get_contents(resource_path('js/components/AgendaMaker.vue'));
        $this->assertStringContainsString('<AgendaPublish', $maker);
        $this->assertStringContainsString("label: 'Publish as a live event'", $maker);
        $this->assertStringContainsString('Saved in this browser. Nothing leaves it unless you publish.', $maker);
    }
}
