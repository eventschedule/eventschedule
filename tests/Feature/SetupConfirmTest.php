<?php

namespace Tests\Feature;

use App\Mail\SetupCode;
use App\Models\SetupRequest;
use App\Models\User;
use App\Services\Setups\DescribeIt;
use App\Services\Setups\SetupCodes;
use App\Services\Setups\SetupLimits;
use App\Services\Setups\SetupUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The page after the box: the code that shows the address is theirs, and what begins with it
 * (App\Actions\Setups\ConfirmSetup). Whoever has the page's address may look; only the address may act.
 */
class SetupConfirmTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        config(['app.is_nexus' => true, 'app.hosted' => true, 'services.google.gemini_key' => 'test-key']);
        DescribeIt::save(true, DescribeIt::PER_DAY);
    }

    private function request(array $with = []): SetupRequest
    {
        return SetupRequest::create($with + ['email' => 'maya@people.dev', 'words' => 'A yoga studio.', 'language_code' => 'en', 'timezone' => 'Europe/Lisbon', 'door' => 'words', 'status' => SetupRequest::SENT]);
    }

    private function code(SetupRequest $request): string
    {
        app(SetupCodes::class)->send($request);

        return Cache::get('guest_code:'.hash('sha256', $request->email));
    }

    private function confirm(SetupRequest $request, array $with)
    {
        return $this->from('/setup/'.$request->secret)->post('/setup/'.$request->secret.'/confirm', $with);
    }

    public function test_the_code_makes_the_account_signs_it_in_and_begins(): void
    {
        $request = $this->request();
        $code = $this->code($request);

        $this->confirm($request, ['code' => substr($code, 0, 3).' '.substr($code, 3), 'else' => '12 Quay Street. No classes in August'])
            ->assertRedirect('/setup/'.$request->secret)->assertSessionHasNoErrors();

        $user = User::where('email', 'maya@people.dev')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('organizer', $user->signup_intent);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame('home_describe', $user->hero_variant);

        $request->refresh();
        $this->assertSame(SetupRequest::CONFIRMED, $request->status);
        $this->assertSame($user->id, $request->user_id);
        $this->assertNotNull($request->confirmed_at);
        $this->assertSame("A yoga studio.\n\n12 Quay Street. No classes in August", $request->words);
        $this->get('/setup/'.$request->secret)->assertOk()->assertSee(__('messages.describe_work_title'));
    }

    public function test_a_wrong_code_begins_nothing_and_comes_back_to_the_page(): void
    {
        $request = $this->request();
        $code = $this->code($request);

        $this->confirm($request, ['code' => $code === '111111' ? '222222' : '111111', 'else' => 'In Porthaven'])
            ->assertRedirect('/setup/'.$request->secret)->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertSame(SetupRequest::SENT, $request->fresh()->status);
        $this->assertSame(0, User::where('email', 'maya@people.dev')->count());
        $this->get('/setup/'.$request->secret)->assertOk()->assertSee(__('messages.code_invalid'))->assertSee('In Porthaven</textarea>', false);
    }

    public function test_opening_the_page_confirms_nothing(): void
    {
        $request = $this->request();
        $this->code($request);
        $this->get('/setup/'.$request->secret.'?mail')->assertOk();
        $this->assertGuest();
        $this->assertFalse($request->fresh()->isConfirmed());
    }

    public function test_an_account_signed_in_with_the_address_needs_no_code_and_another_does(): void
    {
        $request = $this->request();
        $other = User::factory()->create(['email' => 'else@people.dev', 'email_verified_at' => now()]);
        $this->actingAs($other)->get('/setup/'.$request->secret)->assertSee('data-code', false);
        $this->confirm($request, [])->assertSessionHasErrors('code');
        $this->assertFalse($request->fresh()->isConfirmed());

        $theirs = User::factory()->create(['email' => 'maya@people.dev', 'email_verified_at' => now()]);
        $this->actingAs($theirs)->get('/setup/'.$request->secret)->assertDontSee('data-code', false);
        $this->confirm($request, [])->assertSessionHasNoErrors();
        $this->assertSame($theirs->id, $request->fresh()->user_id);
    }

    public function test_an_address_nobody_has_verified_is_nobodys(): void
    {
        $request = $this->request();
        $unverified = User::factory()->create(['email' => 'maya@people.dev']);
        $unverified->forceFill(['email_verified_at' => null])->save();

        // Not sent off to the page that asks for a verified address: the code here is that proof.
        $this->actingAs($unverified)->get('/setup/'.$request->secret)->assertOk()->assertSee('data-code', false);
        $this->confirm($request, [])->assertSessionHasErrors('code');
        $this->assertFalse($request->fresh()->isConfirmed());

        $this->confirm($request, ['code' => $this->code($request)])->assertSessionHasNoErrors();
        $this->assertTrue($unverified->fresh()->hasVerifiedEmail());
        $this->assertTrue($request->fresh()->isConfirmed());
    }

    public function test_it_begins_once(): void
    {
        $request = $this->request();
        $this->confirm($request, ['code' => $this->code($request), 'else' => 'Once']);
        $began = $request->fresh()->confirmed_at;

        $this->travel(5)->minutes();
        $this->confirm($request, ['else' => 'Twice'])->assertSessionHasNoErrors();
        $this->assertSame("A yoga studio.\n\nOnce", $request->fresh()->words);
        $this->assertEquals($began, $request->fresh()->confirmed_at);
    }

    public function test_a_full_day_keeps_the_request_and_spends_no_code(): void
    {
        $request = $this->request();
        $code = $this->code($request);
        DescribeIt::save(true, 0);

        $this->confirm($request, ['code' => $code])->assertSessionHasErrors(['code' => __('messages.describe_full_kept')]);
        $this->assertFalse($request->fresh()->isConfirmed());

        DescribeIt::save(true, 5);
        $this->confirm($request, ['code' => $code])->assertSessionHasNoErrors();
        $this->assertTrue($request->fresh()->isConfirmed());
    }

    public function test_switched_off_a_request_already_sent_goes_on(): void
    {
        $request = $this->request();
        $code = $this->code($request);
        DescribeIt::save(false, 40);

        $this->confirm($request, ['code' => $code])->assertSessionHasNoErrors();
        $this->assertTrue($request->fresh()->isConfirmed());
    }

    public function test_the_code_is_sent_again_and_to_another_address(): void
    {
        $request = $this->request(['email' => 'mya@people.dev']);
        $again = '/setup/'.$request->secret.'/again';

        $this->post($again)->assertRedirect()->assertSessionHas('setup_sent');
        Mail::assertSent(SetupCode::class, fn (SetupCode $mail) => $mail->hasTo('mya@people.dev'));
        $this->post($again, ['email' => 'nonsense'])->assertSessionHasErrors('email');
        $this->post($again, ['email' => 'Maya@People.dev'])->assertSessionHasNoErrors();
        $this->assertSame('maya@people.dev', $request->fresh()->email);
        Mail::assertSent(SetupCode::class, fn (SetupCode $mail) => $mail->hasTo('maya@people.dev'));

        // Once it is somebody's, the page cannot be turned to another address.
        $request->update(['status' => SetupRequest::CONFIRMED, 'confirmed_at' => now()]);
        $this->post($again, ['email' => 'thief@people.dev']);
        $this->assertSame('maya@people.dev', $request->fresh()->email);
    }

    public function test_another_address_counts_as_a_request(): void
    {
        $request = $this->request();
        foreach (range(1, SetupLimits::PER_HOUR) as $n) {
            $this->post('/setup/'.$request->secret.'/again', ['email' => "a{$n}@people.dev"])->assertSessionHasNoErrors();
        }
        $this->post('/setup/'.$request->secret.'/again', ['email' => 'more@people.dev'])->assertSessionHasErrors('email');
        $this->assertSame('a'.SetupLimits::PER_HOUR.'@people.dev', $request->fresh()->email);
    }

    public function test_the_page_is_private_and_prints_words_as_text(): void
    {
        $request = $this->request(['words' => '<script>alert(1)</script> {{ 7*7 }}', 'pictures' => SetupUploads::keep([UploadedFile::fake()->image('a.png', 90, 90)])]);
        $page = $this->get('/setup/'.$request->secret)->assertOk()->assertDontSee('<script>alert(1)', false)->assertSee('&lt;script&gt;alert(1)', false);

        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $page->headers->get('X-Robots-Tag'));
        $page->assertDontSee('googletagmanager', false)->assertDontSee('cookie-consent', false);

        $picture = $this->get('/setup/'.$request->secret.'/picture/p1')->assertOk();
        $this->assertStringContainsString('no-store', (string) $picture->headers->get('Cache-Control'));
        $this->assertStringContainsString('sandbox', (string) $picture->headers->get('Content-Security-Policy'));
        $this->assertSame('image/png', $picture->headers->get('Content-Type'));
        $this->get('/setup/'.$request->secret.'/picture/p2')->assertNotFound();
        $this->get('/setup/'.str_repeat('x', 40))->assertNotFound();
    }

    public function test_one_not_taken_says_the_same_whatever_the_reason(): void
    {
        foreach ([[SetupRequest::REFUSED, ['rule' => 'injection']], [SetupRequest::FAILED, null]] as [$status, $screen]) {
            $request = $this->request(['status' => $status, 'screen' => $screen, 'confirmed_at' => now()]);
            $pages[] = preg_replace('/nonce="[^"]*"|content="[^"]*"/', '', $this->get('/setup/'.$request->secret)->assertOk()
                ->assertSee(__('messages.describe_other_title'))->assertDontSee('injection')->assertDontSee('A yoga studio')->getContent());
        }
        $this->assertSame($pages[0], $pages[1]);
    }
}
