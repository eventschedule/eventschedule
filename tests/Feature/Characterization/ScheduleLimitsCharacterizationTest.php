<?php

namespace Tests\Feature\Characterization;

use App\Models\EventPhoto;
use App\Models\Newsletter;
use App\Models\NewsletterRecipient;
use App\Models\Role;
use App\Models\UsageDaily;
use App\Models\User;
use App\Services\DemoService;
use App\Services\Schedules\ScheduleMailServer;
use App\Services\UsageTrackingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins a schedule's usage limits, rule by rule, ahead of the move of Role's limit methods out of
 * the model (REFACTOR_PLAN.md P-B): audience mail, the newsletter allowance and what counts
 * against it, the daily AI caps, the two event-creation caps, appointment types, fan photos and
 * the boost budget. Every case but the selfhost ones runs as the hosted platform.
 */
class ScheduleLimitsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.hosted' => true,
            'services.stripe_platform.price_monthly' => 'price_pro_m',
            'services.stripe_platform.enterprise_price_monthly' => 'price_ent_m',
        ]);
    }

    private function schedule(?string $plan, array $attrs = [], ?User $owner = null): Role
    {
        $expires = $plan === 'free' ? now()->subYear()->format('Y-m-d') : now()->addMonth()->format('Y-m-d');

        return $this->createRole($owner ?? $this->createOwner(), 'venue', $attrs + ['plan_type' => $plan, 'plan_expires' => $expires, 'trial_ends_at' => null]);
    }

    private function trialing(string $price = 'price_pro_m'): Role
    {
        $role = $this->schedule($price === 'price_ent_m' ? 'enterprise' : 'pro', ['plan_expires' => null]);
        DB::table('subscriptions')->insert([
            'role_id' => $role->id,
            'type' => 'default',
            'stripe_id' => 'sub_'.Str::random(12),
            'stripe_status' => 'trialing',
            'stripe_price' => $price,
            'quantity' => 1,
            'trial_ends_at' => now()->addDays(7),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $role->fresh();
    }

    private function withSmtp(Role $role): Role
    {
        (new ScheduleMailServer($role))->setEmailSettings(['host' => 'smtp.mailbox.org', 'username' => 'sender', 'password' => 'secret']);

        return $role;
    }

    private function usage(Role $role, string $operation, int $count, ?string $date = null): void
    {
        UsageDaily::create(['role_id' => $role->id, 'operation' => $operation, 'count' => $count, 'date' => $date ?? now()->toDateString()]);
    }

    /** Removes a key from a config file's array, so a read of it falls back to its default. */
    private function forgetConfig(string $file, string $key): void
    {
        $values = config($file);
        unset($values[$key]);
        config([$file => $values]);
    }

    private function newsletter(Role $role, array $attrs): Newsletter
    {
        $newsletter = new Newsletter;
        $newsletter->forceFill($attrs + [
            'role_id' => $role->id,
            'user_id' => $role->user_id,
            'subject' => 'Our autumn season',
            'blocks' => [['type' => 'text', 'data' => ['content' => 'See you there.']]],
            'template' => 'modern',
            'status' => 'draft',
            'type' => 'schedule',
        ])->save();

        return $newsletter;
    }

    private function recipient(Newsletter $newsletter, string $status, $sentAt = null): void
    {
        NewsletterRecipient::create([
            'newsletter_id' => $newsletter->id,
            'email' => Str::random(8).'@mailbox.org',
            'token' => Str::random(40),
            'status' => $status,
            'sent_at' => $sentAt,
        ]);
    }

    public function test_who_may_send_audience_mail(): void
    {
        config(['app.is_testing' => false]);

        $unverified = $this->schedule('free');
        $this->assertFalse($unverified->canSendAudienceMail());
        $this->assertFalse($unverified->canSendAudienceMail(0));
        $this->assertTrue($unverified->canSendAudienceMail(1));
        $this->assertTrue($unverified->canSendAudienceMail(50));
        $this->assertFalse($unverified->canSendAudienceMail(51));

        config(['usage.audience_mail_unverified_max_recipients' => 3]);
        $this->assertTrue($unverified->canSendAudienceMail(3));
        $this->assertFalse($unverified->canSendAudienceMail(4));
        $this->forgetConfig('usage', 'audience_mail_unverified_max_recipients');
        $this->assertTrue($unverified->canSendAudienceMail(50));
        $this->assertFalse($unverified->canSendAudienceMail(51));

        // The owner stands in for a missing actor; an actor stands in for the owner.
        $phoneOwner = $this->createOwner();
        $phoneOwner->forceFill(['phone_verified_at' => now()])->save();
        $this->assertTrue($this->schedule('free', [], $phoneOwner)->canSendAudienceMail(500));
        $this->assertTrue($unverified->canSendAudienceMail(500, $phoneOwner));
        $this->assertTrue($unverified->canSendAudienceMail(500, $this->createOwner(true)));
        $this->assertFalse($this->schedule('free', [], $phoneOwner)->canSendAudienceMail(500, $this->createOwner()));

        $this->assertTrue($this->withSmtp($this->schedule('free'))->canSendAudienceMail(500));

        $ownerless = $this->schedule('free');
        $ownerless->forceFill(['user_id' => null])->save();
        $this->assertFalse($ownerless->fresh()->canSendAudienceMail(1));

        config(['app.is_testing' => true]);
        $this->assertTrue($unverified->canSendAudienceMail(500));
        $this->assertTrue($ownerless->fresh()->canSendAudienceMail(500));

        config(['app.is_testing' => false, 'app.hosted' => false]);
        $this->assertTrue($ownerless->fresh()->canSendAudienceMail(500));
    }

    public function test_mailing_addresses_nobody_gave_the_schedule(): void
    {
        config(['app.is_testing' => false]);
        $this->assertFalse($this->schedule('free')->mayMailUnsolicitedAudience());
        $this->assertTrue($this->schedule('free', [], $this->createOwner(true))->mayMailUnsolicitedAudience());
    }

    public function test_the_newsletter_allowance(): void
    {
        $this->assertSame(10, Role::FREE_NEWSLETTER_LIMIT);
        $this->assertSame(10, $this->schedule('free')->newsletterLimit());
        $this->assertSame(100, $this->schedule('pro')->newsletterLimit());
        $this->assertSame(1000, $this->schedule('enterprise')->newsletterLimit());
        $this->assertNull($this->withSmtp($this->schedule('free'))->newsletterLimit());

        $this->assertSame(10, $this->schedule('free')->planNewsletterLimit());
        $this->assertSame(100, $this->schedule('pro')->planNewsletterLimit());
        $this->assertSame(1000, $this->schedule('enterprise')->planNewsletterLimit());
        $this->assertNull($this->withSmtp($this->schedule('enterprise'))->planNewsletterLimit());

        // A trial mails like the free plan until it is paid for, and knows what it is waiting for.
        $this->assertSame(10, $this->trialing()->newsletterLimit());
        $this->assertSame(100, $this->trialing()->planNewsletterLimit());
        $this->assertSame(10, $this->trialing('price_ent_m')->newsletterLimit());
        $this->assertSame(1000, $this->trialing('price_ent_m')->planNewsletterLimit());
        $this->assertNull($this->withSmtp($this->trialing())->newsletterLimit());

        config(['app.hosted' => false]);
        $selfhost = $this->createRole($this->createOwner(), 'venue', ['plan_type' => 'free', 'plan_expires' => null]);
        $this->assertNull($selfhost->newsletterLimit());
        $this->assertNull($selfhost->planNewsletterLimit());
        $this->assertTrue($selfhost->canSendNewsletter());
    }

    public function test_what_counts_against_the_newsletter_allowance(): void
    {
        $role = $this->schedule('free');
        $other = $this->schedule('free');

        $sent = $this->newsletter($role, ['status' => 'sent', 'sent_at' => now(), 'sent_count' => 7]);
        $this->recipient($sent, 'sent', now());
        $this->recipient($sent, 'sent', now());
        $this->newsletter($role, ['status' => 'sent', 'sent_at' => now()->subMonthsNoOverflow(2), 'sent_count' => 100]);
        $this->newsletter($other, ['status' => 'sent', 'sent_at' => now(), 'sent_count' => 40]);
        $this->newsletter($role, ['status' => 'draft', 'sent_count' => 30]);

        $cancelled = $this->newsletter($role, ['status' => 'cancelled']);
        $this->recipient($cancelled, 'sent', now());
        $this->recipient($cancelled, 'sent', now());
        $this->recipient($cancelled, 'pending');
        $this->recipient($cancelled, 'sent', now()->subMonthsNoOverflow(2));
        $this->recipient($cancelled, 'skipped');

        $elsewhere = $this->newsletter($other, ['status' => 'cancelled']);
        $this->recipient($elsewhere, 'sent', now());

        $stale = $this->newsletter($role, ['status' => 'sending']);
        $this->recipient($stale, 'failed');
        DB::table('newsletters')->where('id', $stale->id)->update(['updated_at' => now()->subMonthsNoOverflow(2)]);

        $this->assertSame(10, $role->newslettersSentThisMonth());
        $this->assertFalse($role->canSendNewsletter());
        $this->assertSame(41, $other->newslettersSentThisMonth());

        $room = $this->schedule('free');
        $nine = $this->newsletter($room, ['status' => 'sent', 'sent_at' => now(), 'sent_count' => 9]);
        $this->assertTrue($room->canSendNewsletter());
        $nine->forceFill(['sent_count' => 10])->save();
        $this->assertFalse($room->canSendNewsletter());

        $this->assertTrue($this->withSmtp($role)->canSendNewsletter());
    }

    public function test_the_daily_ai_image_cap(): void
    {
        $paid = $this->schedule('pro');
        $this->assertSame(10, $paid->aiImageDailyLimit());
        $this->assertSame(3, $this->schedule('free', ['trial_ends_at' => now()->addDays(3)])->aiImageDailyLimit());
        $this->assertSame(3, $this->trialing()->aiImageDailyLimit());

        $this->usage($paid, UsageTrackingService::GEMINI_GENERATE_FLYER, 4);
        $this->usage($paid, UsageTrackingService::GEMINI_GENERATE_STYLE_IMAGE, 5);
        $this->usage($paid, UsageTrackingService::GEMINI_GENERATE_STYLE, 50);
        $this->usage($paid, UsageTrackingService::GEMINI_GENERATE_FLYER, 50, now()->subDay()->toDateString());
        $this->usage($this->schedule('pro'), UsageTrackingService::GEMINI_GENERATE_FLYER, 50);
        $this->assertTrue($paid->canGenerateAiImage());
        $this->usage($paid, UsageTrackingService::GEMINI_GENERATE_FLYER, 1, now()->addDay()->toDateString());
        $this->assertTrue($paid->canGenerateAiImage());
        UsageDaily::where('role_id', $paid->id)->where('operation', UsageTrackingService::GEMINI_GENERATE_STYLE_IMAGE)->update(['count' => 6]);
        $this->assertFalse($paid->canGenerateAiImage());

        config(['app.hosted' => false]);
        $this->assertNull($paid->aiImageDailyLimit());
        $this->assertTrue($paid->canGenerateAiImage());
    }

    public function test_the_daily_ai_import_cap(): void
    {
        $this->assertSame(100, $this->schedule('enterprise')->aiParseDailyLimit());
        $this->assertSame(50, $this->schedule('pro')->aiParseDailyLimit());
        $this->assertSame(50, $this->schedule('free')->aiParseDailyLimit());

        $pro = $this->schedule('pro');
        $this->usage($pro, UsageTrackingService::GEMINI_PARSE_EVENT, 20);
        $this->usage($pro, UsageTrackingService::GEMINI_PARSE_VENDOR_MAP, 29);
        $this->usage($pro, UsageTrackingService::GEMINI_PARSE_PARTS, 50);
        $this->usage($pro, UsageTrackingService::GEMINI_PARSE_EVENT, 50, now()->subDay()->toDateString());
        $this->usage($this->schedule('pro'), UsageTrackingService::GEMINI_PARSE_EVENT, 50);
        $this->assertTrue($pro->canMakeAiParseRequest());
        UsageDaily::where('role_id', $pro->id)->where('operation', UsageTrackingService::GEMINI_PARSE_VENDOR_MAP)->update(['count' => 30]);
        $this->assertFalse($pro->canMakeAiParseRequest());

        $map = $this->schedule('pro');
        $this->usage($map, UsageTrackingService::GEMINI_PARSE_VENDOR_MAP, 50);
        $this->assertFalse($map->canMakeAiParseRequest());

        config(['app.hosted' => false]);
        $this->assertNull($pro->aiParseDailyLimit());
        $this->assertTrue($pro->canMakeAiParseRequest());
    }

    public function test_the_daily_event_creation_caps(): void
    {
        $this->assertSame(100, $this->schedule('free', ['trial_ends_at' => now()->addDays(3)])->eventCreateDailyLimit());
        $this->assertSame(100, $this->trialing('price_ent_m')->eventCreateDailyLimit());
        $this->assertSame(1000, $this->schedule('enterprise')->eventCreateDailyLimit());
        $this->assertSame(500, $this->schedule('pro')->eventCreateDailyLimit());
        $this->assertSame(500, $this->schedule('free')->eventCreateDailyLimit());

        $this->assertSame(300, $this->schedule('free', ['trial_ends_at' => now()->addDays(3)])->eventCreateUserDailyLimit());
        $this->assertSame(3000, $this->schedule('enterprise')->eventCreateUserDailyLimit());
        $this->assertSame(1500, $this->schedule('pro')->eventCreateUserDailyLimit());

        config(['app.hosted' => false]);
        $selfhost = $this->schedule('free');
        $this->assertNull($selfhost->eventCreateDailyLimit());
        $this->assertNull($selfhost->eventCreateUserDailyLimit());
        $this->assertNull($selfhost->eventCreateAllowance($this->createOwner()));
        $this->assertTrue($selfhost->canCreateEvent($this->createOwner()));
    }

    public function test_what_is_left_of_the_event_creation_caps(): void
    {
        config(['usage.event_create_daily_limit_enterprise' => 5, 'usage.event_create_user_daily_limit_enterprise' => 7]);
        $op = UsageTrackingService::EVENT_CREATE;

        $user = $this->createOwner();
        $mine = $this->schedule('enterprise', [], $user);
        $alsoMine = $this->schedule('enterprise', [], $user);
        $theirs = $this->schedule('enterprise');

        $this->usage($mine, $op, 2);
        $this->usage($mine, $op, 9, now()->subDay()->toDateString());
        $this->usage($mine, UsageTrackingService::GEMINI_PARSE_EVENT, 9);
        $this->usage($theirs, $op, 1);
        $this->assertSame(3, $mine->eventCreateAllowance());
        $this->assertSame(3, $mine->eventCreateAllowance($user));

        $this->usage($alsoMine, $op, 3);
        $this->usage($alsoMine, $op, 9, now()->subDay()->toDateString());
        $this->assertSame(3, $mine->eventCreateAllowance());
        $this->assertSame(2, $mine->eventCreateAllowance($user));
        $this->assertTrue($mine->canCreateEvent($user));

        // Somebody who edits nothing is held to the schedule's cap alone, however low theirs is.
        config(['usage.event_create_user_daily_limit_enterprise' => 1]);
        $this->assertSame(3, $mine->eventCreateAllowance($this->createOwner()));
        $this->assertSame(0, $mine->eventCreateAllowance($user));

        // The user's cap reached shuts the gate for them, not for a guest.
        config(['usage.event_create_user_daily_limit_enterprise' => 5]);
        $this->assertSame(0, $mine->eventCreateAllowance($user));
        $this->assertFalse($mine->canCreateEvent($user));
        $this->assertTrue($mine->canCreateEvent());
        config(['usage.event_create_user_daily_limit_enterprise' => 4]);
        $this->assertSame(0, $mine->eventCreateAllowance($user));

        // Never below zero.
        $this->usage($theirs, $op, 5, now()->addDay()->toDateString());
        UsageDaily::where('role_id', $theirs->id)->where('date', now()->toDateString())->update(['count' => 6]);
        $this->assertSame(0, $theirs->eventCreateAllowance());
        $this->assertFalse($theirs->canCreateEvent());

        // No schedule cap: what is left is the user's.
        config(['usage.event_create_daily_limit_enterprise' => null, 'usage.event_create_user_daily_limit_enterprise' => 8]);
        $this->assertNull($mine->eventCreateAllowance());
        $this->assertSame(3, $mine->eventCreateAllowance($user));
        $this->assertTrue($mine->canCreateEvent());
    }

    public function test_the_appointment_type_allowance(): void
    {
        $free = $this->schedule('free');
        $this->assertSame(1, $free->appointmentTypeLimit());
        $this->assertTrue($free->canCreateAppointmentType());
        $this->createAppointmentType($free, ['is_active' => false]);
        $this->assertTrue($free->fresh()->canCreateAppointmentType());
        $this->createAppointmentType($free);
        $this->assertFalse($free->fresh()->canCreateAppointmentType());

        config(['usage.appointment_type_limit_free' => 2]);
        $this->assertSame(2, $free->fresh()->appointmentTypeLimit());
        $this->assertTrue($free->fresh()->canCreateAppointmentType());

        $pro = $this->schedule('pro');
        $this->createAppointmentType($pro);
        $this->createAppointmentType($pro);
        $this->assertNull($pro->fresh()->appointmentTypeLimit());
        $this->assertTrue($pro->fresh()->canCreateAppointmentType());

        $demo = $this->schedule('free', ['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);
        $this->assertNull($demo->appointmentTypeLimit());

        config(['app.hosted' => false]);
        $this->assertNull($free->fresh()->appointmentTypeLimit());
    }

    public function test_the_daily_ai_agenda_and_text_caps(): void
    {
        $role = $this->schedule('enterprise');
        $this->assertSame(10, $role->aiAgendaDailyLimit());
        $this->assertSame(50, $role->aiContentDailyLimit());

        $this->usage($role, UsageTrackingService::GEMINI_PARSE_PARTS, 9);
        $this->usage($role, UsageTrackingService::GEMINI_PARSE_EVENT, 40);
        $this->usage($role, UsageTrackingService::GEMINI_PARSE_PARTS, 40, now()->subDay()->toDateString());
        $this->usage($this->schedule('enterprise'), UsageTrackingService::GEMINI_PARSE_PARTS, 40);
        $this->assertTrue($role->canMakeAiAgendaRequest());
        UsageDaily::where('role_id', $role->id)->where('operation', UsageTrackingService::GEMINI_PARSE_PARTS)->where('date', now()->toDateString())->update(['count' => 10]);
        $this->assertFalse($role->canMakeAiAgendaRequest());

        $this->usage($role, UsageTrackingService::GEMINI_GENERATE_STYLE, 10);
        $this->usage($role, UsageTrackingService::GEMINI_GENERATE_SCHEDULE_DETAILS, 20);
        $this->usage($role, UsageTrackingService::GEMINI_GENERATE_EVENT_DETAILS, 19);
        $this->usage($role, UsageTrackingService::GEMINI_GENERATE_FLYER, 40);
        $this->usage($role, UsageTrackingService::GEMINI_GENERATE_STYLE, 40, now()->subDay()->toDateString());
        $this->usage($this->schedule('enterprise'), UsageTrackingService::GEMINI_GENERATE_STYLE, 40);
        $this->assertTrue($role->canMakeAiContentRequest());
        foreach ([UsageTrackingService::GEMINI_GENERATE_STYLE, UsageTrackingService::GEMINI_GENERATE_SCHEDULE_DETAILS, UsageTrackingService::GEMINI_GENERATE_EVENT_DETAILS] as $operation) {
            $row = UsageDaily::where('role_id', $role->id)->where('operation', $operation)->where('date', now()->toDateString())->first();
            $row->increment('count');
            $this->assertFalse($role->canMakeAiContentRequest(), $operation);
            $row->decrement('count');
        }

        config(['app.hosted' => false]);
        $this->assertNull($role->aiAgendaDailyLimit());
        $this->assertNull($role->aiContentDailyLimit());
        $this->assertTrue($role->canMakeAiAgendaRequest());
        $this->assertTrue($role->canMakeAiContentRequest());
    }

    public function test_the_fan_photo_allowance(): void
    {
        $free = $this->schedule('free');
        $this->assertSame(25, $free->photoLimit());
        $this->assertNull($this->schedule('pro')->photoLimit());

        $event = $this->createEvent($free);
        $elsewhere = $this->createEvent($this->schedule('free'));
        $photo = fn ($event) => EventPhoto::create(['event_id' => $event->id, 'photo_url' => 'p.jpg', 'is_approved' => true]);
        for ($i = 0; $i < 24; $i++) {
            $photo($event);
        }
        $photo($elsewhere);
        $this->assertSame(24, $free->photoCount());
        $this->assertTrue($free->canUploadPhoto());
        $photo($event);
        $this->assertSame(25, $free->photoCount());
        $this->assertFalse($free->canUploadPhoto());

        $pro = $this->schedule('pro');
        $this->assertTrue($pro->canUploadPhoto());

        config(['app.hosted' => false]);
        $this->assertNull($free->photoLimit());
        $this->assertTrue($free->canUploadPhoto());
    }

    public function test_the_boost_budget(): void
    {
        config(['services.meta.boost_default_limit' => 7, 'services.meta.max_budget' => 400]);
        $this->assertSame(7.0, $this->schedule('free')->getBoostMaxBudget());
        $this->assertSame(250.0, $this->schedule('free', ['boost_max_budget' => 250])->getBoostMaxBudget());
        $this->forgetConfig('services', 'meta');
        $this->assertSame(10.0, $this->schedule('free')->getBoostMaxBudget());

        config(['app.hosted' => false]);
        $this->assertSame(1000.0, $this->schedule('free', ['boost_max_budget' => 250])->getBoostMaxBudget());
        config(['services.meta.max_budget' => 400]);
        $this->assertSame(400.0, $this->schedule('free', ['boost_max_budget' => 250])->getBoostMaxBudget());
    }

    public function test_the_boost_tiers_by_completed_campaigns(): void
    {
        $limits = [0 => 10.0, 1 => 25.0, 2 => 25.0, 3 => 50.0, 4 => 50.0, 5 => 100.0, 9 => 100.0, 10 => 250.0, 19 => 250.0, 20 => 500.0, 49 => 500.0, 50 => 1000.0, 80 => 1000.0];
        $this->forgetConfig('services', 'meta');
        foreach ($limits as $count => $limit) {
            $this->assertEquals($limit, Role::calculateBoostLimitForCompletedCount($count), (string) $count);
        }
        config(['services.meta.boost_default_limit' => 7]);
        $this->assertSame(7.0, Role::calculateBoostLimitForCompletedCount(0));

        $concurrent = [0 => 1, 2 => 1, 3 => 2, 9 => 2, 10 => 3, 40 => 3];
        foreach ($concurrent as $count => $max) {
            $this->assertSame($max, Role::calculateBoostMaxConcurrentForCompletedCount($count), (string) $count);
        }
    }
}
