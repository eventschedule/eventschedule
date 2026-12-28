<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Schedules\ScheduleCategories;
use App\View\RefusedPost;

/**
 * What the schedule form's Categories row starts from (resources/js/pages/role-edit/categories.js):
 * the rows it is drawn with (the schedule's own categories, or the twelve the install ships with when
 * it has none yet, so the first save keeps them as editable rows), the twelve again for Reset, each
 * with the number of events that use it (removing one in use asks first, after a Reset too), and the
 * words a row added on the page is drawn with.
 */
final class CategoriesEditor
{
    /**
     * @param  array<int|string, int>  $eventCounts  events per category id (EditSchedulePage)
     */
    public function __construct(private Role $role, private array $eventCounts, private bool $secondName, private RefusedPost $refused) {}

    /**
     * The rows, by name in the alphabet.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(): array
    {
        $posted = $this->posted();
        if ($posted !== null) {
            usort($posted, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            return $posted;
        }

        $effectiveCategories = (new ScheduleCategories($this->role))->getEventCategories();
        if (empty($effectiveCategories)) {
            // Pre-fill from system defaults so first save materialises them as editable rows.
            foreach ($this->defaults() as $id => $englishName) {
                $effectiveCategories[] = [
                    'id' => $id,
                    'name' => $this->localName($englishName),
                    'is_custom' => false,
                    'color' => null,
                ];
            }
        }
        usort($effectiveCategories, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $effectiveCategories;
    }

    /**
     * The twelve for Reset, by name in the alphabet, each with its events: the in-use question
     * still asks after Reset rebuilds the row.
     *
     * @return array<int, array{id: int, name: string, events_count: int}>
     */
    public function forReset(): array
    {
        $defaultCategoriesForReset = [];
        foreach ($this->defaults() as $id => $englishName) {
            $defaultCategoriesForReset[] = [
                'id' => $id,
                'name' => $this->localName($englishName),
                'events_count' => $this->eventsUsing($id),
            ];
        }
        usort($defaultCategoriesForReset, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $defaultCategoriesForReset;
    }

    /**
     * The id the next category added on the page takes: the server's, or past every row a refused
     * save posted, so a row added after one does not take its id.
     */
    public function nextId(): int
    {
        $next = (new ScheduleCategories($this->role))->nextCustomCategoryId();
        foreach ($this->posted() ?? [] as $row) {
            $next = max($next, $row['id'] + 1);
        }

        return $next;
    }

    /**
     * The rows as a save the server refused posted them, or null when the page is not one: the row
     * drew the stored ones, so a category added was gone, one renamed had its old name and one
     * removed was back, and the next save stored that.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function posted(): ?array
    {
        if (! $this->refused->has('event_categories_submitted')) {
            return null;
        }

        return collect((array) $this->refused->input('event_categories', []))
            // A row whose name is not text (a hand-made post, which the save refused) is left out.
            ->filter(fn ($row) => is_array($row) && is_numeric($row['id'] ?? null) && is_scalar($row['name'] ?? '') && is_scalar($row['name_en'] ?? ''))
            ->map(fn ($row) => [
                'id' => (int) $row['id'],
                'name' => (string) ($row['name'] ?? ''),
                'name_en' => (string) ($row['name_en'] ?? ''),
                'is_custom' => (int) $row['id'] >= 100,
                'color' => isset($row['color']) && is_string($row['color']) ? $row['color'] : null,
            ])
            ->values()
            ->all();
    }

    /** The English name the install gives a category id, or null for one the schedule made. */
    public function systemName(int|string $id): ?string
    {
        return $this->defaults()[$id] ?? null;
    }

    public function eventsUsing(int|string $id): int
    {
        return $this->eventCounts[$id] ?? 0;
    }

    /**
     * The island's `categoriesSetup`: the second name and its label, and the words a row added or
     * rebuilt on the page is drawn with (the *Html ones escaped, as the page wrote them into markup).
     *
     * @return array<string, mixed>
     */
    public function setup(): array
    {
        return [
            'showNameEnField' => $this->secondName,
            'categorySecondNameLabel' => __('messages.name').' ('.$this->role->translationLanguageName().')',
            'nameHtml' => e(__('messages.name')),
            'colorHtml' => e(__('messages.color')),
            'removeHtml' => e(__('messages.remove')),
            't' => [
                'clear' => __('messages.clear'),
                'color' => __('messages.color'),
                'remove_category_in_use_confirm' => __('messages.remove_category_in_use_confirm'),
                'reset_categories_confirm' => __('messages.reset_categories_confirm'),
            ],
        ];
    }

    /** @return array<int, string> */
    private function defaults(): array
    {
        return config('app.event_categories', []);
    }

    private function localName(string $englishName): string
    {
        $key = str_replace(' & ', '_&_', strtolower($englishName));
        $key = str_replace(' ', '_', $key);

        return __("messages.{$key}");
    }
}
