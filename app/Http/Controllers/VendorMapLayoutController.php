<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\VendorMap;
use App\Models\VendorMapLayout;
use App\Services\VendorMaps\VendorMapLayouts;
use App\Services\VendorMaps\VendorMapPresenter;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Saved layouts of a vendor map (VendorMapLayouts), from the Vendor map tab: keep the drawing
 * under a name, use one, delete one. Editor-only and scoped to the schedule in the address, as
 * every other owner-side vendor map action (VendorMapController).
 */
class VendorMapLayoutController extends Controller
{
    public function store(Request $request, string $subdomain)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);

        abort_unless($map->spots()->exists(), 422);

        VendorMapLayouts::save($map, $data['name']);

        return response()->json(['ok' => true, 'props' => VendorMapPresenter::adminProps($role->fresh())]);
    }

    /** Redraw the map as the layout. With vendors on the map, only once the tab has said they come off it. */
    public function apply(Request $request, string $subdomain, string $layout)
    {
        [$role, $map] = $this->mapFor($subdomain);
        $row = $this->layoutFor($map, $layout);

        if (VendorMapLayouts::hasVendors($map) && ! $request->boolean('clear_vendors')) {
            throw ValidationException::withMessages(['clear_vendors' => __('messages.vm_use_layout_vendors')]);
        }

        VendorMapLayouts::apply($map, $row);

        return response()->json(['ok' => true, 'props' => VendorMapPresenter::adminProps($role->fresh())]);
    }

    public function destroy(string $subdomain, string $layout)
    {
        [$role, $map] = $this->mapFor($subdomain);

        $this->layoutFor($map, $layout)->delete(); // its picture goes with it (VendorMapLayout::booted)

        return response()->json(['ok' => true, 'props' => VendorMapPresenter::adminProps($role->fresh())]);
    }

    /**
     * As VendorMapController::mapFor(): an editor of a venue schedule that has a map.
     *
     * @return array{0: Role, 1: VendorMap}
     */
    private function mapFor(string $subdomain): array
    {
        $user = auth()->user();
        abort_unless($user && $user->isEditor($subdomain), 403);

        $role = Role::subdomain($subdomain)->where('is_deleted', false)->firstOrFail();
        abort_unless($role->isVenue(), 404);

        $map = VendorMap::where('role_id', $role->id)->first();
        abort_unless($map, 404);
        $map->setRelation('role', $role);

        return [$role, $map];
    }

    private function layoutFor(VendorMap $map, string $hash): VendorMapLayout
    {
        return VendorMapLayout::where('vendor_map_id', $map->id)->findOrFail(UrlUtils::decodeId($hash));
    }
}
