<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\CloneNewsletter;
use App\Actions\Newsletters\CloneNewsletterInput;
use App\Actions\Newsletters\SaveNewsletter;
use App\Actions\Newsletters\SaveNewsletterInput;
use App\Models\Newsletter;
use App\Services\Newsletters\NewsletterBuilderRoutes;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use App\View\Newsletters\BuilderPage;
use App\View\Newsletters\StatsPage;
use Illuminate\Http\Request;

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
        return view('admin.newsletters.create', (new BuilderPage)->forNewPlatform($request->has('template_id') ? $request->template_id : null));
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

        return view('admin.newsletters.edit', (new BuilderPage)->forOpenPlatform($newsletter));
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

        // The copy is by whoever cloned it (CloneNewsletterInput says why).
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

        return view('admin.newsletters.stats', (new StatsPage)->forPlatform($newsletter));
    }

    public function uploadImage(Request $request)
    {
        return $this->handleNewsletterImageUpload($request);
    }
}
