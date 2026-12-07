<?php

namespace App\Actions\VendorMaps;

use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;
use App\Services\Accounts\GuestAccountService;
use App\Services\VendorMaps\VendorMapClaims;
use App\Services\VendorMaps\VendorSpots;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * A vendor asks for a stall: their page (one they own or run, or a new one in the market's
 * language), then a waiting row on the spot. Everything the link allowed is asked again here,
 * because the request may have been held while a code was typed or Google answered.
 */
final class ClaimSpot
{
    /** @throws ValidationException what the vendor is told, by field */
    public function handle(ClaimSpotInput $input): VendorMapOccupant
    {
        $user = $input->user;
        $map = VendorMap::with('role')->find($input->mapId);

        if (! $map || ! $map->role || ! hash_equals((string) $map->claim_token, $input->token) || ! $map->takesClaims()) {
            throw ValidationException::withMessages(['spot' => [__('messages.vm_claim_link_closed')]]);
        }

        $role = $map->role;
        $spot = VendorSpots::spotOf($map, $input->spotId);
        VendorSpots::assertSpotOpen($map, $spot, $user);

        if (VendorSpots::seasonFor($map, $user)) {
            // Already at this market for the season: the link is their home, not a second stall.
            throw ValidationException::withMessages(['spot' => [__('messages.vm_claim_already_here')]]);
        }

        $vendor = $this->vendorPageFor($user, $role, $input->page, (string) ($input->details['name'] ?? ''));

        try {
            return VendorMapClaims::request($map, $spot, $vendor, $user, $input->details);
        } catch (QueryException $e) {
            report($e);
            throw ValidationException::withMessages(['spot' => [__('messages.vm_claim_failed')]]);
        }
    }

    /**
     * The page the request is made for. One the person owns or runs, never one they only follow
     * (`talents()` is owners and admins), never a deleted or unowned one; otherwise one of theirs
     * with the same name, otherwise a new page in the MARKET's language and timezone.
     *
     * @throws ValidationException
     */
    private function vendorPageFor(User $user, Role $market, ?string $page, string $name): Role
    {
        if ($page !== null && $page !== '' && $page !== 'new') {
            $id = UrlUtils::decodeId($page);
            $vendor = $id ? $user->talents()->where('roles.id', $id)->first() : null;

            if (! $vendor || $vendor->is_deleted || ! $vendor->hasRealOwner()) {
                throw ValidationException::withMessages(['page' => [__('messages.vm_claim_page_unavailable')]]);
            }

            return $vendor;
        }

        $name = trim($name);

        if ($page !== 'new') {
            $norm = fn ($s) => mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $s));
            $same = $user->talents()->get()->first(fn ($r) => $norm($r->name) !== '' && $norm($r->name) === $norm($name) && $r->hasRealOwner());
            if ($same) {
                return $same;
            }
        }

        if (config('app.hosted') && $user->owner()->count() >= 50) {
            throw ValidationException::withMessages(['page' => [__('messages.schedule_limit')]]);
        }

        return app(GuestAccountService::class)->createTalentSchedule(
            $user,
            $name !== '' ? $name : (string) $user->name,
            $market->timezone,
            $market->language_code
        );
    }
}
