<?php

namespace App\Actions\Events\Save;

use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Observers\RoleObserver;
use App\Services\Events\PerformerAdding;
use App\Services\Outbound\LinkPreview;
use App\Services\Schedules\NameMatch;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\Subdomains;
use App\Utils\ColorUtils;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\DB;

/**
 * The performers a save puts on its event: each posted row as an existing schedule (an
 * unclaimed one takes the posted details), a same-name schedule of the saver's reused for
 * "Someone new", or a new one, with its owner found by address and the saver following it (a
 * step of App\Actions\Events\SaveEvent). Moved from SaveEvent, where the code read the request:
 * it reads a ParticipantsChoice now, which answers the same questions for its keys.
 */
final class ResolveParticipants
{
    /**
     * The same-name schedules existingParticipantNamed() found marked "Not duplicates", for the
     * row it was last asked about, or null.
     *
     * @var array<int, int>|null
     */
    private ?array $keptApartIds = null;

    /**
     * Which schedule each row of the last saveEvent()'s `members` became, keyed as posted. Read
     * by EventController to link a booking picked in the participant picker (ParticipantBookings).
     *
     * @var array<string, int>
     */
    private array $memberKeyMap = [];

    /**
     * A schedule made for a name its owner marked "Not duplicates" joins that dismissal.
     *
     * A dismissal is a hash of the exact set of schedules, and the new one is connected to the
     * person like the rest, so without this the set is one larger, nobody dismissed it, the merge
     * page offers it again and the next save lands on whichever of them has the most events: a
     * schedule its owner said was somebody else.
     */
    private function keepApart(Role $role, User $user): void
    {
        if ($this->keptApartIds === null
            || ! DB::table('role_user')->where('user_id', $user->id)->where('role_id', $role->id)->exists()) {
            return;
        }

        DismissedVenueMergeSuggestion::firstOrCreate([
            'user_id' => $user->id,
            'role_id' => null,
            'venue_ids_hash' => DismissedVenueMergeSuggestion::hashForVenueIds(array_merge($this->keptApartIds, [$role->id])),
        ]);
    }

    /**
     * The participant schedule a "Someone new" row names, when the person saving already has one
     * by that name: any of their schedules (owner, admin or follower) of the same type, name and
     * country that they may edit, so their own placeholders and schedules they run, never
     * somebody else's real page they merely follow.
     *
     * Without it a curator posting a team's season through "Someone new" made a new placeholder
     * per game, each with its own address (childress-lady-cats2, 3, ...), and the Following list
     * and the event form's picker filled with copies. The venue side has had this safety net
     * since name_normalized was added; this is the same lookup on the same column.
     *
     * A row that carries an email, a phone or a video is left to make its own schedule, because
     * those are details of a particular person the existing one may not share, and an email sends
     * an invitation. The account-wide merge page (FindsDuplicateSchedules::sameNameGroups()) groups on the
     * same key, and a group the person marked "Not duplicates" there is two different people, so
     * nothing is reused for that name: the save makes a schedule of its own, as it always did.
     *
     * $user is the person who is SAVING, never the owner standing in for an anonymous guest:
     * a stranger's typed name must not land on the owner's own schedules (saveEvent() passes null
     * for a guest submission).
     *
     * @param  array<string, mixed>  $member
     */
    private function existingParticipantNamed(array $member, string $type, ?string $countryCode, ?User $user): ?Role
    {
        $this->keptApartIds = null;

        if (! $user || ! empty($member['email']) || ! empty($member['phone']) || ! empty($member['youtube_url'])) {
            return null;
        }

        $name = NameMatch::normalizeForMatch($member['name'] ?? null);

        if ($name === '') {
            return null;
        }

        $countryCode = $countryCode ? strtolower($countryCode) : null;

        // Deleted rows too, because the merge page's group (and so the hash a dismissal was
        // stored under) includes them. An empty country is the merge page's key for null as well.
        $sameName = Role::where('type', $type)
            ->where('name_normalized', $name)
            ->when(
                $countryCode,
                fn ($q) => $q->where('country_code', $countryCode),
                fn ($q) => $q->where(fn ($q) => $q->whereNull('country_code')->orWhere('country_code', ''))
            )
            ->whereIn('id', DB::table('role_user')->where('user_id', $user->id)->select('role_id'))
            ->withCount(['events' => fn ($q) => $q->select(DB::raw('count(distinct events.id)'))])
            ->orderBy('events_count', 'desc')
            ->orderBy('id')
            ->get();

        if ($sameName->count() > 1 && DismissedVenueMergeSuggestion::where('user_id', $user->id)
            ->whereNull('role_id')
            ->where('venue_ids_hash', DismissedVenueMergeSuggestion::hashForVenueIds($sameName->pluck('id')->all()))
            ->exists()) {
            // saveEvent() adds the schedule it makes to this dismissal (keepApart()).
            $this->keptApartIds = $sameName->pluck('id')->all();

            return null;
        }

        return $sameName
            ->where('is_deleted', false)
            ->first(fn (Role $role) => (new ScheduleAccess($role))->isEditableBy($user));
    }

