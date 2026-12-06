<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Schedules\NotificationEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins who a schedule's notices go to, ahead of the move of Role's notification-email methods
 * (REFACTOR_PLAN.md P-B group N): the team members with a calendar sync, the editors who want a
 * notice (with the four that default to on), and the shared notification address (its toggles,
 * its confirmation, the token in its links, setting and clearing it, and when it is sent a copy).
 */
class NotificationEmailsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function member(Role $role, string $level, array $pivot = []): User
    {
        $user = $this->createOwner();
        $role->users()->attach($user->id, ['level' => $level] + $pivot);

        return $user;
    }

    public function test_team_members_with_a_calendar_sync(): void
    {
        $role = $this->createRole($this->createOwner());
        $role->users()->updateExistingPivot($role->user_id, ['google_calendar_id' => 'owner-cal']);
        $admin = $this->member($role, 'admin', ['google_calendar_id' => 'admin-cal']);
        $viewer = $this->member($role, 'viewer', ['google_calendar_id' => 'viewer-cal']);
        $this->member($role, 'follower', ['google_calendar_id' => 'follower-cal']);
        $this->member($role, 'admin');

        $this->assertEqualsCanonicalizing([$admin->id, $viewer->id], (new NotificationEmails($role))->getMembersWithCalendarSync()->pluck('id')->all());
        $this->assertSame('admin-cal', (new NotificationEmails($role))->getMembersWithCalendarSync()->firstWhere('id', $admin->id)->pivot->google_calendar_id);
    }

    public function test_the_editors_who_want_a_notice(): void
    {
        $role = $this->createRole($this->createOwner());
        $admin = $this->member($role, 'admin', ['notification_settings' => json_encode(['new_sale' => true, 'new_request' => false])]);
        $this->member($role, 'viewer', ['notification_settings' => json_encode(['new_sale' => true])]);
        $this->member($role, 'follower', ['notification_settings' => json_encode(['new_sale' => true])]);

        $ids = fn ($type) => (new NotificationEmails($role))->getEditorsWantingNotification($type)->pluck('id')->sort()->values()->all();
        $this->assertSame([$admin->id], $ids('new_sale'));
        $this->assertSame([$role->user_id], $ids('new_request'));
        foreach (['installment_due', 'weekly_digest', 'feed'] as $type) {
            $this->assertSame([$role->user_id, $admin->id], $ids($type), $type);
        }
        $this->assertSame([], $ids('new_feedback'));
        $this->assertSame('admin', (new NotificationEmails($role))->getEditorsWantingNotification('new_sale')->first()->pivot->level);
    }

    public function test_the_shared_addresss_toggles(): void
    {
        $role = $this->createRole($this->createOwner());
        $defaults = ['new_request' => true, 'new_sale' => false, 'new_feedback' => false, 'new_poll_option' => false, 'installment_due' => false, 'feed' => true];
        $this->assertSame($defaults, (new NotificationEmails($role))->notificationEmailSettings());

        $role->notification_email_settings = ['new_sale' => 1, 'new_request' => 0, 'unknown' => true];
        $this->assertSame(array_merge($defaults, ['new_sale' => true, 'new_request' => false]), (new NotificationEmails($role))->notificationEmailSettings());
        $this->assertSame(array_keys($defaults), array_keys((new NotificationEmails($role))->notificationEmailSettings()));
    }

    public function test_setting_confirming_and_clearing_the_shared_address(): void
    {
        $role = $this->createRole($this->createOwner());
        $this->assertNull((new NotificationEmails($role))->notificationEmailHash());
        $this->assertFalse((new NotificationEmails($role))->hasVerifiedNotificationEmail());

        $this->assertTrue((new NotificationEmails($role))->setNotificationEmail('  Team@Mailbox.org '));
        $this->assertSame('Team@Mailbox.org', $role->notification_email);
        $this->assertNull($role->notification_email_verified_at);
        $this->assertFalse((new NotificationEmails($role))->hasVerifiedNotificationEmail());

        $role->notification_email_verified_at = now();
        $this->assertTrue((new NotificationEmails($role))->hasVerifiedNotificationEmail());

        // The same mailbox in another case keeps its confirmation and stores what was typed.
        $this->assertFalse((new NotificationEmails($role))->setNotificationEmail('team@mailbox.org'));
        $this->assertSame('team@mailbox.org', $role->notification_email);
        $this->assertNotNull($role->notification_email_verified_at);
        $this->assertFalse((new NotificationEmails($role))->setNotificationEmail('team@mailbox.org'));

        $hash = (new NotificationEmails($role))->notificationEmailHash();
        $this->assertSame(substr(hash_hmac('sha256', $role->id.'|team@mailbox.org', (string) config('app.key')), 0, 40), $hash);
        $role->notification_email = ' TEAM@mailbox.org';
        $this->assertSame($hash, (new NotificationEmails($role))->notificationEmailHash());

        // A different address starts unconfirmed.
        $this->assertTrue((new NotificationEmails($role))->setNotificationEmail('other@mailbox.org'));
        $this->assertNull($role->notification_email_verified_at);

        $role->notification_email_verified_at = now();
        $this->assertTrue((new NotificationEmails($role))->setNotificationEmail('   '));
        $this->assertNull($role->notification_email);
        $this->assertNull($role->notification_email_verified_at);

        $role->notification_email = '';
        $role->notification_email_verified_at = now();
        $this->assertFalse((new NotificationEmails($role))->hasVerifiedNotificationEmail());
        $this->assertNull((new NotificationEmails($role))->notificationEmailHash());

        $role->notification_email = 'team@mailbox.org';
        $role->notification_email_settings = ['new_sale' => true];
        (new NotificationEmails($role))->clearNotificationEmail();
        $this->assertNull($role->notification_email);
        $this->assertNull($role->notification_email_verified_at);
        $this->assertTrue((new NotificationEmails($role))->notificationEmailSettings()['new_sale']);
    }

    public function test_when_the_shared_address_is_sent_a_copy(): void
    {
        $role = $this->createRole($this->createOwner());
        $role->notification_email = ' team@mailbox.org ';
        $role->notification_email_verified_at = now();
        $role->notification_email_settings = ['new_sale' => true];

        $this->assertSame('team@mailbox.org', (new NotificationEmails($role))->getNotificationEmailWanting('new_sale'));
        $this->assertSame('team@mailbox.org', (new NotificationEmails($role))->getNotificationEmailWanting('new_request'));
        $this->assertNull((new NotificationEmails($role))->getNotificationEmailWanting('new_feedback'));
        $this->assertSame('team@mailbox.org', (new NotificationEmails($role))->getNotificationEmailWanting(['new_feedback', 'new_sale']));
        $this->assertSame('team@mailbox.org', (new NotificationEmails($role))->getNotificationEmailWanting(['new_sale', 'new_feedback']));
        $this->assertNull((new NotificationEmails($role))->getNotificationEmailWanting(['new_feedback', 'new_poll_option']));

        $editor = (new User)->forceFill(['email' => ' TEAM@mailbox.org']);
        $other = (new User)->forceFill(['email' => 'someone@mailbox.org']);
        $this->assertNull((new NotificationEmails($role))->getNotificationEmailWanting('new_sale', [$other, $editor]));
        $this->assertSame('team@mailbox.org', (new NotificationEmails($role))->getNotificationEmailWanting('new_sale', [$other, new User]));

        $role->notification_email_verified_at = null;
        $this->assertNull((new NotificationEmails($role))->getNotificationEmailWanting('new_sale'));

        $demo = $this->createRole($this->createOwner(), 'venue', ['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);
        $demo->notification_email = 'team@mailbox.org';
        $demo->notification_email_verified_at = now();
        $this->assertNull((new NotificationEmails($demo))->getNotificationEmailWanting('new_request'));
    }
}
