<?php

namespace Tests\Feature\Setups;

use App\Models\SetupRequest;
use App\Models\SetupTopic;
use App\Models\User;
use App\Queries\Events\UpcomingEvents;
use App\Services\Setups\SetupKeys;
use App\Services\Setups\SetupLinks;
use App\Services\Setups\SetupUploads;
use App\Utils\UrlUtils;
use App\View\Setups\SetupPreview;
use App\View\Setups\SetupProgress;
use App\View\Setups\SetupSays;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

/**
 * The page of a confirmed request (SetupProgressController, App\View\Setups\SetupProgress): their own
 * words lit by what is real, and what only the account they belong to can do there.
 */
class SetupPageTest extends SetupTestCase
{
    /** As the page writes it: set apart from the direction of the sentence around it. */
    private const NAME = "\u{2068}Saltmarsh Yoga\u{2069}";

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['app.is_nexus' => true, 'app.is_testing' => true]);
    }

    private function url(SetupRequest $request, string $more = ''): string
    {
        return '/setup/'.$request->secret.$more;
    }

    private function ready(?User $user = null, array $with = []): SetupRequest
    {
        $request = $this->build($this->request($user, $with));
        $this->assertSame(SetupRequest::READY, $request->status, json_encode([$request->screen, $request->result]));

        return $request;
    }

    public function test_their_words_come_back_lit_beside_the_schedule_as_it_stands(): void
    {
        $request = $this->ready();
        $page = $this->get($this->url($request))->assertOk()
            ->assertSee(__('messages.describe_ready_title', ['name' => self::NAME]))
            ->assertSee('data-state="done" data-ref="price"', false)
            ->assertSee('data-state="not_yet" data-ref="till"', false)
            ->assertSee('Morning flow')->assertSee('£12')->assertSee('07:00')
            ->assertSee(trans_choice('messages.describe_places', 12))
            ->assertSee(__('messages.describe_topic_till_line'));
        $page->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // The words themselves are whole, in their order and with nothing added.
        preg_match('/<p class="said-by".*?<\/p>/s', $page->getContent(), $said);
        $plain = preg_replace('/<span class="sr">.*?<\/span>/s', '', $said[0]);
        $this->assertSame(self::WORDS, html_entity_decode(strip_tags($plain)));
    }

    public function test_the_page_changes_with_the_schedule_and_not_with_what_was_asked(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $this->eventsOf($request->role)->sole()->forceFill(['name' => 'Evening flow'])->save();
        $this->get($this->url($request))->assertSee('Evening flow')->assertDontSee('Morning flow</bdi>', false);
    }

    public function test_what_a_stranger_wrote_is_only_ever_text(): void
    {
        $words = 'My <script>alert(1)</script> class "x" onload=1';
        $request = $this->request(null, ['words' => $words, 'status' => SetupRequest::WORKING, 'started_at' => now(), 'result' => [
            'phrases' => [['quote' => '<script>alert(1)</script>', 'state' => 'done', 'ref' => 'name'], ['quote' => 'never said', 'state' => 'done', 'ref' => 'place'], ['quote' => 'class', 'state' => 'done', 'ref' => 'made_up']],
        ]]);
        $this->get($this->url($request))->assertOk()
            ->assertDontSee('<script>alert(1)', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('never said')->assertDontSee('data-ref="made_up"', false);
    }

    public function test_the_page_asks_how_far_it_is(): void
    {
        $request = $this->request(null, ['status' => SetupRequest::WORKING, 'started_at' => now(), 'result' => ['steps' => [['key' => 'screened'], ['key' => 'read']]]]);
        $this->getJson($this->url($request, '/now'))->assertOk()->assertExactJson(['state' => 'work', 'line' => __('messages.describe_wait_dates')]);
        $this->get($this->url($request))->assertSee(__('messages.describe_work_title'))->assertSee(__('messages.describe_wait_dates'));

        $request->forceFill(['started_at' => now()->subMinutes(SetupProgress::SLOW_MINUTES + 1)])->save();
        $this->getJson($this->url($request, '/now'))->assertJson(['state' => 'slow']);
        $this->get($this->url($request))->assertSee(__('messages.describe_slow_title'))->assertSee(__('messages.describe_other_start'));

        $request->forceFill(['status' => SetupRequest::HELD])->save();
        $this->get($this->url($request))->assertSee(__('messages.describe_held_title'))->assertSee(__('messages.describe_other_flyer'));

        foreach ([SetupRequest::REFUSED, SetupRequest::FAILED] as $status) {
            $request->forceFill(['status' => $status])->save();
            $this->getJson($this->url($request, '/now'))->assertJson(['state' => 'other']);
            $this->get($this->url($request))->assertOk()->assertSee(__('messages.describe_other_title'));
        }

        // One that nobody has confirmed has nothing to watch.
        $sent = $this->request($this->person(['email' => 'b@example.com']), ['status' => SetupRequest::SENT, 'confirmed_at' => null]);
        $this->getJson($this->url($sent, '/now'))->assertNotFound();
    }

    public function test_while_a_change_is_made_it_does_not_say_what_was_done_the_first_time(): void
    {
        $request = $this->ready();
        $this->travel(5)->minutes();
        $request->forceFill(['status' => SetupRequest::WORKING, 'started_at' => now()])->save();
        $this->getJson($this->url($request, '/now'))->assertExactJson(['state' => 'work', 'line' => null]);
        $this->get($this->url($request))->assertSee(__('messages.describe_read_title'))->assertDontSee(__('messages.describe_step_pictures'));
    }

    public function test_whoever_has_the_link_may_look_and_only_the_account_may_act(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $acts = ['/live' => [], '/change' => ['change' => 'Make it blue'], '/tell' => ['topic' => 'till', 'wants' => 1]];

        foreach ([null, $this->person(['email' => 'other@example.com'])] as $who) {
            $who ? $this->actingAs($who) : null;
            $this->get($this->url($request))->assertOk()->assertDontSee(__('messages.describe_put_live'))->assertSee(__($who ? 'messages.describe_ready_lead_other' : 'messages.describe_sign_in_live'));
            foreach ($acts as $path => $with) {
                $this->post($this->url($request, $path), $with)->assertForbidden();
            }
        }
        $this->assertSame(SetupRequest::READY, $request->fresh()->status);
        $this->assertSame(0, SetupTopic::where('wants_mail', true)->count());

        $this->actingAs($user)->get($this->url($request))->assertSee(__('messages.describe_put_live'))->assertSee('id="change"', false);
    }

    public function test_opened_on_a_device_that_is_not_signed_in_the_button_signs_in_and_comes_back(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $signIn = route('setup.sign_in', $request->secret);

        $this->get($this->url($request))->assertOk()->assertSee(__('messages.describe_ready_lead_out'))->assertSee($signIn, false);
        $this->get($signIn)->assertRedirect(route('login'));
        $this->actingAs($user)->get(session('url.intended'))->assertRedirect(SetupLinks::page($request));

        $this->get($this->url($request))->assertSee(__('messages.describe_put_live'))->assertDontSee($signIn, false);
    }

    public function test_live_it_says_how_to_tell_people_and_what_comes_next(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $this->actingAs($user)->get($this->url($request))->assertDontSee('data-share', false)->assertDontSee('wa.me', false);
        $this->post($this->url($request, '/live'));

        $url = SetupPreview::url($request->role->fresh());
        $this->get($this->url($request))->assertOk()
            ->assertSee('data-share="'.$url.'"', false)->assertSee('https://wa.me/?text='.rawurlencode($request->role->name."\n".$url), false)
            ->assertSee('data:image/png;base64,', false)->assertSee(__('messages.describe_next_manage'))->assertSee(__('messages.describe_change_live'))
            ->assertSee('<details class="sent">', false);

        // Somebody it was forwarded to may pass it on, and is offered nothing that is not theirs.
        auth()->logout();
        $this->get($this->url($request))->assertSee('data-share', false)->assertDontSee(__('messages.describe_next_manage'));
    }

    public function test_a_price_with_places_says_first_that_nobody_can_book(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $request->forceFill(['words' => 'Morning flow, 12 places each', 'result' => ['phrases' => [['quote' => '12 places each', 'state' => 'done', 'ref' => 'places']]] + $request->result])->save();
        $event = $this->eventsOf($request->role)->sole();

        $page = $this->actingAs($user)->get($this->url($request))->assertSee(__('messages.describe_check_no_booking'))
            ->assertDontSee(__('messages.describe_check_price_not_taken'))->assertSee(UrlUtils::encodeId($event->id).'#section-tickets', false);
        $this->assertStringContainsString('data-state="you" data-ref="places" href="#made-places"', $page->getContent());

        // It goes by the event as it stands: with tickets on, there is nothing to say.
        $event->forceFill(['tickets_enabled' => true])->saveQuietly();
        $this->get($this->url($request))->assertDontSee(__('messages.describe_check_no_booking'));
    }

    public function test_a_guessed_address_is_read_from_left_to_right_in_a_hebrew_sentence(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $request->role->forceFill(['name' => 'מלח ורוח'])->saveQuietly();

        $this->actingAs($user)->get($this->url($request))
            ->assertSee(__('messages.describe_check_address', ['value' => "\u{2066}".SetupPreview::shortUrl($request->role)."\u{2069}"]));
    }

    public function test_what_is_left_to_do_is_what_they_spoke_of_and_a_plan_is_named_once(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $request->forceFill(['result' => [
            'you' => ['password', 'payments', 'calendar'], 'phrases' => [['quote' => 'sign up', 'state' => 'you', 'ref' => 'payments']],
        ] + $request->result])->save();

        $page = $this->actingAs($user)->get($this->url($request))
            ->assertSeeInOrder([__('messages.describe_you_title'), __('messages.describe_you_payments'), __('messages.describe_you_password'), __('messages.describe_plan_for', ['plan' => 'Pro', 'list' => __('messages.describe_you_payments')])])
            ->assertDontSee(__('messages.describe_you_calendar'));
        $this->assertSame(1, substr_count($page->getContent(), 'Pro plan:'));
    }

    public function test_with_no_events_the_box_comes_first_and_leads(): void
    {
        $user = $this->person();
        $this->says['setup.read'] = ['events' => [], 'phrases' => []] + $this->yoga();
        $request = $this->ready($user);

        $html = $this->actingAs($user)->get($this->url($request))->assertOk()
            ->assertSeeInOrder([__('messages.describe_ready_title_empty'), __('messages.describe_what_when'), __('messages.describe_what_when_hint'), __('messages.describe_yours')])
            ->assertDontSee(__('messages.describe_point'))->getContent();
        $this->assertSame(1, substr_count($html, 'class="btn go"'), 'one blue button, and it is the one that adds a date');
        $this->assertMatchesRegularExpression('/class="btn go">\s*'.preg_quote(__('messages.describe_add_it'), '/').'/', $html);
    }

    public function test_a_name_in_other_letters_is_asked_about_its_address_and_the_example_is_their_own(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $this->actingAs($user)->get($this->url($request))->assertDontSee('Is that fine?')
            ->assertSee(__('messages.describe_change_hint', ['name' => 'Morning flow']))->assertSee('data-point="Morning flow, ', false);

        $request->role->forceFill(['name' => 'מלח ורוח'])->saveQuietly();
        $this->get($this->url($request))->assertSee('Is that fine?')->assertSee('#section-address', false);
    }

    public function test_what_was_not_taken_is_shown_to_whoever_wrote_it_and_to_nobody_else(): void
    {
        $user = $this->person();
        $request = $this->request($user, ['status' => SetupRequest::REFUSED]);
        $this->get($this->url($request))->assertOk()->assertDontSee('I teach yoga');
        $this->actingAs($user)->get($this->url($request))->assertSee(__('messages.describe_wrote'))->assertSee('I teach yoga');
    }

    public function test_put_it_live_opens_it_and_a_failure_says_so_and_changes_nothing(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $this->actingAs($user);

        $request->role->forceFill(['email' => 'else@example.com'])->saveQuietly();
        $this->followingRedirects()->post($this->url($request, '/live'))->assertOk()->assertSee(__('messages.describe_live_failed'))->assertDontSee('data-copy', false);

        $this->assertSame(SetupRequest::READY, $request->fresh()->status);

        $request->role->forceFill(['email' => $user->email])->saveQuietly();
        $this->followingRedirects()->post($this->url($request, '/live'))->assertOk()
            ->assertSee(__('messages.describe_live_title', ['name' => self::NAME]))->assertSee('data-copy', false);
        $this->assertSame(SetupRequest::LIVE, $request->fresh()->status);

        $page = $this->get(route('role.view_guest', ['subdomain' => $request->role->subdomain]));
        $page->assertOk()->assertSee('Morning flow');
        $row = app(UpcomingEvents::class)->upcomingForGuest($request->role->fresh())->first()['event'];
        $this->assertSame(['Morning flow', '£12 · 12 places', false], [$row->name, $row->short_description, (bool) $row->rsvp_enabled], 'a price is never beside "Free entry"');
    }

    public function test_a_picture_from_the_box_reaches_the_schedule_and_one_that_did_not_is_not_shown_as_if_it_had(): void
    {
        $user = $this->person();
        $pictures = SetupUploads::keep([UploadedFile::fake()->image('logo.png', 300, 300)]);
        $this->says['setup.read'] = $this->yoga(['logo' => 1]);
        $request = $this->ready($user, ['pictures' => $pictures]);
        $this->assertNotSame('', (string) $request->role->profile_image_url);
        $this->actingAs($user)->get($this->url($request))->assertSee('id="made-logo"', false)->assertSee($request->role->profile_image_url);

        $request->role->forceFill(['profile_image_url' => null])->saveQuietly();
        $this->get($this->url($request))->assertDontSee('made-logo', false);
    }

    public function test_the_live_page_is_the_page_that_was_shown(): void
    {
        $user = $this->person();
        $this->says['setup.read'] = ['logo' => 1, 'header' => 2] + $this->yoga();
        $request = $this->ready($user, ['pictures' => SetupUploads::keep([UploadedFile::fake()->image('logo.png', 300, 300), UploadedFile::fake()->image('top.png', 1200, 400)])]);
        $this->actingAs($user)->post(route('setup.live', $request->secret))->assertRedirect()->assertSessionHasNoErrors();
        auth()->logout();

        $role = $request->role->fresh();
        $this->get(route('role.view_guest', ['subdomain' => $role->subdomain]))->assertOk()
            ->assertSee('Morning flow')->assertSee($role->profile_image_url)->assertSee('gk-head-picture', false)->assertSee($role->header_image_url);
    }

    public function test_a_change_goes_the_same_way_again_and_there_is_an_end_to_them(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $this->actingAs($user);
        $this->says['setup.change'] = ['accent' => '#1b46cf'];

        $this->post($this->url($request, '/change'), ['change' => ' '])->assertSessionHasErrors('change');
        $this->post($this->url($request, '/change'), ['change' => 'Make it blue'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('#1B46CF', $request->fresh()->role->accent_color);

        // One that could not be done says so, above a schedule that stayed as it was.
        $request->refresh()->forceFill(['result' => ['changed' => false] + $request->result])->save();
        $this->get($this->url($request))->assertSee(__('messages.describe_change_not'));

        for ($n = 0; $n < 6; $n++) {
            $last = $this->post($this->url($request, '/change'), ['change' => "Make it blue $n"]);
        }
        $last->assertSessionHasErrors('change');

        $request->refresh()->forceFill(['result' => ['closed' => true] + $request->result])->save();
        $this->get($this->url($request))->assertDontSee('name="change"', false)->assertSee('/edit', false);
    }

    public function test_a_tick_asks_for_a_mail_about_a_topic_and_is_taken_back(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $this->actingAs($user);

        $this->post($this->url($request, '/tell'), ['topic' => 'nonsense', 'wants' => 1])->assertSessionHasErrors('topic');
        $this->post($this->url($request, '/tell'), ['topic' => 'till', 'wants' => 1])->assertSessionHasNoErrors();
        $this->post($this->url($request, '/tell'), ['topic' => 'till', 'wants' => 1]);
        $row = SetupTopic::sole();
        $this->assertSame(['till', true, $user->id], [$row->topic, $row->wants_mail, $row->user_id]);
        $this->get($this->url($request))->assertSee('checked', false);

        $this->post($this->url($request, '/tell'), ['topic' => 'till']);
        $this->assertSame([false, null], [$row->fresh()->wants_mail, $row->fresh()->user_id]);
    }

    public function test_a_check_that_reads_the_same_for_every_event_is_said_once(): void
    {
        $request = $this->ready();
        $same = array_fill(0, 12, ['key' => 'no_currency', 'ref' => 'events', 'value' => 'KWD']);
        $places = ['key' => 'too_many_places', 'ref' => 'events', 'value' => 'Hall 13, Hall 14'];
        $request->forceFill(['result' => ['check' => [...$same, $places]] + $request->result])->save();

        $html = $this->get($this->url($request))->assertOk()->assertSee(SetupSays::check('too_many_places', 'Hall 13, Hall 14'))->getContent();
        $this->assertSame(1, substr_count($html, e(SetupSays::check('no_currency', 'KWD'))));
    }

    public function test_it_asks_about_the_right_to_pictures_only_where_some_were_sent(): void
    {
        $user = $this->person();
        $request = $this->ready($user);
        $this->actingAs($user);
        $request->forceFill(['pictures' => null])->save();
        $this->get($this->url($request))->assertOk()->assertDontSee(__('messages.describe_put_live_pictures'));
        $request->forceFill(['pictures' => [['id' => 'p1', 'path' => 'x.png', 'width' => 1, 'height' => 1, 'used_as' => null]]])->save();
        $this->get($this->url($request))->assertOk()->assertSee(__('messages.describe_put_live_pictures'));
    }

    public function test_an_emptied_request_has_no_page_and_a_deleted_schedule_leaves_the_other_ways(): void
    {
        $request = $this->ready();
        $request->role->forceFill(['is_deleted' => true])->save();
        $this->get($this->url($request))->assertOk()->assertSee(__('messages.describe_other_title'));

        $request->forceFill(['email' => null])->save();
        $this->get($this->url($request))->assertNotFound();
    }

    public function test_every_key_has_its_words_in_every_language(): void
    {
        foreach (config('app.supported_languages') as $language) {
            app()->setLocale($language);
            $said = [
                ...array_map(fn ($key) => SetupSays::step(['key' => $key, 'n' => 3]), SetupKeys::STEPS),
                ...array_map(fn ($key) => SetupSays::check($key, 'x'), SetupKeys::CHECKS),
                ...array_merge(...array_map(fn ($key) => array_values(SetupSays::you($key)), SetupKeys::YOU)),
                ...array_merge(...array_map(fn ($key) => array_values(SetupSays::topic($key)), SetupKeys::TOPICS)),
                ...array_merge(...array_map(fn ($key) => array_values(SetupSays::phrase('done', $key, [])), SetupKeys::DONE)),
            ];
            foreach ($said as $words) {
                $this->assertStringNotContainsString('messages.', (string) $words, $language);
            }
        }
        $this->assertNull(SetupSays::phrase('done', 'till', []));
        $this->assertNull(SetupSays::phrase('not_yet', 'name', []));
    }
}
