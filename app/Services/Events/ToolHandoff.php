<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Publish as a live event" on the free tools of the marketing site: what a visitor made in their
 * browser (an agenda in the agenda maker, a flyer in the flyer maker), carried to the event form
 * of the app. One hand-off for every tool; what is tool-specific (what is sent, how it fills the
 * form) is AgendaHandoff and FlyerHandoff, each a KIND here.
 *
 * The marketing site and the app are two origins, so the browser's own storage cannot carry it.
 * The tool posts its work (ToolHandoffController::publish*()), it is kept in the cache for
 * TTL_MINUTES under a random token with its kind, and only the token travels: in the address of
 * the app's start page (/agenda-maker/start/{token}, /flyer-maker/start/{token}), through sign-up
 * and the first schedule in the session (SESSION_KEY), and to the event form as `?agenda=` or
 * `?flyer=`. The form reads it and fills a NEW event's fields; nothing is saved until the person
 * presses Save, so a stale, foreign or made-up token is a form that opens blank, never a write.
 */
final class ToolHandoff
{
    public const TTL_MINUTES = 120;

    /** Each kind: the address parameter that carries its token to the event form and sign-up, and its tool. */
    public const KINDS = [
        'agenda' => ['param' => 'agenda', 'tool' => '/event-agenda-maker'],
        'flyer' => ['param' => 'flyer', 'tool' => '/event-flyer-maker'],
    ];

    public const SESSION_KEY = 'pending_handoff';

    /** Where an agenda's token waited before the flyer maker shared the hand-off, read for a session from then. */
    private const LEGACY_SESSION_KEY = 'pending_agenda';

    private const CACHE_PREFIX = 'tool_handoff:';

    /** An agenda kept before the hand-off was shared, read so a token handed out then still works. */
    private const LEGACY_AGENDA_PREFIX = 'agenda_handoff:';

    public static function isToken(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1;
    }

    /** Keeps a kind's payload and hands back its token. */
    public static function put(string $kind, array $payload, ?string $token = null): string
    {
        $token ??= Str::random(40);
        Cache::put(self::CACHE_PREFIX.$token, ['kind' => $kind] + $payload, now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    /**
     * What a token stands for, with its kind and its token, or null for anything else (expired,
     * made up, not a token, or another kind than the one asked for).
     */
    public static function find(mixed $token, ?string $kind = null): ?array
    {
        if (! self::isToken($token)) {
            return null;
        }

        $kept = Cache::get(self::CACHE_PREFIX.$token);
        if (! is_array($kept)) {
            $legacy = Cache::get(self::LEGACY_AGENDA_PREFIX.$token);
            $kept = is_array($legacy) ? ['kind' => 'agenda'] + $legacy : null;
        }

        if (! is_array($kept) || ! isset(self::KINDS[$kept['kind'] ?? null]) || ($kind !== null && $kept['kind'] !== $kind)) {
            return null;
        }

        return ['token' => $token] + $kept;
    }

    public static function forget(string $token): void
    {
        if (self::isToken($token)) {
            Cache::forget(self::CACHE_PREFIX.$token);
        }
    }

    /** The hand-off a new event's form was opened with (`?agenda=` or `?flyer=`), or null. */
    public static function forForm(Request $request): ?array
    {
        foreach (self::KINDS as $kind => $meta) {
            if ($found = self::find($request->query($meta['param']), $kind)) {
                return $found;
            }
        }

        return null;
    }

    /** The address parameters that open the event form with this token, or none for a token that holds nothing. */
    public static function formParams(mixed $token): array
    {
        $found = self::find($token);

        return $found ? [self::KINDS[$found['kind']]['param'] => $found['token']] : [];
    }

    /** Keeps a token from the sign-up page's address (`?agenda=` or `?flyer=`) for the first schedule. */
    public static function keepFromSignUp(Request $request): void
    {
        foreach (self::KINDS as $meta) {
            if (self::isToken($request->query($meta['param']))) {
                session([self::SESSION_KEY => $request->query($meta['param'])]);

                return;
            }
        }
    }

    public static function remember(string $token): void
    {
        session([self::SESSION_KEY => $token]);
    }

    public static function waiting(): bool
    {
        return self::isToken(session(self::SESSION_KEY)) || self::isToken(session(self::LEGACY_SESSION_KEY));
    }

    /** The hand-off waiting in the session, or null; it stays there. */
    public static function waitingHandoff(): ?array
    {
        return self::find(session(self::SESSION_KEY) ?? session(self::LEGACY_SESSION_KEY));
    }

    /** The kind of hand-off waiting in the session, for the sign-up page's note, or null. */
    public static function waitingKind(): ?string
    {
        return self::waitingHandoff()['kind'] ?? null;
    }

    /** Takes the waiting token out of the session: a token-shaped one, or null. */
    public static function pull(): ?string
    {
        $token = session()->pull(self::SESSION_KEY) ?? session()->pull(self::LEGACY_SESSION_KEY);

        return self::isToken($token) ? $token : null;
    }

    /**
     * Which of a signed-in person's schedules the event is made on: their default schedule, or the
     * only one they run, or the newest they own, or else the first they edit. Null when they run
     * none, and they make one first.
     */
    public static function scheduleFor(User $user): ?Role
    {
        $editable = $user->editor()->get()
            ->filter(fn (Role $role) => $role->hasRealOwner() && $user->planAllowsTeamAccess($role))
            ->values();

        if ($editable->isEmpty()) {
            return null;
        }

        return $editable->firstWhere('id', $user->default_role_id)
            ?? ($editable->count() === 1 ? $editable->first() : null)
            ?? $editable->where('pivot.level', 'owner')->sortByDesc('id')->first()
            ?? $editable->first();
    }

    /**
     * Fills a new event from a hand-off, by its kind, and hands back what the form shows beside
     * the event: the agenda's parts, the guide above the form (event/partials/handoff-guide), and
     * for a flyer the venue, the place and the picture.
     *
     * @return array{parts?: array, guide: array<string, mixed>, venue?: ?array, where?: ?string, flyer?: ?array}
     */
    public static function fillNewEvent(Event $event, array $handoff, Role $role, User $user): array
    {
        $filled = match ($handoff['kind']) {
            'flyer' => FlyerHandoff::fillNewEvent($event, $handoff, $role, $user),
            default => AgendaHandoff::fillNewEvent($event, $handoff, $role),
        };
        $filled['guide']['kind'] = $handoff['kind'];

        return $filled;
    }
}
