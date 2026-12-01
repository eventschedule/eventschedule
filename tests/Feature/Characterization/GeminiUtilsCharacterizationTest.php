<?php

namespace Tests\Feature\Characterization;

use App\Exceptions\ContentModerationException;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Utils\GeminiUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\NullHandler;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * GeminiUtils's answers pinned before lane 18b files its groups into classes of their own: the
 * name matcher, the generation config, the prompts each AI feature builds (details, style, the
 * images and the flyer), what each feature does with the model's answer, the batch translations,
 * the part list, the structured answer, and the image request and response. The values are
 * today's, read off the code, not a judgement of them.
 *
 * Nothing here reaches Google or OpenAI: text answers come from GeminiUtils::fakeResponses(), the
 * keys are pinned empty (phpunit.xml), and an image request is built and never sent.
 *
 * The prompts are built from config/ai_prompts.php with every string replaced by a marker that
 * names its key and keeps its placeholders, so what is pinned is how the code assembles a prompt,
 * and a change to a prompt's wording does not touch this test. The expected values live in
 * tests/fixtures/gemini_characterization.json; GEMINI_CHAR_WRITE=1 rewrites it from the code.
 */
class GeminiUtilsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const FIXTURE = 'tests/fixtures/gemini_characterization.json';

    /** @var list<array<string, mixed>> */
    private array $calls = [];

    private array $answers = [];

    /** What was logged since the last read: [level, message, context]. */
    private array $logs = [];

    private static ?array $expected = null;

    private static array $recorded = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai_prompts' => $this->markers(config('ai_prompts'), 'ai_prompts')]);
        config(['services.google.gemini_key' => '', 'services.openai.api_key' => '', 'services.ai.text_provider' => 'gemini']);

        $this->calls = [];
        $this->answers = [];
        $this->logs = [];
        // A channel of its own at debug: a message below the install's LOG_LEVEL is never
        // logged and raises no event (warning on CI, from .env.example), and the info lines are
        // pinned too.
        config(['logging.channels.gemini_characterization' => ['driver' => 'monolog', 'handler' => NullHandler::class, 'level' => 'debug']]);
        Log::setDefaultDriver('gemini_characterization');
        Events::listen(MessageLogged::class, function (MessageLogged $e) {
            $this->logs[] = [$e->level, $e->message, $e->context];
        });
        GeminiUtils::fakeResponses(function ($prompt, $imageData, $purpose, $options) {
            $this->calls[] = ['prompt' => $prompt, 'image' => $imageData, 'purpose' => $purpose, 'options' => $options];

            return array_shift($this->answers);
        });
    }

    protected function tearDown(): void
    {
        GeminiUtils::fakeResponses(null);

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (getenv('GEMINI_CHAR_WRITE') && self::$recorded !== []) {
            $path = dirname(__DIR__, 3).'/'.self::FIXTURE;
            $all = is_file($path) ? json_decode(file_get_contents($path), true) : [];
            ksort(self::$recorded);
            file_put_contents($path, json_encode(array_merge($all, self::$recorded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        parent::tearDownAfterClass();
    }

    private function markers(mixed $value, string $path): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->markers($v, $path.'.'.$k);
            }

            return $out;
        }

        if (! is_string($value)) {
            return $value;
        }

        preg_match_all('/:[a-z_]+/', $value, $m);

        return '<'.$path.(count($m[0]) ? ' '.implode(' ', $m[0]) : '').'>';
    }

    private function pin(string $label, mixed $actual): void
    {
        $actual = json_decode(json_encode($actual, JSON_PARTIAL_OUTPUT_ON_ERROR), true);

        if (getenv('GEMINI_CHAR_WRITE')) {
            self::$recorded[$label] = $actual;
            $this->addToAssertionCount(1);

            return;
        }

        self::$expected ??= json_decode(file_get_contents(base_path(self::FIXTURE)), true);
        $this->assertArrayHasKey($label, self::$expected, "no pinned value for {$label}");
        $this->assertSame(self::$expected[$label], $actual, $label);
    }

    /** The calls made since the last read, without their image bytes (pinned as a length). */
    private function takeCalls(): array
    {
        $calls = array_map(function ($c) {
            $c['image'] = $c['image'] === null ? null : strlen((string) $c['image']);
            if (isset($c['options']['images'])) {
                $c['options']['images'] = count($c['options']['images']);
            }

            return $c;
        }, $this->calls);
        $this->calls = [];

        return $calls;
    }

    private function takeLogs(): array
    {
        // A row's id changes from run to run; that one was logged is what is pinned.
        $logs = array_map(function ($log) {
            if (isset($log[2]['role_id'])) {
                $log[2]['role_id'] = 'id';
            }

            return $log;
        }, $this->logs);
        $this->logs = [];

        return $logs;
    }

    private function venue(array $attrs = []): Role
    {
        return $this->createRole($this->createOwner(), 'venue', $attrs + [
            'name' => 'Harbour Hall',
            'short_description' => 'Jazz by the water, every night of the week.',
            'accent_color' => '#336699',
            'font_family' => 'Roboto',
            'address1' => '1 Pier Road',
            'city' => 'Portland',
            'country_code' => 'us',
        ]);
    }

    public function test_normalize_for_match_answers_as_it_does_today(): void
    {
        $inputs = [null, '', '  The Blue Room  ', 'Café Église', "Mary\u{2019}s Bar", 'Mary\'s Bar', "\u{201C}Quoted\u{201D}", "A\u{2013}B\u{2014}C\u{2015}D",
            "No\u{00A0}Break", "Zero\u{200B}Width\u{FEFF}", "Dir\u{200E}\u{202A}ected\u{2069}", "\u{05E9}\u{05B8}\u{05DC}\u{05D5}\u{05B9}\u{05DD}", "\u{05D1}\u{05F3}\u{05F4}",
            '東京ドーム', 'La Cigale', 'Les Trois', 'Der Keller', 'An Bar', 'A Bar', 'the', 'Thebe', 'Rock & Roll!!', '`Back`tick', "Smart \u{2018}x\u{201B} \u{201A}y\u{201E} \u{201F}z",
            'ÅNGSTRÖM 42', "ab\u{200B}cd", "ab\u{200C}cd", "ab\u{200D}cd", "ab\u{200E}cd", "ab\u{200F}cd", "ab\u{202A}cd", "ab\u{202B}cd",
            "ab\u{202C}cd", "ab\u{202D}cd", "ab\u{202E}cd", "ab\u{2066}cd", "ab\u{2067}cd", "ab\u{2068}cd", "ab\u{2069}cd", "ab\u{FEFF}cd", "ab\u{2018}cd",
            "ab\u{2019}cd", "ab\u{201A}cd", "ab\u{201B}cd", "ab\u{201C}cd", "ab\u{201D}cd", "ab\u{201E}cd", "ab\u{201F}cd", "ab\u{05F3}cd", "ab\u{05F4}cd", 'il Duomo', 'het Huis', 'los lobos', 'las Vegas', 'el Rey', 'die Halle', 'das Haus', 'le Bar', 'Ünïcödé', "\u{202B}\u{202C}\u{202D}\u{202E}\u{2066}\u{2067}\u{2068}x\u{200C}\u{200D}\u{200F}"];

        $out = [];
        foreach ($inputs as $in) {
            $out[] = [$in, GeminiUtils::normalizeForMatch($in)];
        }

        $this->pin('normalizeForMatch', $out);
    }

    public function test_generation_config_for_answers_as_it_does_today(): void
    {
        $gen = ['temperature' => 0.2, 'top_p' => 0.9, 'topP' => 1, 'top_k' => 3, 'topK' => 4, 'response_schema' => ['type' => 'object']];

        $this->pin('generationConfigFor', [
            GeminiUtils::generationConfigFor('gemini-2.5-flash', $gen, 'content'),
            GeminiUtils::generationConfigFor('gemini-3.5-flash', $gen, 'content'),
            GeminiUtils::generationConfigFor('gemini-3.5-flash', $gen, 'translation'),
            GeminiUtils::generationConfigFor('gemini-3.5-flash', $gen, 'other'),
            GeminiUtils::generationConfigFor('gemini-3.5-flash', $gen, 'content', 'high'),
            GeminiUtils::generationConfigFor('gemini-3.5-flash', $gen, 'content', GeminiUtils::THINKING_MODEL_DEFAULT),
            GeminiUtils::generationConfigFor('gemini-3.5-flash', $gen + ['thinkingConfig' => ['x' => 1]], 'content'),
            GeminiUtils::generationConfigFor('gemini-3.5-flash', $gen + ['thinking_config' => ['x' => 1]], 'content'),
            GeminiUtils::generationConfigFor('gpt-4o', $gen, 'content'),
            GeminiUtils::generationConfigFor('gemini-10-pro', [], 'content'),
            GeminiUtils::DEFAULT_MODEL,
        ]);
    }

    public function test_the_details_prompts_and_answers_are_today_s(): void
    {
        $out = [];
        foreach (['venue', 'talent', 'curator'] as $type) {
            foreach ([['description', 'short_description'], ['description'], ['short_description']] as $elements) {
                $out[] = GeminiUtils::buildScheduleDetailsPrompt('Harbour Hall', $type, null, $elements, null);
                $out[] = GeminiUtils::buildScheduleDetailsPrompt('Harbour Hall', $type, 'Short', $elements, 'Existing words');
                $out[] = GeminiUtils::buildEventDetailsPrompt('Late Set', null, 'Harbour Hall', $type, $elements + [5 => 'category_id'], null);
                $out[] = GeminiUtils::buildEventDetailsPrompt('Late Set', 'Short', 'Harbour Hall', $type, $elements, 'Existing words');
            }
        }
        $this->pin('detailsPrompts', $out);

        $long = str_repeat('s', 230);
        $this->answers = [
            [['short_description' => $long, 'description' => 'D1', 'other' => 'x']],
            ['short_description' => 'flat', 'description' => 'D2'],
            [],
            null,
            [['description' => 'only']],
            [['short_description' => $long, 'description' => 'E1', 'category_id' => '4']],
            [['category_id' => 99]],
            [['category_id' => 'abc', 'description' => 'E2']],
            null,
            ['short_description' => 'flat event', 'description' => 'E3'],
            [['short_description' => 'S4', 'description' => 'not asked']],
        ];
        $results = [
            GeminiUtils::generateScheduleDetails('Harbour Hall', 'venue', 'Short', ['short_description', 'description'], 'Old', null, 'Keep it warm'),
            GeminiUtils::generateScheduleDetails('Harbour Hall', 'talent', null, ['short_description', 'description']),
            GeminiUtils::generateScheduleDetails('Harbour Hall', 'venue', null, ['description']),
            GeminiUtils::generateScheduleDetails('Harbour Hall', 'venue', null, ['description'], null, 'My own prompt'),
            GeminiUtils::generateScheduleDetails('Harbour Hall', 'venue', null, ['short_description']),
            GeminiUtils::generateEventDetails('Late Set', null, 'Harbour Hall', 'venue', ['short_description', 'description', 'category_id'], null, null, 'Mention the view'),
            GeminiUtils::generateEventDetails('Late Set', null, 'Harbour Hall', 'venue', ['category_id']),
            GeminiUtils::generateEventDetails('Late Set', null, 'Harbour Hall', 'venue', ['category_id', 'description'], null, 'Custom event prompt'),
            GeminiUtils::generateEventDetails('Late Set', null, 'Harbour Hall', 'venue', ['description']),
            GeminiUtils::generateEventDetails('Late Set', null, 'Harbour Hall', 'venue', ['short_description', 'description']),
            GeminiUtils::generateEventDetails('Late Set', null, 'Harbour Hall', 'venue', ['short_description']),
        ];
        $this->pin('detailsAnswers', ['results' => $results, 'calls' => $this->takeCalls()]);
    }

    public function test_the_style_prompt_and_answer_are_today_s(): void
    {
        $role = $this->venue();
        $this->createEvent($role, ['category_id' => 4]);
        $this->createEvent($role, ['category_id' => 6]);
        $plain = $this->venue(['short_description' => null, 'accent_color' => '', 'font_family' => '', 'type' => 'curator']);

        $prompts = [];
        foreach ([$role, $plain] as $r) {
            $prompts[] = GeminiUtils::buildScheduleStylePrompt($r, ['accent_color', 'font'], 'moody', []);
            $prompts[] = GeminiUtils::buildScheduleStylePrompt($r, ['accent_color'], null, ['accent_color' => '#111111', 'font_family' => 'Lato']);
            $prompts[] = GeminiUtils::buildScheduleStylePrompt($r, ['font'], null, ['accent_color' => '#111111', 'font_family' => 'Lato']);
            $prompts[] = GeminiUtils::buildScheduleStylePrompt($r, [], null, []);
        }
        // The font list is long and is the same in each: pinned by its length and ends.
        $prompts = array_map(fn ($p) => preg_replace_callback('/:font_list|(?<=font_family )([^>]{200,})/', fn ($m) => strlen($m[0]).':'.substr($m[0], 0, 40).'...'.substr($m[0], -40), $p), $prompts);
        $this->pin('stylePrompts', $prompts);

        $this->answers = [
            [['accent_color' => '#ABCDEF', 'font_family' => 'Roboto']],
            [['accent_color' => 'red', 'font_family' => 'Not A Font']],
            null,
            ['accent_color' => '#123456'],
            [['accent_color' => '#654321', 'font_family' => 'Roboto']],
        ];
        $results = [
            GeminiUtils::generateScheduleStyle($role, ['accent_color', 'font'], 'moody', []),
            GeminiUtils::generateScheduleStyle($role, ['accent_color', 'font'], null, ['accent_color' => '#000000']),
            GeminiUtils::generateScheduleStyle($role, ['accent_color'], null, [], 'Custom style prompt'),
            GeminiUtils::generateScheduleStyle($plain, ['accent_color'], null, []),
            // No image key: the image step fails as a whole and says so.
            GeminiUtils::generateScheduleStyle($role, ['header_image'], null, []),
            GeminiUtils::generateScheduleStyle($role, [], null, []),
            GeminiUtils::generateScheduleStyle($role, ['font'], null, []),
        ];
        // The prompts are pinned above; here by length and hash, with what went with them.
        $calls = array_map(function ($c) {
            $c['prompt'] = strlen($c['prompt']).':'.md5($c['prompt']);

            return $c;
        }, $this->takeCalls());
        $this->pin('styleAnswers', ['results' => $results, 'calls' => $calls, 'logs' => $this->takeLogs()]);
    }

    public function test_the_image_prompts_are_today_s(): void
    {
        $role = $this->venue();
        $this->createEvent($role, ['category_id' => 4]);
        $this->createEvent($role, ['category_id' => 12]);
        $this->createEvent($role, ['category_id' => 4, 'is_accepted' => false]);
        $every = $this->venue(['name' => 'Every Hall']);
        foreach (range(1, 13) as $category) {
            $this->createEvent($every, ['category_id' => $category]);
        }
        $talent = $this->createRole($this->createOwner(), 'talent', ['name' => 'The Owls', 'short_description' => str_repeat('long ', 60)]);
        $curator = $this->createRole($this->createOwner(), 'curator', ['name' => 'City Guide']);

        $out = [];
        foreach ([$role, $talent, $curator, $every] as $r) {
            $out[] = GeminiUtils::buildProfileImagePrompt($r, '#336699', 'neon');
            $out[] = GeminiUtils::buildProfileImagePrompt($r, '', null);
            $out[] = GeminiUtils::buildHeaderImagePrompt($r, '#336699', 'neon', 'Accent color: red.');
            $out[] = GeminiUtils::buildHeaderImagePrompt($r, '#336699', null);
            $out[] = GeminiUtils::buildBackgroundImagePrompt($r, '#336699', 'neon', 'Accent color: red.');
            $out[] = GeminiUtils::buildBackgroundImagePrompt($r, '#336699', null);
            $out[] = GeminiUtils::buildStyleContext($r);
        }
        $out[] = GeminiUtils::buildStyleContext($this->venue(['accent_color' => '']));
        $out[] = GeminiUtils::buildStyleContext($this->venue(['font_family' => '']));
        $this->pin('imagePrompts', $out);
    }

    public function test_the_flyer_prompt_is_today_s(): void
    {
        $role = $this->venue(['timezone' => 'UTC']);
        $talent = $this->createRole($this->createOwner(), 'talent', ['name' => 'The Owls']);
        $other = $this->createRole($this->createOwner(), 'talent', ['name' => 'Night Herons']);

        $event = $this->createEvent($role, ['name' => 'Late Set', 'starts_at' => '2027-03-05 20:30:00', 'duration' => 3, 'short_description' => 'A long night', 'category_id' => 4, 'creator_role_id' => $role->id]);
        $event->roles()->attach($talent->id, ['is_accepted' => true]);
        $this->createTicket($event, ['price' => 25]);
        $event = $event->fresh();

        $bare = $this->createEvent($this->createRole($this->createOwner(), 'curator', ['timezone' => 'UTC']), ['name' => 'Open Day', 'starts_at' => '2027-12-30 09:00:00', 'duration' => 0]);
        $multi = $this->createEvent($role, ['name' => 'Fest', 'starts_at' => '2027-12-30 09:00:00', 'duration' => 72, 'creator_role_id' => $role->id]);
        $multiMonth = $this->createEvent($role, ['name' => 'Fest 2', 'starts_at' => '2027-06-29 09:00:00', 'duration' => 72, 'creator_role_id' => $role->id]);
        $multiDay = $this->createEvent($role, ['name' => 'Fest 3', 'starts_at' => '2027-06-10 09:00:00', 'duration' => 30, 'creator_role_id' => $role->id]);

        $this->pin('flyerPrompts', [
            GeminiUtils::buildFlyerPrompt($event, 'bold', 'Accent color: red.', $role),
            GeminiUtils::buildFlyerPrompt($event, null, null, $other),
            GeminiUtils::buildFlyerPrompt($event, null, null, $talent),
            GeminiUtils::buildFlyerPrompt($bare, null, null),
            GeminiUtils::buildFlyerPrompt($multi->fresh(), null, null),
            GeminiUtils::buildFlyerPrompt($multiMonth->fresh(), null, null),
            GeminiUtils::buildFlyerPrompt($multiDay->fresh(), null, null),
        ]);

        $this->expectExceptionMessage('No AI image generation API key is configured');
        GeminiUtils::generateEventFlyer($event, 'bold');
    }

    public function test_the_image_generators_need_a_key(): void
    {
        $role = $this->venue();
        $out = [];
        foreach ([
            fn () => GeminiUtils::generateEventFlyer($this->createEvent($role), null, null, 'A custom flyer'),
            fn () => GeminiUtils::generateScheduleProfileImage($role, '#336699', null),
            fn () => GeminiUtils::generateScheduleHeaderImage($role, '#336699', null),
            fn () => GeminiUtils::generateScheduleBackgroundImage($role, '#336699', null),
        ] as $call) {
            try {
                $out[] = $call();
            } catch (\Exception $e) {
                $out[] = get_class($e).': '.$e->getMessage();
            }
        }
        $this->pin('imageGeneratorsWithoutKey', $out);
    }

    public function test_an_image_request_is_built_as_it_is_today(): void
    {
        config(['services.google.gemini_key' => 'test-key', 'services.google.gemini_image_model' => 'imagen-test']);

        [$ch, $prompt] = GeminiUtils::prepareImageGenerationRequest('A poster', '16:9');
        $this->assertSame('A poster', $prompt);
        $this->pin('preparedImageRequest', [curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), $this->takeLogs()]);
        curl_close($ch);
        $google = config('services.google');
        unset($google['gemini_image_model']);
        config(['services.google' => $google]);
        [$ch] = GeminiUtils::prepareImageGenerationRequest('A poster');
        $this->pin('preparedImageRequestDefaultModel', [curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), $this->takeLogs()]);
        curl_close($ch);

        $png = base64_encode('PNGBYTES');
        $out = [
            GeminiUtils::processImageGenerationResponse(json_encode(['predictions' => [['bytesBase64Encoded' => $png]]]), 200, 'p'),
            GeminiUtils::processImageGenerationResponse(json_encode(['predictions' => [[]]]), 200, 'p'),
            GeminiUtils::processImageGenerationResponse('not json', 200, 'p'),
            GeminiUtils::processImageGenerationResponse(json_encode(['error' => ['message' => 'Quota exceeded for x']]), 429, 'p'),
            GeminiUtils::processImageGenerationResponse(json_encode(['error' => ['message' => 'The model is overloaded']]), 500, 'p'),
            GeminiUtils::processImageGenerationResponse(json_encode(['error' => ['message' => 'x', 'status' => 'UNAVAILABLE']]), 500, 'p'),
            GeminiUtils::processImageGenerationResponse(json_encode(['error' => ['message' => 'x']]), 503, 'p'),
            GeminiUtils::processImageGenerationResponse('oops', 500, 'p'),
        ];
        $this->pin('processedImageResponses', [$out, $this->takeLogs()]);

        try {
            GeminiUtils::processImageGenerationResponse(json_encode(['predictions' => [['raiFilteredReason' => 'unsafe']]]), 200, 'p');
            $this->fail('a filtered image throws');
        } catch (ContentModerationException $e) {
            $this->assertSame('unsafe', $e->getMessage());
        }

        $this->assertSame([], GeminiUtils::executeParallelImageRequests([]));
    }

    public function test_can_read_several_images_answers_as_it_does_today(): void
    {
        $out = [];
        foreach ([['gemini', 'k'], ['gemini', ''], ['openai', 'k'], [null, 'k']] as [$provider, $key]) {
            config(['services.ai.text_provider' => $provider, 'services.google.gemini_key' => $key]);
            $out[] = GeminiUtils::canReadSeveralImages();
        }
        $this->pin('canReadSeveralImages', $out);
    }

    public function test_the_text_requests_pass_through_as_they_do_today(): void
    {
        $this->answers = [
            [['answer' => 1]],
            [['a' => 1], ['b' => 2]],
            [],
            null,
            'not an array',
            [[]],
            [['ok' => true]],
        ];
        $out = [
            GeminiUtils::sendPrompt('Hello', 'translation', ['x' => 1]),
            GeminiUtils::structured('Shape it', ['system' => '  Be terse  ', 'schema' => ['type' => 'object'], 'temperature' => '0.4', 'model' => 'm', 'timeout' => '7', 'stage' => 'brief', 'thinking_level' => 'low', 'images' => [['data' => 'abc', 'mime' => 'image/png']]]),
            GeminiUtils::structured('Empty'),
            GeminiUtils::structured('Null', ['system' => '   ']),
            GeminiUtils::structured('String'),
            GeminiUtils::structured('Blank row'),
            GeminiUtils::structured('Plain', ['temperature' => 0]),
        ];
        $this->pin('textRequests', ['results' => $out, 'calls' => $this->takeCalls()]);

        GeminiUtils::fakeResponses(fn () => throw new \RuntimeException('boom'));
        $this->assertNull(GeminiUtils::structured('Throws'));
    }

    public function test_the_part_list_is_read_as_it_is_today(): void
    {
        $this->answers = [
            [['name' => ' Opening ', 'description' => ' Doors ', 'start_time' => '19:00', 'end_time' => ''], ['name' => ''], 'x', ['name' => 'Set', 'description' => '']],
            [[['name' => 'Nested', 'start_time' => '20:00']]],
            [['other' => 1]],
            null,
            [],
            [['other' => 1], ['name' => 'Second']],
        ];
        $out = [
            GeminiUtils::parseEventParts(null, 'Doors at 7, set at 8', 'Only the music', 5),
            GeminiUtils::parseEventParts('IMAGEBYTES', 'And text'),
            GeminiUtils::parseEventParts('IMAGEBYTES'),
            GeminiUtils::parseEventParts(null, 'x'),
            GeminiUtils::parseEventParts(null, 'y'),
            GeminiUtils::parseEventParts(null, 'z'),
        ];
        $this->pin('eventParts', ['results' => $out, 'calls' => $this->takeCalls()]);
    }

    public function test_the_batch_translations_are_today_s(): void
    {
        config(['app.hosted' => true]);
        $long = str_repeat('é', 300);
        $this->answers = [
            [['Rock' => 'Rock EN', 'Long' => $long, 'Num' => 5]],
            null,
            [['Size' => 'Size EN']],
            [],
            [['S' => 'Small']],
            ['not-array'],
            [['Rock' => 'Rocha']],
            [['Size' => 'Tamanho']],
            [['S' => 'Pequeno']],
        ];
        $glossary = ['Harbour Hall' => 'Harbour Hall', 'Jazz' => 'Jazz'];
        $out = [
            GeminiUtils::translateGroupNames(['Rock', 'Long', 'Num'], 'he', 'en', $glossary),
            GeminiUtils::translateGroupNames(['Rock'], 'auto', 'en'),
            GeminiUtils::translateCustomFieldNames(['Size'], 'de', 'fr', $glossary),
            GeminiUtils::translateCustomFieldNames(['Size'], 'de', 'en'),
            GeminiUtils::translateCustomFieldOptions(['S', 'M'], 'de', 'en', $glossary),
            GeminiUtils::translateCustomFieldOptions(['S'], 'de', 'en'),
            GeminiUtils::translateGroupNames(['Rock'], 'en', 'pt-PT'),
            GeminiUtils::translateCustomFieldNames(['Size'], 'en', 'pt-PT'),
            GeminiUtils::translateCustomFieldOptions(['S'], 'en', 'pt-PT'),
            GeminiUtils::translateGroupNames([], 'en', 'he'),
            GeminiUtils::translateCustomFieldNames([], 'en', 'he'),
            GeminiUtils::translateCustomFieldOptions([], 'en', 'he'),
        ];
        $this->pin('batchTranslations', ['results' => $out, 'calls' => $this->takeCalls()]);

        $this->answers = [[], [], [], [5], [5], [5]];
        $out = [
            GeminiUtils::translateGroupNames(['A'], 'en', 'he'),
            GeminiUtils::translateCustomFieldNames(['A'], 'en', 'he'),
            GeminiUtils::translateCustomFieldOptions(['A'], 'en', 'he'),
            GeminiUtils::translateGroupNames(['A'], 'en', 'he'),
            GeminiUtils::translateCustomFieldNames(['A'], 'en', 'he'),
            GeminiUtils::translateCustomFieldOptions(['A'], 'en', 'he'),
        ];
        $this->pin('batchTranslationsEmpty', [$out, UsageDaily::query()->orderBy('operation')->pluck('operation')->all(), $this->takeLogs()]);
    }

    public function test_translate_asks_and_reads_as_it_does_today(): void
    {
        config(['app.hosted' => true]);
        $this->answers = [
            [['translation' => 'Bonjour']],
            null,
            [],
            [['x' => 1, 'y' => 2]],
            [['translation' => str_repeat('long ', 10)]],
            ['plain'],
        ];
        $out = [
            GeminiUtils::translate('Hello', 'en', 'fr', ['Hall' => 'Salle']),
            GeminiUtils::translate('Hello', 'en', 'fr'),
            GeminiUtils::translate('Hello', 'en', 'fr'),
            GeminiUtils::translate('Hello', 'en', 'fr'),
            GeminiUtils::translate('Hi', 'en', 'de', [], ['max_length' => 40]),
            GeminiUtils::translate('Hello', 'auto', 'pt-PT'),
            GeminiUtils::translate('', 'en', 'fr'),
            GeminiUtils::translate(null, 'en', 'fr'),
        ];
        $this->pin('translate', ['results' => $out, 'calls' => $this->takeCalls(), 'logs' => $this->takeLogs(),
            'usage' => UsageDaily::query()->orderBy('operation')->pluck('operation')->all()]);

        $languages = array_keys(config('app.supported_languages'));
        $this->pin('extractTranslation', [
            GeminiUtils::extractTranslation(['translation' => ['text' => ['value' => 'too deep']]], 'fr', $languages),
            GeminiUtils::extractTranslation(['translation' => ['text' => 'one deep']], 'fr', $languages),
            GeminiUtils::extractTranslation(['translation' => '  ', 'fr' => 'by code'], 'fr', $languages),
            GeminiUtils::extractTranslation(['zz' => 'one', 'nl' => 'Dutch'], 'fr', $languages),
            GeminiUtils::extractTranslation(['zz' => 'one', 'yy' => 'two'], 'fr', $languages),
            GeminiUtils::extractTranslation(['zz' => ' padded '], 'fr', $languages),
            GeminiUtils::extractTranslation(['text' => null, 'result' => 'later key'], 'fr', $languages),
            GeminiUtils::extractTranslation(['text' => '', 'result' => 'after empty'], 'fr', $languages),
            GeminiUtils::extractTranslation(['a' => ['b' => 'nested only']], 'fr', $languages),
            GeminiUtils::extractTranslation('0', 'fr', $languages),
            GeminiUtils::extractTranslation(7, 'fr', $languages),
        ]);
    }

    public function test_unplayable_videos_are_left_out_as_they_are_today(): void
    {
        $videos = ['gone' => ['t' => 1], 'private' => ['t' => 2], 'ok' => ['t' => 3], 'blocked' => ['t' => 4]];
        $status = [
            ['id' => 'private', 'status' => ['uploadStatus' => 'processed', 'privacyStatus' => 'private', 'embeddable' => true]],
            ['id' => 'ok', 'status' => ['uploadStatus' => 'processed', 'privacyStatus' => 'public', 'embeddable' => true]],
            ['id' => 'blocked', 'status' => ['uploadStatus' => 'processed', 'privacyStatus' => 'public', 'embeddable' => false]],
            ['status' => ['x' => 1]],
        ];
        $this->pin('rejectUnplayableVideos', [
            GeminiUtils::rejectUnplayableVideos($videos, $status),
            GeminiUtils::rejectUnplayableVideos(['ok' => 1], []),
            GeminiUtils::searchYouTube('anything'),
            GeminiUtils::searchYouTube(''),
            GeminiUtils::searchYouTube(str_repeat('q', 101)),
        ]);
    }

    public function test_the_parse_schema_and_custom_fields_are_read_as_they_are_today(): void
    {
        $role = $this->venue(['event_custom_fields' => [
            'room' => ['name' => 'Raum', 'name_en' => 'Room', 'type' => 'dropdown', 'options' => 'Klein, Gross, Mittel', 'options_en' => 'Small, Large, Medium', 'ai_prompt' => 'Which hall'],
            'tags' => ['name' => 'Tags', 'type' => 'multiselect', 'options' => 'Jazz, Rock, Folk Music'],
            'kids' => ['name' => 'Kids', 'type' => 'switch'],
            'day' => ['name' => 'Day', 'type' => 'date'],
            'note' => ['name' => 'Note', 'type' => 'string', 'ai_prompt' => 'Anything else'],
            'pick' => ['name' => 'Pick', 'type' => 'dropdown', 'options' => 'Alpha, Beta'],
            'empty' => ['type' => 'dropdown'],
            'many' => ['name' => 'Many', 'type' => 'multiselect', 'options' => 'One, Two', 'options_en' => 'Uno, Dos'],
        ]]);

        $parseSchema = new \ReflectionMethod(GeminiUtils::class, 'parseSchema');
        $schema = $parseSchema->invoke(null, $role);
        $this->pin('parseSchema', $schema);

        $rows = [];
        foreach ([
            ['room' => 'large', 'tags' => 'jazz, ROCK, nothing, folk', 'kids' => 'Yes', 'pick' => 'beta'],
            ['room' => 'Med', 'tags' => 'Folk Musik, , jaz', 'kids' => 'no', 'pick' => 'Gamma'],
            ['room' => 'Smal', 'tags' => 'Jazzy', 'kids' => 'on', 'pick' => 'Alphx', 'day' => '2027-01-02', 'note' => 'n'],
            ['room' => 'zzzzzz', 'many' => 'dos, Uno, uno'],
            ['room' => '', 'note' => ''],
        ] as $values) {
            $row = ['event_name' => 'Night '.count($rows), 'event_date_time' => '2027-01-0'.(count($rows) + 1).' 20:00:00'];
            foreach ($values as $k => $v) {
                $row['custom_field_'.$k] = $v;
            }
            $rows[] = $row;
        }

        $enriched = GeminiUtils::enrichParsedEvents($role, $rows);
        $this->pin('enrichCustomFields', array_map(fn ($r) => $r['custom_field_values'] ?? null, $enriched));
        $this->assertSame($enriched, GeminiUtils::enrichParsedEvents($role, $rows, ['schema' => $schema]));
    }

    public function test_parse_event_reads_a_picture_as_it_does_today(): void
    {
        $role = $this->venue();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $out = [];

        foreach (['event_image.png', 'event_image.jpg', 'event_image.gif', 'event_image.webp', 'flyer.png'] as $name) {
            $path = tempnam(sys_get_temp_dir(), 'l18b');
            file_put_contents($path, $png);
            $this->answers = [[['event_name' => 'Pictured']]];
            // A real upload is moved with move_uploaded_file(), which a test's file is not: pinned as it fails.
            try {
                $result = count(GeminiUtils::parseEvent($role, 'From a picture', new UploadedFile($path, $name, 'image/png', null, true)));
            } catch (\Throwable $e) {
                $result = get_class($e).': '.$e->getMessage();
            }
            $calls = $this->takeCalls();
            $out[$name] = [$result, $calls[0]['image'] ?? 'no call'];
        }

        foreach (['event_image.png' => 'not a picture at all', 'event_image.jpg' => "GIF89a\x01\x00\x01\x00garbage"] as $name => $bytes) {
            $path = tempnam(sys_get_temp_dir(), 'l18b');
            file_put_contents($path, $bytes);
            $this->answers = [[['event_name' => 'Not pictured']]];
            GeminiUtils::parseEvent($role, 'From bytes', new UploadedFile($path, $name, 'image/png', null, true));
            $out['bad '.$name] = $this->takeCalls()[0]['image'] ?? 'no call';
        }

        $this->answers = [[['event_name' => 'Kept'], ['event_name' => ''], ['other' => 1], 'x']];
        $out['drop_empty_rows'] = array_column(GeminiUtils::parseEvent($role, 'Rows', null, ['drop_empty_rows' => true]), 'event_name');
        $this->answers = [[['event_name' => 'Kept'], ['event_name' => '']]];
        $out['keep_empty_rows'] = array_column(GeminiUtils::parseEvent($role, 'Rows'), 'event_name');
        $this->takeCalls();

        $this->pin('parseEventPictures', $out);
    }
}
