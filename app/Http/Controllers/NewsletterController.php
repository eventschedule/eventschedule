<?php

namespace App\Http\Controllers;

use App\Models\Newsletter;
use App\Models\NewsletterClick;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\NewsletterTemplate;
use App\Models\NewsletterUnsubscribe;
use App\Services\NewsletterService;
use App\Utils\NewsletterBuilderRoutes;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Pagination\AbstractPaginator;

class NewsletterController extends Controller
{
    use Traits\ChecksNewsletterSends;
    use Traits\SanitizesNewsletterContent;
    use Traits\ScopesNewsletterToSchedule;

    /**
     * How far each newsletter that is going out has got: [id => ['done' => n, 'total' => n]], from
     * its recipients (a test send is not one of them). One query for a whole list.
     */
    protected function sendingProgress($newsletters): array
    {
        $ids = collect($newsletters)->filter(fn ($newsletter) => $newsletter->status === 'sending')->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        $progress = [];
        NewsletterRecipient::whereIn('newsletter_id', $ids)
            ->where('status', '!=', 'test')
            ->selectRaw('newsletter_id, COUNT(*) as total, SUM(status IN (\'sent\', \'failed\')) as done')
            ->groupBy('newsletter_id')
            ->get()
            ->each(function ($row) use (&$progress) {
                $progress[$row->newsletter_id] = ['done' => (int) $row->done, 'total' => (int) $row->total];
            });

        return $progress;
    }

