<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Services\Storage\StoredFiles;
use App\View\Events\EventSponsors;
use App\View\Schedules\ScheduleLook;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A picture column that holds an outside http(s) address is served as that address.
 *
 * A backup restore keeps an outside address in a schedule's pictures, an event's flyer and the
 * sponsor lists on purpose (BackupService::isExternalImageUrl(): it names no file here), and an
 * older install could hold one too. The URL rule (StoredFiles::url()) prefixed it like a stored
 * name, so the page drew "/storage/https://..." on a selfhost install and
 * "https://...cdn.digitaloceanspaces.com/https://..." on the hosted one: a broken picture.
 */
class OutsideImageUrlTest extends TestCase
{
    private const OUTSIDE = 'https://cdn.example.com/header.png';

    /**
     * @return array<string, array{0: bool, 1: string}>
     */
    public static function disks(): array
    {
        return [
            'local' => [false, 'local'],
            'public' => [false, 'public'],
            'hosted spaces' => [true, 'do_spaces'],
            's3' => [false, 's3'],
        ];
    }

    #[DataProvider('disks')]
    public function test_an_outside_address_in_a_picture_column_is_served_as_itself(bool $hosted, string $disk): void
    {
        config(['app.hosted' => $hosted, 'filesystems.default' => $disk]);

        $this->assertSame(self::OUTSIDE, StoredFiles::url(self::OUTSIDE));
        $this->assertSame('http://cdn.example.com/a.png', StoredFiles::url('http://cdn.example.com/a.png'));

        $role = new Role;
        $role->setRawAttributes([
            'header_image_url' => self::OUTSIDE,
            'profile_image_url' => self::OUTSIDE,
            'background_image_url' => self::OUTSIDE,
            'sponsor_logos' => json_encode([['name' => 'Outside', 'logo' => self::OUTSIDE]]),
        ]);
        $this->assertSame(self::OUTSIDE, $role->header_image_url);
        $this->assertSame(self::OUTSIDE, $role->headerImageUrl(), 'what the banner header draws');
        $this->assertSame(self::OUTSIDE, $role->profile_image_url);
        $this->assertSame(self::OUTSIDE, $role->background_image_url);
        $this->assertSame(self::OUTSIDE, (new ScheduleLook($role))->getSponsorLogos()[0]['logo_url']);

        $event = new Event;
        $event->setRawAttributes(['flyer_image_url' => self::OUTSIDE, 'sponsor_logos' => json_encode([['name' => 'Outside', 'logo' => self::OUTSIDE]])]);
        $this->assertSame(self::OUTSIDE, $event->flyer_image_url);
        $this->assertSame(self::OUTSIDE, (new EventSponsors($event))->getSponsorLogos()[0]['logo_url']);
    }

    public function test_a_stored_name_that_merely_starts_with_http_is_still_a_stored_name(): void
    {
        config(['app.hosted' => false, 'filesystems.default' => 'local']);

        $this->assertSame(url('/storage/httpabc.png'), StoredFiles::url('httpabc.png'));
    }
}
