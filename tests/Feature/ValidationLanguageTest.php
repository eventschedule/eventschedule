<?php

namespace Tests\Feature;

use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Validator;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a form says when it refuses a field, in every language. Laravel ships those sentences in
 * English and nothing else, and falls back to them in silence, so a Hebrew checkout said "The email
 * field is required." They live in resources/lang/{language}/validation.php. English has no file of
 * its own: its words are the framework's.
 */
class ValidationLanguageTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** Rules that only steer the others, and say nothing. */
    private const SILENT = ['bail', 'nullable', 'sometimes', 'exclude', 'exclude_if', 'exclude_unless', 'exclude_with', 'exclude_without'];

    /** Rules' names the app also writes as words of its own ('state' => 'missing'): read as a rule only beside another. */
    private const ALSO_WORDS = ['missing', 'list', 'declined', 'ipv6'];

    public function test_every_rule_the_app_uses_has_words_in_every_language(): void
    {
        $english = $this->frameworkEnglish();
        $used = $this->rulesInUse();

        // The reading of the sources is what the rest stands on.
        foreach (['required', 'email', 'max', 'required_without', 'date_format', 'unique', 'mimes', 'current_password', 'uploaded'] as $rule) {
            $this->assertContains($rule, $used, 'rulesInUse() no longer sees a rule the app uses');
        }

        $missing = [];

        foreach ($this->languages() as $language) {
            $lines = require lang_path("{$language}/validation.php");

            foreach ($used as $rule) {
                // A rule that counts says it four ways: of a text, a number, a list and a file.
                $variants = is_array($english[$rule]) ? array_keys($english[$rule]) : [null];

                foreach ($variants as $variant) {
                    $line = $variant === null ? ($lines[$rule] ?? null) : ($lines[$rule][$variant] ?? null);

                    if (! is_string($line) || $line === '') {
                        $missing[] = $language.': '.$rule.($variant === null ? '' : '.'.$variant);
                    }
                }
            }
        }

        $this->assertSame([], $missing, "Laravel answers these in English. Add them to resources/lang/{language}/validation.php:\n".implode("\n", $missing));
    }

    /** Signing in and resetting a password: the framework has these in English only, too. */
    public function test_signing_in_and_resetting_a_password_speak_every_language(): void
    {
        $missing = [];

        foreach (['auth', 'passwords'] as $file) {
            $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");

            foreach ($this->languages() as $language) {
                foreach ($english as $key => $line) {
                    if (in_array(__("{$file}.{$key}", [], $language), [$line, "{$file}.{$key}"], true)) {
                        $missing[] = "{$language}: {$file}.{$key}";
                    }
                }
            }
        }

        $this->assertSame([], $missing, "Laravel says these in English. Add them to resources/lang/{language}:\n".implode("\n", $missing));
    }

    public function test_a_wrong_password_is_refused_in_the_readers_language(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['language_code' => 'de'])->save();

        $this->actingAs($owner)->post(route('password.confirm'), ['password' => 'not-it'])
            ->assertSessionHasErrors(['password' => 'Das Passwort ist falsch.']);
    }

    /** A field is called what its label calls it, so a label that is reworded takes the name along. */
    public function test_a_field_is_named_in_the_words_of_its_label(): void
    {
        $strays = [];
        $names = null;

        foreach ($this->languages() as $language) {
            $attributes = (require lang_path("{$language}/validation.php"))['attributes'];
            $labels = array_filter(require lang_path("{$language}/messages.php"), 'is_string');

            foreach (array_diff($attributes, $labels) as $field => $name) {
                $strays[] = "{$language}: {$field} ({$name})";
            }

            $names ??= array_keys($attributes);
            $this->assertEqualsCanonicalizing($names, array_keys($attributes), "{$language} names other fields than the rest");
        }

        $this->assertSame([], $strays, "No label in messages.php reads like this any more:\n".implode("\n", $strays));
    }

    public function test_a_hebrew_form_is_refused_in_hebrew(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'להקת הכליזמר', 'language_code' => 'he']);
        $event = $this->createEvent($role, ['tickets_enabled' => true]);
        $ticket = $this->createTicket($event, ['price' => 10, 'quantity' => 5]);
        $signUp = $this->createEvent($role, ['rsvp_enabled' => true]);

        $checkout = $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => substr($event->starts_at, 0, 10),
            'name' => '',
            'email' => 'not an address',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ]);

        $this->assertSame('השדה "שם" הוא שדה חובה.', $this->said($checkout, 'name'));
        $this->assertSame('השדה "אימייל" צריך להיות כתובת אימייל תקינה.', $this->said($checkout, 'email'));

        $rsvp = $this->post(route('event.rsvp', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($signUp->id),
            'event_date' => substr($signUp->starts_at, 0, 10),
            'name' => str_repeat('א', 300),
            'email' => '',
        ]);

        $this->assertSame('השדה "שם" יכול להכיל עד 255 תווים.', $this->said($rsvp, 'name'));
        $this->assertSame('השדה "אימייל" הוא שדה חובה.', $this->said($rsvp, 'email'));
    }

    private function said(TestResponse $response, string $field): string
    {
        $response->assertSessionHasErrors($field);

        return session('errors')->first($field);
    }

    /** @return array<int, string> */
    private function languages(): array
    {
        return array_values(array_diff(array_keys(config('app.supported_languages')), ['en']));
    }

    /** @return array<string, mixed> */
    private function frameworkEnglish(): array
    {
        return require dirname((new ReflectionClass(Translator::class))->getFileName()).'/lang/en/validation.php';
    }

    /**
     * The rules written in app/: 'required|max:255' and ['nullable', 'date'] in every file that
     * validates, and the objects (Rule::unique()).
     *
     * @return array<int, string>
     */
    private function rulesInUse(): array
    {
        $speaking = array_filter(
            array_diff(array_keys($this->frameworkEnglish()), self::SILENT, ['custom', 'attributes', 'password', 'uploaded']),
            fn ($rule) => method_exists(Validator::class, 'validate'.Str::studly($rule)),
        );
        $used = [];

        foreach (Finder::create()->files()->in(app_path())->name('*.php')->contains('/validate\w*\(|Validator::make|function rules\(/') as $file) {
            $tokens = array_values(array_filter(
                \PhpToken::tokenize($file->getContents()),
                fn ($token) => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
            ));

            foreach ($tokens as $i => $token) {
                // 'required|...' on its own or as the head of 'max:'.$limit, never an array's key.
                if ($token->is(T_CONSTANT_ENCAPSED_STRING) && ! ($tokens[$i + 1] ?? $token)->is(T_DOUBLE_ARROW)) {
                    $rules = explode('|', trim($token->text, '\'"'));
                    array_push($used, ...array_diff(array_map(fn ($rule) => Str::before($rule, ':'), $rules), count($rules) === 1 ? self::ALSO_WORDS : []));
                }

                if ($token->is(T_DOUBLE_COLON) && $tokens[$i - 1]->text === 'Rule') {
                    $used[] = Str::snake($tokens[$i + 1]->text);
                }
            }
        }

        $used = array_intersect(array_unique($used), $speaking);

        // A file PHP itself refused (too large for the server) is answered by a rule nobody writes.
        return array_values(array_intersect(['file', 'image', 'mimes', 'mimetypes', 'extensions'], $used) ? [...$used, 'uploaded'] : $used);
    }
}
