<?php

namespace Tests\Feature\Setups;

use App\Actions\Setups\PutLive;
use App\Actions\Setups\TellTopicIsBuilt;
use App\Mail\SetupNotMade;
use App\Mail\SetupReady;
use App\Mail\SetupTopicBuilt;
use App\Models\SetupRequest;
use App\Models\SetupTopic;
use App\Services\Setups\SetupTopics;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/** The mail that says how a setup request ended (App\Actions\Setups\TellHowItEnded): once, and to nobody else. */
class SetupMailsTest extends SetupTestCase
{
    public function test_a_schedule_that_is_ready_is_mailed_once_with_what_is_on_it(): void
    {
        $request = $this->build($this->request());
        $this->assertSame(SetupRequest::READY, $request->status);

        Mail::assertSent(SetupReady::class, 1);
        Mail::assertSent(SetupReady::class, fn (SetupReady $mail) => $mail->hasTo($request->email));
        $this->assertNotNull($request->fresh()->told_at);

        $mail = new SetupReady($request);
        $mail->assertHasSubject('Your "Saltmarsh Yoga" schedule is ready to look at');
        $mail->assertSeeInHtml('/setup/'.$request->secret);
        $mail->assertSeeInText("- Tue 5 Jan, \u{2066}07:00\u{2069}: \u{2068}Morning flow\u{2069}\n- Thu 7 Jan");
        $mail->assertSeeInHtml(__('messages.describe_check_no_booking'));
        $mail->assertSeeInHtml(__('messages.describe_mail2_left_out', ['list' => __('messages.describe_topic_till')]));
        $mail->assertSeeInText(__('messages.describe_mail2_button').': ');
        // Their own words stay on the page.
        $mail->assertDontSeeInHtml('I teach yoga');
    }

    public function test_it_is_not_sent_again_after_a_change_or_when_it_goes_live(): void
    {
        $request = $this->build($this->request());
        $request->forceFill(['status' => SetupRequest::WORKING])->save();
        $request->forceFill(['status' => SetupRequest::READY])->save();
        app(PutLive::class)->handle($request->fresh());

        Mail::assertSent(SetupReady::class, 1);
    }

    public function test_a_schedule_that_is_gone_is_not_written_about(): void
    {
        $request = $this->build($this->request());
        $request->role->forceFill(['is_deleted' => true])->save();
        $request->forceFill(['status' => SetupRequest::WORKING, 'told_at' => null])->save();
        $request->forceFill(['status' => SetupRequest::READY])->save();
        Mail::assertSent(SetupReady::class, 1);

        // Or while the mail stood in the queue.
        $mailer = $this->mock(Mailer::class);
        $mailer->shouldNotReceive('send');
        $this->assertNull((new SetupReady($request->fresh()))->send($mailer));
    }

    public function test_one_that_was_not_made_says_the_same_whatever_the_reason(): void
    {
        $user = $this->person();
        foreach ([SetupRequest::REFUSED, SetupRequest::FAILED] as $status) {
            $this->request($user, ['status' => SetupRequest::WORKING])->forceFill(['status' => $status])->save();
        }

        Mail::assertSent(SetupNotMade::class, 2);
        (new SetupNotMade)->assertSeeInHtml(__('messages.describe_other_start'));
        (new SetupNotMade)->assertSeeInText('#upload');
    }

    public function test_a_held_one_waits_for_the_operator_and_a_blocked_account_is_told_nothing(): void
    {
        $held = $this->request(null, ['status' => SetupRequest::WORKING]);
        $held->forceFill(['status' => SetupRequest::HELD])->save();
        Mail::assertNothingSent();
        $this->assertNull($held->fresh()->told_at);

        $held->user->forceFill(['blocked_at' => now()])->saveQuietly();
        $held->fresh()->forceFill(['status' => SetupRequest::REFUSED])->save();
        Mail::assertNothingSent();
    }

    public function test_what_they_asked_for_and_we_have_not_got_is_counted_once_a_request(): void
    {
        $request = $this->build($this->request());
        $request->forceFill(['status' => SetupRequest::WORKING])->save();
        $request->forceFill(['status' => SetupRequest::READY])->save();

        $topic = SetupTopic::sole();
        $this->assertSame(['till', null, false], [$topic->topic, $topic->user_id, $topic->wants_mail]);
    }

    public function test_something_that_is_built_is_told_once_to_whoever_ticked_it_and_they_are_forgotten(): void
    {
        $asked = $this->person();
        $silent = $this->person(['email' => 'quiet@example.com']);
        foreach ([[$asked, true], [$asked, true], [$silent, false]] as [$user, $wants]) {
            $request = $this->request($user, ['status' => SetupRequest::READY, 'result' => ['topics' => ['till']]]);
            SetupTopics::note($request);
            SetupTopics::wantMail($request, 'till', $wants);
        }

        $tell = app(TellTopicIsBuilt::class);
        SetupTopics::decide('till', 'planned', 'https://eventschedule.com/docs/tickets');
        $this->assertSame(0, $tell->handle('till'));
        SetupTopics::decide('till', 'built', 'https://eventschedule.com/docs/tickets');
        $this->assertSame(1, $tell->handle('till'));
        $this->assertSame(0, $tell->handle('till'));

        Mail::assertSent(SetupTopicBuilt::class, 1);
        Mail::assertSent(SetupTopicBuilt::class, fn (SetupTopicBuilt $mail) => $mail->hasTo($asked->email));
        $this->assertSame(3, SetupTopic::where('topic', 'till')->count());
        $this->assertSame(0, SetupTopic::whereNotNull('user_id')->count());

        $mail = new SetupTopicBuilt('till', 'https://eventschedule.com/docs/tickets', true);
        $mail->assertSeeInHtml(__('messages.describe_mail3_few'));
        $mail->assertSeeInText('https://eventschedule.com/docs/tickets');
    }
}
