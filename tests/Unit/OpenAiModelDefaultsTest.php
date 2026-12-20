<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * The OpenAI models an install uses when it sets no OPENAI_*_MODEL variable (issue #150).
 *
 * OpenAI shut down gpt-image-1.5 on 2026-12-01 and o3 on 2026-12-11, and shuts down gpt-4o on
 * 2027-01-14 (developers.openai.com/api/docs/deprecations). An install with an OpenAI key and the
 * old defaults got no images at all, and with no Gemini key no event parsing either. Each
 * replacement was tried with the request this app sends (chat completions with a json_object
 * response format; images at high quality as png) before it became the default.
 */
class OpenAiModelDefaultsTest extends TestCase
{
    private const RETIRED = ['gpt-image-1.5', 'gpt-image-1', 'gpt-image-1-mini', 'o3', 'gpt-4o', 'gpt-4o-mini', 'dall-e-3'];

    public function test_the_defaults_are_the_models_openai_names_as_replacements(): void
    {
        $config = require base_path('config/services.php');

        $this->assertSame('gpt-6-luna', $this->defaultOf($config, 'translation_model'));
        $this->assertSame('gpt-6.2-sol', $this->defaultOf($config, 'content_model'));
        $this->assertSame('gpt-image-2.6-flare', $this->defaultOf($config, 'image_model'));
    }

    public function test_no_code_falls_back_to_a_retired_model(): void
    {
        foreach (['app/Services/Ai/OpenAIUtils.php', 'config/services.php'] as $file) {
            $source = file_get_contents(base_path($file));

            foreach (self::RETIRED as $model) {
                $this->assertDoesNotMatchRegularExpression(
                    "/['\"]".preg_quote($model, '/')."['\"]/",
                    $source,
                    "{$file} still names the retired OpenAI model {$model}"
                );
            }
        }
    }

    /** The value config/services.php gives when the variable is not set. */
    private function defaultOf(array $config, string $key): string
    {
        $name = 'OPENAI_'.strtoupper($key);
        $before = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];

        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);

        try {
            $config = require base_path('config/services.php');

            return $config['openai'][$key];
        } finally {
            if ($before[0] !== false) {
                putenv("{$name}={$before[0]}");
            }
            if ($before[1] !== null) {
                $_ENV[$name] = $before[1];
            }
            if ($before[2] !== null) {
                $_SERVER[$name] = $before[2];
            }
        }
    }
}
