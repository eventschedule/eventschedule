<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterTemplate;

/**
 * Save a newsletter's blocks and design as a template, for both doors (the two
 * *NewsletterTemplateController::saveAsTemplate()). The preview text is left behind
 * (Newsletter::designSettings()): it was written for one mail. docs/REFACTOR_PLAN.md, the
 * newsletter domain.
 */
final class SaveNewsletterAsTemplate
{
    public function handle(SaveNewsletterAsTemplateInput $input): NewsletterTemplate
    {
        $newsletter = $input->newsletter;

        return NewsletterTemplate::create([
            'role_id' => $input->roleId,
            'user_id' => $input->userId,
            'name' => $input->name,
            'blocks' => $newsletter->blocks,
            'template' => $newsletter->template,
            'style_settings' => Newsletter::designSettings($newsletter->style_settings),
        ]);
    }
}
