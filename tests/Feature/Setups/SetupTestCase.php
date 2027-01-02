<?php

namespace Tests\Feature\Setups;

use App\Jobs\BuildSetup;
use App\Models\Event;
use App\Models\Role;
use App\Models\SetupRequest;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Services\Setups\SetupPictures;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Support\QueryGuard;
use Tests\TestCase;

/** A confirmed setup request, and a model that answers what a test tells it to. */
abstract class SetupTestCase extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    /** What the model answers, by the stage that asks: an array, null, or a closure given the prompt and the options. */
    protected array $says = [];

    /** @var list<array{stage: string, prompt: string, options: array<string, mixed>}> */
    protected array $asked = [];

    protected const WORDS = 'I teach yoga in the park, Tuesdays and Thursdays at 7 in the morning, 12 pounds, and I want people to sign up. Twelve places a class. It has to work with our till.';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Storage::fake(config('filesystems.default'));
        config([
            'app.hosted' => true, 'app.is_testing' => false, 'queue.default' => 'sync',
            'services.google.gemini_key' => 'test-key', 'services.ai.text_provider' => 'gemini',
        ]);
        // A Friday.
        Carbon::setTestNow('2027-01-01 12:00:00');

        $this->says = ['setup.screen' => ['verdict' => 'clean'], 'setup.screen_finished' => ['verdict' => 'clean'], 'setup.read' => $this->yoga(), 'setup.change' => []];
        GeminiClient::fakeResponses(function ($prompt, $image, $purpose, $options) {
            $stage = (string) ($options['stage'] ?? $purpose);
            $this->asked[] = ['stage' => $stage, 'prompt' => $prompt, 'options' => $options];
            $says = $this->says[$stage] ?? null;
            $says = $says instanceof \Closure ? $says($prompt, $options) : $says;

            return $says === null ? null : [$says];
        });
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Every event goes through SaveEvent, the write path of every door, so what one save asks is asked
     * once for each event. What the setup itself asks is not.
     */
    protected function onlyTheSavesRepeat(): void
    {
        $own = array_filter(QueryGuard::takePendingSince(0), fn (array $finding) => preg_match('#\|app/(Actions|Services)/Setups/|\|app/Jobs/BuildSetup#', strstr($finding['key'], '|app/Jobs/BuildSetup.php', true) ?: $finding['key']));
        $this->assertSame([], array_values(array_column($own, 'key')));
    }

    /** @return array<string, mixed> */
    protected function yoga(array $over = []): array
    {
        return array_replace([
            'type' => 'talent', 'name' => 'Saltmarsh Yoga', 'line' => 'Yoga in the park', 'about' => 'Slow mornings outdoors.',
            'language' => 'en', 'timezone' => 'Europe/London', 'country' => 'gb', 'accent' => '#2f6b4f',
            'events' => [[
                'name' => 'Morning flow', 'about' => 'Bring a mat.', 'time' => '07:00', 'minutes' => 60, 'repeats' => 'weekly', 'days' => [2, 4],
                'place' => ['name' => 'Mill Park', 'city' => 'Saltmarsh'], 'price' => 12, 'currency' => 'GBP', 'signup' => true, 'places' => 12, 'category' => 7,
            ]],
            'missing' => ['till'],
            'phrases' => [
                ['quote' => 'work with our till', 'ref' => 'till'], ['quote' => 'yoga in the park', 'ref' => 'place'],
                ['quote' => 'Tuesdays and Thursdays', 'ref' => 'times'], ['quote' => '12 pounds', 'ref' => 'price'],
                ['quote' => 'the park, Tuesdays', 'ref' => 'events'], ['quote' => 'green all over', 'ref' => 'look'], ['quote' => 'sign up', 'ref' => 'signup'],
            ],
        ], $over);
    }

    protected function person(array $with = []): User
    {
        return User::factory()->create($with + ['email' => 'maya@example.com', 'email_verified_at' => now(), 'timezone' => 'Europe/London']);
    }

    protected function request(?User $user = null, array $with = []): SetupRequest
    {
        $user ??= $this->person();

        return SetupRequest::create($with + [
            'email' => $user->email, 'user_id' => $user->id, 'words' => self::WORDS, 'language_code' => 'en', 'timezone' => 'Europe/London',
            'door' => 'words', 'address' => '203.0.113.9', 'status' => SetupRequest::CONFIRMED, 'confirmed_at' => now(),
        ]);
    }

    protected function build(SetupRequest $request): SetupRequest
    {
        BuildSetup::dispatchSync($request->id);

        return $request->refresh();
    }

    protected function picture(string $name = 'flyer.png', int $wide = 400, int $high = 300): array
    {
        $image = imagecreatetruecolor($wide, $high);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 40, 40));
        ob_start();
        imagepng($image);
        $path = SetupPictures::FOLDER.'/'.$name;
        SetupPictures::disk()->put($path, (string) ob_get_clean());

        return ['id' => $name, 'path' => $path, 'kind' => 'image/png', 'used_as' => null, 'width' => $wide, 'height' => $high];
    }

    /** @return Collection<int, Event> */
    protected function eventsOf(Role $role): Collection
    {
        return Event::where('creator_role_id', $role->id)->orderBy('id')->get();
    }

    /** @return list<string> */
    protected function stages(): array
    {
        return array_column($this->asked, 'stage');
    }
}
