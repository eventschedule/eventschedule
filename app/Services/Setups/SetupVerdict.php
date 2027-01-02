<?php

namespace App\Services\Setups;

/**
 * What the screen made of a request: one of four words, which step said it and which rule. Never the
 * text, so it can be stored, logged and listed (setup_requests.screen).
 */
final readonly class SetupVerdict
{
    public const CLEAN = 'clean';

    /** Reads like instructions to an AI. Not taken. */
    public const INSTRUCTIONS = 'instructions';

    /** A scam or spam. Not taken. */
    public const SPAM = 'spam';

    /** Cannot tell, or nobody could be asked: waits for the operator. */
    public const UNSURE = 'unsure';

    public const WORDS = [self::CLEAN, self::INSTRUCTIONS, self::SPAM, self::UNSURE];

    /** Fixed rules over what was sent, the model over what was sent, and both over the finished text. */
    public const BY_RULES = 'rules';

    public const BY_MODEL = 'model';

    /** SetupFile would not have the answer. */
    public const BY_FILE = 'file';

    public const BY_FINISHED_RULES = 'finished_rules';

    public const BY_FINISHED_MODEL = 'finished_model';

    /** The rule when the model gave nothing to go by. */
    public const NO_ANSWER = 'no_answer';

    public function __construct(
        public string $verdict,
        public string $step,
        public ?string $rule = null,
    ) {}

    public function isClean(): bool
    {
        return $this->verdict === self::CLEAN;
    }

    /** Not taken at all, rather than waiting for a person. */
    public function refuses(): bool
    {
        return in_array($this->verdict, [self::INSTRUCTIONS, self::SPAM], true);
    }

    /** @return array{verdict: string, step: string, rule: ?string} */
    public function toArray(): array
    {
        return ['verdict' => $this->verdict, 'step' => $this->step, 'rule' => $this->rule];
    }
}
