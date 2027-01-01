<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AnswersWhereTheFormWas;
use App\Services\Events\FanContentRules;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class EventVideoSubmitRequest extends FormRequest
{
    use AnswersWhereTheFormWas;

    protected function fanContentKind(): string
    {
        return FanContentRules::VIDEO;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'youtube_url' => ['required', 'string', 'url', 'max:500'],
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
