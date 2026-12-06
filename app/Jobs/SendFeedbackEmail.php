<?php

namespace App\Jobs;

use App\Mail\FeedbackRequest;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Admin\UsageTrackingService;
use App\Services\Mail\RoleMailerService;
use App\Services\Messaging\OneSignalService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendFeedbackEmail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $uniqueFor = 300;

    protected int $saleId;

    protected int $eventId;

    protected int $roleId;

    protected string $locale;

    public function __construct(int $saleId, int $eventId, int $roleId, string $locale)
    {
        $this->saleId = $saleId;
        $this->eventId = $eventId;
        $this->roleId = $roleId;
        $this->locale = $locale;
    }

    public function uniqueId(): string
    {
        return 'feedback-'.$this->saleId;
    }

    public function handle(): void
    {
        $sale = Sale::find($this->saleId);
        $event = Event::find($this->eventId);
        $role = Role::find($this->roleId);

        if (! $sale || ! $event || ! $role) {
            return;
        }

        if ($sale->is_deleted || $sale->status !== 'paid') {
            $sale->feedback_sent_at = null;
            $sale->save();

            return;
        }

        // A request for feedback is not a receipt: a buyer who unsubscribed from this schedule's
        // emails is not asked. feedback_sent_at stays set, so the sweep does not queue it again.
        if (\App\Models\NewsletterUnsubscribe::where('role_id', $role->id)->where('email', $sale->email)->exists()) {
            return;
        }

        // The language the guest bought in, when one was recorded; else the schedule's, as the
        // dispatchers pass it.
        $locale = $sale->mailLocale($this->locale);

        OneSignalService::pushToGuestEmail($sale->email, $locale, [
            'title_key' => 'messages.push_feedback_request_title',
            'title_params' => ['event' => $sale->eventAsRead($event)->name],
            'body_key' => 'messages.push_feedback_request_body',
            'url' => $event->getGuestUrl(false, $sale->event_date ?? null, true),
            'options' => ['icon' => $role->profile_image_url],
        ], $role);

        $originalLocale = app()->getLocale();

        try {
            app()->setLocale($locale);

            $mailable = new FeedbackRequest($sale, $event, $role);

            if (app(RoleMailerService::class)->sendForRole($role, $sale->email, $mailable)) {
                UsageTrackingService::track(UsageTrackingService::EMAIL_TICKET, $role->id);
            }
        } finally {
            app()->setLocale($originalLocale);
        }
    }

    public function failed(\Throwable $exception): void
    {
        $sale = Sale::find($this->saleId);

        if ($sale) {
            $sale->feedback_sent_at = null;
            $sale->save();
        }

        Log::error('Failed to send feedback request: '.$exception->getMessage(), [
            'sale_id' => $this->saleId,
            'event_id' => $this->eventId,
        ]);
    }
}
