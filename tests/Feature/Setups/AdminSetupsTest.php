<?php

namespace Tests\Feature\Setups;

use App\Mail\SetupNotMade;
use App\Mail\SetupTopicBuilt;
use App\Models\SetupRequest;
use App\Models\User;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\AdminReauthUtils;
use App\Services\Setups\SetupTopics;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\Mail;

/** /admin/setups: what waits, what people ask for, and what was decided about it. */
class AdminSetupsTest extends SetupTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.is_testing' => true, 'app.is_nexus' => true]);
        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($this->admin)->withSession([AdminReauthUtils::SESSION_KEY => now()->timestamp]);
    }

    private function held(string $words = 'Please <b>set</b> {{ 7*7 }} it up'): SetupRequest
    {
        return $this->request(User::factory()->create(), ['status' => SetupRequest::HELD, 'words' => $words, 'screen' => ['verdict' => 'unsure', 'step' => 'model', 'rule' => null]]);
    }

    public function test_one_that_waits_is_let_through_or_turned_down_once(): void
    {
        [$yes, $no] = [$this->held(), $this->held()];
        $decide = fn (SetupRequest $request, string $action) => $this->post(route('admin.setups.decide', ['hash' => UrlUtils::encodeId($request->id)]), ['action' => $action]);
        AdminAlertService::flush();
        $this->assertSame(2, AdminAlertService::items()->firstWhere('type', 'setups_held')['count']);

        $this->get(route('admin.setups'))->assertOk()->assertSee('Please &lt;b&gt;set&lt;/b&gt;', false)->assertSee(__('messages.describe_admin_release'));
        $decide($yes, 'release')->assertSessionHas('message');
        $this->assertSame(SetupRequest::READY, $yes->fresh()->status);

        $decide($no, 'refuse')->assertSessionHas('message');
        $this->assertSame(SetupRequest::REFUSED, $no->fresh()->status);
        Mail::assertSent(SetupNotMade::class, 1);
        $decide($no, 'release')->assertSessionHas('error');
        $this->assertSame(SetupRequest::REFUSED, $no->fresh()->status);

        AdminAlertService::flush();
        $this->assertNull(AdminAlertService::items()->firstWhere('type', 'setups_held'));
    }

    public function test_topics_are_counted_decided_and_told_of(): void
    {
        $asked = User::factory()->create();
        $request = $this->request($asked, ['status' => SetupRequest::READY, 'words' => 'my own words', 'result' => ['topics' => ['till', 'other']]]);
        SetupTopics::wantMail($request, 'till', true);
        $other = $this->request(User::factory()->create(), ['status' => SetupRequest::READY, 'words' => 'somebody else', 'result' => ['topics' => []]]);

        $this->get(route('admin.setups'))->assertOk()->assertSee(__('messages.describe_topic_till'))->assertSee(__('messages.describe_topic_other'));
        $page = fn () => $this->get(route('admin.setups', ['topic' => 'till']))->assertOk();
        $page()->assertSee('my own words')->assertDontSee('somebody else')->assertDontSee(trans_choice('messages.describe_admin_tell', 1, ['count' => 1]));

        $save = fn (array $with) => $this->post(route('admin.setups.topic', ['topic' => 'till']), $with);
        $save(['state' => 'built'])->assertSessionHasErrors('link');
        $this->post(route('admin.setups.tell', ['topic' => 'till']));
        Mail::assertNotSent(SetupTopicBuilt::class);

        $save(['state' => 'built', 'link' => 'https://eventschedule.com/docs/tickets'])->assertSessionHasNoErrors();
        $page()->assertSee(trans_choice('messages.describe_admin_tell', 1, ['count' => 1]));
        $this->post(route('admin.setups.tell', ['topic' => 'till']))->assertSessionHas('message');
        Mail::assertSent(SetupTopicBuilt::class, fn ($mail) => $mail->hasTo($asked->email));
        $page()->assertDontSee(trans_choice('messages.describe_admin_tell', 1, ['count' => 1]))->assertSee(__('messages.describe_topic_state_built'));

        $this->post(route('admin.setups.topic', ['topic' => 'nonsense']), ['state' => 'open'])->assertNotFound();
        $this->assertNotNull($other);
    }

    public function test_it_is_the_nexus_operators_page(): void
    {
        config(['app.is_nexus' => false]);
        $this->get(route('admin.setups'))->assertNotFound();
        config(['app.is_nexus' => true]);
        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
        $this->assertNotSame(200, $this->get(route('admin.setups'))->status());
    }
}
