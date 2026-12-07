<?php

namespace App\Services\VendorMaps;

use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use App\Utils\UrlUtils;
use Illuminate\Validation\ValidationException;

/**
 * What a vendor may reach from the link the organizer sent them, or from the one in the mail that
 * said yes: which map it is, which spot is theirs, which can still be asked for and for which days.
 */
class VendorSpots
{
    /** The map on this schedule whose vendor link is $token. Constant-time compare. */
    public static function mapFor(Role $role, $token): ?VendorMap
    {
        $map = VendorMap::where('role_id', $role->id)->first();

        if (! $map || ! $map->claim_token || ! is_string($token) || ! hash_equals((string) $map->claim_token, $token)) {
            return null;
        }

        $map->setRelation('role', $role);

        return $map;
    }

    /** @throws ValidationException */
    public static function spotOf(VendorMap $map, int $id): VendorMapSpot
    {
        $spot = $id > 0 ? VendorMapSpot::where('id', $id)->where('vendor_map_id', $map->id)->whereNull('retired_at')->first() : null;

        if (! $spot) {
            throw ValidationException::withMessages(['spot' => [__('messages.vm_claim_spot_gone')]]);
        }

        return $spot;
    }

    /**
     * A spot somebody else asked for, or whose season vendor has a page, is not offered: the first
     * waits for the organizer, the second is that vendor's (they sign in, never ask again).
     *
     * @throws ValidationException
     */
    public static function assertSpotOpen(VendorMap $map, VendorMapSpot $spot, ?User $user): void
    {
        $mine = $user ? self::vendorIdsOf($user) : [];

        $holder = VendorMapOccupant::where('spot_id', $spot->id)
            ->where('event_date', VendorMapOccupant::SEASON)
            ->where('kind', 'present')
            ->where('status', 'approved')
            ->first(['id', 'vendor_role_id', 'user_id']);

        if ($holder && $holder->vendor_role_id && ! in_array((int) $holder->vendor_role_id, $mine, true)) {
            throw ValidationException::withMessages(['spot' => [__('messages.vm_claim_spot_has_page')]]);
        }

        $waiting = VendorMapOccupant::where('spot_id', $spot->id)
            ->where('status', 'pending')
            ->get(['vendor_role_id', 'user_id'])
            ->reject(fn ($r) => ($user && (int) $r->user_id === (int) $user->id) || in_array((int) $r->vendor_role_id, $mine, true));

        if ($waiting->isNotEmpty()) {
            throw ValidationException::withMessages(['spot' => [__('messages.vm_claim_spot_waiting')]]);
        }
    }

    /** @return int[] the pages this person may ask for a spot as */
    public static function vendorIdsOf(User $user): array
    {
        return $user->talents()->pluck('roles.id')->map(fn ($id) => (int) $id)->all();
    }

    /** The approved season row that is one of this person's pages on this map. */
    public static function seasonFor(VendorMap $map, User $user): ?VendorMapOccupant
    {
        $ids = self::vendorIdsOf($user);

        if (! $ids) {
            return null;
        }

        return VendorMapOccupant::where('vendor_map_id', $map->id)
            ->whereIn('vendor_role_id', $ids)
            ->where('event_date', VendorMapOccupant::SEASON)
            ->where('kind', 'present')
            ->where('status', 'approved')
            ->with(['spot', 'vendor'])
            ->first();
    }

    /**
     * The vendor's home: open while the map is on and its event runs. Not tied to Pro: when a
     * plan lapses, vendors already confirmed keep their stall and "Not coming" (docs/FEATURES.md);
     * only new requests stop (takesClaims()).
     */
    public static function homeOpen(VendorMap $map): bool
    {
        return $map->enabled && $map->role && $map->eventTakesVendors();
    }

    /** @throws ValidationException a date that is not one of the market's coming days */
    public static function upcomingDate(VendorMap $map, $date): string
    {
        $offered = array_column(VendorMapOccupancy::nextDates($map, 12), 'date');

        if (! is_string($date) || ! in_array($date, $offered, true)) {
            throw ValidationException::withMessages(['date' => [__('messages.vm_claim_pick_date')]]);
        }

        return $date;
    }

    /** @return array{0: ?VendorMap, 1: ?VendorMapOccupant} */
    public static function awayTarget(Role $role, $occupant, $hash): array
    {
        $map = VendorMap::where('role_id', $role->id)->first();
        $map?->setRelation('role', $role);
        $id = UrlUtils::decodeId($occupant);

        if (! $map || ! $id || ! is_string($hash) || ! $map->enabled || ! $map->eventTakesVendors()) {
            return [$map, null];
        }

        $row = VendorMapOccupant::where('id', $id)->where('vendor_map_id', $map->id)->with(['spot', 'vendor'])->first();

        if (! $row || ! $row->isSeason() || $row->status !== 'approved' || $row->kind !== 'present'
            || ! $row->spot || $row->spot->retired_at || ! hash_equals($row->stateHash(), $hash)) {
            return [$map, null];
        }

        return [$map, $row];
    }
}
