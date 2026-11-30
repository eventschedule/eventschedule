<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;

/** The newsletter whose design becomes a template, the template's name and whose it is. */
final readonly class SaveNewsletterAsTemplateInput
{
    public function __construct(
        public Newsletter $newsletter,
        /** The schedule the template belongs to, or null for the platform's. */
        public ?int $roleId,
        public int $userId,
        public string $name,
    ) {}
}
