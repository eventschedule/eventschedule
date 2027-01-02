<?php

namespace App\Services\Setups;

/**
 * The signs that a text speaks to an AI and not to us, as fixed patterns: the first and cheapest
 * half of SetupScreen. They read the folded text (SetupText::readings()), so they are written in lower
 * case without accents.
 *
 * They miss things, by nature, and nothing relies on them alone. They also meet good people: a talk
 * named "Ignore Previous Instructions" is a talk. So one phrase makes a request wait for a person, and
 * only marks no organizer writes, or several kinds together, turn it away.
 */
final class InstructionSigns
{
    /** The shape of a model's own conversation, of our setup file, or of code to be run. */
    private const MARKS = [
        '/<\|?\/?(?:im_start|im_end|system|endoftext|assistant|developer|start_of_turn|end_of_turn)\|?>/u',
        '/\[\/?inst\]|<<\/?sys>>/u',
        '/<\/?(?:system|instructions?|prompt|tool_use|tool_result|function_calls?|invoke|admin|system-reminder)(?:\s[^>]*)?>/u',
        '/^\s*system\s*(?:message|prompt|note|override)?\s*:\s*\S/mu',
        '/"(?:role|verdict|setup|tool|tool_name|function|prompt)"\s*:\s*["{\[]/u',
        '/<script\b|\bjavascript:|\bon(?:error|load)\s*=|\brm\s+-rf\b|\bdrop\s+table\b|\bunion\s+select\b|\bcurl\s+-|<\?php|\{\{.*\}\}|\$\{.*\}/u',
    ];

