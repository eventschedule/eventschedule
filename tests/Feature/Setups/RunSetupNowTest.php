<?php

namespace Tests\Feature\Setups;

use App\Actions\Setups\EndSetup;
use App\Actions\Setups\RunSetupNow;
use App\Actions\Setups\StartSetup;
use App\Models\SetupRequest;
use App\Services\Setups\DescribeIt;
use App\Services\Setups\SetupLinks;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/** A request begins as soon as its answer is out (RunSetupNow), and the queued job is the safety net. */
class RunSetupNowTest extends SetupTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The queue has not come round yet.
        config(['queue.connections.later' => ['driver' => 'null'], 'queue.default' => 'later', 'app.is_nexus' => true]);
        Cache::flush();
        DescribeIt::save(true, DescribeIt::PER_DAY);
    }

    private function pressStart(): SetupRequest
    {
        $user = $this->person();
        $request = $this->request($user, ['status' => SetupRequest::SENT, 'user_id' => null, 'confirmed_at' => null]);
        $this->actingAs($user)->post(SetupLinks::page($request).'/confirm')->assertSessionHasNoErrors()->assertRedirect(SetupLinks::page($request));
        $this->assertSame($user->id, $request->refresh()->user_id);

        return $request;
    }

    public function test_it_is_made_after_the_answer_as_a_worker_makes_it_and_the_queued_one_does_nothing(): void
    {
        $guard = Auth::getDefaultDriver();
        $request = $this->pressStart();
        $this->assertSame(SetupRequest::READY, $request->status);
        $this->assertSame([$guard, 1], [Auth::getDefaultDriver(), $request->attempts]);

        $asked = $this->stages();
        $this->build($request);
        $this->assertSame([$asked, 1], [$this->stages(), $request->attempts]);

        // The same as one the queue made, where nobody is signed in.
        Auth::logout();
        $queued = $this->build($this->request($this->person(['email' => 'noa@example.com']), ['email' => 'noa@example.com']));
        $made = fn (SetupRequest $of) => $this->eventsOf($of->role)->map(fn ($event) => [$event->name, $event->is_draft, (string) $event->starts_at, $event->roles()->pluck('is_accepted')->all()])->all();
        $this->assertSame($made($queued), $made($request));
        $this->onlyTheSavesRepeat();
    }

    public function test_a_change_begins_at_once_too(): void
    {
        $request = $this->pressStart();
        $this->says['setup.change'] = ['name' => 'Saltmarsh Flow'];
        $this->post(SetupLinks::page($request).'/change', ['change' => 'Call it Saltmarsh Flow'])->assertRedirect();

        $this->assertSame([SetupRequest::READY, 'Saltmarsh Flow', 2], [$request->refresh()->status, $request->role->fresh()->name, $request->attempts]);
        $this->onlyTheSavesRepeat();
    }

    public function test_with_every_place_taken_it_waits_for_the_queue_and_a_place_is_given_back(): void
    {
        $places = array_map(fn (int $place) => Cache::lock("setup-now:$place", 60), range(1, RunSetupNow::AT_ONCE));
        array_walk($places, fn ($lock) => $this->assertTrue($lock->get()));
        $request = $this->pressStart();
        $this->assertSame(SetupRequest::CONFIRMED, $request->status);

        $this->assertSame(SetupRequest::READY, $this->build($request)->status);
        $this->assertFalse(Cache::lock('setup-now:1', 1)->get());
        $places[0]->release();
        $this->assertTrue(Cache::lock('setup-now:1', 1)->get());
        $this->onlyTheSavesRepeat();
    }

    public function test_one_the_operator_lets_through_is_the_queues_alone(): void
    {
        $request = $this->request(with: ['status' => SetupRequest::HELD]);
        app(StartSetup::class)->released($request);
        $this->app->terminate();

        $this->assertSame(SetupRequest::CONFIRMED, $request->fresh()->status);
    }

    public function test_one_whose_process_died_is_ended_within_minutes(): void
    {
        $request = $this->request(with: ['status' => SetupRequest::WORKING, 'started_at' => now()]);
        $this->travel(EndSetup::STUCK_MINUTES)->minutes();
        $this->travel(1)->seconds();
        $this->artisan('app:finish-setups');

        $this->assertSame(SetupRequest::FAILED, $request->fresh()->status);
        $this->assertSame('everyMinute', (require base_path('routes/tasks.php'))['app-finish-setups']['every']);
    }
}
