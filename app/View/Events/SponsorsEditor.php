<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\View\RefusedPost;
use App\View\Schedules\ScheduleLook;

/**
 * What the Sponsors row of the event form starts from (resources/js/pages/event-edit/EventSponsors.vue):
 * the event's own sponsors, or what a refused save sent of them, the one whose form has to open again,
 * and the component's words. All of it goes into the page's data island; a sponsor's own text reaches
 * the page only through Vue's bindings.
 */
final class SponsorsEditor
{
    /** @var list<array<string, mixed>> */
    private array $rows;

    /** @var array{name: string, url: string, tier: string}|null */
    private ?array $lost = null;

    public function __construct(
        private Event $event,
        private Role $role,
        RefusedPost $refused,
    ) {
        $this->rows = $this->stored();
        if ($refused->has('existing_event_sponsors')) {
            $this->takeWhatWasTyped($refused);
        }
    }

    /** The event's sponsors, each with the address of its logo. */
    public function rows(): array
    {
        return $this->rows;
    }

    /** What the add form holds: nothing, or a sponsor whose logo a refused save could not bring back. */
    public function draft(): array
    {
        return $this->lost ?: ['name' => '', 'url' => '', 'tier' => ''];
    }

    public function formOpen(): bool
    {
        return ! empty($this->lost);
    }

    public function setup(): array
    {
        $names = collect((new ScheduleLook($this->role))->getSponsorLogos())->pluck('name')->filter()->implode(', ');

        return [
            'max' => config('app.max_sponsors'),
            'problem' => $this->formOpen() ? __('messages.sponsor_needs_logo') : '',
            // Whose and which: the names of the schedule's sponsors, or that it has none. And when the
            // schedule has them switched off (Page content > Sponsors) it says so: an event that
            // follows the schedule shows none then.
            'sameAsSchedule' => $names
                ? $names.($this->role->show_sponsors === false ? ' · '.__('messages.sponsors_hidden') : '')
                : __('messages.sponsors_same_help').': '.mb_strtolower(__('messages.none')),
            'words' => [
                'sponsors' => __('messages.sponsors'),
                'same_as_schedule' => __('messages.same_as_schedule'),
                'no_sponsors' => __('messages.no_sponsors'),
                'sponsors_none_help' => __('messages.sponsors_none_help'),
                'sponsors_own' => __('messages.sponsors_own'),
                'sponsors_own_help' => __('messages.sponsors_own_help'),
                'sponsors_own_hint' => __('messages.sponsors_own_hint'),
                'sponsor_needs_logo' => __('messages.sponsor_needs_logo'),
                'max_sponsors_reached' => __('messages.max_sponsors_reached', ['count' => config('app.max_sponsors')]),
                'save_sponsors_before_adding_more' => __('messages.save_sponsors_before_adding_more'),
                'add_sponsor' => __('messages.add_sponsor'),
                'sponsor_name' => __('messages.sponsor_name'),
                'sponsor_url' => __('messages.sponsor_url'),
                'sponsor_tier' => __('messages.sponsor_tier'),
                'label_optional_suffix' => __('messages.label_optional_suffix'),
                'gold' => __('messages.gold'),
                'silver' => __('messages.silver'),
                'bronze' => __('messages.bronze'),
                'logo' => __('messages.logo'),
                'edit' => __('messages.edit'),
                'remove' => __('messages.remove'),
                'cancel' => __('messages.cancel'),
                'done' => __('messages.done'),
            ],
        ];
    }

    private function stored(): array
    {
        return collect(json_decode($this->event->sponsor_logos ?? '[]', true) ?: [])->map(function ($s) {
            $logoUrl = '';
            if (! empty($s['logo'])) {
                if (str_starts_with($s['logo'], 'demo_')) {
                    $logoUrl = url('/images/demo/'.$s['logo']);
                } elseif (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                    $logoUrl = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$s['logo'];
                } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                    $logoUrl = url('/storage/'.$s['logo']);
                } else {
                    $logoUrl = $s['logo'];
                }
            }

            return array_merge($s, ['logo_url' => $logoUrl]);
        })->values()->toArray();
    }

    private function takeWhatWasTyped(RefusedPost $refused): void
    {
        $storedSponsors = collect($this->rows)->keyBy('logo');
        $this->rows = collect(json_decode($refused->input('existing_event_sponsors') ?: '[]', true) ?: [])
            ->map(fn ($s) => isset($s['logo']) && $storedSponsors->has($s['logo']) // @phpstan-ignore argument.unresolvableType (PHPStan cannot resolve the callback's row type)
                ? array_merge($storedSponsors->get($s['logo']), ['name' => (string) ($s['name'] ?? ''), 'url' => $s['url'] ?? null, 'tier' => (string) ($s['tier'] ?? '')])
                : null)
            ->filter()->values()->all();

        // What was posted as an upload. One that is stored comes back under the logo it has, with
        // what was typed; a new one cannot come back without its file, so its form opens on it.
        foreach ((array) (json_decode($refused->input('pending_event_sponsors') ?: '[]', true) ?: []) as $pending) {
            $pending = (array) $pending;
            $typedSponsor = ['name' => (string) ($pending['name'] ?? ''), 'url' => ($pending['url'] ?? '') ?: null, 'tier' => (string) ($pending['tier'] ?? '')];
            if (! empty($pending['logo']) && $storedSponsors->has($pending['logo'])) {
                $place = min($storedSponsors->keys()->search($pending['logo']), count($this->rows));
                array_splice($this->rows, $place, 0, [array_merge($storedSponsors->get($pending['logo']), $typedSponsor)]);
            } elseif ($this->lost === null) {
                $this->lost = ['name' => $typedSponsor['name'], 'url' => (string) $typedSponsor['url'], 'tier' => $typedSponsor['tier']];
            }
        }
    }
}
