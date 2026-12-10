<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Services\Ai\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins two parts of WhatsAppWebhookController::handle() ahead of their becoming steps of their own
 * (the size baseline, docs/REFACTOR_PLAN.md A9): the picture a message carries (fetched from
 * Twilio only when it is an image, handed to the parser, and the temporary file removed after),
 * and the reply that confirms an event (its date on the schedule's clock, a span of days written
 * three ways). Twilio and the model are stood in for; WhatsAppWebhookGateTest holds the gates.
 */
class WhatsAppMessageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const TWILIO_TOKEN = 'test-twilio-auth-token';

    private const PHONE = '+14155550123';

    /** What the parser was handed, per call: [prompt, image bytes]. */
    private array $parsed = [];

    /** A picture the parser accepts: a real image, which it measures before sending. */
    private string $picture = '';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true,
            'services.twilio.sid' => 'ACtest',
            'services.twilio.token' => self::TWILIO_TOKEN,
            'services.twilio.from' => '+14155550100',
            'services.ai.text_provider' => 'gemini',
            'services.google.gemini_key' => 'test-key',
            'services.openai.api_key' => null,
        ]);

        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        $this->picture = ob_get_clean();

        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SMtest'], 201),
            'media.twilio.com/*' => Http::response($this->picture, 200),
            '*' => Http::response([], 500),
        ]);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        parent::tearDown();
    }

    private function answer(array $row): void
    {
        GeminiClient::fakeResponses(function ($prompt, $imageData) use ($row) {
            $this->parsed[] = [$prompt, $imageData];

            return [$row];
        });
    }

    private function senderSchedule(array $attrs = []): Role
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', $attrs);
        $owner->forceFill(['phone' => self::PHONE, 'phone_verified_at' => now(), 'default_role_id' => $role->id])->saveQuietly();

        return $role;
    }

    private function sendWhatsApp(string $body, array $extra = []): TestResponse
    {
        $url = route('whatsapp.webhook');
        $params = array_merge(['Body' => $body, 'From' => 'whatsapp:'.self::PHONE, 'NumMedia' => '0'], $extra);

        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.$value;
        }

        return $this->post($url, $params, ['X-Twilio-Signature' => base64_encode(hash_hmac('sha1', $data, self::TWILIO_TOKEN, true))]);
    }

    private function replies(): array
    {
        return Http::recorded(fn (ClientRequest $request) => str_contains($request->url(), 'api.twilio.com'))
            ->map(fn ($pair) => $pair[0]['Body'])->values()->all();
    }

    private function tempFiles(): array
    {
        return glob(storage_path('app/temp').'/whatsapp_*') ?: [];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function spans(): array
    {
        return [
            'one day' => ['2027-10-22 20:00', '2', 'Oct 22, 2027 8:00pm'],
            'days in one month' => ['2027-10-22 20:00', '48', 'Oct 22 - 24, 2027'],
            'across a month' => ['2027-10-30 20:00', '72', 'Oct 30 - Nov 2, 2027'],
            'across a year' => ['2027-12-30 20:00', '72', 'Dec 30, 2027 - Jan 2, 2028'],
        ];
    }

    #[DataProvider('spans')]
    public function test_the_reply_names_the_event_and_its_dates(string $startsAt, string $hours, string $when): void
    {
        $role = $this->senderSchedule(['timezone' => 'America/Chicago']);
        $this->answer(['event_name' => 'Long Night', 'event_date_time' => $startsAt, 'event_duration' => (float) $hours]);

        $this->sendWhatsApp('Long night')->assertOk();

        $event = Event::where('name', 'Long Night')->sole();
        $this->assertSame([__('messages.whatsapp_event_created', ['name' => 'Long Night', 'url' => $event->getGuestUrl($role->subdomain)])."\n".$when], $this->replies());
    }

    /** @return array<string, array{0: string}> */
    public static function pictures(): array
    {
        return [
            'png' => ['image/png'],
            'jpeg' => ['image/jpeg'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
        ];
    }

    #[DataProvider('pictures')]
    public function test_a_picture_is_fetched_handed_to_the_parser_and_removed(string $type): void
    {
        $this->senderSchedule();
        $this->answer(['event_name' => 'Pictured', 'event_date_time' => '2027-10-22 20:00', 'event_duration' => 2]);
        $before = $this->tempFiles();

        $this->sendWhatsApp('', ['NumMedia' => '1', 'MediaContentType0' => $type, 'MediaUrl0' => 'https://media.twilio.com/m/1'])->assertOk();

        $this->assertContains($this->picture, array_column($this->parsed, 1), 'the parser is handed the picture');
        $this->assertSame($before, $this->tempFiles(), 'the temporary file is removed');
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://media.twilio.com/m/1'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('ACtest:'.self::TWILIO_TOKEN)));
        $this->assertTrue(Event::where('name', 'Pictured')->exists());
    }

    public function test_a_file_that_is_not_a_picture_is_not_fetched(): void
    {
        $this->senderSchedule();
        $this->answer(['event_name' => 'Text Only', 'event_date_time' => '2027-10-22 20:00', 'event_duration' => 2]);

        $this->sendWhatsApp('A text', ['NumMedia' => '1', 'MediaContentType0' => 'application/pdf', 'MediaUrl0' => 'https://media.twilio.com/m/2'])->assertOk();

        Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), 'media.twilio.com'));
        $this->assertSame([null], array_unique(array_column($this->parsed, 1)));
    }

    public function test_a_picture_with_no_address_or_none_counted_is_not_fetched(): void
    {
        $this->senderSchedule();
        $this->answer(['event_name' => 'Text Only', 'event_date_time' => '2027-10-22 20:00', 'event_duration' => 2]);

        $this->sendWhatsApp('A text', ['NumMedia' => '1', 'MediaContentType0' => 'image/png', 'MediaUrl0' => ''])->assertOk();
        $this->sendWhatsApp('A text', ['NumMedia' => '0', 'MediaContentType0' => 'image/png', 'MediaUrl0' => 'https://media.twilio.com/m/3'])->assertOk();

        Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), 'media.twilio.com'));
    }

    public function test_a_picture_twilio_will_not_give_is_an_empty_message(): void
    {
        // Answered 500 by the catch-all fake in setUp().
        $this->senderSchedule();
        $this->answer(['event_name' => 'Never', 'event_date_time' => '2027-10-22 20:00']);

        $this->sendWhatsApp('', ['NumMedia' => '1', 'MediaContentType0' => 'image/png', 'MediaUrl0' => 'https://other.twilio.com/m/4'])->assertOk();

        $this->assertSame([], $this->parsed);
        $this->assertContains(__('messages.whatsapp_empty_message'), $this->replies());
    }
}
