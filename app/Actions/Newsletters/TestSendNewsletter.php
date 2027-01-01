<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Mail\InstallMail;
use App\Services\Newsletters\NewsletterService;
use App\Services\Schedules\ScheduleLimits;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Send one test of a newsletter (docs/REFACTOR_PLAN.md, newsletters). Both doors go through it;
 * what differs between them is in TestSendNewsletterInput. Answers with the address the test
 * went to.
 */
final class TestSendNewsletter
{
    public function __construct(private NewsletterService $service) {}

    public function handle(TestSendNewsletterInput $input): string|NewsletterRefused
    {
        $role = $input->role;
        $user = $input->user;
        $newsletter = $input->findsNewsletterFirst ? $this->find($input) : null;

        if (! InstallMail::sends()) {
            return new NewsletterRefused(NewsletterRefused::NO_MAIL);
        }

        if ($input->asksAudienceGates) {
            if (AudienceMailGuard::mailPaused($role, $user)) {
                return new NewsletterRefused(NewsletterRefused::MAIL_PAUSED);
            }

            if (! (new ScheduleLimits($role))->canSendAudienceMail(1, $user)) {
                return new NewsletterRefused(NewsletterRefused::NEEDS_VERIFICATION);
            }
        }

        $email = $input->toSchedule ? $role->email : $user->email;
        $name = $input->toSchedule ? $role->name : $user->name;

        if (empty($email)) {
            return new NewsletterRefused(NewsletterRefused::NO_ADDRESS);
        }

        if (RateLimiter::tooManyAttempts($input->rateKey, 3)) {
            return new NewsletterRefused(NewsletterRefused::TOO_MANY_TESTS);
        }

        $newsletter ??= $this->find($input);

        // Create a temporary recipient for the test
        $recipient = new NewsletterRecipient([
            'newsletter_id' => $newsletter->id,
            'user_id' => $input->toSchedule ? null : $user->id,
            'email' => $email,
            'name' => $name,
            'token' => Str::random(64),
            'status' => 'pending',
        ]);
        $recipient->save();

        $result = $this->service->sendToRecipient($newsletter, $recipient, isTest: true);

        if (! $result) {
            $recipient->delete();
            RateLimiter::hit($input->rateKey, 60);

            return new NewsletterRefused(NewsletterRefused::TEST_FAILED);
        }

        $recipient->update(['status' => 'test']);
        RateLimiter::hit($input->rateKey, 60);

        return $email;
    }

    private function find(TestSendNewsletterInput $input): Newsletter
    {
        return ($input->role ? Newsletter::where('role_id', $input->role->id) : Newsletter::admin())
            ->where('id', $input->newsletterId)
            ->firstOrFail();
    }
}
