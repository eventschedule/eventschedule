<?php

namespace App\View\VendorMaps;

use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;
use App\Services\Accounts\GuestAccountService;
use App\Services\VendorMaps\VendorMapClaims;
use App\Services\VendorMaps\VendorMapKinds;
use App\Services\VendorMaps\VendorMapOccupancy;
use App\Services\VendorMaps\VendorMapPresenter;
use App\Services\VendorMaps\VendorMapSchematic;
use App\Services\VendorMaps\VendorSpots;
use App\Utils\HoneypotUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;

/**
 * What the vendor's pages draw: the link an organizer sends (a Vue app, given all of it as props),
 * the vendor's home once a stall is theirs, and the "Not coming" page of the approval mail.
 */
final class VendorSpotPage
{
    /** The words the Vue app says, as `vm_claim_{key}` (placeholders such as :name are filled there). */
    private const STRINGS = [
        'see_map',
        'step_of', 'picked', 'few_words', 'few_words_hint', 'photo_optional', 'keep_title', 'keep_lead', 'keep_lead_plain', 'code_hint',
        'sent_lead', 'status_waiting', 'status_asked', 'status_confirms', 'status_on_map', 'link_back', 'copy', 'preview_page',
        'tap_your_spot', 'choose_another',
        'is_one_you', 'search', 'map', 'list', 'free', 'someone_asked', 'taken_short', 'search_empty',
        'spot_has_page', 'sign_in', 'back', 'is_this_you', 'not_me', 'yes_me', 'about_title', 'which_page',
        'new_page', 'categories_hint', 'sells_placeholder', 'photo_label', 'photo_change', 'photo_add',
        'photo_remove', 'uploading', 'photo_hint', 'phone_label', 'phone_hint', 'choose_dates', 'send',
        'continue', 'account_title', 'account_lead', 'in_app_title', 'in_app_body', 'open_chrome',
        'copy_link', 'copied', 'google', 'or', 'email_label', 'send_code', 'code_sent', 'code_label',
        'other_email', 'resend', 'terms_link', 'privacy_link', 'terms_line', 'stopped', 'sent_title',
        'waiting_title', 'sent_body', 'share', 'your_page', 'save_link', 'choose_another', 'name_required',
        'pick_category', 'pick_date', 'turnstile_wait', 'photo_heic', 'photo_failed', 'no_signal', 'failed',
        'expired', 'coming_after_all', 'not_coming_on', 'coming_dates', 'not_coming', 'change_details',
        'cancel', 'save', 'stop', 'stop_confirm', 'stop_yes', 'absent_done', 'saved',
    ];

    /**
     * Everything the Vue app is given. Never a phone, a user, or the name on a waiting request.
     *
     * $door is what only the request knows: `sent` (a request has just been made), `error` (why one
     * was not), `google` (that way in is open) and `turnstile` (the site key, or null).
     */
    public function props(Role $role, VendorMap $map, string $token, ?User $user, ?array $home, array $door): array
    {
        $kind = $map->kind();
        $sub = $role->subdomain;
        $mine = $user ? VendorSpots::vendorIdsOf($user) : [];

        $date = VendorMapOccupancy::currentDate($map);
        $payload = VendorMapPresenter::publicPayload($role, $map, $date);

        $pages = $user
            ? $user->talents()->get()->filter(fn ($r) => $r->hasRealOwner())->map(fn ($r) => [
                'id' => UrlUtils::encodeId($r->id),
                'name' => $r->translatedName(),
            ])->values()->all()
            : [];

        return [
            'map' => $payload,
            // The market as blocks of equal stalls: what a vendor taps to say where they stand.
            'schematic' => VendorMapSchematic::build($map, $payload),
            'kind' => $kind,
            'strings' => VendorMapKinds::stringsFor($kind),
            'categories' => VendorMapKinds::categoryLabels($kind),
            'spots' => $this->spots($map, $user, $mine),
            'dates' => VendorMapOccupancy::nextDates($map, 12),
            'multiDay' => $this->isMultiDay($map),
            'oneDay' => ! $map->event?->days_of_week && ! $this->isMultiDay($map),
            'marketName' => $role->translatedName(),
            'ownerFirstName' => VendorMapPresenter::ownerFirstName($role),
            'rtl' => is_rtl(),
            'signedIn' => (bool) $user,
            'userName' => $user?->name,
            'pages' => $pages,
            'home' => $home,
            'waiting' => $user && ! $home ? $this->waitingFor($map, $user, $door['sent']) : null,
            'error' => $door['error'],
            'google' => $door['google'],
            'turnstileSiteKey' => $door['turnstile'],
            'honeypotField' => HoneypotUtils::FIELD,
            't' => collect(self::STRINGS)->mapWithKeys(fn ($k) => [$k => __('messages.vm_claim_'.$k)])->all(),
            'storageKey' => 'vm-claim:'.substr(hash('sha256', $sub.'|'.$map->id), 0, 16),
            'terms' => config('app.hosted') ? [
                'terms' => policy_url('terms'),
                'privacy' => policy_url('privacy'),
            ] : null,
            'loginUrl' => app_url(route('login', [], false)),
            'publicUrl' => VendorMapPresenter::publicUrl($role),
            // The address a vendor comes back to: this same page, signed in.
            'linkBack' => VendorMapPresenter::claimUrl($role, $map),
            'codeMinutes' => GuestAccountService::CODE_MINUTES,
            // A big market on a phone: its areas first (AreaMap.vue).
            'areaMap' => [
                'allAreas' => __('messages.vm_public_all_areas'),
                'tapArea' => __('messages.vm_claim_tap_area'),
                'areaFree' => __('messages.vm_claim_area_free'),
                'zoomIn' => __('messages.venue_map_zoom_in'),
                'zoomOut' => __('messages.venue_map_zoom_out'),
                'map' => __('messages.vm_claim_map'),
                'results' => __('messages.vm_public_results'),
            ],
            'urls' => [
                'submit' => route('vendor_map.claim.submit', ['subdomain' => $sub, 'token' => $token], false),
                'photo' => route('vendor_map.claim.photo', ['subdomain' => $sub, 'token' => $token], false),
                'home' => route('vendor_map.claim.home', ['subdomain' => $sub, 'token' => $token], false),
            ],
        ];
    }

