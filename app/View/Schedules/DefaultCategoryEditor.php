<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;

/**
 * What the schedule form's default category starts from (Settings > New events in role/edit.blade.php,
 * resources/js/pages/role-edit/default-category.js): the categories to choose from, the one chosen (as posted
 * after a refused save), what a default is called whose category was taken off the list, and where "Update all
 * events" posts, which a schedule not saved yet has not.
 */
final class DefaultCategoryEditor
{
    /** @var array<int, string>|null */
    private ?array $choices = null;

    public function __construct(private Role $role) {}

    /** @return array<int, string> */
    public function choices(): array
    {
        return $this->choices ??= get_translated_categories($this->role);
    }

    /**
     * As the select holds it: the id, or nothing for None. None is posted as null, which old() answers as it is,
     * so None chosen and refused stays None.
     */
    public function chosen(): mixed
    {
        return old('default_category_id', (string) $this->role->default_category_id);
    }

    /** The name of a chosen default that is no longer one of the choices, or null. */
    public function removedName(): ?string
    {
        $chosen = $this->chosen();
        if (! $chosen || isset($this->choices()[$chosen])) {
            return null;
        }

        return (new ScheduleCategories($this->role))->getCategoryName((int) $chosen) ?? '';
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        $saved = $this->role->exists && $this->role->subdomain;

        return [
            'roleHasSubdomain' => $saved,
            'updateAllCategoriesUrl' => $saved ? route('role.update_all_categories', ['subdomain' => $this->role->subdomain]) : null,
            'csrfToken' => csrf_token(),
        ];
    }
}
