<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the Style tab of the schedule form starts from (role/edit.blade.php,
 * resources/js/pages/role-edit/style.js): the look its fields are seeded with, the typed one after a refused save,
 * and every face with the letters it has, which a change of language chooses from.
 */
final class StyleEditor
{
    /** @param  array<int, \stdClass>  $fonts  StyleChoices' faces: value, label, subsets */
    public function __construct(private readonly Role $role, private readonly array $fonts) {}

    /** @return array{fonts: array<int, \stdClass>, background: string, backgroundColors: string, fontFamily: string} */
    public function setup(): array
    {
        return [
            'fonts' => $this->fonts,
            'background' => $this->shown('background'),
            'backgroundColors' => $this->shown('background_colors'),
            'fontFamily' => $this->shown('font_family'),
        ];
    }

    /** The typed value or the stored one, as text; a field posted as a list is none. */
    private function shown(string $field): string
    {
        $value = old($field, $this->role->{$field});

        return is_scalar($value) ? (string) $value : '';
    }
}
