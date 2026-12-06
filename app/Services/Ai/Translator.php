<?php

namespace App\Services\Ai;

use App\Services\Admin\UsageTrackingService;
use App\Utils\TextUtils;

/**
 * Machine translation: a text, a schedule's sub-schedule names and its custom fields' names and
 * options, with the schedule's glossary and the language variant it asks for (European Portuguese).
 */
final class Translator
{
    /**
     * Translate one string.
     *
     * Returns '' for empty input (the translate command relies on empty-string semantics to park
     * same-language rows) and null for anything unusable: quota, timeout, 503, or a response this
     * cannot confidently read. Every caller already treats null as "leave the column alone".
     *
     * $options: 'kind' ('name' or 'body') and 'max_length' shape the PROMPT only. Deciding what to
     * do with an over-long result belongs to the caller, which is the only thing that knows the
     * destination column - see Translate::acceptTranslation().
     */
    public static function translate($text, $from = 'auto', $to = 'en', $glossary = [], array $options = [])
    {
        if (empty($text)) {
            return '';
        }

        $prompt = self::buildTranslatePrompt((string) $text, (string) $from, (string) $to, $glossary, $options);

        $response = GeminiClient::sendRequest($prompt, null, 'translation', [
            // Translation is a determinism task. At the model default a 2.x flash model drifts from
            // "translate this" into "answer about this", which is how a venue name came back as a
            // paragraph describing the venue. Gemini 3+ ignores temperature (generationConfigFor()
            // drops it); there the prompt's rules hold it (three runs of each venue name agreed).
            'generation_config' => ['temperature' => 0],
        ]);

        // Handle quota exceeded or other errors gracefully
        if ($response === null || empty($response)) {
            return null;
        }

        $response = $response[0];

        $value = self::extractTranslation($response, (string) $to, array_keys(config('app.supported_languages', [])));

        if ($value === null) {
            \Log::info('Error: translation response: '.json_encode($response));

            return null;
        }

        // Not a rejection - the caller owns that decision - but the shape of the raw response is
        // the one thing that makes a recurrence diagnosable. The incident this guards against was
        // undecidable after the fact: nothing recorded whether the model or the parser produced
        // the overrun.
        if (mb_strlen($value) > mb_strlen((string) $text) * 3) {
            \Log::warning('Translation is much longer than its source', [
                'from' => $from,
                'to' => $to,
                'source_length' => mb_strlen((string) $text),
                'result_length' => mb_strlen($value),
                'source' => mb_substr((string) $text, 0, 120),
                'result' => mb_substr($value, 0, 200),
                'raw_shape' => is_array($response) ? array_keys($response) : gettype($response),
            ]);
        }

        return $value;
    }

    /**
     * Assemble the translation prompt.
     *
     * Split out from translate() so it can be tested without a network call.
     */
    public static function buildTranslatePrompt(string $text, string $from, string $to, array $glossary = [], array $options = []): string
    {
        $config = config('ai_prompts.translate');

        $glossaryInstruction = self::glossaryInstruction($glossary);

        // A second asking, after the first answer lost a term the glossary keeps
        // (Translate::translateText()): the terms it lost, named once more.
        if (! empty($options['keep_reminder'])) {
            $glossaryInstruction .= str_replace(':terms', implode(', ', array_map(fn ($term) => '"'.self::quoted($term).'"', (array) $options['keep_reminder'])), $config['glossary_reminder'])."\n";
        }

        $kind = $options['kind'] ?? null;
        // The variant's own rules lead (European Portuguese, say), then what kind of text it is.
        $kindInstruction = self::languageVariantInstruction($to).($kind ? ($config['kind_'.$kind] ?? '') : '');

        $lengthInstruction = '';
        $hint = self::translationLengthHint($text, $options['max_length'] ?? null);
        if ($hint !== null) {
            // Substituted into the fragment BEFORE the fragment is spliced in below. ':length' and
            // ':max_length' cannot collide (matching ':length' inside ':max_length' would need a
            // colon immediately before 'length', and there is an underscore there), but the order
            // is subtle enough to be worth doing explicitly.
            $lengthInstruction = str_replace(':max_length', (string) $hint, $config['length']);
        }

        // ':glossary' stays LAST: str_replace applies the pairs in order, so anything substituted
        // earlier gets rescanned by the later passes. The glossary carries user-authored schedule
        // names, and one containing ':to' would otherwise be rewritten.
        $prompt = str_replace(
            [':from', ':to', ':kind', ':length', ':glossary'],
            [self::translationSourceName($from), self::languageName($to), $kindInstruction, $lengthInstruction, $glossaryInstruction],
            $config['base']
        );

        return $prompt."\n".$text;
    }

