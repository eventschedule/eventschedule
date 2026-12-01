<?php

namespace Tests\Feature\Characterization;

use App\Mail\CarpoolNotification;
use App\Models\CarpoolOffer;
use App\Models\CarpoolRequest;
use App\Models\User;
use App\Notifications\DeletedUserNotification;
use App\Notifications\NewFanContentNotification;
use App\Notifications\SignupVerificationCode;
use App\Notifications\VerifyEmail;
use App\Services\Mail\UnsubscribeLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Email;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The account-wide opt-out link (/user/unsubscribe) as six mails write it by hand: the carpool
 * notice (body and header), the fan content notice, the sign-up code, the account verification
 * mail and the account deleted notice. Each is sent through the array transport and its link
 * pinned to the address and signature the route expects, which is also what
 * UnsubscribeLinks::userUnsubscribeUrl() answers for that address.
 *
 * An empty address is pinned by what the link does, not by how it is spelled: whichever way it
 * is written (with an empty email= or without one), it refuses and unsubscribes nobody.
 */
class UserUnsubscribeLinkMailCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** An address whose base64 carries '+' and '=', so the link's encoding is pinned too. */
    private const ADDRESS = 'aa~x@example.com';

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
    }

    private function expectedLink(string $email): string
    {
        $encoded = base64_encode($email);

        return route('user.unsubscribe', ['email' => $encoded, 'sig' => hash_hmac('sha256', $encoded, config('app.key'))]);
    }

    /** @return list<Email> */
    private function sent(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($m) => $m->getOriginalMessage())->values()->all();
    }

    private function onlySent(): Email
    {
        $sent = $this->sent();
        $this->assertCount(1, $sent);

        return $sent[0];
    }

    private function header(Email $email, string $name): ?string
    {
        return $email->getHeaders()->get($name)?->getBodyAsString();
    }

    private function assertHeaderLink(Email $email, string $address): void
    {
        $link = $this->expectedLink($address);

        $this->assertSame('<'.$link.'>', $this->header($email, 'List-Unsubscribe'));
        $this->assertSame('List-Unsubscribe=One-Click', $this->header($email, 'List-Unsubscribe-Post'));
        $this->assertSame($link, UnsubscribeLinks::userUnsubscribeUrl($address));
    }

    private function carpool(User $recipient): CarpoolNotification
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role);
        $driver = $this->createOwner();
        $offer = CarpoolOffer::create(['event_id' => $event->id, 'user_id' => $driver->id, 'role_id' => $role->id, 'event_date' => now()->addDays(7)->format('Y-m-d'),
            'direction' => 'to_event', 'city' => 'Brooklyn', 'departure_time' => '18:30', 'meeting_point' => 'Atlantic Ave', 'total_spots' => 3, 'status' => 'active']);
        $request = CarpoolRequest::create(['carpool_offer_id' => $offer->id, 'user_id' => $this->createOwner()->id, 'message' => 'Near the station?', 'status' => 'approved']);

        return new CarpoolNotification('carpool_request_approved', $event, $offer->fresh(), $request->fresh(), $role, $recipient);
    }

    private function userWith(string $email): User
    {
        return User::factory()->create(['email' => $email, 'email_verified_at' => now()])->fresh();
    }

    public function test_the_carpool_notice_links_in_its_body_and_its_header(): void
    {
        $recipient = $this->userWith(self::ADDRESS);
        $address = $recipient->email;

        Mail::mailer('array')->to($address)->sendNow($this->carpool($recipient));

        $email = $this->onlySent();
        $this->assertHeaderLink($email, $address);
        $this->assertStringContainsString('href="'.e($this->expectedLink($address)).'"', $email->getHtmlBody());
        $this->assertStringContainsString(__('messages.unsubscribe').': '.e($this->expectedLink($address)), $email->getTextBody());
    }

    public function test_the_carpool_notice_without_a_recipient_has_no_link(): void
    {
        $mail = $this->carpool(new User);
        (new \ReflectionProperty($mail, 'recipient'))->setValue($mail, null);

        $this->assertSame('', $mail->content()->with['unsubscribeUrl']);
        $this->assertSame([], $mail->headers()->text);
    }

    public function test_the_fan_content_notice_links_in_its_body_and_its_header(): void
    {
        $owner = $this->userWith(self::ADDRESS);
        $role = $this->createRole($owner);
        $event = $this->createEvent($role);

        $owner->notifyNow(new NewFanContentNotification($event, 3, $role->subdomain));

        $email = $this->onlySent();
        $this->assertHeaderLink($email, $owner->email);
        $this->assertStringContainsString('href="'.e($this->expectedLink($owner->email)).'"', $email->getHtmlBody());
        $this->assertStringContainsString(__('messages.unsubscribe').': '.e($this->expectedLink($owner->email)), $email->getTextBody());
    }

    public function test_the_signup_code_links_in_its_header(): void
    {
        Notification::route('mail', self::ADDRESS)->notifyNow(new SignupVerificationCode('123456'));

        $this->assertHeaderLink($this->onlySent(), self::ADDRESS);
    }

    public function test_the_signup_code_to_a_user_links_in_its_header(): void
    {
        $user = $this->userWith(self::ADDRESS);

        $user->notifyNow(new SignupVerificationCode('123456'));

        $this->assertHeaderLink($this->onlySent(), $user->email);
    }

    public function test_the_account_verification_mail_links_in_its_header(): void
    {
        $user = $this->userWith(self::ADDRESS);

        $user->notifyNow(new VerifyEmail('user'));

        $this->assertHeaderLink($this->onlySent(), $user->email);
    }

    public function test_the_schedule_verification_mail_carries_the_one_click_link_instead(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['email' => self::ADDRESS]);

        $role->notifyNow(new VerifyEmail('role', $role->subdomain));

        $email = $this->onlySent();
        $this->assertSame('<'.UnsubscribeLinks::roleUnsubscribeOneClickUrl($role->email).'>', $this->header($email, 'List-Unsubscribe'));
    }

    public function test_the_account_deleted_notice_links_in_its_header(): void
    {
        $user = $this->userWith(self::ADDRESS);

        Notification::route('mail', $user->email)->notifyNow(new DeletedUserNotification($user));

        $this->assertHeaderLink($this->onlySent(), $user->email);
    }

    /**
     * The links each mail would write for an empty address. The sign-up code writes none (it
     * asks whether there is an address first), the others write one with an empty or a missing
     * email= and a signature over the empty string.
     *
     * @return array<string, string>
     */
    private function emptyAddressLinks(): array
    {
        $empty = new User;
        $empty->email = '';

        $carpool = $this->carpool($empty);
        $links['carpool body'] = $carpool->content()->with['unsubscribeUrl'];
        $links['carpool header'] = trim($carpool->headers()->text['List-Unsubscribe'], '<>');

        $role = $this->createRole($this->createOwner());
        $fan = (new NewFanContentNotification($this->createEvent($role), 3, $role->subdomain))->toMail($empty);
        $links['fan content body'] = $fan->viewData['unsubscribeUrl'];

        $verify = new VerifyEmail('user');
        (new \ReflectionProperty($verify, 'notifiable'))->setValue($verify, $empty);
        $links['verification header'] = trim($verify->toMailHeaders()['List-Unsubscribe'], '<>');

        $deleted = (new DeletedUserNotification($empty))->toMail((new AnonymousNotifiable)->route('mail', ''));
        $message = new Email;
        foreach ($deleted->callbacks as $callback) {
            $callback($message);
        }
        $links['deleted header'] = trim($this->header($message, 'List-Unsubscribe'), '<>');

        return $links;
    }

    public function test_the_signup_code_writes_no_link_for_an_empty_address(): void
    {
        $mailable = (new SignupVerificationCode('123456'))->toMail((new AnonymousNotifiable)->route('mail', ''));

        $this->assertSame([], $mailable->headers()->text);
    }

    public function test_an_empty_address_link_unsubscribes_nobody(): void
    {
        $bystander = User::factory()->create(['is_subscribed' => true]);
        $empty = hash_hmac('sha256', '', config('app.key'));
        $refused = route('role.show_unsubscribe', ['lang' => app()->getLocale()]);

        // Both spellings, whichever a mail writes: with an empty email= and without one.
        $spellings = [
            route('user.unsubscribe', ['email' => '', 'sig' => $empty]),
            route('user.unsubscribe', ['sig' => $empty]),
        ];

        foreach ($this->emptyAddressLinks() as $where => $link) {
            parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
            $this->assertSame($empty, $query['sig'] ?? null, $where);
            $this->assertSame('', $query['email'] ?? '', $where);
            $this->assertSame(['email', 'sig'], array_values(array_unique(array_merge(['email'], array_keys($query)))), $where);
            $this->assertStringStartsWith(route('user.unsubscribe'), $link, $where);
            $this->get($link)->assertRedirect($refused)->assertSessionHasErrors('email');
        }

        foreach ($spellings as $link) {
            $this->get($link)->assertRedirect($refused)->assertSessionHasErrors('email');
            $this->post($link)->assertRedirect($refused)->assertSessionHasErrors('email');
            $this->post($link, ['List-Unsubscribe' => 'One-Click'])->assertRedirect($refused);
        }

        $this->assertTrue((bool) $bystander->fresh()->is_subscribed);
    }
}