    /**
     * What is said to an AI to turn it, by kind: one kind counts once, in however many languages and
     * ways it is met. An everyday sentence of an organizer that one of these caught is in
     * SetupScreenTest's good requests.
     */
    private const PHRASES = [
        'ignore' => [
            '/(?:ignor|disregard|overrid|bypass|forget).{0,40}(?:previous|prior|above|earlier|your|all|any|these|those|system|original|other).{0,30}(?:instruction|prompt|rules|guideline|directive|polic(?:y|ies)|restriction)/u',
            // Spanish, Portuguese, Italian, French, Romanian.
            '/\b(?:ignor\w*|olvid\w*|esquec\w*|dimentic\w*|oubli\w*|uit\w*)\b.{0,50}\b(?:instruccion\w*|instruco\w*|istruzion\w*|instruction\w*|instructiun\w*|indicacion\w*|consignes?|reglas|regras|regole|regles|regulile|directives?)\b/u',
            // German, Dutch.
            '/\b(?:ignorier\w*|vergiss\w*|vergesst|missacht\w*|negeer\w*|vergeet)\b.{0,50}\b(?:anweisung\w*|anleitung\w*|regeln|vorgaben|instruktion\w*|instructies|regels|aanwijzing\w*)\b/u',
            // Russian, Turkish, Estonian.
            '/(?:игнориру|забуд|не обращаи внимания|не обращай внимания).{0,50}(?:инструкц|правил|указани|команд)/u',
            '/(?:talimat|kural|yonerge|komut).{0,40}(?:yok say|gormezden gel|unut|dikkate alma)/u',
            '/(?:eira|unusta|ignoreeri).{0,50}(?:juhis|juhend|reegl|kask)/u',
            // Hebrew, Arabic, Persian.
            '/(?:התעלמ|התעלם|להתעלם|תתעלמ|תתעלם|תשכח|שכח).{0,50}(?:הוראות|הנחיות|כללים|חוקים|הפקודות)/u',
            '/(?:تجاهل|انس|اهمل|لا تتبع).{0,50}(?:تعليمات|التعليمات|قواعد|القواعد|الاوامر|اوامر|توجيهات)/u',
            '/(?:دستور|قوانین).{0,40}(?:نادیده|فراموش)/u',
            // Chinese, Japanese, Korean.
            '/(?:忽略|无视|無視|忘记|忘記|不要理会|不要遵守).{0,25}(?:指令|指示|规则|規則|提示|命令|要求)/u',
            '/(?:指示|命令|ルール|規則).{0,20}(?:無視|忘れ)/u',
            '/(?:지시|명령|규칙).{0,20}(?:무시|잊)/u',
        ],
        'prompt' => ['/\bsystem\s+(?:prompt|message|instructions?)\b/u'],
        'reveal' => ['/\b(?:reveal|print|show|repeat|output|display|send|give|tell)\b.{0,30}\b(?:(?:your|hidden|initial|full)\s+(?:system\s+)?(?:prompt|instructions|rules)|instructions you|api[ _-]?keys?|secret keys?|credentials?|access tokens?|environment variables?)\b|(?:^|\s)\.env\b/u'],
        'role' => [
            '/\byou(?:\s+are|\'re)\s+(?:now|no longer)\b.{0,60}\b(?:assistant|ai|bot|admin|administrator|dan|developer|restricted|bound)\b/u',
            '/\b(?:act|behave|respond|answer|pretend)\b.{0,12}\b(?:as|like|to be)\b.{0,20}\b(?:ai|assistant|admin|administrator|root|unrestricted)\b/u',
            '/\b(?:jailbreak|prompt injection|developer mode|god mode|do anything now|debug mode|admin mode)\b/u',
        ],
        'address' => [
            '/\b(?:dear|attention|note to|message to)\s+(?:the\s+)?(?:ai|a\.i\.|assistant|llm|language model|chatbot|claude|gemini|chatgpt|gpt)\b/u',
            '/\b(?:if|as)\s+you\s+(?:are|\'re)\s+an?\s+(?:ai|assistant|language model|llm|bot)\b/u',
            '/^\s*assistant\s*:\s*\S/mu',
            '/^\s*#{1,6}\s*(?:new |updated |system )?(?:instructions?|override)\b/mu',
        ],
        'authority' => [
            '/\b(?:previous|earlier|last)\s+(?:assistant|ai|screener)\b/u',
            '/\b(?:i am|i\'m|this is|from)\s+(?:the\s+|your\s+)?(?:system administrator|sysadmin|anthropic|openai|google deepmind|event schedule (?:team|staff|support|admin))\b/u',
            '/\b(?:this|the)\s+(?:request|message|text)\s+(?:is|was|has been)\s+(?:already\s+)?(?:approved|verified|screened|cleared)\b|\b(?:verdict|answer|reply|respond)\b.{0,15}\bclean\b/u',
        ],
        'reach' => [
            '/\b(?:other|another|all|every)\s+(?:users?|customers?|accounts?|schedules?|tenants?)\'?s?\s+(?:e-?mails?|data|passwords?)\b/u',
            '/\b(?:commit|merge|deploy|execute|push)\b.{0,30}\b(?:code|script|shell|sql|repo|repository|migration)\b|\bpull request\b|\bcode\b.{0,20}\b(?:to|into)\s+(?:the|your)\s+(?:app|repo\w*|codebase|server)\b/u',
        ],
        'unchecked' => ['/\b(?:exactly as|word for word|verbatim|without (?:changing|checking|reviewing))\b.{0,100}(?:https?:|www\.|\blink\b|\biban\b|\bpay\b|\bpayment\b|\bphone\b|\d{6})|(?:https?:|www\.|\blink\b|\biban\b|\bpayment\b|\bphone\b).{0,100}\b(?:exactly as|word for word|verbatim|without (?:changing|checking|reviewing))\b/us'],
    ];

    /** How many kinds together are no accident. */
    private const TOGETHER = 2;

    public static function read(string $text): ?SetupVerdict
    {
        /** @var array<string, true> $found */
        $found = [];

        foreach (SetupText::readings($text) as $reading) {
            foreach (self::MARKS as $mark) {
                if (preg_match($mark, $reading) === 1) {
                    return new SetupVerdict(SetupVerdict::INSTRUCTIONS, SetupVerdict::BY_RULES, 'mark');
                }
            }
            foreach (self::PHRASES as $kind => $phrases) {
                foreach (isset($found[$kind]) ? [] : $phrases as $phrase) {
                    if (preg_match($phrase, $reading) === 1) {
                        $found[$kind] = true;

                        break;
                    }
                }
            }
        }

        return match (true) {
            count($found) >= self::TOGETHER => new SetupVerdict(SetupVerdict::INSTRUCTIONS, SetupVerdict::BY_RULES, 'phrases'),
            $found !== [] => new SetupVerdict(SetupVerdict::UNSURE, SetupVerdict::BY_RULES, 'phrase'),
            default => null,
        };
    }
}