    /**
     * The glossary as an instruction: term => translation, where a null translation means the term
     * is kept exactly as written (App\Services\Translation\TranslationGlossary). Fixed translations first, in
     * the wording the prompt has always had, then the terms to keep under a header of their own,
     * because "translate X as X" is read by a model as a suggestion and "keep X" as a rule.
     */
    public static function glossaryInstruction(array $glossary): string
    {
        $config = config('ai_prompts.translate');
        $fixed = [];
        $kept = [];

        foreach ($glossary as $original => $translation) {
            if ($translation === null || $translation === '') {
                $kept[] = str_replace(':original', self::quoted($original), $config['glossary_keep_line']);
            } else {
                $fixed[] = str_replace([':original', ':translation'], [self::quoted($original), self::quoted($translation)], $config['glossary_line']);
            }
        }

        $instruction = '';
        if ($fixed) {
            $instruction .= $config['glossary_header'].implode("\n", $fixed)."\n";
        }
        if ($kept) {
            // Its leading space joins the prompt's first sentence; after the fixed list it would
            // start a line with a space.
            $header = $fixed ? ltrim($config['glossary_keep_header']) : $config['glossary_keep_header'];
            $instruction .= $header.implode("\n", $kept)."\n";
        }

        return $instruction;
    }

    /**
     * A term as it goes between the prompt's double quotes: a quote or a backslash in it is escaped,
     * so a term cannot end its own line and start an instruction of its own.
     */
    private static function quoted(mixed $value): string
    {
        return addcslashes((string) $value, '\\"');
    }

    /** The glossary ahead of a batch prompt (names, labels, options), where it is a block of its own. */
    private static function withGlossary(string $prompt, array $glossary): string
    {
        $instruction = trim(self::glossaryInstruction($glossary));

        return $instruction === '' ? $prompt : $instruction."\n\n".$prompt;
    }

    /**
     * How long the result is allowed to be, as an instruction to the model.
     *
     * Derived from the SOURCE, not from the column: telling a model that a 19-character venue name
     * may run to 255 characters invites it to use them. The floor keeps a two-word title from being
     * given an impossible budget, and the column width is still the hard ceiling.
     */
    private static function translationLengthHint(string $text, ?int $maxLength): ?int
    {
        if ($maxLength === null) {
            return null;
        }

        return min($maxLength, max(60, (int) ceil(mb_strlen($text) * 2.5)));
    }

    /** 'auto' is a real value here, and "translate from auto" reads as nonsense to a model. */
    private static function translationSourceName(string $from): string
    {
        return ($from === 'auto' || $from === '') ? 'its original language' : self::languageName($from);
    }

