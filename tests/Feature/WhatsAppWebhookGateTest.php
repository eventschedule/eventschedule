<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Services\Admin\UsageTrackingService;
use App\Services\Ai\GeminiClient;
use App\Services\Schedules\ScheduleLimits;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * WhatsApp event creation is sold as Enterprise everywhere it is described, and every message runs
 * an AI parse. The webhook checked neither the plan nor the daily parse allowance, so any schedule
 * with a verified phone could create events by message, as often as it liked - and each parse was
 * recorded against an allowance nothing on this path ever read.
 *
 * The request is signed the way Twilio signs it, because an unsigned one is dropped before any of
 * this runs. Every outbound call is faked, and no AI key is configured, so the only request that
 * can leave is the WhatsApp reply itself.
 */
class WhatsAppWebhookGateTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const TWILIO_TOKEN = 'test-twilio-auth-token';

    private const PHONE = '+14155550123';

    private const MESSAGE = 'Jazz night at the Blue Room this Friday at 8pm';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            // isEnterprise() and aiParseDailyLimit() both answer "no limit" when not hosted, and
            // CI runs with IS_HOSTED=false, so the gates only exist if this is set.
            'app.hosted' => true,
            'services.twilio.sid' => 'ACtest',
            'services.twilio.token' => self::TWILIO_TOKEN,
            'services.twilio.from' => '+14155550100',
            // A message that gets past both gates reaches EventParser::parseEvent(), which gives
            // up without a key instead of calling out.
            'services.ai.text_provider' => 'gemini',
            'services.google.gemini_key' => null,
            'services.openai.api_key' => null,
        ]);

        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SMtest'], 201),
            '*' => Http::response([], 500),
        ]);
    }

    public function test_a_schedule_below_enterprise_is_told_so_and_nothing_is_parsed(): void
    {
        $role = $this->senderSchedule(['plan_type' => 'pro']);
        $this->assertFalse($role->isEnterprise(), 'the fixture must be below Enterprise');

        $this->sendWhatsApp(self::MESSAGE)->assertOk();

        $this->assertReplied(__('messages.whatsapp_requires_enterprise'));
        // One request in total, the reply: nothing reached an AI provider.
        Http::assertSentCount(1);
        $this->assertSame(0, Event::count());
    }

    public function test_a_schedule_over_its_daily_parse_allowance_gets_the_limit_reply(): void
    {
        $role = $this->senderSchedule();
        $limit = (new ScheduleLimits($role))->aiParseDailyLimit();
        $this->assertNotNull($limit, 'a hosted schedule has a daily parse allowance');

        // Seeded exactly the way canMakeAiParseRequest() counts: today's GEMINI_PARSE_EVENT row,
        // which is what EventParser::parseEvent() increments after every successful parse.
        UsageDaily::create([
            'date' => now()->toDateString(),
            'operation' => UsageTrackingService::GEMINI_PARSE_EVENT,
            'role_id' => $role->id,
            'count' => $limit,
        ]);
        $this->assertFalse((new ScheduleLimits($role))->canMakeAiParseRequest());

        $this->sendWhatsApp(self::MESSAGE)->assertOk();

        $this->assertReplied(__('messages.ai_text_daily_limit_reached', ['limit' => $limit]));
        Http::assertSentCount(1);
        $this->assertSame(0, Event::count());
    }

    public function test_an_enterprise_schedule_within_its_allowance_reaches_the_parser(): void
    {
        $role = $this->senderSchedule();
        $this->assertTrue($role->isEnterprise());
        $this->assertTrue((new ScheduleLimits($role))->canMakeAiParseRequest());

        $this->sendWhatsApp(self::MESSAGE)->assertOk();

        // With no AI key the parse comes back empty, so the reply is the parse failure: proof the
        // message got past both gates instead of being stopped at one of them.
        $this->assertReplied(__('messages.whatsapp_parse_failed'));
        $this->assertNotReplied(__('messages.whatsapp_requires_enterprise'));
    }

    public function test_selfhost_is_not_gated(): void
    {
        config(['app.hosted' => false]);

        // Below Enterprise and far past any hosted allowance: neither matters on selfhost, where
        // isEnterprise() is always true and there is no daily parse allowance at all.
        $role = $this->senderSchedule(['plan_type' => 'pro']);
        UsageDaily::create([
            'date' => now()->toDateString(),
            'operation' => UsageTrackingService::GEMINI_PARSE_EVENT,
            'role_id' => $role->id,
            'count' => 100000,
        ]);
        $this->assertTrue($role->isEnterprise());
        $this->assertNull((new ScheduleLimits($role))->aiParseDailyLimit());

        $this->sendWhatsApp(self::MESSAGE)->assertOk();

        $this->assertReplied(__('messages.whatsapp_parse_failed'));
        $this->assertNotReplied(__('messages.whatsapp_requires_enterprise'));
    }

    public function test_a_parsed_message_is_saved_as_an_event_with_its_new_performer_unfollowed(): void
    {
        // The model's answer, stood in for: parseEvent() posts to the provider over raw curl.
        config(['services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(fn () => [[
            'event_name' => 'Jazz Night',
            'event_date_time' => '2027-10-22 20:00',
            'event_duration' => 2,
            'category_id' => array_key_first(config('app.event_categories')),
            'performers' => [['name' => 'Brand New Quartet']],
        ]]);

        try {
            $role = $this->senderSchedule();
            $owner = $role->user;

            $this->sendWhatsApp(self::MESSAGE)->assertOk();
        } finally {
            GeminiClient::fakeResponses(null);
        }

        $event = Event::where('name', 'Jazz Night')->sole();
        $this->assertTrue($event->roles()->where('roles.id', $role->id)->exists());
        $act = Role::where('type', 'talent')->where('name', 'Brand New Quartet')->sole();
        $this->assertTrue($event->roles()->where('roles.id', $act->id)->exists());
        // A message makes no follower of the schedules it names (the save's followNewRoles = false).
        $this->assertFalse($owner->roles()->where('roles.id', $act->id)->exists());
        $this->assertReplied(__('messages.whatsapp_event_created', ['name' => 'Jazz Night', 'url' => $event->getGuestUrl($role->subdomain)])
            ."\n".Carbon::parse($event->starts_at)->setTimezone($role->timezone)->format('M j, Y g:ia'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function flyerDisks(): array
    {
        return [
            'local' => ['local', 'public/'],
            's3' => ['s3', ''],
        ];
    }

    #[DataProvider('flyerDisks')]
    public function test_the_picture_a_message_carried_is_copied_to_where_stored_files_live(string $disk, string $prefix): void
    {
        config(['filesystems.default' => $disk, 'services.google.gemini_key' => 'test-key']);
        Storage::fake($disk);
        $dir = storage_path('app/temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $temp = 'wa_flyer_'.uniqid().'.png';
        file_put_contents($dir.'/'.$temp, 'png-bytes');
        GeminiClient::fakeResponses(fn () => [[
            'event_name' => 'Pictured Night',
            'event_date_time' => '2027-10-22 20:00',
            'event_duration' => 2,
            'social_image' => $temp,
        ]]);

        try {
            $this->senderSchedule();
            $this->sendWhatsApp(self::MESSAGE)->assertOk();
        } finally {
            GeminiClient::fakeResponses(null);
            @unlink($dir.'/'.$temp);
        }

        $file = Event::where('name', 'Pictured Night')->sole()->getRawOriginal('flyer_image_url');
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.png$/', (string) $file);
        $this->assertSame('png-bytes', Storage::get($prefix.$file));
    }

    public function test_a_parsed_message_with_no_category_is_saved_without_one(): void
    {
        // The model often names no category. The door's own request skips the middleware that
        // turns '' into null, so it used to hand the save category_id = '', which MySQL refuses
        // for an integer column (1366): the sender was told "Could not create event".
        config(['services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(fn () => [[
            'event_name' => 'Uncategorised Night',
            'event_date_time' => '2027-10-22 20:00',
            'event_duration' => 2,
        ]]);

        try {
            $role = $this->senderSchedule();

            $this->sendWhatsApp(self::MESSAGE)->assertOk();
        } finally {
            GeminiClient::fakeResponses(null);
        }

        $this->assertNotReplied(__('messages.whatsapp_error'));
        $event = Event::where('name', 'Uncategorised Night')->sole();
        $this->assertNull($event->category_id);
        $this->assertTrue($event->roles()->where('roles.id', $role->id)->exists());
    }

    public function test_a_parsed_message_with_no_duration_is_saved_without_one(): void
    {
        // The model often names no length either, and the same request handed the save
        // duration = '' for a float column, which MySQL refuses (1265): "Could not create event".
        config(['services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(fn () => [[
            'event_name' => 'Open-ended Night',
            'event_date_time' => '2027-10-22 20:00',
        ]]);

        try {
            $this->senderSchedule();

            $this->sendWhatsApp(self::MESSAGE)->assertOk();
        } finally {
            GeminiClient::fakeResponses(null);
        }

        $this->assertNotReplied(__('messages.whatsapp_error'));
        $this->assertNull(Event::where('name', 'Open-ended Night')->sole()->duration);
    }

    /**
     * An owner whose verified phone is on their account and whose default schedule is the new one.
     */
    private function senderSchedule(array $attrs = []): Role
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', $attrs);

        // Quietly: on hosted, User's updating hook clears phone_verified_at whenever the phone
        // changes, which would undo the verification set in the same save.
        $owner->forceFill([
            'phone' => self::PHONE,
            'phone_verified_at' => now(),
            'default_role_id' => $role->id,
        ])->saveQuietly();

        return $role;
    }

    /** Anyone can post to the address; only what Twilio signed is read. */
    public function test_a_message_that_twilio_did_not_sign_is_answered_and_dropped(): void
    {
        $params = ['Body' => 'Jazz tomorrow 8pm', 'From' => 'whatsapp:'.self::PHONE, 'NumMedia' => '0'];
        $post = fn (array $headers) => $this->post(route('whatsapp.webhook'), $params, $headers)->assertOk()->assertHeader('Content-Type', 'text/xml; charset=UTF-8');

        $post([]);
        $post(['X-Twilio-Signature' => 'made-up']);
        // With no token there is nothing to check against: not even the empty key's own signature.
        $this->senderSchedule();
        config(['services.twilio.token' => null, 'services.google.gemini_key' => 'test-key']);
        $asked = 0;
        GeminiClient::fakeResponses(function () use (&$asked) {
            $asked++;

            return [];
        });
        try {
            $post(['X-Twilio-Signature' => base64_encode(hash_hmac('sha1', route('whatsapp.webhook').'Body'.$params['Body'].'From'.$params['From'].'NumMedia0', '', true))]);
        } finally {
            GeminiClient::fakeResponses(null);
        }

        $this->assertSame(0, $asked);
        Http::assertNothingSent();
    }

    /**
     * POST the webhook signed the way WhatsAppWebhookController::isFromTwilio() checks it: the full URL,
     * then every POST parameter sorted by key with key and value appended, HMAC-SHA1 with the
     * auth token, base64. The values are ones TrimStrings and ConvertEmptyStringsToNull leave
     * alone, so the controller verifies the same string that was signed.
     */
    private function sendWhatsApp(string $body): TestResponse
    {
        $url = route('whatsapp.webhook');
        $params = [
            'Body' => $body,
            'From' => 'whatsapp:'.self::PHONE,
            'NumMedia' => '0',
        ];

        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.$value;
        }

        // Posted in another order than they are signed in.
        return $this->post($url, array_reverse($params), [
            'X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $data, self::TWILIO_TOKEN, true)),
        ]);
    }

    private function assertReplied(string $message): void
    {
        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), 'api.twilio.com')
            && $request['To'] === 'whatsapp:'.self::PHONE
            && $request['Body'] === $message);
    }

    private function assertNotReplied(string $message): void
    {
        Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), 'api.twilio.com')
            && $request['Body'] === $message);
    }
}
