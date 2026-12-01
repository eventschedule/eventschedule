<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Jobs\SendQueuedEmail;
use App\Jobs\SendQueuedSms;
use App\Mail\ClaimRole;
use App\Mail\ClaimVenue;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Characterizes the hosted claim-invite block of SaveEvent (REFACTOR_PLAN.md S2.7):
 * on a hosted install, a published event mails or texts each UNCLAIMED, subscribed schedule on it
 * that the form ticked (`send_email_to_venue`, `send_email_to_members[<email>]`,
 * `send_sms_to_venue`, `send_sms_to_members[<phone>]`). No test reached this block before S2.7.
 *
 * Driven by a direct saveEvent() call with the fields the event form posts, because the hosted
 * switch is flipped inside the test and the form's routes were registered for the testing branch.
 */
class EventSaveClaimInviteCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
        config(['services.twilio.sid' => 'AC-test', 'services.twilio.token' => 'token', 'services.twilio.from' => '+15005550006']);
        Bus::fake([SendQueuedEmail::class, SendQueuedSms::class]);
    }

    private function placeholder(string $type, array $attrs): Role
    {
        $role = new Role;
        $role->subdomain = 'ph'.strtolower(Str::random(10));
        $role->type = $type;
        $role->name = $attrs['name'] ?? 'Placeholder';
        $role->timezone = 'America/New_York';
        $role->plan_type = 'free';
        foreach ($attrs as $key => $value) {
            $role->{$key} = $value;
        }
        $role->save();

        return $role->fresh();
    }

    private function save(User $owner, Role $schedule, array $fields): Event
    {
        $this->actingAs($owner);

        $request = new Request(array_merge([
            'name' => 'Invite Night',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $owner);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, null, true, 'America/New_York'))->event;
    }

    private function member(Role $role): array
    {
        return [UrlUtils::encodeId($role->id) => array_filter(['name' => $role->name, 'email' => $role->email, 'phone' => $role->phone])];
    }

    /** @return array<int, SendQueuedEmail> */
    private function mails(): array
    {
        return Bus::dispatched(SendQueuedEmail::class)->all();
    }

    private static function read(object $job, string $property): mixed
    {
        return (fn () => $this->{$property})->call($job);
    }

    public function test_hosted_publish_mails_each_ticked_unclaimed_subscribed_schedule_in_its_own_language(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent', ['email' => 'ownact@gmail.com']);

        $venue = $this->placeholder('venue', ['name' => 'Open Room', 'email' => 'room@gmail.com', 'language_code' => 'de']);
        $invited = $this->placeholder('talent', ['name' => 'Invited Act', 'email' => 'invited@gmail.com', 'language_code' => 'fr']);
        $notTicked = $this->placeholder('talent', ['name' => 'Quiet Act', 'email' => 'quiet@gmail.com']);
        $unsubscribed = $this->placeholder('talent', ['name' => 'Gone Act', 'email' => 'gone@gmail.com', 'is_subscribed' => false]);
        $claimedOwner = $this->createOwner();
        $claimed = $this->createRole($claimedOwner, 'talent', ['name' => 'Claimed Act', 'email' => 'claimed@gmail.com']);

        $this->save($owner, $schedule, [
            'venue_id' => UrlUtils::encodeId($venue->id),
            'members' => $this->member($invited) + $this->member($notTicked) + $this->member($unsubscribed) + $this->member($claimed),
            'send_email_to_venue' => '1',
            'send_email_to_members' => [
                'invited@gmail.com' => '1',
                'gone@gmail.com' => '1',
                'claimed@gmail.com' => '1',
                'ownact@gmail.com' => '1',
            ],
        ]);

        $mails = $this->mails();
        $this->assertCount(2, $mails);

        $byRecipient = [];
        foreach ($mails as $job) {
            $byRecipient[self::read($job, 'recipient')] = $job;
        }
        ksort($byRecipient);
        $this->assertSame(['invited@gmail.com', 'room@gmail.com'], array_keys($byRecipient));

        $venueJob = $byRecipient['room@gmail.com'];
        $this->assertInstanceOf(ClaimVenue::class, self::read($venueJob, 'mailable'));
        $this->assertNull(self::read($venueJob, 'roleId'));
        $this->assertSame('de', self::read($venueJob, 'locale'));

        $actJob = $byRecipient['invited@gmail.com'];
        $mailable = self::read($actJob, 'mailable');
        $this->assertInstanceOf(ClaimRole::class, $mailable);
        $this->assertSame($invited->id, self::read($mailable, 'role')->id);
        $this->assertNull(self::read($actJob, 'roleId'));
        $this->assertSame('fr', self::read($actJob, 'locale'));

        Bus::assertNotDispatched(SendQueuedSms::class);
    }

    public function test_a_draft_sends_no_invitation(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $venue = $this->placeholder('venue', ['email' => 'room@gmail.com']);

        $this->save($owner, $schedule, [
            'venue_id' => UrlUtils::encodeId($venue->id),
            'is_draft' => '1',
            'send_email_to_venue' => '1',
        ]);

        Bus::assertNotDispatched(SendQueuedEmail::class);
    }

    public function test_selfhost_sends_no_invitation(): void
    {
        config(['app.hosted' => false]);

        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $venue = $this->placeholder('venue', ['email' => 'room@gmail.com']);

        $this->save($owner, $schedule, [
            'venue_id' => UrlUtils::encodeId($venue->id),
            'send_email_to_venue' => '1',
        ]);

        Bus::assertNotDispatched(SendQueuedEmail::class);
    }

    public function test_a_schedule_with_an_address_is_mailed_never_texted(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $both = $this->placeholder('talent', ['name' => 'Both Ways', 'email' => 'both@gmail.com', 'phone' => '+14155550111']);

        $this->save($owner, $schedule, [
            'members' => $this->member($both),
            'send_sms_to_members' => ['+14155550111' => '1'],
        ]);

        Bus::assertNotDispatched(SendQueuedEmail::class);
        Bus::assertNotDispatched(SendQueuedSms::class);
    }

    public function test_hosted_publish_texts_each_ticked_phone_only_schedule_a_sign_up_link_kept_thirty_days(): void
    {
        // Numbers outside +1: a +1 number is mailed or left alone, never texted unasked
        // (SmsService::mayNotify(), SmsUsNumbersTest).
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $venue = $this->placeholder('venue', ['name' => 'Phone Room', 'phone' => '+447700900100']);
        $texted = $this->placeholder('talent', ['name' => 'Texted Act', 'phone' => '+447700900101']);
        $quiet = $this->placeholder('talent', ['name' => 'Untexted Act', 'phone' => '+447700900102']);

        $name = "Line one\r\nline two ".str_repeat('x', 80);

        $this->save($owner, $schedule, [
            'name' => $name,
            'venue_id' => UrlUtils::encodeId($venue->id),
            'members' => $this->member($texted) + $this->member($quiet),
            'send_sms_to_venue' => '1',
            'send_sms_to_members' => ['+447700900101' => '1'],
        ]);

        Bus::assertNotDispatched(SendQueuedEmail::class);

        $texts = Bus::dispatched(SendQueuedSms::class)->all();
        $this->assertCount(2, $texts);

        $byPhone = [];
        foreach ($texts as $job) {
            $byPhone[$job->to] = $job->message;
        }
        ksort($byPhone);
        $this->assertSame(['+447700900100', '+447700900101'], array_keys($byPhone));

        $eventName = str_replace(["\r", "\n"], ' ', Str::limit($name, 60));
        $this->assertStringNotContainsString("\n", $eventName);

        foreach ($byPhone as $phone => $message) {
            $this->assertMatchesRegularExpression('/sms_token=([A-Za-z0-9]{40})/', $message);
            preg_match('/sms_token=([A-Za-z0-9]{40})/', $message, $m);
            $token = $m[1];

            $this->assertSame(
                __('messages.sms_claim_message', ['event' => $eventName, 'url' => route('sign_up', ['sms_token' => $token])]),
                $message
            );
            $this->assertSame($phone, Cache::get('sms_signup_'.$token));
        }

        $this->travel(29)->days();
        foreach ($byPhone as $phone => $message) {
            preg_match('/sms_token=([A-Za-z0-9]{40})/', $message, $m);
            $this->assertSame($phone, Cache::get('sms_signup_'.$m[1]));
        }

        $this->travel(2)->days();
        foreach ($byPhone as $message) {
            preg_match('/sms_token=([A-Za-z0-9]{40})/', $message, $m);
            $this->assertNull(Cache::get('sms_signup_'.$m[1]));
        }
    }

    public function test_no_text_when_sms_is_not_configured(): void
    {
        config(['services.twilio.sid' => null]);

        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $texted = $this->placeholder('talent', ['name' => 'Texted Act', 'phone' => '+14155550101']);

        $this->save($owner, $schedule, [
            'members' => $this->member($texted),
            'send_sms_to_members' => ['+14155550101' => '1'],
        ]);

        Bus::assertNotDispatched(SendQueuedSms::class);
    }
}