    public function index(Request $request)
    {
        $this->authorizeAccess();
        $roles = $this->getRoles();

        $selectedRoleId = $request->role_id ? UrlUtils::decodeId($request->role_id) : null;

        // Validate selected role belongs to user
        if ($selectedRoleId && ! $roles->contains('id', $selectedRoleId)) {
            abort(403);
        }

        // Default to first role if none selected
        if (! $selectedRoleId && $roles->isNotEmpty()) {
            $selectedRoleId = $roles->first()->id;
        }

        $sortBy = $request->get('sort_by', 'created_at');
        $sortDir = strtolower($request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSortColumns = ['subject', 'status', 'sent_count', 'created_at', 'open_rate', 'click_rate'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'created_at';
        }

        $newsletters = collect();
        $role = null;
        if ($selectedRoleId) {
            $role = $roles->firstWhere('id', $selectedRoleId);
            $query = Newsletter::where('role_id', $selectedRoleId)
                ->where('type', 'schedule')
                ->where('status', '!=', 'cancelled')
                // A repeating newsletter is pinned above the list ($repeating below), so a year of
                // its own copies cannot push it to page 2.
                ->where(fn ($q) => $q->whereNull('repeat')->orWhere('status', '!=', 'scheduled'))
                // Variant B of a test is listed under its variant A, so the two read as one test.
                // Without a live variant A it keeps a row of its own.
                ->where(function ($q) {
                    $q->whereNull('ab_variant')
                        ->orWhere('ab_variant', '!=', 'B')
                        ->orWhereNotExists(function ($sub) {
                            $sub->selectRaw('1')
                                ->from('newsletters as variant_a')
                                ->whereColumn('variant_a.ab_test_id', 'newsletters.ab_test_id')
                                ->where('variant_a.ab_variant', 'A')
                                ->where('variant_a.status', '!=', 'cancelled');
                        });
                })
                ->with('abTest.newsletters');

            if ($sortBy === 'open_rate') {
                $query->orderByRaw('CASE WHEN sent_count > 0 THEN open_count / sent_count ELSE 0 END '.$sortDir);
            } elseif ($sortBy === 'click_rate') {
                $query->orderByRaw('CASE WHEN sent_count > 0 THEN click_count / sent_count ELSE 0 END '.$sortDir);
            } else {
                $query->orderBy($sortBy, $sortDir);
            }

            $newsletters = $query->paginate(20)->withQueryString();
        }

        // Each variant B shown under its A, and how far every send in progress has got.
        $variantsB = collect($newsletters instanceof AbstractPaginator ? $newsletters->items() : [])
            ->filter(fn ($newsletter) => $newsletter->ab_variant === 'A' && $newsletter->abTest)
            ->mapWithKeys(fn ($newsletter) => [$newsletter->id => $newsletter->abTest->newsletters
                ->first(fn ($variant) => $variant->ab_variant === 'B' && $variant->status !== 'cancelled')])
            ->filter();
        $listed = collect($newsletters instanceof AbstractPaginator ? $newsletters->items() : [])->merge($variantsB->values());
        $progress = $this->sendingProgress($listed);

        // The repeating newsletters, on the first page only, each with the copy it last sent.
        $repeating = collect();
        $lastCopies = collect();
        if ($role && (! $newsletters instanceof AbstractPaginator || $newsletters->currentPage() === 1)) {
            $repeating = Newsletter::where('role_id', $role->id)
                ->where('type', 'schedule')
                ->where('status', 'scheduled')
                ->whereNotNull('repeat')
                ->orderBy('scheduled_at')
                ->get()
                ->filter(fn (Newsletter $newsletter) => $newsletter->isRepeating())
                // repeatZone() reads the schedule, which is this one for every row.
                ->each(fn (Newsletter $newsletter) => $newsletter->setRelation('role', $role))
                ->values();

            if ($repeating->isNotEmpty()) {
                $lastCopies = Newsletter::whereIn('id', fn ($q) => $q->selectRaw('MAX(id)')
                    ->from('newsletters')
                    ->whereIn('repeat_parent_id', $repeating->pluck('id'))
                    ->whereIn('status', ['sending', 'sent'])
                    ->groupBy('repeat_parent_id'))
                    ->get()
                    ->keyBy('repeat_parent_id');
            }
        }

        // Which of the copies on this page still have a repeating newsletter to lead back to.
        $parentIds = $listed->pluck('repeat_parent_id')->filter()->unique()->values();
        $liveParents = $parentIds->isEmpty() ? collect() : Newsletter::whereIn('id', $parentIds)
            ->where('status', 'scheduled')
            ->whereNotNull('repeat')
            ->pluck('id')
            ->flip();

        return view('newsletter.index', compact('roles', 'role', 'selectedRoleId', 'newsletters', 'sortBy', 'sortDir', 'variantsB', 'progress', 'repeating', 'lastCopies', 'liveParents'));
    }

    public function create(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $segments = NewsletterSegment::where('role_id', $role->id)->get();
        foreach ($segments as $segment) {
            $segment->recipient_count = $segment->recipientCount();
        }
        $events = app(NewsletterService::class)->eventChoices($role);

        $defaultBlocks = Newsletter::defaultBlocks($role);

        $lastNewsletter = Newsletter::where('role_id', $role->id)
            ->where('status', '!=', 'cancelled')
            ->orderBy('created_at', 'desc')
            ->first();

        $defaultTemplate = $lastNewsletter ? $lastNewsletter->template : 'modern';
        $defaultStyleSettings = $lastNewsletter
            ? Newsletter::movedToCurrentPreset($lastNewsletter->template, Newsletter::designSettings($lastNewsletter->style_settings), $role)
            : Newsletter::defaultStyleSettingsForRole($role);
        $defaultSegmentIds = $lastNewsletter ? ($lastNewsletter->segment_ids ?? []) : [];

        // Load saved templates for the template picker
        $savedTemplates = NewsletterTemplate::where('role_id', $role->id)
            ->where('is_system', false)
            ->orderBy('name')
            ->get();
        // If a template_id is provided, use that template's design
        if ($request->has('template_id')) {
            $decoded = UrlUtils::decodeId($request->template_id);
            if ($decoded) {
                $fromTemplate = NewsletterTemplate::where('role_id', $role->id)
                    ->where('id', $decoded)
                    ->first();
                if ($fromTemplate) {
                    $defaultBlocks = ! empty($fromTemplate->blocks) ? $fromTemplate->blocks : $defaultBlocks;
                    $defaultTemplate = $fromTemplate->template ?? 'modern';
                    $defaultStyleSettings = Newsletter::designSettings($fromTemplate->style_settings) ?? $defaultStyleSettings;
                }
            }
        }

        return view('newsletter.create', compact('role', 'segments', 'events', 'defaultBlocks', 'defaultTemplate', 'defaultStyleSettings', 'defaultSegmentIds', 'savedTemplates'));
    }

    public function store(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'blocks' => 'nullable|string',
            'template' => 'required|in:modern,classic,minimal,bold,compact',
            'style_settings' => 'nullable|array',
            'segment_ids' => 'nullable|array',
            'segment_ids.*' => 'integer',
        ]);

        $blocks = $this->parseBlocks($request);
        $service = app(NewsletterService::class);

