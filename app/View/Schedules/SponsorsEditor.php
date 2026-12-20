<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Schedules\SponsorUtils;

/**
 * What the schedule form's Sponsors row starts from (Page content > Sponsors in role/edit.blade.php,
 * resources/js/pages/role-edit/sponsors.js): the stored sponsors, each with the address its logo is
 * shown from; the background of the strip as the select names it; the limit; and the words a card or
 * the form is drawn with by the page's script.
 */
final class SponsorsEditor
{
    public function __construct(private Role $role) {}

    /**
     * The sponsors the row draws, in their order: the stored ones, or, after a save the server refused for
     * another field, the list as the page posted it (its order, its edits, its removals), a logo kept only
     * where this schedule holds it, as the save itself keeps them. A logo chosen for an upload is a file,
     * which no page can put back.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sponsors(): array
    {
        $posted = old('existing_sponsors');
        if (is_string($posted)) {
            return SponsorUtils::keepStoredLogos(json_decode($posted, true), array_values(array_filter(array_column($this->stored(), 'logo'))));
        }

        return $this->stored();
    }

    /** What the form posts as existing_sponsors until the page changes it: the list the row draws. */
    public function listJson(): string
    {
        if (is_string(old('existing_sponsors'))) {
            return (string) json_encode($this->sponsors(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return $this->role->sponsor_logos ?? '[]';
    }

    /** How many sponsors are stored: the switch that hides them is drawn on any plan once there is one. */
    public function storedCount(): int
    {
        return count($this->stored());
    }

    /** @return array<int, array<string, mixed>> */
    private function stored(): array
    {
        return json_decode($this->role->sponsor_logos ?? '[]', true) ?: [];
    }

    public function max(): int
    {
        return (int) config('app.max_sponsors');
    }

    /** The background as the form last held it: transparent, #rrggbb, or anything else for the default. */
    public function background(): mixed
    {
        return old('sponsor_background_color', $this->role->sponsor_background_color);
    }

    /** What the background select shows: default, transparent or custom. */
    public function backgroundMode(): string
    {
        $sponsorBackground = $this->background();
        if ($sponsorBackground === 'transparent') {
            $sponsorBackgroundMode = 'transparent';
        } elseif (preg_match('/^#[0-9a-fA-F]{6}$/', (string) $sponsorBackground)) {
            $sponsorBackgroundMode = 'custom';
        } else {
            $sponsorBackgroundMode = 'default';
        }

        return $sponsorBackgroundMode;
    }

    /**
     * The address a stored sponsor's logo is shown from on the form.
     *
     * @param  array<string, mixed>  $sponsor
     */
    public function logoUrl(array $sponsor): string
    {
        $logoUrl = '';
        if (! empty($sponsor['logo'])) {
            if (str_starts_with($sponsor['logo'], 'demo_')) {
                $logoUrl = url('/images/demo/'.$sponsor['logo']);
            } elseif (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                $logoUrl = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$sponsor['logo'];
            } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                $logoUrl = url('/storage/'.$sponsor['logo']);
            } else {
                $logoUrl = $sponsor['logo'];
            }
        }

        return $logoUrl;
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        return [
            'maxSponsors' => config('app.max_sponsors'),
            'maxSponsorsReached' => __('messages.max_sponsors_reached', ['count' => config('app.max_sponsors')]),
            't' => [
                'gold' => __('messages.gold'),
                'silver' => __('messages.silver'),
                'bronze' => __('messages.bronze'),
                'save' => __('messages.save'),
                'add_sponsor' => __('messages.add_sponsor'),
                'sponsor_needs_logo_u' => __('messages.sponsor_needs_logo'),
            ],
        ];
    }
}
