<?php

namespace App\Http\Controllers;

use App\Actions\VendorMaps\CancelMarketDay;
use App\Actions\VendorMaps\MarketTimes;
use App\Actions\VendorMaps\ReopenMarketDay;
use App\Actions\VendorMaps\SaveVendorMapDesign;
use App\Actions\VendorMaps\SetUpVendorMap;
use App\Actions\VendorMaps\UpdateVendorMapSettings;
use App\Actions\VendorMaps\VendorMapPicture;
use App\Actions\VendorMaps\VendorMapSettingsInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\VendorMap;
use App\Models\VendorMapDraft;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use App\Services\VendorMaps\VendorMapAi;
use App\Services\VendorMaps\VendorMapClaims;
use App\Services\VendorMaps\VendorMapImages;
use App\Services\VendorMaps\VendorMapKinds;
use App\Services\VendorMaps\VendorMapLayouts;
use App\Services\VendorMaps\VendorMapOccupancy;
use App\Services\VendorMaps\VendorMapPng;
use App\Services\VendorMaps\VendorMapPresenter;
use App\Services\VendorMaps\VendorMapStructure;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The vendor map, as its schedule's editors see it: setting it up, the designer, the AI draft,
 * and the market day (who is coming, the claims waiting, a move, a cancelled day).
 *
 * Every action is editor-only and scoped to the schedule in the address (mapFor()). The vendor
 * link and the AI are Pro; drawing the map and adding vendors by hand are not.
 */
