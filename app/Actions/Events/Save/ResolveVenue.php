<?php

namespace App\Actions\Events\Save;

use App\Models\Role;
use App\Models\User;
use App\Observers\RoleObserver;
use App\Services\Events\NewVenue;
use App\Services\Schedules\NameMatch;
use App\Utils\UrlUtils;

/**
 * The venue a save puts its event at: the one the form picked by id, the live venue a
 * normalized lookup finds for the posted details, or a new one made from them, with the claim
 * checkbox and the owner found by address honoured (a step of App\Actions\Events\SaveEvent).
 * Moved from SaveEvent, where the code read the request: it reads a VenueChoice now, which
 * answers the same questions for the venue fields.
 */
final class ResolveVenue
{
    public function __construct(private NewVenue $newVenue) {}

    /**
     * The venue the form picked by id, and whether it went away since the form was drawn.
     *
     * @return array{0: ?Role, 1: bool}
     */
    public function picked(VenueChoice $choice): array
    {
        $venue = null;

        $postedVenueIsGone = false;

        if ($choice->venue_id) {
            // An id that matches no schedule at all is a malformed request and still 404s.
            $venue = Role::findOrFail(UrlUtils::decodeId($choice->venue_id));

            // But a venue that merely went away since the form rendered is not: Event::roles()
            // has no is_deleted filter, so an edit form opened before the venue was merged or
            // deleted still posts its id, and 404-ing there would cost the user the whole save.
            // Drop it and let the posted venue_* fields resolve instead - after a merge the
            // normalized lookup below lands the event on the venue that survived.
            if ($venue->is_deleted) {
                $venue = null;
                $postedVenueIsGone = true;
            }
        }

        return [$venue, $postedVenueIsGone];
    }

    public function handle(VenueChoice $choice, $currentRole, ?Role $venue, $user, $followNewRoles, $captureTimezone, bool $postedVenueIsGone, bool $wantsClaim, bool $mayClaimExisting, ?User $claimant, bool $writesExisting = true): ?Role
    {
        if ($this->describesAVenue($choice)) {
            [$venue, $matchedExisting] = $this->lookupExisting($choice, $currentRole, $venue);

            if (! $venue && $postedVenueIsGone) {
                // The form posted a venue that has since been deleted, and nothing live matches
                // its details. Save the event without a venue rather than resurrecting the row
                // the user just got rid of - the venue_* fields here are a stale echo of it.
            } elseif (! $venue) {
                $venue = $this->makeVenue($choice, $currentRole, $user, $followNewRoles, $captureTimezone, $wantsClaim, $claimant);
            } elseif ($matchedExisting) {
                $this->followMatchedVenue($venue, $user, $followNewRoles, $mayClaimExisting, $claimant);
            } elseif (! $venue->user_id && $writesExisting) {
                $this->editUnownedVenue($choice, $venue, $mayClaimExisting, $claimant);
            }
        }

        return $venue;
    }

    /** Whether the save says anything of a venue beside its id. */
    private function describesAVenue(VenueChoice $choice): bool
    {
        return $choice->venue_name || $choice->venue_address1 || $choice->venue_address2 || $choice->venue_city || $choice->venue_state || $choice->venue_postal_code || $choice->venue_email || $choice->venue_phone || $choice->venue_website;
    }

    /**
     * Ask the map service now where the venue is that handle() is about to make, or to give another
     * address: the venue's saving hook then has its answer (RoleObserver::geocodeAhead()).
     */
    public function askAhead(VenueChoice $choice, $currentRole, ?Role $venue, bool $postedVenueIsGone, bool $writesExisting = true): void
    {
        if (! config('services.google.backend') || ! $this->describesAVenue($choice)) {
            return;
        }

        if ($venue) {
            if (! $venue->user_id && $writesExisting) {
                $venue = clone $venue;
                $this->applyDetails($choice, $venue);
                RoleObserver::geocodeAhead($venue);
            }
        } elseif (! $postedVenueIsGone && ! $this->lookupExisting($choice, $currentRole, null)[0]) {
            RoleObserver::geocodeAhead($this->newVenue->at($this->details($choice), $currentRole));
        }
    }

    /** @return array<string, ?string> */
    private function details(VenueChoice $choice): array
    {
        return [
            'name' => $choice->venue_name,
            'name_en' => $choice->venue_name_en,
            'email' => $choice->venue_email,
            'phone' => $choice->venue_phone,
            'address1' => $choice->venue_address1,
            'address2' => $choice->venue_address2,
            'city' => $choice->venue_city,
            'state' => $choice->venue_state,
            'postal_code' => $choice->venue_postal_code,
            'country_code' => $choice->venue_country_code,
            'language_code' => $choice->venue_language_code,
            'website' => $choice->venue_website,
        ];
    }