    /** Each stall: who holds it, what they sell, and whether it can still be asked for. */
    private function spots(VendorMap $map, ?User $user, array $mine): array
    {
        $season = VendorMapOccupant::where('vendor_map_id', $map->id)
            ->where('event_date', VendorMapOccupant::SEASON)
            ->where('kind', 'present')
            ->where('status', 'approved')
            ->with('vendor')
            ->get()
            ->keyBy('spot_id');

        $waitingSpots = VendorMapOccupant::where('vendor_map_id', $map->id)
            ->where('status', 'pending')
            ->get(['spot_id', 'user_id', 'vendor_role_id'])
            ->reject(fn ($r) => ($user && (int) $r->user_id === (int) $user->id) || in_array((int) $r->vendor_role_id, $mine, true))
            ->pluck('spot_id')
            ->unique()
            ->all();

        $areas = $map->areas->keyBy('id');

        return $map->spots()->get(['id', 'label', 'area_id'])->map(function ($spot) use ($season, $waitingSpots, $areas, $mine) {
            $row = $season->get($spot->id);
            $hidden = $row && $row->vendor_role_id && (! $row->vendor || $row->vendor->is_deleted);

            return [
                'id' => $spot->id,
                'label' => $spot->label,
                'area' => $spot->area_id ? ($areas[$spot->area_id]->name ?? null) : null,
                'name' => $row && ! $hidden ? $row->displayName() : null,
                // A vendor with a page holds it: they sign in, nobody asks for it again.
                'page' => (bool) ($row && $row->vendor_role_id),
                'mine' => (bool) ($row && $row->vendor_role_id && in_array((int) $row->vendor_role_id, $mine, true)),
                'sells' => $row && ! $row->vendor_role_id ? $row->sells : null,
                'categories' => $row && ! $row->vendor_role_id ? array_values((array) $row->categories) : [],
                'waiting' => in_array($spot->id, $waitingSpots, true),
            ];
        })->values()->all();
    }

    /** What the home view draws, or null when this person has no stall here for the season. */
    public function homeFor(VendorMap $map, User $user): ?array
    {
        $season = VendorSpots::seasonFor($map, $user);

        if (! $season || ! $season->spot || $season->spot->retired_at) {
            return null;
        }

        $kind = $map->kind();
        $dates = VendorMapOccupancy::nextDates($map, 4);
        $absent = VendorMapOccupant::where('vendor_map_id', $map->id)
            ->where('spot_id', $season->spot_id)
            ->where('vendor_role_id', $season->vendor_role_id)
            ->where('kind', 'absent')
            ->whereIn('event_date', array_column($dates, 'date') ?: ['-'])
            ->pluck('event_date')
            ->all();
        // Moved to another spot for a date: coming, whatever the move wrote on their own spot.
        $absent = array_diff($absent, VendorMapClaims::movedDates($map, $season, $absent));

        return [
            'spotId' => $season->spot_id,
            'spot' => VendorMapKinds::say($kind, 'spot', ['number' => $season->spot->label]),
            'label' => $season->spot->label,
            'name' => $season->displayName(),
            'pageUrl' => $season->vendor && ! $season->vendor->is_deleted ? $season->vendor->getGuestUrl() : null,
            'every' => $this->everyLine($map),
            'sells' => $season->sells,
            'categories' => array_values((array) $season->categories),
            'dates' => array_map(fn ($d) => $d + ['absent' => in_array($d['date'], $absent, true)], $dates),
            'share' => $this->shareFor($map, $season->spot_id, $season->spot->label),
        ];
    }