class VendorMapController extends Controller
{
    /** Create the map (and, from the market path, the market's weekly event). */
    public function setup(Request $request, string $subdomain, SetUpVendorMap $setUpVendorMap)
    {
        $role = $this->roleFor($subdomain);

        $data = $request->validate([
            'kind' => ['required', Rule::in(VendorMapKinds::KINDS)],
            'event_id' => ['nullable', 'string'],
            // "When is the market?" when there is no event to choose yet.
            'name' => ['nullable', 'string', 'max:200'],
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:0,6'],
            'starts' => ['nullable', 'date_format:H:i'],
            'ends' => ['nullable', 'date_format:H:i'],
            'first_date' => ['nullable', 'date_format:Y-m-d'],
            'last_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $setUpVendorMap->handle($role, $request->user(), $data['kind'],
            ! empty($data['event_id']) ? $this->ownEvent($role, $data['event_id']) : null,
            new MarketTimes(
                days: array_values(array_unique(array_map('intval', (array) ($data['days'] ?? [])))),
                name: $data['name'] ?? null,
                starts: $data['starts'] ?? null,
                ends: $data['ends'] ?? null,
                firstDate: $data['first_date'] ?? null,
                lastDate: $data['last_date'] ?? null,
            ));

        return $request->wantsJson()
            ? response()->json(['ok' => true, 'props' => VendorMapPresenter::adminProps($role->fresh())])
            : redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'vendor-map']);
    }

    /** The map's kind, its event, on or off. */
    public function settings(Request $request, string $subdomain, UpdateVendorMapSettings $updateVendorMapSettings)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $data = $request->validate([
            'kind' => ['sometimes', Rule::in(VendorMapKinds::KINDS)],
            'event_id' => ['sometimes', 'nullable', 'string'],
            'enabled' => ['sometimes', 'boolean'],
            // Moving the map to another event: the vendors of the last one come off it, when the
            // tab asked and the owner chose to start fresh (VendorMapLayouts).
            'clear_vendors' => ['sometimes', 'boolean'],
        ]);

        $updateVendorMapSettings->handle($map, new VendorMapSettingsInput(
            kind: $data['kind'] ?? null,
            enabled: isset($data['enabled']) ? (bool) $data['enabled'] : null,
            sendsEvent: array_key_exists('event_id', $data),
            event: ! empty($data['event_id']) ? $this->ownEvent($role, $data['event_id']) : null,
            clearVendors: ! empty($data['clear_vendors']),
        ));

        return response()->json(['ok' => true, 'props' => VendorMapPresenter::adminProps($role->fresh())]);
    }

    /** The designer, a wide page of its own. */
    public function design(string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        return view('role.vendor-map-designer', [
            'role' => $role,
            'subdomain' => $role->subdomain,
            'props' => VendorMapPresenter::designerProps($role, $map, request('draft')),
        ]);
    }

    public function structure(string $subdomain)
    {
        [, $map] = $this->mapFor($subdomain);

        return response()->json(VendorMapStructure::toArray($map));
    }

    public function saveStructure(Request $request, string $subdomain, SaveVendorMapDesign $saveVendorMapDesign)
    {
        [, $map] = $this->mapFor($subdomain);

        $result = $saveVendorMapDesign->handle($map, $request->all(), new VendorMapPicture(
            fromDraft: $request->filled('background_from_draft') ? (string) $request->input('background_from_draft') : null,
            clear: $request->boolean('clear_background'),
            public: $request->has('background_public') ? $request->boolean('background_public') : null,
        ));

        return response()->json(['ok' => true] + $result + ['structure' => VendorMapStructure::toArray($map->fresh())]);
    }

    /** One date of the market: who is on which spot, and the claims waiting. */
    public function day(Request $request, string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $date = (string) $request->query('date', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = VendorMapOccupancy::currentDate($map) ?? now()->toDateString();
        }

        return response()->json(VendorMapPresenter::dayForEditors($map, $date));
    }

    public function uploadPhotos(Request $request, string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        if (! VendorMapAi::available($map)) {
            abort(403);
        }

        $request->validate(['photos' => ['required', 'array', 'max:'.(VendorMapAi::MAX_PHOTOS + 1)], 'photos.*' => ['file', 'max:8192'], 'draft' => ['nullable', 'string'],
            'area' => ['nullable', 'integer', 'min:0', 'max:'.(VendorMapAi::MAX_PHOTO_AREAS - 1)], 'area_name' => ['nullable', 'string', 'max:80']]);

        // The photos come a few at a time; a later batch names the draft the first one made,
        // which must be this map's and not yet read.
        $append = null;
        if ($request->filled('draft')) {
            $append = $this->draftFor($map, (string) $request->input('draft'));
            if (($append->status ?? 'uploaded') !== 'uploaded') {
                abort(409);
            }
        }

        $draft = VendorMapAi::upload($map, $request->user(), (array) $request->file('photos'), $append,
            $request->filled('area') ? (int) $request->input('area') : null, $request->input('area_name'));

        return response()->json(['draft' => UrlUtils::encodeId($draft->id), 'images' => $this->draftImageUrls($role, $draft)]);
    }

    public function parseDraft(Request $request, string $subdomain, string $draft)
    {
        [$role, $map] = $this->mapFor($subdomain);
        $draft = $this->draftFor($map, $draft);

        if (! VendorMapAi::available($map)) {
            abort(403);
        }

        // A parse can take a minute; Cloudflare's limit is 100 seconds.
        @set_time_limit(120);

        $result = VendorMapAi::parse($draft, $request->input('notes'));

        if (! $result) {
            return response()->json(['ok' => false, 'message' => __('messages.vm_ai_failed')], 422);
        }

        // Photographed area by area: one area is read per request, and the page asks again.
        if (! empty($result['pending'])) {
            return response()->json(['ok' => true, 'pending' => true, 'busy' => ! empty($result['busy']), 'done' => $result['done'], 'total' => $result['total'], 'next' => $result['next']]);
        }

        return response()->json(['ok' => true, 'result' => $result]);
    }

    /** The newest draft from the last day, so a tab closed during the wait comes back to it. */
    public function latestDraft(string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $draft = $map->drafts()->where('created_at', '>=', now()->subDay())->latest('id')->first();

        if (! $draft) {
            return response()->json(['draft' => null]);
        }

        return response()->json([
            'draft' => UrlUtils::encodeId($draft->id),
            'status' => $draft->status,
            'result' => $draft->result,
            'images' => $this->draftImageUrls($role, $draft),
        ]);
    }

    /** A private picture, to this schedule's editors only. */
    public function privateImage(string $subdomain, string $kind, string $id, ?int $index = null)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $path = match ($kind) {
            'draft' => ($this->draftFor($map, $id)->images[$index ?? 0] ?? null),
            'background' => $map->background_path,
            'claim' => VendorMapOccupant::where('vendor_map_id', $map->id)->findOrFail(UrlUtils::decodeId($id))->photo_path,
            default => abort(404),
        };

        $bytes = VendorMapImages::readPrivate($path);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => VendorMapImages::mimeFor($path),
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * approve | decline | undo | absent | present | remove, on one row.
     *
     * @param  'approve'|'decline'|'undo'|'absent'|'present'|'remove'  $action  the route's where() allows no other
     */
    public function decide(Request $request, string $subdomain, string $occupant, string $action)
    {
        [$role, $map] = $this->mapFor($subdomain);
        $row = VendorMapOccupant::where('vendor_map_id', $map->id)->findOrFail(UrlUtils::decodeId($occupant));

        match ($action) {
            'approve' => VendorMapClaims::approve($row),
            'decline' => VendorMapClaims::decline($row, $request->input('note')),
            'undo' => VendorMapClaims::undo($row) ?: throw ValidationException::withMessages(['undo' => __('messages.vm_cannot_undo')]),
            'absent' => VendorMapClaims::markAbsent($map, $row, [(string) $request->input('date')], $request->user()),
            'present' => VendorMapClaims::clearAbsent($map, $row, (string) $request->input('date')),
            'remove' => $this->removeOccupant($row),
        };

        return response()->json(['ok' => true] + VendorMapPresenter::dayForEditors($map->fresh(), $this->dateFrom($request, $map)));
    }

    /** "Approve all without conflicts": every waiting claim on a spot nobody else wants. */
    public function approveAll(Request $request, string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $ids = [];
        foreach (VendorMapPresenter::conflictFreeClaims($map) as $claim) {
            try {
                VendorMapClaims::approve($claim);
                $ids[] = UrlUtils::encodeId($claim->id);
            } catch (ValidationException) {
                // Taken meanwhile: it stays waiting, to be answered by hand.
            }
        }

        return response()->json(['ok' => true, 'approved' => $ids] + VendorMapPresenter::dayForEditors($map->fresh(), $this->dateFrom($request, $map)));
    }

    public function move(Request $request, string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $data = $request->validate([
            'occupant' => ['required', 'string'],
            'spot' => ['required', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $row = VendorMapOccupant::where('vendor_map_id', $map->id)->findOrFail(UrlUtils::decodeId($data['occupant']));
        $to = VendorMapSpot::where('vendor_map_id', $map->id)->whereNull('retired_at')->findOrFail($data['spot']);

        VendorMapClaims::move($map, $row, $to, $data['date'] ?? null);

        return response()->json(['ok' => true] + VendorMapPresenter::dayForEditors($map->fresh(), $this->dateFrom($request, $map)));
    }

    public function addForDay(Request $request, string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $data = $request->validate([
            'spot' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:40'],
        ]);

        $spot = VendorMapSpot::where('vendor_map_id', $map->id)->whereNull('retired_at')->findOrFail($data['spot']);
        VendorMapClaims::addForDay($map, $spot, $data['date'], $data['name'], $data['category'] ?? null);

        return response()->json(['ok' => true] + VendorMapPresenter::dayForEditors($map->fresh(), $data['date']));
    }

    /** "Cancel this market day": the date leaves the season (an excluded date). */
    public function cancelDay(Request $request, string $subdomain, CancelMarketDay $cancelMarketDay)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', Rule::in(['weather', 'holiday', 'other'])],
        ]);

        $event = $map->event;
        abort_unless($event && $request->user()->runsEvent($event), 403);

        if (! $cancelMarketDay->handle($map, $data['date'], $data['reason'] ?? 'other')) {
            throw ValidationException::withMessages(['date' => __('messages.vm_not_open_that_day')]);
        }

        return response()->json(['ok' => true] + VendorMapPresenter::dayForEditors($map->fresh(), $data['date']));
    }

    /** A day called off by mistake, or the rain stopped: the market is on that day again. */
    public function reopenDay(Request $request, string $subdomain, ReopenMarketDay $reopenMarketDay)
    {
        [$role, $map] = $this->mapFor($subdomain);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        $event = $map->event;
        abort_unless($event && $request->user()->runsEvent($event), 403);

        $reopenMarketDay->handle($map, $data['date']);

        return response()->json(['ok' => true] + VendorMapPresenter::dayForEditors($map->fresh(), $data['date']));
    }

    /** The vendor link: made, rotated, opened or closed. */
    public function link(Request $request, string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        if (! $role->isPro()) {
            abort(403);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['make', 'rotate', 'open', 'close'])],
        ]);

        match ($data['action']) { // @phpstan-ignore match.unhandled (validated to these four just above)
            'make' => $map->ensureClaimToken(),
            'rotate' => $map->rotateClaimToken(),
            'open' => $map->forceFill(['claims_open' => true])->save(),
            'close' => $map->forceFill(['claims_open' => false])->save(),
        };

        return response()->json(['ok' => true, 'props' => VendorMapPresenter::adminProps($role->fresh())]);
    }

    /** The printable entrance sign. */
    public function sign(string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        return view('vendor-map.sign', VendorMapPresenter::signData($role, $map));
    }

    /** The entrance sign as a 300 dpi PNG, for the print shop. */
    public function signImage(string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        // Without GD or FreeType (some selfhost PHPs) there is no PNG, and the sign page does not
        // offer one; the printable page itself needs neither.
        $printable = redirect()->route('vendor_map.sign', ['subdomain' => $role->subdomain]);
        if (! VendorMapPng::available()) {
            return $printable;
        }

        try {
            $png = VendorMapPng::sign($role, $map);
        } catch (\Throwable $e) {
            report($e);

            return $printable;
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="'.($role->subdomain ?: 'map').'-sign.png"',
        ]);
    }

    /** @return array{0: Role, 1: VendorMap} */
    private function mapFor(string $subdomain): array
    {
        $role = $this->roleFor($subdomain);
        $map = VendorMap::where('role_id', $role->id)->first();
        abort_unless($map !== null, 404);
        $map->setRelation('role', $role);

        return [$role, $map];
    }

    private function roleFor(string $subdomain): Role
    {
        $user = auth()->user();
        abort_unless($user && $user->isEditor($subdomain), 403);

        $role = Role::subdomain($subdomain)->where('is_deleted', false)->firstOrFail();
        abort_unless($role->isVenue(), 404);

        return $role;
    }

    /** An event the schedule itself runs, never one it merely lists. */
    private function ownEvent(Role $role, string $hash): Event
    {
        $event = $role->ownEvents()->where('events.id', UrlUtils::decodeId($hash))->first();

        if (! $event || ! auth()->user()->runsEvent($event)) {
            throw ValidationException::withMessages(['event_id' => __('messages.vm_event_not_yours')]);
        }

        return $event;
    }

    private function draftFor(VendorMap $map, string $hash): VendorMapDraft
    {
        return VendorMapDraft::where('vendor_map_id', $map->id)->findOrFail(UrlUtils::decodeId($hash));
    }

    private function draftImageUrls(Role $role, VendorMapDraft $draft): array
    {
        $out = [];
        foreach ((array) $draft->images as $i => $path) {
            $out[] = [
                'url' => route_path('vendor_map.private_image', ['subdomain' => $role->subdomain, 'kind' => 'draft', 'id' => UrlUtils::encodeId($draft->id), 'index' => $i]),
                'pdf' => str_ends_with($path, '.pdf'),
            ];
        }

        return $out;
    }

    private function removeOccupant(VendorMapOccupant $row): void
    {
        $row->delete(); // its photos go with it (VendorMapOccupant::booted)
    }

    private function dateFrom(Request $request, VendorMap $map): string
    {
        $date = (string) $request->input('view_date', $request->input('date', ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : (VendorMapOccupancy::currentDate($map) ?? now()->toDateString());
    }
}
