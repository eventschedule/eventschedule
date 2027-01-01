<?php

namespace App\Http\Requests\Concerns;

use App\Services\Events\FanContentLanding;
use Illuminate\Contracts\Validation\Validator;

/**
 * A photo, a video or a comment that does not pass its rules: the reason is said where the form was
 * (event/partials/fan-answer), as every other refusal of these forms is, and not at the page's top.
 */
trait AnswersWhereTheFormWas
{
    /** What the form sends: one of FanContentRules' kinds. */
    abstract protected function fanContentKind(): string;

    protected function failedValidation(Validator $validator): void
    {
        $part = $this->input('event_part_id');
        $this->session()->flash('fan_answer', ['kind' => $this->fanContentKind(), 'part' => is_string($part) ? $part : null]);

        parent::failedValidation($validator);
    }

    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#'.FanContentLanding::ANSWER;
    }
}