    /**
     * Ask noembed and the map service now for what handle() will need of them: what a performer's
     * video is called, and where a placeholder is whose row the form's is about to be written to
     * (it may hold an address the map service has not been asked about, or could not find).
     */
    public function askAhead(ParticipantsChoice $choice, ?User $saver, bool $writesExisting = true): void
    {
        $rows = collect(is_iterable($choice->members) ? $choice->members : []);
        $isNew = fn ($id) => ! $id || str_starts_with((string) $id, 'new_');
        $asksPlaces = (bool) config('services.google.backend');

        $posted = $rows->reject(fn ($row, $id) => $isNew($id) || (! $asksPlaces && empty($row['youtube_url'])));
        $roles = $posted->isEmpty() ? collect() : Role::whereIn('id', $posted->keys()->map(fn ($id) => UrlUtils::decodeId($id)))->get()->keyBy('id');

        foreach ($rows as $id => $row) {
            $role = $isNew($id) ? null : $roles->get(UrlUtils::decodeId($id));
            if (! $isNew($id) && ! ($role && $writesExisting && $this->takesPostedDetails($role, $saver))) {
                continue;
            }
            if (! empty($row['youtube_url'])) {
                LinkPreview::askAhead($row['youtube_url']);
            }
            if ($role) {
                RoleObserver::geocodeAhead($role);
            }
        }
    }

