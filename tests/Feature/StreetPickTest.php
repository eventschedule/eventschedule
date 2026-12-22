<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Marketing\FlyerLook;
use App\Services\Marketing\StreetPick;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Which real events the homepage stands beside a visitor's own (App\Services\Marketing\StreetPick).
 * What may be shown by a discovery page at all is DiscoveryCharacterizationTest's.
 */
class StreetPickTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-22 15:00', 'UTC'));
    }

    /** An event on a schedule of its own, from an account that has been here a month. */
    private function event(string $name, array $attrs = [], array $size = [600, 800]): Event
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Room '.uniqid()]);
        $event = $this->createEvent($role, $attrs + ['name' => $name, 'creator_role_id' => $role->id, 'flyer_image_url' => 'flyer_'.uniqid().'.png']);
        $event->recordImageVariants($size ? ['src' => ['w' => $size[0], 'h' => $size[1]]] : []);
        User::whereKey($role->user_id)->update(['created_at' => now()->subMonth()]);

        return $event;
    }

    private function names(): array
    {
        return DiscoveryWalls::home()->pluck('name')->all();
    }

    /** Puts a picture on the disk for this event, drawn by $paint on a transparent ground. */
    private function picture(Event $event, int $width, int $height, \Closure $paint): void
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        $paint($image);
        ob_start();
        imagepng($image);
        Storage::put('public/'.$event->imageVariantSource(), ob_get_clean());
        imagedestroy($image);
    }

    public function test_a_poster_has_a_size_and_a_shape_that_can_stand(): void
    {
        $this->event('Good');
        $this->event('Thumbnail', [], [298, 400]);
        $this->event('Strip', [], [1200, 400]);
        $this->event('Ribbon', [], [480, 1200]);
        $this->event('Unmeasured', [], []);

        $this->assertSame(['Good'], $this->names());
    }

    public function test_a_notice_is_not_an_event(): void
    {
        foreach (['CLOSED - Happy Holidays!', 'Closing early Christmas Eve', 'Brunch TBD', 'Calendar Test Event: Opening', 'Konzert abgesagt', 'Fermé pour travaux', 'Cancelled: Yoga'] as $notice) {
            $this->event($notice);
        }
        // Only whole words: none of these says closed or test.
        $this->event('Enclosed Spaces', ['starts_at' => '2026-12-24 20:00:00']);
        $this->event('The Greatest Contest', ['starts_at' => '2026-12-25 20:00:00']);

        $this->assertSame(['Enclosed Spaces', 'The Greatest Contest'], $this->names());
    }

    /** A schedule whose next entry is a notice still has its next real event shown. */
    public function test_a_notice_does_not_take_its_schedules_place(): void
    {
        $closed = $this->event('Closed today', ['starts_at' => '2026-12-23 20:00:00']);
        $this->createEvent($closed->creatorRole, ['name' => 'Board Games', 'creator_role_id' => $closed->creator_role_id, 'flyer_image_url' => 'flyer_games.png', 'starts_at' => '2026-12-27 20:00:00'])
            ->recordImageVariants(['src' => ['w' => 600, 'h' => 800]]);

        $this->assertSame(['Board Games'], $this->names());
    }

    public function test_a_logo_is_not_a_poster(): void
    {
        $badge = $this->event('Round logo', [], [500, 500]);
        $this->picture($badge, 500, 500, fn ($image) => imagefilledellipse($image, 250, 250, 480, 480, imagecolorallocate($image, 200, 30, 40)));

        $flat = $this->event('Name on red', [], [500, 500]);
        $this->picture($flat, 500, 500, function ($image) {
            imagefill($image, 0, 0, imagecolorallocate($image, 210, 40, 50));
            imagefilledrectangle($image, 100, 200, 400, 300, imagecolorallocate($image, 255, 255, 255));
        });

        // The same flat ground on a tall sheet is how a plain poster is made.
        $tall = $this->event('Plain poster', ['starts_at' => '2026-12-24 20:00:00'], [500, 700]);
        $this->picture($tall, 500, 700, fn ($image) => imagefill($image, 0, 0, imagecolorallocate($image, 250, 200, 210)));

        $photo = $this->event('Photograph', ['starts_at' => '2026-12-25 20:00:00'], [500, 500]);
        $this->picture($photo, 500, 500, function ($image) {
            for ($x = 0; $x < 500; $x += 50) {
                imagefilledrectangle($image, $x, 0, $x + 49, 499, imagecolorallocate($image, $x % 255, 255 - $x % 255, 120));
            }
        });

        // A picture storage does not give back is not held against the event.
        $this->event('Out of reach', ['starts_at' => '2026-12-26 20:00:00']);

        $this->assertSame(['Plain poster', 'Photograph', 'Out of reach'], $this->names());
    }

    /** The homepage is drawn every few minutes; a picture is opened once. */
    public function test_a_picture_is_read_once(): void
    {
        $event = $this->event('Red', [], [500, 500]);
        $this->picture($event, 500, 500, fn ($image) => imagefill($image, 0, 0, imagecolorallocate($image, 210, 40, 50)));
        $this->assertFalse((new FlyerLook(collect([$event])))->isPoster($event));

        Storage::delete('public/'.$event->imageVariantSource());
        $this->assertFalse((new FlyerLook(collect([$event])))->isPoster($event));

        Cache::flush();
        $this->assertTrue((new FlyerLook(collect([$event])))->isPoster($event));
    }

    /** The page waits for these pictures, so slow storage gets two seconds of it and no more. */
    public function test_slow_storage_does_not_hold_the_page(): void
    {
        $this->assertLessThanOrEqual(2.0, FlyerLook::SECONDS);
        [$one, $two] = [$this->event('One', [], [500, 500]), $this->event('Two', [], [500, 500])];
        $looks = new FlyerLook(collect([$one, $two]));
        (new \ReflectionProperty($looks, 'spent'))->setValue($looks, FlyerLook::SECONDS);
        $asked = 0;
        Storage::shouldReceive('get')->andReturnUsing(function () use (&$asked) {
            $asked++;
        });

        $this->assertFalse($looks->isPoster($one));
        $this->assertFalse($looks->isPoster($two));
        $this->assertSame(0, $asked);
    }

    public function test_a_new_account_and_a_scam_wait(): void
    {
        $new = $this->event('Brand new');
        User::whereKey($new->user_id)->update(['created_at' => now()->subHours(5)]);
        $this->event('PayPal support +1 (863) 316-4088');
        $this->event('Settled');

        $this->assertSame(['Settled'], $this->names());

        $this->travel(StreetPick::ACCOUNT_DAYS)->days();
        $this->assertContains('Brand new', $this->names());
    }

    /** Fourteen at most, three of one day while another day has any, and a one-off before a series. */
    public function test_no_day_fills_the_street(): void
    {
        foreach (range(1, 6) as $i) {
            $this->event('Today '.$i, ['starts_at' => '2026-12-22 '.(15 + $i).':00:00']);
        }
        $this->event('Weekly', ['starts_at' => '2026-12-01 16:00:00', 'days_of_week' => '0010000', 'recurring_frequency' => 'weekly']);
        foreach (range(1, 9) as $i) {
            $this->event('Later '.$i, ['starts_at' => '2027-01-0'.$i.' 20:00:00']);
        }

        $this->assertSame([
            'Today 1', 'Today 2', 'Today 3', 'Today 4', 'Today 5',
            'Later 1', 'Later 2', 'Later 3', 'Later 4', 'Later 5', 'Later 6', 'Later 7', 'Later 8', 'Later 9',
        ], $this->names());
    }

    /** What is asked of the database does not grow with the events. */
    public function test_the_pick_asks_no_more_for_more_events(): void
    {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->names();

            return count(DB::getQueryLog());
        };
        foreach (range(1, 3) as $i) {
            $this->event('Night '.$i);
        }
        $count(); // the settings are read once
        $few = $count();
        foreach (range(4, 10) as $i) {
            $this->event('Night '.$i);
        }

        $this->assertSame($few, $count());
    }
}
