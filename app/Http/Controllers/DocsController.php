<?php

namespace App\Http\Controllers;

use App\Services\Marketing\DocSearchIndex;
use App\Services\Schedules\ScheduleCustomFields;
use Illuminate\Support\Facades\Cache;

/**
 * The user guide's pages that need something worked out. The rest are Route::view lines in
 * routes/web/marketing.php.
 */
class DocsController extends Controller
{
    /**
     * The docs search index, served as JSON.
     *
     * 364 entries, ~97 KB raw. Inlining that into all 41 doc pages would add
     * ~18 KB gzipped to every one of them, so the search widget fetches this
     * on first focus instead and the browser caches it across the section.
     *
     * The payload is host-independent (rows carry the same URLs the index
     * always used), so it is safe to cache globally.
     */
    public function searchIndex()
    {
        $index = Cache::remember(
            // Keyed by which optional features are set up, so switching one on or off is
            // picked up at once rather than after a day (DocSearchIndex::entries() leaves them out).
            'docs.search-index.'.app()->getLocale().'.'.substr(md5(json_encode(DocSearchIndex::featuresOffered())), 0, 8),
            now()->addDay(),
            fn () => DocSearchIndex::withIcons()
        );

        return response()
            ->json($index)
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Creating Schedules documentation page
     */
    public function creatingSchedules()
    {
        return view('marketing.docs.creating-schedules', [
            'customFieldsData' => $this->customFieldsData(),
        ]);
    }

    /**
     * Event Graphics documentation page
     */
    public function eventGraphics()
    {
        return view('marketing.docs.event-graphics', [
            'customFieldsData' => $this->customFieldsData(),
        ]);
    }

    /** The reader's own custom fields, schedule by schedule, for the template variables they give. */
    private function customFieldsData(): array
    {
        $customFieldsData = [];

        if (auth()->check()) {
            $user = auth()->user();
            // Get roles where user is owner or admin
            $roles = $user->member()->get();

            foreach ($roles as $role) {
                if ($role->isPro()) {
                    $fields = (new ScheduleCustomFields($role))->getEventCustomFields();
                    if (! empty($fields)) {
                        $customFieldsData[] = [
                            'role_name' => $role->name,
                            'fields' => $fields,
                        ];
                    }
                }
            }
        }

        return $customFieldsData;
    }
}
