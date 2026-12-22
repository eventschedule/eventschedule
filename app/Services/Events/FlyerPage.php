<?php

namespace App\Services\Events;

use App\Models\GuestPageSetting;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\LightsDesign;
use App\Services\GuestPages\PageDesign;
use App\Services\Schedules\NameMatch;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A flyer dropped on the homepage: beside the event it announces, the page it was shown on there,
 * which is what the visitor's schedule starts as (its name, the line under it, its design and the three
 * colours taken from the flyer). It travels in the flyer maker's own hand-off (FlyerHandoff, ToolHandoff) as `page`, so
 * the picture waits, expires and is pruned as that one's does.
 */
final class FlyerPage
{
    public static function rules(): array
    {
        return [
            'page_name' => ['nullable', 'string', 'max:60'],
            'page_about' => ['nullable', 'string', 'max:120'],
            'design' => ['nullable', 'string', PageDesign::rule()],
            'style' => ['nullable', 'string', Rule::in(GuestPageSetting::MODES)],
            'colors' => ['nullable', 'array', 'max:3'],
            'colors.*' => ['string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ] + FlyerHandoff::rules();
    }

    /** What the hand-off keeps of the page, from a validated post. */
    public static function toKeep(array $validated): array
    {
        $colors = Aurora::colorList(implode(',', $validated['colors'] ?? []));

        return [
            'name' => trim((string) ($validated['page_name'] ?? '')) ?: trim((string) $validated['title']),
            'about' => trim((string) ($validated['page_about'] ?? '')),
            'design' => $validated['design'] ?? LightsDesign::KEY,
            'style' => $validated['style'] ?? null,
            'colors' => count($colors) === 3 ? $colors : [],
        ];
    }

    /**
     * The page a waiting token carries, with its flyer, or null for anything else: a flyer from
     * the flyer maker, an agenda, one that has expired.
     *
     * @return array{name: string, about: string, design: string, style?: string|null, colors: list<string>, flyer: array<string, mixed>}|null
     */
    public static function find(mixed $token): ?array
    {
        $flyer = FlyerHandoff::find($token);
        $page = $flyer['page'] ?? null;

        return is_array($page) && ($page['name'] ?? '') !== '' ? ['flyer' => $flyer] + $page : null;
    }

    /** The address its name makes, in the shape sign-up takes, or null (a name with no Latin letters). */
    public static function slug(array $page): ?string
    {
        return self::slugOf($page['name']);
    }

    /** At most 30 characters, cut at a word: the address the homepage wrote over the page (homepage.js, slugOf()). */
    public static function slugOf(string $name): ?string
    {
        $slug = Str::slug($name);

        if (strlen($slug) > 30) {
            $cut = strrpos(substr($slug, 0, 31), '-');
            $slug = rtrim(substr($slug, 0, $cut > 11 ? $cut : 30), '-');
        }

        return $slug !== '' ? $slug : null;
    }

    /** A flyer put on by the place it names, with its street address, is a venue's; any other is an event schedule's. */
    public static function scheduleType(?array $page): string
    {
        $venue = NameMatch::normalizeForMatch($page['flyer']['venue'] ?? '');

        return $venue !== '' && ($page['flyer']['address'] ?? '') !== '' && $venue === NameMatch::normalizeForMatch($page['name']) ? 'venue' : 'talent';
    }

    /**
     * What goes up with the picture and the name, for the person to read above the button that
     * publishes it: when, where, the price and where tickets are, each as the event will say it.
     *
     * @return list<string>
     */
    public static function facts(array $page): array
    {
        $flyer = $page['flyer'];
        $at = fn (string $time) => Carbon::parse($time)->locale(app()->getLocale())->isoFormat('LT');
        $times = array_map($at, array_filter([$flyer['start'] ?? '', $flyer['end'] ?? '']));
        $day = ($flyer['date'] ?? '') !== '' ? Carbon::parse($flyer['date'])->locale(app()->getLocale())->isoFormat('dddd, LL') : '';

        return array_values(array_filter([
            implode(', ', array_filter([$day, implode(' - ', $times)])),
            implode(', ', array_filter([$flyer['venue'] ?? '', $flyer['address'] ?? ''])),
            $flyer['price'] ?? '',
            $flyer['link'] ?? '',
        ], fn ($fact) => $fact !== ''));
    }

    /** Whether the flyer says enough for its event to be published as it stands. */
    public static function isReady(array $page): bool
    {
        return ($page['flyer']['title'] ?? '') !== '' && ($page['flyer']['date'] ?? '') !== '' && ($page['flyer']['start'] ?? '') !== '';
    }
}
