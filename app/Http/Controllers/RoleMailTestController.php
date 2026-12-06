<?php

namespace App\Http\Controllers;

use App\Console\Commands\SendTicketReminders;
use App\Mail\FeedbackRequest;
use App\Mail\TicketReminder;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Mail\EmailService;
use App\Services\Schedules\ScheduleMailServer;
use App\Services\Schedules\ScheduleSaveGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\ExceptionInterface;

/**
 * Mail a schedule's owner sends to see it first: the ticket reminder preview, the test email and
 * the test feedback email. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleMailTestController extends Controller
{
    /**
     * Send test email to verify SMTP credentials
     */
    /**
     * The ticket reminder as this schedule's guests will get it (Tickets > Reminders), drawn for its
     * next event with the editor's own name in it. Nothing is sent and nothing is stored: the sale is
     * a model that is never saved.
     */
    public function ticketReminderPreview(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            abort(403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $upcoming = fn ($query) => $query->where('events.is_cancelled', false)->whereNull('events.appointment_type_id')->whereNotNull('events.starts_at');
        $event = $upcoming($role->ownEvents())->where('events.starts_at', '>=', now())->orderBy('events.starts_at')->first()
            ?? $upcoming($role->ownEvents())->whereNotNull('events.days_of_week')->where('events.days_of_week', '!=', '')->orderByDesc('events.starts_at')->first();

        if (! $event) {
            return response(__('messages.ticket_reminders_preview_none'), 200)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $user = auth()->user();
        $sale = new Sale([
            'name' => $user->name ?: __('messages.attendee'),
            'email' => $user->email,
            // The series' next real date, or the one-off's own day in the schedule's zone.
            'event_date' => $event->days_of_week
                ? ($event->nextOccurrenceFrom(now($event->scheduleTimezone())->format('Y-m-d')) ?? now($event->scheduleTimezone())->format('Y-m-d'))
                : $event->getStartDateTime(null, true)->format('Y-m-d'),
            'status' => 'paid',
            'payment_method' => $event->rsvp_enabled ? 'rsvp' : 'stripe',
        ]);

        // The sender the real reminder would have (SendTicketReminders::remindOccurrence()).
        $mailRole = $event->getRoleWithEmailSettings();
        if (! $mailRole || $mailRole->is_deleted) {
            $mailRole = SendTicketReminders::owningSchedule($event) ?? $role;
        }
        $previous = app()->getLocale();
        app()->setLocale($mailRole->language_code ?: config('app.locale'));

        try {
            $html = (new TicketReminder($sale, $event, $mailRole, preview: true))->render();
        } finally {
            app()->setLocale($previous);
        }

        return response($html)->header('X-Robots-Tag', 'noindex');
    }

    public function testEmail(Request $request, $subdomain): JsonResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // Get email from request or from role's email settings
        $email = $request->input('email');
        if (! $email) {
            $emailSettings = $role->getEmailSettings();
            $email = $emailSettings['from_address'] ?? null;
        }

        if (! $email) {
            return response()->json(['error' => __('messages.please_enter_from_address')], 400);
        }

        // Validate email format
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['error' => __('messages.invalid_email_address')], 400);
        }

        // If email_settings are provided in the request (from form), temporarily apply them to the role
        // This allows testing before saving the form
        if ($request->has('email_settings')) {
            $submittedSettings = $request->input('email_settings', []);
            $existingSettings = $role->getEmailSettings();

            // Convert port to integer if provided
            if (isset($submittedSettings['port']) && $submittedSettings['port'] !== '') {
                $submittedSettings['port'] = (int) $submittedSettings['port'];
            }

            if (ScheduleSaveGuard::mailServerMovedWithoutPassword($existingSettings, $submittedSettings)) {
                return response()->json(['error' => __('messages.email_settings_password_again')], 422);
            }

            // If password is all bullets, use the old value
            if (isset($submittedSettings['password'])) {
                $passwordValue = trim($submittedSettings['password']);
                if ($passwordValue === '••••••••••' || $passwordValue === str_repeat('•', 10)) {
                    // Use existing password instead
                    if (isset($existingSettings['password'])) {
                        $submittedSettings['password'] = $existingSettings['password'];
                    } else {
                        // No existing password, remove it
                        unset($submittedSettings['password']);
                    }
                }
            }

            // Merge with existing settings to preserve values not being updated
            $emailSettings = array_merge($existingSettings, $submittedSettings);

            // Temporarily set email settings on the role for testing
            (new ScheduleMailServer($role))->setEmailSettings($emailSettings);
        }

        $emailService = new EmailService;

        try {
            $emailService->sendTestEmail($role, $email);

            return response()->json(['success' => true, 'message' => __('messages.test_email_sent')]);
        } catch (ExceptionInterface $e) {
            // The SMTP provider rejected the connection, credentials, or sender. Its message is the
            // actionable content (e.g. "Permission denied", authentication failed, unverified
            // sender), and we already surface this same message in the AP failure banner and the
            // owner notification (see RoleMailerService::markFailed), so show it here too. This is
            // an expected user-config failure, so it is not reported to Sentry.
            return response()->json([
                'error' => __('messages.failed_to_send_test_email'),
                'details' => mb_substr($e->getMessage(), 0, 1000),
            ], 500);
        } catch (\Exception $e) {
            // Log the full error server-side but return generic message to user
            \Log::error('Test email failed: '.$e->getMessage(), [
                'role_id' => $role->id,
                'email' => mask_emails((string) $email),
            ]);

            return response()->json([
                'error' => __('messages.failed_to_send_test_email'),
            ], 500);
        }
    }

    public function testFeedbackEmail(Request $request, $subdomain): JsonResponse
    {
        $user = auth()->user();

        if (! $user->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isPro() || ! $role->feedback_enabled) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        // The rule the real feedback requests go out on (see resendFeedbackEmail): the schedule's own
        // SMTP on hosted, a real mailer on selfhost. Without it the test went out through the platform
        // mailer and reported success for mail the schedule could never actually send.
        if (! EmailService::canSendScheduleMail($role)) {
            return response()->json(['error' => __('messages.email_not_configured')], 422);
        }

        if (empty($user->email)) {
            return response()->json(['error' => __('messages.email_required')], 400);
        }

        $rateLimitKey = 'test-feedback-'.$role->id;
        if (RateLimiter::tooManyAttempts($rateLimitKey, 3)) {
            return response()->json(['error' => __('messages.please_wait').'...'], 429);
        }

        $event = Event::where('creator_role_id', $role->id)->orderByDesc('id')->first();
        if (! $event) {
            return response()->json(['error' => __('messages.feedback_test_no_events')], 400);
        }

        $fakeSale = new Sale([
            'name' => $user->name ?? 'Test Attendee',
            'email' => $user->email,
            'secret' => Str::random(32),
            'event_id' => $event->id,
            'event_date' => $event->saleEventDateFromStartsAt() ?? $event->scheduleToday(),
            'subdomain' => $role->subdomain,
            'status' => 'paid',
        ]);

        try {
            $mailable = new FeedbackRequest($fakeSale, $event, $role);

            if (config('app.hosted') && $role->hasEmailSettings()) {
                $emailSettings = $role->getEmailSettings();
                $mailerName = 'role_'.$role->id;
                Config::set("mail.mailers.{$mailerName}", [
                    'transport' => 'smtp',
                    'host' => $emailSettings['host'] ?? config('mail.mailers.smtp.host'),
                    'port' => $emailSettings['port'] ?? config('mail.mailers.smtp.port'),
                    'encryption' => $emailSettings['encryption'] ?? config('mail.mailers.smtp.encryption'),
                    'username' => $emailSettings['username'] ?? null,
                    'password' => $emailSettings['password'] ?? null,
                    'timeout' => null,
                    'local_domain' => config('mail.mailers.smtp.local_domain'),
                ]);
                Mail::mailer($mailerName)->to($user->email)->send($mailable);
            } else {
                Mail::to($user->email)->send($mailable);
            }

            RateLimiter::hit($rateLimitKey, 60);

            return response()->json(['success' => true, 'message' => __('messages.test_email_sent_to', ['email' => $user->email])]);
        } catch (ExceptionInterface $e) {
            // The SMTP provider rejected the message; surface its actionable message just like the
            // Email Settings test button. Expected user-config failure, so we log at warning level
            // for visibility but do not report() it to Sentry.
            \Log::warning('Test feedback email failed: '.$e->getMessage(), ['role_id' => $role->id]);
            RateLimiter::hit($rateLimitKey, 60);

            return response()->json([
                'error' => __('messages.test_email_failed'),
                'details' => mb_substr($e->getMessage(), 0, 1000),
            ], 500);
        } catch (\Exception $e) {
            report($e);
            RateLimiter::hit($rateLimitKey, 60);

            return response()->json(['error' => __('messages.test_email_failed')], 500);
        }
    }
}
