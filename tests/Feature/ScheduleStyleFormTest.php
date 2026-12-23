<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's script is told about the Style tab: the look it seeds the fields with (the typed one
 * after a refused save), the faces a language chooses from, and the words it says about a picture. And the two AI
 * dialogs, which call the script by name and are drawn only where a key is set, on Enterprise. The script is
 * driven in a browser by tests/Browser/ScheduleStyleJourneyTest.
 */
class ScheduleStyleFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const LOOK = ['background' => 'gradient', 'background_colors' => '#112233, #445566', 'font_family' => 'Bangers', 'language_code' => 'fr'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->owner = $this->createOwner();
    }

    private function page(Role $role, array $old = []): string
    {
        $this->flushSession();
        $request = $this->actingAs($this->owner->fresh());
        if ($old) {
            $request = $request->withSession(['_old_input' => $old, 'errors' => (new ViewErrorBag)->put('default', new MessageBag(['subdomain' => ['taken']]))]);
        }

        return $request->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    private function island(string $html): string
    {
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));

        return substr($island, 0, strpos($island, '</script>'));
    }

    /** How many times the island holds this value as JSON prints it. */
    private function told(string $html, string $value): int
    {
        return substr_count($this->island($html), json_encode($value, JSON_HEX_TAG));
    }

    /** @return array<int, string> the type, the gradient's colours and the font the fields are seeded with */
    private function seeds(string $html): array
    {
        return array_map(function (array $names) use ($html) {
            $this->assertSame(1, preg_match('/(?:get '.$names[0].'\(\) \{ return |'.$names[1].'":)("(?:[^"\\\\]|\\\\.)*")/', $this->island($html), $m), $names[1]);

            return json_decode($m[1]);
        }, [['scriptBackground', '\],"background'], ['scriptBackgroundColors', '"backgroundColors'], ['scriptFontFamily', '"fontFamily']]);
    }

    public function test_the_script_is_told_the_saved_look_or_the_typed_one(): void
    {
        $role = $this->createRole($this->owner, 'talent', self::LOOK + ['timezone' => 'Europe/Paris']);
        $html = $this->page($role);
        $this->assertSame(['gradient', '#112233, #445566', 'Bangers'], $this->seeds($html));
        $this->assertSame(1, $this->told($html, 'Europe/Paris'));

        $html = $this->page($role, ['background' => 'aurora', 'background_colors' => '#abcdef, #fedcba', 'font_family' => 'Typed Face', 'language_code' => 'zz', 'timezone' => 'Europe/Lisbon']);
        $this->assertSame(['aurora', '#abcdef, #fedcba', 'Typed Face'], $this->seeds($html));
        $this->assertSame([1, 1], [$this->told($html, 'zz'), $this->told($html, 'Europe/Lisbon')]);

        // A field posted as a list is no look at all, and the page still opens.
        $this->assertSame(['', '', ''], $this->seeds($this->page($role, ['background' => ['x'], 'background_colors' => ['x'], 'font_family' => ['Listed']])));
    }

    public function test_the_script_is_told_every_face_and_the_letters_it_has(): void
    {
        $faces = json_decode(file_get_contents(storage_path('fonts.json')));
        $island = $this->island($this->page($this->createRole($this->owner, 'venue')));

        $this->assertGreaterThan(200, count($faces));
        $this->assertStringContainsString(json_encode($faces, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $island);
    }

    public function test_the_script_is_told_what_to_say_about_a_picture(): void
    {
        $html = $this->page($this->createRole($this->owner, 'curator'));

        foreach (['image_size_warning', 'image_not_square', 'background_too_narrow', 'background_portrait', 'failed_to_delete_image'] as $word) {
            $this->assertMatchesRegularExpression('/"?'.$word.'(_u)?"?: ?'.preg_quote(json_encode(__('messages.'.$word), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), '/').'/', str_replace('\/', '/', $this->island($html)), $word);
        }
        $this->assertStringContainsString(':width', __('messages.background_too_narrow'));
        $this->assertGreaterThanOrEqual(1, $this->told($html, __('messages.are_you_sure')));
    }

    /** The dialogs name what they call; the script puts those names on the page under the same test. */
    public function test_the_ai_dialogs_are_drawn_with_a_key_on_enterprise(): void
    {
        $calls = ['handleAiStyleResults', 'getStyleExtraData', 'getStyleCurrentValues', 'handleAiScheduleDetailsResults', 'getScheduleDetailsExtraData', 'getScheduleDetailsCurrentValues'];
        $enterprise = $this->createRole($this->owner, 'talent', ['plan_type' => 'enterprise', 'plan_expires' => now()->addYear()->format('Y-m-d')]);
        $free = $this->createRole($this->owner, 'talent', ['plan_type' => 'free', 'plan_expires' => null]);
        config(['app.hosted' => true, 'services.google.gemini_key' => null, 'services.openai.api_key' => null]);

        foreach ([[null, $enterprise, false], ['test-key', $enterprise, true], ['test-key', $free, false]] as $i => [$key, $role, $drawn]) {
            config(['services.google.gemini_key' => $key]);
            $html = $this->page($role);
            $this->assertSame(1, preg_match('/^\s*ai: (true|false),$/m', $this->island($html), $ai), 'case '.$i);
            $this->assertSame($drawn ? 'true' : 'false', $ai[1], 'case '.$i);
            foreach ($calls as $call) {
                $this->assertSame($drawn, str_contains($html, 'window["'.$call.'"]('), $call.', case '.$i);
            }
        }
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => 'test-key']);
        $this->assertStringContainsString('window["handleAiStyleResults"](', $this->page($enterprise));
    }
}
