<?php

namespace App\View;

use Illuminate\Support\Arr;
use Illuminate\Support\MessageBag;

/**
 * What a form had posted when the server refused to save it, and what was wrong with it: the page
 * draws itself from this again, so nothing typed is lost. Holds nothing on an ordinary load.
 * App\Support\RefusedPosts reads it.
 */
final readonly class RefusedPost
{
    /** @param array<string, mixed> $fields */
    public function __construct(private array $fields = [], private ?MessageBag $errors = null) {}

    /** Whether the refused post held the field. One left empty was posted as nothing, and reads as not held. */
    public function has(string $field): bool
    {
        return $this->input($field) !== null;
    }

    public function input(string $field, mixed $default = null): mixed
    {
        return Arr::get($this->fields, $field, $default);
    }

    public function errors(): MessageBag
    {
        return $this->errors ?? new MessageBag;
    }
}
