<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\EventRole;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Services\DemoService;
use App\Services\Schedules\SchedulePlan;
use App\Services\TranslationQueue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminUsageController extends Controller
{
    use AdminReportPeriods;

    /**
     * Display the admin usage page.
     */
    public function usage(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Get date range
        $range = $request->input('range', 'last_30_days');
        $dates = $this->getDateRange($range);
        $startDate = $dates['start'];
        $endDate = $dates['end'];

        $today = now()->toDateString();
        $daysInRange = max(1, $startDate->diffInDays($endDate));

        // Category prefixes for grouping
        $categories = [
            'email' => ['prefix' => 'email_', 'label' => 'Emails', 'limit_key' => 'email_daily_limit'],
            'gemini' => ['prefix' => 'gemini_', 'label' => 'AI / Gemini', 'limit_key' => 'ai_daily_limit'],
            'gcal' => ['prefix' => 'gcal_', 'label' => 'Google Calendar', 'limit_key' => 'gcal_daily_limit'],
            'stripe' => ['prefix' => 'stripe_', 'label' => 'Stripe', 'limit_key' => 'stripe_daily_limit'],
            'invoiceninja' => ['prefix' => 'invoiceninja_', 'label' => 'Invoice Ninja', 'limit_key' => 'invoice_ninja_daily_limit'],
            'caldav' => ['prefix' => 'caldav_', 'label' => 'CalDAV', 'limit_key' => 'caldav_daily_limit'],
            'youtube' => ['prefix' => 'youtube_', 'label' => 'YouTube', 'limit_key' => null],
        ];

        // Summary totals per category for selected period
        $allUsage = UsageDaily::inDateRange($startDate, $endDate)
            ->select('operation', DB::raw('SUM(`count`) as total'))
            ->groupBy('operation')
            ->pluck('total', 'operation')
            ->toArray();

        // Today's totals per operation
        $todayUsage = UsageDaily::where('date', $today)
            ->select('operation', DB::raw('SUM(`count`) as total'))
            ->groupBy('operation')
            ->pluck('total', 'operation')
            ->toArray();

        // Build category summaries
        $categorySummaries = [];
        foreach ($categories as $key => $cat) {
            $periodTotal = 0;
            $todayTotal = 0;
            foreach ($allUsage as $op => $total) {
                if (str_starts_with($op, $cat['prefix'])) {
                    $periodTotal += $total;
                }
            }
            foreach ($todayUsage as $op => $total) {
                if (str_starts_with($op, $cat['prefix'])) {
                    $todayTotal += $total;
                }
            }
            $categorySummaries[$key] = [
                'label' => $cat['label'],
                'period_total' => $periodTotal,
                'today_total' => $todayTotal,
                'daily_avg' => round($periodTotal / $daysInRange, 1),
                'limit' => $cat['limit_key'] ? config('usage.'.$cat['limit_key'], 0) : null,
            ];
        }

        // Operation breakdown table
        $operationBreakdown = [];
        $allOperations = array_unique(array_merge(array_keys($allUsage), array_keys($todayUsage)));
        sort($allOperations);
        foreach ($allOperations as $op) {
            $operationBreakdown[] = [
                'operation' => $op,
                'today' => $todayUsage[$op] ?? 0,
                'period_total' => $allUsage[$op] ?? 0,
                'daily_avg' => round(($allUsage[$op] ?? 0) / $daysInRange, 1),
            ];
        }

        // Top roles by usage
        $topRoles = UsageDaily::inDateRange($startDate, $endDate)
            ->where('role_id', '>', 0)
            ->whereNotIn('role_id', function ($q) {
                $q->select('id')->from('roles')
                    ->where('subdomain', DemoService::DEMO_ROLE_SUBDOMAIN)
                    ->orWhere('subdomain', 'like', 'demo-%');
            })
            ->select('role_id', DB::raw('SUM(`count`) as total'))
            ->groupBy('role_id')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        // Load role details and per-category breakdown
        $roleIds = $topRoles->pluck('role_id')->toArray();
        $roleMap = Role::whereIn('id', $roleIds)->pluck('subdomain', 'id')->toArray();

        $roleBreakdowns = [];
        if (! empty($roleIds)) {
            $roleUsageRows = UsageDaily::inDateRange($startDate, $endDate)
                ->whereIn('role_id', $roleIds)
                ->select('role_id', 'operation', DB::raw('SUM(`count`) as total'))
                ->groupBy('role_id', 'operation')
                ->get();

            foreach ($roleUsageRows as $row) {
                if (! isset($roleBreakdowns[$row->role_id])) {
                    $roleBreakdowns[$row->role_id] = [];
                }
                $roleBreakdowns[$row->role_id][$row->operation] = $row->total;
            }
        }

        $topRolesData = $topRoles->map(function ($row) use ($roleMap, $roleBreakdowns, $categories) {
            $breakdown = $roleBreakdowns[$row->role_id] ?? [];
            $catTotals = [];
            foreach ($categories as $key => $cat) {
                $catTotal = 0;
                foreach ($breakdown as $op => $total) {
                    if (str_starts_with($op, $cat['prefix'])) {
                        $catTotal += $total;
                    }
                }
                $catTotals[$key] = $catTotal;
            }

            return [
                'role_id' => $row->role_id,
                'subdomain' => $roleMap[$row->role_id] ?? 'unknown',
                'total' => $row->total,
                'categories' => $catTotals,
            ];
        });

        // Top newsletter senders using platform email (no custom SMTP)
        $topNewsletterSenders = UsageDaily::inDateRange($startDate, $endDate)
            ->where('operation', 'email_newsletter')
            ->where('role_id', '>', 0)
            ->select('role_id', DB::raw('SUM(`count`) as total'))
            ->groupBy('role_id')
            ->orderByDesc('total')
            ->limit(20)
            ->get();

        $nlRoleIds = $topNewsletterSenders->pluck('role_id')->toArray();
        $nlRoles = Role::with('subscriptions')->whereIn('id', $nlRoleIds)
            ->get(['id', 'subdomain', 'email_settings', 'plan_type', 'plan_expires', 'trial_ends_at'])
            ->keyBy('id');

        $topNewsletterData = $topNewsletterSenders->map(function ($row) use ($nlRoles) {
            $role = $nlRoles->get($row->role_id);

            return [
                'role_id' => $row->role_id,
                'subdomain' => $role?->subdomain ?? 'unknown',
                'total' => $row->total,
                'has_smtp' => $role?->hasEmailSettings() ?? false,
                'plan_tier' => ($role ? (new SchedulePlan($role))->actualPlanTier() : null) ?? 'free',
            ];
        });

        // Today's anomalies
        $anomalies = [];
        foreach ($categorySummaries as $key => $cat) {
            if ($cat['limit'] && $cat['today_total'] > $cat['limit']) {
                $anomalies[] = [
                    'category' => $cat['label'],
                    'today' => $cat['today_total'],
                    'limit' => $cat['limit'],
                ];
            }
        }

        // Stuck translation records
        $stuckThreshold = config('usage.stuck_translation_attempts', 3);

        $stuckRoles = Role::where('translation_attempts', '>=', $stuckThreshold)
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('name')->where('name', '!=', '')->whereNull('name_en');
                })
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('description')->where('description', '!=', '')->whereNull('description_en');
                    })
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('address1')->where('address1', '!=', '')->whereNull('address1_en');
                    })
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('city')->where('city', '!=', '')->whereNull('city_en');
                    })
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('state')->where('state', '!=', '')->whereNull('state_en');
                    })
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('request_terms')->where('request_terms', '!=', '')->whereNull('request_terms_en');
                    });
            })
            ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
            ->where('subdomain', 'not like', 'demo-%')
            ->orderByDesc('translation_attempts')
            ->limit(20)
            ->get(['id', 'name', 'subdomain', 'translation_attempts', 'last_translated_at', 'language_code', 'description', 'name_en', 'description_en', 'address1', 'address1_en', 'city', 'city_en', 'state', 'state_en', 'request_terms', 'request_terms_en']);

        $stuckEvents = Event::with('venue:id,language_code')
            ->where('translation_attempts', '>=', $stuckThreshold)
            ->where('is_private', false)
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('name')->where('name', '!=', '')->whereNull('name_en');
                })
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('description')->where('description', '!=', '')->whereNull('description_en');
                    });
            })
            ->whereDoesntHave('roles', fn ($q) => $q->where('subdomain', DemoService::DEMO_ROLE_SUBDOMAIN)->orWhere('subdomain', 'like', 'demo-%'))
            ->orderByDesc('translation_attempts')
            ->limit(20)
            ->get(['id', 'name', 'description', 'translation_attempts', 'last_translated_at', 'name_en', 'description_en']);

        $stuckEventParts = EventPart::with('event.venue:id,language_code')
            ->where('translation_attempts', '>=', $stuckThreshold)
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNotNull('name')->where('name', '!=', '')->whereNull('name_en');
                })
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('description')->where('description', '!=', '')->whereNull('description_en');
                    });
            })
            ->whereHas('event', fn ($q) => $q->where('is_private', false)->whereDoesntHave('roles', fn ($r) => $r->where('subdomain', DemoService::DEMO_ROLE_SUBDOMAIN)->orWhere('subdomain', 'like', 'demo-%')))
            ->orderByDesc('translation_attempts')
            ->limit(20)
            ->get(['id', 'name', 'description', 'event_id', 'translation_attempts', 'last_translated_at', 'name_en', 'description_en']);

        $stuckEventRoles = EventRole::with(['event:id,name,description', 'role:id,subdomain,language_code'])
            ->where('translation_attempts', '>=', $stuckThreshold)
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('name_translated')
                        ->whereHas('event', fn ($e) => $e->where('is_private', false)->whereNotNull('name')->where('name', '!=', ''));
                })
                    ->orWhere(function ($sub) {
                        $sub->whereNull('description_translated')
                            ->whereHas('event', fn ($e) => $e->where('is_private', false)->whereNotNull('description')->where('description', '!=', ''));
                    });
            })
            ->whereHas('role', fn ($q) => $q->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)->where('subdomain', 'not like', 'demo-%'))
            ->orderByDesc('translation_attempts')
            ->limit(20)
            ->get(['id', 'event_id', 'role_id', 'translation_attempts', 'last_translated_at', 'name_translated', 'description_translated']);

        // What the cron still has to get through. The stuck lists above only surface rows that
        // failed repeatedly; a row at zero attempts that the cron never reaches is invisible there,
        // and that is the shape of failure that leaves a schedule untranslated indefinitely.
        $translationBacklog = TranslationQueue::backlog();

        return view('admin.usage', compact(
            'categorySummaries',
            'operationBreakdown',
            'topRolesData',
            'topNewsletterData',
            'anomalies',
            'stuckRoles',
            'stuckEvents',
            'stuckEventParts',
            'stuckEventRoles',
            'stuckThreshold',
            'translationBacklog',
            'range',
            'categories'
        ));
    }

    /**
     * Retry translation for a stuck record by resetting translation_attempts to 0.
     */
    public function retryTranslation(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        $type = $request->input('type');
        $id = $request->input('id');

        $model = match ($type) {
            'role' => Role::find($id),
            'event' => Event::find($id),
            'event_part' => EventPart::find($id),
            'event_role' => EventRole::find($id),
            default => null,
        };

        if (! $model) {
            return response()->json(['error' => 'Record not found'], 404);
        }

        $model->translation_attempts = 0;
        $model->save();

        return response()->json(['success' => true]);
    }
}