        $newsletter = Newsletter::create([
            'role_id' => $role->id,
            'user_id' => auth()->id(),
            'subject' => $validated['subject'],
            'blocks' => $blocks,
            'template' => $validated['template'],
            'style_settings' => $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
            'segment_ids' => ! empty($validated['segment_ids']) ? array_map('intval', $validated['segment_ids']) : null,
            'status' => 'draft',
            'type' => 'schedule',
        ]);

        // Derive event_ids from blocks for the send pipeline
        $newsletter->event_ids = $service->deriveEventIds($newsletter);
        $newsletter->save();

        // The builder saves without leaving the page, and carries on with the addresses of the
        // newsletter that now exists.
        if ($request->header('X-Save-Before-Action')) {
            return response()->json([
                'saved' => true,
                'hash' => UrlUtils::encodeId($newsletter->id),
                'routes' => NewsletterBuilderRoutes::for($role, $newsletter),
            ]);
        }

        return redirect()->route('newsletter.edit', [
            'hash' => UrlUtils::encodeId($newsletter->id),
            'role_id' => UrlUtils::encodeId($role->id),
        ])->with('status', __('messages.newsletter_saved'));
    }

    public function edit(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $segments = NewsletterSegment::where('role_id', $role->id)->get();
        foreach ($segments as $segment) {
            $segment->recipient_count = $segment->recipientCount();
        }
        $events = app(NewsletterService::class)->eventChoices($role);

        return view('newsletter.edit', compact('role', 'newsletter', 'segments', 'events'));
    }

    public function update(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if (in_array($newsletter->status, ['sending', 'sent'])) {
            if ($request->header('X-Save-Before-Action')) {
                return response()->json(['message' => __('messages.newsletter_already_sent')], 409);
            }

            return back()->with('error', __('messages.newsletter_already_sent'));
        }

        // Waiting for review: what the operator reads is what goes, so it is not changed under
        // them. Delete takes it out of the queue.
        if ($newsletter->status === 'review') {
            if ($request->header('X-Save-Before-Action')) {
                return response()->json(['message' => __('messages.newsletter_in_review_locked')], 409);
            }

            return back()->with('error', __('messages.newsletter_in_review_locked'));
        }

        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'blocks' => 'nullable|string',
            'template' => 'required|in:modern,classic,minimal,bold,compact',
            'style_settings' => 'nullable|array',
            'segment_ids' => 'nullable|array',
            'segment_ids.*' => 'integer',
        ]);

        $blocks = $this->parseBlocks($request);
        $service = app(NewsletterService::class);

        // What an operator approved: its words and who it goes to. Read before the save.
        $approvedAs = fn (Newsletter $n) => json_encode([
            (string) $n->subject,
            (string) (($n->style_settings ?? [])['previewText'] ?? ''),
            $n->blocks ?? [],
            array_values(array_map('intval', $n->segment_ids ?? [])),
        ]);
        $before = $newsletter->approved_at ? $approvedAs($newsletter) : null;

        $newsletter->update([
            'subject' => $validated['subject'],
            'blocks' => $blocks,
            'template' => $validated['template'],
            'style_settings' => $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
            'segment_ids' => ! empty($validated['segment_ids']) ? array_map('intval', $validated['segment_ids']) : null,
        ]);

        // An operator approved the newsletter they read: a change to what it says or who it goes
        // to is not that one. A save that changed neither (the design, a re-save) keeps it.
        if ($before !== null && $before !== $approvedAs($newsletter->fresh())) {
            $newsletter->approved_at = null;
        }

        // Derive event_ids from blocks
        $newsletter->event_ids = $service->deriveEventIds($newsletter);
        $newsletter->save();

        if ($request->header('X-Save-Before-Action')) {
            return response()->json(['saved' => true]);
        }

        // A repeating newsletter whose segments have grown past what the plan sends in a month
        // would skip every run: saved, and said so now rather than in a mail on the day.
        if ($newsletter->isRepeating()
            && ($tooBig = $this->repeatTooBig($role, $service->resolveRecipients($role, $newsletter->segment_ids ?? [])->count(), $newsletter->repeatEvery()))) {
            return back()->with('error', $tooBig);
        }

        return back()->with('status', __('messages.newsletter_saved'));
    }

    public function delete(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($newsletter->status === 'sending') {
            return back()->with('error', __('messages.newsletter_is_sending'));
        }

        $newsletter->update(['status' => 'cancelled']);

        return redirect()->route('newsletter.index', $this->roleIdParam($role))
            ->with('status', __('messages.newsletter_deleted'));
    }

    public function cloneNewsletter(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        // A clone is a new draft: it does not repeat, and is not a copy a repeat sent.
        $copy = $newsletter->replicate(['repeat', 'repeat_parent_id', 'events_as_of']);
        $copy->status = 'draft';
        $copy->scheduled_at = null;
        $copy->sent_at = null;
        $copy->sent_count = 0;
        $copy->open_count = 0;
        $copy->click_count = 0;
        $copy->ab_test_id = null;
        $copy->ab_variant = null;
        $copy->send_token = null;
        $copy->save();

        return redirect()->route('newsletter.edit', [
            'hash' => UrlUtils::encodeId($copy->id),
            'role_id' => UrlUtils::encodeId($role->id),
        ])->with('status', __('messages.newsletter_cloned'));
    }

    public function previewDraft(Request $request, NewsletterService $service)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $blocks = $this->parseBlocks($request);

        $newsletter = new Newsletter([
            'role_id' => $role->id,
            'subject' => $request->input('subject', ''),
            'blocks' => $blocks,
            'template' => $request->input('template', 'modern'),
            'style_settings' => $this->sanitizeStyleSettings($request->input('style_settings')),
        ]);
        $newsletter->setRelation('role', $role);

        $html = $service->renderPreview($newsletter);

        return response()->json(['html' => $html]);
    }

    public function preview(Request $request, string $hash, NewsletterService $service)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        // If form data was submitted, update the newsletter temporarily for preview
        if ($request->has('subject')) {
            $newsletter->subject = $request->input('subject');
            $newsletter->blocks = $this->parseBlocks($request);
            $newsletter->template = $request->input('template', 'modern');
            $newsletter->style_settings = $this->sanitizeStyleSettings($request->input('style_settings'));
        }

        $html = $service->renderPreview($newsletter);

        return response()->json(['html' => $html]);
    }

    public function stats(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $sortBy = $request->get('sort_by', 'opened_at');
        $sortDir = strtolower($request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSortColumns = ['name', 'email', 'status', 'opened_at', 'clicked_at'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'opened_at';
        }

        $recipients = $newsletter->recipients()
            ->where('status', '!=', 'test')
            ->orderBy($sortBy, $sortDir)
            ->paginate(50)
            ->withQueryString();

        // Top clicked links
        $topLinks = NewsletterClick::whereHas('recipient', function ($q) use ($newsletter) {
            $q->where('newsletter_id', $newsletter->id)->where('status', '!=', 'test');
        })
            ->selectRaw('url, COUNT(*) as click_count')
            ->groupBy('url')
            ->orderByDesc('click_count')
            ->limit(10)
            ->get();

        // Open timeline data (group by hour for first 48h, then by day)
        $openTimeline = $newsletter->recipients()
            ->where('status', '!=', 'test')
            ->whereNotNull('opened_at')
            ->selectRaw('DATE(opened_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Click timeline data
        $clickTimeline = NewsletterClick::whereHas('recipient', function ($q) use ($newsletter) {
            $q->where('newsletter_id', $newsletter->id)->where('status', '!=', 'test');
        })
            ->selectRaw('DATE(clicked_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // A/B test comparison
        $abTest = $newsletter->abTest;

        // How far a send has got, while it is going out, and who left the list from this one.
        $progress = $this->sendingProgress(collect([$newsletter]))[$newsletter->id] ?? null;
        $unsubscribeCount = NewsletterUnsubscribe::where('newsletter_id', $newsletter->id)->count();

        return view('newsletter.stats', compact(
            'role',
            'newsletter',
            'recipients',
            'topLinks',
            'openTimeline',
            'clickTimeline',
            'abTest',
            'sortBy',
            'sortDir',
            'progress',
            'unsubscribeCount'
        ));
    }

    public function getEvents(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        // The same list the builder is given, with the id as the app shows it.
        $events = array_map(fn (array $event) => [
            'id' => $event['id'],
            'hash' => UrlUtils::encodeId($event['id']),
            'name' => $event['name'],
            'date' => $event['date'],
        ], app(NewsletterService::class)->eventChoices($role));

        return response()->json($events);
    }

    public function uploadImage(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        if (! $role->isPro()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        return $this->handleNewsletterImageUpload($request);
    }
}
