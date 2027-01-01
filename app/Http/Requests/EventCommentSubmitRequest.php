<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AnswersWhereTheFormWas;
use App\Services\Events\FanContentRules;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class EventCommentSubmitRequest extends FormRequest
{
    use AnswersWhereTheFormWas;

    protected function fanContentKind(): string
    {
        return FanContentRules::COMMENT;
    }

    /** Its words are what is asked for, so that one of nothing but tags is an empty one. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('comment'))) {
            $this->merge(['comment' => FanContentRules::words($this->input('comment'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'comment' => ['required', 'string', 'max:1000'],
            'event_part_id' => ['nullable', 'string'],
            'event_date' => ['nullable', 'string', 'date_format:Y-m-d'],
            // Guest submissions (no account) carry these; required-ness and the Turnstile
            // check live in EventFanContentController::guestSubmitterAttributes, which answers as
            // these rules do: where the form was.
            'guest_name' => ['nullable', 'string'],
            'guest_email' => ['nullable', 'string'],
        ];
    }
}