    public function handle(ParticipantsChoice $choice, $currentRole, $user, bool $isGuestSubmission, $followNewRoles, $captureTimezone, ?Event $event = null, bool $writesExisting = true): array
    {
        $roles = [];
        $roleIds = [];
        $reusedMemberIds = [];
        $this->memberKeyMap = [];

        if ($choice->members) {
            foreach ($choice->members as $memberId => $member) {
                // A Duplicate lists the source's performer by its id, and a placeholder's row offers
                // Edit: renaming it there renamed the ONE schedule every copy shares, so the source
                // and each earlier copy credited the new act (2026-12, an owner who copies a show
                // week by week, then took the wrong names off by hand). A placeholder that is on
                // another event is renamed by becoming "Someone new" with the new name instead.
                if ($memberId && strpos((string) $memberId, 'new_') !== 0 && $this->renamesASharedPlaceholder((string) $memberId, (array) $member, $event, $currentRole)) {
                    $memberId = 'new_renamed_'.$memberId;
                }

                $isNewMember = ! $memberId || strpos($memberId, 'new_') === 0;
                $existingParticipant = $isNewMember
                    ? $this->existingParticipantNamed($member, $choice->role_type ?: 'talent', $choice->country_code ?: $currentRole?->country_code, $isGuestSubmission ? null : $user)
                    : null;

                if ($existingParticipant) {
                    $role = $existingParticipant;
                    // Counted as submitted by the later passes that keep what the form posted,
                    // which read only real ids off the request: an attached schedule typed in
                    // again as "Someone new" on an edit would otherwise be taken off the event.
                    $reusedMemberIds[] = $role->id;
                } elseif ($isNewMember) {
                    $role = new Role;
                    $role->name = $member['name'];
                    $role->email = isset($member['email']) && $member['email'] !== '' ? $member['email'] : null;
                    $role->phone = isset($member['phone']) && $member['phone'] !== '' ? $member['phone'] : null;
                    $role->subdomain = Subdomains::generateSubdomain($member['name'], shortest: false);
                    $role->type = $choice->role_type ? $choice->role_type : 'talent';
                    $role->timezone = $captureTimezone;
                    $role->language_code = $choice->language_code ? $choice->language_code : $currentRole->language_code;
                    $countryCode = $choice->country_code ? $choice->country_code : $currentRole->country_code;
                    $role->country_code = $countryCode ? strtolower($countryCode) : null;
                    $role->background_colors = ColorUtils::randomGradient();
                    $role->background_rotation = rand(0, 359);
                    $role->font_color = '#ffffff';

                    $links = [];
                    if (! empty($member['youtube_url'])) {
                        $urlInfo = LinkPreview::getUrlInfo($member['youtube_url']);
                        if ($urlInfo !== null) {
                            $links[] = $urlInfo;
                        }
                    }
                    if (count($links)) {
                        $role->youtube_links = json_encode($links);
                    }

                    $role->save();
                    $role->refresh();

                    // Never for an event sent in by a visitor, as in SubmitBookingRequest::placeOf(): the
                    // address is typed by a stranger, and the schedule would be in its person's account.
                    $matchingUser = null;
                    if ($role->email && $writesExisting) {
                        $matchingUser = User::whereEmail($role->email)->first();
                    }
                    if (! $matchingUser && $role->phone && $writesExisting) {
                        $matchingUser = User::where('phone', $role->phone)->whereNotNull('phone_verified_at')->first();
                    }

                    if ($matchingUser) {
                        $role->user_id = $matchingUser->id;
                        if ($role->email && $matchingUser->email === $role->email) {
                            $role->email_verified_at = $matchingUser->email_verified_at;
                        }
                        if ($role->phone && $matchingUser->phone === $role->phone) {
                            $role->phone_verified_at = $matchingUser->phone_verified_at;
                        }
                        $role->save();
                        $matchingUser->roles()->attach($role->id, ['level' => 'owner', 'created_at' => now()]);

                        if (! $matchingUser->default_role_id) {
                            $matchingUser->default_role_id = $role->id;
                            $matchingUser->save();
                        }
                    }

                    if ($followNewRoles && (! $matchingUser || $matchingUser->id != $user->id)) {
                        $user->roles()->attach($role->id, ['level' => 'follower', 'created_at' => now()]);
                    }

                    if (! $isGuestSubmission) {
                        $this->keepApart($role, $user);
                    }
                } else {
                    $roleId = UrlUtils::decodeId($memberId);
                    $role = Role::findOrFail($roleId);

                    // KNOWN WEAK, deliberately. $memberId is an arbitrary encoded role id off the
                    // request and nothing here ties the sender to the row, so the event form of any
                    // schedule can rewrite an unclaimed act's name, contact and video. An event
                    // sent in by a visitor cannot ($writesExisting is false, SaveEventInput).
                    //
                    // An isEditableBy() guard was tried and reverted, because the legitimate action
                    // and the attack are the same request. That pivot is attached to one user, once,
                    // at creation, while EventController::update() admits any editor of the EVENT's
                    // schedule - so the guard silently no-opped for teammates and for the
                    // /search-roles autocomplete, and worse, silently stopped the invitation: the
                    // dispatch below keys on the STORED roles.email, which the skipped write left
                    // null. Guarding here also closes nothing on the venue side, where
                    // claimVenueOwnership() already grants ownership with no proof at all.
                    //
                    // The real fix separates "a field organizers fill in" from "the credential that
                    // grants ownership", which needs the contact's provenance recorded. Until that
                    // decision is taken, unclaimed rows are weakly protected by design, for talent
                    // and venues alike. EventSaveMembersCharacterizationTest pins both halves.
                    //
                    // That is for an act nobody runs. One that somebody does run keeps what its
                    // own people wrote, whether or not its contact is verified.
                    if ($writesExisting && $this->takesPostedDetails($role, $isGuestSubmission ? null : $user)) {
                        $this->updatePlaceholder($role, (array) $member);
                    }
                }

                // Which schedule each posted row became, before the merge below folds two rows of
                // one name together: a booking picked in the participant picker (a `new_b...` key)
                // is linked to whatever its row became, a reused same-name schedule included.
                $this->memberKeyMap[(string) $memberId] = $role->id;

                // Two rows typed with one name in one save land on one schedule.
                if (in_array($role->id, $roleIds)) {
                    continue;
                }

                $roles[] = $role;
                $roleIds[] = $role->id;
            }
        }

        return [$roles, $roleIds, $reusedMemberIds];
    }

