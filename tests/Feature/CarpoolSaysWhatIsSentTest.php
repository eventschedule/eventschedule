<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedEmail;
use App\Models\CarpoolOffer;
use App\Models\CarpoolRequest;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the ride board says about a mail is what happened to it. On hosted a schedule without mail
 * settings of its own sends no carpool mail, and its riders were told that their request had been
 * sent to the driver.
 */
class CarpoolSaysWhatIsSentTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    private Event $event;

    private User $driver;

    private CarpoolOffer $offer;

    private function board(bool $ownMailServer, bool $driverSubscribed = true): void
    {
        config(['app.hosted' => true]);
        Queue::fake();

        $this->role = $this->createRole($this->createOwner()->fresh(), 'venue', ['carpool_enabled' => true]);
        if ($ownMailServer) {
            $this->role->email_settings = ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'sam', 'password' => 'secret', 'from_address' => 'sam@example.com'];
            $this->role->save();
        }
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $this->driver = $this->person($driverSubscribed);
        $this->offer = CarpoolOffer::create(['event_id' => $this->event->id, 'role_id' => $this->role->id, 'user_id' => $this->driver->id, 'direction' => 'to_event', 'city' => 'Springfield', 'total_spots' => 3, 'status' => 'active']);
    }

    private function person(bool $subscribed = true): User
    {
        $user = $this->createOwner();
        $user->forceFill(['carpool_agreed_at' => now(), 'is_subscribed' => $subscribed])->save();

        return $user->fresh();
    }

    private function at(array $more = []): array
    {
        return ['subdomain' => $this->role->subdomain, 'event_hash' => UrlUtils::encodeId($this->event->id)] + $more;
    }

    private function mails(): int
    {
        return count(Queue::pushedJobs()[SendQueuedEmail::class] ?? []);
    }

    /** @return array<string, array{0: bool, 1: bool, 2: int}> */
    public static function boards(): array
    {
        return [
            'the schedule has its own mail server' => [true, true, 1],
            'the schedule has none' => [false, true, 0],
            'the driver takes no mail' => [true, false, 0],
        ];
    }

    #[DataProvider('boards')]
    public function test_a_rider_hears_that_the_driver_was_mailed_only_when_they_were(bool $ownMailServer, bool $driverSubscribed, int $mails): void
    {
        $this->board($ownMailServer, $driverSubscribed);

        $this->actingAs($this->person())->post(route('carpool.request_ride', $this->at(['offer_hash' => UrlUtils::encodeId($this->offer->id)])))
            ->assertSessionHas('success', __($mails ? 'messages.carpool_request_sent' : 'messages.carpool_request_sent_no_mail'));
        $this->assertSame($mails, $this->mails());
    }

    /** @return array<string, array{0: bool, 1: list<bool>, 2: bool}> */
    public static function rides(): array
    {
        return [
            'every rider is mailed' => [true, [true, true], true],
            'the schedule has no mail server' => [false, [true], false],
            'one rider takes no mail' => [true, [true, false], false],
        ];
    }

    #[DataProvider('rides')]
    public function test_a_driver_is_told_that_the_riders_hear_of_it_only_when_all_of_them_do(bool $ownMailServer, array $riders, bool $told): void
    {
        $this->board($ownMailServer);
        foreach ($riders as $subscribed) {
            CarpoolRequest::create(['carpool_offer_id' => $this->offer->id, 'user_id' => $this->person($subscribed)->id])->forceFill(['status' => 'approved'])->save();
        }
        $said = ['messages.carpool_cancel_offer_confirm', 'messages.carpool_cancel_offer_confirm_no_mail'];

        $this->actingAs($this->driver)->get(route('carpool.index', $this->at()))->assertOk()
            ->assertSee(__($told ? $said[0] : $said[1]))->assertDontSee(__($told ? $said[1] : $said[0]));
    }
}