    /**
     * The request this person has waiting on this map, for the Done screen ("Sent to Dana") and
     * the link opened again later ("Waiting for Dana").
     */
    public function waitingFor(VendorMap $map, User $user, bool $justSent = false): ?array
    {
        $ids = VendorSpots::vendorIdsOf($user);

        $row = VendorMapOccupant::where('vendor_map_id', $map->id)
            ->where('status', 'pending')
            ->where(fn ($q) => $q->where('user_id', $user->id)->when($ids, fn ($q) => $q->orWhereIn('vendor_role_id', $ids)))
            ->with(['spot', 'vendor'])
            ->latest('id')
            ->first();

        if (! $row || ! $row->spot) {
            return null;
        }

        return [
            'justSent' => $justSent,
            'spotId' => $row->spot_id,
            'spot' => VendorMapKinds::say($map->kind(), 'spot', ['number' => $row->spot->label]),
            'pageUrl' => $row->vendor && ! $row->vendor->is_deleted ? $row->vendor->getGuestUrl() : null,
            'pageName' => $row->vendor ? $row->vendor->translatedName() : null,
            'share' => $this->shareFor($map, $row->spot_id, $row->spot->label),
        ];
    }

    private function shareFor(VendorMap $map, int $spotId, string $label): array
    {
        $role = $map->role;
        $day = $this->weekdayOf($map);
        $spot = VendorMapKinds::say($map->kind(), 'spot', ['number' => $label]);
        // The stall NUMBER, which the map page looks up first (and a person can read in the link).
        $url = VendorMapPresenter::publicUrl($role).'?s='.rawurlencode($label);

        return [
            'url' => $url,
            'text' => $day
                ? __('messages.vm_claim_share_text_day', ['day' => $day, 'name' => $role->translatedName(), 'spot' => $spot])
                : __('messages.vm_claim_share_text', ['name' => $role->translatedName(), 'spot' => $spot]),
        ];
    }

    /** "Every Friday at the market", or the kind's own "Every market day" for anything else. */
    private function everyLine(VendorMap $map): string
    {
        $day = $this->weekdayOf($map);

        return $day
            ? __('messages.vm_claim_every_day_at', ['day' => $day, 'name' => $map->role->translatedName()])
            : VendorMapKinds::say($map->kind(), 'every_date');
    }

    /** The weekday name when the market runs on exactly one day of the week, else null. */
    private function weekdayOf(VendorMap $map): ?string
    {
        $event = $map->event;
        $days = (string) ($event?->days_of_week ?? '');

        if (! $event || substr_count($days, '1') !== 1) {
            return null;
        }

        $next = VendorMapOccupancy::currentDate($map);

        return $next ? Carbon::parse($next)->translatedFormat('l') : null;
    }

    /** A one-off event over more than a day (an expo): "Every day of the expo", no weekday. */
    private function isMultiDay(VendorMap $map): bool
    {
        $event = $map->event;

        return $event && ! $event->days_of_week && (float) $event->duration > 24;
    }

    /** What the "Not coming" page of the approval mail draws. */
    public function awayData(Role $role, VendorMap $map, VendorMapOccupant $row, $occupant, $hash): array
    {
        $dates = VendorMapOccupancy::nextDates($map, 4);
        $absent = VendorMapOccupant::where('vendor_map_id', $map->id)
            ->where('spot_id', $row->spot_id)
            ->where('kind', 'absent')
            ->whereIn('event_date', array_column($dates, 'date') ?: ['-'])
            ->when($row->vendor_role_id, fn ($q) => $q->where('vendor_role_id', $row->vendor_role_id), fn ($q) => $q->whereNull('vendor_role_id'))
            ->pluck('event_date')
            ->all();
        $absent = array_diff($absent, VendorMapClaims::movedDates($map, $row, $absent));

        return [
            'role' => $role,
            'map' => $map,
            'row' => $row,
            'spotLabel' => VendorMapKinds::say($map->kind(), 'spot', ['number' => $row->spot->label]),
            'dates' => array_map(fn ($d) => $d + ['absent' => in_array($d['date'], $absent, true)], $dates),
            'ownerFirstName' => VendorMapPresenter::ownerFirstName($role),
            'action' => route('vendor_map.away.submit', ['subdomain' => $role->subdomain, 'occupant' => $occupant, 'hash' => $hash]),
        ];
    }
}
