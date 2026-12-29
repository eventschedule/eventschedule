<?php

namespace Tests\Feature;

use App\Http\Middleware\DemoAutoLogin;
use App\Models\User;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * "View demo" (demo_url()) opens https://demo.{domain}, which signs the visitor in as the demo
 * account and hands them to the demo schedule. The handover has to name the app's own address: on
 * the demo one the same middleware meets a signed-in visitor and sent them to the homepage.
 */
class DemoSignInTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO = 'https://demo.eventschedule.test';

    private const SCHEDULE = 'https://app.eventschedule.test/simpsons/schedule';

    protected function setUp(): void
    {
        parent::setUp();

        // What production has. The middleware is called by itself, so no route table is involved.
        config([
            'app.hosted' => true,
            'app.is_testing' => false,
            'app.env' => 'production',
            'app.url' => 'https://eventschedule.test',
        ]);
    }

    private function open(string $path): Response
    {
        $request = Request::create(self::DEMO.$path);
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);
        app('url')->setRequest($request);

        return app(DemoAutoLogin::class)->handle($request, fn () => response('passed on'));
    }

    private function demoUser(): User
    {
        return User::factory()->create(['email' => DemoService::DEMO_EMAIL]);
    }

    public function test_a_visitor_is_signed_in_and_sent_to_the_schedule_on_the_apps_address(): void
    {
        $demo = $this->demoUser();

        $response = $this->open('/');

        $this->assertSame($demo->id, Auth::id());
        $this->assertSame(self::SCHEDULE, $response->headers->get('Location'));
    }

    public function test_somebody_already_in_the_demo_goes_to_the_schedule_from_any_page_there(): void
    {
        Auth::login($this->demoUser());

        foreach (['/', '/simpsons/schedule'] as $path) {
            $this->assertSame(self::SCHEDULE, $this->open($path)->headers->get('Location'), $path);
        }
    }

    public function test_somebody_signed_in_as_themselves_is_still_asked_to_sign_out_first(): void
    {
        $this->demoUser();
        $person = User::factory()->create();
        Auth::login($person);

        $response = $this->open('/');

        $this->assertSame($person->id, Auth::id());
        $this->assertSame('https://eventschedule.test', $response->headers->get('Location'));
        $this->assertSame(__('messages.demo_logout_required'), app('session.store')->get('error'));
    }

    /** The demo account is shared, so which way its pages read is the visit's language, and nobody else's is. */
    public function test_the_apps_direction_follows_the_demo_visits_language(): void
    {
        $direction = fn () => rtl_class(null, 'rtl', 'ltr', true);
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'language_code' => 'en']);
        $hebrew = User::factory()->create(['language_code' => 'he']);

        $this->actingAs($demo);
        $this->assertSame('ltr', $direction());
        session()->put('demo_language', 'ar');
        $this->assertSame('rtl', $direction());
        session()->put('demo_language', 'de');
        $this->assertSame('ltr', $direction());
        $this->actingAs($hebrew);
        $this->assertSame('rtl', $direction(), "a person's own language, whatever the visit once showed");
    }
}