    /**
     * The live venue a normalized lookup of the posted name, city and country finds, when the form
     * picked none, and whether it was found that way.
     *
     * @return array{0: ?Role, 1: bool}
     */
    private function lookupExisting(VenueChoice $choice, $currentRole, ?Role $venue): array
    {
        // Safety-net dedup: if no venue was selected, try a normalized lookup
        // before creating a new record. Catches dups regardless of how the
        // request arrived (AI import, manual create, guest import).
        $matchedExisting = false;
        if (! $venue && $choice->venue_name && $choice->matchesExisting) {
            $normName = NameMatch::normalizeForMatch($choice->venue_name);
            $normCity = NameMatch::normalizeForMatch($choice->venue_city);
            $countryCode = $choice->venue_country_code
                ? strtolower($choice->venue_country_code)
                : ($currentRole && $currentRole->country_code ? strtolower($currentRole->country_code) : null);

            if ($normName !== '') {
                $venue = Role::where('type', 'venue')
                    ->where('is_deleted', false)
                    ->where('name_normalized', $normName)
                    ->when($normCity !== '', function ($q) use ($normCity) {
                        $q->where('city_normalized', $normCity);
                    })
                    ->when($countryCode, function ($q) use ($countryCode) {
                        $q->where('country_code', $countryCode);
                    })
                    ->withCount('events')
                    ->orderByRaw('CASE WHEN email IS NOT NULL THEN 0 ELSE 1 END')
                    ->orderBy('events_count', 'desc')
                    ->orderBy('id', 'asc')
                    ->first();

                if ($venue) {
                    $matchedExisting = true;
                }
            }
        }

        return [$venue, $matchedExisting];
    }

    /**
     * A new venue made from the posted details: claimed by the saver who ticked "I manage this
     * venue", else owned by the account its email or verified phone belongs to, and followed by
     * the saver when the door asks for it.
     */
    private function makeVenue(VenueChoice $choice, $currentRole, $user, $followNewRoles, $captureTimezone, bool $wantsClaim, ?User $claimant): Role
    {
        $venue = $this->newVenue->make($this->details($choice), $currentRole, $captureTimezone);

        // Authenticated user explicitly claimed ownership via the AI import checkbox.
        // Wins over the email/phone auto-match below.
        $matchingUser = $wantsClaim
            ? $this->claimVenueOwnership($venue, $claimant)
            : null;

        if (! $matchingUser) {
            if ($venue->email && $matchingUser = User::whereEmail($venue->email)->first()) {
                $venue->user_id = $matchingUser->id;
                $venue->email_verified_at = $matchingUser->email_verified_at;
                if ($venue->phone && $matchingUser->phone === $venue->phone) {
                    $venue->phone_verified_at = $matchingUser->phone_verified_at;
                }
                $venue->save();

                $matchingUser->roles()->attach($venue->id, ['level' => 'owner', 'created_at' => now()]);

                if (! $matchingUser->default_role_id) {
                    $matchingUser->default_role_id = $venue->id;
                    $matchingUser->save();
                }
            } elseif ($venue->phone && $matchingUser = User::where('phone', $venue->phone)->whereNotNull('phone_verified_at')->first()) {
                $venue->user_id = $matchingUser->id;
                $venue->phone_verified_at = $matchingUser->phone_verified_at;
                $venue->save();

                $matchingUser->roles()->attach($venue->id, ['level' => 'owner', 'created_at' => now()]);

                if (! $matchingUser->default_role_id) {
                    $matchingUser->default_role_id = $venue->id;
                    $matchingUser->save();
                }
            }
        }

        if ($followNewRoles && (! $matchingUser || $matchingUser->id != $user->id)) {
            $user->roles()->attach($venue->id, ['level' => 'follower', 'created_at' => now()]);
        }

        return $venue;
    }

    /**
     * A venue the lookup found: claimed where the door allows claiming one that exists, else
     * followed by the saver when the door asks for it.
     */
    private function followMatchedVenue(Role $venue, $user, $followNewRoles, bool $mayClaimExisting, ?User $claimant): void
    {
        // The claim checkbox has to be honoured here too: the user ticked "I manage
        // this venue" and the dedup happened to land them on an existing UNCLAIMED
        // row, which is exactly the venue they meant. Without this the tick was
        // silently dropped and they were left a mere follower, so every event they
        // imported sat pending on a venue they thought was theirs.
        $claimer = $mayClaimExisting
            ? $this->claimVenueOwnership($venue, $claimant)
            : null;

        // Venue was found via the normalized safety-net lookup (not via
        // a user-picked venue_id). Attach as follower so it appears in
        // the user's dropdown for future imports - skipped when they just
        // became its owner.
        if ($followNewRoles && (! $claimer || $claimer->id != $user->id)) {
            $alreadyFollows = $user->roles()->where('roles.id', $venue->id)->exists();
            if (! $alreadyFollows) {
                $user->roles()->attach($venue->id, ['level' => 'follower', 'created_at' => now()]);
            }
        }
    }

