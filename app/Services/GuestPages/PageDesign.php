<?php

namespace App\Services\GuestPages;

use App\Models\GuestPageSetting;
use App\Models\Role;
use App\View\Schedules\ScheduleLook;

/**
 * How a schedule's public pages are drawn (Style > Page design). A design is a FOLDER of views,
 * resources/views/designs/<key>, and nothing else in the app knows it by name: the pages ask it for
 * each of SLOTS and draw their own where it has none. 'classic' is the pages' own drawing and has no
 * folder. Adding a folder adds the design to the form, the preview address (?design=<key>), backups
 * and the validation; docs/PAGE_DESIGNS.md says what each slot is given and must keep.
 */
final class PageDesign
{
    public const CLASSIC = 'classic';

    /**
     * What a design may draw, each a view of this name in its folder:
     * schedule-styles and event-styles  before the page (its stylesheet, its script)
     * schedule-name                     in place of the header's picture and its name
     * schedule-lead                     in place of the next events above the list
     * event-head                        in place of an event's date line, name and short description
     */
    public const SLOTS = ['schedule-styles', 'schedule-name', 'schedule-lead', 'event-styles', 'event-head'];

    /** A folder's name, which is what guest_page_settings.page_design holds (16 characters). Never a page style's: GuestTheme takes either. */
    private const KEY = '/^[a-z][a-z0-9-]{1,15}$/';

    private function __construct(public readonly string $key, public readonly ?Role $role = null) {}

    /**
     * The design a page is drawn in. `$plain` for what is always the page's own drawing: a frame on
     * somebody else's site, the picture ?graphic=1 renders.
     */
    public static function of(Role $role, bool $plain = false): self
    {
        $key = $role->exists && ! $plain ? $role->guestPageSetting->page_design : self::CLASSIC;

        // A folder that is gone (a design taken off the install) is the classic page.
        return new self(self::exists($key) ? $key : self::CLASSIC, $role);
    }

    /** Draws this page in a design without saving it: the "see it first" address. */
    public static function preview(Role $role, mixed $key): void
    {
        if (self::exists($key)) {
            $role->guestPageSetting->page_design = $key;
        }
    }

    /** Whether there is a design of this name. Any value may be asked: a request's, a backup's. */
    public static function exists(mixed $key): bool
    {
        return $key === self::CLASSIC
            || (is_string($key) && preg_match(self::KEY, $key) === 1 && ! in_array($key, GuestPageSetting::MODES, true) && self::manifestFile($key) !== null);
    }

    /** What a form or a hand-off may post as a design. */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (! self::exists($value)) {
                $fail(__('validation.in', ['attribute' => str_replace('_', ' ', $attribute)]));
            }
        };
    }

    /** @return array<string, string> every design's name by its key, the page's own drawing last */
    public static function choices(): array
    {
        $keys = [];
        foreach (config('view.paths') as $path) {
            foreach (glob($path.'/designs/*/design.php') ?: [] as $file) {
                $keys[] = basename(dirname($file));
            }
        }
        $keys = array_values(array_filter(array_unique($keys), self::exists(...)));

        return array_combine($keys, array_map(fn ($key) => (new self($key))->name(), $keys))
            + [self::CLASSIC => __('messages.page_design_classic')];
    }

    /** The view of one of SLOTS, or null where the page draws its own. */
    public function slot(string $slot): ?string
    {
        $view = 'designs.'.$this->key.'.'.$slot;

        return $this->key !== self::CLASSIC && view()->exists($view) ? $view : null;
    }

    /** The class on the page's .gk-stage that the design's stylesheet hangs from, after a space. */
    public function stageClass(): string
    {
        return $this->key === self::CLASSIC ? '' : ' gk-'.$this->key;
    }

    /** Which header the schedule's page includes: a design draws its slots in the banner's. */
    public function headerStyle(): string
    {
        return $this->slot('schedule-name') || $this->slot('schedule-lead') ? 'banner' : (new ScheduleLook($this->role))->headerStyle();
    }

    public function name(): string
    {
        return $this->manifest()['name'] ?? ucfirst($this->key);
    }

    /**
     * The ground and inks of the design's pages while the owner has picked no page style of their
     * own, as one of GuestTheme::PALETTES. Null leaves the page's automatic colours.
     *
     * @return array{string, string, string, string, string, string, string}|null
     */
    public function palette(): ?array
    {
        return $this->manifest()['palette'] ?? null;
    }

    /** The palette of a design by its key, for GuestTheme. */
    public static function paletteOf(string $key): ?array
    {
        return self::exists($key) ? (new self($key))->palette() : null;
    }

    private function manifest(): array
    {
        return $this->key === self::CLASSIC ? [] : require self::manifestFile($this->key);
    }

    private static function manifestFile(string $key): ?string
    {
        foreach (config('view.paths') as $path) {
            if (is_file($file = $path.'/designs/'.$key.'/design.php')) {
                return $file;
            }
        }

        return null;
    }
}
