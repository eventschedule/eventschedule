<?php

namespace App\View\Setups;

use App\Actions\Setups\SetupEvent;
use App\Models\Event;
use App\Models\Role;
use App\Models\SetupRequest;
use App\Services\Media\ImageUtils;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The schedule a request became, as the small page beside the sentence: its name, address and look,
 * and the dates that come next. Read from the schedule and its events as they stand, never from what
 * was asked for, so a thing is on here only when it is real.
 */
final class SetupPreview
{
    private const ROWS = 4;

    private const MOST_EVENTS = 60;

    private Collection $events;

    private function __construct(private SetupRequest $request, private Role $role)
    {
        $this->events = $role->ownEvents()->orderBy('events.starts_at')->limit(self::MOST_EVENTS)->get();
        // Its clock and its currency are this schedule's, which each event would fetch again.
        $this->events->each->setRelation('creatorRole', $role);
    }

    public static function of(SetupRequest $request): ?self
    {
        $role = $request->role;

        return $role && ! $role->is_deleted ? new self($request, $role) : null;
    }

    /** @return array{address: string, events: int, signup: bool, unbookable: bool, logo: bool, photo: string} what the sentence's own lines go by */
    public function facts(): array
    {
        return [
            'address' => self::shortUrl($this->role), 'events' => $this->events->count(), 'signup' => $this->events->contains('rsvp_enabled', true),
            'unbookable' => $this->unbookable() !== null,
            'logo' => (bool) $this->role->profile_image_url, 'photo' => $this->role->headerImageUrl(960) ? 'top' : ($this->hasPhotoOnEvents() ? 'events' : ''),
        ];
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $rows = $this->rows();

        return [
            'address' => self::shortUrl($this->role),
            'name' => $this->role->name,
            'line' => (string) $this->role->short_description,
            'place' => $this->place(),
            'look' => SetupLook::of($this->role),
            'logo' => $this->role->profile_image_url ?: null,
            'photo' => $this->role->headerImageUrl(960) ?: null,
            'parts' => $this->role->groups()->orderBy('id')->limit(8)->pluck('name')->all(),
            'asks' => (bool) $this->role->accept_requests,
            'rows' => array_slice($rows, 0, self::ROWS),
            'more' => count($rows) > self::ROWS,
        ];
    }

    /** The event a guess is about ("event:3"), for its name and its form. */
    public function event(?string $ref): ?Event
    {
        return preg_match('/^event:(\d+)$/', (string) $ref, $n)
            ? $this->events->firstWhere('external_id', "setup-{$this->request->id}-{$n[1]}") : null;
    }

    /** The first of them that says a price and how many can come, and that nobody can book: a setup turns on no tickets. */
    public function unbookable(): ?Event
    {
        return $this->events->first(function (Event $event): bool {
            $wanted = $this->wantedOf($event);

            return ($wanted['price'] ?? 0) > 0 && ! empty($wanted['places']) && ! $event->rsvp_enabled && ! $event->tickets_enabled;
        });
    }

    /** As it is said and printed: no https in front of it. */
    public static function shortUrl(Role $role): string
    {
        return (string) Str::of(self::url($role))->after('://')->rtrim('/');
    }

    /** Where it will be and is. Role::getGuestUrl() says nothing for a schedule that is still private. */
    public static function url(Role $role): string
    {
        return $role->getGuestUrl() ?: route('role.view_guest', ['subdomain' => $role->subdomain]);
    }

    /** @return list<array<string, mixed>> the dates that come next, of every event, and one more to know that there is more */
    private function rows(): array
    {
        $rows = [];
        foreach ($this->events as $event) {
            $day = $event->nextOccurrenceFrom();
            for ($n = 0; $day && $n <= self::ROWS; $n++) {
                $starts = $event->getStartDateTime($day, true);
                $rows[] = [$starts->getTimestamp(), $event, $starts];
                $day = $event->days_of_week ? $event->nextOccurrenceFrom($starts->copy()->addDay()->format('Y-m-d')) : null;
            }
        }
        usort($rows, fn (array $a, array $b) => $a[0] <=> $b[0]);

        return array_map(fn (array $row) => $this->row($row[1], $row[2]), array_slice($rows, 0, self::ROWS + 1));
    }

    /** @return array<string, mixed> */
    private function row(Event $event, Carbon $starts): array
    {
        $starts = $starts->copy()->locale(app()->getLocale());

        return [
            'weekday' => $starts->isoFormat('ddd'),
            'day' => $starts->day,
            'month' => $starts->isoFormat('MMM'),
            'name' => $event->name,
            'time' => $this->hasNoTime($event) ? null : $starts->format($this->role->use_24_hour_time ? 'H:i' : 'g:i A'),
            'says' => $this->says($event),
            'signup' => (bool) $event->rsvp_enabled,
            'picture' => $event->getImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
            'pictureRef' => $this->pictureRef($event),
        ];
    }

    /** As the page's own header says it (role/partials/headers/banner). */
    private function place(): string
    {
        return trim((string) ($this->role->isVenue() ? $this->role->placeBesideName() : $this->role->translatedCity()));
    }

    private function wantedOf(Event $event): ?array
    {
        foreach ($this->request->setup['events'] ?? [] as $row) {
            if ($event->external_id === "setup-{$this->request->id}-{$row['n']}") {
                return $row;
            }
        }

        return null;
    }

    /** Which picture of theirs an event shows: its flyer, the photo it was given, or the logo where it has neither. */
    private function pictureRef(Event $event): string
    {
        return match (true) {
            ! $event->flyer_image_url => 'logo',
            ($this->wantedOf($event)['picture'] ?? null) === null && ($this->request->setup['photo'] ?? null) !== null => 'photo',
            default => 'flyer',
        };
    }

    private function hasPhotoOnEvents(): bool
    {
        return $this->events->contains(fn (Event $event) => $this->pictureRef($event) === 'photo');
    }

    /**
     * The line under its name as it stands, in the parts that came from different words of theirs.
     *
     * @return list<array{ref: string, text: string}>
     */
    private function says(Event $event): array
    {
        $line = (string) $event->short_description;
        $wanted = $this->wantedOf($event);
        $parts = $wanted ? SetupEvent::costs($wanted, $this->role->language_code) : [];
        $ours = implode(' · ', $parts);
        if ($ours === '' || ! str_ends_with($line, $ours)) {
            $parts = [];
            $ours = '';
        }
        $theirs = rtrim(mb_substr($line, 0, mb_strlen($line) - mb_strlen($ours)), ' ·');

        return array_map(fn (string $ref, string $text) => ['ref' => $ref, 'text' => $text],
            [...($theirs !== '' ? ['about'] : []), ...array_keys($parts)], [...($theirs !== '' ? [$theirs] : []), ...array_values($parts)]);
    }

    /** One that came without a time stands at some hour all the same, and waits as a draft. */
    private function hasNoTime(Event $event): bool
    {
        foreach ($this->request->result['check'] ?? [] as $check) {
            if (($check['key'] ?? null) === 'no_time' && $this->event($check['ref'] ?? null)?->is($event)) {
                return true;
            }
        }

        return false;
    }
}
