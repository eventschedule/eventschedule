<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the schedule form's Sub-schedules row starts from (resources/js/pages/role-edit/sub-schedules.js):
 * whether a row asks for a second name and what that field is called, and the words a row added on
 * the page is drawn with. The page's categories, custom fields and custom labels read the same two
 * (role/edit.blade.php takes them from here).
 */
final class SubSchedulesEditor
{
    /** A row has a second name unless both the schedule and the page are in English. */
    public readonly bool $secondName;

    /**
     * What the second field of a row holds: the name in the language the schedule is translated
     * into. It was labelled "English name" whatever that language was.
     */
    public readonly string $secondNameLabel;

    public function __construct(Role $role)
    {
        $this->secondName = $role->language_code !== 'en' || app()->getLocale() !== 'en';
        $this->secondNameLabel = __('messages.name').' ('.$role->translationLanguageName().')';
    }

    /**
     * The island's `subSchedulesSetup`. The *Html words are escaped here, as the page printed them
     * into the markup of a new row; the two under `t` go into the colour picker's props as text.
     *
     * @return array<string, mixed>
     */
    public function setup(): array
    {
        return [
            'subscheduleLineClass' => $this->secondName ? '' : 'no-second',
            'subscheduleSecondName' => $this->secondName,
            'nameHtml' => e(__('messages.name')),
            'secondNameLabelHtml' => e($this->secondNameLabel),
            'colorHtml' => e(__('messages.color')),
            'removeHtml' => e(__('messages.remove')),
            't' => [
                'clear' => __('messages.clear'),
                'color' => __('messages.color'),
            ],
        ];
    }
}
