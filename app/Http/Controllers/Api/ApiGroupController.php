<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Services\Ai\Translator;
use App\Utils\UrlUtils;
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

    public function index(Request $request, $subdomain)
    {
        $role = $this->findSchedule($subdomain);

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

        $groups = $role->groups->map(function ($group) {
            return [
                'id' => UrlUtils::encodeId($group->id),
                'name' => $group->name,
                'slug' => $group->slug,
                'color' => $group->color,
            ];
        });

        return response()->json([
            'data' => $groups->values(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function store(Request $request, $subdomain)
    {
        $role = $this->findSchedule($subdomain);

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

        try {
            $request->validate([
                'name' => 'required|string|max:255',
                'color' => 'nullable|string|max:50',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $groupData = [
            'name' => $request->name,
            'color' => $request->color,
        ];

        // Auto-translate name into the schedule's target language when it differs from the authored language
        if ($role->language_code && $role->language_code !== $role->translation_language_code) {
            try {
                $translations = Translator::translateGroupNames([$request->name], $role->language_code, $role->translation_language_code, \App\Services\Translation\TranslationGlossary::relevant(\App\Services\Translation\TranslationGlossary::forRole($role), (string) $request->name));
                if (isset($translations[$request->name])) {
                    $groupData['name_en'] = $translations[$request->name];
                }
            } catch (\Exception $e) {
                \Log::error('Failed to translate group name via API: '.$e->getMessage());
            }
        }

        $groupData['slug'] = Group::cleanSlug($role->id, $request->name, $groupData['name_en'] ?? null);

        $group = $role->groups()->create($groupData);

        return response()->json([
            'data' => [
                'id' => UrlUtils::encodeId($group->id),
                'name' => $group->name,
                'slug' => $group->slug,
                'color' => $group->color,
            ],
        ], 201, [], JSON_PRETTY_PRINT);
    }

    public function update(Request $request, $subdomain, $group_id)
    {
        $role = $this->findSchedule($subdomain);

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

        $decodedId = UrlUtils::decodeId($group_id);
        $group = $role->groups()->find($decodedId);

        if (! $group) {
            return response()->json(['error' => 'Sub-schedule not found'], 404);
        }

        try {
            $request->validate([
                'name' => 'nullable|string|max:255',
                'color' => 'nullable|string|max:50',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        if ($request->has('name')) {
            $group->name = $request->name;

            // Auto-translate into the schedule's target language when it differs from the authored language
            if ($role->language_code && $role->language_code !== $role->translation_language_code) {
                try {
                    $translations = Translator::translateGroupNames([$request->name], $role->language_code, $role->translation_language_code, \App\Services\Translation\TranslationGlossary::relevant(\App\Services\Translation\TranslationGlossary::forRole($role), (string) $request->name));
                    if (isset($translations[$request->name])) {
                        $group->name_en = $translations[$request->name];
                    }
                } catch (\Exception $e) {
                    \Log::error('Failed to translate group name via API: '.$e->getMessage());
                }
            }

            $group->slug = Group::cleanSlug($role->id, $group->name, $group->name_en, null, $group->id);
        }

        if ($request->has('color')) {
            $group->color = $request->color;
        }

        $group->save();

        return response()->json([
            'data' => [
                'id' => UrlUtils::encodeId($group->id),
                'name' => $group->name,
                'slug' => $group->slug,
                'color' => $group->color,
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function destroy(Request $request, $subdomain, $group_id)
    {
        $role = $this->findSchedule($subdomain);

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

        $decodedId = UrlUtils::decodeId($group_id);
        $group = $role->groups()->find($decodedId);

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
