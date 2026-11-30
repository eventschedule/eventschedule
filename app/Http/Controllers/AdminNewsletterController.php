<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\SaveNewsletter;
use App\Actions\Newsletters\SaveNewsletterInput;
use App\Actions\Newsletters\CloneNewsletter;
use App\Actions\Newsletters\CloneNewsletterInput;
use App\Models\Newsletter;
use App\Models\NewsletterSegment;
use App\Models\NewsletterTemplate;
use App\Services\NewsletterService;
use App\Utils\NewsletterBuilderRoutes;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminNewsletterController extends Controller
{
    use Traits\SanitizesNewsletterContent;

    public function index()
    {
        $newsletters = Newsletter::admin()
            ->where('status', '!=', 'cancelled')
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('admin.newsletters.index', compact('newsletters'));
    }

    public function create(Request $request)
    {
        $segments = NewsletterSegment::whereNull('role_id')->get();
        foreach ($segments as $segment) {
            $segment->recipient_count = $segment->recipientCount();
        }

        $defaultBlocks = [
            [
                'id' => Str::uuid()->toString(),
                'type' => 'heading',
                'data' => ['text' => '', 'level' => 'h1', 'align' => 'center'],
            ],
            [
                'id' => Str::uuid()->toString(),
                'type' => 'text',
                'data' => ['content' => ''],
            ],
            [
                'id' => Str::uuid()->toString(),
                'type' => 'text',
                'data' => ['content' => ''],
            ],
        ];

        $lastNewsletter = Newsletter::admin()
            ->where('status', '!=', 'cancelled')
            ->orderBy('created_at', 'desc')
            ->first();

        $defaultTemplate = $lastNewsletter ? $lastNewsletter->template : 'modern';
        $defaultStyleSettings = $lastNewsletter
            ? Newsletter::movedToCurrentPreset($lastNewsletter->template, Newsletter::designSettings($lastNewsletter->style_settings))
            : Newsletter::templateDefaults('modern');
        $defaultSegmentIds = $lastNewsletter ? ($lastNewsletter->segment_ids ?? []) : [];

        // Load saved templates for the template picker
        $savedTemplates = NewsletterTemplate::whereNull('role_id')
            ->where('is_system', false)
            ->orderBy('name')
            ->get();

        // If a template_id is provided, use that template's design
        if ($request->has('template_id')) {
            $decoded = UrlUtils::decodeId($request->template_id);
            if ($decoded) {
                $fromTemplate = NewsletterTemplate::whereNull('role_id')
                    ->where('id', $decoded)
                    ->first();
                if ($fromTemplate) {
                    $defaultBlocks = ! empty($fromTemplate->blocks) ? $fromTemplate->blocks : $defaultBlocks;
                    $defaultTemplate = $fromTemplate->template ?? 'modern';
                    $defaultStyleSettings = Newsletter::designSettings($fromTemplate->style_settings) ?? $defaultStyleSettings;
                }
            }
        }

        return view('admin.newsletters.create', compact('segments', 'defaultBlocks', 'defaultTemplate', 'defaultStyleSettings', 'defaultSegmentIds', 'savedTemplates'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'blocks' => 'nullable|string',
            'template' => 'required|in:modern,classic,minimal,bold,compact',
            'style_settings' => 'nullable|array',
            'segment_ids' => 'nullable|array',
            'segment_ids.*' => 'integer',
        ]);

        $blocks = $this->parseBlocks($request, ['offer']);

        // A platform newsletter lists no events and has no review (SaveNewsletterInput says why).
        $newsletter = app(SaveNewsletter::class)->handle(new SaveNewsletterInput(
            newsletter: null,
            role: null,
            authorUserId: auth()->id(),
            subject: $validated['subject'],
            blocks: $blocks,
            template: $validated['template'],
            styleSettings: $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
            segmentIds: ! empty($validated['segment_ids']) ? array_map('intval', $validated['segment_ids']) : null,
            listsEvents: false,
            resetsApprovalOnChange: false,
        ));

        // The builder saves without leaving the page (NewsletterController::store()).
        if ($request->header('X-Save-Before-Action')) {
            return response()->json([
                'saved' => true,
                'hash' => UrlUtils::encodeId($newsletter->id),
                'routes' => NewsletterBuilderRoutes::for(null, $newsletter),
            ]);
        }

        return redirect()->route('admin.newsletters.edit', [
            'hash' => UrlUtils::encodeId($newsletter->id),
        ])->with('status', __('messages.newsletter_saved'));
    }

    public function edit(string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $segments = NewsletterSegment::whereNull('role_id')->get();
        foreach ($segments as $segment) {
            $segment->recipient_count = $segment->recipientCount();
        }

        return view('admin.newsletters.edit', compact('newsletter', 'segments'));
    }

    public function update(Request $request, string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if (in_array($newsletter->status, ['sending', 'sent'])) {
            if ($request->header('X-Save-Before-Action')) {
                return response()->json(['message' => __('messages.newsletter_already_sent')], 409);
            }

            return back()->with('error', __('messages.newsletter_already_sent'));
        }

        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'blocks' => 'nullable|string',
            'template' => 'required|in:modern,classic,minimal,bold,compact',
            'style_settings' => 'nullable|array',
            'segment_ids' => 'nullable|array',
            'segment_ids.*' => 'integer',
        ]);

        $blocks = $this->parseBlocks($request, ['offer']);

        app(SaveNewsletter::class)->handle(new SaveNewsletterInput(
            newsletter: $newsletter,
            role: null,
            authorUserId: auth()->id(),
            subject: $validated['subject'],
            blocks: $blocks,
            template: $validated['template'],
            styleSettings: $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
            segmentIds: ! empty($validated['segment_ids']) ? array_map('intval', $validated['segment_ids']) : null,
            listsEvents: false,
            resetsApprovalOnChange: false,
        ));

        if ($request->header('X-Save-Before-Action')) {
            return response()->json(['saved' => true]);
        }

        return back()->with('status', __('messages.newsletter_saved'));
    }

    public function delete(string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($newsletter->status === 'sending') {
            return back()->with('error', __('messages.newsletter_is_sending'));
        }

        $newsletter->update(['status' => 'cancelled']);

        return redirect()->route('admin.newsletters.index')
            ->with('status', __('messages.newsletter_deleted'));
    }

    public function cloneNewsletter(string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        // The copy is by whoever cloned it on this door (CloneNewsletterInput says why).
        $copy = app(CloneNewsletter::class)->handle(new CloneNewsletterInput($newsletter, authorUserId: auth()->id()));

        return redirect()->route('admin.newsletters.edit', [
            'hash' => UrlUtils::encodeId($copy->id),
        ])->with('status', __('messages.newsletter_cloned'));
    }

    public function previewDraft(Request $request, NewsletterService $service)
    {
        $blocks = $this->parseBlocks($request, ['offer']);

        $newsletter = new Newsletter([
            'role_id' => null,
            'type' => 'admin',
            'subject' => $request->input('subject', ''),
            'blocks' => $blocks,
            'template' => $request->input('template', 'modern'),
            'style_settings' => $this->sanitizeStyleSettings($request->input('style_settings')),
        ]);

        $html = $service->renderPreview($newsletter);

        return response()->json(['html' => $html]);
    }

    public function preview(Request $request, string $hash, NewsletterService $service)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($request->has('subject')) {
            $newsletter->subject = $request->input('subject');
            $newsletter->blocks = $this->parseBlocks($request, ['offer']);
            $newsletter->template = $request->input('template', 'modern');
            $newsletter->style_settings = $this->sanitizeStyleSettings($request->input('style_settings'));
        }

        $html = $service->renderPreview($newsletter);

        return response()->json(['html' => $html]);
    }

    public function stats(string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $recipients = $newsletter->recipients()
            ->where('status', '!=', 'test')
            ->orderBy('opened_at', 'desc')
            ->paginate(50);

        $topLinks = \App\Models\NewsletterClick::whereHas('recipient', function ($q) use ($newsletter) {
            $q->where('newsletter_id', $newsletter->id)->where('status', '!=', 'test');
        })
            ->selectRaw('url, COUNT(*) as click_count')
            ->groupBy('url')
            ->orderByDesc('click_count')
            ->limit(10)
            ->get();

        $openTimeline = $newsletter->recipients()
            ->where('status', '!=', 'test')
            ->whereNotNull('opened_at')
            ->selectRaw('DATE(opened_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $clickTimeline = \App\Models\NewsletterClick::whereHas('recipient', function ($q) use ($newsletter) {
            $q->where('newsletter_id', $newsletter->id)->where('status', '!=', 'test');
        })
            ->selectRaw('DATE(clicked_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return view('admin.newsletters.stats', compact(
            'newsletter',
            'recipients',
            'topLinks',
            'openTimeline',
            'clickTimeline'
        ));
    }

    public function uploadImage(Request $request)
    {
        return $this->handleNewsletterImageUpload($request);
    }
}
