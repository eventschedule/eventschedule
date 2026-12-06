<?php

namespace App\View\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterTemplate;
use App\Models\Role;
use App\Services\Newsletters\NewsletterService;
use App\Utils\UrlUtils;
use Illuminate\Support\Str;

/**
 * The newsletter builder's page, new (newsletter/create, admin/newsletters/create) or open
 * (newsletter/edit, admin/newsletters/edit): a page view-model for both doors, NewsletterController
 * and AdminNewsletterController. A new newsletter starts from the last one's design and
 * segments, or from a saved template the address names.
 */
final class BuilderPage
{
    /**
     * A schedule's new newsletter.
     *
     * @param  mixed  $templateId  the address's template_id, as typed (null when absent)
     */
    public function forNewSchedule(Role $role, $templateId): array
    {
        $segments = SegmentChoices::of($role);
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
        $decoded = UrlUtils::decodeId($templateId);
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

        return compact('role', 'segments', 'events', 'defaultBlocks', 'defaultTemplate', 'defaultStyleSettings', 'defaultSegmentIds', 'savedTemplates');
    }

    /**
     * A new platform newsletter.
     *
     * @param  mixed  $templateId  the address's template_id, as typed (null when absent)
     */
    public function forNewPlatform($templateId): array
    {
        $segments = SegmentChoices::of(null);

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
        $decoded = UrlUtils::decodeId($templateId);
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

        return compact('segments', 'defaultBlocks', 'defaultTemplate', 'defaultStyleSettings', 'defaultSegmentIds', 'savedTemplates');
    }

    /** A schedule's newsletter, open in the builder. */
    public function forOpenSchedule(Role $role, Newsletter $newsletter): array
    {
        $segments = SegmentChoices::of($role);
        $events = app(NewsletterService::class)->eventChoices($role);

        return compact('role', 'newsletter', 'segments', 'events');
    }

    /** A platform newsletter, open in the builder. */
    public function forOpenPlatform(Newsletter $newsletter): array
    {
        $segments = SegmentChoices::of(null);

        return compact('newsletter', 'segments');
    }
}
