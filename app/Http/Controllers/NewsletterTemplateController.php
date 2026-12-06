<?php

namespace App\Http\Controllers;

use App\Actions\Newsletters\SaveNewsletterAsTemplate;
use App\Actions\Newsletters\SaveNewsletterAsTemplateInput;
use App\Models\Newsletter;
use App\Models\NewsletterTemplate;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * A schedule's saved newsletter templates, and saving a newsletter as one.
 *
 * Moved verbatim out of NewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class NewsletterTemplateController extends Controller
{
    use Traits\SanitizesNewsletterContent;
    use Traits\ScopesNewsletterToSchedule;

    public function templates(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $userTemplates = NewsletterTemplate::where('role_id', $role->id)
            ->where('is_system', false)
            ->orderBy('name')
            ->get();

        return view('newsletter.templates', compact('role', 'userTemplates'));
    }

    public function createTemplate(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $defaultBlocks = Newsletter::defaultBlocks($role);
        $events = app(NewsletterService::class)->eventChoices($role);

        $segments = collect();

        return view('newsletter.template-edit', [
            'role' => $role,
            'newsletterTemplate' => null,
            'defaultBlocks' => $defaultBlocks,
            'events' => $events,
            'segments' => $segments,
        ]);
    }

    public function storeTemplate(Request $request)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'blocks' => 'nullable|string',
            'template' => 'required|in:modern,classic,minimal,bold,compact',
            'style_settings' => 'nullable|array',
        ]);

        $blocks = $this->parseBlocks($request);

        NewsletterTemplate::create([
            'role_id' => $role->id,
            'user_id' => auth()->id(),
            'name' => $validated['name'],
            'blocks' => $blocks,
            'template' => $validated['template'],
            'style_settings' => $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
        ]);

        return redirect()->route('newsletter.templates', $this->roleIdParam($role))
            ->with('status', __('messages.template_saved'));
    }

    public function editTemplate(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletterTemplate = NewsletterTemplate::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($newsletterTemplate->is_system) {
            abort(403);
        }

        $events = app(NewsletterService::class)->eventChoices($role);

        $segments = collect();

        return view('newsletter.template-edit', [
            'role' => $role,
            'newsletterTemplate' => $newsletterTemplate,
            'events' => $events,
            'segments' => $segments,
        ]);
    }

    public function updateTemplate(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletterTemplate = NewsletterTemplate::where('role_id', $role->id)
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

        $blocks = $this->parseBlocks($request);

        $newsletterTemplate->update([
            'name' => $validated['name'],
            'blocks' => $blocks,
            'template' => $validated['template'],
            'style_settings' => $this->sanitizeStyleSettings($validated['style_settings'] ?? null),
        ]);

        return back()->with('status', __('messages.template_updated'));
    }

    public function deleteTemplate(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletterTemplate = NewsletterTemplate::where('role_id', $role->id)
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
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $validated = $request->validate([
            'template_name' => 'required|string|max:255',
        ]);

        app(SaveNewsletterAsTemplate::class)->handle(new SaveNewsletterAsTemplateInput(
            newsletter: $newsletter,
            roleId: $role->id,
            userId: auth()->id(),
            name: $validated['template_name'],
        ));

        return back()->with('status', __('messages.template_saved'));
    }

    public function previewTemplate(Request $request, string $hash, NewsletterService $service)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletterTemplate = NewsletterTemplate::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        $newsletter = new Newsletter([
            'role_id' => $role->id,
            'subject' => '',
            'blocks' => $newsletterTemplate->blocks,
            'template' => $newsletterTemplate->template,
            'style_settings' => $newsletterTemplate->style_settings,
        ]);
        $newsletter->setRelation('role', $role);

        $html = $service->renderPreview($newsletter);

        return response()->json(['html' => $html]);
    }
}
