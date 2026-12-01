<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An FAQ row with an answer has a question (`faqs.*.question`). Implicit, so it also runs for a row
 * that left the key out: that is fine for a stored row (an API row with its id keeps its stored
 * question), and refused for a new one, which would otherwise be dropped with its answer.
 */
class FaqHasQuestion implements DataAwareRule, ValidationRule
{
    public bool $implicit = true;

    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $row = data_get($this->data, substr($attribute, 0, -strlen('.question')));
        if (! is_array($row)) {
            return;
        }

        // A stored question sent back with its words emptied and its answer left out: the answer
        // it keeps would be left with no question. (Removing a question is leaving it out.)
        if (! empty($row['id']) && ! array_key_exists('answer', $row) && array_key_exists('question', $row)
            && trim((string) (is_scalar($value) ? $value : '')) === '') {
            $fail(__('messages.faq_question_needed'));

            return;
        }

        if (! is_scalar($row['answer'] ?? null) || trim((string) $row['answer']) === '') {
            return;
        }

        $sent = array_key_exists('question', $row);
        if (($sent && trim((string) (is_scalar($value) ? $value : '')) === '') || (! $sent && empty($row['id']))) {
            $fail(__('messages.faq_question_needed'));
        }
    }
}