    /**
     * Whether the form's row may be written to a schedule it names: one that nobody runs, or one the
     * person saving runs whose contact is not verified yet. Not ! isClaimed() alone, which an owned
     * schedule answers too for as long as a changed address waits to be confirmed.
     */
    private function takesPostedDetails(Role $role, ?User $saver): bool
    {
        return ! $role->isClaimed()
            && (! $role->hasRealOwner() || ($saver && $saver->isEditor($role->subdomain)));
    }

    /** An unclaimed participant's row, as the form's row for it was posted (see the KNOWN WEAK note in handle()). */
    private function updatePlaceholder(Role $role, array $member): void
    {
        if (! empty($member['name'])) {
            $role->name = $member['name'];
        }

        if (! empty($member['email'])) {
            $role->email = $member['email'];
        }

        if (! empty($member['phone'])) {
            $role->phone = $member['phone'];
        }

        $links = $role->youtube_links ? json_decode($role->youtube_links, true) : [];

        if (! empty($member['youtube_url'])) {
            $urlInfo = LinkPreview::getUrlInfo($member['youtube_url']);
            if ($urlInfo !== null) {
                $links = [$urlInfo];
            }

            $role->youtube_links = json_encode($links);
        }

        $role->save();
    }

    /**
     * Whether $member renames a placeholder nobody runs that is also on an event other than $event.
     * Not a spelling fix: names that match as names do (NameMatch, which existingParticipantNamed()
     * uses) are renamed in place, or the reuse below would find the old row and drop the fix. And
     * not where the event's schedule has adding performers off (LimitPerformers ran first): there
     * a rename may change the row, never add a performer.
     */
    private function renamesASharedPlaceholder(string $memberId, array $member, ?Event $event, $currentRole): bool
    {
        $name = trim((string) ($member['name'] ?? ''));
        $role = $name !== '' ? Role::find(UrlUtils::decodeId($memberId)) : null;

        if (! $role || $role->isClaimed() || $role->hasRealOwner()
            || NameMatch::normalizeForMatch($role->name) === NameMatch::normalizeForMatch($name)
            || PerformerAdding::isOffForEvent($event, $currentRole)) {
            return false;
        }

        return DB::table('event_role')
            ->where('role_id', $role->id)
            ->when($event?->exists, fn ($query) => $query->where('event_id', '!=', $event->id))
            ->exists();
    }

    /** @return array<string, int> */
    public function memberKeyMap(): array
    {
        return $this->memberKeyMap;
    }
}
