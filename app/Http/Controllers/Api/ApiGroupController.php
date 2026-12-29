<?php

namespace App\Http\Controllers\Api;

use App\Actions\Schedules\SaveSubSchedule;
use App\Actions\Schedules\SubScheduleInput;
use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\Role;
use App\Utils\UrlUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ApiGroupController extends Controller
{
    private function findSchedule($subdomain)
    {
        return auth()->user()->roles()
            ->where('subdomain', $subdomain)
            ->where('is_deleted', false)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();
    }

    /** The answer to somebody who may not work on this schedule through the API, or null. */
    private function refusal(?Role $role): ?JsonResponse
    {
        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        // On hosted a team belongs to the Enterprise plan, as on the web (User::isEditor()).
        if (! auth()->user()->planAllowsTeamAccess($role)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        return null;
    }

    /** @return array{id: string, name: string, slug: string, color: ?string} */
    private function row(Group $group): array
    {
        return [
            'id' => UrlUtils::encodeId($group->id),
            'name' => $group->name,
            'slug' => $group->slug,
            'color' => $group->color,
        ];
    }

    private function saved(Group $group, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->row($group)], $status, [], JSON_PRETTY_PRINT);
    }

    public function index(Request $request, $subdomain)
    {
        $role = $this->findSchedule($subdomain);

        if ($refusal = $this->refusal($role)) {
            return $refusal;
        }

        return response()->json([
            'data' => $role->groups->map(fn (Group $group) => $this->row($group))->values(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function store(Request $request, $subdomain, SaveSubSchedule $saveSubSchedule)
    {
        $role = $this->findSchedule($subdomain);

        if ($refusal = $this->refusal($role)) {
            return $refusal;
        }

        try {
            $request->validate([
                'name' => 'required|string|max:255',
                'color' => 'nullable|string|max:7',
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => 'Validation failed', 'errors' => $e->errors()], 422);
        }

        return $this->saved($saveSubSchedule->handle($role, new SubScheduleInput(
            name: $request->input('name'),
            color: $request->input('color'),
        )), 201);
    }

    public function update(Request $request, $subdomain, $group_id, SaveSubSchedule $saveSubSchedule)
    {
        $role = $this->findSchedule($subdomain);

        if ($refusal = $this->refusal($role)) {
            return $refusal;
        }

        $group = $role->groups()->find(UrlUtils::decodeId($group_id));

        if (! $group) {
            return response()->json(['error' => 'Sub-schedule not found'], 404);
        }

        try {
            $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'color' => 'nullable|string|max:7',
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => 'Validation failed', 'errors' => $e->errors()], 422);
        }

        return $this->saved($saveSubSchedule->handle($role, new SubScheduleInput(
            name: $request->input('name'),
            // Sent empty, the colour is taken off; not sent, it stays.
            color: $request->has('color') ? (string) $request->input('color') : null,
        ), $group));
    }

    public function destroy(Request $request, $subdomain, $group_id)
    {
        $role = $this->findSchedule($subdomain);

        if ($refusal = $this->refusal($role)) {
            return $refusal;
        }

        $group = $role->groups()->find(UrlUtils::decodeId($group_id));

        if (! $group) {
            return response()->json(['error' => 'Sub-schedule not found'], 404);
        }

        $group->delete();

        return response()->json([
            'data' => [
                'message' => 'Sub-schedule deleted successfully',
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }
}