    /**
     * Pull the translation out of whatever shape the provider returned.
     *
     * Pure, so it can be tested without a network call - pass $languageCodes in rather than reading
     * config here.
     *
     * The contract asks for a bare JSON string, and Gemini can honour it. OpenAI cannot: its
     * response_format is json_object, which forbids a bare string, so on that path the model is
     * forced to invent a wrapper key. Hence the key search rather than a single lookup.
     *
     * Two behaviours here are deliberate corrections. 'translation' now beats the target-language
     * key instead of losing to it, and the old last-resort branch - implode every string value in
     * the object, space separated - is gone: gluing an explanation onto a translation produces a
     * plausible-looking value that nothing downstream can tell apart from a real one. Returning
     * null instead is already handled everywhere, and means "leave the column alone".
     */
    public static function extractTranslation(mixed $response, string $to = 'en', array $languageCodes = [], int $depth = 0): ?string
    {
        if (is_string($response)) {
            // Compared against '' rather than `?: null`, which would also discard "0".
            $trimmed = trim($response);

            return $trimmed === '' ? null : $trimmed;
        }

        if (! is_array($response) || $depth > 1) {
            return null;
        }

        $keys = array_merge(
            ['translation', $to],
            ['text', 'translated_text', 'translated', 'result', 'output', 'value']
        );

        foreach ($keys as $key) {
            if (! isset($response[$key])) {
                continue;
            }

            $value = self::extractTranslation($response[$key], $to, $languageCodes, $depth + 1);

            if ($value !== null) {
                return $value;
            }
        }

        // Last resort: a wrapper whose key we do not recognise. Exactly one usable string is an
        // unambiguous rewrap; two or more is a model that answered with commentary alongside the
        // translation, and picking one of those at random is worse than admitting failure.
        $candidates = [];
        foreach ($response as $key => $value) {
            // A response keyed by a language that is NOT the target is the wrong language, not a
            // wrapper - writing it into the column would silently store, say, Dutch as French.
            if (is_string($key) && $key !== $to && in_array($key, $languageCodes, true)) {
                continue;
            }

            if (is_string($value) && trim($value) !== '') {
                $candidates[] = trim($value);
            }
        }

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /**
     * Map a language code to its human name for the batch-translation prompts (e.g. 'en' ->
     * 'English', 'fr' -> 'French'). Keeps the prompt readable and, for the default 'en' target,
     * preserves the original "... to English" wording. Unknown codes fall back to the code.
     */
    public static function languageName(string $code): string
    {
        // A variant names itself: "Portuguese_portugal" is a translation key, not a language, and
        // a model told "Portuguese" writes Brazilian Portuguese.
        if (is_string($name = config('ai_prompts.language_variants.'.$code.'.name'))) {
            return $name;
        }

        $languages = config('app.supported_languages', []);

        return isset($languages[$code]) ? ucfirst($languages[$code]) : $code;
    }

    /**
     * What a target that is one variant of a language needs said beyond its name (European
     * Portuguese: a handful of the words and the grammar that tell it from Brazilian), with a
     * leading space, or '' for every other language, whose prompts stay exactly as they were.
     */
    public static function languageVariantInstruction(string $to): string
    {
        $instruction = config('ai_prompts.language_variants.'.$to.'.instruction');

        return is_string($instruction) ? $instruction : '';
    }

    /** The variant's rules ahead of a batch prompt (names, labels, options), as a block of their own. */
    private static function withLanguageVariant(string $prompt, string $to): string
    {
        $instruction = trim(self::languageVariantInstruction($to));

        return $instruction === '' ? $prompt : $instruction."\n\n".$prompt;
    }

    /**
     * Batch translate group names into the target language using Gemini API
     */
    public static function translateGroupNames($groupNames, $fromLanguage = 'auto', $to = 'en', array $glossary = [])
    {
        if (empty($groupNames)) {
            return [];
        }

        // Create a single prompt for batch translation
        $prompt = str_replace([':from', ':to', ':names'], [$fromLanguage, self::languageName($to), json_encode($groupNames)], config('ai_prompts.translate_group_names.base'));
        $prompt = self::withLanguageVariant($prompt, (string) $to);
        $prompt = self::withGlossary($prompt, $glossary);

        try {
            $response = GeminiClient::sendRequest($prompt, null, 'translation');

            // Handle quota exceeded or other errors gracefully
            if ($response === null || empty($response)) {
                return [];
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_TRANSLATE_GROUPS);

            // sendRequest returns an array, get the first item
            if (! empty($response) && is_array($response)) {
                $translations = $response[0];

                if (is_array($translations)) {
                    // Every caller writes these into groups.name_en, which is varchar(255) under a
                    // strict connection, and every one of them saves OUTSIDE the try that wraps
                    // this call - so an over-long value is a 500 on the public API rather than a
                    // handled failure. Clamping here covers all six writers at once
                    // (ApiGroupController, RoleController x3, RegenerateRoleTranslations) and also
                    // bounds the value they feed to Group::cleanSlug(). array_map over a single
                    // array keeps the source-text keys the callers index by.
                    return array_map(
                        fn ($value) => is_string($value) ? TextUtils::clamp($value, 255) : $value,
                        $translations
                    );
                }
            }
        } catch (\Exception $e) {
            \Log::error('Group name translation failed: '.$e->getMessage());
        }

        // Fallback: return empty translations if API fails
        return [];
    }

    /**
     * Batch translate custom field names into the target language using Gemini API
     */
    public static function translateCustomFieldNames($fieldNames, $fromLanguage = 'auto', $to = 'en', array $glossary = [])
    {
        if (empty($fieldNames)) {
            return [];
        }

        // Create a single prompt for batch translation
        $prompt = str_replace([':from', ':to', ':names'], [$fromLanguage, self::languageName($to), json_encode($fieldNames)], config('ai_prompts.translate_custom_field_names.base'));
        $prompt = self::withLanguageVariant($prompt, (string) $to);
        $prompt = self::withGlossary($prompt, $glossary);

        try {
            $response = GeminiClient::sendRequest($prompt, null, 'translation');

            // Handle quota exceeded or other errors gracefully
            if ($response === null || empty($response)) {
                return [];
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_TRANSLATE_FIELDS);

            // sendRequest returns an array, get the first item
            if (! empty($response) && is_array($response)) {
                $translations = $response[0];

                if (is_array($translations)) {
                    return $translations;
                }
            }
        } catch (\Exception $e) {
            \Log::error('Custom field name translation failed: '.$e->getMessage());
        }

        // Fallback: return empty translations if API fails
        return [];
    }

    /**
     * Batch translate custom field dropdown option values into the target language using Gemini API
     */
    public static function translateCustomFieldOptions($optionValues, $fromLanguage = 'auto', $to = 'en', array $glossary = [])
    {
        if (empty($optionValues)) {
            return [];
        }

        $prompt = str_replace([':from', ':to', ':values'], [$fromLanguage, self::languageName($to), json_encode($optionValues)], config('ai_prompts.translate_custom_field_options.base'));
        $prompt = self::withLanguageVariant($prompt, (string) $to);
        $prompt = self::withGlossary($prompt, $glossary);

        try {
            $response = GeminiClient::sendRequest($prompt, null, 'translation');

            if ($response === null || empty($response)) {
                return [];
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_TRANSLATE_FIELD_OPTIONS);

            if (! empty($response) && is_array($response)) {
                $translations = $response[0];

                if (is_array($translations)) {
                    return $translations;
                }
            }
        } catch (\Exception $e) {
            \Log::error('Custom field option translation failed: '.$e->getMessage());
        }

        return [];
    }
}
