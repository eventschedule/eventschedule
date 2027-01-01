<?php

namespace App\Services\Graphics;

use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * A schedule's saved Events graphic: drawn the same for the download, the scheduled email and the
 * picture at the public link, from the settings as stored.
 */
final class SavedGraphic
{
    public function __construct(private readonly Role $role) {}

    /** $layout is the download's, which its address may name; the stored one otherwise. */
    public function draw(Collection $events, ?string $layout = null): string
    {
        $role = $this->role;
        $settings = $role->graphic_settings;
        $layout ??= $settings['layout'] ?? 'grid';
        $flyerLayout = in_array($layout, ['grid', 'row']);

        // Build options array for the generator (matching web preview)
        $options = [
            'date_position' => $flyerLayout ? ($settings['date_position'] ?? null) : null,
            'date_style' => $settings['date_style'] ?? null,
            'qr_codes' => (bool) ($settings['qr_codes'] ?? true),
            'date_color' => $settings['date_color'] ?? null,
            'border' => $settings['border'] ?? null,
            'max_per_row' => $flyerLayout ? GraphicSettings::resolveMaxPerRow($settings['max_per_row'] ?? null) : null,
            'image_size' => $settings['image_size'] ?? null,
            'overlay_text' => $settings['overlay_text'] ?? '',
            'header_design' => HeaderDesign::saved($role),
            // "None" keeps the uploaded picture for later.
            'header_image_url' => ($settings['header_hidden'] ?? false) ? null : ($settings['header_image_url'] ?? null),
            'profile_image' => (bool) ($settings['profile_image'] ?? false),
            'header_text' => $settings['header_text'] ?? '',
            'footer_text' => $settings['footer_text'] ?? '',
            'number_events' => (bool) ($settings['number_events'] ?? false),
            'force_english' => $this->forcesEnglish(),
        ];

        return (new EventGraphicGenerator($role, $events, $layout, $role->direct_registration, $options))->generate();
    }

    /**
     * Generate output in English instead of the schedule language (no-op for English schedules).
     * canForceEnglish(), not just isEnglish(): the `_en` columns hold the schedule's translation
     * TARGET, so a stale flag left over from when that target was English sent subscribers a
     * graphic in the wrong language with English dates, and the UI toggle hides itself at that
     * point so the owner cannot clear it.
     */
    public function forcesEnglish(): bool
    {
        return $this->role->canForceEnglish() && (bool) (($this->role->graphic_settings ?? [])['force_english'] ?? false);
    }
}