    private function applyDetails(VenueChoice $choice, Role $venue): void
    {
        // Venue was explicitly selected via venue_id and has no owner: persist the edits the
        // event edit form allows for unclaimed venues. The interactive form pre-loads each
        // field from the selected venue, so when it sets venue_details_editable (only while
        // the address fields are shown) a blank is an intentional clear -> has(). Programmatic
        // callers (API, the import preview, WhatsApp/curator AI imports) never set the flag and
        // may send partial/blank fields parsed from a source that merely matched this venue via
        // venue_id, so they keep filled() and a blank never wipes shared venue data. venue_name
        // (shared identity) and venue_country_code (the country selector cannot be cleared via
        // the UI) always stay on filled(). Unchanged values stay non-dirty (a true no-op, no
        // verification email) via Eloquent dirty checking.
        $clearBlanks = $choice->boolean('venue_details_editable');
        $shouldSet = fn ($field) => $clearBlanks ? $choice->has($field) : $choice->filled($field);

        if ($choice->filled('venue_name')) {
            $venue->name = $choice->venue_name;
        }
        if ($shouldSet('venue_email')) {
            $venue->email = $choice->venue_email;
        }
        if ($shouldSet('venue_phone')) {
            $venue->phone = $choice->venue_phone;
        }
        if ($shouldSet('venue_website')) {
            $venue->website = $choice->venue_website;
        }
        if ($shouldSet('venue_address1')) {
            $venue->address1 = $choice->venue_address1;
        }
        if ($shouldSet('venue_city')) {
            $venue->city = $choice->venue_city;
        }
        if ($shouldSet('venue_state')) {
            $venue->state = $choice->venue_state;
        }
        if ($shouldSet('venue_postal_code')) {
            $venue->postal_code = $choice->venue_postal_code;
        }
        if ($choice->filled('venue_country_code')) {
            $venue->country_code = strtolower($choice->venue_country_code);
        }
    }

    /**
     * A venue picked by id that nobody owns: the details the form may change are written to it,
     * then the claim checkbox is honoured.
     */
    private function editUnownedVenue(VenueChoice $choice, Role $venue, bool $mayClaimExisting, ?User $claimant): void
    {
        $this->applyDetails($choice, $venue);
        $venue->save();

        // Honour the claim checkbox here too - this branch is already gated on an
        // unclaimed venue. It must run AFTER the field edits above: the claim
        // overwrites the contact with the claimer's own verified values and saves
        // quietly, so a later write of the parsed venue_email would re-dirty email and
        // trip the Role::updating hook that nulls email_verified_at, undoing it.
        //
        // Reachable only because the import client resends venue_name/address/city for
        // a selected venue, which is what satisfies the outer gate above. A caller that
        // sent venue_id alone would never get here.
        if ($mayClaimExisting) {
            $this->claimVenueOwnership($venue, $claimant);
        }
    }

    /**
     * Honour the "I manage this venue" checkbox: make $authUser the owner of $venue.
     *
     * Returns the claiming user when the claim actually happened (null otherwise), so callers
     * can reuse it as the $matchingUser signal that suppresses the redundant follower attach.
     *
     * Only ever claims a venue nobody owns. A venue with a user_id belongs to someone and a
     * ticked checkbox must never take it from them, however the venue was resolved - created
     * here, matched by the normalized dedup, or picked from the dropdown.
     */
    private function claimVenueOwnership(Role $venue, ?User $authUser): ?User
    {
        // Gated on the authenticated user, not saveEvent()'s schedule-owner fallback, so a
        // crafted guest request cannot grant ownership.
        if (! $authUser || $venue->user_id) {
            return null;
        }

        // Overwrite the AI-parsed venue contact with the auth user's own verified contact so
        // isClaimed() returns true and the editability gate locks out unrelated followers.
        $venue->user_id = $authUser->id;

        if ($authUser->email) {
            $venue->email = $authUser->email;
            $venue->email_verified_at = $authUser->email_verified_at;
        }

        if ($authUser->phone) {
            $venue->phone = $authUser->phone;
            $venue->phone_verified_at = $authUser->phone_verified_at;
        }

        // Save quietly: the auth user's contact was copied verbatim (already lowercased /
        // normalized on the User), so bypass the Role::updating hook that would otherwise null
        // the just-copied email_verified_at / phone_verified_at and send a redundant
        // verification email because the email/phone became dirty - defeating the claim.
        $venue->saveQuietly();

        // syncWithoutDetaching, not attach: two of the three call sites can reach a venue this
        // user already follows, and role_user carries unique(user_id, role_id) - a bare
        // attach() would throw there. The upsert is also what promotes follower -> owner.
        $authUser->roles()->syncWithoutDetaching([
            $venue->id => ['level' => 'owner', 'created_at' => now()],
        ]);

        if (! $authUser->default_role_id) {
            $authUser->default_role_id = $venue->id;
            $authUser->save();
        }

        return $authUser;
    }
}
