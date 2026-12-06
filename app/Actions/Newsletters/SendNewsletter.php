<?php

namespace App\Actions\Newsletters;

use App\Services\Newsletters\NewsletterSendGates;
use App\Services\Newsletters\NewsletterService;

/**
 * Send a newsletter now (docs/REFACTOR_PLAN.md, newsletters). Both doors go through it; what
 * differs between them is in SendNewsletterInput. NewsletterService::send() asks the audience
 * gates again, because a scheduled send reaches it without a door.
 */
final class SendNewsletter
{
    private NewsletterSendGates $gates;

    /** One NewsletterService for the gates and the send, so the recipients are resolved once. */
    public function __construct(private NewsletterService $service)
    {
        $this->gates = new NewsletterSendGates($service);
    }

    public function handle(SendNewsletterInput $input): NewsletterSendResult|NewsletterRefused
    {
        $newsletter = $input->newsletter;

        if ($refused = $this->gates->refusal($input->checks, $newsletter, $input->role, $input->user)) {
            return $refused;
        }

        // On sync queue, large sends would timeout the HTTP request - advise scheduling instead
        if (config('queue.default') === 'sync' && $this->gates->recipientCount($newsletter, $input->role) > 50) {
            return new NewsletterRefused(NewsletterRefused::SYNC_QUEUE_LIMIT);
        }

        // A repeating newsletter is never sent itself, which would end the series: Send now
        // sends one copy of it, by the person pressing it, and the series runs on. A platform
        // newsletter never repeats.
        return new NewsletterSendResult($newsletter->isRepeating()
            ? $this->service->sendCopyNow($newsletter, $input->user)
            : $this->service->send($newsletter));
    }
}
