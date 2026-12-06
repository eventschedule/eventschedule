<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\SaveNewsletterAsTemplate;
use App\Actions\Newsletters\SaveNewsletterAsTemplateInput;
use App\Models\Newsletter;
use App\Models\NewsletterTemplate;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The platform's saved newsletter templates, and saving a newsletter as one.
 *
 * Moved verbatim out of AdminNewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class AdminNewsletterTemplateController extends Controller
{
    use Traits\SanitizesNewsletterContent;

    public function templates()
    {
        $userTemplates = NewsletterTemplate::whereNull('role_id')
            ->where('is_system', false)
            ->orderBy('name')
            ->get();

        return view('admin.newsletters.templates', compact('userTemplates'));
    }

    public function createTemplate()
    {
        $defaultBlocks = [
            ['id' => Str::uuid()->toString(), 'type' => 'heading', 'data' => ['text' => '', 'level' => 'h1', 'align' => 'center']],
            ['id' => Str::uuid()->toString(), 'type' => 'text', 'data' => ['content' => '']],
            ['id' => Str::uuid()->toString(), 'type' => 'text', 'data' => ['content' => '']],
        ];

        $segments = collect();

        return view('admin.newsletters.template-edit', [
            'newsletterTemplate' => null,
            'defaultBlocks' => $defaultBlocks,
            'segments' => $segments,
        ]);
    }

    public function storeTemplate(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'blocks' => 'nullable|string',
            'template' => 'required|in:modern,classic,minimal,bold,compact',
            'style_settings' => 'nullable|array',
        ]);

        $blocks = $this->parseBlocks($request, ['offer']);

        NewsletterTemplate::create([
            'role_id' => null,
            'user_id' => auth()->id(),
            'name' => $validated['name'],
            'blocks' => $blocks,
            'template' => $validated['template'],
            'style_settings' => $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
        ]);

        return redirect()->route('admin.newsletters.templates')
            ->with('status', __('messages.template_saved'));
    }

    public function editTemplate(string $hash)
    {
        $newsletterTemplate = NewsletterTemplate::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($newsletterTemplate->is_system) {
            abort(403);
        }

        $segments = collect();

        return view('admin.newsletters.template-edit', [
            'newsletterTemplate' => $newsletterTemplate,
            'segments' => $segments,
        ]);
    }

    public function updateTemplate(Request $request, string $hash)
    {
        $newsletterTemplate = NewsletterTemplate::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($newsletterTemplate->is_system) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'blocks' => 'nullable|string',
            'template' => 'required|in:modern,classic,minimal,bold,compact',
            'style_settings' => 'nullable|array',
        ]);

        $blocks = $this->parseBlocks($request, ['offer']);

        $newsletterTemplate->update([
            'name' => $validated['name'],
            'blocks' => $blocks,
            'template' => $validated['template'],
            'style_settings' => $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
        ]);

        return back()->with('status', __('messages.template_updated'));
    }

    public function deleteTemplate(string $hash)
    {
        $newsletterTemplate = NewsletterTemplate::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($newsletterTemplate->is_system) {
            abort(403);
        }

        $newsletterTemplate->delete();

        return back()->with('status', __('messages.template_deleted'));
    }

    public function saveAsTemplate(Request $request, string $hash)
    {
        $newsletter = Newsletter::admin()
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $validated = $request->validate([
            'template_name' => 'required|string|max:255',
        ]);

        app(SaveNewsletterAsTemplate::class)->handle(new SaveNewsletterAsTemplateInput(
            newsletter: $newsletter,
            roleId: null,
            userId: auth()->id(),
            name: $validated['template_name'],
        ));

        return back()->with('status', __('messages.template_saved'));
    }

    public function previewTemplate(string $hash, NewsletterService $service)
    {
        $newsletterTemplate = NewsletterTemplate::whereNull('role_id')
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $newsletter = new Newsletter([
            'role_id' => null,
            'type' => 'admin',
            'subject' => '',
            'blocks' => $newsletterTemplate->blocks,
            'template' => $newsletterTemplate->template,
            'style_settings' => $newsletterTemplate->style_settings,
        ]);

        $html = $service->renderPreview($newsletter);

        return response()->json(['html' => $html]);
    }
}
